<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FileUploadTest extends TestCase
{
    use RefreshDatabase;

    private function fakePdf(int $kb = 128): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Size 2 >>\nstartxref\n20\n%%EOF" . str_repeat('x', $kb * 1024);
        $path = tempnam(sys_get_temp_dir(), 'pdf_');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'resume.pdf', 'application/pdf', null, true);
    }

    public function test_job_seeker_can_upload_resume_when_applying(): void
    {
        Storage::fake('cv_storage');

        $user    = User::factory()->create(['role' => UserRole::JobSeeker->value, 'email_verified_at' => now()]);
        $company = Company::factory()->create();
        $job     = JobListing::factory()->published()->create(['company_id' => $company->id]);
        $resume  = $this->fakePdf();

        Sanctum::actingAs($user, ['*']);
        $response = $this->postJson("/api/v1/jobs/{$job->id}/apply", [
            'resume' => $resume,
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('applications', [
            'job_listing_id' => $job->id,
            'user_id'        => $user->id,
        ]);
    }

    public function test_invalid_file_type_is_rejected(): void
    {
        Storage::fake('cv_storage');

        $user    = User::factory()->create(['role' => UserRole::JobSeeker->value, 'email_verified_at' => now()]);
        $company = Company::factory()->create();
        $job     = JobListing::factory()->published()->create(['company_id' => $company->id]);
        $exe     = UploadedFile::fake()->create('malicious.exe', 1024, 'application/x-msdownload');

        Sanctum::actingAs($user, ['*']);
        $response = $this->postJson("/api/v1/jobs/{$job->id}/apply", [
            'resume' => $exe,
        ]);

        $response->assertStatus(422);
    }

    public function test_unauthenticated_user_cannot_apply(): void
    {
        $company = Company::factory()->create();
        $job     = JobListing::factory()->published()->create(['company_id' => $company->id]);
        $resume  = $this->fakePdf();

        $response = $this->postJson("/api/v1/jobs/{$job->id}/apply", [
            'resume' => $resume,
        ]);

        $response->assertStatus(401);
    }
}
