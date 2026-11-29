<?php

declare(strict_types=1);

namespace App\Enums;

/** Where something dragged lands relative to a folder row (resources/js/ui/dragdrop.ts). */
enum DropEdge: string
{
    case Before = 'before';
    case After = 'after';
    case Into = 'into';
}
