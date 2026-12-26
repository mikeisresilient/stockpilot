<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Sale;
use App\Models\User;
use App\Services\Business\SalesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesController extends Controller
{
    /**
     * List sales visible to the authenticated business member.
     */
    public function index(
        Request $request,
        Business $business,
        SalesService $salesService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:completed,voided'],
            'payment_status' => [
                'sometimes',
                'in:unpaid,partially_paid,paid',
            ],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $sales = $salesService->listSales(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            $validated['status'] ?? null,
            $validated['payment_status'] ?? null,
            $validated['search'] ?? null
        );

        return response()->json([
            'data' => $sales->items(),
            'meta' => [
                'current_page' => $sales->currentPage(),
                'last_page' => $sales->lastPage(),
                'per_page' => $sales->perPage(),
                'total' => $sales->total(),
            ],
        ]);
    }

    /**
     * Create a sale and deduct stock.
     */
    public function store(
        Request $request,
        Business $business,
        SalesService $salesService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'min:1'],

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

            'discount_amount' => [
                'sometimes',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],
            'tax_amount' => ['missing'],

            'customer_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'customer_name' => [
                'sometimes',
                'nullable',
                'string',
                'max:150',
            ],
            'customer_phone' => [
                'sometimes',
                'nullable',
                'string',
                'max:30',
            ],
            'customer_email' => [
                'sometimes',
                'nullable',
                'email',
                'max:255',
            ],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],

            'payments' => ['sometimes', 'array', 'max:10'],
            'payments.*.method' => [
                'required',
                'string',
                'in:cash,bank_transfer,card,mobile_money,other',
            ],
            'payments.*.amount' => [
                'required',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],
            'payments.*.tendered_amount' => [
                'sometimes',
                'string',
                'regex:/^\d{1,12}(?:\.\d{1,2})?$/D',
            ],
            'payments.*.reference' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
            ],
            'payments.*.notes' => [
                'sometimes',
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        if (($validated['customer_id'] ?? null) !== null) {
            foreach ([
                'customer_name',
                'customer_phone',
                'customer_email',
            ] as $snapshotField) {
                if (
                    array_key_exists($snapshotField, $validated) &&
                    $validated[$snapshotField] !== null
                ) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        $snapshotField => 'Customer details must come from the selected registered customer.',
                    ]);
                }
            }
        }

        $locationId = (int) $validated['location_id'];
        $items = $validated['items'];

        unset(
            $validated['location_id'],
            $validated['items']
        );

        $sale = $salesService->createSale(
            $actor,
            $business,
            $locationId,
            $items,
            $validated
        );

        return response()->json([
            'message' => 'Sale completed successfully.',
            'data' => $sale,
        ], 201);
    }

    /**
     * Retrieve a sale and its receipt details.
     */
    public function show(
        Request $request,
        Business $business,
        int $sale,
        SalesService $salesService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $record = $salesService->getSale(
            $actor,
            $business,
            $sale
        );

        return response()->json([
            'data' => $record,
        ]);
    }

    /**
     * Record an additional payment against an existing sale.
     */
    public function storePayment(
        Request $request,
        Business $business,
        int $sale,
        SalesService $salesService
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
            'tendered_amount' => [
                'sometimes',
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

        $record = $salesService->recordPayment(
            $actor,
            $business,
            $sale,
            $validated
        );

        return response()->json([
            'message' => 'Sale payment recorded successfully.',
            'data' => $record,
        ]);
    }
}