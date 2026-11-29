<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Support\Day;

/**
 * Text work on Markdown from other apps, shared by the readers.
 *
 * Code stays untouched: a `[[link]]` or `#tag` inside a code block is code,
 * not a link or a label.
 */
final class MarkdownSource
{
    /** Fenced blocks and inline code – kept as they are. */
    private const CODE = '/(^|\n)(```|~~~)[^\n]*\n.*?(\n\2[^\S\n]*(?=\n|$)|$)|`[^`\n]+`/s';

    /** `![alt](target "title")` and `[text](target)` – target without spaces, or in <angle brackets>. */
    private const LINK = '/(!?)\[((?:[^\[\]]|\[[^\]]*\])*)\]\((<[^>]+>|[^)\s]+)(?:\s+"[^"]*")?\)/u';

    /**
     * Applies $change to everything outside code.
     *
     * @param  callable(string): string  $change
     */
    public static function outsideCode(string $markdown, callable $change): string
    {
        $result = '';
        $offset = 0;
        preg_match_all(self::CODE, $markdown, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$code, $at]) {
            $result .= $change(substr($markdown, $offset, $at - $offset)).$code;
            $offset = $at + strlen($code);
        }

        return $result.$change(substr($markdown, $offset));
    }

    /**
     * Rewrites Markdown links and images whose target is a file in the export.
     * $resolve gets the decoded target, whether it is an image, and the text –
     * and returns the replacement, or null to leave the link as it is.
     *
     * @param  callable(string, bool, string): ?string  $resolve
     */
    public static function links(string $text, callable $resolve): string
    {
        return (string) preg_replace_callback(self::LINK, static function (array $m) use ($resolve): string {
            $target = trim($m[3], '<>');
            if (preg_match('#^([a-z][a-z0-9+.-]*:|//|\#)#i', $target) === 1) {
                return $m[0];
            }

            return $resolve(rawurldecode(explode('#', $target)[0]), $m[1] === '!', $m[2]) ?? $m[0];
        }, $text);
    }

    /** `a/b/../c` → `a/c`, relative to the folder of the note that links. */
    public static function resolve(string $fromDir, string $target): string
    {
        $parts = [];
        $start = str_starts_with($target, '/') ? [] : explode('/', $fromDir === '.' ? '' : $fromDir);
        foreach ([...$start, ...explode('/', $target)] as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /**
     * The header between `---` lines at the very top, as a small subset of YAML:
     * `key: value`, `key: [a, b]` and lists of `- item` lines.
     *
     * @return array{0: array<string, string|list<string>>, 1: string} header and the text after it
     */
    public static function frontMatter(string $markdown): array
    {
        if (preg_match('/^---[^\S\n]*\n(.*?)\n---[^\S\n]*(\n|$)/s', $markdown, $m) !== 1) {
            return [[], $markdown];
        }
        $values = [];
        $key = null;
        foreach (explode("\n", $m[1]) as $line) {
            if ($key !== null && preg_match('/^\s+-\s*(.*)$/', $line, $item) === 1) {
                $values[$key] = [...(array) ($values[$key] === '' ? [] : $values[$key]), self::unquote($item[1])];

                continue;
            }
            if (preg_match('/^([A-Za-z_][\w -]*):\s*(.*)$/u', $line, $pair) !== 1) {
                continue;
            }
            $key = strtolower(trim($pair[1]));
            $value = trim($pair[2]);
            $values[$key] = str_starts_with($value, '[') && str_ends_with($value, ']')
                ? array_values(array_filter(array_map(self::unquote(...), explode(',', substr($value, 1, -1))), fn (string $v): bool => $v !== ''))
                : self::unquote($value);
        }

        return [$values, substr($markdown, strlen($m[0]))];
    }

    /** A date from a header or a property – null when it is none. */
    public static function time(mixed $value): ?int
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $time = strtotime(trim($value));

        return $time !== false && $time > 0 ? $time : null;
    }

    /** `2026-11-04` – also from the start of `2026-11-04T09:30` or `2026-11-04 Montag`; anything else is no day. */
    public static function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\s*(\d{4}-\d{2}-\d{2})(?![\d-])/', $value, $m) === 1 ? Day::valid($m[1]) : null;
    }

    /** The text without a first heading that only repeats the title. */
    public static function withoutTitleHeading(string $markdown, string $title): string
    {
        $markdown = ltrim($markdown, "\n");
        if (preg_match('/^#\s+(.+?)\s*#*\s*(\n|$)/u', $markdown, $m) === 1 && mb_strtolower(trim($m[1])) === mb_strtolower(trim($title))) {
            return ltrim(substr($markdown, strlen($m[0])), "\n");
        }

        return $markdown;
    }

    /**
     * A block to reveal as Snowfox stores it: a collapsed callout with the
     * hidden part quoted below. Indented like its first line, it is moved
     * left by that much first; runs of empty lines become one.
     */
    public static function spoiler(string $title, string $body): string
    {
        $body = (string) preg_replace(["/^[^\\S\n]+$/m", "/\n{3,}/"], ['', "\n\n"], trim($body, "\n"));
        $indent = strlen($body) - strlen(ltrim($body, ' '));
        $body = (string) preg_replace('/^ {0,'.$indent.'}/m', '', $body);
        $quoted = array_map(fn (string $line): string => rtrim('> '.$line), trim($body) === '' ? [] : explode("\n", $body));

        return implode("\n", [rtrim('> [!spoiler]- '.preg_replace('/\s+/u', ' ', trim($title))), ...$quoted]);
    }

    private static function unquote(string $value): string
    {
        $value = trim($value);
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            return substr($value, 1, -1);
        }

        return $value;
    }
}
