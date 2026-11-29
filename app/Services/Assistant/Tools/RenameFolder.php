<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Folder;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Folders;

final readonly class RenameFolder implements Tool
{
    public function __construct(private Folders $folders) {}

    public function name(): string
    {
        return 'renameFolder';
    }

    public function writes(): bool
    {
        return true;
    }

    public function definition(): array
    {
        return [
            'description' => __('Benennt einen vorhandenen Ordner um.'),
            'parameters' => Schema::object([
                'folderId' => Schema::string(),
                'name' => Schema::string(__('Neuer Name')),
            ], ['folderId', 'name']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string|Proposal
    {
        $folder = Folder::find($arguments->string('folderId'));
        if ($folder === null) {
            return ToolRegistry::fail(__('Es gibt keinen Ordner mit dieser id.'));
        }
        $name = trim($arguments->string('name'));
        if ($name === '') {
            return ToolRegistry::fail(__('Der neue Name darf nicht leer sein.'));
        }

        return new Proposal(
            title: __('Ordner umbenennen in „:name“', ['name' => $name]),
            run: function () use ($folder, $name): string {
                $this->folders->rename($folder, $name);

                return __('Ordner umbenannt.');
            },
            detail: __('bisher :name', ['name' => $folder->name]),
        );
    }
}
