{!! __('Hallo :name,', ['name' => $name]) !!}

{!! __('für dein Konto bei :brand (:instance) wurde ein neues Passwort angefordert.', ['brand' => $brand, 'instance' => $instance]) !!}
{!! __('Über diesen Link legst du es fest:') !!}

{!! $url !!}

{!! __('Der Link gilt :minutes Minuten und nur einmal.', ['minutes' => $minutes]) !!}

{!! __('Warst du das nicht? Dann ignoriere diese Mail einfach – dein bisheriges Passwort bleibt gültig.') !!}
