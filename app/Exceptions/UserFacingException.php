<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An error whose message is safe to show to the user as-is: a rule the
 * input violated, a provider that refused, a package that does not verify.
 *
 * Callers catch this type and display the message; everything else is a bug
 * and bubbles up to the framework handler. For XHR requests the handler in
 * bootstrap/app.php renders it as `{"message": …}` with `$status`.
 */
class UserFacingException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
