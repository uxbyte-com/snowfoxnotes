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

final readonly class CreateFolder implements Tool
{
    public function __construct(private NoteFacts $facts, private Folders $folders) {}

    public function name(): string
    {
        return 'createFolder';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Legt einen neuen Ordner an, wahlweise als Unterordner.'),
            'parameters' => Schema::object([
                'name' => Schema::string(__('Name des Ordners')),
                'parentId' => Schema::string(__('id des übergeordneten Ordners, weglassen für oberste Ebene')),
            ], ['name']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $name = trim($arguments->string('name'));
        if ($name === '') {
            return ToolRegistry::fail(__('Der Ordner braucht einen Namen.'));
        }
        $parentId = $arguments->optionalString('parentId');
        if ($parentId !== null && ! Folder::whereKey($parentId)->exists()) {
            return ToolRegistry::fail(__('Der übergeordnete Ordner existiert nicht.'));
        }

        return new Proposal(
            title: __('Ordner „:name“ anlegen', ['name' => $name]),
            run: fn (): string => __('Ordner angelegt, id: :id', ['id' => $this->folders->create($parentId, $name)->id]),
            detail: $parentId !== null
                ? __('in :path', ['path' => $this->facts->folderPath($this->facts->folderTree(), $parentId)])
                : __('auf oberster Ebene'),
        );
    }
}
