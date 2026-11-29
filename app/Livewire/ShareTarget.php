<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\StoredFile;
use App\Models\User;
use App\Services\Notes\FolderTree;
use App\Services\Notes\Notes;
use App\Support\AccountPreferences;
use App\Support\SharedDraft;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * What the share menu handed over (App\Http\Controllers\ShareController),
 * as a draft: title, text and folder can still be changed – only "Als Notiz
 * speichern" creates the note. Writing roles only (routes/web.php).
 */
#[Layout('layouts.app')]
final class ShareTarget extends Component
{
    public string $title = '';

    public string $text = '';

    /** Empty: the top level. */
    public string $folder = '';

    public function mount(): void
    {
        $draft = SharedDraft::current();
        if ($draft === null) {
            return;
        }
        $this->title = $draft->suggestedTitle($this->files($draft));
        $this->text = $draft->text;
        $this->folder = AccountPreferences::defaultFolder($this->user()->preferences ?? []) ?? '';
    }

    public function save(Notes $notes): void
    {
        $draft = SharedDraft::current();
        if ($draft === null) {
            $this->redirectRoute('home');

            return;
        }
        $folder = $this->folder !== '' && FolderTree::load()->find($this->folder) !== null ? $this->folder : null;
        $note = $notes->create($folder, trim($this->title), $draft->markdown($this->text, $this->files($draft)));
        SharedDraft::forget();
        $this->redirectRoute('home', ['notiz' => $note->id]);
    }

    /** The files stored on receipt go as well – nothing refers to them yet. */
    public function discard(): void
    {
        $draft = SharedDraft::current();
        if ($draft !== null) {
            $this->files($draft)->each(fn (StoredFile $file) => $file->purge());
        }
        SharedDraft::forget();
        $this->redirectRoute('home');
    }

    public function render(): View
    {
        $draft = SharedDraft::current();
        $tree = FolderTree::load();

        return view('livewire.share-target', [
            'draft' => $draft,
            'files' => $draft !== null ? $this->files($draft) : collect(),
            'folders' => $tree->all()->mapWithKeys(fn ($folder): array => [$folder->id => $tree->path($folder->id)])->sort()->all(),
        ])->title(__('Teilen – Snowfox Notes'));
    }

    /** @return Collection<int, StoredFile> the draft's files that still exist and belong to this account */
    private function files(SharedDraft $draft): Collection
    {
        $files = StoredFile::whereIn('id', $draft->files)->where('owner_id', $this->user()->id)->get()->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn (string $id): ?StoredFile => $files->get($id), $draft->files))));
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
