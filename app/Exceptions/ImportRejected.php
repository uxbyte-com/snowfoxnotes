<?php

declare(strict_types=1);

namespace App\Exceptions;

/** The uploaded file is not a backup or an export of another app this app can read. */
final class ImportRejected extends UserFacingException {}
