<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use Livewire\Form;

/** Changing one's own password: the current one proves it is really you. */
final class PasswordChangeForm extends Form
{
    public string $current = '';

    public string $new = '';
}
