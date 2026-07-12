<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Company\StoreCompanyRequest;
use App\Http\Requests\Company\UpdateCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\AuditLog;
use App\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;

class CompanyController extends Controller
{
    /**
     * List companies (public for verified, all for admin).
     */
    #[OA\Get(
        path: '/api/v1/companies',
        summary: 'List companies',
        tags: ['Companies'],
        responses: [
            new OA\Response(response: 200, description: 'List of companies',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/CompanyResource')),
                        new OA\Property(property: 'meta', type: 'object'),
                    ]
                )
            ),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $companies = Company::query()
            ->when(! $request->user()?->isAdmin(), fn($q) => $q->verified())
            ->with('user')
            ->withCount('jobListings')
            ->latest()
            ->paginate(15);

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
     * Register a new company (Employer only).
     */
    #[OA\Post(
        path: '/api/v1/companies',
        summary: 'Register a company',
        tags: ['Companies'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/StoreCompanyProfileRequest')
        ),
        responses: [
            new OA\Response(response: 201, description: 'Company registered'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Not a company user'),
            new OA\Response(response: 422, description: 'Validation error or already has company'),
        ]
    )]
    public function store(StoreCompanyRequest $request): JsonResponse
    {
        // Each employer can only have one company
        if ($request->user()->company()->exists()) {
            return $this->error('You already have a registered company.', code: 422);
        }

        $data = $request->validated();

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'private');
        }

        $data['user_id'] = $request->user()->id;
        $company = Company::create($data);

        AuditLog::log('company_created', 'Company created: ' . $company->name, $request->user(), modelType: Company::class, modelId: $company->id);

        return $this->success(new CompanyResource($company), 'Company registered successfully. Awaiting admin approval.', code: 201);
    }

    /**
     * Show a company.
     */
    #[OA\Get(
        path: '/api/v1/companies/{company}',
        summary: 'Get a company',
        tags: ['Companies'],
        parameters: [
            new OA\Parameter(name: 'company', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Company details'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(Company $company): JsonResponse
    {
        $this->authorize('view', $company);

        return $this->success(new CompanyResource($company->load('user')->loadCount('jobListings')));
    }

    /**
     * Update a company (Employer/Admin).
     */
    #[OA\Put(
        path: '/api/v1/companies/{company}',
        summary: 'Update company',
        tags: ['Companies'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'company', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/UpdateCompanyRequest')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Company updated'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(UpdateCompanyRequest $request, Company $company): JsonResponse
    {
        $this->authorize('update', $company);

        $data = $request->validated();

        if ($request->hasFile('logo')) {
            if ($company->logo) {
                Storage::disk('private')->delete($company->logo);
            }
            $data['logo'] = $request->file('logo')->store('logos', 'private');
        }

        $company->update($data);

        AuditLog::log('company_updated', 'Company updated: ' . $company->name, $request->user(), modelType: Company::class, modelId: $company->id);

        return $this->success(new CompanyResource($company->fresh()), 'Company updated successfully.');
    }

    /**
     * Delete a company (Employer/Admin).
     */
    #[OA\Delete(
        path: '/api/v1/companies/{company}',
        summary: 'Delete a company',
        tags: ['Companies'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'company', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Company deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (Admin only)'),
        ]
    )]
    public function destroy(Request $request, Company $company): JsonResponse
    {
        $this->authorize('delete', $company);

        if ($company->logo) {
            Storage::disk('private')->delete($company->logo);
        }

        AuditLog::log('company_deleted', 'Company deleted: ' . $company->name, $request->user(), modelType: Company::class, modelId: $company->id);

        $company->delete();

        return $this->success(message: 'Company deleted successfully.');
    }

    /**
     * Get company logo.
     */
    #[OA\Get(
        path: '/api/v1/companies/{company}/logo',
        summary: 'Get company logo',
        tags: ['Companies'],
        parameters: [
            new OA\Parameter(name: 'company', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Company logo image'),
            new OA\Response(response: 404, description: 'Logo not found'),
        ]
    )]
    public function logo(Company $company)
    {
        if (! $company->logo || ! Storage::disk('private')->exists($company->logo)) {
            return $this->error('Logo not found.', code: 404);
        }

        return Storage::disk('private')->response($company->logo);
    }
}