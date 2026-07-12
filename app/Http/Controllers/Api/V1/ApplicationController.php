<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Application\StoreApplicationRequest;
use App\Http\Requests\Application\UpdateApplicationStatusRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\AuditLog;
use App\Models\Application;
use App\Models\FileUpload;
use App\Models\JobListing;
use App\Notifications\ApplicationStatusChanged;
use App\Notifications\NewApplicationReceived;
use App\Services\ApplicationStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenApi\Attributes as OA;

class ApplicationController extends Controller
{
    /**
     * List applications: employers see apps for their jobs, job seekers see their own.
     */
    #[OA\Get(
        path: '/api/v1/applications',
        summary: 'List applications',
        tags: ['Applications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of applications'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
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

    /**
     * Apply to a job listing.
     */
    #[OA\Post(
        path: '/api/v1/jobs/{jobListing}/apply',
        summary: 'Apply to a job listing',
        tags: ['Applications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'jobListing', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Job listing ID'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(ref: '#/components/schemas/StoreApplicationRequest')
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Application submitted',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/ApplicationResource'),
                        new OA\Property(property: 'message', type: 'string', example: 'Application submitted successfully.'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Not a job seeker or suspended'),
            new OA\Response(response: 422, description: 'Validation error or already applied'),
        ]
    )]
    public function store(StoreApplicationRequest $request, JobListing $jobListing): JsonResponse
    {
        $this->authorize('apply', $jobListing);

        // Prevent duplicate applications (with transaction to avoid race condition)
        $application = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $jobListing) {
            $exists = Application::where('user_id', $request->user()->id)
                ->where('job_listing_id', $jobListing->id)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(
                    response()->json(['success' => false, 'message' => 'You have already applied to this job.'], 422)
                );
            }

            $data = $request->validated();
            $data['user_id'] = $request->user()->id;
            $data['job_listing_id'] = $jobListing->id;
            $data['status'] = ApplicationStatus::Pending;

            if ($request->hasFile('resume')) {
                $file = $request->file('resume');

                // ponytail: inlined CvUploadService::store (one caller)
                $allowedMimes = [
                    'application/pdf',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ];

                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $realMime = $finfo->file($file->getRealPath());

                if (! in_array($realMime, $allowedMimes, true)) {
                    throw new InvalidArgumentException("Invalid file type: {$realMime}");
                }

                $uuid     = Str::uuid()->toString();
                $ext      = $file->extension();
                $filename = "{$uuid}.{$ext}";
                $path     = date('Y/m') . '/' . $filename;

                Storage::disk('cv_storage')->putFileAs(dirname($path), $file, $filename);

                $cvUpload = FileUpload::create([
                    'user_id'           => $request->user()->id,
                    'disk'              => 'cv_storage',
                    'path'              => $path,
                    'original_filename' => $file->getClientOriginalName(),
                    'mime_type'         => $file->getMimeType(),
                    'size'              => $file->getSize(),
                    'checksum'          => hash_file('sha256', $file->getRealPath()),
                ]);

                $data['cv_file_id'] = $cvUpload->id;
            }

            if ($request->hasFile('cover_letter_file')) {
                $data['cover_letter_path'] = $request->file('cover_letter_file')->store('cover_letters', 'private');
            }

            $application = Application::create($data);
            $jobListing->increment('applications_count');

            return $application;
        });

        AuditLog::log('application_submitted', 'Applied to job: ' . $jobListing->title, $request->user(), modelType: Application::class, modelId: $application->id);

        // Notify company user
        if ($jobListing->company && $jobListing->company->user) {
            $jobListing->company->user->notify(new NewApplicationReceived($application));
        }

        return $this->success(new ApplicationResource($application->load(['jobListing.company', 'user'])), 'Application submitted successfully.', code: 201);
    }

    /**
     * View an application.
     */
    #[OA\Get(
        path: '/api/v1/applications/{application}',
        summary: 'View an application',
        tags: ['Applications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'application', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Application ID'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Application details'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden - not authorized to view'),
            new OA\Response(response: 404, description: 'Application not found'),
        ]
    )]
    public function show(Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        return $this->success(new ApplicationResource($application->load(['jobListing.company', 'user'])));
    }

    /**
     * Employer updates application status (uses state machine).
     */
    #[OA\Patch(
        path: '/api/v1/applications/{application}/status',
        summary: 'Update application status',
        tags: ['Applications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'application', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Application ID'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/UpdateApplicationStatusRequest')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Status updated'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden - not employer for this job'),
            new OA\Response(response: 422, description: 'Invalid status transition'),
        ]
    )]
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

            return $this->success(new ApplicationResource($application->fresh()->load(['jobListing', 'user'])), 'Application status updated.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), code: 422);
        }
    }

    /**
     * Job seeker withdraws their application (uses state machine).
     */
    #[OA\Post(
        path: '/api/v1/applications/{application}/withdraw',
        summary: 'Withdraw application',
        tags: ['Applications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'application', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Application ID'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Application withdrawn'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden - not your application or cannot be withdrawn'),
            new OA\Response(response: 422, description: 'Invalid transition'),
        ]
    )]
    public function withdraw(Request $request, Application $application): JsonResponse
    {
        $this->authorize('withdraw', $application);

        try {
            ApplicationStateService::transition($application, ApplicationStatus::Withdrawn);

            $application->jobListing->decrement('applications_count');

            AuditLog::log('application_withdrawn', 'Application withdrawn', $request->user(), modelType: Application::class, modelId: $application->id);

            return $this->success(message: 'Application withdrawn successfully.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), code: 422);
        }
    }

    /**
     * Download cover letter (private file).
     */
    #[OA\Get(
        path: '/api/v1/applications/{application}/cover-letter',
        summary: 'Download cover letter',
        tags: ['Applications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'application', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Application ID'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Cover letter file download'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Cover letter not found'),
        ]
    )]
    public function downloadCoverLetter(Request $request, Application $application): JsonResponse|StreamedResponse
    {
        $this->authorize('view', $application);

        if (! $application->cover_letter_path || ! Storage::disk('private')->exists($application->cover_letter_path)) {
            return $this->error('Cover letter not found.', code: 404);
        }

        return Storage::disk('private')->download(
            $application->cover_letter_path,
            'cover_letter_' . $application->id . '.pdf'
        );
    }

    /**
     * Download resume/CV (private file).
     */
    #[OA\Get(
        path: '/api/v1/applications/{application}/resume',
        summary: 'Download resume/CV',
        tags: ['Applications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'application', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Application ID'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resume file download'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Resume not found'),
        ]
    )]
    public function downloadResume(Request $request, Application $application): JsonResponse|StreamedResponse
    {
        $this->authorize('view', $application);

        if (! $application->cvFile) {
            return $this->error('Resume not found.', code: 404);
        }

        $cvFile = $application->cvFile;

        if (! Storage::disk($cvFile->disk)->exists($cvFile->path)) {
            return $this->error('Resume file not found.', code: 404);
        }

        $stream = Storage::disk($cvFile->disk)->readStream($cvFile->path);

        if (! $stream) {
            return $this->error('Unable to read resume file.', code: 404);
        }

        return response()->streamDownload(
            fn () => fpassthru($stream),
            $cvFile->original_filename
        );
    }
}