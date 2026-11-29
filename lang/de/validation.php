<?php

declare(strict_types=1);

/*
 * Laravel ships its rule messages in English only, and German is the fallback
 * here – without this file people would read validation.required. The rules
 * this app uses; messages stand next to their field, so they name none.
 */
return [
    'array' => 'Das muss eine Liste sein.',
    'between' => [
        'numeric' => 'Das muss zwischen :min und :max liegen.',
        'string' => 'Das muss zwischen :min und :max Zeichen lang sein.',
    ],
    'boolean' => 'Das muss ja oder nein sein.',
    'current_password' => 'Das Passwort stimmt nicht.',
    'date' => 'Das ist kein gültiges Datum.',
    'dimensions' => 'Das Bild hat nicht die passende Größe.',
    'email' => 'Das sieht nicht nach einer E-Mail-Adresse aus.',
    'enum' => 'Das steht nicht zur Auswahl.',
    'file' => 'Das muss eine Datei sein.',
    'image' => 'Das muss ein Bild sein.',
    'in' => 'Das steht nicht zur Auswahl.',
    'integer' => 'Das muss eine ganze Zahl sein.',
    'list' => 'Das muss eine Liste sein.',
    'max' => [
        'array' => 'Das sind mehr als :max Einträge.',
        'file' => 'Die Datei darf höchstens :max KB groß sein.',
        'numeric' => 'Das darf höchstens :max sein.',
        'string' => 'Das darf höchstens :max Zeichen lang sein.',
    ],
    'mimes' => 'Diese Dateiart geht hier nicht.',
    'min' => [
        'array' => 'Wähle mindestens :min aus.',
        'file' => 'Die Datei muss mindestens :min KB groß sein.',
        'numeric' => 'Das muss mindestens :min sein.',
        'string' => 'Das muss mindestens :min Zeichen lang sein.',
    ],
    'numeric' => 'Das muss eine Zahl sein.',
    'present' => 'Das fehlt noch.',
    'regex' => 'Das Format stimmt nicht.',
    'required' => 'Das fehlt noch.',
    'size' => [
        'array' => 'Das müssen genau :size Einträge sein.',
        'string' => 'Das muss genau :size Zeichen lang sein.',
    ],
    'string' => 'Das muss Text sein.',
    'uploaded' => 'Die Datei ließ sich nicht hochladen.',
    'url' => 'Das sieht nicht nach einer Adresse aus.',
];
