<?php

declare(strict_types=1);

namespace App\Enums;

/** Who sees a top-level folder – with everything in it (App\Services\Access\FolderAccess). */
enum FolderAudience: string
{
    /** Everyone on the instance – how every folder was before sharing existed. */
    case Everyone = 'everyone';

    /** Its owner and the people it is shared with (`folder_shares`) – nobody else, admins neither. */
    case Restricted = 'restricted';
}
