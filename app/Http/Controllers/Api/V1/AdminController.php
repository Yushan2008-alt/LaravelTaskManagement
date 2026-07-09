<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\JobStatus;
use App\Http\Requests\Admin\AdminModerationRequest;
use App\Http\Requests\Admin\AdminUpdateUserRequest;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\JobListingResource;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use App\Http\Controllers\Controller;
use App\Services\JobListingStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    // ─── Users ───────────────────────────────────────────────

    public function listUsers(Request $request): JsonResponse
    {
        $users = User::query()
            ->when($request->filled('role'), fn($q) => $q->where('role', $request->role))
            ->when($request->filled('search'), function ($q) use ($request) {
                $q->where(function ($sq) use ($request) {
                    $sq->where('name', 'like', '%' . $request->search . '%')
                        ->orWhere('email', 'like', '%' . $request->search . '%');
                });
            })
            ->when($request->filled('is_active'), fn($q) => $q->where('is_active', (bool) $request->is_active))
            ->with('company')
            ->latest()
            ->paginate(20);

        return response()->json([
            'data' => UserResource::collection($users),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page'    => $users->lastPage(),
                'per_page'     => $users->perPage(),
                'total'        => $users->total(),
            ],
        ]);
    }

    public function showUser(User $user): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($user->load('company')),
        ]);
    }

    public function updateUser(AdminUpdateUserRequest $request, User $user): JsonResponse
    {
        $user->update($request->validated());

        AuditLog::log('admin_user_updated', 'Admin updated user: ' . $user->email, $request->user(), modelType: User::class, modelId: $user->id);

        return response()->json([
            'message' => 'User updated successfully.',
            'data'    => new UserResource($user->fresh()),
        ]);
    }

    public function toggleUserStatus(Request $request, User $user): JsonResponse
    {
        $user->update(['is_active' => ! $user->is_active]);

        $action = $user->is_active ? 'activated' : 'deactivated';
        AuditLog::log('admin_user_status', "Admin {$action} user: " . $user->email, $request->user(), modelType: User::class, modelId: $user->id);

        return response()->json([
            'message' => "User {$action} successfully.",
            'data'    => new UserResource($user),
        ]);
    }

    public function deleteUser(Request $request, User $user): JsonResponse
    {
        AuditLog::log('admin_user_deleted', 'Admin deleted user: ' . $user->email, $request->user(), modelType: User::class, modelId: $user->id);
        $user->delete();

        return response()->json(['message' => 'User deleted successfully.']);
    }

    // ─── Companies ───────────────────────────────────────────

    public function listCompanies(Request $request): JsonResponse
    {
        $companies = Company::query()
            ->when($request->filled('is_verified'), fn($q) => $q->where('is_verified', (bool) $request->is_verified))
            ->with('user')
            ->withCount('jobListings')
            ->latest()
            ->paginate(20);

        return response()->json([
            'data' => CompanyResource::collection($companies),
            'meta' => [
                'current_page' => $companies->currentPage(),
                'last_page'    => $companies->lastPage(),
                'per_page'     => $companies->perPage(),
                'total'        => $companies->total(),
            ],
        ]);
    }

    public function moderateCompany(AdminModerationRequest $request, Company $company): JsonResponse
    {
        $action   = $request->action;
        $approved = $action === 'approve';

        $company->update([
            'is_verified'       => $approved,
            'rejection_reason'  => $approved ? null : $request->reason,
        ]);

        AuditLog::log('admin_company_moderated', "Company {$action}d: " . $company->name, $request->user(), modelType: Company::class, modelId: $company->id);

        return response()->json([
            'message' => "Company {$action}d successfully.",
            'data'    => new CompanyResource($company->fresh()),
        ]);
    }

    // ─── Job Listings ─────────────────────────────────────────

    public function listJobs(Request $request): JsonResponse
    {
        $jobs = JobListing::query()
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->with(['company', 'category'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'data' => JobListingResource::collection($jobs),
            'meta' => [
                'current_page' => $jobs->currentPage(),
                'last_page'    => $jobs->lastPage(),
                'per_page'     => $jobs->perPage(),
                'total'        => $jobs->total(),
            ],
        ]);
    }

    public function moderateJob(AdminModerationRequest $request, JobListing $jobListing): JsonResponse
    {
        $action   = $request->action;
        $approved = $action === 'approve';

        try {
            if ($approved) {
                JobListingStateService::transition($jobListing, JobStatus::Published);
            } else {
                JobListingStateService::transition($jobListing, JobStatus::Rejected, $request->reason);
            }
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        AuditLog::log('admin_job_moderated', "Job listing {$action}d: " . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

        return response()->json([
            'message' => "Job listing {$action}d successfully.",
            'data'    => new JobListingResource($jobListing->fresh()),
        ]);
    }

    // ─── Applications ─────────────────────────────────────────

    public function listApplications(Request $request): JsonResponse
    {
        $applications = Application::query()
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->with(['jobListing.company', 'user'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'data' => ApplicationResource::collection($applications),
            'meta' => [
                'current_page' => $applications->currentPage(),
                'last_page'    => $applications->lastPage(),
                'per_page'     => $applications->perPage(),
                'total'        => $applications->total(),
            ],
        ]);
    }

    // ─── Audit Logs ───────────────────────────────────────────

    public function auditLogs(Request $request): JsonResponse
    {
        $logs = AuditLog::query()
            ->when($request->filled('action'), fn($q) => $q->where('action', $request->action))
            ->when($request->filled('user_id'), fn($q) => $q->where('user_id', $request->user_id))
            ->with('user')
            ->latest()
            ->paginate(50);

        return response()->json([
            'data' => AuditLogResource::collection($logs),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
                'per_page'     => $logs->perPage(),
                'total'        => $logs->total(),
            ],
        ]);
    }

    // ─── Dashboard Stats ──────────────────────────────────────

    public function stats(): JsonResponse
    {
        return response()->json([
            'data' => [
                'users' => [
                    'total'       => User::count(),
                    'active'      => User::where('is_active', true)->count(),
                    'job_seekers' => User::where('role', 'job_seeker')->count(),
                    'companies'   => User::where('role', 'company')->count(),
                ],
                'companies' => [
                    'total'    => Company::count(),
                    'verified' => Company::where('is_verified', true)->count(),
                    'pending'  => Company::where('is_verified', false)->count(),
                ],
                'jobs' => [
                    'total'     => JobListing::count(),
                    'published' => JobListing::where('status', 'published')->count(),
                    'pending'   => JobListing::where('status', 'pending')->count(),
                    'draft'     => JobListing::where('status', 'draft')->count(),
                ],
                'applications' => [
                    'total'   => Application::count(),
                    'pending' => Application::where('status', 'pending')->count(),
                ],
            ],
        ]);
    }
}