<?php

declare(strict_types=1);

namespace App\Livewire\Authorization;

use App\Enums\Role;
use Attribute;

/**
 * Lowers (or raises) the role a Livewire action or property needs, compared
 * to the component's default. `#[Allow(Role::Reader)]` opens it to everyone
 * who may read.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY)]
final readonly class Allow
{
    public function __construct(public Role $role) {}
}
