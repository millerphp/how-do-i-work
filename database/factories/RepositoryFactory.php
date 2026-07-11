<?php

namespace Database\Factories;

use App\Models\Repository;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Repository>
 */
class RepositoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'url' => 'https://github.com/'.fake()->userName().'/'.fake()->unique()->slug(2),
            'default_ref' => 'main',
            'first_accessed_at' => now(),
            'last_accessed_at' => now(),
        ];
    }

    /**
     * Indicate that the Repository belongs to the given User.
     */
    public function forUser(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user->id,
        ]);
    }
}
