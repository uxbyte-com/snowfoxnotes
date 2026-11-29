<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Note;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Notes;
use App\Support\Day;
use App\Support\Text\Markdown;

final readonly class UpdateNote implements Tool
{
    public function __construct(private NoteFacts $facts, private Notes $notes) {}

    public function name(): string
    {
        return 'updateNote';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Ersetzt Titel, Inhalt oder Labels einer Notiz. Für Umformulierungen den vollständigen neuen Markdown-Text übergeben.'),
            'parameters' => Schema::object([
                'noteId' => Schema::string(),
                'title' => Schema::string(__('Neuer Titel, optional')),
                'markdown' => Schema::string(__('Neuer vollständiger Inhalt, optional')),
                'labels' => Schema::strings(__('Neue Labelliste, optional')),
                'date' => Schema::string(__('Tag im Kalender als JJJJ-MM-TT, leer zum Entfernen, optional')),
            ], ['noteId']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $note = Note::find($arguments->string('noteId'));
        if ($note === null) {
            return ToolRegistry::fail(__('Es gibt keine Notiz mit dieser id.'));
        }
        $title = $arguments->optionalString('title');
        $markdown = $arguments->optionalString('markdown');
        $labels = $arguments->strings('labels');
        // Empty takes the date away; missing leaves it.
        $date = $arguments->optionalString('date');
        $date = $date !== null ? trim($date) : null;
        if ($date !== null && $date !== '' && Day::valid($date) === null) {
            return ToolRegistry::fail(__('Das Datum muss die Form JJJJ-MM-TT haben.'));
        }
        if ($title === null && $markdown === null && $labels === null && $date === null) {
            return ToolRegistry::fail(__('Es wurde keine Änderung angegeben.'));
        }

        return new Proposal(
            title: __('Notiz „:title“ ändern', ['title' => $this->facts->title($note, __('ohne Titel'))]),
            run: function () use ($note, $title, $markdown, $labels, $date): string {
                $fresh = $note->fresh() ?? $note;
                // Large changes by the assistant land in the history right away (see Versions).
                $this->notes->updateContent($fresh, markdown: $markdown, title: $title);
                if ($markdown !== null || $title !== null) {
                    $this->notes->markAiText($fresh);
                }
                if ($labels !== null) {
                    $this->notes->setTags($fresh, $labels);
                }
                if ($date !== null) {
                    $this->notes->setDate($fresh, $date);
                }

                return __('Notiz geändert.');
            },
            detail: implode(', ', array_filter([
                $title !== null ? __('Titel') : null,
                $markdown !== null ? __('Inhalt') : null,
                $labels !== null ? __('Labels') : null,
                $date !== null ? __('Datum') : null,
            ], is_string(...))),
            preview: $markdown === null ? null : [
                'before' => Markdown::plainText($note->markdown, 400),
                'after' => Markdown::plainText($markdown, 600),
            ],
            notes: [$note->id],
        );
    }
}
