<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Folder;
use App\Models\Template;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Templates;
use App\Support\Day;
use App\Support\Text\Markdown;
use App\Support\Text\Placeholders;

/** New notes from a template – placeholders filled in, as the plus menu does it. */
final readonly class UseTemplate implements Tool
{
    public function __construct(private NoteFacts $facts, private Templates $templates) {}

    public function name(): string
    {
        return 'useTemplate';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Legt aus einer Vorlage (id aus listTemplates) eine neue Notiz an – oder bei einer Struktur einen Ordner mit allem darin. Platzhalter wie Datum und Kalenderwoche werden ausgefüllt.'),
            'parameters' => Schema::object([
                'templateId' => Schema::string(__('id der Vorlage')),
                'folderId' => Schema::string(__('id des Ordners, weglassen für oberste Ebene. Eine Vorlage mit eigenem Ordner legt dort an.')),
                'date' => Schema::string(__('Tag als JJJJ-MM-TT, optional: Platzhalter sprechen von diesem Tag, eine einzelne Notiz bekommt ihn als Datum')),
            ], ['templateId']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $template = Template::find(trim($arguments->string('templateId')));
        if ($template === null) {
            return ToolRegistry::fail(__('Die Vorlage gibt es nicht. listTemplates zeigt die ids.'));
        }
        $folderId = $arguments->optionalString('folderId');
        if ($folderId !== null && ! Folder::whereKey($folderId)->exists()) {
            return ToolRegistry::fail(__('Der Ordner existiert nicht.'));
        }
        $date = trim($arguments->string('date'));
        $date = $date !== '' ? $date : null;
        if ($date !== null && Day::valid($date) === null) {
            return ToolRegistry::fail(__('Das Datum muss die Form JJJJ-MM-TT haben.'));
        }
        $now = $date !== null ? Day::carbon($date) : now();
        $preview = $template->isStructure()
            ? implode("\n", array_map(fn (array $note): string => '- '.Placeholders::fill($note['title'], $now), $template->structure['notes'] ?? []))
            : Markdown::plainText(Placeholders::fill($template->markdown, $now), 600);

        return new Proposal(
            title: $template->isStructure()
                ? __('Ordner aus der Vorlage „:name“ anlegen', ['name' => $template->name])
                : __('Notiz aus der Vorlage „:name“ anlegen', ['name' => $template->name]),
            run: function () use ($template, $folderId, $date): string {
                $note = $this->templates->use($template, $folderId, $date);

                return $note !== null
                    ? __('Aus der Vorlage angelegt, id der Notiz: :id', ['id' => $note->id])
                    : __('Aus der Vorlage angelegt.');
            },
            detail: $template->folder !== ''
                ? __('in :path', ['path' => Placeholders::fill($template->folder, $now)])
                : __('in :path', ['path' => $this->facts->folderPath($this->facts->folderTree(), $folderId)]),
            preview: ['before' => '', 'after' => $preview],
        );
    }
}
