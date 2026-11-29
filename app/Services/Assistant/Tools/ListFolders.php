<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Folder;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;

final readonly class ListFolders implements Tool
{
    public function __construct(private NoteFacts $facts) {}

    public function name(): string
    {
        return 'listFolders';
    }

    public function writes(): bool
    {
        return false;
    }

    public function definition(): array
    {
        return [
            'description' => __('Listet alle Ordner mit ihrer id, ihrem Namen und ihrem vollständigen Pfad auf.'),
            'parameters' => Schema::object(),
        ];
    }

    public function evaluate(ToolArguments $arguments): string
    {
        $folders = Folder::orderBy('position')->get();
        if ($folders->isEmpty()) {
            return __('Es gibt noch keine Ordner.');
        }

        $tree = $this->facts->folderTree();

        return $folders->map(fn (Folder $folder): string => __('id: :id | pfad: :path', [
            'id' => $folder->id,
            'path' => $this->facts->folderPath($tree, $folder->id),
        ]))->join("\n");
    }
}
