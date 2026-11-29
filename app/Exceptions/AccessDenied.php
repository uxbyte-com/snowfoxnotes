<?php

declare(strict_types=1);

namespace App\Exceptions;

/** A change in a folder the account may only read – or not see at all (App\Services\Access\FolderAccess). */
final class AccessDenied extends UserFacingException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? __('Dafür fehlen dir in diesem Ordner die Rechte – du darfst ihn nur lesen.'), 403);
    }
}
