<?php

declare(strict_types=1);

namespace App\Services\Import;

/**
 * A Notion export as "Markdown & CSV" (with subpages).
 *
 * Notion writes each page as `Title <32 hex digits>.md` and its subpages into a
 * folder of the same name; a database as `Name <id>.csv` (plus `_all.csv`
 * with every row) and its rows as pages in a folder beside it. Here:
 * - the ids leave the names;
 * - a page with subpages becomes a folder that holds the page and them;
 * - a database becomes a note with its table, its rows notes in its folder;
 * - links between pages and to files point to the imported notes and files;
 * - `<aside>` callouts become quotes, toggles blocks to reveal.
 */
final class NotionReader implements ImportReader
{
    /** The id Notion appends to every name – with or without dashes. */
    private const ID = '/\s+(?:[0-9a-f]{32}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?=\.\w+$|$)/i';

    /** Rows of a database shown in its note – the rest are notes of their own anyway. */
    private const MAX_TABLE_ROWS = 300;

    /** Does this look like Notion? Some names carry its ids. */
    public static function recognizes(ImportArchive $archive): bool
    {
        foreach ($archive->paths() as $path) {
            if (preg_match('/\.(md|csv)$/i', $path) === 1 && preg_match(self::ID, pathinfo($path, PATHINFO_FILENAME)) === 1) {
                return true;
            }
        }

        return false;
    }

    public function plan(ImportContext $context): array
    {
        $paths = $context->archive?->paths() ?? [];
        $directories = [];
        foreach ($paths as $path) {
            for ($dir = dirname($path); $dir !== '.'; $dir = dirname($dir)) {
                $directories[$dir] = true;
            }
        }
        $notes = [];
        foreach ($paths as $path) {
            $isPage = preg_match('/\.md$/i', $path) === 1;
            $isTable = preg_match('/\.csv$/i', $path) === 1 && ! str_ends_with(strtolower($path), '_all.csv');
            if (! $isPage && ! $isTable) {
                continue;
            }
            // `_all.csv` has every row – the plain one only the visible ones.
            $all = substr($path, 0, -4).'_all.csv';
            $source = $isTable && in_array($all, $paths, true) ? $all : $path;
            $dir = dirname($path);
            $folder = $dir === '.' ? [] : array_map(self::clean(...), explode('/', $dir));
            $own = substr($path, 0, -strlen((string) strrchr($path, '.')));
            if (isset($directories[$own])) {
                $folder[] = self::clean(basename($own));
            }
            $notes[] = new PlannedNote($context->newNoteId(), $source, self::clean(pathinfo($path, PATHINFO_FILENAME)), $folder);
        }

        return $notes;
    }

    public function read(PlannedNote $note, ImportContext $context): ImportedNote
    {
        $text = str_replace(["\r\n", "\r"], "\n", preg_replace('/^\xEF\xBB\xBF/', '', $context->archive?->read($note->path) ?? '') ?? '');
        if (str_ends_with(strtolower($note->path), '.csv')) {
            return new ImportedNote($note->title, self::table($text));
        }
        $title = $note->title;
        if (preg_match('/^#\s+(.+?)\s*(\n|$)/u', ltrim($text), $m) === 1) {
            $title = trim($m[1]);
            $text = substr(ltrim($text), strlen($m[0]));
        }
        $dir = dirname($note->path);
        $body = MarkdownSource::outsideCode($text, function (string $part) use ($context, $dir): string {
            // Callouts: <aside>💡 Text</aside> – a quote here.
            $part = (string) preg_replace_callback('#<aside>\s*(.*?)\s*</aside>#s', fn (array $m): string => implode("\n", array_map(fn (string $line): string => '> '.$line, explode("\n", trim(strip_tags($m[1]))))), $part);
            // Toggles: <details><summary>Title</summary>…</details> – blocks to reveal, the innermost first.
            do {
                $part = (string) preg_replace_callback(
                    '#<details>\s*<summary>((?:(?!</summary>|<details>).)*)</summary>((?:(?!<details>).)*?)</details>#s',
                    fn (array $m): string => "\n\n".MarkdownSource::spoiler(strip_tags($m[1]), $m[2])."\n\n",
                    $part,
                    count: $found,
                );
            } while ($found > 0);
            $part = (string) preg_replace('#</?(details|summary)>#', '', $part);

            return MarkdownSource::links($part, function (string $target, bool $image, string $label) use ($context, $dir): ?string {
                $path = MarkdownSource::resolve($dir, $target);
                if (preg_match('/\.(md|csv)$/i', $path) === 1) {
                    $noteId = $context->noteAt($path) ?? $context->noteAt(substr($path, 0, -4).'_all.csv');

                    return $noteId !== null ? $context->link($noteId, $label !== '' ? $label : self::clean(pathinfo($path, PATHINFO_FILENAME))) : null;
                }

                return $context->embed($path, $image ? $label : ($label !== '' ? $label : self::clean(basename($path))));
            });
        });

        return new ImportedNote($title, trim($body)."\n");
    }

    /** A name without the id Notion gave it. */
    private static function clean(string $name): string
    {
        $clean = trim((string) preg_replace(self::ID, '', $name));

        return $clean !== '' ? $clean : $name;
    }

    /** A database as a Markdown table. */
    private static function table(string $csv): string
    {
        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            return '';
        }
        fwrite($stream, $csv);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            if ($row !== [null]) {
                $rows[] = array_map(fn (?string $cell): string => trim(str_replace(['|', "\n"], ['\|', ' '], (string) $cell)), $row);
            }
        }
        fclose($stream);
        if ($rows === []) {
            return '';
        }
        $width = max(array_map(count(...), $rows));
        $line = fn (array $cells): string => '| '.implode(' | ', array_pad($cells, $width, '')).' |';
        $header = array_shift($rows);
        $lines = [$line($header), '|'.str_repeat(' --- |', $width)];
        foreach (array_slice($rows, 0, self::MAX_TABLE_ROWS) as $row) {
            $lines[] = $line($row);
        }
        if (count($rows) > self::MAX_TABLE_ROWS) {
            $lines[] = '';
            $lines[] = __('… und :count weitere Zeilen – jede steht auch als eigene Notiz in diesem Ordner.', ['count' => count($rows) - self::MAX_TABLE_ROWS]);
        }

        return implode("\n", $lines)."\n";
    }
}
