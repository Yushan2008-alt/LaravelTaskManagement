<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => \App\Models\User::factory(['role' => \App\Enums\UserRole::Company->value]),
            'name' => fake()->company(),
            'description' => fake()->paragraph(),
            'industry' => fake()->word(),
            'website' => fake()->url(),
            'is_verified' => true,
        ];
    }
}
