<?php

declare(strict_types=1);

namespace App\Enums;

/** How often the instance backs itself up (App\Services\Backup\AutoBackup). */
enum BackupInterval: string
{
    case Off = 'off';
    case Daily = 'daily';
    case Weekly = 'weekly';

    /** A fresh instance does not back up by itself – where to keep it is the admin's decision. */
    public const DEFAULT = self::Off;

    /** Label of the segmented control in the settings (UI text). */
    public function label(): string
    {
        return match ($this) {
            self::Off => __('Aus'),
            self::Daily => __('Täglich'),
            self::Weekly => __('Wöchentlich'),
        };
    }

    /**
     * Time from one backup to the next. An hour short of the full day: a
     * backup that ran at 9:05 yesterday is due again at the first visit after 8:05.
     */
    public function seconds(): int
    {
        return match ($this) {
            self::Off => 0,
            self::Daily => 23 * 3600,
            self::Weekly => 7 * 86400 - 3600,
        };
    }

    /** The stored interval – unknown values fall back to the default. */
    public static function fromStored(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::DEFAULT;
    }
}
