{!! __('Guten Morgen, :name!', ['name' => $name]) !!}

{!! __('Das steht heute an – :day:', ['day' => $day]) !!}
@if ($digest->tasks !== [])

{!! __('Aufgaben') !!}
@foreach ($digest->tasks as $task)
[ ] {!! $task !!}
@endforeach
@endif
@if ($digest->overdue > 0)

{!! trans_choice('Dazu :count überfällige Aufgabe von früheren Tagen.|Dazu :count überfällige Aufgaben von früheren Tagen.', $digest->overdue, ['count' => $digest->overdue]) !!}
@endif
@if ($digest->notes !== [])

{!! __('Notizen für heute') !!}
@foreach ($digest->notes as $note)
– {!! $note !!}
@endforeach
@endif
@if ($digest->mentions !== [])

{!! __('Neu im Posteingang') !!}
@foreach ($digest->mentions as $mention)
– {!! $mention['from'] !!}: {!! $mention['title'] !!}
@endforeach
@endif

{!! __('Zum Kalender und Posteingang:') !!}
{!! $url !!}

{!! __('Diese Erinnerung stellst du unter Einstellungen → Notizen und Start ein oder ab: :url', ['url' => $settings]) !!}
