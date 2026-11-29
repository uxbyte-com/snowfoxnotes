<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Template;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Support\Format;

/** The templates of the instance – what useTemplate makes notes from. */
final readonly class ListTemplates implements Tool
{
    public function name(): string
    {
        return 'listTemplates';
    }

    public function writes(): bool
    {
        return false;
    }

    public function definition(): array
    {
        return [
            'description' => __('Listet die Vorlagen dieser Instanz mit ihren ids – für useTemplate. Eine Vorlage ist eine Notiz oder eine Struktur aus Ordnern und Notizen.'),
            'parameters' => Schema::object([]),
        ];
    }

    public function evaluate(ToolArguments $arguments): string
    {
        $templates = Template::query()->orderBy('category')->orderBy('name')->get();
        if ($templates->isEmpty()) {
            return __('Es gibt noch keine Vorlagen.');
        }

        return $templates->map(function (Template $template): string {
            $facts = array_filter([
                $template->isStructure()
                    ? __('Struktur mit :notes', ['notes' => Format::count(count($template->structure['notes'] ?? []), 'Notiz', 'Notizen')])
                    : __('eine Notiz'),
                $template->category,
                $template->folder !== '' ? __('legt in „:folder“ an', ['folder' => $template->folder]) : '',
            ]);

            return '- '.$template->name.' (id: '.$template->id.') – '.implode(' · ', $facts)
                .($template->description !== '' ? "\n  ".$template->description : '');
        })->implode("\n");
    }
}
