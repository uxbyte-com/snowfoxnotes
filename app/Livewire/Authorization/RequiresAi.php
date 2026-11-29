<?php

declare(strict_types=1);

namespace App\Livewire\Authorization;

use Attribute;

/** The action calls the AI – only for accounts allowed to use it (it costs money). */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresAi {}
