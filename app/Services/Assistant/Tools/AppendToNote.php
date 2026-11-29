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
use App\Support\Text\Markdown;

final readonly class AppendToNote implements Tool
{
    public function __construct(private NoteFacts $facts, private Notes $notes) {}

    public function name(): string
    {
        return 'appendToNote';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Hängt Markdown an das Ende einer Notiz an, ohne den bisherigen Inhalt zu verlieren.'),
            'parameters' => Schema::object([
                'noteId' => Schema::string(),
                'markdown' => Schema::string(__('Der anzuhängende Text')),
            ], ['noteId', 'markdown']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $note = Note::find($arguments->string('noteId'));
        if ($note === null) {
            return ToolRegistry::fail(__('Es gibt keine Notiz mit dieser id.'));
        }
        $addition = trim($arguments->string('markdown'));
        if ($addition === '') {
            return ToolRegistry::fail(__('Es wurde kein Text übergeben.'));
        }

        return new Proposal(
            title: __('An „:title“ anhängen', ['title' => $this->facts->title($note, __('ohne Titel'))]),
            run: function () use ($note, $addition): string {
                $fresh = $note->fresh() ?? $note;
                $this->notes->updateContent($fresh, markdown: self::joined($fresh->markdown, $addition));
                $this->notes->markAiText($fresh);

                return __('Text angehängt.');
            },
            preview: [
                'before' => Markdown::plainText($note->markdown, 400),
                'after' => Markdown::plainText(self::joined($note->markdown, $addition), 600),
            ],
            notes: [$note->id],
        );
    }

    private static function joined(string $markdown, string $addition): string
    {
        return trim($markdown) !== '' ? trim($markdown)."\n\n".$addition : $addition;
    }
}
