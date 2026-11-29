<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Services\Export\PrintMarkdown;
use App\Support\Text\Placeholders;

/**
 * What a template looks like once used – for the gallery: placeholders filled
 * with today, Markdown rendered as on paper (App\Services\Export\PrintMarkdown,
 * raw HTML escaped). A structure shows its folders and each of its notes.
 */
final readonly class TemplatePreview
{
    /** A structure shows at most this many of its notes. */
    private const MAX_NOTES = 30;

    public function __construct(private PrintMarkdown $markdown) {}

    /**
     * @param  array<string, mixed>|null  $structure  App\Models\Template::$structure
     * @return array{title: string, html: string, folders: list<array{depth: int, name: string}>, notes: list<array{path: string, title: string, html: string}>}
     */
    public function of(string $title, string $markdown, ?array $structure = null): array
    {
        if ($structure === null) {
            return ['title' => Placeholders::fill($title), 'html' => $this->html($markdown), 'folders' => [], 'notes' => []];
        }

        $folders = [];
        foreach ($structure['folders'] ?? [] as $folder) {
            $path = array_values(array_filter((array) ($folder['path'] ?? []), 'is_string'));
            if ($path !== []) {
                $folders[] = ['depth' => count($path) - 1, 'name' => Placeholders::fill((string) end($path))];
            }
        }
        $notes = [];
        foreach (array_slice($structure['notes'] ?? [], 0, self::MAX_NOTES) as $note) {
            $path = array_values(array_filter((array) ($note['path'] ?? []), 'is_string'));
            $notes[] = [
                'path' => Placeholders::fill(implode(' › ', $path)),
                'title' => Placeholders::fill((string) ($note['title'] ?? '')),
                // Links between the notes of a structure point at keys, not notes – they show as their text.
                'html' => $this->html((string) preg_replace('/\[\[[^\]|]+\|([^\]]*)\]\]/u', '$1', (string) ($note['markdown'] ?? ''))),
            ];
        }

        return ['title' => Placeholders::fill($title), 'html' => $notes[0]['html'] ?? '', 'folders' => $folders, 'notes' => $notes];
    }

    /** A sample from a catalog: Markdown only, no files of this instance. */
    public function sample(string $markdown): string
    {
        return $this->html((string) preg_replace('/(!?)\[([^\]]*)\]\((bild|datei):[\w-]+\)/', '$2', $markdown));
    }

    private function html(string $markdown): string
    {
        if (trim($markdown) === '') {
            return '';
        }
        // Empty tasks and bullets wait to be filled in – Markdown only sees a box with something after it.
        $markdown = (string) preg_replace('/^(\s*(?:[-*+]|\d+[.)])(?: \[[ xX]\])?)[^\S\n]*$/mu', '$1 &nbsp;', $markdown);

        return $this->markdown->html(Placeholders::fill($markdown));
    }
}
