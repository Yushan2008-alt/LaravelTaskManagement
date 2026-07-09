<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\AuditLog;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $categories = Category::query()
            ->when(! $request->user()?->isAdmin(), fn($q) => $q->active())
            ->withCount('jobListings')
            ->orderBy('name')
            ->get();

        return $this->success(CategoryResource::collection($categories));
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());

        AuditLog::log('category_created', 'Category created: ' . $category->name, $request->user(), modelType: Category::class, modelId: $category->id);

        return $this->success(new CategoryResource($category), 'Category created successfully.', code: 201);
    }

    public function show(Request $request, Category $category): JsonResponse
    {
        if (! $category->is_active && ! $request->user()?->isAdmin()) {
            return $this->error('Category not found.', code: 404);
        }

        return $this->success(new CategoryResource($category));
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category->update($request->validated());

        AuditLog::log('category_updated', 'Category updated: ' . $category->name, $request->user(), modelType: Category::class, modelId: $category->id);

        return $this->success(new CategoryResource($category->fresh()), 'Category updated successfully.');
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        if ($category->jobListings()->exists()) {
            return $this->error('Cannot delete category with existing job listings.', code: 422);
        }

        AuditLog::log('category_deleted', 'Category deleted: ' . $category->name, $request->user(), modelType: Category::class, modelId: $category->id);

        $category->delete();

        return $this->success(message: 'Category deleted successfully.');
    }
}