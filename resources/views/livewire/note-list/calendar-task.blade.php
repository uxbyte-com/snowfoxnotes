{{-- A task with a day (App\Support\Text\DatedTasks) – ticked off right here; its text leads to its note. --}}
<li wire:key="task-{{ $task['note']->id }}-{{ $task['line'] }}" @class(['calendar-task', 'calendar-task--done' => $task['done']])>
    <input type="checkbox" class="calendar-task__box" @checked($task['done'])
           @disabled(! $canWrite || ! $access->canWrite($task['note']->folder_id))
           aria-label="{{ $task['done'] ? __('Wieder öffnen') : __('Erledigt') }}"
           x-on:change="$wire.toggleTask(@js($task['note']->id), {{ $task['line'] }}, @js($task['text']), $event.target.checked)">
    <button type="button" class="calendar-task__text" wire:click="open('{{ $task['note']->id }}')">
        <span class="calendar-task__label">{{ \App\Support\Text\Markdown::plainText($task['text'], 300) ?: __('Ohne Text') }}</span>
        <span class="calendar-task__note">
            <x-icon name="note" class="icon--xs" />
            {{ $task['note']->displayTitle() }}@if ($task['day'] !== $day) · {{ \App\Support\Day::short($task['day']) }}@endif
        </span>
    </button>
</li>
