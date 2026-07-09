<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // employer who posted
            $table->string('title');
            $table->string('slug')->unique();
            $table->longText('description');
            $table->text('requirements')->nullable();
            $table->text('responsibilities')->nullable();
            $table->text('benefits')->nullable();
            $table->string('job_type');            // full_time | part_time | contract | freelance | internship | remote
            $table->string('experience_level');    // entry | junior | mid | senior | lead | executive
            $table->string('status')->default('draft'); // draft | published | closed | archived
            $table->string('location')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->default('Indonesia');
            $table->boolean('is_remote')->default(false);
            $table->unsignedBigInteger('salary_min')->nullable();
            $table->unsignedBigInteger('salary_max')->nullable();
            $table->string('salary_currency', 10)->default('IDR');
            $table->string('salary_period')->nullable(); // monthly | yearly | hourly
            $table->boolean('is_salary_visible')->default(true);
            $table->date('deadline_at')->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('applications_count')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_urgent')->default(false);
            $table->text('tags')->nullable(); // JSON array of tags
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'published_at']);
            $table->index('company_id');
            $table->index('category_id');
            $table->index('job_type');
            $table->index('experience_level');
            $table->index('is_featured');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_listings');
    }
};