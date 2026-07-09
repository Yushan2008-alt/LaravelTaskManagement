<?php

namespace Database\Factories;

use App\Models\Application;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'job_listing_id' => \App\Models\JobListing::factory(),
            'user_id' => \App\Models\User::factory(),
            'cv_file_id'  => null,
            'status' => \App\Enums\ApplicationStatus::Pending->value,
        ];
    }
}
