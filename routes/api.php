<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\JobListingController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->middleware(SecurityHeaders::class)->group(function () {
    // ─── Public routes (no auth required) ────────────────────────────────────────

Route::prefix('auth')->group(function () {
        // Separate registration endpoints — role set server-side
        Route::post('register/job-seeker',   [AuthController::class, 'registerJobSeeker'])->middleware('throttle:register');
        Route::post('register/company',      [AuthController::class, 'registerCompany'])->middleware('throttle:register');
        // Login with rate limiting: 5 attempts/min per email+IP
        Route::post('login',                 [AuthController::class, 'login'])->middleware('throttle:login');
        // Password reset
        Route::post('forgot-password',       [AuthController::class, 'forgotPassword'])->middleware('throttle:forgot-password');
        Route::post('reset-password',        [AuthController::class, 'resetPassword']);
    });

    // Public read-only access
    Route::get('categories',              [CategoryController::class, 'index']);
    Route::get('categories/{category}',   [CategoryController::class, 'show']);
    Route::get('jobs',                    [JobListingController::class, 'index']);
    Route::get('jobs/{jobListing}',       [JobListingController::class, 'show']);
    Route::get('companies',               [CompanyController::class, 'index']);
    Route::get('companies/{company}',     [CompanyController::class, 'show']);
    Route::get('companies/{company}/logo', [CompanyController::class, 'logo']);

    // Email verification — public (link dari email, tidak punya Bearer token)
    Route::get('auth/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->name('verification.verify');
    Route::post('auth/email/resend', [AuthController::class, 'resendVerificationEmail'])->middleware('throttle:verify-email');

    // ─── Authenticated routes ─────────────────────────────────────────────────────

    Route::middleware('auth:sanctum')->group(function () {

        // Auth
        Route::post('auth/logout',       [AuthController::class, 'logout']);
        Route::post('auth/logout-all',   [AuthController::class, 'logoutAll']);
        Route::get('auth/tokens',        [AuthController::class, 'tokens']);
        Route::get('auth/me',            [AuthController::class, 'me']);
        // Profile
        Route::get('profile',            [ProfileController::class, 'show']);
        Route::post('profile',           [ProfileController::class, 'update']);
        Route::delete('profile/avatar',  [ProfileController::class, 'deleteAvatar']);

        // ─── Employer routes ──────────────────────────────────────────────────────

        Route::middleware(['role:company,admin', 'ability:jobs:manage-own,applications:review-own'])->group(function () {
            // Company management
            Route::post('companies',              [CompanyController::class, 'store']);
            Route::put('companies/{company}',     [CompanyController::class, 'update']);
            Route::delete('companies/{company}',  [CompanyController::class, 'destroy']);

            // Job listing management
            Route::post('jobs',                            [JobListingController::class, 'store']);
            Route::get('my-jobs',                          [JobListingController::class, 'myJobs']);
            Route::put('jobs/{jobListing}',                [JobListingController::class, 'update']);
            Route::delete('jobs/{jobListing}',             [JobListingController::class, 'destroy']);
            Route::post('jobs/{jobListing}/publish',       [JobListingController::class, 'publish']);
            Route::post('jobs/{jobListing}/close',         [JobListingController::class, 'close']);

            // Application management (employer view)
            Route::patch('applications/{application}/status', [ApplicationController::class, 'updateStatus']);
        });

        // ─── Job seeker routes ────────────────────────────────────────────────────

        Route::middleware(['role:job_seeker,admin', 'ability:applications:own'])->group(function () {
            Route::middleware('throttle:apply')->post('jobs/{jobListing}/apply', [ApplicationController::class, 'store']);
            Route::post('applications/{application}/withdraw', [ApplicationController::class, 'withdraw']);
        });

        // ─── Shared authenticated routes ──────────────────────────────────────────

        Route::get('applications',                               [ApplicationController::class, 'index']);
        Route::get('applications/{application}',                 [ApplicationController::class, 'show']);
        Route::get('applications/{application}/resume',          [ApplicationController::class, 'downloadResume']);
        Route::get('applications/{application}/cover-letter',    [ApplicationController::class, 'downloadCoverLetter']);

        // ─── Admin-only routes ────────────────────────────────────────────────────

        Route::middleware(['role:admin', 'ability:*'])->prefix('admin')->group(function () {

            Route::get('stats', [AdminController::class, 'stats']);

            // User management
            Route::get('users',                     [AdminController::class, 'listUsers']);
            Route::post('users',                    [AdminController::class, 'createAdmin']);
            Route::get('users/{user}',              [AdminController::class, 'showUser']);
            Route::put('users/{user}',              [AdminController::class, 'updateUser']);
            Route::patch('users/{user}/toggle',     [AdminController::class, 'toggleUserStatus']);
            Route::delete('users/{user}',           [AdminController::class, 'deleteUser']);

            // Company moderation
            Route::get('companies',                              [AdminController::class, 'listCompanies']);
            Route::post('companies/{company}/moderate',         [AdminController::class, 'moderateCompany']);

            // Job moderation
            Route::get('jobs',                                   [AdminController::class, 'listJobs']);
            Route::post('jobs/{jobListing}/moderate',           [AdminController::class, 'moderateJob']);

            // Application oversight
            Route::get('applications',                           [AdminController::class, 'listApplications']);

            // Audit logs
            Route::get('audit-logs',                             [AdminController::class, 'auditLogs']);

            // Category management
            Route::post('categories',             [CategoryController::class, 'store']);
            Route::put('categories/{category}',   [CategoryController::class, 'update']);
            Route::delete('categories/{category}', [CategoryController::class, 'destroy']);
        });
    });
});