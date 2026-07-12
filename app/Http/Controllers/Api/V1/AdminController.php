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
use Illuminate\Validation\Rules\Password;
use OpenApi\Attributes as OA;

class AdminController extends Controller
{
    // ─── Users ───────────────────────────────────────────────

    /**
     * Create a new admin user.
     */
    #[OA\Post(
        path: '/api/v1/admin/users',
        summary: 'Create a new admin user',
        tags: ['Admin - Users'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 10),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Admin created'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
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

    /**
     * List users (Admin only).
     */
    #[OA\Get(
        path: '/api/v1/admin/users',
        summary: 'List all users',
        tags: ['Admin - Users'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'role', in: 'query', schema: new OA\Schema(type: 'string', enum: ['job_seeker', 'company', 'admin'])),
            new OA\Parameter(name: 'search', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'is_active', in: 'query', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of users'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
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

    /**
     * Show a user (Admin only).
     */
    #[OA\Get(
        path: '/api/v1/admin/users/{user}',
        summary: 'Get a user by ID',
        tags: ['Admin - Users'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'User details'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function showUser(User $user): JsonResponse
    {
        return $this->success(new UserResource($user->load('company')));
    }

    /**
     * Update a user (Admin only).
     */
    #[OA\Put(
        path: '/api/v1/admin/users/{user}',
        summary: 'Update a user',
        tags: ['Admin - Users'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/AdminUpdateUserRequest')
        ),
        responses: [
            new OA\Response(response: 200, description: 'User updated'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function updateUser(AdminUpdateUserRequest $request, User $user): JsonResponse
    {
        $user->update($request->validated());

        AuditLog::log('admin_user_updated', 'Admin updated user: ' . $user->email, $request->user(), modelType: User::class, modelId: $user->id);

        return $this->success(new UserResource($user->fresh()), 'User updated successfully.');
    }

    /**
     * Toggle user active status (Admin only).
     */
    #[OA\Patch(
        path: '/api/v1/admin/users/{user}/toggle',
        summary: 'Toggle user active status',
        tags: ['Admin - Users'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'User status toggled'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden - cannot toggle admin'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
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

    /**
     * Delete a user (Admin only).
     */
    #[OA\Delete(
        path: '/api/v1/admin/users/{user}',
        summary: 'Delete a user',
        tags: ['Admin - Users'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'User deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden - cannot delete admin'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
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

    /**
     * List all companies (Admin only).
     */
    #[OA\Get(
        path: '/api/v1/admin/companies',
        summary: 'List all companies',
        tags: ['Admin - Companies'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'is_verified', in: 'query', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of companies'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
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

    /**
     * Moderate a company (approve/reject/suspend).
     */
    #[OA\Post(
        path: '/api/v1/admin/companies/{company}/moderate',
        summary: 'Moderate a company',
        tags: ['Admin - Companies'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'company', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/AdminModerationRequest')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Company moderated'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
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

    /**
     * List all jobs (Admin only).
     */
    #[OA\Get(
        path: '/api/v1/admin/jobs',
        summary: 'List all job listings',
        tags: ['Admin - Jobs'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of jobs'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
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

    /**
     * Moderate a job listing (approve/reject).
     */
    #[OA\Post(
        path: '/api/v1/admin/jobs/{jobListing}/moderate',
        summary: 'Moderate a job listing',
        tags: ['Admin - Jobs'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'jobListing', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/AdminModerationRequest')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Job moderated'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error or invalid transition'),
        ]
    )]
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

    /**
     * List all applications (Admin only).
     */
    #[OA\Get(
        path: '/api/v1/admin/applications',
        summary: 'List all applications',
        tags: ['Admin - Applications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of applications'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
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

    /**
     * List audit logs (Admin only).
     */
    #[OA\Get(
        path: '/api/v1/admin/audit-logs',
        summary: 'List audit logs',
        tags: ['Admin - Audit Logs'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'action', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'user_id', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of audit logs'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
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

    /**
     * Get admin dashboard statistics.
     */
    #[OA\Get(
        path: '/api/v1/admin/stats',
        summary: 'Get admin dashboard statistics',
        tags: ['Admin - Dashboard'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Dashboard statistics',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'object',
                            properties: [
                                new OA\Property(property: 'users', type: 'object'),
                                new OA\Property(property: 'companies', type: 'object'),
                                new OA\Property(property: 'jobs', type: 'object'),
                                new OA\Property(property: 'applications', type: 'object'),
                            ]
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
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