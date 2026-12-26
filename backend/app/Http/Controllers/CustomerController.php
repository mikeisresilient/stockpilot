<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /**
     * List and search customers belonging to a business.
     */
    public function index(
        Request $request,
        Business $business,
        CustomerService $customerService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:active,inactive'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $customers = $customerService->listCustomers(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            $validated['status'] ?? null,
            $validated['search'] ?? null
        );

        return response()->json([
            'data' => $customers->items(),
            'meta' => [
                'current_page' => $customers->currentPage(),
                'last_page' => $customers->lastPage(),
                'per_page' => $customers->perPage(),
                'total' => $customers->total(),
            ],
        ]);
    }

    /**
     * Retrieve a customer's details.
     */
    public function show(
        Request $request,
        Business $business,
        int $customer,
        CustomerService $customerService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $record = $customerService->getCustomer(
            $actor,
            $business,
            $customer
        );

        return response()->json([
            'data' => $record,
        ]);
    }

    /**
     * Create a customer.
     */
    public function store(
        Request $request,
        Business $business,
        CustomerService $customerService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $customer = $customerService->createCustomer(
            $actor,
            $business,
            $validated
        );

        return response()->json([
            'message' => 'Customer created successfully.',
            'data' => $customer,
        ], 201);
    }

    /**
     * Update customer details.
     */
    public function update(
        Request $request,
        Business $business,
        int $customer,
        CustomerService $customerService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $updatedCustomer = $customerService->updateCustomer(
            $actor,
            $business,
            $customer,
            $validated
        );

        return response()->json([
            'message' => 'Customer updated successfully.',
            'data' => $updatedCustomer,
        ]);
    }

    /**
     * Activate or deactivate a customer.
     */
    public function updateStatus(
        Request $request,
        Business $business,
        int $customer,
        CustomerService $customerService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $updatedCustomer = $customerService->changeStatus(
            $actor,
            $business,
            $customer,
            $validated['status']
        );

        return response()->json([
            'message' => 'Customer status updated successfully.',
            'data' => $updatedCustomer,
        ]);
    }

    /**
     * Archive a customer.
     */
    public function destroy(
        Request $request,
        Business $business,
        int $customer,
        CustomerService $customerService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $customerService->archiveCustomer(
            $actor,
            $business,
            $customer
        );

        return response()->json([
            'message' => 'Customer archived successfully.',
        ]);
    }
}