<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Account roles, from most to least powerful. Stored as-is in `users.role`.
 */
enum Role: string
{
    case Admin = 'admin';
    case User = 'user';
    case Reader = 'reader';

    /** @return array<string, string> value => label, for a choice */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $role): array => ['value' => $role->value, 'label' => $role->label()], self::cases()), 'label', 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Admin'),
            self::User => __('User'),
            self::Reader => __('Leser'),
        };
    }

    /** One sentence explaining what the role may do (UI text). */
    public function hint(): string
    {
        return match ($this) {
            self::Admin => __('Darf alles – auch Konten, Schlüssel und Updates.'),
            self::User => __('Schreibt und ordnet, verwaltet aber keine Konten, Schlüssel oder Updates.'),
            self::Reader => __('Liest nur.'),
        };
    }

    public function canWrite(): bool
    {
        return $this !== self::Reader;
    }
}
