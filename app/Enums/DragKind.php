<?php

declare(strict_types=1);

namespace App\Enums;

/** What is being dragged – the `kind` in data-drag (resources/js/ui/dragdrop.ts). */
enum DragKind: string
{
    case Note = 'note';
    case Folder = 'folder';
}
