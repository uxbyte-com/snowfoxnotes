<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Enums\Role;
use Livewire\Form;

/** An account an admin creates – name and password are passed on in person. */
final class NewAccountForm extends Form
{
    public string $name = '';

    public string $password = '';

    public string $role = 'user';

    public bool $mayUseAi = true;

    public function role(): Role
    {
        return Role::tryFrom($this->role) ?? Role::User;
    }
}
