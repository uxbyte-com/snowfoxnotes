{!! __('Hallo :name,', ['name' => $name]) !!}

{!! __('diese Adresse wurde für dein Konto bei :brand (:instance) eingetragen.', ['brand' => $brand, 'instance' => $instance]) !!}
{!! __('Bitte bestätige sie über diesen Link:') !!}

{!! $url !!}

{!! __('Der Link gilt :hours Stunden. Erst danach kommen Links für ein neues Passwort an diese Adresse.', ['hours' => $hours]) !!}

{!! __('Hast du die Adresse nicht eingetragen? Dann ignoriere diese Mail – sie wird nicht bestätigt.') !!}
