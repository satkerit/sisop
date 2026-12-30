<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\SopCategory;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class CategoryController extends ApiController
{
    public function __construct(
        private readonly CategoryService $categories,
    ) {}

    public function index(): JsonResponse
    {
        return $this->success($this->categories->tree(), 'Daftar kategori.');
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($request->validated());

        return $this->success((new CategoryResource($category))->resolve(), 'Kategori berhasil dibuat.', 201);
    }

    public function update(UpdateCategoryRequest $request, SopCategory $category): JsonResponse
    {
        $category = $this->categories->update($category, $request->validated());

        return $this->success((new CategoryResource($category))->resolve(), 'Kategori berhasil diperbarui.');
    }

    public function destroy(SopCategory $category): Response
    {
        $this->categories->delete($category);

        return response()->noContent();
    }
}
