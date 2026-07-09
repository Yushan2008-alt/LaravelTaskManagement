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

class CompanyController extends Controller
{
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

    public function show(Company $company): JsonResponse
    {
        $this->authorize('view', $company);

        return $this->success(new CompanyResource($company->load('user')->loadCount('jobListings')));
    }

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

    public function logo(Company $company)
    {
        if (! $company->logo || ! Storage::disk('private')->exists($company->logo)) {
            return $this->error('Logo not found.', code: 404);
        }

        return Storage::disk('private')->response($company->logo);
    }
}