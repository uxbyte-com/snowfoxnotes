<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Saving rows whose primary key spans several columns – Eloquent itself only
 * knows single-column keys. The model lists the columns in `compositeKey()`.
 */
trait HasCompositeKey
{
    /** @return list<string> */
    abstract protected function compositeKey(): array;

    public function initializeHasCompositeKey(): void
    {
        $this->incrementing = false;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        foreach ($this->compositeKey() as $column) {
            $query->where($column, $this->getOriginal($column) ?? $this->getAttribute($column));
        }

        return $query;
    }
}
