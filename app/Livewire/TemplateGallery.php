<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Exceptions\ImportRejected;
use App\Livewire\Concerns\ReportsOutcome;
use App\Models\Template;
use App\Services\Notes\TemplateCatalog;
use App\Services\Notes\TemplatePackages;
use App\Services\Notes\TemplatePreview;
use App\Services\Notes\Templates;
use App\Support\Selection;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The template gallery – "Vorlagen" in the sidebar, across list and editor
 * column. Three parts: the templates of this instance, the ones that ship
 * with the app, and the marketplace (App\Services\Notes\TemplateCatalog,
 * asked only on request). Each tile shows what a note from it looks like
 * (App\Services\Notes\TemplatePreview); a click opens it large, with what can
 * be done with it. Packages to read in or pass on live here as well.
 *
 * Templates belong to the whole instance – everyone who writes uses and
 * keeps them (App\Services\Notes\Templates).
 */
final class TemplateGallery extends Component
{
    use ReportsOutcome;
    use WithFileUploads;

    public const TABS = ['mine', 'available', 'market'];

    /** Kilobytes – templates with a few images; bigger is no template package. */
    private const PACKAGE_KILOBYTES = 50 * 1024;

    /** Which part shows: mine, available, market. */
    #[Url(as: 'bereich', except: 'mine')]
    public string $tab = 'mine';

    public string $search = '';

    /** A category to show only – empty: all of them. */
    public string $category = '';

    /** What the big preview shows: `template:ID`, `builtin:KEY`, `offer:ID` – set by the server only. */
    #[Locked]
    public ?string $preview = null;

    /** The template whose details are open for changing – set by the server only. */
    #[Locked]
    public ?string $editing = null;

    public string $name = '';

    public string $description = '';

    public string $folder = '';

    /** The category typed in the form – `$category` is the filter. */
    public string $group = '';

    /** A template package – read as soon as it has arrived. */
    public ?TemporaryUploadedFile $package = null;

    public bool $exporting = false;

    /** @var list<string> the templates going into the package */
    public array $exportIds = [];

    public string $exportName = '';

    public string $exportDescription = '';

    public string $exportAuthor = '';

    /** The online catalog is asked only once someone wants to see it. */
    public bool $catalogOpen = false;

    public function showTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'mine';
        $this->category = '';
        $this->clearOutcome();
    }

    /** Opens one large – a template of this instance, one that ships, or a catalog entry. */
    public function show(string $kind, string $id): void
    {
        if (in_array($kind, ['template', 'builtin', 'offer'], true)) {
            $this->preview = $kind.':'.$id;
            $this->editing = null;
            $this->clearOutcome();
        }
    }

    public function close(): void
    {
        $this->preview = null;
        $this->editing = null;
    }

    /** A new note (or folder) from the template – then it opens where it landed. */
    public function useTemplate(Templates $templates, string $id): void
    {
        $template = Template::find($id);
        if ($template === null) {
            return;
        }
        $note = $templates->use($template, null);
        $this->dispatch(Events::TREE_CHANGED);
        if ($note !== null) {
            $this->dispatch(Events::OPEN_NOTE, id: $note->id, view: $note->folder_id !== null ? Selection::folder($note->folder_id)->key() : 'all');
        }
    }

    public function edit(string $id): void
    {
        $template = Template::find($id);
        if ($template === null) {
            return;
        }
        $this->preview = 'template:'.$template->id;
        $this->editing = $template->id;
        $this->name = $template->name;
        $this->description = $template->description;
        $this->group = $template->category;
        $this->folder = $template->folder;
        $this->resetValidation();
    }

    public function cancel(): void
    {
        $this->editing = null;
    }

    public function save(Templates $templates): void
    {
        $template = $this->editing !== null ? Template::find($this->editing) : null;
        if ($template === null) {
            $this->editing = null;

            return;
        }
        $this->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['string', 'max:500'],
            'group' => ['string', 'max:60'],
            'folder' => ['string', 'max:500'],
        ]);
        $templates->describe($template, $this->name, $this->description, $this->group, $this->folder);
        $this->editing = null;
        $this->succeed(__('Vorlage „:name“ gesichert.', ['name' => $template->name]));
    }

    /** The content opens as a note; the editor offers to take it back. */
    public function editContent(Templates $templates, string $id): void
    {
        $template = Template::find($id);
        if ($template !== null && ! $template->isStructure()) {
            $this->redirect(route('home', ['notiz' => $templates->edit($template)->id]));
        }
    }

    public function delete(Templates $templates, string $id): void
    {
        $template = Template::find($id);
        if ($template !== null) {
            $templates->delete($template);
            $this->close();
            $this->succeed(__('Vorlage „:name“ gelöscht.', ['name' => $template->name]));
        }
    }

    /**
     * One of the templates that ship with the app – added, or taken over in its
     * newer version – or all that are missing. Those added already stay as
     * they are: someone may have changed them.
     */
    public function addBuiltIn(TemplatePackages $packages, ?string $key = null): void
    {
        $this->clearOutcome();
        $this->succeed($packages->installBuiltIn($key !== null ? [$key] : $packages->missingBuiltIn())->sentence());
    }

    public function updatedPackage(TemplatePackages $packages): void
    {
        $this->validate(['package' => ['file', 'max:'.self::PACKAGE_KILOBYTES]]);
        $this->clearOutcome();
        try {
            $this->succeed($packages->install((string) $this->package?->getRealPath())->sentence());
            $this->tab = 'mine';
        } catch (ImportRejected $rejected) {
            $this->fail($rejected->getMessage());
        } finally {
            $this->package = null;
        }
    }

    public function openCatalog(): void
    {
        $this->tab = 'market';
        $this->catalogOpen = true;
    }

    public function addFromCatalog(TemplateCatalog $catalog, string $id): void
    {
        $this->clearOutcome();
        try {
            $this->succeed($catalog->install($id)->sentence());
        } catch (ImportRejected $rejected) {
            $this->fail($rejected->getMessage());
        }
    }

    public function startExport(): void
    {
        $this->preview = null;
        $this->exporting = true;
        $this->exportIds = array_values(Template::orderBy('name')->get(['id'])->map(fn (Template $template): string => $template->id)->all());
        $this->exportName = $this->exportName !== '' ? $this->exportName : __('Meine Vorlagen');
    }

    public function cancelExport(): void
    {
        $this->exporting = false;
    }

    /** The package as a ZIP – for a shop, a colleague, another instance. */
    public function downloadPackage(TemplatePackages $packages): ?BinaryFileResponse
    {
        $this->validate([
            'exportName' => ['required', 'string', 'max:100'],
            'exportDescription' => ['string', 'max:500'],
            'exportAuthor' => ['string', 'max:100'],
            'exportIds' => ['required', 'array', 'min:1'],
            'exportIds.*' => ['string'],
        ]);
        $templates = Template::whereIn('id', $this->exportIds)->orderBy('name')->get();
        if ($templates->isEmpty()) {
            return null;
        }
        $path = $packages->export($templates, $this->exportName, $this->exportDescription, $this->exportAuthor);
        $this->exporting = false;

        return response()->download($path, TemplatePackages::fileName($this->exportName), ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function render(TemplatePackages $packages, TemplateCatalog $catalog, TemplatePreview $previews): View
    {
        $templates = Template::query()->orderBy('name')->get();
        $builtIn = collect($packages->builtIn());
        /** @var list<string> $newer keys of the added ones that ship in another version now */
        $newer = $builtIn->where('newer', true)->pluck('key')->all();
        $isNewer = fn (Template $template): bool => self::isNewer($template, $newer);
        $offers = collect();
        $catalogProblem = null;
        if ($this->catalogOpen) {
            try {
                $offers = collect($catalog->packages());
            } catch (ImportRejected $rejected) {
                $catalogProblem = $rejected->getMessage();
            }
        }

        // Everything as tiles of one shape – whichever part it comes from.
        $tiles = match ($this->tab) {
            'available' => $builtIn->map(fn (array $row): array => [
                'kind' => 'builtin', 'id' => $row['key'], 'name' => $row['name'], 'description' => $row['description'],
                'category' => $row['category'], 'badge' => $row['newer'] ? __('Neue Fassung') : ($row['added'] ? __('Hinzugefügt') : null), 'newer' => $row['newer'],
                'preview' => $previews->of($row['title'], $row['markdown'], $row['structure']), 'structure' => $row['structure'] !== null,
                'image' => '', 'price' => '',
            ]),
            'market' => $offers->map(fn (array $offer): array => [
                'kind' => 'offer', 'id' => $offer['id'], 'name' => $offer['name'], 'description' => $offer['description'],
                'category' => $offer['category'], 'badge' => $offer['added'] ? __('Hinzugefügt') : null, 'newer' => false,
                'preview' => ['title' => '', 'html' => $previews->sample($offer['preview']), 'folders' => [], 'notes' => []], 'structure' => false,
                'image' => $offer['image'], 'price' => $offer['price'] !== '' ? $offer['price'] : __('Kostenlos'),
            ]),
            default => $templates->map(fn (Template $template): array => [
                'kind' => 'template', 'id' => $template->id, 'name' => $template->name, 'description' => $template->description,
                'category' => $template->category, 'badge' => $isNewer($template) ? __('Neue Fassung') : null, 'newer' => $isNewer($template),
                'preview' => $previews->of($template->title, $template->markdown, $template->structure), 'structure' => $template->isStructure(),
                'image' => '', 'price' => '',
            ]),
        };
        $categories = $tiles->pluck('category')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        $shown = $this->filtered($tiles->values()->all());

        return view('livewire.template-gallery', [
            'templates' => $templates,
            'tiles' => $shown,
            'categories' => $categories,
            'counts' => ['mine' => $templates->count(), 'available' => $builtIn->count()],
            'allBuiltInAdded' => ! $builtIn->contains('added', false),
            'catalogHost' => $catalog->url() !== null ? $catalog->host() : null,
            'catalogProblem' => $catalogProblem,
            'open' => $this->opened($templates, $builtIn->all(), $offers->all(), $previews, $newer),
        ]);
    }

    /**
     * One of the shipped templates, added once – and shipped in another version now.
     *
     * @param  list<string>  $newer  keys of those
     */
    private static function isNewer(Template $template, array $newer): bool
    {
        return $template->package === TemplatePackages::BUILT_IN && in_array($template->package_key, $newer, true);
    }

    /**
     * @param  array<int, array<string, mixed>>  $tiles
     * @return Collection<int, array<string, mixed>>
     */
    private function filtered(array $tiles): Collection
    {
        $search = mb_strtolower(trim($this->search));

        return collect($tiles)->filter(fn (array $tile): bool => ($this->category === '' || $tile['category'] === $this->category)
            && ($search === '' || str_contains(mb_strtolower($tile['name'].' '.$tile['description'].' '.$tile['category']), $search)))->values();
    }

    /**
     * What the big preview shows, with what can be done with it.
     *
     * @param  EloquentCollection<int, Template>  $templates
     * @param  array<int, array<string, mixed>>  $builtIn
     * @param  array<int, array<string, mixed>>  $offers
     * @param  list<string>  $newer
     * @return array<string, mixed>|null
     */
    private function opened(EloquentCollection $templates, array $builtIn, array $offers, TemplatePreview $previews, array $newer): ?array
    {
        if ($this->preview === null) {
            return null;
        }
        [$kind, $id] = explode(':', $this->preview, 2) + [1 => ''];
        if ($kind === 'template' && ($template = $templates->firstWhere('id', $id)) !== null) {
            return [
                'kind' => 'template', 'id' => $template->id, 'name' => $template->name, 'description' => $template->description,
                'category' => $template->category, 'folder' => $template->folder, 'structure' => $template->isStructure(),
                'package' => $template->package, 'template' => $template,
                // The key of the shipped one whose newer version can be seen.
                'newer' => self::isNewer($template, $newer) ? $template->package_key : null,
                'preview' => $previews->of($template->title, $template->markdown, $template->structure),
            ];
        }
        if ($kind === 'builtin' && ($row = collect($builtIn)->firstWhere('key', $id)) !== null) {
            return [
                'kind' => 'builtin', 'id' => $row['key'], 'name' => $row['name'], 'description' => $row['description'],
                'category' => $row['category'], 'folder' => $row['folder'], 'structure' => $row['structure'] !== null,
                'added' => $row['added'],
                'newer' => $row['newer'],
                // Once added it can be used straight away.
                'installed' => $row['added'] ? $templates->first(fn (Template $template): bool => $template->package === TemplatePackages::BUILT_IN && $template->package_key === $row['key']) : null,
                'preview' => $previews->of($row['title'], $row['markdown'], $row['structure']),
            ];
        }
        if ($kind === 'offer' && ($offer = collect($offers)->firstWhere('id', $id)) !== null) {
            return [
                'kind' => 'offer', ...$offer,
                'preview' => ['title' => '', 'html' => $previews->sample($offer['preview']), 'folders' => [], 'notes' => []],
            ];
        }

        return null;
    }
}
