<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\Language;
use App\Exceptions\ImportRejected;
use App\Models\StoredFile;
use App\Models\Template;
use App\Services\Backup\BackupExport;
use App\Services\Files\Uploads;
use App\Services\Import\ImportContext;
use App\Support\Locale;
use App\Support\Text\Markdown;
use Closure;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Template packages – templates to pass on, buy or bring along. A ZIP:
 *
 * - `vorlagen.json` – what is in it: `format` "snowfox-vorlagen", `version` 1,
 *   the package's `id`, `name`, `description`, `author`, `url`, and its
 *   `templates`, each with a `key` and what a template has
 *   (App\Models\Template, a structure as App\Services\Notes\TemplateStructure);
 * - `dateien/<id>__<name>` – the images and attachments the templates name
 *   as `bild:<id>` or `datei:<id>`, as in the backup.
 *
 * Reading a package again – a newer version – replaces its templates instead
 * of doubling them: they are found by package id and key. The templates that
 * ship with the app are a package too, without files (resources/templates).
 *
 * File and key names are German because they are part of that format.
 */
final readonly class TemplatePackages
{
    public const FORMAT = 'snowfox-vorlagen';

    public const FORMAT_VERSION = 1;

    /** The package of the templates that ship with the app. */
    public const BUILT_IN = 'snowfox.grundausstattung';

    private const MANIFEST = 'vorlagen.json';

    private const FILES = 'dateien/';

    private const MAX_TEMPLATES = 200;

    private const MAX_MANIFEST_BYTES = 5 * 1024 * 1024;

    private const MAX_FILE_BYTES = 30 * 1024 * 1024;

    private const MAX_TAGS = 20;

    public function __construct(private Uploads $uploads) {}

    public function install(string $path): TemplatePackageResult
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportRejected(__('Das ist kein Vorlagen-Paket – es fehlt die Datei vorlagen.json.'));
        }
        try {
            $prefix = self::prefix($zip);
            $size = $prefix !== null ? ($zip->statName($prefix.self::MANIFEST)['size'] ?? PHP_INT_MAX) : PHP_INT_MAX;
            if ($prefix === null || $size > self::MAX_MANIFEST_BYTES) {
                throw new ImportRejected(__('Das ist kein Vorlagen-Paket – es fehlt die Datei vorlagen.json.'));
            }
            $manifest = json_decode((string) $zip->getFromName($prefix.self::MANIFEST), true);
            $files = self::fileEntries($zip, $prefix);

            return $this->installManifest(is_array($manifest) ? $manifest : [], function (string $id) use ($zip, $files): ?array {
                $entry = $files[$id] ?? null;
                if ($entry === null || ($zip->statName($entry)['size'] ?? PHP_INT_MAX) > self::MAX_FILE_BYTES) {
                    return null;
                }
                $bytes = $zip->getFromName($entry);

                return is_string($bytes) ? ['bytes' => $bytes, 'name' => (string) Str::after(basename($entry), '__')] : null;
            });
        } finally {
            $zip->close();
        }
    }

    /**
     * Adds the templates a package describes – all, or those with the keys in `$only`.
     *
     * @param  array<mixed>  $manifest
     * @param  (Closure(string): ?array{bytes: string, name: string})|null  $file  a file of the package by its id
     * @param  list<string>|null  $only
     */
    public function installManifest(array $manifest, ?Closure $file = null, ?array $only = null): TemplatePackageResult
    {
        $package = is_string($manifest['id'] ?? null) ? $manifest['id'] : '';
        if (($manifest['format'] ?? null) !== self::FORMAT || preg_match('/^[a-z0-9][a-z0-9._-]{0,119}$/', $package) !== 1) {
            throw new ImportRejected(__('Das ist kein Vorlagen-Paket – es fehlt die Datei vorlagen.json.'));
        }
        if ((int) ($manifest['version'] ?? 0) > self::FORMAT_VERSION) {
            throw new ImportRejected(__('Dieses Paket ist für eine neuere Fassung von Snowfox Notes. Spiel zuerst ein Update ein.'));
        }

        $context = new ImportContext('', '', uploads: $this->uploads);
        $stored = [];
        // A package points only at files it brings along. A reference to anything else keeps just its label:
        // a template carrying the id of a file already on this instance would open it to everyone who may
        // use templates (App\Services\Notes\Notes::assertMayReference) – someone else's private file included.
        $files = function (string $markdown) use ($file, $context, &$stored): string {
            return (string) preg_replace_callback('/!?\[([^\]]*)\]\((?:bild|datei):([\w-]+)\)/', function (array $m) use ($file, $context, &$stored): string {
                if ($file !== null && ! array_key_exists($m[2], $stored)) {
                    $found = $file($m[2]);
                    $stored[$m[2]] = $found !== null ? $context->storeBytes($found['bytes'], $found['name']) : null;
                }
                $new = $stored[$m[2]] ?? null;

                return $new instanceof StoredFile ? ($new->isImage() ? '!['.$m[1].'](bild:'.$new->id.')' : '['.$m[1].'](datei:'.$new->id.')') : $m[1];
            }, $markdown);
        };

        $added = 0;
        $updated = 0;
        foreach (array_slice(is_array($manifest['templates'] ?? null) ? array_values($manifest['templates']) : [], 0, self::MAX_TEMPLATES) as $row) {
            $key = is_array($row) && is_string($row['key'] ?? null) ? $row['key'] : '';
            if (preg_match('/^[\w.-]{1,120}$/', $key) !== 1 || ($only !== null && ! in_array($key, $only, true))) {
                continue;
            }
            $structure = TemplateStructure::clean($row['structure'] ?? null);
            if ($structure !== null) {
                foreach ($structure['notes'] as $n => $note) {
                    $structure['notes'][$n]['markdown'] = $files($note['markdown']);
                }
            }
            $template = Template::firstOrNew(['package' => $package, 'package_key' => $key]);
            $template->exists ? $updated++ : $added++;
            $template->fill([
                'name' => mb_substr(self::text($row['name'] ?? null) ?: $key, 0, 200),
                'description' => mb_substr(self::text($row['description'] ?? null), 0, 500),
                'category' => mb_substr(self::text($row['category'] ?? null), 0, 60),
                'folder' => mb_substr(self::text($row['folder'] ?? null), 0, 500),
                'title' => mb_substr(self::text($row['title'] ?? null), 0, 500),
                'markdown' => $files(self::text($row['markdown'] ?? null)),
                'tags' => self::tags($row['tags'] ?? null),
                'structure' => $structure,
            ])->save();
        }

        return new TemplatePackageResult(mb_substr(self::text($manifest['name'] ?? null) ?: $package, 0, 200), $added, $updated);
    }

    /**
     * A package of these templates, as a ZIP in a temporary file. Links to
     * notes outside the package mean nothing elsewhere – they keep their text.
     *
     * @param  iterable<Template>  $templates
     */
    public function export(iterable $templates, string $name, string $description, string $author): string
    {
        $package = self::slug($name);
        $entries = [];
        $fileIds = [];
        $keys = [];
        foreach ($templates as $template) {
            $key = $template->package === $package && $template->package_key !== null ? $template->package_key : self::slug($template->name);
            for ($i = 2, $base = $key; isset($keys[$key]); $i++) {
                $key = $base.'-'.$i;
            }
            $keys[$key] = true;
            $structure = $template->structure;
            if ($structure !== null) {
                $inside = array_column($structure['notes'], 'key');
                foreach ($structure['notes'] as $n => $note) {
                    $structure['notes'][$n]['markdown'] = self::withoutLinks($note['markdown'], $inside);
                }
            }
            $entries[] = array_filter([
                'key' => $key,
                'name' => $template->name,
                'description' => $template->description,
                'category' => $template->category,
                'folder' => $template->folder,
                'title' => $template->title,
                'markdown' => self::withoutLinks($template->markdown, []),
                'tags' => $template->tags ?? [],
                'structure' => $structure,
            ], fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
            foreach (Markdown::fileIds($template->allMarkdown()) as $id) {
                $fileIds[$id] = true;
            }
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'tpl');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString(self::MANIFEST, (string) json_encode(array_filter([
            'format' => self::FORMAT,
            'version' => self::FORMAT_VERSION,
            'id' => $package,
            'name' => trim($name),
            'description' => trim($description),
            'author' => trim($author),
            'templates' => $entries,
        ], fn (mixed $value): bool => $value !== ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        foreach (StoredFile::query()->complete()->whereIn('id', array_keys($fileIds))->get() as $file) {
            if (is_file($file->absolutePath())) {
                $zip->addFile($file->absolutePath(), self::FILES.$file->id.'__'.BackupExport::safeName($file->name));
            }
        }
        $zip->close();

        return $path;
    }

    /** The file name a package of that name is offered under. */
    public static function fileName(string $name): string
    {
        return self::slug($name).'.zip';
    }

    /**
     * The templates that ship with the app, in the current language.
     *
     * `newer`: added once, but what ships now has other content – an update
     * brought a better one, or someone changed theirs.
     *
     * @return list<array{key: string, name: string, description: string, category: string, folder: string, title: string, markdown: string, structure: array<string, mixed>|null, added: bool, newer: bool}>
     */
    public function builtIn(): array
    {
        $added = Template::where('package', self::BUILT_IN)->get()->keyBy('package_key');
        $list = [];
        foreach ($this->builtInManifest()['templates'] ?? [] as $row) {
            $installed = $added->get($row['key']);
            $list[] = [
                'key' => (string) $row['key'],
                'name' => (string) $row['name'],
                'description' => (string) ($row['description'] ?? ''),
                'category' => (string) ($row['category'] ?? ''),
                'folder' => (string) ($row['folder'] ?? ''),
                'title' => (string) ($row['title'] ?? ''),
                'markdown' => (string) ($row['markdown'] ?? ''),
                // The gallery shows it as it is – the same checks as for any package.
                'structure' => isset($row['structure']) ? TemplateStructure::clean($row['structure']) : null,
                'added' => $installed !== null,
                'newer' => $installed !== null && self::content($installed->title, $installed->markdown, $installed->tags ?? [], $installed->structure)
                    !== self::content(self::text($row['title'] ?? null), self::text($row['markdown'] ?? null), self::tags($row['tags'] ?? null), TemplateStructure::clean($row['structure'] ?? null)),
            ];
        }

        return $list;
    }

    /**
     * The ones that ship and are not added yet – what "add all" adds, leaving changed ones alone.
     *
     * @return list<string>
     */
    public function missingBuiltIn(): array
    {
        return array_column(array_filter($this->builtIn(), fn (array $row): bool => ! $row['added']), 'key');
    }

    /**
     * What a template holds, comparable – name and description are left out:
     * those are the owner's to change without it counting as another version.
     *
     * @param  list<string>  $tags
     * @param  array<string, mixed>|null  $structure
     */
    private static function content(string $title, string $markdown, array $tags, ?array $structure): string
    {
        return (string) json_encode([$title, $markdown, $tags, $structure]);
    }

    /** @return list<string> */
    private static function tags(mixed $tags): array
    {
        return array_slice(array_values(array_filter(is_array($tags) ? $tags : [], fn (mixed $tag): bool => is_string($tag) && $tag !== '')), 0, self::MAX_TAGS);
    }

    /** @param  list<string>|null  $keys  null for all of them */
    public function installBuiltIn(?array $keys = null): TemplatePackageResult
    {
        return $this->installManifest($this->builtInManifest(), only: $keys);
    }

    /** @return array<string, mixed> */
    private function builtInManifest(): array
    {
        $language = Locale::current();
        $path = resource_path('templates/'.$language->value.'.json');
        if (! is_file($path)) {
            $path = resource_path('templates/'.Language::German->value.'.json');
        }
        $manifest = json_decode((string) file_get_contents($path), true);

        return is_array($manifest) ? $manifest : [];
    }

    /**
     * `[[id|text]]` to a note not in `$keep` becomes its text.
     *
     * @param  list<string>  $keep
     */
    private static function withoutLinks(string $markdown, array $keep): string
    {
        return (string) preg_replace_callback('/\[\[([\w-]+)\|([^\]]*)\]\]/u', fn (array $m): string => in_array($m[1], $keep, true) ? $m[0] : $m[2], $markdown);
    }

    /** Where `vorlagen.json` is – at the top, or in the one folder a shop may have wrapped it in. */
    private static function prefix(ZipArchive $zip): ?string
    {
        if ($zip->locateName(self::MANIFEST) !== false) {
            return '';
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^([^/]+/)'.preg_quote(self::MANIFEST, '#').'$#', $name, $m) === 1) {
                return $m[1];
            }
        }

        return null;
    }

    /** @return array<string, string> file id => entry */
    private static function fileEntries(ZipArchive $zip, string $prefix): array
    {
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_starts_with($name, $prefix.self::FILES) && preg_match('/^([\w-]+)__/', basename($name), $m) === 1) {
                $files[$m[1]] = $name;
            }
        }

        return $files;
    }

    private static function slug(string $name): string
    {
        $slug = Str::slug($name);

        return $slug !== '' ? mb_substr($slug, 0, 100) : 'vorlagen';
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
