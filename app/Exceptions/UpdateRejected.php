<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

/** An update package failed verification, or the installation cannot update itself. */
final class UpdateRejected extends UserFacingException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 422, $previous);
    }
}
