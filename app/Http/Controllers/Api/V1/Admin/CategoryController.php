<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\CreateCategory;
use App\Actions\UpdateCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Http\Resources\AdminCategoryResource;
use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    /**
     * List categories for admins.
     *
     * Active and inactive categories with their report count, 15 per page, by name.
     *
     * @throws AuthorizationException 403 for officers, residents and inactive accounts (`role:admin` middleware)
     */
    public function index(): AnonymousResourceCollection
    {
        $categories = Category::query()
            ->withCount('reports')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate((int) config('menel.admin_categories_per_page'));

        return AdminCategoryResource::collection($categories);
    }

    /**
     * Create a category.
     *
     * `name` and `slug` must be unique (422). Without `slug` it is generated from `name`.
     * The change is written to the audit log.
     *
     * @status 201
     *
     * @throws AuthorizationException 403 for officers, residents and inactive accounts (`role:admin` middleware)
     */
    public function store(StoreCategoryRequest $request, CreateCategory $createCategory): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $category = $createCategory->handle($request->categoryData(), $admin)->loadCount('reports');

        return (new AdminCategoryResource($category))->response()->setStatusCode(201);
    }

    /**
     * Update a category.
     *
     * Send only the fields to change. Categories are never deleted: `is_active: false` retires one
     * (hidden from residents and new reports; existing reports keep it), `true` restores it.
     * Every change is written to the audit log.
     *
     * @throws AuthorizationException 403 for officers, residents and inactive accounts (`role:admin` middleware)
     */
    public function update(UpdateCategoryRequest $request, Category $category, UpdateCategory $updateCategory): AdminCategoryResource
    {
        /** @var User $admin */
        $admin = $request->user();

        return new AdminCategoryResource(
            $updateCategory->handle($category, $request->categoryData(), $admin)->loadCount('reports'),
        );
    }
}
