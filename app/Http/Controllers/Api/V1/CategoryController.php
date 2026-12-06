<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    /**
     * List active report categories.
     *
     * Public. Returns every active category sorted by name (a small dictionary,
     * so the list is not paginated). Inactive categories are never returned.
     *
     * @unauthenticated
     */
    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            Category::query()->active()->orderBy('name')->get(),
        );
    }
}
