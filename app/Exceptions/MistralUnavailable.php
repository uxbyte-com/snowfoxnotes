<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Mistral cannot be used right now – wrong key, no connection, overloaded.
 * The file is not at fault, so recognition pauses for `$retryAfter` seconds
 * instead of marking it failed.
 *
 * `$mayHaveRun`: the connection broke off, so Mistral may have read the pages
 * and billed them all the same.
 */
final class MistralUnavailable extends UserFacingException
{
    public function __construct(string $message, public readonly int $retryAfter, public readonly bool $mayHaveRun = false)
    {
        parent::__construct($message, 503);
    }
}
