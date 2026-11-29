<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FileKind;
use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Rows only – tests that need bytes on disk write them themselves.
 *
 * @extends Factory<StoredFile>
 */
class StoredFileFactory extends Factory
{
    protected $model = StoredFile::class;

    public function definition(): array
    {
        return [
            'id' => FileKind::Attachment->idPrefix().fake()->unique()->bothify('????????'),
            'kind' => FileKind::Attachment,
            'name' => fake()->word().'.txt',
            'mime' => 'text/plain',
            'size' => 3,
            'received' => 3,
            'complete' => true,
        ];
    }

    public function ofKind(FileKind $kind): static
    {
        return $this->state(fn (): array => [
            'id' => $kind->idPrefix().fake()->unique()->bothify('????????'),
            'kind' => $kind,
        ]);
    }
}
