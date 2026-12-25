<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\InventoryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    /**
     * List a business's stock locations.
     */
    public function indexLocations(
        Request $request,
        Business $business,
        InventoryService $inventoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $locations = $inventoryService->listLocations(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20)
        );

        return response()->json($this->paginated($locations));
    }

    /**
     * Create a stock location.
     */
    public function storeLocation(
        Request $request,
        Business $business,
        InventoryService $inventoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,49}$/D',
            ],
            'address' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);

        $location = $inventoryService->createLocation(
            $actor,
            $business,
            $validated
        );

        return response()->json([
            'message' => 'Stock location created successfully.',
            'data' => $location,
        ], 201);
    }

    /**
     * List stock balances.
     */
    public function indexBalances(
        Request $request,
        Business $business,
        InventoryService $inventoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'location_id' => ['sometimes', 'integer', 'min:1'],
            'product_id' => ['sometimes', 'integer', 'min:1'],
            'low_stock_only' => ['sometimes', 'boolean'],
        ]);

        $balances = $inventoryService->listBalances(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            isset($validated['location_id'])
                ? (int) $validated['location_id']
                : null,
            isset($validated['product_id'])
                ? (int) $validated['product_id']
                : null,
            $request->boolean('low_stock_only')
        );

        return response()->json($this->paginated($balances));
    }

    /**
     * Receive stock into a location.
     */
    public function receive(
        Request $request,
        Business $business,
        int $product,
        InventoryService $inventoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'min:1'],
            'quantity' => [
                'required',
                'string',
                'regex:/^\d{1,11}(?:\.\d{1,3})?$/D',
            ],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $result = $inventoryService->receiveStock(
            $actor,
            $business,
            $product,
            (int) $validated['location_id'],
            $validated['quantity'],
            $validated['reference'] ?? null,
            $validated['notes'] ?? null
        );

        return response()->json([
            'message' => 'Stock received successfully.',
            'data' => $result,
        ], 201);
    }

    /**
     * Manually increase or decrease stock.
     */
    public function adjust(
        Request $request,
        Business $business,
        int $product,
        InventoryService $inventoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'min:1'],
            'direction' => ['required', 'in:increase,decrease'],
            'quantity' => [
                'required',
                'string',
                'regex:/^\d{1,11}(?:\.\d{1,3})?$/D',
            ],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $result = $inventoryService->adjustStock(
            $actor,
            $business,
            $product,
            (int) $validated['location_id'],
            $validated['direction'],
            $validated['quantity'],
            $validated['reference'] ?? null,
            $validated['notes'] ?? null
        );

        return response()->json([
            'message' => 'Stock adjusted successfully.',
            'data' => $result,
        ]);
    }

    /**
     * Transfer stock between two locations.
     */
    public function transfer(
        Request $request,
        Business $business,
        int $product,
        InventoryService $inventoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'from_location_id' => ['required', 'integer', 'min:1'],
            'to_location_id' => ['required', 'integer', 'min:1', 'different:from_location_id'],
            'quantity' => [
                'required',
                'string',
                'regex:/^\d{1,11}(?:\.\d{1,3})?$/D',
            ],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $result = $inventoryService->transferStock(
            $actor,
            $business,
            $product,
            (int) $validated['from_location_id'],
            (int) $validated['to_location_id'],
            $validated['quantity'],
            $validated['reference'] ?? null,
            $validated['notes'] ?? null
        );

        return response()->json([
            'message' => 'Stock transferred successfully.',
            'data' => $result,
        ]);
    }

    /**
     * Set a product's low-stock threshold at a location.
     */
    public function updateReorderLevel(
        Request $request,
        Business $business,
        int $product,
        int $location,
        InventoryService $inventoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'reorder_level' => [
                'required',
                'string',
                'regex:/^\d{1,11}(?:\.\d{1,3})?$/D',
            ],
        ]);

        $balance = $inventoryService->updateReorderLevel(
            $actor,
            $business,
            $product,
            $location,
            $validated['reorder_level']
        );

        return response()->json([
            'message' => 'Reorder level updated successfully.',
            'data' => $balance,
        ]);
    }

    /**
     * List stock movement history.
     */
    public function indexMovements(
        Request $request,
        Business $business,
        InventoryService $inventoryService
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'product_id' => ['sometimes', 'integer', 'min:1'],
            'location_id' => ['sometimes', 'integer', 'min:1'],
            'type' => [
                'sometimes',
                'string',
                'in:opening,receipt,adjustment_in,adjustment_out,transfer_in,transfer_out,sale,sale_return',
            ],
            'transfer_id' => ['sometimes', 'uuid'],
        ]);

        $movements = $inventoryService->listMovements(
            $actor,
            $business,
            (int) ($validated['per_page'] ?? 20),
            [
                'product_id' => isset($validated['product_id'])
                    ? (int) $validated['product_id']
                    : null,
                'location_id' => isset($validated['location_id'])
                    ? (int) $validated['location_id']
                    : null,
                'type' => $validated['type'] ?? null,
                'transfer_id' => $validated['transfer_id'] ?? null,
            ]
        );

        return response()->json($this->paginated($movements));
    }

    /**
     * Standard pagination response used by inventory listings.
     *
     * @return array<string, mixed>
     */
    private function paginated(LengthAwarePaginator $paginator): array
    {
        return [
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}