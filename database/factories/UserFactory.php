<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Password of every factory account – tests sign in with it. */
    public const PASSWORD = 'geheim1234';

    protected $model = User::class;

    public function definition(): array
    {
        return [
            // The digits keep it apart from names tests set by hand, such as Dennis.
            'name' => fake()->unique()->firstName().fake()->numerify('##'),
            'password' => self::PASSWORD,
            'role' => Role::Admin,
            'can_use_ai' => true,
        ];
    }

    public function role(Role|string $role): static
    {
        return $this->state(fn (): array => ['role' => $role instanceof Role ? $role : Role::from($role)]);
    }

    public function admin(): static
    {
        return $this->role(Role::Admin);
    }

    public function writer(): static
    {
        return $this->role(Role::User);
    }

    public function reader(): static
    {
        return $this->role(Role::Reader);
    }

    public function withoutAi(): static
    {
        return $this->state(fn (): array => ['can_use_ai' => false]);
    }
}
