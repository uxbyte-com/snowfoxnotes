<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Folder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Folder>
 */
class FolderFactory extends Factory
{
    protected $model = Folder::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'color' => 'blue',
            'position' => 0,
        ];
    }

    public function childOf(Folder $parent): static
    {
        return $this->state(fn (): array => ['parent_id' => $parent->id]);
    }
}
