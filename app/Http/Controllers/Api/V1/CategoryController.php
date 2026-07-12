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
use OpenApi\Attributes as OA;

class CategoryController extends Controller
{
    /**
     * List all categories.
     */
    #[OA\Get(
        path: '/api/v1/categories',
        summary: 'List all categories',
        tags: ['Categories'],
        responses: [
            new OA\Response(response: 200, description: 'List of categories'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $categories = Category::query()
            ->when(! $request->user()?->isAdmin(), fn($q) => $q->active())
            ->withCount('jobListings')
            ->orderBy('name')
            ->get();

        return $this->success(CategoryResource::collection($categories));
    }

    /**
     * Create a new category (Admin only).
     */
    #[OA\Post(
        path: '/api/v1/admin/categories',
        summary: 'Create a new category',
        tags: ['Categories'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/StoreCategoryRequest')
        ),
        responses: [
            new OA\Response(response: 201, description: 'Category created'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (Admin only)'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());

        AuditLog::log('category_created', 'Category created: ' . $category->name, $request->user(), modelType: Category::class, modelId: $category->id);

        return $this->success(new CategoryResource($category), 'Category created successfully.', code: 201);
    }

    /**
     * Show a category.
     */
    #[OA\Get(
        path: '/api/v1/categories/{category}',
        summary: 'Get a category by ID',
        tags: ['Categories'],
        parameters: [
            new OA\Parameter(name: 'category', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Category ID'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Category details'),
            new OA\Response(response: 404, description: 'Category not found'),
        ]
    )]
    public function show(Request $request, Category $category): JsonResponse
    {
        if (! $category->is_active && ! $request->user()?->isAdmin()) {
            return $this->error('Category not found.', code: 404);
        }

        return $this->success(new CategoryResource($category));
    }

    /**
     * Update a category (Admin only).
     */
    #[OA\Put(
        path: '/api/v1/admin/categories/{category}',
        summary: 'Update a category',
        tags: ['Categories'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'category', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Category ID'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/UpdateCategoryRequest')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Category updated'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (Admin only)'),
            new OA\Response(response: 422, description: 'Validation error'),
            new OA\Response(response: 404, description: 'Category not found'),
        ]
    )]
    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category->update($request->validated());

        AuditLog::log('category_updated', 'Category updated: ' . $category->name, $request->user(), modelType: Category::class, modelId: $category->id);

        return $this->success(new CategoryResource($category->fresh()), 'Category updated successfully.');
    }

    /**
     * Delete a category (Admin only).
     */
    #[OA\Delete(
        path: '/api/v1/admin/categories/{category}',
        summary: 'Delete a category',
        tags: ['Categories'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'category', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'Category ID'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Category deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden (Admin only)'),
            new OA\Response(response: 422, description: 'Cannot delete category with existing job listings'),
            new OA\Response(response: 404, description: 'Category not found'),
        ]
    )]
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