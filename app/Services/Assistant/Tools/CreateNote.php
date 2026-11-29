<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Folder;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Notes;
use App\Support\Day;
use App\Support\Text\Markdown;

final readonly class CreateNote implements Tool
{
    public function __construct(private NoteFacts $facts, private Notes $notes) {}

    public function name(): string
    {
        return 'createNote';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Legt eine neue Notiz an. Der Inhalt ist Markdown.'),
            'parameters' => Schema::object([
                'title' => Schema::string(__('Titel der Notiz')),
                'markdown' => Schema::string(__('Inhalt als Markdown')),
                'folderId' => Schema::string(__('id des Ordners, weglassen für oberste Ebene')),
                'labels' => Schema::strings(__('Labels, optional')),
                'date' => Schema::string(__('Tag im Kalender als JJJJ-MM-TT, optional')),
            ], ['title']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $title = trim($arguments->string('title'));
        if ($title === '') {
            return ToolRegistry::fail(__('Die Notiz braucht einen Titel.'));
        }
        $folderId = $arguments->optionalString('folderId');
        if ($folderId !== null && ! Folder::whereKey($folderId)->exists()) {
            return ToolRegistry::fail(__('Der Ordner existiert nicht.'));
        }
        $markdown = $arguments->string('markdown');
        $labels = $arguments->strings('labels') ?? [];
        $date = trim($arguments->string('date'));
        $date = $date !== '' ? $date : null;
        if ($date !== null && Day::valid($date) === null) {
            return ToolRegistry::fail(__('Das Datum muss die Form JJJJ-MM-TT haben.'));
        }

        return new Proposal(
            title: __('Notiz „:title“ anlegen', ['title' => $title]),
            run: function () use ($folderId, $title, $markdown, $labels, $date): string {
                $note = $this->notes->create($folderId, $title, $markdown, $labels, date: $date);
                $this->notes->markAiText($note);

                return __('Notiz angelegt, id: :id', ['id' => $note->id]);
            },
            detail: __('in :path', ['path' => $this->facts->folderPath($this->facts->folderTree(), $folderId)]),
            preview: ['before' => '', 'after' => Markdown::plainText($markdown, 600)],
        );
    }
}
