<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

/** The SMTP server refused or could not be reached – the reason is safe to show an admin. */
final class MailNotSent extends UserFacingException
{
    public function __construct(string $reason, ?Throwable $previous = null)
    {
        parent::__construct(__('Die E-Mail ließ sich nicht verschicken: :reason', ['reason' => $reason]), 502, $previous);
    }
}
