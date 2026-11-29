<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use Livewire\Form;

/**
 * What the sign-in page asks for. Signing in, `name` may hold the address too;
 * the invite code and the (voluntary) address only when creating an account.
 */
final class SignInForm extends Form
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $code = '';
}
