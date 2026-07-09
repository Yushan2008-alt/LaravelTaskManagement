<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Application\StoreApplicationRequest;
use App\Http\Requests\Application\UpdateApplicationStatusRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\AuditLog;
use App\Models\Application;
use App\Models\JobListing;
use App\Notifications\ApplicationStatusChanged;
use App\Notifications\NewApplicationReceived;
use App\Services\ApplicationStateService;
use App\Services\CvUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ApplicationController extends Controller
{
    /**
     * List applications: employers see apps for their jobs, job seekers see their own.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $applications = Application::query()
            ->when($user->isJobSeeker(), fn($q) => $q->where('user_id', $user->id))
            ->when($user->isCompany(), function ($q) use ($user) {
                $q->whereHas('jobListing', fn($jq) => $jq->where('company_id', $user->company?->id));
            })
            ->when($user->isAdmin(), fn($q) => $q)
            ->with(['jobListing.company', 'user'])
            ->latest()
            ->paginate(15);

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

    /**
     * Apply to a job listing.
     */
    public function store(StoreApplicationRequest $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('apply', $jobListing);

        // Prevent duplicate applications
        $exists = Application::where('user_id', $request->user()->id)
            ->where('job_listing_id', $jobListing->id)
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'You have already applied to this job.'], 422);
        }

        $data = $request->validated();
        $data['user_id'] = $request->user()->id;
        $data['job_listing_id'] = $jobListing->id;
        $data['status'] = ApplicationStatus::Pending;

        if ($request->hasFile('resume')) {
            $cvUpload = app(CvUploadService::class)->store(
                $request->file('resume'),
                $request->user()->id
            );
            $data['cv_file_id'] = $cvUpload->id;
        }

        if ($request->hasFile('cover_letter_file')) {
            $data['cover_letter_path'] = $request->file('cover_letter_file')->store('cover_letters', 'private');
        }

        $application = Application::create($data);

        AuditLog::log('application_submitted', 'Applied to job: ' . $jobListing->title, $request->user(), modelType: Application::class, modelId: $application->id);

        // Notify company user
        if ($jobListing->company && $jobListing->company->user) {
            $jobListing->company->user->notify(new NewApplicationReceived($application));
        }

        return response()->json([
            'message' => 'Application submitted successfully.',
            'data'    => new ApplicationResource($application->load(['jobListing.company', 'user'])),
        ], 201);
    }

    public function show(Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        return response()->json([
            'data' => new ApplicationResource($application->load(['jobListing.company', 'user'])),
        ]);
    }

    /**
     * Employer updates application status (uses state machine).
     */
    public function updateStatus(UpdateApplicationStatusRequest $request, Application $application): JsonResponse
    {
        $this->authorize('updateStatus', $application);

        $toStatus = ApplicationStatus::from($request->status);

        try {
            ApplicationStateService::transition($application, $toStatus);

            if ($request->filled('notes')) {
                $application->update(['notes' => $request->notes]);
            }

            AuditLog::log('application_status_updated',
                'Application status changed to ' . $toStatus->value,
                $request->user(),
                modelType: Application::class,
                modelId: $application->id,
            );

            // Notify job seeker
            if ($application->user) {
                $application->user->notify(new ApplicationStatusChanged($application));
            }

            return response()->json([
                'message' => 'Application status updated.',
                'data'    => new ApplicationResource($application->fresh()->load(['jobListing', 'user'])),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Job seeker withdraws their application (uses state machine).
     */
    public function withdraw(Request $request, Application $application): JsonResponse
    {
        $this->authorize('withdraw', $application);

        try {
            ApplicationStateService::transition($application, ApplicationStatus::Withdrawn);

            AuditLog::log('application_withdrawn', 'Application withdrawn', $request->user(), modelType: Application::class, modelId: $application->id);

            return response()->json(['message' => 'Application withdrawn successfully.']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Download resume (private file).
     */
    public function downloadResume(Request $request, Application $application)
    {
        $this->authorize('view', $application);

        $fileUpload = $application->cvFile;

        if (! $fileUpload || ! Storage::disk($fileUpload->disk)->exists($fileUpload->path)) {
            return response()->json(['message' => 'Resume not found.'], 404);
        }

        return Storage::disk($fileUpload->disk)->download(
            $fileUpload->path,
            $fileUpload->original_filename
        );
    }
}