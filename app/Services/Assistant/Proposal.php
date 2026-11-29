<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use Closure;

/** A change the assistant suggests; it only runs after the user accepted it. */
final readonly class Proposal
{
    /**
     * @param  array{before:string, after:string}|null  $preview  text before and after, for the card
     * @param  list<string>  $notes  ids of notes the change affects – the browser redraws them
     * @param  Closure(): string  $run  carries the change out; returns the message for the model
     */
    public function __construct(
        public string $title,
        public Closure $run,
        public ?string $detail = null,
        public ?array $preview = null,
        public array $notes = [],
    ) {}
}
