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

    public function show(JobListing $jobListing): JsonResponse
    {
        $this->authorize('view', $jobListing);

        if ($jobListing->isPublished()) {
            $jobListing->increment('views_count');
        }

        return $this->success(new JobListingResource($jobListing->load(['company', 'category'])));
    }

    public function update(UpdateJobListingRequest $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('update', $jobListing);

        $data = $request->validated();
        unset($data['status']); // ponytail: status only changed via state machine (publish/close)
        $jobListing->update($data);

        AuditLog::log('job_updated', 'Job listing updated: ' . $jobListing->title, $request->user(), modelType: JobListing::class, modelId: $jobListing->id);

        return $this->success(new JobListingResource($jobListing->fresh()->load(['company', 'category'])), 'Job listing updated successfully.');
    }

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