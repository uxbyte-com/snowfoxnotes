<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Models\Note;
use App\Models\StoredFile;
use App\Support\ZipStream;
use Carbon\CarbonInterface;

/**
 * The collection as ENEX – the format Evernote exports, and Evernote, Apple
 * Notes (on the Mac), Joplin and others import.
 *
 * ENEX knows no folders: each folder becomes a file of its own, named after
 * its path ("Projekte - Haus.enex") – an import makes a notebook of each.
 * Images and attachments travel inside, Base64 next to the text. Text by the
 * AI-Assistant is marked in the note attributes, as application data. A file is
 * written to disk first: the ZIP needs size and checksum before the data.
 */
final readonly class EnexExport
{
    public function write(ZipStream $zip, ExportCollection $collection): void
    {
        $folders = $collection->folderPaths();
        $groups = [];
        foreach ($collection->notes as $note) {
            $groups[$note->folder_id !== null && isset($folders[$note->folder_id]) ? $note->folder_id : ''][] = $note;
        }
        // In the order of the sidebar, notes without a folder first.
        $order = ['' => 0];
        foreach (array_keys($folders) as $position => $id) {
            $order[$id] = $position + 1;
        }
        uksort($groups, fn (string $a, string $b): int => $order[$a] <=> $order[$b]);

        $taken = [];
        foreach ($groups as $folderId => $notes) {
            $name = $folderId !== '' ? implode(' - ', $folders[$folderId]) : __('Ohne Ordner');
            $path = tempnam(sys_get_temp_dir(), 'enex');
            try {
                $this->file($path, $notes, $collection);
                $latest = max(array_map(fn (Note $note): int => (int) $note->updated_at?->getTimestamp(), $notes));
                $zip->addFile(ExportCollection::unique(NoteExporter::segment($name, 'Snowfox'), $taken, '.enex').'.enex', $path, $latest);
            } finally {
                @unlink($path);
            }
        }
    }

    /** @param  list<Note>  $notes */
    private function file(string $path, array $notes, ExportCollection $collection): void
    {
        $out = fopen($path, 'wb');
        if ($out === false) {
            throw new \RuntimeException('ENEX file cannot be written: '.$path);
        }
        fwrite($out, '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<!DOCTYPE en-export SYSTEM "http://xml.evernote.com/pub/evernote-export4.dtd">'."\n"
            .'<en-export export-date="'.self::time(now()).'" application="Snowfox Notes" version="'.EnmlWriter::escape((string) config('notes.version')).'">'."\n");
        foreach ($notes as $note) {
            $this->note($out, $note, $collection);
        }
        fwrite($out, '</en-export>'."\n");
        fclose($out);
    }

    /** @param  resource  $out */
    private function note($out, Note $note, ExportCollection $collection): void
    {
        $resources = [];
        foreach ($collection->filesOf($note) as $file) {
            if (is_file($file->absolutePath())) {
                $resources[$file->id] = ['file' => $file, 'hash' => (string) md5_file($file->absolutePath()), 'mime' => $file->mime];
            }
        }
        $writer = new EnmlWriter(fn (string $id): ?array => isset($resources[$id]) ? ['hash' => $resources[$id]['hash'], 'mime' => $resources[$id]['mime']] : null);
        $content = $writer->enml($note->markdown, $note->pdf_file_id);

        fwrite($out, '<note><title>'.EnmlWriter::escape(mb_substr($note->displayTitle(), 0, 255)).'</title>'
            // A CDATA section ends at the first "]]>" – one inside is split in two.
            .'<content><![CDATA['.str_replace(']]>', ']]]]><![CDATA[>', $content).']]></content>'
            .($note->created_at !== null ? '<created>'.self::time($note->created_at).'</created>' : '')
            .($note->updated_at !== null ? '<updated>'.self::time($note->updated_at).'</updated>' : ''));
        foreach ($note->tags() as $tag) {
            fwrite($out, '<tag>'.EnmlWriter::escape(mb_substr($tag, 0, 100)).'</tag>');
        }
        fwrite($out, '<note-attributes>'
            .($note->author !== '' ? '<author>'.EnmlWriter::escape($note->author).'</author>' : '')
            .($note->ai_text_at !== null ? '<application-data key="ai-generated">true</application-data>' : '')
            .'</note-attributes>'."\n");
        foreach ($resources as $resource) {
            $this->resource($out, $resource['file']);
        }
        fwrite($out, '</note>'."\n");
    }

    /** @param  resource  $out */
    private function resource($out, StoredFile $file): void
    {
        fwrite($out, '<resource><data encoding="base64">'."\n");
        $in = fopen($file->absolutePath(), 'rb');
        if ($in !== false) {
            // Pieces divisible by three – Base64 of the whole is then the pieces' Base64 joined.
            while (! feof($in)) {
                $piece = fread($in, 57 * 4096);
                if ($piece === false || $piece === '') {
                    break;
                }
                fwrite($out, chunk_split(base64_encode($piece), 76, "\n"));
            }
            fclose($in);
        }
        fwrite($out, '</data><mime>'.EnmlWriter::escape($file->mime).'</mime>'
            .($file->width !== null ? '<width>'.$file->width.'</width>' : '')
            .($file->height !== null ? '<height>'.$file->height.'</height>' : '')
            .'<resource-attributes><file-name>'.EnmlWriter::escape($file->name).'</file-name></resource-attributes></resource>'."\n");
    }

    /** ENEX times are UTC: 20240102T093000Z. */
    private static function time(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Ymd\THis\Z');
    }
}
