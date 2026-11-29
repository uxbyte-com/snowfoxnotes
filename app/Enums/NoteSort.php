<?php

declare(strict_types=1);

namespace App\Enums;

/** Order of the note list – a device preference kept in the session. */
enum NoteSort: string
{
    case Updated = 'updated';
    case Created = 'created';
    case Title = 'title';
}
