<?php

declare(strict_types=1);

namespace App\Enums;

/** State of a change the assistant proposed (resources/js/assistant/chat-stream.ts mirrors it). */
enum ActionStatus: string
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Rejected = 'rejected';
    case Failed = 'failed';
}
