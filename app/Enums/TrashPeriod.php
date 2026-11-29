<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How long trashed notes and folders are kept, in days. `Never` keeps them
 * until someone empties the trash.
 */
enum TrashPeriod: int
{
    case Week = 7;
    case Month = 30;
    case Quarter = 90;
    case Never = 0;

    public const DEFAULT = self::Month;

    /** Label of the segmented control in the settings (UI text). */
    public function label(): string
    {
        return match ($this) {
            self::Week => __(':count Tage', ['count' => 7]),
            self::Month => __(':count Tage', ['count' => 30]),
            self::Quarter => __(':count Tage', ['count' => 90]),
            self::Never => __('Nie'),
        };
    }

    /** The stored period – unknown values fall back to the default. */
    public static function fromStored(?string $value): self
    {
        return ($value === null || ! is_numeric($value) ? null : self::tryFrom((int) $value)) ?? self::DEFAULT;
    }
}
