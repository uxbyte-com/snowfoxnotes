<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\Role;
use App\Livewire\Authorization\Allow;
use App\Livewire\Events;
use App\Models\Note;
use App\Models\Template;
use App\Services\Access\FolderAccess;
use App\Services\Notes\Notes;
use App\Services\Notes\Templates;
use App\Support\AccountPreferences;
use App\Support\Day;
use App\Support\Selection;
use App\Support\Text\DatedTasks;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Session;

/**
 * The calendar in the list: month, week, day or agenda, leafing through
 * them, ticking tasks, the note of a day. Which day is chosen is the view
 * (`calendar:YYYY-MM-DD`) – it belongs to App\Livewire\Workspace. Part of
 * NoteList.
 */
trait ManagesCalendar
{
    public const CALENDAR_VIEWS = ['month', 'week', 'day', 'agenda'];

    public const AGENDA_DAYS = 30;

    /** Month, week, day or agenda – a device matter, like the order of the list. */
    #[Session(key: 'notes.calendar')]
    public string $calendarView = 'month';

    /** A day of the month, week or agenda page on show (`Y-m-d`) – empty: the chosen day's. */
    #[Allow(Role::Reader)]
    public string $shown = '';

    #[Allow(Role::Reader)]
    public function showCalendar(string $view): void
    {
        $this->calendarView = in_array($view, self::CALENDAR_VIEWS, true) ? $view : 'month';
        $this->shown = '';
    }

    /** One month, week, day or agenda page back (`-1`) or on (`1`). */
    #[Allow(Role::Reader)]
    public function leaf(int $step): void
    {
        $step = $step < 0 ? -1 : 1;
        $shown = Day::carbon(Day::valid($this->shown) ?? (string) Selection::parse($this->view)->day());
        match ($this->calendarView()) {
            'month' => $this->shown = $shown->startOfMonth()->addMonthsNoOverflow($step)->format('Y-m-d'),
            'week' => $this->shown = $shown->addDays(7 * $step)->format('Y-m-d'),
            'agenda' => $this->shown = $shown->addDays(self::AGENDA_DAYS * $step)->format('Y-m-d'),
            // A day is the view itself – so Back goes to the day before.
            default => $this->dispatch(Events::SELECT_VIEW, view: Selection::calendar($shown->addDays($step)->format('Y-m-d'))->key()),
        };
    }

    #[Allow(Role::Reader)]
    public function showToday(): void
    {
        $this->shown = '';
        $this->dispatch(Events::SELECT_VIEW, view: Selection::calendar(Day::today())->key());
    }

    /** From a day in the week, the agenda or the month: that day on its own. */
    #[Allow(Role::Reader)]
    public function showDay(string $day): void
    {
        $day = Day::valid($day);
        if ($day !== null) {
            $this->calendarView = 'day';
            $this->dispatch(Events::SELECT_VIEW, view: Selection::calendar($day)->key());
        }
    }

    /** A task in the day's list – `$text` makes sure it is still the one shown. */
    public function toggleTask(Notes $notes, string $noteId, int $line, string $text, bool $done): void
    {
        $note = Note::find($noteId);
        if ($note === null) {
            return;
        }
        $markdown = DatedTasks::toggle($note->markdown, $line, $text, $done);
        if ($markdown !== null) {
            $notes->updateContent($note, markdown: $markdown);
            $this->dispatch(Events::NOTE_CHANGED, id: $note->id);
        }
    }

    /**
     * A new note for the day – from the template chosen for daily notes
     * (Einstellungen → Notizen und Start), else blank with the day as title.
     */
    public function createDailyNote(Notes $notes, Templates $templates, FolderAccess $access, string $day): void
    {
        $day = Day::valid($day);
        if ($day === null) {
            return;
        }
        $preferences = Auth::user()->preferences ?? [];
        $folderId = AccountPreferences::defaultFolder($preferences);
        $folderId = $access->canWrite($folderId) ? $folderId : null;
        $template = self::dailyTemplate($preferences);
        $note = $template !== null
            ? $templates->use($template, $folderId, $day)
            : $notes->create($folderId, Day::long($day), date: $day);
        $this->dispatch(Events::TREE_CHANGED);
        if ($note !== null) {
            $this->dispatch(Events::OPEN_NOTE, id: $note->id);
        }
    }

    /** The view – also when the session still holds something older. */
    private function calendarView(): string
    {
        return in_array($this->calendarView, self::CALENDAR_VIEWS, true) ? $this->calendarView : 'month';
    }

    /** @param  array<string, mixed>  $preferences */
    private static function dailyTemplate(array $preferences): ?Template
    {
        $id = AccountPreferences::dailyTemplate($preferences);

        return $id !== null ? Template::whereKey($id)->whereNull('structure')->first() : null;
    }
}
