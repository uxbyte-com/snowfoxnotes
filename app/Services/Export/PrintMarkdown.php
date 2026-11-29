<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Models\StoredFile;
use App\Services\Access\FolderAccess;
use App\Support\Day;
use App\Support\Format;
use App\Support\Text\DatedTasks;
use App\Support\Text\Markdown;
use Illuminate\Support\Str;

/**
 * Markdown → HTML for the print view, with this app's peculiarities. The
 * browser's print dialog offers "Save as PDF" and gives clean typography.
 */
final readonly class PrintMarkdown
{
    /** Placeholders for `==highlight==` – real <mark> tags would be escaped with the note's raw HTML. */
    private const MARK_OPEN = "\u{E000}";

    private const MARK_CLOSE = "\u{E001}";

    /** The same for the day of a task. */
    private const DAY_OPEN = "\u{E002}";

    private const DAY_CLOSE = "\u{E003}";

    public function html(string $markdown): string
    {
        // Paper cannot fold: blocks to reveal print open, under their bold title.
        $markdown = Markdown::spoilersAsQuotes($markdown);
        // A task's day reads as on the calendar: `>2026-11-12` → „12. Nov“.
        $markdown = preg_replace_callback(
            DatedTasks::DAY,
            fn (array $m): string => Day::valid($m[1]) !== null ? self::DAY_OPEN.Day::short($m[1]).self::DAY_CLOSE : $m[0],
            $markdown,
        ) ?? $markdown;
        // [[id|label]] → label, @mentions → name, files → links.
        $markdown = preg_replace('/\[\[[^\]|]+\|([^\]]*)\]\]/u', '**$1**', $markdown) ?? $markdown;
        $markdown = preg_replace('/\[\[([^\]]+)\]\]/u', '**$1**', $markdown) ?? $markdown;
        $markdown = preg_replace('/(?<![=])==(?=\S)(.+?)(?<=\S)==/u', self::MARK_OPEN.'$1'.self::MARK_CLOSE, $markdown) ?? $markdown;
        $markdown = preg_replace('/\[(@[^\]]*)\]\(person:[\w-]+\)/u', '**$1**', $markdown) ?? $markdown;
        $markdown = preg_replace_callback('/(!?)\[([^\]]*)\]\((bild|datei):([\w-]+)\)/', function (array $m): string {
            $file = StoredFile::find($m[4]);
            // A file of a note the person may not see: not even its name.
            if ($file === null || ! app(FolderAccess::class)->canSeeFile($file->id)) {
                return $m[2];
            }

            return $m[1] === '!'
                ? '!['.$m[2].']('.$file->url().')'
                : '['.($m[2] ?: $file->name).' ('.Format::bytes($file->size).')]('.$file->url().')';
        }, $markdown) ?? $markdown;

        // Raw HTML from a note is escaped, dangerous links are dropped.
        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);

        return str_replace(
            [self::MARK_OPEN, self::MARK_CLOSE, self::DAY_OPEN, self::DAY_CLOSE],
            ['<mark>', '</mark>', '<span class="day">', '</span>'],
            $html,
        );
    }
}
