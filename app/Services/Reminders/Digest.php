<?php

declare(strict_types=1);

namespace App\Services\Reminders;

use App\Support\Format;
use App\Support\Text\Markdown;

/**
 * What the morning has to say to one account: its open tasks of the day, how
 * many are overdue, the notes dated today, the unread mentions. Only what the
 * account may see (Reminders gathers it as that account). Texts are made when
 * they are shown – in the language of whoever reads them.
 */
final readonly class Digest
{
    /** Items named in a push message – the rest is "and more". */
    private const PUSH_ITEMS = 3;

    /**
     * @param  list<string>  $tasks  the open tasks of the day, plain text
     * @param  list<string>  $notes  titles of the notes dated today
     * @param  list<array{from:string, title:string}>  $mentions  unread, newest first
     */
    public function __construct(
        public string $day,
        public array $tasks,
        public int $overdue,
        public array $notes,
        public array $mentions,
    ) {}

    public function isEmpty(): bool
    {
        return $this->tasks === [] && $this->overdue === 0 && $this->notes === [] && $this->mentions === [];
    }

    /** "Heute: 3 Aufgaben · 1 Notiz · 2 im Posteingang". */
    public function title(): string
    {
        $parts = array_filter([
            $this->tasks !== [] ? Format::count(count($this->tasks), 'Aufgabe', 'Aufgaben') : null,
            $this->overdue > 0 ? Format::count($this->overdue, 'überfällig', 'überfällig') : null,
            $this->notes !== [] ? Format::count(count($this->notes), 'Notiz', 'Notizen') : null,
            $this->mentions !== [] ? Format::count(count($this->mentions), 'im Posteingang', 'im Posteingang') : null,
        ]);

        return __('Heute: :what', ['what' => implode(' · ', $parts)]);
    }

    /** One line for the notification: the first things to do, then the rest in a number. */
    public function summary(): string
    {
        $items = [...$this->tasks, ...$this->notes, ...array_map(fn (array $mention): string => __(':from: :title', $mention), $this->mentions)];
        $shown = array_map(fn (string $item): string => Markdown::plainText($item, 60), array_slice($items, 0, self::PUSH_ITEMS));
        $rest = count($items) - count($shown);
        $line = implode(' · ', $shown);
        if ($rest > 0) {
            $line .= ' '.__('und :count weitere', ['count' => $rest]);
        }
        if ($line === '' && $this->overdue > 0) {
            $line = __('Offene Aufgaben von früheren Tagen warten im Kalender.');
        }

        return $line;
    }

    /** Where a tap leads: the calendar for the day's things, else the inbox. */
    public function view(): string
    {
        return $this->tasks === [] && $this->overdue === 0 && $this->notes === [] ? 'inbox' : 'calendar';
    }
}
