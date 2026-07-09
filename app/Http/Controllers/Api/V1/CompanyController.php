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

    public function store(StoreCompanyRequest $request): JsonResponse
    {
        // Each employer can only have one company
        if ($request->user()->company()->exists()) {
            return response()->json(['message' => 'You already have a registered company.'], 422);
        }

        $data = $request->validated();

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $data['user_id'] = $request->user()->id;
        $company = Company::create($data);

        AuditLog::log('company_created', 'Company created: ' . $company->name, $request->user(), modelType: Company::class, modelId: $company->id);

        return response()->json([
            'message' => 'Company registered successfully. Awaiting admin approval.',
            'data'    => new CompanyResource($company),
        ], 201);
    }

    public function show(Company $company): JsonResponse
    {
        $this->authorize('view', $company);

        return response()->json([
            'data' => new CompanyResource($company->load('user')->loadCount('jobListings')),
        ]);
    }

    public function update(UpdateCompanyRequest $request, Company $company): JsonResponse
    {
        $this->authorize('update', $company);

        $data = $request->validated();

        if ($request->hasFile('logo')) {
            if ($company->logo) {
                Storage::disk('public')->delete($company->logo);
            }
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $company->update($data);

        AuditLog::log('company_updated', 'Company updated: ' . $company->name, $request->user(), modelType: Company::class, modelId: $company->id);

        return response()->json([
            'message' => 'Company updated successfully.',
            'data'    => new CompanyResource($company->fresh()),
        ]);
    }

    public function destroy(Request $request, Company $company): JsonResponse
    {
        $this->authorize('delete', $company);

        if ($company->logo) {
            Storage::disk('public')->delete($company->logo);
        }

        AuditLog::log('company_deleted', 'Company deleted: ' . $company->name, $request->user(), modelType: Company::class, modelId: $company->id);

        $company->delete();

        return response()->json(['message' => 'Company deleted successfully.']);
    }
}