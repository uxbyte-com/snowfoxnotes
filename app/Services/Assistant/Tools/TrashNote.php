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

final readonly class TrashNote implements Tool
{
    public function __construct(private NoteFacts $facts, private Notes $notes) {}

    public function name(): string
    {
        return 'trashNote';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Legt eine Notiz in den Papierkorb. Von dort ist sie wiederherstellbar. Endgültig löschen kann nur der Mensch.'),
            'parameters' => Schema::object(['noteId' => Schema::string()], ['noteId']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $note = Note::find($arguments->string('noteId'));
        if ($note === null) {
            return ToolRegistry::fail(__('Es gibt keine Notiz mit dieser id.'));
        }

        return new Proposal(
            title: __('Notiz „:title“ in den Papierkorb', ['title' => $this->facts->title($note, __('ohne Titel'))]),
            run: function () use ($note): string {
                $this->notes->trash($note->fresh() ?? $note);

                return __('Notiz in den Papierkorb gelegt.');
            },
            detail: __('wiederherstellbar'),
            notes: [$note->id],
        );
    }
}
