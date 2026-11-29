<?php

declare(strict_types=1);

namespace App\Support\Text;

use App\Support\Day;

/**
 * Tasks with a day in their text: `- [ ] Angebot schicken >2026-11-12`. The
 * calendar shows them on that day, wherever the note lies.
 *
 * Nothing is stored apart from the text – the tasks are read from the
 * Markdown when the calendar needs them, so they can never go out of step.
 * Code blocks are skipped: an example there is no task.
 */
final class DatedTasks
{
    /** `- [ ] `, `* [x] `, `1. [ ] ` – the box and what follows it. */
    private const TASK = '/^(\s*(?:[-*+]|\d+[.)])\s+\[)([ xX])(\]\s+)(.*)$/u';

    /** `>2026-11-12` – not inside a word or an arrow (`=>`). */
    public const DAY = '/(?<![\w>=-])>(\d{4}-\d{2}-\d{2})(?![\w-])/u';

    /**
     * @return list<array{line:int, day:string, done:bool, text:string}> `line` counts from 0; `text` is the
     *                                                                   task's Markdown without box and day
     */
    public static function in(string $markdown): array
    {
        if (! str_contains($markdown, '>')) {
            return [];
        }
        $tasks = [];
        foreach (self::lines($markdown) as $index => $line) {
            if (preg_match(self::TASK, $line, $task) !== 1 || preg_match(self::DAY, $task[4], $day) !== 1) {
                continue;
            }
            $valid = Day::valid($day[1]);
            if ($valid === null) {
                continue;
            }
            $tasks[] = [
                'line' => $index,
                'day' => $valid,
                'done' => $task[2] !== ' ',
                'text' => self::withoutDays($task[4]),
            ];
        }

        return $tasks;
    }

    /**
     * Ticks or unticks the task in line `$line` – only while that line still is
     * the task the calendar showed (`$text`), else null: the note moved on.
     */
    public static function toggle(string $markdown, int $line, string $text, bool $done): ?string
    {
        $lines = explode("\n", $markdown);
        $candidates = self::lines($markdown);
        if (! isset($candidates[$line]) || preg_match(self::TASK, $candidates[$line], $task) !== 1 || self::withoutDays($task[4]) !== $text) {
            return null;
        }
        $lines[$line] = $task[1].($done ? 'x' : ' ').$task[3].$task[4].(str_ends_with($lines[$line], "\r") ? "\r" : '');

        return implode("\n", $lines);
    }

    /** The text of a task without its `>YYYY-MM-DD`. */
    public static function withoutDays(string $text): string
    {
        return trim((string) preg_replace('/\s{2,}/u', ' ', (string) preg_replace(self::DAY, '', $text)));
    }

    /**
     * The lines outside fenced code blocks, by their index.
     *
     * @return array<int, string>
     */
    private static function lines(string $markdown): array
    {
        $lines = [];
        $fence = null;
        foreach (explode("\n", $markdown) as $index => $line) {
            $line = rtrim($line, "\r");
            if (preg_match('/^\s*(`{3,}|~{3,})/', $line, $open) === 1) {
                if ($fence === null) {
                    $fence = $open[1][0];
                } elseif ($open[1][0] === $fence) {
                    $fence = null;
                }

                continue;
            }
            if ($fence === null) {
                $lines[$index] = $line;
            }
        }

        return $lines;
    }
}
