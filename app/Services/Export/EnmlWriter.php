<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Services\Import\MarkdownSource;
use App\Support\Text\Markdown;
use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Support\Str;

/**
 * Markdown from the storage format → ENML, the XHTML subset Evernote keeps
 * notes in. The counterpart of App\Services\Import\EnmlConverter.
 *
 * Only elements ENML allows get through, with only the attributes this app
 * writes itself; checklists become `<en-todo>`, highlights the marker
 * Evernote uses, images and attachments `<en-media>` – the file itself goes
 * into the ENEX as resource next to the text.
 */
final readonly class EnmlWriter
{
    /** Kept as they are. */
    private const ELEMENTS = [
        'a', 'b', 'blockquote', 'br', 'code', 'dd', 'del', 'div', 'dl', 'dt', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'i', 'img', 'ins', 'kbd', 'li', 'ol', 'p', 'pre', 's', 'span', 'strike', 'strong', 'sub', 'sup',
        'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
    ];

    /** Left out with everything inside – the rest of unknown elements keeps its text. */
    private const DROPPED = ['script', 'style', 'iframe', 'object', 'embed', 'applet', 'form', 'button', 'select', 'textarea', 'noscript', 'head', 'title', 'meta', 'link', 'base', 'frame', 'frameset', 'svg', 'math'];

    private const EMPTY = ['br', 'hr', 'img', 'en-media', 'en-todo'];

    private const HIGHLIGHT = '--en-highlight:yellow;background-color: rgb(255, 239, 158);';

    /** @param  Closure(string): ?array{hash: string, mime: string}  $media  file id → what `<en-media>` names it by, null if missing */
    public function __construct(private Closure $media) {}

    /** The whole `content` of an ENEX note, `$pdf` (a file id) at the top. */
    public function enml(string $markdown, ?string $pdf = null): string
    {
        // Evernote cannot fold: blocks to reveal arrive open, under their bold title.
        $markdown = MarkdownSource::outsideCode($markdown, fn (string $part): string => (string) preg_replace(
            ['/\[\[[\w-]+\|([^\]]*)\]\]/u', '/\[(@[^\]]*)\]\(person:[\w-]+\)/u', '/(?<![=])==(?=\S)(.+?)(?<=\S)==/u'],
            ['$1', '$1', '<mark>$1</mark>'],
            Markdown::spoilersAsQuotes($part),
        ));
        if ($pdf !== null) {
            $markdown = '[](datei:'.$pdf.")\n\n".$markdown;
        }
        // Raw HTML from the note may pass – only what ENML allows comes out below.
        $html = Str::markdown($markdown, ['html_input' => 'allow', 'allow_unsafe_links' => false]);

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = null;
        foreach ($document->childNodes as $node) {
            if ($node instanceof DOMElement) {
                $root = $node;
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="no"?>'."\n"
            .'<!DOCTYPE en-note SYSTEM "http://xml.evernote.com/pub/enml2.dtd">'."\n"
            .'<en-note>'.($root !== null ? $this->children($root) : '').'</en-note>';
    }

    private function children(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= $this->node($child);
        }

        return $out;
    }

    private function node(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return self::escape($node->data);
        }
        if (! $node instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($node->tagName);

        return match (true) {
            in_array($tag, self::DROPPED, true) => '',
            $tag === 'input' => $node->getAttribute('type') === 'checkbox' ? self::element('en-todo', ['checked' => $node->hasAttribute('checked') ? 'true' : 'false']) : '',
            $tag === 'mark' => self::element('span', ['style' => self::HIGHLIGHT], $this->children($node)),
            $tag === 'img' => $this->image($node),
            $tag === 'a' => $this->link($node),
            in_array($tag, self::ELEMENTS, true) => self::element($tag, array_filter([
                'colspan' => in_array($tag, ['td', 'th'], true) ? $node->getAttribute('colspan') : '',
                'rowspan' => in_array($tag, ['td', 'th'], true) ? $node->getAttribute('rowspan') : '',
                'start' => $tag === 'ol' ? $node->getAttribute('start') : '',
            ], fn (string $value): bool => preg_match('/^\d{1,4}$/', $value) === 1), $this->children($node)),
            default => $this->children($node),
        };
    }

    private function image(DOMElement $image): string
    {
        $src = $image->getAttribute('src');
        if (preg_match('/^bild:([\w-]+)$/', $src, $m) === 1) {
            return $this->media($m[1]) ?? self::escape($image->getAttribute('alt'));
        }
        if (preg_match('#^https?://#i', $src) === 1) {
            return self::element('img', array_filter(['src' => $src, 'alt' => $image->getAttribute('alt')], fn (string $value): bool => $value !== ''));
        }

        return self::escape($image->getAttribute('alt'));
    }

    private function link(DOMElement $link): string
    {
        $href = $link->getAttribute('href');
        if (preg_match('/^datei:([\w-]+)$/', $href, $m) === 1) {
            return $this->media($m[1]) ?? $this->children($link);
        }
        if (preg_match('#^(https?://|mailto:)#i', $href) === 1) {
            return self::element('a', ['href' => $href], $this->children($link));
        }

        return $this->children($link);
    }

    private function media(string $fileId): ?string
    {
        $file = ($this->media)($fileId);

        return $file !== null ? self::element('en-media', ['hash' => $file['hash'], 'type' => $file['mime']]) : null;
    }

    /** @param  array<string, string>  $attributes */
    private static function element(string $tag, array $attributes, string $inner = ''): string
    {
        $open = '<'.$tag;
        foreach ($attributes as $name => $value) {
            $open .= ' '.$name.'="'.self::escape($value).'"';
        }

        return in_array($tag, self::EMPTY, true) ? $open.'/>' : $open.'>'.$inner.'</'.$tag.'>';
    }

    /** Text for XML – without the control characters XML 1.0 does not allow at all. */
    public static function escape(string $text): string
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
