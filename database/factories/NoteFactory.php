<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Folder;
use App\Models\Note;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    protected $model = Note::class;

    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'markdown' => fake()->paragraph(),
            'author' => 'Test',
            'edited_by' => 'Test',
        ];
    }

    public function in(Folder $folder): static
    {
        return $this->state(fn (): array => ['folder_id' => $folder->id]);
    }

    public function pinned(): static
    {
        return $this->state(fn (): array => ['pinned' => true]);
    }
}
