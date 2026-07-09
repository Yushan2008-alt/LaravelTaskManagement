<?php

namespace App\Providers;

use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Policies\ApplicationPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\JobListingPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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

        // Rate limiting for job applications
        RateLimiter::for('apply', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->user()?->id ?: $request->ip()
            );
        });
    }
}
