<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdorTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_cannot_update_other_company_profile(): void
    {
        $user1 = User::factory()->create(['role' => UserRole::Company->value]);
        $company1 = Company::factory()->create(['user_id' => $user1->id]);

        $user2 = User::factory()->create(['role' => UserRole::Company->value]);
        $company2 = Company::factory()->create(['user_id' => $user2->id]);

        $response = $this->actingAs($user1)->putJson("/api/v1/companies/{$company2->id}", [
            'name' => 'Hacked Name',
            'description' => 'Hacked Description',
            'industry' => 'Hacked Industry',
        ]);

        $response->assertStatus(403);
    }

    public function test_company_cannot_update_other_company_job_listing(): void
    {
        $user1 = User::factory()->create(['role' => UserRole::Company->value]);
        $company1 = Company::factory()->create(['user_id' => $user1->id]);

        $user2 = User::factory()->create(['role' => UserRole::Company->value]);
        $company2 = Company::factory()->create(['user_id' => $user2->id]);
        $jobListing = JobListing::factory()->create(['company_id' => $company2->id]);

        $response = $this->actingAs($user1)->putJson("/api/v1/jobs/{$jobListing->id}", [
            'title' => 'Hacked Title',
        ]);

        $response->assertStatus(403);
    }

    public function test_job_seeker_cannot_view_other_job_seeker_application(): void
    {
        $user1 = User::factory()->create(['role' => UserRole::JobSeeker->value]);
        $user2 = User::factory()->create(['role' => UserRole::JobSeeker->value]);

        $application = Application::factory()->create(['user_id' => $user2->id]);

        $response = $this->actingAs($user1)->getJson("/api/v1/applications/{$application->id}");

        $response->assertStatus(403);
    }
}