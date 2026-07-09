<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\JobListingController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // ─── Public routes (no auth required) ────────────────────────────────────────

    Route::prefix('auth')->group(function () {
        // Separate registration endpoints — role set server-side
        Route::post('register',              [AuthController::class, 'register']);
        Route::post('register/job-seeker',   [AuthController::class, 'registerJobSeeker']);
        Route::post('register/employer',     [AuthController::class, 'registerCompany']);
        // Login with rate limiting: 5 attempts/min per email+IP
        Route::post('login',                 [AuthController::class, 'login'])->middleware('throttle:login');
    });

    // Public read-only access
    Route::get('categories',              [CategoryController::class, 'index']);
    Route::get('categories/{category}',   [CategoryController::class, 'show']);
    Route::get('jobs',                    [JobListingController::class, 'index']);
    Route::get('jobs/{jobListing}',       [JobListingController::class, 'show']);
    Route::get('companies',               [CompanyController::class, 'index']);
    Route::get('companies/{company}',     [CompanyController::class, 'show']);

    // ─── Authenticated routes ─────────────────────────────────────────────────────

    Route::middleware('auth:sanctum')->group(function () {

        // Auth
        Route::post('auth/logout',       [AuthController::class, 'logout']);
        Route::get('auth/me',            [AuthController::class, 'me']);
        // Email verification
        Route::post('auth/email/resend', [AuthController::class, 'resendVerificationEmail']);
        Route::get('auth/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->name('verification.verify');

        // Profile
        Route::get('profile',            [ProfileController::class, 'show']);
        Route::post('profile',           [ProfileController::class, 'update']);
        Route::delete('profile/avatar',  [ProfileController::class, 'deleteAvatar']);

        // ─── Employer routes ──────────────────────────────────────────────────────

        Route::middleware('role:company,admin')->group(function () {
            // Company management
            Route::post('companies',              [CompanyController::class, 'store']);
            Route::put('companies/{company}',     [CompanyController::class, 'update']);
            Route::delete('companies/{company}',  [CompanyController::class, 'destroy']);

            // Job listing management
            Route::post('jobs',                            [JobListingController::class, 'store']);
            Route::put('jobs/{jobListing}',                [JobListingController::class, 'update']);
            Route::delete('jobs/{jobListing}',             [JobListingController::class, 'destroy']);
            Route::post('jobs/{jobListing}/publish',       [JobListingController::class, 'publish']);
            Route::post('jobs/{jobListing}/close',         [JobListingController::class, 'close']);

            // Application management (employer view)
            Route::patch('applications/{application}/status', [ApplicationController::class, 'updateStatus']);
        });

        // ─── Job seeker routes ────────────────────────────────────────────────────

        Route::middleware('role:job_seeker,admin')->group(function () {
            Route::middleware('throttle:apply')->post('jobs/{jobListing}/apply', [ApplicationController::class, 'store']);
            Route::post('applications/{application}/withdraw', [ApplicationController::class, 'withdraw']);
        });

        // ─── Shared authenticated routes ──────────────────────────────────────────

        Route::get('applications',                               [ApplicationController::class, 'index']);
        Route::get('applications/{application}',                 [ApplicationController::class, 'show']);
        Route::get('applications/{application}/resume',          [ApplicationController::class, 'downloadResume']);

        // ─── Admin-only routes ────────────────────────────────────────────────────

        Route::middleware('role:admin')->prefix('admin')->group(function () {

            Route::get('stats', [AdminController::class, 'stats']);

            // User management
            Route::get('users',                     [AdminController::class, 'listUsers']);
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