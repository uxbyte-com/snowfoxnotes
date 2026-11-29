<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * State of the text recognition of a PDF (`files.text_status`). Null in the
 * database means: not a PDF, nothing to recognise.
 */
enum OcrStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Failed = 'failed';
}
