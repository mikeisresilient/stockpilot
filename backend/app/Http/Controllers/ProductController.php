<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    /**
     * List products belonging to a business.
     */
    public function index(
        Request $request,
        Business $business,
        ProductService $productService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:active,inactive'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $products = $productService->listProducts(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            $validated['status'] ?? null,
            isset($validated['category_id'])
                ? (int) $validated['category_id']
                : null,
            $validated['search'] ?? null
        );

        return response()->json([
            'data' => $products->items(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
        ]);
    }

    /**
     * Create a product.
     */
    public function store(
        Request $request,
        Business $business,
        ProductService $productService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/D',
            ],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'unit' => ['sometimes', 'string', 'max:30'],
            'cost_price' => [
                'sometimes',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],
            'selling_price' => [
                'sometimes',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],
        ]);

        $product = $productService->createProduct(
            $actor,
            $business,
            $validated
        );

        return response()->json([
            'message' => 'Product created successfully.',
            'data' => $product,
        ], 201);
    }

    /**
     * Update product details.
     */
    public function update(
        Request $request,
        Business $business,
        int $product,
        ProductService $productService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/D',
            ],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'unit' => ['sometimes', 'string', 'max:30'],
            'cost_price' => [
                'sometimes',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],
            'selling_price' => [
                'sometimes',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],
        ]);

        $updatedProduct = $productService->updateProduct(
            $actor,
            $business,
            $product,
            $validated
        );

        return response()->json([
            'message' => 'Product updated successfully.',
            'data' => $updatedProduct,
        ]);
    }

    /**
     * Activate or deactivate a product.
     */
    public function updateStatus(
        Request $request,
        Business $business,
        int $product,
        ProductService $productService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $updatedProduct = $productService->changeStatus(
            $actor,
            $business,
            $product,
            $validated['status']
        );

        return response()->json([
            'message' => 'Product status updated successfully.',
            'data' => $updatedProduct,
        ]);
    }

    /**
     * Archive a product.
     */
    public function destroy(
        Request $request,
        Business $business,
        int $product,
        ProductService $productService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $productService->archiveProduct(
            $actor,
            $business,
            $product
        );

        return response()->json([
            'message' => 'Product archived successfully.',
        ]);
    }
}