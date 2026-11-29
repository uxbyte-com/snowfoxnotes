<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What an account created with the invite code becomes – or `Off`: nobody may
 * register themselves, only an admin creates accounts.
 */
enum InviteRole: string
{
    case Off = 'off';
    case Reader = 'reader';
    case User = 'user';

    /** Label of the segmented control in the settings (UI text). */
    public function label(): string
    {
        return match ($this) {
            self::Off => __('Aus'),
            self::Reader => __('Als Leser'),
            self::User => __('Als User'),
        };
    }

    /** The account role a self-registered account gets; null when registration is off. */
    public function role(): ?Role
    {
        return match ($this) {
            self::Off => null,
            self::Reader => Role::Reader,
            self::User => Role::User,
        };
    }
}
