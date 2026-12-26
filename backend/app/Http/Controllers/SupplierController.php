<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    /**
     * List and search suppliers belonging to a business.
     */
    public function index(
        Request $request,
        Business $business,
        SupplierService $supplierService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:active,inactive'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $suppliers = $supplierService->listSuppliers(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            $validated['status'] ?? null,
            $validated['search'] ?? null
        );

        return response()->json([
            'data' => $suppliers->items(),
            'meta' => [
                'current_page' => $suppliers->currentPage(),
                'last_page' => $suppliers->lastPage(),
                'per_page' => $suppliers->perPage(),
                'total' => $suppliers->total(),
            ],
        ]);
    }

    /**
     * Retrieve a supplier's details.
     */
    public function show(
        Request $request,
        Business $business,
        int $supplier,
        SupplierService $supplierService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $record = $supplierService->getSupplier(
            $actor,
            $business,
            $supplier
        );

        return response()->json([
            'data' => $record,
        ]);
    }

    /**
     * Create a supplier.
     */
    public function store(
        Request $request,
        Business $business,
        SupplierService $supplierService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $supplier = $supplierService->createSupplier(
            $actor,
            $business,
            $validated
        );

        return response()->json([
            'message' => 'Supplier created successfully.',
            'data' => $supplier,
        ], 201);
    }

    /**
     * Update supplier details.
     */
    public function update(
        Request $request,
        Business $business,
        int $supplier,
        SupplierService $supplierService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $updatedSupplier = $supplierService->updateSupplier(
            $actor,
            $business,
            $supplier,
            $validated
        );

        return response()->json([
            'message' => 'Supplier updated successfully.',
            'data' => $updatedSupplier,
        ]);
    }

    /**
     * Activate or deactivate a supplier.
     */
    public function updateStatus(
        Request $request,
        Business $business,
        int $supplier,
        SupplierService $supplierService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $updatedSupplier = $supplierService->changeStatus(
            $actor,
            $business,
            $supplier,
            $validated['status']
        );

        return response()->json([
            'message' => 'Supplier status updated successfully.',
            'data' => $updatedSupplier,
        ]);
    }

    /**
     * Archive a supplier.
     */
    public function destroy(
        Request $request,
        Business $business,
        int $supplier,
        SupplierService $supplierService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $supplierService->archiveSupplier(
            $actor,
            $business,
            $supplier
        );

        return response()->json([
            'message' => 'Supplier archived successfully.',
        ]);
    }
}