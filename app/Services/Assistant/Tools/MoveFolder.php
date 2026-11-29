<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Folder;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Folders;

final readonly class MoveFolder implements Tool
{
    public function __construct(private NoteFacts $facts, private Folders $folders) {}

    public function name(): string
    {
        return 'moveFolder';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Verschiebt einen Ordner unter einen anderen Ordner oder auf die oberste Ebene. Ein Ordner kann nicht in sich selbst oder einen eigenen Unterordner wandern.'),
            'parameters' => Schema::object([
                'folderId' => Schema::string(__('id des zu verschiebenden Ordners')),
                'parentId' => Schema::string(__('id des Zielordners, weglassen für oberste Ebene')),
            ], ['folderId']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $folder = Folder::find($arguments->string('folderId'));
        if ($folder === null) {
            return ToolRegistry::fail(__('Es gibt keinen Ordner mit dieser id.'));
        }
        $parentId = $arguments->optionalString('parentId');
        if ($parentId !== null) {
            if (! Folder::whereKey($parentId)->exists()) {
                return ToolRegistry::fail(__('Der Zielordner existiert nicht.'));
            }
            if ($parentId === $folder->id || in_array($parentId, $folder->descendantIds(), true)) {
                return ToolRegistry::fail(__('Ein Ordner kann nicht in sich selbst oder einen eigenen Unterordner wandern.'));
            }
        }
        if ($folder->parent_id === $parentId) {
            return __('Der Ordner „:name“ liegt bereits dort.', ['name' => $folder->name]);
        }

        $tree = $this->facts->folderTree();

        return new Proposal(
            title: __('Ordner „:name“ verschieben', ['name' => $folder->name]),
            run: function () use ($folder, $parentId): string {
                $this->folders->move($folder, $parentId);

                return __('Ordner verschoben.');
            },
            detail: __('von :from nach :to', [
                'from' => $this->facts->folderPath($tree, $folder->parent_id),
                'to' => $this->facts->folderPath($tree, $parentId),
            ]),
        );
    }
}
