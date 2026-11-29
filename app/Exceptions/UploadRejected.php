<?php

declare(strict_types=1);

namespace App\Exceptions;

/** The server does not accept this upload (or this chunk of it). */
final class UploadRejected extends UserFacingException
{
    public function __construct(string $message, int $status = 422)
    {
        parent::__construct($message, $status);
    }
}
