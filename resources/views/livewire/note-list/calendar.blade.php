{{--
    The calendar (App\Services\Notes\Calendar) in four ways: a month with a dot on every day that has something and
    the chosen day below it, a week of seven days, the chosen day on its own, or an agenda – the days ahead that have
    something. A day holds notes with that date and tasks with that day in their text. Choosing a day is choosing a
    view (calendar:YYYY-MM-DD), so Back works; leafing through months, weeks and agenda pages is the list's own business.
--}}
@php
    use App\Support\Day;

    $access = app(\App\Services\Access\FolderAccess::class);
    $isToday = $day === $today;
    $leaf = [
        'month' => [__('Voriger Monat'), __('Nächster Monat')],
        'week' => [__('Vorige Woche'), __('Nächste Woche')],
        'day' => [__('Voriger Tag'), __('Nächster Tag')],
        'agenda' => [__('Frühere Tage'), __('Spätere Tage')],
    ][$calendarView];
@endphp
<div class="calendar">
    <x-segmented :label="__('Kalender zeigen')" class="calendar__views">
        @foreach (['month' => __('Monat'), 'week' => __('Woche'), 'day' => __('Tag'), 'agenda' => __('Agenda')] as $value => $label)
            <x-segmented.option :checked="$calendarView === $value" wire:click="showCalendar('{{ $value }}')">{{ $label }}</x-segmented.option>
        @endforeach
    </x-segmented>

    <div class="calendar__bar">
        <button type="button" class="icon-button icon-button--quiet" title="{{ $leaf[0] }}" aria-label="{{ $leaf[0] }}" wire:click="leaf(-1)">
            <x-icon name="chevronLeft" />
        </button>
        <h3 class="calendar__month" aria-live="polite">
            {{ $calendarTitle }}
            @if ($calendarRange !== null)
                <small class="calendar__range">{{ $calendarRange }}</small>
            @endif
        </h3>
        <button type="button" class="icon-button icon-button--quiet" title="{{ $leaf[1] }}" aria-label="{{ $leaf[1] }}" wire:click="leaf(1)">
            <x-icon name="chevronRight" />
        </button>
        <div class="pane__spacer"></div>
        <button type="button" class="text-button" wire:click="showToday">{{ __('Heute') }}</button>
    </div>

    @if ($calendarView === 'month')
        <div class="calendar__grid">
            @foreach ($weekdays as $weekday)
                <span class="calendar__weekday" aria-hidden="true">{{ $weekday }}</span>
            @endforeach
            @foreach ($weeks as $week)
                @foreach ($week as $cell)
                    @php
                        $what = array_filter([
                            $cell['notes'] > 0 ? \App\Support\Format::count($cell['notes'], 'Notiz', 'Notizen') : null,
                            $cell['open'] > 0 ? \App\Support\Format::count($cell['open'], 'offene Aufgabe', 'offene Aufgaben') : null,
                            $cell['tasks'] > $cell['open'] ? \App\Support\Format::count($cell['tasks'] - $cell['open'], 'erledigte Aufgabe', 'erledigte Aufgaben') : null,
                        ]);
                    @endphp
                    <button type="button" wire:key="cal-{{ $cell['day'] }}"
                            @class([
                                'calendar__day',
                                'calendar__day--outside' => ! $cell['inMonth'],
                                'calendar__day--today' => $cell['today'],
                                'calendar__day--chosen' => $cell['day'] === $day,
                            ])
                            aria-pressed="{{ $cell['day'] === $day ? 'true' : 'false' }}"
                            @if ($cell['today']) aria-current="date" @endif
                            aria-label="{{ Day::long($cell['day']) }}{{ $what !== [] ? ': '.implode(', ', $what) : '' }}"
                            x-on:click="NotesApp.select('calendar:{{ $cell['day'] }}')">
                        <span class="calendar__number">{{ $cell['number'] }}</span>
                        <span class="calendar__dots" aria-hidden="true">
                            @if ($cell['notes'] > 0)
                                <span class="calendar__dot"></span>
                            @endif
                            @if ($cell['open'] > 0)
                                <span class="calendar__dot calendar__dot--task"></span>
                            @elseif ($cell['tasks'] > 0)
                                <span class="calendar__dot calendar__dot--done"></span>
                            @endif
                        </span>
                    </button>
                @endforeach
            @endforeach
        </div>
    @endif
</div>

@if ($calendarView === 'month' || $calendarView === 'day')
    <div class="calendar-day">
        {{-- In the day view the bar above names the day already. --}}
        @if ($calendarView === 'month')
            <h3 class="calendar-day__title">
                {{ Day::long($day) }}
                @if ($isToday)
                    <span class="calendar-day__today">{{ __('Heute') }}</span>
                @endif
            </h3>
        @endif

        @foreach ([[__('Überfällig'), $overdue], [__('Aufgaben'), $dayTasks]] as [$heading, $tasks])
            @if ($tasks !== [])
                <h4 class="notelist__group-title">{{ $heading }}</h4>
                <ul class="calendar-tasks">
                    @foreach ($tasks as $task)
                        @include('livewire.note-list.calendar-task')
                    @endforeach
                </ul>
            @endif
        @endforeach

        @if ($dayNotes->isNotEmpty())
            <h4 class="notelist__group-title">{{ __('Notizen') }}</h4>
            <div class="notelist__items">
                @foreach ($dayNotes as $item)
                    <x-note-card :note="$item" search="" :active="$note === $item->id" :$folderPaths :showLocation="true" />
                @endforeach
            </div>
        @endif

        @if ($dayNotes->isEmpty() && $dayTasks === [] && $overdue === [])
            <x-empty-state icon="calendar" :title="__('Nichts an diesem Tag')"
                           :text="$canWrite ? __('Leg eine Notiz für den Tag an – oder gib einer Aufgabe den Tag mit, etwa :example.', ['example' => '>'.$day]) : null" />
        @endif

        @can('write')
            <div class="calendar-day__actions">
                <button type="button" class="pill-button" wire:click="createDailyNote('{{ $day }}')">
                    <x-icon name="newNote" />
                    {{ $dayNotes->isEmpty() ? __('Tagesnotiz anlegen') : __('Weitere Notiz für den Tag') }}
                </button>
            </div>
        @endcan
    </div>
@else
    {{-- Week and agenda: day after day, each with its tasks and notes in short; a day's name opens it on its own. --}}
    <div class="calendar-span">
        @if ($overdue !== [])
            <section class="calendar-span__day calendar-span__day--overdue">
                <h4 class="calendar-span__date">{{ __('Überfällig') }}</h4>
                <ul class="calendar-tasks">
                    @foreach ($overdue as $task)
                        @include('livewire.note-list.calendar-task', ['day' => $today])
                    @endforeach
                </ul>
            </section>
        @endif

        @foreach ($days as $entry)
            @php $empty = $entry['notes']->isEmpty() && $entry['tasks'] === []; @endphp
            <section wire:key="span-{{ $entry['day'] }}" @class([
                'calendar-span__day',
                'calendar-span__day--empty' => $empty,
                'calendar-span__day--today' => $entry['day'] === $today,
                'calendar-span__day--chosen' => $entry['day'] === $day,
            ])>
                <h4 class="calendar-span__date">
                    <button type="button" wire:click="showDay('{{ $entry['day'] }}')" title="{{ __('Diesen Tag zeigen') }}"
                            @if ($entry['day'] === $today) aria-current="date" @endif>
                        {{ Day::weekdayAndDate($entry['day']) }}
                    </button>
                    @if ($entry['day'] === $today)
                        <span class="calendar-day__today">{{ __('Heute') }}</span>
                    @endif
                    @if ($canWrite)
                        <button type="button" class="icon-button icon-button--quiet calendar-span__add" wire:click="createDailyNote('{{ $entry['day'] }}')"
                                title="{{ __('Notiz für den Tag anlegen') }}" aria-label="{{ __('Notiz für :day anlegen', ['day' => Day::long($entry['day'])]) }}">
                            <x-icon name="plus" />
                        </button>
                    @endif
                </h4>
                @if ($entry['tasks'] !== [])
                    <ul class="calendar-tasks">
                        @foreach ($entry['tasks'] as $task)
                            @include('livewire.note-list.calendar-task', ['day' => $entry['day']])
                        @endforeach
                    </ul>
                @endif
                @foreach ($entry['notes'] as $item)
                    @php $place = $item->folder_id !== null ? ($folderPaths[$item->folder_id] ?? null) : null; @endphp
                    <button type="button" wire:key="span-note-{{ $item->id }}" @class(['calendar-entry', 'calendar-entry--active' => $note === $item->id])
                            wire:click="open('{{ $item->id }}')">
                        <x-icon name="note" class="calendar-entry__icon" :style="$place !== null ? '--folder-color: '.$place['color'] : null" />
                        <span class="calendar-entry__title">{{ $item->displayTitle() }}</span>
                        @if ($place !== null)
                            <span class="calendar-entry__place">{{ $place['label'] }}</span>
                        @endif
                    </button>
                @endforeach
            </section>
        @endforeach

        @if ($calendarView === 'agenda' && $days === [] && $overdue === [])
            <x-empty-state icon="calendar" :title="__('Nichts geplant in diesen Tagen')"
                           :text="$canWrite ? __('Gib Notizen ein Datum oder Aufgaben einen Tag mit, etwa :example – dann stehen sie hier.', ['example' => '>'.$today]) : null" />
        @endif
    </div>
@endif
