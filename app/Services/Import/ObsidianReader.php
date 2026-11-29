<?php

declare(strict_types=1);

namespace App\Services\Import;

/**
 * An Obsidian vault as a ZIP – also any folder of Markdown files (Bear,
 * Joplin, Logseq … export the same way).
 *
 * - folders stay folders, files become notes, everything else attachments;
 * - `[[Note]]`, `[[Note#Heading|Text]]` become links, `![[picture.png]]`
 *   embeds the file – found by name anywhere in the vault, as Obsidian does;
 * - tags from the header and `#tags` in the text become labels;
 * - collapsed callouts (`> [!faq]- Question`) become blocks to reveal, the
 *   others (`> [!note] Title`) quotes; comments (`%%…%%`) and block
 *   ids (`^abc`) go.
 */
final class ObsidianReader implements ImportReader
{
    /** @var array<string, list<string>>|null lower-cased name => note ids */
    private ?array $notesByName = null;

    /** @var array<string, list<string>>|null lower-cased file name => paths */
    private ?array $filesByName = null;

    public function plan(ImportContext $context): array
    {
        $notes = [];
        foreach ($context->archive?->paths() ?? [] as $path) {
            if (self::isNote($path)) {
                $dir = dirname($path);
                $notes[] = new PlannedNote($context->newNoteId(), $path, pathinfo($path, PATHINFO_FILENAME), $dir === '.' ? [] : explode('/', $dir));
            }
        }

        return $notes;
    }

    public function read(PlannedNote $note, ImportContext $context): ImportedNote
    {
        $text = str_replace(["\r\n", "\r"], "\n", preg_replace('/^\xEF\xBB\xBF/', '', $context->archive?->read($note->path) ?? '') ?? '');
        [$header, $body] = MarkdownSource::frontMatter($text);
        $title = is_string($header['title'] ?? null) && trim($header['title']) !== '' ? trim($header['title']) : $note->title;
        $dir = dirname($note->path);
        $tags = [];
        $body = MarkdownSource::outsideCode($body, function (string $part) use ($context, $dir, &$tags): string {
            $part = (string) preg_replace('/%%.*?%%/s', '', $part);
            $part = (string) preg_replace('/[^\S\n]+\^[A-Za-z0-9-]+[^\S\n]*$/m', '', $part);
            // Collapsed callouts become blocks to reveal, the others quotes under a bold title.
            $part = (string) preg_replace_callback('/^((?:>\s*)+)\[!(\w+)\]([+-]?)[^\S\n]*(.*)$/mu', fn (array $m): string => $m[3] === '-'
                ? rtrim($m[1].'[!spoiler]- '.trim($m[4]))
                : $m[1].'**'.(trim($m[4]) !== '' ? trim($m[4]) : mb_convert_case($m[2], MB_CASE_TITLE)).'**', $part);
            $part = (string) preg_replace_callback('/(!?)\[\[([^\[\]\n]+)\]\]/u', fn (array $m): string => $this->wikiLink($m[2], $m[1] === '!', $dir, $context), $part);
            $part = MarkdownSource::links($part, fn (string $target, bool $image, string $label): ?string => $this->link($target, $image, $label, $dir, $context));
            preg_match_all('/(?<![\w&#\/])#([\p{L}\p{N}_][\p{L}\p{N}_\/-]*)/u', $part, $found);
            foreach ($found[1] as $tag) {
                if (preg_match('/^\d+$/', $tag) !== 1) {
                    $tags[] = $tag;
                }
            }

            return $part;
        });

        return new ImportedNote(
            $title,
            trim(MarkdownSource::withoutTitleHeading($body, $title))."\n",
            array_values(array_unique([...self::headerTags($header), ...$tags])),
            MarkdownSource::time($header['created'] ?? $header['date'] ?? $header['creation date'] ?? null),
            MarkdownSource::time($header['updated'] ?? $header['modified'] ?? null) ?? $context->archive?->modifiedAt($note->path),
            // A `date` in the header – or a daily note, named after its day ("2026-11-04.md").
            MarkdownSource::day($header['date'] ?? null) ?? MarkdownSource::day($note->title),
            // Our own export marks text by the AI-Assistant – it stays marked on the way back.
            in_array($header['ai_generated'] ?? null, [true, 'true', 'yes', '1', 1], true),
        );
    }

    private static function isNote(string $path): bool
    {
        return preg_match('/\.(md|markdown)$/i', $path) === 1;
    }

    /** `[[Target#Heading|Text]]`, embedded with a `!` in front. */
    private function wikiLink(string $inside, bool $embed, string $dir, ImportContext $context): string
    {
        [$target, $alias] = array_pad(explode('|', $inside, 2), 2, '');
        [$target, $heading] = array_pad(explode('#', $target, 2), 2, '');
        $target = trim($target);
        $label = trim($alias) !== '' && ! ($embed && preg_match('/^\d+(x\d+)?$/', trim($alias)) === 1) ? trim($alias) : ($target.($heading !== '' ? ' › '.ltrim($heading, '^') : ''));
        if ($target === '') {
            return $label;
        }
        $noteId = $this->findNote($target, $dir, $context);
        if ($noteId !== null) {
            return $context->link($noteId, $label);
        }
        $file = $this->findFile($target, $dir, $context);

        return ($file !== null ? $context->embed($file, $embed ? '' : $label) : null) ?? $label;
    }

    private function link(string $target, bool $image, string $label, string $dir, ImportContext $context): ?string
    {
        foreach ([MarkdownSource::resolve($dir, $target), MarkdownSource::resolve('.', $target)] as $path) {
            if (self::isNote($path) && ($noteId = $context->noteAt($path)) !== null) {
                return $context->link($noteId, $label !== '' ? $label : pathinfo($path, PATHINFO_FILENAME));
            }
            if ($context->archive?->has($path)) {
                return $context->embed($path, $image ? $label : ($label !== '' ? $label : basename($path)));
            }
        }

        return null;
    }

    private function findNote(string $target, string $dir, ImportContext $context): ?string
    {
        $name = preg_replace('/\.(md|markdown)$/i', '', $target) ?? $target;
        if (str_contains($name, '/')) {
            return $context->noteAt($name.'.md') ?? $context->noteAt(MarkdownSource::resolve($dir, $name).'.md');
        }
        $this->notesByName ??= self::indexNotes($context);
        $ids = $this->notesByName[mb_strtolower($name)] ?? [];
        // Several notes with that name: the one beside the linking note, else the first.
        $beside = $context->noteAt(($dir === '.' ? '' : $dir.'/').$name.'.md');

        return $beside ?? $ids[0] ?? null;
    }

    /** A file named like that anywhere in the vault – beside the note first, as Obsidian looks. */
    private function findFile(string $target, string $dir, ImportContext $context): ?string
    {
        if ($this->filesByName === null) {
            $this->filesByName = [];
            foreach ($context->archive?->paths() ?? [] as $path) {
                if (! self::isNote($path)) {
                    $this->filesByName[mb_strtolower(basename($path))][] = $path;
                }
            }
        }
        $paths = $this->filesByName[mb_strtolower(basename($target))] ?? [];
        foreach ($paths as $path) {
            if (dirname($path) === $dir || str_ends_with($path, $target)) {
                return $path;
            }
        }

        return $paths[0] ?? null;
    }

    /** @return array<string, list<string>> */
    private static function indexNotes(ImportContext $context): array
    {
        $index = [];
        foreach ($context->notes as $note) {
            $index[mb_strtolower(pathinfo($note->path, PATHINFO_FILENAME))][] = $note->id;
        }

        return $index;
    }

    /**
     * @param  array<string, string|list<string>>  $header
     * @return list<string>
     */
    private static function headerTags(array $header): array
    {
        $tags = $header['tags'] ?? $header['tag'] ?? [];
        $tags = is_array($tags) ? $tags : preg_split('/[\s,]+/', $tags, -1, PREG_SPLIT_NO_EMPTY);

        return array_map(fn (string $tag): string => ltrim($tag, '#'), $tags ?: []);
    }
}
