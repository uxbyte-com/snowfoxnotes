<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Note;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Search\Search;

final readonly class SearchNotes implements Tool
{
    private const DEFAULT_LIMIT = 10;

    private const MAX_LIMIT = 30;

    /** Matches considered before sorting by date. */
    private const CANDIDATES = 200;

    public function __construct(private NoteFacts $facts, private Search $search) {}

    public function name(): string
    {
        return 'searchNotes';
    }

    public function writes(): bool
    {
        return false;
    }

    public function definition(): array
    {
        return [
            'description' => __('Sucht Notizen nach Text in Titel, Inhalt oder Labels. Ohne Suchbegriff werden die zuletzt geänderten Notizen zurückgegeben.'),
            'parameters' => Schema::object([
                'query' => Schema::string(__('Suchbegriff, optional')),
                'folderId' => Schema::string(__('Nur in diesem Ordner suchen, optional')),
                'limit' => Schema::number(__('Höchstzahl der Treffer, Standard 10')),
            ]),
        ];
    }

    public function evaluate(ToolArguments $arguments): string
    {
        $query = trim($arguments->string('query'));
        $limit = $arguments->hasNumber('limit') ? max(1, min(self::MAX_LIMIT, $arguments->int('limit', self::DEFAULT_LIMIT))) : self::DEFAULT_LIMIT;
        // Any string filters, even an empty one – as the tool always did.
        $folderId = $arguments->optionalString('folderId');
        $notes = Note::query()
            ->with('labels')
            ->when($folderId !== null, fn ($builder) => $builder->where('folder_id', $folderId))
            ->when($query !== '', fn ($builder) => $builder->whereIn('id', $this->search->matchingIds($query, self::CANDIDATES) ?? []))
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get();
        if ($notes->isEmpty()) {
            return __('Keine passende Notiz gefunden.');
        }

        $tree = $this->facts->folderTree();

        return $notes->map(fn (Note $note): string => $this->facts->noteLine($note, $tree)
            .($query !== '' ? ' | '.__('fundstelle: :text', ['text' => $this->search->snippet($note, $query)]) : ''))->join("\n");
    }
}
