<?php

declare(strict_types=1);

namespace App\Livewire\Authorization;

use App\Enums\Role;
use Attribute;

/**
 * The role a component's actions and properties need unless they say
 * otherwise (#[Allow]). Without it, a component needs Role::User – writing.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RequiresRole
{
    public function __construct(public Role $role) {}
}
