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

class JobListingController extends Controller
{
    private function escapeLike(string $value): string
    {
        return str_replace(['%', '_'], ['\\%', '\\_'], $value);
    }

    public function index(Request $request): JsonResponse
    {
        $jobs = JobListing::query()
            ->when(! $request->user()?->isAdmin(), fn($q) => $q->published())
            ->when($request->filled('category_id'), fn($q) => $q->where('category_id', $request->category_id))
            ->when($request->filled('job_type'), fn($q) => $q->where('job_type', $request->job_type))
            ->when($request->filled('experience_level'), fn($q) => $q->where('experience_level', $request->experience_level))
            ->when($request->filled('is_remote'), fn($q) => $q->where('is_remote', (bool) $request->is_remote))
            ->when($request->filled('search'), function ($q) use ($request) {
                $q->where(function ($sq) use ($request) {
                    $search = $this->escapeLike($request->search);
                    $sq->where('title', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%');
                });
            })
            ->when($request->filled('location'), fn($q) => $q->where('location', 'like', '%' . $this->escapeLike($request->location) . '%'))
            ->with(['company', 'category'])
            ->latest('published_at')
            ->paginate(15);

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

    public function store(StoreJobListingRequest $request): JsonResponse
    {
        $this->authorize('create', JobListing::class);

        $company = $request->user()->company;
        if (! $company || ! $company->is_verified) {
            return response()->json(['message' => 'Your company must be verified before posting jobs.'], 403);
        }

        $data = $request->validated();
        $data['company_id'] = $company->id;
        $data['status'] = JobStatus::Draft;

        $job = JobListing::create($data);

        AuditLog::log('job_created', 'Job listing created: ' . $job->title, $request->user(), modelType: JobListing::class, modelId: $job->id);

        return response()->json([
            'message' => 'Job listing created successfully.',
            'data'    => new JobListingResource($job->load(['company', 'category'])),
        ], 201);
    }

    public function show(JobListing $jobListing): JsonResponse
    {
        $this->authorize('view', $jobListing);

        $jobListing->increment('views_count');

        return response()->json([
            'data' => new JobListingResource($jobListing->load(['company', 'category'])),
        ]);
    }

    public function update(UpdateJobListingRequest $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('update', $jobListing);

        $jobListing->update($request->validated());

        AuditLog::log('job_updated', 'Job listing updated: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

        return response()->json([
            'message' => 'Job listing updated successfully.',
            'data'    => new JobListingResource($jobListing->fresh()->load(['company', 'category'])),
        ]);
    }

    public function destroy(Request $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('delete', $jobListing);

        AuditLog::log('job_deleted', 'Job listing deleted: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

        $jobListing->delete();

        return response()->json(['message' => 'Job listing deleted successfully.']);
    }

    public function publish(Request $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('update', $jobListing);

        try {
            JobListingStateService::transition($jobListing, JobStatus::Pending);

            AuditLog::log('job_submitted', 'Job submitted for review: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

            return response()->json([
                'message' => 'Job listing submitted for review.',
                'data'    => new JobListingResource($jobListing->fresh()),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function close(Request $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('update', $jobListing);

        try {
            JobListingStateService::transition($jobListing, JobStatus::Closed);

            AuditLog::log('job_closed', 'Job listing closed: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

            return response()->json([
                'message' => 'Job listing closed successfully.',
                'data'    => new JobListingResource($jobListing->fresh()),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}