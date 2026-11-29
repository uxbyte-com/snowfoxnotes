<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Import\MarkdownSource;
use App\Support\ZipStream;

/**
 * The collection as a folder of Markdown files, the way Obsidian keeps a vault –
 * and Notion, Joplin, Logseq or Bear read it:
 *
 * - folders become directories, each note a `.md` file named after its title;
 * - images and attachments go into one directory beside them, linked relatively;
 * - links between notes become links to the files, labels `tags` in the header,
 *   creation and change date go into the header and onto the file, the
 *   calendar day as `date`, and `ai_generated: true` when the AI-Assistant
 *   wrote into the note (the AI Act wants generated text to stay recognizable).
 *
 * Only standard Markdown links, no `[[wikilinks]]`: Obsidian reads both, the
 * others only these.
 */
final readonly class MarkdownExport
{
    public function __construct(private NoteExporter $exporter) {}

    public function write(ZipStream $zip, ExportCollection $collection): void
    {
        $attachments = NoteExporter::segment(__('Anhänge'), 'Anhänge');
        $folders = $collection->folderPaths([$attachments]);

        // Every path first – a link needs its target before that is written.
        $notes = [];
        $taken = [];
        foreach ($collection->notes as $note) {
            $dir = implode('/', $note->folder_id !== null ? ($folders[$note->folder_id] ?? []) : []);
            $taken[$dir] ??= [];
            $notes[$note->id] = ($dir !== '' ? $dir.'/' : '').ExportCollection::unique($this->exporter->fileName($note), $taken[$dir], '.md').'.md';
        }
        $files = [];
        $takenFiles = [];
        foreach ($collection->notes as $note) {
            foreach ($collection->filesOf($note) as $file) {
                $files[$file->id] ??= $attachments.'/'.self::fileName($file, $takenFiles);
            }
        }

        foreach ($collection->notes as $note) {
            $zip->addText($notes[$note->id], $this->markdown($note, $notes, $files, $collection), $note->updated_at?->getTimestamp());
        }
        foreach ($files as $id => $path) {
            $file = $collection->file($id);
            $zip->addFile($path, (string) $file?->absolutePath(), $file?->created_at?->getTimestamp());
        }
    }

    /**
     * @param  array<string, string>  $notes  note id => path in the archive
     * @param  array<string, string>  $files  file id => path in the archive
     */
    private function markdown(Note $note, array $notes, array $files, ExportCollection $collection): string
    {
        $dir = dirname($notes[$note->id]);
        $body = MarkdownSource::outsideCode($note->markdown, function (string $part) use ($dir, $notes, $files, $collection): string {
            $part = (string) preg_replace_callback('/\[\[([\w-]+)\|([^\]]*)\]\]/u', fn (array $m): string => isset($notes[$m[1]])
                ? '['.$m[2].']('.self::relative($dir, $notes[$m[1]]).')'
                : $m[2], $part);
            $part = (string) preg_replace('/\[(@[^\]]*)\]\(person:[\w-]+\)/u', '$1', $part);

            return (string) preg_replace_callback('/(!?)\[([^\]]*)\]\((?:bild|datei):([\w-]+)\)/', fn (array $m): string => isset($files[$m[3]])
                ? $m[1].'['.($m[2] !== '' || $m[1] === '!' ? $m[2] : $collection->file($m[3])?->name).']('.self::relative($dir, $files[$m[3]]).')'
                : $m[2], $part);
        });
        $pdf = $note->pdf_file_id !== null ? $collection->file($note->pdf_file_id) : null;
        if ($pdf !== null && isset($files[$pdf->id])) {
            $body = '['.$pdf->name.']('.self::relative($dir, $files[$pdf->id]).')'."\n\n".$body;
        }

        return $this->header($note, pathinfo($notes[$note->id], PATHINFO_FILENAME)).trim($body)."\n";
    }

    /** The properties Obsidian shows above the note – the title only where the file name could not carry it. */
    private function header(Note $note, string $fileName): string
    {
        $lines = ['---'];
        $title = trim($note->title);
        if ($title !== '' && $title !== $fileName) {
            $lines[] = 'title: '.self::quote($title);
        }
        // Labels have no spaces (Label::normalize) – as tags in Obsidian.
        $tags = $note->tags();
        if ($tags !== []) {
            $lines[] = 'tags:';
            foreach ($tags as $tag) {
                $lines[] = '  - '.(preg_match('/^[\p{L}\p{N}_\/-]+$/u', $tag) === 1 ? $tag : self::quote($tag));
            }
        }
        // The day of the calendar – Obsidian shows it as a date property.
        if ($note->date !== null) {
            $lines[] = 'date: '.$note->date;
        }
        if ($note->ai_text_at !== null) {
            $lines[] = 'ai_generated: true';
        }
        $lines[] = 'created: '.$note->created_at?->format('Y-m-d\TH:i:s');
        $lines[] = 'updated: '.$note->updated_at?->format('Y-m-d\TH:i:s');
        $lines[] = '---';

        return implode("\n", $lines)."\n\n";
    }

    /**
     * The file's name in the attachment directory – unique there.
     *
     * @param  array<string, true>  $taken
     */
    private static function fileName(StoredFile $file, array &$taken): string
    {
        $extension = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
        $extension = preg_match('/^[a-z0-9]{1,8}$/', $extension) === 1 ? '.'.$extension : '';
        $base = NoteExporter::segment($extension !== '' ? pathinfo($file->name, PATHINFO_FILENAME) : $file->name, __('Datei'));

        return ExportCollection::unique($base, $taken, $extension).$extension;
    }

    /** The way from one directory of the archive to a file in it, as a link target. */
    private static function relative(string $fromDir, string $target): string
    {
        $from = $fromDir === '.' ? [] : explode('/', $fromDir);
        $to = explode('/', $target);
        while ($from !== [] && count($to) > 1 && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }
        // Only what would end the link – letters stay readable.
        $encode = fn (string $part): string => strtr($part, ['%' => '%25', ' ' => '%20', '(' => '%28', ')' => '%29', '[' => '%5B', ']' => '%5D', '#' => '%23', '^' => '%5E']);

        return implode('/', [...array_fill(0, count($from), '..'), ...array_map($encode, $to)]);
    }

    private static function quote(string $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
