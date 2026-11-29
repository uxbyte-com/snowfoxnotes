<?php

declare(strict_types=1);

namespace App\Enums;

/** Outcome per note when a device delivers what it wrote offline (resources/js/offline/types.ts). */
enum SyncStatus: string
{
    /** The change was taken over. */
    case Applied = 'applied';

    /** The server had moved on – the offline version went into the history. */
    case Conflict = 'conflict';

    /** A note created offline now exists on the server. */
    case Created = 'created';

    /** The note was deleted for good in the meantime. */
    case Missing = 'missing';
}
