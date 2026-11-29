<?php

declare(strict_types=1);

namespace App\Enums;

/** What the selection mode of the list does with several notes at once. */
enum BulkAction: string
{
    case Move = 'move';
    case Label = 'label';
    case Pin = 'pin';
    case Trash = 'trash';
    case Restore = 'restore';
    case Destroy = 'destroy';

    /** Do the notes leave the view? */
    public function removesNotes(): bool
    {
        return $this === self::Trash || $this === self::Destroy;
    }
}
