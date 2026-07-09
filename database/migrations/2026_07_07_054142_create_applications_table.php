<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // applicant
            $table->string('status')->default('pending'); // pending | reviewing | shortlisted | rejected | accepted | withdrawn
            $table->foreignId('cv_file_id')->nullable()->constrained('file_uploads')->nullOnDelete(); // uploaded CV file
            $table->text('cover_letter')->nullable();   // text cover letter
            $table->string('expected_salary')->nullable();
            $table->string('availability')->nullable();       // immediate | 2_weeks | 1_month | negotiable
            $table->text('notes')->nullable();                // employer notes (internal)
            $table->text('applicant_notes')->nullable();      // applicant additional notes
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('shortlisted_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Prevent duplicate applications
            $table->unique(['job_listing_id', 'user_id']);
            $table->index('user_id');
            $table->index('status');
            $table->index('job_listing_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};