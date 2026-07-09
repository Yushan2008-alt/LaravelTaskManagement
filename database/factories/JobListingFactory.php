<?php

namespace Database\Factories;

use App\Models\JobListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobListing>
 */
class JobListingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => \App\Models\Company::factory(),
            'user_id' => \App\Models\User::factory(),
            'category_id' => \App\Models\Category::factory(),
            'title' => fake()->jobTitle(),
            'description' => fake()->paragraphs(3, true),
            'requirements' => fake()->paragraphs(2, true),
            'benefits' => fake()->paragraph(),
            'job_type' => fake()->randomElement(array_column(\App\Enums\JobType::cases(), 'value')),
            'experience_level' => fake()->randomElement(array_column(\App\Enums\ExperienceLevel::cases(), 'value')),
            'salary_min' => fake()->numberBetween(3000000, 5000000),
            'salary_max' => fake()->numberBetween(6000000, 15000000),
            'is_remote' => fake()->boolean(),
            'location' => fake()->city(),
            'status' => \App\Enums\JobStatus::Published->value,
            'published_at' => now(),
            'deadline_at' => now()->addDays(30),
        ];
    }

    public function published(): static
    {
        return $this->state(fn(array $attr) => [
            'status'       => \App\Enums\JobStatus::Published->value,
            'published_at' => now(),
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn(array $attr) => [
            'status'       => \App\Enums\JobStatus::Draft->value,
            'published_at' => null,
        ]);
    }
}
