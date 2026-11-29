<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Models\User;
use Livewire\Form;

/** The account being edited in the member list: its name and, when entered, a new password. */
final class EditAccountForm extends Form
{
    public ?int $id = null;

    public string $name = '';

    public string $password = '';

    public function start(User $user): void
    {
        $this->id = $user->id;
        $this->name = $user->name;
        $this->password = '';
    }

    public function user(): ?User
    {
        return $this->id !== null ? User::find($this->id) : null;
    }

    public function isEditing(User $user): bool
    {
        return $this->id === $user->id;
    }
}
