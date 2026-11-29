<?php

declare(strict_types=1);

namespace App\Enums;

/** What a swap of the program files did. */
enum UpdateOperation: string
{
    case Update = 'update';
    case Rollback = 'rollback';

    /** The word earlier releases wrote into the result file. */
    public function legacyLabel(): string
    {
        return match ($this) {
            self::Update => 'Update',
            self::Rollback => 'Zurück',
        };
    }

    /** Reads the result file of this or an earlier release. */
    public static function fromResult(mixed $operation, mixed $label): self
    {
        return self::tryFrom(is_string($operation) ? $operation : '')
            ?? ($label === self::Rollback->legacyLabel() ? self::Rollback : self::Update);
    }
}
