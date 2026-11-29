<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Enums\UpdateOperation;

/** How the last swap went – shown once in the settings, then forgotten. */
final readonly class UpdateResult
{
    public function __construct(
        public bool $ok,
        public UpdateOperation $operation,
        public ?string $error = null,
    ) {}

    /** @param  array<mixed>  $data  the result file of this or an earlier release */
    public static function fromArray(array $data): self
    {
        return new self(
            (bool) ($data['ok'] ?? false),
            UpdateOperation::fromResult($data['operation'] ?? null, $data['label'] ?? null),
            is_string($data['error'] ?? null) ? $data['error'] : null,
        );
    }
}
