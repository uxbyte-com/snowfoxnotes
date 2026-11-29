<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Label;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;

final readonly class ListLabels implements Tool
{
    public function name(): string
    {
        return 'listLabels';
    }

    public function writes(): bool
    {
        return false;
    }

    public function definition(): array
    {
        return ['description' => __('Listet alle vorhandenen Labels auf.'), 'parameters' => Schema::object()];
    }

    public function evaluate(ToolArguments $arguments): string
    {
        $labels = Label::names();

        return $labels !== [] ? implode(', ', $labels) : __('Es gibt noch keine Labels.');
    }
}
