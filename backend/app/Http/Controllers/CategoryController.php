<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    /**
     * List categories belonging to a business.
     */
    public function index(
        Request $request,
        Business $business,
        CategoryService $categoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $categories = $categoryService->listCategories(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            $validated['status'] ?? null
        );

        return response()->json([
            'data' => $categories->items(),
            'meta' => [
                'current_page' => $categories->currentPage(),
                'last_page' => $categories->lastPage(),
                'per_page' => $categories->perPage(),
                'total' => $categories->total(),
            ],
        ]);
    }

    /**
     * Create a category.
     */
    public function store(
        Request $request,
        Business $business,
        CategoryService $categoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $category = $categoryService->createCategory(
            $actor,
            $business,
            $validated['name'],
            $validated['description'] ?? null
        );

        return response()->json([
            'message' => 'Category created successfully.',
            'data' => $category,
        ], 201);
    }

    /**
     * Update category details.
     */
    public function update(
        Request $request,
        Business $business,
        int $category,
        CategoryService $categoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        // Preserve the existing description if it was not supplied.
        $description = array_key_exists('description', $validated)
            ? $validated['description']
            : $business->categories()
                ->whereKey($category)
                ->value('description');

        $updatedCategory = $categoryService->updateCategory(
            $actor,
            $business,
            $category,
            $validated['name'],
            $description
        );

        return response()->json([
            'message' => 'Category updated successfully.',
            'data' => $updatedCategory,
        ]);
    }

    /**
     * Activate or deactivate a category.
     */
    public function updateStatus(
        Request $request,
        Business $business,
        int $category,
        CategoryService $categoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $updatedCategory = $categoryService->changeStatus(
            $actor,
            $business,
            $category,
            $validated['status']
        );

        return response()->json([
            'message' => 'Category status updated successfully.',
            'data' => $updatedCategory,
        ]);
    }

    /**
     * Archive a category.
     */
    public function destroy(
        Request $request,
        Business $business,
        int $category,
        CategoryService $categoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $categoryService->archiveCategory(
            $actor,
            $business,
            $category
        );

        return response()->json([
            'message' => 'Category archived successfully.',
        ]);
    }
}