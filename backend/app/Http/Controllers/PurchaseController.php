<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\PurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    /**
     * List purchases belonging to a business.
     */
    public function index(
        Request $request,
        Business $business,
        PurchaseService $purchaseService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => [
                'sometimes',
                'in:ordered,partially_received,received,cancelled',
            ],
            'payment_status' => [
                'sometimes',
                'in:unpaid,partially_paid,paid',
            ],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $purchases = $purchaseService->listPurchases(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            $validated['status'] ?? null,
            $validated['payment_status'] ?? null,
            $validated['search'] ?? null
        );

        return response()->json([
            'data' => $purchases->items(),
            'meta' => [
                'current_page' => $purchases->currentPage(),
                'last_page' => $purchases->lastPage(),
                'per_page' => $purchases->perPage(),
                'total' => $purchases->total(),
            ],
        ]);
    }

    /**
     * Create a purchase order.
     */
    public function store(
        Request $request,
        Business $business,
        PurchaseService $purchaseService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', 'min:1'],

            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],
            'items.*.quantity' => [
                'required',
                'string',
                'regex:/^\d{1,11}(?:\.\d{1,3})?$/D',
            ],
            'items.*.unit_cost' => [
                'sometimes',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],

            'order_date' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
            ],
            'expected_delivery_date' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
            ],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $supplierId = (int) $validated['supplier_id'];
        $items = $validated['items'];

        unset(
            $validated['supplier_id'],
            $validated['items']
        );

        $purchase = $purchaseService->createPurchase(
            $actor,
            $business,
            $supplierId,
            $items,
            $validated
        );

        return response()->json([
            'message' => 'Purchase order created successfully.',
            'data' => $purchase,
        ], 201);
    }

    /**
     * Retrieve purchase details.
     */
    public function show(
        Request $request,
        Business $business,
        int $purchase,
        PurchaseService $purchaseService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $record = $purchaseService->getPurchase(
            $actor,
            $business,
            $purchase
        );

        return response()->json([
            'data' => $record,
        ]);
    }

    /**
     * Record a partial or complete goods delivery.
     */
    /**
     * Record a supplier payment against a purchase order.
     */
    /**
     * Cancel a purchase order that has no receipts or payments.
     */
    public function cancel(
        Request $request,
        Business $business,
        int $purchase,
        PurchaseService $purchaseService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $record = $purchaseService->cancelPurchase(
            $actor,
            $business,
            $purchase
        );

        return response()->json([
            'message' => 'Purchase order cancelled successfully.',
            'data' => $record,
        ]);
    }

    public function storePayment(
        Request $request,
        Business $business,
        int $purchase,
        PurchaseService $purchaseService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'method' => [
                'required',
                'string',
                'in:cash,bank_transfer,card,mobile_money,other',
            ],
            'amount' => [
                'required',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],
            'reference' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
            ],
            'notes' => [
                'sometimes',
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        $record = $purchaseService->recordPayment(
            $actor,
            $business,
            $purchase,
            $validated
        );

        return response()->json([
            'message' => 'Purchase payment recorded successfully.',
            'data' => $record,
        ], 201);
    }

    public function storeReceipt(
        Request $request,
        Business $business,
        int $purchase,
        PurchaseService $purchaseService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.purchase_item_id' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],
            'items.*.quantity' => [
                'required',
                'string',
                'regex:/^\d{1,11}(?:\.\d{1,3})?$/D',
            ],
            'supplier_delivery_reference' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
            ],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $locationId = (int) $validated['location_id'];
        $items = $validated['items'];

        unset(
            $validated['location_id'],
            $validated['items']
        );

        $receipt = $purchaseService->recordReceipt(
            $actor,
            $business,
            $purchase,
            $locationId,
            $items,
            $validated
        );

        return response()->json([
            'message' => 'Purchase goods received successfully.',
            'data' => $receipt,
        ], 201);
    }
}
