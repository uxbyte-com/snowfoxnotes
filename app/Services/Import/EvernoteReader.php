<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Exceptions\ImportRejected;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use XMLReader;

/**
 * Evernote's ENEX files – one notebook each, or several in a ZIP (each then
 * becomes a folder named like its file).
 *
 * An ENEX file holds the notes with their files inside, base64-encoded, and can
 * be hundreds of megabytes. Planning streams through it once and writes every
 * note into a file of its own in the working directory; reading then only
 * opens that one. Tags become labels, the dates of the note stay.
 *
 * XML from outside: no network access, no entity expansion (LIBXML_NONET,
 * no LIBXML_NOENT) – an ENEX file cannot make the server fetch or read anything.
 * Entities of its own are refused before parsing: Evernote never declares any,
 * and with LIBXML_PARSEHUGE only the libxml of the server would stand between a
 * few kilobytes of nested entities ("billion laughs") and all of its memory.
 */
final class EvernoteReader implements ImportReader
{
    private const FLAGS = LIBXML_NONET | LIBXML_PARSEHUGE | LIBXML_COMPACT;

    /** How far to look for the root element – a prologue longer than this is no Evernote export. */
    private const PROLOGUE_BYTES = 1024 * 1024;

    private const EXTENSIONS = [
        'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'application/pdf' => 'pdf', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/x-m4a' => 'm4a', 'audio/mp4' => 'm4a',
        'video/mp4' => 'mp4', 'text/plain' => 'txt',
    ];

    public function plan(ImportContext $context): array
    {
        $dir = $context->workDir.'/notes';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $notes = [];
        foreach ($this->sources($context) as [$file, $folder]) {
            self::assertNoOwnEntities($file);
            $reader = XMLReader::open($file, null, self::FLAGS);
            if ($reader === false) {
                throw new ImportRejected(__('Die Evernote-Datei lässt sich nicht lesen.'));
            }
            $found = $reader->read();
            while ($found) {
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'note') {
                    $xml = $reader->readOuterXml();
                    $path = 'notes/'.count($notes).'.xml';
                    file_put_contents($context->workDir.'/'.$path, $xml);
                    preg_match('#<title>(.*?)</title>#s', $xml, $title);
                    $notes[] = new PlannedNote($context->newNoteId(), $path, trim(html_entity_decode($title[1] ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8')), $folder);
                    $found = $reader->next();

                    continue;
                }
                $found = $reader->read();
            }
            $reader->close();
        }

        return $notes;
    }

    public function read(PlannedNote $note, ImportContext $context): ImportedNote
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML((string) file_get_contents($context->workDir.'/'.$note->path), self::FLAGS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded || ! $document->documentElement instanceof DOMElement) {
            throw new ImportRejected(__('Die Notiz lässt sich nicht lesen.'));
        }
        $root = $document->documentElement;

        // The note's files by the hash its text names them with.
        $files = [];
        foreach ($root->getElementsByTagName('resource') as $resource) {
            $bytes = base64_decode((string) preg_replace('/\s+/', '', self::text($resource, 'data')), true);
            if (! is_string($bytes) || $bytes === '') {
                continue;
            }
            $mime = strtolower(self::text($resource, 'mime'));
            $name = self::text($resource, 'file-name');
            $files[md5($bytes)] = [$bytes, $name !== '' ? basename($name) : __('Anhang').'.'.(self::EXTENSIONS[$mime] ?? 'bin')];
        }
        $used = [];
        $converter = new EnmlConverter(function (string $hash) use ($files, $context, &$used): ?string {
            if (! isset($files[$hash])) {
                return null;
            }
            $used[$hash] = true;

            return $context->embedBytes($files[$hash][0], $files[$hash][1]);
        });
        $markdown = $converter->convert(self::text($root, 'content'));
        // Files the text does not show still belong to the note.
        foreach (array_diff_key($files, $used) as [$bytes, $name]) {
            $markdown .= "\n".$context->embedBytes($bytes, $name)."\n";
        }
        $tags = [];
        foreach ($root->getElementsByTagName('tag') as $tag) {
            $tags[] = trim($tag->textContent);
        }

        return new ImportedNote(
            $note->title,
            $markdown,
            array_values(array_filter($tags)),
            self::time(self::text($root, 'created')),
            self::time(self::text($root, 'updated')),
        );
    }

    /** @throws ImportRejected when the file declares entities in front of its root element */
    private static function assertNoOwnEntities(string $file): void
    {
        $head = (string) @file_get_contents($file, length: self::PROLOGUE_BYTES);
        // Evernote writes UTF-8. In any other encoding libxml would read – UTF-16, UTF-7 – the words below
        // look different, and a declared entity would slip past the search for them.
        $declared = preg_match('/^(?:\xEF\xBB\xBF)?<\?xml[^>]*\bencoding\s*=\s*["\']([^"\']+)["\']/i', $head, $m) === 1 ? strtolower($m[1]) : 'utf-8';
        if (str_contains(substr($head, 0, 4096), "\0") || ! in_array($declared, ['utf-8', 'utf8'], true)) {
            throw new ImportRejected(__('Die Evernote-Datei ist nicht in UTF-8 geschrieben – so exportiert Evernote nicht.'));
        }
        $root = stripos($head, '<en-export');
        $prologue = $root !== false ? substr($head, 0, $root) : $head;
        if (stripos($prologue, '<!ENTITY') !== false) {
            throw new ImportRejected(__('Die Evernote-Datei enthält eigene XML-Entitäten – so etwas exportiert Evernote nicht.'));
        }
    }

    /**
     * The ENEX files: the upload itself, or every one in the ZIP – those copied out first.
     *
     * @return list<array{0: string, 1: list<string>}> file and the folder its notes go to
     */
    private function sources(ImportContext $context): array
    {
        if ($context->archive === null) {
            return [[$context->package, []]];
        }
        $dir = $context->workDir.'/enex';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $sources = [];
        foreach ($context->archive->paths() as $n => $path) {
            if (! str_ends_with(strtolower($path), '.enex')) {
                continue;
            }
            $target = $dir.'/'.$n.'.enex';
            $out = fopen($target, 'wb');
            $in = $context->archive->stream($path);
            stream_copy_to_stream($in, $out ?: throw new ImportRejected(__('Die Evernote-Datei lässt sich nicht lesen.')));
            fclose($out);
            fclose($in);
            $sources[] = [$target, [pathinfo($path, PATHINFO_FILENAME)]];
        }

        return $sources;
    }

    private static function text(DOMElement $parent, string $tag): string
    {
        return trim((string) $parent->getElementsByTagName($tag)->item(0)?->textContent);
    }

    /** `20240115T093000Z` */
    private static function time(string $value): ?int
    {
        $date = DateTimeImmutable::createFromFormat('Ymd\THis\Z', $value, new DateTimeZone('UTC'));

        return $date !== false ? $date->getTimestamp() : null;
    }
}
