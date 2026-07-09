<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use App\Services\ApplicationStateService;
use App\Services\JobListingStateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StateMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_state_transitions(): void
    {
        $application = Application::factory()->create([
            'status' => ApplicationStatus::Pending->value,
        ]);

        // Pending -> Reviewing
        $this->assertTrue(ApplicationStateService::canTransition(ApplicationStatus::Pending, ApplicationStatus::Reviewing));
        ApplicationStateService::transition($application, ApplicationStatus::Reviewing);
        $this->assertEquals(ApplicationStatus::Reviewing->value, $application->fresh()->status->value);

        // Reviewing -> Shortlisted
        $this->assertTrue(ApplicationStateService::canTransition(ApplicationStatus::Reviewing, ApplicationStatus::Shortlisted));
        ApplicationStateService::transition($application, ApplicationStatus::Shortlisted);
        $this->assertEquals(ApplicationStatus::Shortlisted->value, $application->fresh()->status->value);

        // Shortlisted -> Accepted
        $this->assertTrue(ApplicationStateService::canTransition(ApplicationStatus::Shortlisted, ApplicationStatus::Accepted));
        ApplicationStateService::transition($application, ApplicationStatus::Accepted);
        $this->assertEquals(ApplicationStatus::Accepted->value, $application->fresh()->status->value);

        // Accepted -> Reviewing (Invalid)
        $this->assertFalse(ApplicationStateService::canTransition(ApplicationStatus::Accepted, ApplicationStatus::Reviewing));
    }

    public function test_job_listing_state_transitions(): void
    {
        $jobListing = JobListing::factory()->create([
            'status' => JobStatus::Draft->value,
        ]);

        // Draft -> Pending
        $this->assertTrue(JobListingStateService::canTransition(JobStatus::Draft, JobStatus::Pending));
        JobListingStateService::transition($jobListing, JobStatus::Pending);
        $this->assertEquals(JobStatus::Pending->value, $jobListing->fresh()->status->value);

        // Pending -> Published
        $this->assertTrue(JobListingStateService::canTransition(JobStatus::Pending, JobStatus::Published));
        JobListingStateService::transition($jobListing, JobStatus::Published);
        $this->assertEquals(JobStatus::Published->value, $jobListing->fresh()->status->value);

        // Published -> Closed
        $this->assertTrue(JobListingStateService::canTransition(JobStatus::Published, JobStatus::Closed));
        JobListingStateService::transition($jobListing, JobStatus::Closed);
        $this->assertEquals(JobStatus::Closed->value, $jobListing->fresh()->status->value);

        // Closed -> Draft (Invalid)
        $this->assertFalse(JobListingStateService::canTransition(JobStatus::Closed, JobStatus::Draft));
    }

    public function test_company_can_update_application_status_via_api(): void
    {
        $user = User::factory()->create(['role' => UserRole::Company->value, 'email_verified_at' => now()]);
        $company = Company::factory()->create(['user_id' => $user->id]);
        $jobListing = JobListing::factory()->create(['company_id' => $company->id, 'user_id' => $user->id]);
        $application = Application::factory()->create([
            'job_listing_id' => $jobListing->id,
            'status' => ApplicationStatus::Pending->value,
        ]);

        Sanctum::actingAs($user, ['*']);
        $response = $this->patchJson("/api/v1/applications/{$application->id}/status", [
            'status' => ApplicationStatus::Reviewing->value,
        ]);

        $response->assertStatus(200);
        $this->assertEquals(ApplicationStatus::Reviewing->value, $application->fresh()->status->value);
    }
}
