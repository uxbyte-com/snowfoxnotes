<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

/** The update feed could not be reached or sent something unreadable. */
final class UpdateCheckFailed extends UserFacingException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 502, $previous);
    }
}
