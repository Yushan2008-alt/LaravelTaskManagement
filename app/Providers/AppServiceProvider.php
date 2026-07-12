<?php

/**
 * @OA\Info(
 *     title="Job Portal API",
 *     version="1.0.0",
 *     description="Laravel REST API for Job Portal - Companies, Job Seekers, Admins"
 * )
 * @OA\Server(
 *     url=L5_SWAGGER_CONST_HOST,
 *     description="API Server"
 * )
 * @OA\SecurityScheme(
 *     securityScheme="bearerAuth",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="JWT"
 * )
 */

namespace App\Providers;

use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Policies\ApplicationPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\JobListingPolicy;
use App\Listeners\ResetLoginAttemptCounter;
use App\Listeners\SendSuspiciousLoginNotification;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Register policies
        Gate::policy(JobListing::class, JobListingPolicy::class);
        Gate::policy(Application::class, ApplicationPolicy::class);
        Gate::policy(Company::class, CompanyPolicy::class);

        // Rate limiting for login endpoint
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->input('email') . '|' . $request->ip()
            );
        });

        // Rate limiting for register (3 per 10 minutes per IP)
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinutes(10, 3)->by($request->ip());
        });

        // Rate limiting for email verification
        RateLimiter::for('verify-email', function (Request $request) {
            return Limit::perMinute(3)->by($request->user()?->id ?: $request->ip());
        });

        // Rate limiting for job applications
        RateLimiter::for('apply', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->user()?->id ?: $request->ip()
            );
        });

        // Rate limiting for CV upload (PRD-04 §7)
        RateLimiter::for('cv-upload', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->user()?->id ?: $request->ip()
            );
        });

        // Rate limiting for forgot password (3 per 10 minutes per email) — PRD-06 §2.1
        RateLimiter::for('forgot-password', function (Request $request) {
            return Limit::perMinutes(10, 3)->by(
                $request->input('email') . '|' . $request->ip()
            );
        });

        // Register event listeners for suspicious login detection
        Event::listen(Failed::class, SendSuspiciousLoginNotification::class);
        Event::listen(Login::class, ResetLoginAttemptCounter::class);
    }
}
