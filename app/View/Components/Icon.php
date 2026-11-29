<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\View\Component;

/**
 * A plain icon set modelled on SF Symbols (24×24, stroke width 1.7).
 *
 * The paths live in resources/data/icons.json – the JavaScript reads the same
 * file, so menus built by Alpine show the same symbols.
 */
final class Icon extends Component
{
    /** @var array<string, string>|null */
    private static ?array $paths = null;

    public function __construct(public string $name) {}

    /** @return array<string, string> */
    public static function paths(): array
    {
        return self::$paths ??= json_decode((string) file_get_contents(resource_path('data/icons.json')), true);
    }

    public function render(): string
    {
        return <<<'BLADE'
            <svg {{ $attributes->class(['icon']) }} viewBox="0 0 24 24" aria-hidden="true" focusable="false">{!! \App\View\Components\Icon::paths()[$name] ?? '' !!}</svg>
            BLADE;
    }
}
