<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\JobStatus;
use App\Enums\UserRole;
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
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    // ─── Users ───────────────────────────────────────────────

    public function createAdmin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->mixedCase()->numbers()->symbols()->uncompromised()],
        ]);

        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role'     => UserRole::Admin,
        ]);

        AuditLog::log('admin_created', 'Admin created: ' . $user->email, $request->user(), modelType: User::class, modelId: $user->id);

        return $this->success(new UserResource($user), 'Admin created successfully.', code: 201);
    }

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
            ->when($request->filled('is_active'), fn($q) => $q->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN)))
            ->with('company')
            ->latest()
            ->paginate(20);

        return $this->success(
            UserResource::collection($users),
            meta: [
                'page'       => $users->currentPage(),
                'last_page'  => $users->lastPage(),
                'per_page'   => $users->perPage(),
                'total'      => $users->total(),
            ]
        );
    }

    public function showUser(User $user): JsonResponse
    {
        return $this->success(new UserResource($user->load('company')));
    }

    public function updateUser(AdminUpdateUserRequest $request, User $user): JsonResponse
    {
        $user->update($request->validated());

        AuditLog::log('admin_user_updated', 'Admin updated user: ' . $user->email, $request->user(), modelType: User::class, modelId: $user->id);

        return $this->success(new UserResource($user->fresh()), 'User updated successfully.');
    }

    public function toggleUserStatus(Request $request, User $user): JsonResponse
    {
        if ($user->isAdmin()) {
            return $this->error('Cannot toggle status of another admin.', code: 403);
        }

        $user->update(['is_active' => ! $user->is_active]);

        $action = $user->is_active ? 'activated' : 'deactivated';
        AuditLog::log('admin_user_status', "Admin {$action} user: " . $user->email, $request->user(), modelType: User::class, modelId: $user->id);

        return $this->success(new UserResource($user), "User {$action} successfully.");
    }

    public function deleteUser(Request $request, User $user): JsonResponse
    {
        if ($user->isAdmin()) {
            return $this->error('Cannot delete another admin.', code: 403);
        }

        AuditLog::log('admin_user_deleted', 'Admin deleted user: ' . $user->email, $request->user(), modelType: User::class, modelId: $user->id);
        $user->delete();

        return $this->success(message: 'User deleted successfully.');
    }

    // ─── Companies ───────────────────────────────────────────

    public function listCompanies(Request $request): JsonResponse
    {
        $companies = Company::query()
            ->when($request->filled('is_verified'), fn($q) => $q->where('is_verified', filter_var($request->is_verified, FILTER_VALIDATE_BOOLEAN)))
            ->with('user')
            ->withCount('jobListings')
            ->latest()
            ->paginate(20);

        return $this->success(
            CompanyResource::collection($companies),
            meta: [
                'page'       => $companies->currentPage(),
                'last_page'  => $companies->lastPage(),
                'per_page'   => $companies->perPage(),
                'total'      => $companies->total(),
            ]
        );
    }

    public function moderateCompany(AdminModerationRequest $request, Company $company): JsonResponse
    {
        $action   = $request->action;
        $approved = $action === 'approve';

        $company->update([
            'is_verified'      => $approved,
            'status'           => $approved ? 'approved' : 'rejected',
            'rejection_reason' => $approved ? null : $request->reason,
        ]);

        AuditLog::log('admin_company_moderated', "Company {$action}d: " . $company->name, $request->user(), modelType: Company::class, modelId: $company->id);

        return $this->success(new CompanyResource($company->fresh()), "Company {$action}d successfully.");
    }

    // ─── Job Listings ─────────────────────────────────────────

    public function listJobs(Request $request): JsonResponse
    {
        $jobs = JobListing::query()
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->with(['company', 'category'])
            ->latest()
            ->paginate(20);

        return $this->success(
            JobListingResource::collection($jobs),
            meta: [
                'page'       => $jobs->currentPage(),
                'last_page'  => $jobs->lastPage(),
                'per_page'   => $jobs->perPage(),
                'total'      => $jobs->total(),
            ]
        );
    }

    public function moderateJob(AdminModerationRequest $request, JobListing $jobListing): JsonResponse
    {
        $action   = $request->action;
        $approved = $action === 'approve';

        try {
            if ($approved) {
                JobListingStateService::transition($jobListing, JobStatus::Published);
            } else {
                JobListingStateService::transition($jobListing, JobStatus::Rejected, $request->rejection_reason);
            }
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), code: 422);
        }

        AuditLog::log('admin_job_moderated', "Job listing {$action}d: " . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

        return $this->success(new JobListingResource($jobListing->fresh()), "Job listing {$action}d successfully.");
    }

    // ─── Applications ─────────────────────────────────────────

    public function listApplications(Request $request): JsonResponse
    {
        $applications = Application::query()
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->with(['jobListing.company', 'user'])
            ->latest()
            ->paginate(20);

        return $this->success(
            ApplicationResource::collection($applications),
            meta: [
                'page'       => $applications->currentPage(),
                'last_page'  => $applications->lastPage(),
                'per_page'   => $applications->perPage(),
                'total'      => $applications->total(),
            ]
        );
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

        return $this->success(
            AuditLogResource::collection($logs),
            meta: [
                'page'       => $logs->currentPage(),
                'last_page'  => $logs->lastPage(),
                'per_page'   => $logs->perPage(),
                'total'      => $logs->total(),
            ]
        );
    }

    // ─── Dashboard Stats ──────────────────────────────────────

    public function stats(): JsonResponse
    {
        return $this->success([
            'users' => [
                'total'       => User::count(),
                'active'      => User::where('is_active', true)->count(),
                'job_seekers' => User::where('role', 'job_seeker')->count(),
                'companies'   => User::where('role', 'company')->count(),
            ],
'companies' => [
                'total'     => Company::count(),
                'verified'  => Company::where('is_verified', true)->count(),
                'approved'  => Company::where('status', 'approved')->count(),
                'pending'   => Company::where('status', 'pending')->count(),
                'rejected'  => Company::where('status', 'rejected')->count(),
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
        ]);
    }
}