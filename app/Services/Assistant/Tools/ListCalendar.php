<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Note;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Calendar;
use App\Support\Day;
use App\Support\Text\Markdown;

/** What the calendar holds for some days: notes with a date, tasks with a day in their text. */
final readonly class ListCalendar implements Tool
{
    /** At most a quarter of a year at once. */
    private const MAX_DAYS = 92;

    public function __construct(private NoteFacts $facts, private Calendar $calendar) {}

    public function name(): string
    {
        return 'listCalendar';
    }

    public function writes(): bool
    {
        return false;
    }

    public function definition(): array
    {
        return [
            'description' => __('Listet für einen Zeitraum die Notizen mit Datum und die Aufgaben mit Termin auf. Eine Aufgabe bekommt ihren Termin im Text: „- [ ] Angebot schicken >2026-11-12“.'),
            'parameters' => Schema::object([
                'from' => Schema::string(__('Erster Tag als JJJJ-MM-TT')),
                'to' => Schema::string(__('Letzter Tag als JJJJ-MM-TT, höchstens 92 Tage später; weglassen für nur einen Tag')),
            ], ['from']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string
    {
        $from = Day::valid(trim($arguments->string('from')));
        $toArgument = trim($arguments->string('to'));
        $to = $toArgument === '' ? $from : Day::valid($toArgument);
        if ($from === null || $to === null) {
            return ToolRegistry::fail(__('Das Datum muss die Form JJJJ-MM-TT haben.'));
        }
        if ($to < $from || Day::carbon($from)->diffInDays(Day::carbon($to)) > self::MAX_DAYS) {
            return ToolRegistry::fail(__('Der Zeitraum muss vorwärts laufen und darf höchstens 92 Tage lang sein.'));
        }

        $tree = $this->facts->folderTree();
        $notes = Note::query()->whereBetween('date', [$from, $to])->orderBy('date')->get();
        $tasks = $this->calendar->tasksBetween($from, $to);
        $parts = [];
        if ($notes->isNotEmpty()) {
            $parts[] = __('Notizen mit Datum:');
            foreach ($notes as $note) {
                $parts[] = '- '.$this->facts->noteLine($note, $tree);
            }
        }
        if ($tasks !== []) {
            $parts[] = __('Aufgaben mit Termin:');
            foreach ($tasks as $task) {
                $parts[] = '- '.$task['day'].' ['.($task['done'] ? 'x' : ' ').'] '.Markdown::plainText($task['text'], 300)
                    .' | '.__('in: :title (id: :id)', ['title' => $this->facts->title($task['note']), 'id' => $task['note']->id]);
            }
        }

        return $parts !== [] ? implode("\n", $parts) : __('In diesem Zeitraum steht nichts im Kalender.');
    }
}
