<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Support\Ids;

/**
 * String ids with a prefix (`ID_PREFIX` on the model), assigned on creation –
 * unless the caller already brings one (backup import, offline device).
 */
trait HasPrefixedId
{
    public static function bootHasPrefixedId(): void
    {
        static::creating(function (self $model): void {
            if (! $model->getKey()) {
                $model->setAttribute($model->getKeyName(), static::newId());
            }
        });
    }

    public function initializeHasPrefixedId(): void
    {
        $this->incrementing = false;
        $this->keyType = 'string';
    }

    public static function newId(): string
    {
        return Ids::make(static::ID_PREFIX);
    }
}
