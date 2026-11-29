<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Folder;
use App\Models\Note;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Folders;
use App\Support\Format;

final readonly class TrashFolder implements Tool
{
    public function __construct(private Folders $folders) {}

    public function name(): string
    {
        return 'trashFolder';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Legt einen Ordner samt Inhalt in den Papierkorb. Von dort ist alles wiederherstellbar. Endgültig löschen kann nur der Mensch.'),
            'parameters' => Schema::object(['folderId' => Schema::string(__('id des Ordners'))], ['folderId']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $folder = Folder::find($arguments->string('folderId'));
        if ($folder === null) {
            return ToolRegistry::fail(__('Es gibt keinen Ordner mit dieser id.'));
        }
        $count = Note::where('folder_id', $folder->id)->count();

        return new Proposal(
            title: __('Ordner „:name“ in den Papierkorb', ['name' => $folder->name]),
            run: function () use ($folder): string {
                $this->folders->trash($folder->fresh() ?? $folder);

                return __('Ordner in den Papierkorb gelegt.');
            },
            detail: $count > 0
                ? trans_choice('mit :count Notiz darin|mit :count Notizen darin', $count, ['count' => Format::number($count)])
                : __('wiederherstellbar'),
        );
    }
}
