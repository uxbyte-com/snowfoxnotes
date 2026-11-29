<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Text recognition failed for this one file – too large, gone from disk,
 * refused by the provider. The file is marked failed; the queue moves on.
 */
final class OcrRejected extends UserFacingException {}
