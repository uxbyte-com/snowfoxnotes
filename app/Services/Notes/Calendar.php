<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Note;
use App\Support\Day;
use App\Support\Text\DatedTasks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The calendar: notes with a date, and tasks with a day in their text
 * (App\Support\Text\DatedTasks) – by month for the grid, by day for the list
 * below it. Only what the signed-in account may see (VisibleNotes), nothing
 * from the trash.
 */
final readonly class Calendar
{
    /** Open tasks from earlier days shown under today – from at most this many notes. */
    private const OVERDUE_NOTES = 300;

    /**
     * The weeks of a month as the grid shows them – whole weeks, so the first
     * and last days of the neighbouring months fill the rows.
     *
     * @param  string  $month  `Y-m`
     * @param  bool  $sundayFirst  weeks start on Sunday instead of Monday
     * @return list<list<array{day:string, number:int, inMonth:bool, today:bool, notes:int, tasks:int, open:int}>>
     */
    public function weeks(string $month, bool $sundayFirst = false): array
    {
        $first = Day::carbon($month.'-01');
        $start = $first->copy()->startOfWeek($sundayFirst ? Carbon::SUNDAY : Carbon::MONDAY);
        $end = $first->copy()->endOfMonth()->endOfWeek($sundayFirst ? Carbon::SATURDAY : Carbon::SUNDAY)->startOfDay();
        $from = $start->format('Y-m-d');
        $to = $end->format('Y-m-d');

        $notes = Note::query()->whereBetween('date', [$from, $to])->pluck('date')->countBy()->all();
        $tasks = [];
        $open = [];
        foreach ($this->notesWithTasksBetween($start, $end) as $note) {
            foreach (DatedTasks::in($note->markdown) as $task) {
                if ($task['day'] >= $from && $task['day'] <= $to) {
                    $tasks[$task['day']] = ($tasks[$task['day']] ?? 0) + 1;
                    $open[$task['day']] = ($open[$task['day']] ?? 0) + ($task['done'] ? 0 : 1);
                }
            }
        }

        $today = Day::today();
        $weeks = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->format('Y-m-d');
            $week = intdiv((int) $start->diffInDays($day), 7);
            $weeks[$week][] = [
                'day' => $key,
                'number' => $day->day,
                'inMonth' => $day->month === $first->month,
                'today' => $key === $today,
                'notes' => (int) ($notes[$key] ?? 0),
                'tasks' => $tasks[$key] ?? 0,
                'open' => $open[$key] ?? 0,
            ];
        }

        return array_values($weeks);
    }

    /** @return Collection<int, Note> the notes dated to the day */
    public function notesOn(string $day): Collection
    {
        return Note::query()->where('date', $day)->with(['labels', 'folder'])->orderByDesc('pinned')->orderBy('created_at')->get();
    }

    /**
     * The tasks of the day, in the order of their notes.
     *
     * @return list<array{note:Note, line:int, day:string, done:bool, text:string}>
     */
    public function tasksOn(string $day): array
    {
        $tasks = [];
        foreach (Note::query()->where('markdown', 'like', '%>'.$day.'%')->orderBy('created_at')->get() as $note) {
            foreach (DatedTasks::in($note->markdown) as $task) {
                if ($task['day'] === $day) {
                    $tasks[] = ['note' => $note, ...$task];
                }
            }
        }

        return $tasks;
    }

    /**
     * The tasks of every day from `$from` to `$to` (both `Y-m-d`), by day.
     *
     * @return list<array{note:Note, line:int, day:string, done:bool, text:string}>
     */
    public function tasksBetween(string $from, string $to): array
    {
        $tasks = [];
        foreach ($this->notesWithTasksBetween(Day::carbon($from), Day::carbon($to)) as $note) {
            foreach (DatedTasks::in($note->markdown) as $task) {
                if ($task['day'] >= $from && $task['day'] <= $to) {
                    $tasks[] = ['note' => $note, ...$task];
                }
            }
        }
        usort($tasks, fn (array $a, array $b): int => [$a['day'], $a['line']] <=> [$b['day'], $b['line']]);

        return $tasks;
    }

    /**
     * Every day from `$from` to `$to` (both `Y-m-d`) with its notes and tasks – for the week and the agenda.
     *
     * @return list<array{day:string, notes:Collection<int, Note>, tasks:list<array{note:Note, line:int, day:string, done:bool, text:string}>}>
     */
    public function days(string $from, string $to): array
    {
        $notes = Note::query()->whereBetween('date', [$from, $to])->with(['labels', 'folder'])
            ->orderByDesc('pinned')->orderBy('created_at')->get()->groupBy('date');
        $tasks = [];
        foreach ($this->tasksBetween($from, $to) as $task) {
            $tasks[$task['day']][] = $task;
        }

        $days = [];
        for ($day = Day::carbon($from), $end = Day::carbon($to); $day->lte($end); $day->addDay()) {
            $key = $day->format('Y-m-d');
            $days[] = ['day' => $key, 'notes' => $notes->get($key) ?? new Collection, 'tasks' => $tasks[$key] ?? []];
        }

        return $days;
    }

    /**
     * Open tasks whose day has passed – the oldest first.
     *
     * @return list<array{note:Note, line:int, day:string, done:bool, text:string}>
     */
    public function overdue(): array
    {
        $today = Day::today();
        $tasks = [];
        $notes = Note::query()->where('markdown', 'like', '%[ ]%')->where('markdown', 'like', '%>%')
            ->orderByDesc('updated_at')->limit(self::OVERDUE_NOTES)->get();
        foreach ($notes as $note) {
            foreach (DatedTasks::in($note->markdown) as $task) {
                if (! $task['done'] && $task['day'] < $today) {
                    $tasks[] = ['note' => $note, ...$task];
                }
            }
        }
        usort($tasks, fn (array $a, array $b): int => [$a['day'], $a['line']] <=> [$b['day'], $b['line']]);

        return $tasks;
    }

    /**
     * Notes that may hold a task for a day of the range – by the months the
     * range touches; DatedTasks then picks the exact days.
     *
     * @return Collection<int, Note>
     */
    private function notesWithTasksBetween(Carbon $start, Carbon $end): Collection
    {
        $months = [];
        for ($month = $start->copy()->startOfMonth(); $month->lte($end); $month->addMonth()) {
            $months[] = $month->format('Y-m');
        }

        return Note::query()
            ->where(function (Builder $query) use ($months): void {
                foreach ($months as $month) {
                    $query->orWhere('markdown', 'like', '%>'.$month.'-%');
                }
            })
            ->get(['id', 'title', 'markdown', 'folder_id']);
    }
}
