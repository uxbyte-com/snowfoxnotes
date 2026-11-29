<?php

declare(strict_types=1);

namespace App\Services\Update;

/** Which release a directory holds: version, build time and number of files. */
final readonly class ReleaseInfo
{
    public function __construct(
        public string $version,
        public string $built = '',
        public int $files = 0,
    ) {}

    /** @param  array<mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['version'] ?? '?'),
            (string) ($data['built'] ?? ''),
            (int) ($data['files'] ?? 0),
        );
    }

    /** @return array{version:string, built:string, files:int} */
    public function toArray(): array
    {
        return ['version' => $this->version, 'built' => $this->built, 'files' => $this->files];
    }
}
