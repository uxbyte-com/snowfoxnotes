<?php

declare(strict_types=1);

namespace App\Services\Import;

use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Evernote's note format (ENML, a kind of XHTML) as Markdown in the app's
 * storage format: headings, emphasis, lists and checklists (`<en-todo>`),
 * tables, code blocks, quotes, highlights – and `<en-media>`, the files of the
 * note, which $media turns into an image or an attachment by their hash.
 *
 * Evernote writes one `<div>` per line; each becomes a paragraph of its own.
 */
final class EnmlConverter
{
    private const BLOCKS = ['div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'table', 'pre', 'blockquote', 'hr', 'en-note', 'body', 'center', 'section', 'article', 'en-media', 'en-crypt'];

    /** @param  Closure(string): ?string  $media  hash => Markdown for the file */
    public function __construct(private readonly Closure $media) {}

    public function convert(string $enml): string
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // The HTML parser is lenient: ENML names entities (&nbsp;) only its DTD knows.
        $document->loadHTML('<?xml encoding="UTF-8"><body>'.(string) preg_replace('/<\?xml[^>]*>|<!DOCTYPE[^>]*>/i', '', $enml).'</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $document->getElementsByTagName('body')->item(0);

        return $body !== null ? trim((string) preg_replace("/\n{3,}/", "\n\n", $this->blocks($body)))."\n" : '';
    }

    /** The children of an element as blocks, separated by blank lines. */
    private function blocks(DOMNode $parent): string
    {
        $blocks = [];
        $inline = '';
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && in_array($child->tagName, self::BLOCKS, true)) {
                $blocks[] = $inline;
                $inline = '';
                $blocks[] = $this->block($child);
            } else {
                $inline .= $this->inline($child);
            }
        }
        $blocks[] = $inline;

        return implode("\n\n", array_filter(array_map(fn (string $block): string => trim($block, " \t"), $blocks), fn (string $block): bool => trim($block) !== ''));
    }

    private function block(DOMElement $element): string
    {
        $tag = $element->tagName;
        if (preg_match('/^h([1-6])$/', $tag, $m) === 1) {
            return str_repeat('#', (int) $m[1]).' '.$this->line($element);
        }

        return match ($tag) {
            'ul', 'ol' => $this->listOf($element, $tag === 'ol'),
            'table' => $this->table($element),
            'pre' => $this->code($element->textContent),
            'blockquote' => implode("\n", array_map(fn (string $line): string => rtrim('> '.$line), explode("\n", $this->blocks($element)))),
            'hr' => '---',
            'en-media' => ($this->media)(strtolower($element->getAttribute('hash'))) ?? '',
            'en-crypt' => '*'.__('(verschlüsselter Text – in Evernote zu öffnen)').'*',
            'li' => $this->blocks($element),
            default => $this->container($element),
        };
    }

    /** A div or paragraph – or Evernote's code block, or a line with a checkbox. */
    private function container(DOMElement $element): string
    {
        if (str_contains($element->getAttribute('style'), '-en-codeblock')) {
            return $this->code(implode("\n", array_map(fn (DOMNode $line): string => $line->textContent, iterator_to_array($element->childNodes))));
        }
        $first = $this->firstElement($element);
        if ($first?->tagName === 'en-todo') {
            return '- ['.($first->getAttribute('checked') === 'true' ? 'x' : ' ').'] '.trim($this->line($element));
        }

        return $this->blocks($element);
    }

    private function listOf(DOMElement $list, bool $ordered): string
    {
        $items = [];
        $number = 1;
        foreach ($list->childNodes as $item) {
            if (! $item instanceof DOMElement || $item->tagName !== 'li') {
                continue;
            }
            $first = $this->firstElement($item);
            $todo = $first?->tagName === 'en-todo' ? '['.($first->getAttribute('checked') === 'true' ? 'x' : ' ').'] ' : '';
            $marker = $ordered ? ($number++).'. ' : '- ';
            // A list item stays tight: its text and a list inside it without a blank line between.
            $lines = explode("\n", (string) preg_replace("/\n{2,}/", "\n", $this->blocks($item)));
            $indent = str_repeat(' ', strlen($marker));
            $items[] = $marker.$todo.array_shift($lines).implode('', array_map(fn (string $line): string => "\n".($line !== '' ? $indent.$line : ''), $lines));
        }

        return implode("\n", $items);
    }

    private function table(DOMElement $table): string
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($cell->tagName, ['td', 'th'], true)) {
                    // Pipes are escaped already (escape()) – the table stays whole.
                    $cells[] = trim((string) preg_replace('/\s+/u', ' ', $this->line($cell)));
                }
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }
        if ($rows === []) {
            return '';
        }
        $width = max(array_map(count(...), $rows));
        $line = fn (array $cells): string => '| '.implode(' | ', array_pad($cells, $width, '')).' |';

        return implode("\n", [$line(array_shift($rows)), '|'.str_repeat(' --- |', $width), ...array_map($line, $rows)]);
    }

    private function code(string $text): string
    {
        $fence = str_contains($text, '```') ? '~~~' : '```';

        return $fence."\n".rtrim(str_replace("\u{00A0}", ' ', $text))."\n".$fence;
    }

    /** The inline content of an element on one line – blocks inside are joined by spaces. */
    private function line(DOMElement $element): string
    {
        return trim((string) preg_replace('/\s*\n+\s*/', ' ', $this->blocks($element)));
    }

    private function inline(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return self::escape((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $node->data));
        }
        if (! $node instanceof DOMElement) {
            return '';
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= $child instanceof DOMElement && in_array($child->tagName, self::BLOCKS, true) ? ' '.$this->line($child).' ' : $this->inline($child);
        }
        $style = $node->getAttribute('style');

        return match ($node->tagName) {
            'br' => "\n",
            'b', 'strong' => self::wrap($inner, '**', '**'),
            'i', 'em' => self::wrap($inner, '*', '*'),
            'u' => self::wrap($inner, '<u>', '</u>'),
            's', 'strike', 'del' => self::wrap($inner, '~~', '~~'),
            'code' => self::wrap(str_replace('`', '', $node->textContent), '`', '`'),
            'a' => $this->anchor($node, $inner),
            'img' => preg_match('#^https?://#i', $node->getAttribute('src')) === 1 ? '![]('.$node->getAttribute('src').')' : '',
            'en-todo' => '',
            default => str_contains($style, '--en-highlight') || preg_match('/background(-color)?\s*:\s*(?!\s*(transparent|#fff\b|#ffffff|white|rgb\(255,\s*255,\s*255\)))/i', $style) === 1
                ? self::wrap($inner, '==', '==')
                : $inner,
        };
    }

    private function anchor(DOMElement $anchor, string $text): string
    {
        $href = trim($anchor->getAttribute('href'));
        if (preg_match('#^(https?:|mailto:)#i', $href) !== 1) {
            return $text;
        }
        $text = trim($text) !== '' ? trim($text) : $href;

        return '['.$text.']('.str_replace([' ', ')'], ['%20', '%29'], $href).')';
    }

    private function firstElement(DOMNode $node): ?DOMElement
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                return $child->tagName === 'div' || $child->tagName === 'span' ? ($this->firstElement($child) ?? $child) : $child;
            }
            if ($child instanceof DOMText && trim($child->data) !== '') {
                return null;
            }
        }

        return null;
    }

    /** Marks around the text, the spaces outside – `** a**` is no emphasis in Markdown. */
    private static function wrap(string $inner, string $open, string $close): string
    {
        if (trim($inner) === '') {
            return $inner;
        }
        $lead = substr($inner, 0, strlen($inner) - strlen(ltrim($inner)));
        $trail = substr($inner, strlen(rtrim($inner)));

        return $lead.$open.trim($inner).$close.$trail;
    }

    /** Characters Markdown would read as formatting. */
    private static function escape(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_\[\]<>|~=])/', '\\\\$1', $text);
    }
}
