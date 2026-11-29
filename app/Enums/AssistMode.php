<?php

declare(strict_types=1);

namespace App\Enums;

/** Short AI jobs from the editor menu (resources/js/lib/events.ts: AssistMode). */
enum AssistMode: string
{
    case Title = 'title';
    case Summary = 'summary';
    case Labels = 'labels';

    /**
     * The instruction for the model (German, since it answers in the note's language).
     *
     * @param  list<string>  $existingLabels  labels to prefer when suggesting labels
     */
    public function instruction(array $existingLabels = []): string
    {
        return match ($this) {
            self::Title => 'Du benennst Notizen. Antworte mit genau einem Titel, ohne Anführungszeichen, ohne Punkt am Ende, höchstens 60 Zeichen. Nutze die Sprache der Notiz.',
            self::Summary => 'Du fasst Notizen zusammen. Antworte mit höchstens drei Sätzen in der Sprache der Notiz. Keine Anrede, keine Überschrift, keine Aufzählung.',
            self::Labels => 'Du schlägst Labels für Notizen vor. Antworte ausschließlich mit zwei bis fünf Labels, durch Komma getrennt, klein geschrieben, ein Wort je Label, ohne Raute und ohne weiteren Text.'
                .($existingLabels !== [] ? ' Nimm bevorzugt aus diesen bereits vorhandenen: '.implode(', ', $existingLabels).'.' : ''),
        };
    }
}
