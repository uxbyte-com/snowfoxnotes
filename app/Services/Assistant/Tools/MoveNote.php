<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Folder;
use App\Models\Note;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Notes;

final readonly class MoveNote implements Tool
{
    public function __construct(private NoteFacts $facts, private Notes $notes) {}

    public function name(): string
    {
        return 'moveNote';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Verschiebt eine Notiz in einen anderen Ordner.'),
            'parameters' => Schema::object([
                'noteId' => Schema::string(),
                'folderId' => Schema::string(__('Zielordner, weglassen für oberste Ebene')),
            ], ['noteId']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $note = Note::find($arguments->string('noteId'));
        if ($note === null) {
            return ToolRegistry::fail(__('Es gibt keine Notiz mit dieser id.'));
        }
        $folderId = $arguments->optionalString('folderId');
        if ($folderId !== null && ! Folder::whereKey($folderId)->exists()) {
            return ToolRegistry::fail(__('Der Zielordner existiert nicht.'));
        }

        return new Proposal(
            title: __('Notiz „:title“ verschieben', ['title' => $this->facts->title($note, __('ohne Titel'))]),
            run: function () use ($note, $folderId): string {
                $this->notes->move($note->fresh() ?? $note, $folderId);

                return __('Notiz verschoben.');
            },
            detail: __('nach :path', ['path' => $this->facts->folderPath($this->facts->folderTree(), $folderId)]),
        );
    }
}
