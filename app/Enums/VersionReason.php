<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a note version exists. `Auto` covers the quiet-period and large-change
 * snapshots; the others name the event that produced the version.
 */
enum VersionReason: string
{
    case Auto = 'auto';

    /** Overwritten by another device while this one was still typing. */
    case Conflict = 'conflict';

    /** Written offline, but the server had moved on in the meantime. */
    case Offline = 'offline';

    /** The state right before a version was restored. */
    case Restore = 'restore';

    /** Came in with a backup of the old app. */
    case Import = 'import';

    /** Addition to the date in the version list (UI text); null when the reason needs no mention. */
    public function historyNote(): ?string
    {
        if ($this === self::Auto || $this === self::Import) {
            return null;
        }

        return match ($this) {
            self::Conflict => __('von einem anderen Gerät überschrieben'),
            self::Offline => __('offline geschrieben'),
            self::Restore => __('vor dem Zurückholen'),
        };
    }
}
