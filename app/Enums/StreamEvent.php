<?php

declare(strict_types=1);

namespace App\Enums;

/** Event types of the assistant's NDJSON stream (resources/js/assistant/chat-stream.ts reads them). */
enum StreamEvent: string
{
    /** A new answer bubble begins. */
    case Start = 'start';
    /** A piece of text for the current bubble. */
    case Delta = 'delta';
    /** A reading tool ran. */
    case Tool = 'tool';
    /** A change waits for the user's decision. */
    case Proposal = 'proposal';
    /** A proposal was decided and carried out (or not). */
    case Decided = 'decided';
    /** Notes changed – the browser redraws them. */
    case Changed = 'changed';
    /** Nothing goes on until the open proposals are decided. */
    case Await = 'await';
    case Error = 'error';
    case Done = 'done';
}
