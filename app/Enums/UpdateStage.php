<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The directories under storage/app/update. Releases before this one used
 * German names – they are still found (legacyName) for one release.
 */
enum UpdateStage: string
{
    /** A checked package, unpacked and ready to swap in. */
    case Staged = 'staged';

    /** The version that ran before the last swap – for going back. */
    case Previous = 'previous';

    /** Parking place while going back. */
    case Rollback = 'rollback';

    public function legacyName(): string
    {
        return match ($this) {
            self::Staged => 'neu',
            self::Previous => 'vorher',
            self::Rollback => 'zurueck',
        };
    }
}
