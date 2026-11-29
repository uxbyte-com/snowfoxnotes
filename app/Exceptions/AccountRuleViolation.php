<?php

declare(strict_types=1);

namespace App\Exceptions;

/** An account rule was violated: name taken, password too short, last admin. */
final class AccountRuleViolation extends UserFacingException {}
