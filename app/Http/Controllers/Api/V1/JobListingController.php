<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\JobListing\StoreJobListingRequest;
use App\Http\Requests\JobListing\UpdateJobListingRequest;
use App\Http\Resources\JobListingResource;
use App\Models\AuditLog;
use App\Models\JobListing;
use App\Services\JobListingStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class JobListingController extends Controller
{
    private function escapeLike(string $value): string
    {
        return str_replace(['%', '_'], ['\\%', '\\_'], $value);
    }

    /**
     * List jobs with filters (public for job seekers, all for admin).
     */
    #[OA\Get(
        path: '/api/v1/jobs',
        summary: 'List published jobs',
        tags: ['Jobs'],
        parameters: [
            new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'job_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['full_time', 'part_time', 'contract', 'freelance', 'internship', 'remote'])),
            new OA\Parameter(name: 'experience_level', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['entry', 'junior', 'mid', 'senior', 'lead', 'executive'])),
            new OA\Parameter(name: 'is_remote', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'salary_min', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 0)),
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'location', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['salary_high', 'salary_low', 'latest'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of jobs',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/JobListingResource')),
                        new OA\Property(property: 'meta', type: 'object',
                            properties: [
                                new OA\Property(property: 'page', type: 'integer'),
                                new OA\Property(property: 'last_page', type: 'integer'),
                                new OA\Property(property: 'per_page', type: 'integer'),
                                new OA\Property(property: 'total', type: 'integer'),
                            ]
                        ),
                    ]
                )
            ),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $jobs = JobListing::query()
            ->when(! $request->user()?->isAdmin(), fn($q) => $q->published())
            ->when($request->filled('category_id'), fn($q) => $q->where('category_id', $request->category_id))
            ->when($request->filled('job_type'), fn($q) => $q->where('job_type', $request->job_type))
            ->when($request->filled('experience_level'), fn($q) => $q->where('experience_level', $request->experience_level))
            ->when($request->filled('is_remote'), fn($q) => $q->where('is_remote', filter_var($request->is_remote, FILTER_VALIDATE_BOOLEAN)))
            ->when($request->filled('salary_min'), fn($q) => $q->where('salary_max', '>=', $request->salary_min))
            ->when($request->filled('q'), function ($q) use ($request) {
                $q->where(function ($sq) use ($request) {
                    $search = $this->escapeLike($request->q);
                    $sq->where('title', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%');
                });
            })
            ->when($request->filled('location'), fn($q) => $q->where('location', 'like', '%' . $this->escapeLike($request->location) . '%'))
            ->when($request->filled('sort'), function ($q) use ($request) {
                $sort = $request->sort;
                if ($sort === 'salary_high') {
                    $q->orderByDesc('salary_max');
                } elseif ($sort === 'salary_low') {
                    $q->orderBy('salary_min');
                } else {
                    $q->latest('published_at');
                }
            }, function ($q) {
                $q->latest('published_at');
            })
            ->with(['company', 'category'])
            ->paginate(15);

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
     * Create a new job listing.
     */
    #[OA\Post(
        path: '/api/v1/jobs',
        summary: 'Create a new job listing',
        tags: ['Jobs'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/StoreJobListingRequest')
        ),
        responses: [
            new OA\Response(response: 201, description: 'Job listing created',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/JobListingResource'),
                        new OA\Property(property: 'message', type: 'string', example: 'Job listing created successfully.'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Company not verified'),
            new OA\Response(response: 422, description: 'Validation error'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function store(StoreJobListingRequest $request): JsonResponse
    {
        $this->authorize('create', JobListing::class);

        $company = $request->user()->company;
        if (! $company || ! $company->is_verified) {
            return $this->error('Your company must be verified before posting jobs.', code: 403);
        }

        $data = $request->validated();
        $data['company_id'] = $company->id;
        $data['user_id'] = $request->user()->id;
        $data['status'] = JobStatus::Draft;

        $job = JobListing::create($data);

        AuditLog::log('job_created', 'Job listing created: ' . $job->title, $request->user(), modelType: JobListing::class, modelId: $job->id);

        return $this->success(new JobListingResource($job->load(['company', 'category'])), 'Job listing created successfully.', code: 201);
    }

    /**
     * Get employer's own job listings.
     */
    #[OA\Get(
        path: '/api/v1/my-jobs',
        summary: 'List my company\'s job listings',
        tags: ['Jobs'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'List of my jobs',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/JobListingResource')),
                        new OA\Property(property: 'meta', type: 'object'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Not a company user'),
            new OA\Response(response: 404, description: 'Company not found'),
        ]
    )]
    public function myJobs(Request $request): JsonResponse
    {
        $user = $request->user();
        $company = $user->company;

        if (! $company) {
            return $this->error('Company not found.', code: 404);
        }

        $jobs = JobListing::where('company_id', $company->id)
            ->with(['company', 'category'])
            ->latest()
            ->paginate(15);

        return $this->success(
            JobListingResource::collection($jobs),
            meta: [
                'current_page' => $jobs->currentPage(),
                'last_page'    => $jobs->lastPage(),
                'per_page'     => $jobs->perPage(),
                'total'        => $jobs->total(),
            ]
        );
    }

    /**
     * Get a single job listing.
     */
    #[OA\Get(
        path: '/api/v1/jobs/{jobListing}',
        summary: 'Get a job listing',
        tags: ['Jobs'],
        parameters: [
            new OA\Parameter(name: 'jobListing', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Job listing',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/JobListingResource'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Forbidden - not published or not owner'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(JobListing $jobListing): JsonResponse
    {
        $this->authorize('view', $jobListing);

        if ($jobListing->isPublished()) {
            $jobListing->increment('views_count');
        }

        return $this->success(new JobListingResource($jobListing->load(['company', 'category'])));
    }

    /**
     * Update a job listing.
     */
    #[OA\Put(
        path: '/api/v1/jobs/{jobListing}',
        summary: 'Update a job listing',
        tags: ['Jobs'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'jobListing', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/UpdateJobListingRequest')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Job listing updated',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/JobListingResource'),
                        new OA\Property(property: 'message', type: 'string', example: 'Job listing updated successfully.'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function update(UpdateJobListingRequest $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('update', $jobListing);

        $data = $request->validated();
        unset($data['status']); // ponytail: status only changed via state machine (publish/close)

        // PRD-03: editing a published job reverts to pending_approval
        $wasPublished = $jobListing->isPublished();
        if ($wasPublished) {
            $data['status'] = JobStatus::Pending->value;
        }

        $jobListing->update($data);

        AuditLog::log('job_updated', 'Job listing updated: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

        return $this->success(new JobListingResource($jobListing->fresh()->load(['company', 'category'])), 'Job listing updated successfully.');
    }

    /**
     * Delete a job listing.
     */
    #[OA\Delete(
        path: '/api/v1/jobs/{jobListing}',
        summary: 'Delete a job listing',
        tags: ['Jobs'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'jobListing', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Job listing deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 409, description: 'Cannot delete job with existing applications'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(Request $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('delete', $jobListing);

        if ($jobListing->applications()->exists()) {
            return $this->error('Cannot delete a job with existing applications. Close it instead.', code: 409);
        }

        AuditLog::log('job_deleted', 'Job listing deleted: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

        $jobListing->delete();

        return $this->success(message: 'Job listing deleted successfully.');
    }

    /**
     * Submit job listing for review (publish).
     */
    #[OA\Post(
        path: '/api/v1/jobs/{jobListing}/publish',
        summary: 'Submit job for review',
        tags: ['Jobs'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'jobListing', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Job submitted for review'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Invalid state transition'),
        ]
    )]
    public function publish(Request $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('update', $jobListing);

        try {
            JobListingStateService::transition($jobListing, JobStatus::Pending);

            AuditLog::log('job_submitted', 'Job submitted for review: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

            return $this->success(new JobListingResource($jobListing->fresh()), 'Job listing submitted for review.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), code: 422);
        }
    }

    /**
     * Close a job listing.
     */
    #[OA\Post(
        path: '/api/v1/jobs/{jobListing}/close',
        summary: 'Close a job listing',
        tags: ['Jobs'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'jobListing', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Job closed successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Invalid state transition'),
        ]
    )]
    public function close(Request $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('update', $jobListing);

        try {
            JobListingStateService::transition($jobListing, JobStatus::Closed);

            AuditLog::log('job_closed', 'Job listing closed: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

            return $this->success(new JobListingResource($jobListing->fresh()), 'Job listing closed successfully.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), code: 422);
        }
    }
}