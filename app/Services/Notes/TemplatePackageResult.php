<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Support\Format;

/** What reading a template package brought – for the sentence in the gallery. */
final readonly class TemplatePackageResult
{
    public function __construct(public string $name, public int $added, public int $updated) {}

    public function sentence(): string
    {
        if ($this->added === 0 && $this->updated === 0) {
            return __('Im Paket „:name“ war keine Vorlage.', ['name' => $this->name]);
        }

        return $this->updated === 0
            ? __('„:name“: :added hinzugefügt.', ['name' => $this->name, 'added' => Format::count($this->added, 'Vorlage', 'Vorlagen')])
            : __('„:name“: :added hinzugefügt, :updated aktualisiert.', ['name' => $this->name, 'added' => Format::count($this->added, 'Vorlage', 'Vorlagen'), 'updated' => Format::count($this->updated, 'Vorlage', 'Vorlagen')]);
    }
}
