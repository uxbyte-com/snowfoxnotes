<?php

declare(strict_types=1);

namespace App\Services\Ocr;

/** What one round of recognition achieved – sent to the browser, which keeps asking while files wait. */
final readonly class OcrStepResult
{
    /** @param  list<string>  $finished  ids of files completed in this round */
    public function __construct(
        public int $pending,
        public array $finished = [],
        public bool $busy = false,
        public ?string $error = null,
    ) {}

    /** @return array{pending:int, finished:list<string>, busy?:true, error?:string} */
    public function toArray(): array
    {
        return ['pending' => $this->pending, 'finished' => $this->finished]
            + ($this->busy ? ['busy' => true] : [])
            + ($this->error !== null ? ['error' => $this->error] : []);
    }
}
