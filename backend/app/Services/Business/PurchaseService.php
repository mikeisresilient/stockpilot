<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchasePayment;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use stdClass;

class PurchaseService
{
    private const MAX_MONEY_CENTS = 99999999999999;

    /**
     * List purchases belonging to a business.
     */
    public function listPurchases(
        User $actor,
        Business $business,
        int $perPage = 20,
        ?string $status = null,
        ?string $paymentStatus = null,
        ?string $search = null
    ): LengthAwarePaginator {
        $connection = DB::connection($business->getConnectionName());

        $this->findBusiness($connection, $business);

        $membership = $this->findActorMembership(
            $connection,
            $actor,
            $business
        );

        $this->requirePermission(
            $connection,
            $business,
            $membership->role_id,
            'purchases.view'
        );

        if (
            $status !== null &&
            ! in_array($status, [
                Purchase::STATUS_ORDERED,
                Purchase::STATUS_PARTIALLY_RECEIVED,
                Purchase::STATUS_RECEIVED,
                Purchase::STATUS_CANCELLED,
            ], true)
        ) {
            throw ValidationException::withMessages([
                'status' => 'The selected purchase status is invalid.',
            ]);
        }

        if (
            $paymentStatus !== null &&
            ! in_array($paymentStatus, [
                Purchase::PAYMENT_UNPAID,
                Purchase::PAYMENT_PARTIALLY_PAID,
                Purchase::PAYMENT_PAID,
            ], true)
        ) {
            throw ValidationException::withMessages([
                'payment_status' => 'The selected payment status is invalid.',
            ]);
        }

        $perPage = max(1, min($perPage, 100));
        $search = $search !== null ? trim($search) : null;

        $query = Purchase::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with([
                'supplier',
                'creator:id,name',
            ])
            ->withCount('items');

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($paymentStatus !== null) {
            $query->where('payment_status', $paymentStatus);
        }

        if ($search !== null && $search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $term = '%'.mb_strtolower($search, 'UTF-8').'%';

                $builder->whereRaw(
                    'LOWER(purchase_number) LIKE ?',
                    [$term]
                )->orWhereHas(
                    'supplier',
                    function (Builder $supplierQuery) use ($term): void {
                        $supplierQuery->whereRaw(
                            'LOWER(name) LIKE ?',
                            [$term]
                        );
                    }
                );
            });
        }

        return $query
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Retrieve one purchase belonging to a business.
     */
    public function getPurchase(
        User $actor,
        Business $business,
        int $purchaseId
    ): Purchase {
        $connection = DB::connection($business->getConnectionName());

        $this->findBusiness($connection, $business);

        $membership = $this->findActorMembership(
            $connection,
            $actor,
            $business
        );

        $this->requirePermission(
            $connection,
            $business,
            $membership->role_id,
            'purchases.view'
        );

        return $this->findPurchase(
            $connection,
            $business,
            $purchaseId
        )->load([
            'supplier',
            'creator:id,name',
            'items.product',
            'receipts.location',
            'receipts.receiver:id,name',
            'receipts.items',
            'payments.recorder:id,name',
        ]);
    }

    /**
     * Create a purchase order without changing stock.
     *
     * Unit costs are historical snapshots. When omitted, the current
     * product cost price is used.
     */
    public function createPurchase(
        User $actor,
        Business $business,
        int $supplierId,
        array $items,
        array $options = []
    ): Purchase {
        $validatedItems = Validator::make(
            ['items' => $items],
            [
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
            ]
        )->validate()['items'];

        $validatedOptions = Validator::make($options, [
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
            'notes' => [
                'sometimes',
                'nullable',
                'string',
                'max:5000',
            ],
        ])->validate();

        $orderDate = $validatedOptions['order_date']
            ?? now()->toDateString();

        $expectedDeliveryDate =
            $validatedOptions['expected_delivery_date'] ?? null;

        if (
            $expectedDeliveryDate !== null &&
            $expectedDeliveryDate < $orderDate
        ) {
            throw ValidationException::withMessages([
                'expected_delivery_date' => 'Expected delivery date cannot be before the order date.',
            ]);
        }

        $notes = $this->normalizeOptionalText(
            $validatedOptions['notes'] ?? null,
            'notes',
            5000
        );

        $preparedItems = [];

        foreach ($validatedItems as $item) {
            $preparedItems[] = [
                'product_id' => (int) $item['product_id'],
                'quantity' => $this->normalizeQuantity(
                    $item['quantity'],
                    'items'
                ),
                'unit_cost' => $item['unit_cost'] ?? null,
            ];
        }

        $productIds = array_column($preparedItems, 'product_id');

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $supplierId,
            $preparedItems,
            $productIds,
            $orderDate,
            $expectedDeliveryDate,
            $notes
        ): Purchase {
            // Serialize purchase creation for this business.
            $lockedBusiness = $this->findBusiness(
                $connection,
                $business,
                true
            );

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $lockedBusiness,
                true
            );

            $this->requirePermission(
                $connection,
                $lockedBusiness,
                $membership->role_id,
                'purchases.create'
            );

            $supplier = $this->findActiveSupplier(
                $connection,
                $lockedBusiness,
                $supplierId,
                true
            );

            // Lock products in a consistent order to reduce deadlocks.
            $products = Product::on($connection->getName())
                ->where('business_id', $lockedBusiness->getKey())
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Product $product): int => (int) $product->getKey());

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages([
                    'items' => 'One or more selected products are unavailable in this business.',
                ]);
            }

            $lineItems = [];
            $subtotalCents = 0;

            foreach ($preparedItems as $item) {
                $product = $products->get($item['product_id']);

                if (! $product || $product->status !== Product::STATUS_ACTIVE) {
                    throw ValidationException::withMessages([
                        'items' => 'All products on a purchase order must be active.',
                    ]);
                }

                $unitCostCents = $this->normalizeMoney(
                    $item['unit_cost'] ?? $product->cost_price,
                    'unit_cost',
                    false
                );

                $quantityMilli = $this->quantityToMilli(
                    $item['quantity']
                );

                $lineTotalCents = $this->calculateLineTotal(
                    $unitCostCents,
                    $quantityMilli
                );

                $subtotalCents = $this->addMoney(
                    $subtotalCents,
                    $lineTotalCents,
                    'subtotal'
                );

                $lineItems[] = [
                    'product' => $product,
                    'quantity' => $item['quantity'],
                    'unit_cost_cents' => $unitCostCents,
                    'line_total_cents' => $lineTotalCents,
                ];
            }

            $purchaseNumber = $this->generatePurchaseNumber(
                $connection,
                $lockedBusiness
            );

            $purchase = Purchase::on($connection->getName())->create([
                'business_id' => $lockedBusiness->getKey(),
                'supplier_id' => $supplier->getKey(),
                'created_by' => $actor->getKey(),
                'purchase_number' => $purchaseNumber,
                'status' => Purchase::STATUS_ORDERED,
                'payment_status' => Purchase::PAYMENT_UNPAID,
                'order_date' => $orderDate,
                'expected_delivery_date' => $expectedDeliveryDate,
                'currency' => $lockedBusiness->currency ?: 'NGN',
                'subtotal' => $this->formatMoney($subtotalCents),
                'total_amount' => $this->formatMoney($subtotalCents),
                'amount_paid' => '0.00',
                'notes' => $notes,
                'ordered_at' => now(),
            ]);

            foreach ($lineItems as $line) {
                /** @var Product $product */
                $product = $line['product'];

                PurchaseItem::on($connection->getName())->create([
                    'business_id' => $lockedBusiness->getKey(),
                    'purchase_id' => $purchase->getKey(),
                    'product_id' => $product->getKey(),
                    'product_name' => $product->name,
                    'product_sku' => $product->sku ?? '',
                    'unit' => $product->unit,
                    'quantity_ordered' => $line['quantity'],
                    'quantity_received' => '0.000',
                    'unit_cost' => $this->formatMoney(
                        $line['unit_cost_cents']
                    ),
                    'line_total' => $this->formatMoney(
                        $line['line_total_cents']
                    ),
                ]);
            }

            return $purchase->load([
                'supplier',
                'creator:id,name',
                'items.product',
            ]);
        });
    }

    /**
     * Generate a business-scoped daily purchase number.
     * The caller holds the business row lock.
     */
    /**
     * Record a partial or complete delivery against a purchase order.
     * Stock balances, receipt lines and movements are committed atomically.
     */
    /**
     * Record an additional supplier payment against a purchase order.
     * Payment history is append-only and overpayments are rejected.
     */
    /**
     * Cancel an unpaid purchase order before any goods are received.
     * Receipt and payment history is never reversed or deleted here.
     */
    public function cancelPurchase(
        User $actor,
        Business $business,
        int $purchaseId
    ): Purchase {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $purchaseId
        ): Purchase {
            $lockedBusiness = $this->findBusiness(
                $connection,
                $business,
                true
            );

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $lockedBusiness,
                true
            );

            $this->requirePermission(
                $connection,
                $lockedBusiness,
                $membership->role_id,
                'purchases.cancel'
            );

            $purchase = $this->findPurchase(
                $connection,
                $lockedBusiness,
                $purchaseId,
                true
            );

            if ($purchase->status === Purchase::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'purchase' => 'This purchase has already been cancelled.',
                ]);
            }

            $hasReceivedItems = PurchaseItem::on($connection->getName())
                ->where('business_id', $lockedBusiness->getKey())
                ->where('purchase_id', $purchase->getKey())
                ->where('quantity_received', '>', 0)
                ->exists();

            $hasReceipts = PurchaseReceipt::on($connection->getName())
                ->where('business_id', $lockedBusiness->getKey())
                ->where('purchase_id', $purchase->getKey())
                ->exists();

            $hasPayments = PurchasePayment::on($connection->getName())
                ->where('business_id', $lockedBusiness->getKey())
                ->where('purchase_id', $purchase->getKey())
                ->exists();

            $paidCents = $this->normalizeMoney(
                $purchase->amount_paid,
                'amount_paid',
                false
            );

            if (
                $hasReceivedItems
                || $hasReceipts
                || $hasPayments
                || $paidCents > 0
            ) {
                throw ValidationException::withMessages([
                    'purchase' => 'A purchase cannot be cancelled after goods have been received or a supplier payment has been recorded.',
                ]);
            }

            $purchase->status = Purchase::STATUS_CANCELLED;
            $purchase->save();

            return $purchase->load([
                'supplier',
                'creator:id,name',
                'items.product',
                'receipts.location',
                'receipts.receiver:id,name',
                'receipts.items',
                'payments.recorder:id,name',
            ]);
        });
    }

    public function recordPayment(
        User $actor,
        Business $business,
        int $purchaseId,
        array $data
    ): Purchase {
        $validated = Validator::make($data, [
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
        ])->validate();

        $amountCents = $this->normalizeMoney(
            $validated['amount'],
            'amount',
            true
        );

        $reference = $this->normalizeOptionalText(
            $validated['reference'] ?? null,
            'reference',
            100
        );

        $notes = $this->normalizeOptionalText(
            $validated['notes'] ?? null,
            'notes',
            5000
        );

        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $purchaseId,
            $validated,
            $amountCents,
            $reference,
            $notes
        ): Purchase {
            $lockedBusiness = $this->findBusiness(
                $connection,
                $business,
                true
            );

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $lockedBusiness,
                true
            );

            $this->requirePermission(
                $connection,
                $lockedBusiness,
                $membership->role_id,
                'purchases.create'
            );

            $purchase = $this->findPurchase(
                $connection,
                $lockedBusiness,
                $purchaseId,
                true
            );

            if ($purchase->status === Purchase::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'purchase' => 'Payments cannot be added to a cancelled purchase.',
                ]);
            }

            $totalCents = $this->normalizeMoney(
                $purchase->total_amount,
                'total_amount',
                false
            );

            $paidCents = $this->normalizeMoney(
                $purchase->amount_paid,
                'amount_paid',
                false
            );

            $remainingCents = $totalCents - $paidCents;

            if ($remainingCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This purchase has already been fully paid.',
                ]);
            }

            if ($amountCents > $remainingCents) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment cannot exceed the outstanding balance.',
                ]);
            }

            PurchasePayment::on($connection->getName())->create([
                'business_id' => $lockedBusiness->getKey(),
                'purchase_id' => $purchase->getKey(),
                'recorded_by' => $actor->getKey(),
                'method' => $validated['method'],
                'amount' => $this->formatMoney($amountCents),
                'reference' => $reference,
                'notes' => $notes,
                'paid_at' => now(),
            ]);

            $paidCents += $amountCents;

            $purchase->amount_paid = $this->formatMoney($paidCents);

            if ($paidCents >= $totalCents) {
                $purchase->payment_status = Purchase::PAYMENT_PAID;
            } elseif ($paidCents > 0) {
                $purchase->payment_status = Purchase::PAYMENT_PARTIALLY_PAID;
            } else {
                $purchase->payment_status = Purchase::PAYMENT_UNPAID;
            }

            $purchase->save();

            return $purchase->load([
                'supplier',
                'creator:id,name',
                'items.product',
                'receipts.location',
                'receipts.receiver:id,name',
                'receipts.items',
                'payments.recorder:id,name',
            ]);
        });
    }

    public function recordReceipt(
        User $actor,
        Business $business,
        int $purchaseId,
        int $locationId,
        array $items,
        array $options = []
    ): PurchaseReceipt {
        $validatedItems = Validator::make(
            ['items' => $items],
            [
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
            ]
        )->validate()['items'];

        $validatedOptions = Validator::make($options, [
            'supplier_delivery_reference' => [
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
        ])->validate();

        $preparedItems = [];

        foreach ($validatedItems as $item) {
            $preparedItems[] = [
                'purchase_item_id' => (int) $item['purchase_item_id'],
                'quantity' => $this->normalizeQuantity(
                    $item['quantity'],
                    'items'
                ),
            ];
        }

        $purchaseItemIds = array_column(
            $preparedItems,
            'purchase_item_id'
        );

        $deliveryReference = $this->normalizeOptionalText(
            $validatedOptions['supplier_delivery_reference'] ?? null,
            'supplier_delivery_reference',
            100
        );

        $notes = $this->normalizeOptionalText(
            $validatedOptions['notes'] ?? null,
            'notes',
            5000
        );

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $purchaseId,
            $locationId,
            $preparedItems,
            $purchaseItemIds,
            $deliveryReference,
            $notes
        ): PurchaseReceipt {
            // Serialize stock and purchase writes for this business.
            $lockedBusiness = $this->findBusiness(
                $connection,
                $business,
                true
            );

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $lockedBusiness,
                true
            );

            $this->requirePermission(
                $connection,
                $lockedBusiness,
                $membership->role_id,
                'purchases.receive'
            );

            $purchase = $this->findPurchase(
                $connection,
                $lockedBusiness,
                $purchaseId,
                true
            );

            if ($purchase->status === Purchase::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'purchase' => 'A cancelled purchase cannot receive goods.',
                ]);
            }

            $location = $this->findActiveLocation(
                $connection,
                $lockedBusiness,
                $locationId,
                true
            );

            // Lock every purchase line in a consistent order.
            $purchaseItems = PurchaseItem::on($connection->getName())
                ->where('business_id', $lockedBusiness->getKey())
                ->where('purchase_id', $purchase->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(
                    fn (PurchaseItem $item): int => (int) $item->getKey()
                );

            if ($purchaseItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'purchase' => 'This purchase has no order items.',
                ]);
            }

            foreach ($purchaseItemIds as $itemId) {
                if (! $purchaseItems->has($itemId)) {
                    throw ValidationException::withMessages([
                        'items' => 'One or more selected items do not belong to this purchase.',
                    ]);
                }
            }

            $productIds = array_map(
                fn (array $item): int => (
                    (int) $purchaseItems[$item['purchase_item_id']]->product_id
                ),
                $preparedItems
            );

            $productIds = array_values(array_unique($productIds));
            sort($productIds);

            // Include soft-deleted products: previously ordered goods can
            // still be received after a product is archived.
            $products = Product::on($connection->getName())
                ->withTrashed()
                ->where('business_id', $lockedBusiness->getKey())
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(
                    fn (Product $product): int => (int) $product->getKey()
                );

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages([
                    'items' => 'A product linked to this purchase is unavailable.',
                ]);
            }

            // Validate the entire delivery before writing any receipt records.
            $receiptLines = [];

            foreach ($preparedItems as $item) {
                $purchaseItem = $purchaseItems->get(
                    $item['purchase_item_id']
                );

                $quantityMilli = $this->quantityToMilli(
                    $item['quantity']
                );

                $orderedMilli = $this->quantityToMilli(
                    (string) $purchaseItem->quantity_ordered
                );

                $alreadyReceivedMilli = $this->quantityToMilli(
                    (string) $purchaseItem->quantity_received
                );

                $outstandingMilli = (
                    $orderedMilli - $alreadyReceivedMilli
                );

                if ($quantityMilli > $outstandingMilli) {
                    throw ValidationException::withMessages([
                        'items' => "Received quantity exceeds the outstanding quantity for {$purchaseItem->product_name}.",
                    ]);
                }

                $product = $products->get(
                    (int) $purchaseItem->product_id
                );

                $receiptLines[] = [
                    'purchase_item' => $purchaseItem,
                    'product' => $product,
                    'quantity' => $item['quantity'],
                    'quantity_milli' => $quantityMilli,
                ];
            }

            $receiptNumber = $this->generateReceiptNumber(
                $connection,
                $lockedBusiness
            );

            $receipt = PurchaseReceipt::on(
                $connection->getName()
            )->create([
                'business_id' => $lockedBusiness->getKey(),
                'purchase_id' => $purchase->getKey(),
                'location_id' => $location->getKey(),
                'received_by' => $actor->getKey(),
                'receipt_number' => $receiptNumber,
                'supplier_delivery_reference' => $deliveryReference,
                'notes' => $notes,
                'received_at' => now(),
            ]);

            foreach ($receiptLines as $line) {
                /** @var PurchaseItem $purchaseItem */
                $purchaseItem = $line['purchase_item'];

                /** @var Product $product */
                $product = $line['product'];

                $quantityMilli = $line['quantity_milli'];

                $alreadyReceivedMilli = $this->quantityToMilli(
                    (string) $purchaseItem->quantity_received
                );

                $purchaseItem->quantity_received = $this->formatQuantity(
                    $alreadyReceivedMilli + $quantityMilli
                );

                $purchaseItem->save();

                $balance = $this->getOrCreateBalance(
                    $connection,
                    $lockedBusiness,
                    $location,
                    $product
                );

                $beforeMilli = $this->quantityToMilli(
                    (string) $balance->quantity
                );

                $afterMilli = $beforeMilli + $quantityMilli;

                $balance->quantity = $this->formatQuantity($afterMilli);
                $balance->save();

                PurchaseReceiptItem::on(
                    $connection->getName()
                )->create([
                    'business_id' => $lockedBusiness->getKey(),
                    'purchase_id' => $purchase->getKey(),
                    'purchase_receipt_id' => $receipt->getKey(),
                    'purchase_item_id' => $purchaseItem->getKey(),
                    'quantity_received' => $line['quantity'],
                ]);

                // Append-only inventory history linked to this receipt.
                StockMovement::on(
                    $connection->getName()
                )->create([
                    'business_id' => $lockedBusiness->getKey(),
                    'location_id' => $location->getKey(),
                    'product_id' => $product->getKey(),
                    'created_by' => $actor->getKey(),
                    'type' => StockMovement::TYPE_RECEIPT,
                    'quantity' => $line['quantity'],
                    'quantity_before' => $this->formatQuantity(
                        $beforeMilli
                    ),
                    'quantity_after' => $this->formatQuantity(
                        $afterMilli
                    ),
                    'transfer_id' => null,
                    'purchase_receipt_id' => $receipt->getKey(),
                    'reference' => $receiptNumber,
                    'notes' => $notes,
                ]);
            }

            // Derive the order status from every purchase line.
            $allReceived = true;
            $anyReceived = false;

            foreach ($purchaseItems as $purchaseItem) {
                $orderedMilli = $this->quantityToMilli(
                    (string) $purchaseItem->quantity_ordered
                );

                $receivedMilli = $this->quantityToMilli(
                    (string) $purchaseItem->quantity_received
                );

                if ($receivedMilli > 0) {
                    $anyReceived = true;
                }

                if ($receivedMilli < $orderedMilli) {
                    $allReceived = false;
                }
            }

            if ($allReceived) {
                $purchase->status = Purchase::STATUS_RECEIVED;
            } elseif ($anyReceived) {
                $purchase->status = Purchase::STATUS_PARTIALLY_RECEIVED;
            } else {
                $purchase->status = Purchase::STATUS_ORDERED;
            }

            $purchase->save();

            return $receipt->load([
                'purchase',
                'location',
                'receiver:id,name',
                'items.purchaseItem',
                'stockMovements',
            ]);
        });
    }

    /**
     * Generate a business-scoped daily goods receipt number.
     * The caller holds the business row lock.
     */
    private function generateReceiptNumber(
        Connection $connection,
        Business $business
    ): string {
        $date = now()->toDateString();
        $dateCode = now()->format('Ymd');

        $sequence = PurchaseReceipt::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereDate('received_at', $date)
            ->count() + 1;

        return 'GR-'.$dateCode.'-'
            .str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Find an active, non-archived stock location in the business.
     */
    private function findActiveLocation(
        Connection $connection,
        Business $business,
        int $locationId,
        bool $lock = false
    ): StockLocation {
        $query = StockLocation::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->where('status', StockLocation::STATUS_ACTIVE)
            ->whereKey($locationId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $location = $query->first();

        if (! $location) {
            throw (new ModelNotFoundException)
                ->setModel(StockLocation::class);
        }

        return $location;
    }

    /**
     * Retrieve or initialize a stock balance while the business is locked.
     */
    private function getOrCreateBalance(
        Connection $connection,
        Business $business,
        StockLocation $location,
        Product $product
    ): StockBalance {
        $balance = StockBalance::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->where('location_id', $location->getKey())
            ->where('product_id', $product->getKey())
            ->lockForUpdate()
            ->first();

        if ($balance) {
            return $balance;
        }

        return StockBalance::on($connection->getName())->create([
            'business_id' => $business->getKey(),
            'location_id' => $location->getKey(),
            'product_id' => $product->getKey(),
            'quantity' => '0.000',
            'reorder_level' => '0.000',
        ]);
    }

    private function generatePurchaseNumber(
        Connection $connection,
        Business $business
    ): string {
        $date = now()->toDateString();
        $dateCode = now()->format('Ymd');

        $sequence = Purchase::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereDate('ordered_at', $date)
            ->count() + 1;

        return 'PO-'.$dateCode.'-'
            .str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Normalize a positive stock quantity to three decimal places.
     */
    private function normalizeQuantity(
        mixed $value,
        string $field
    ): string {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([
                $field => 'Quantity must be a decimal string with up to three decimal places.',
            ]);
        }

        $value = trim((string) $value);

        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/D', $value)) {
            throw ValidationException::withMessages([
                $field => 'Quantity must be a valid positive number with up to three decimal places.',
            ]);
        }

        $quantityMilli = $this->quantityToMilli($value);

        if ($quantityMilli <= 0) {
            throw ValidationException::withMessages([
                $field => 'Quantity must be greater than zero.',
            ]);
        }

        return $this->formatQuantity($quantityMilli);
    }

    /**
     * Convert a three-decimal quantity into integer thousandths.
     */
    private function quantityToMilli(string $quantity): int
    {
        [$whole, $fraction] = array_pad(
            explode('.', $quantity, 2),
            2,
            ''
        );

        $whole = ltrim($whole, '0') ?: '0';
        $fraction = str_pad($fraction, 3, '0');

        return ((int) $whole * 1000) + (int) $fraction;
    }

    /**
     * Format integer thousandths as a three-decimal quantity.
     */
    private function formatQuantity(int $milli): string
    {
        if ($milli < 0 || $milli > 99999999999999) {
            throw ValidationException::withMessages([
                'quantity' => 'The resulting quantity exceeds the supported limit.',
            ]);
        }

        return intdiv($milli, 1000)
            .'.'
            .str_pad(
                (string) ($milli % 1000),
                3,
                '0',
                STR_PAD_LEFT
            );
    }

    /**
     * Normalize a monetary value to integer cents.
     */
    private function normalizeMoney(
        mixed $value,
        string $field,
        bool $mustBePositive
    ): int {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([
                $field => 'Money must be supplied as a decimal string with up to two decimal places.',
            ]);
        }

        $value = trim((string) $value);

        if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages([
                $field => 'Enter a valid monetary amount with up to two decimal places.',
            ]);
        }

        [$whole, $fraction] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );

        $whole = ltrim($whole, '0') ?: '0';
        $fraction = str_pad($fraction, 2, '0');

        $cents = ((int) $whole * 100) + (int) $fraction;

        if ($mustBePositive && $cents <= 0) {
            throw ValidationException::withMessages([
                $field => 'The amount must be greater than zero.',
            ]);
        }

        if ($cents > self::MAX_MONEY_CENTS) {
            throw ValidationException::withMessages([
                $field => 'The amount exceeds the supported monetary limit.',
            ]);
        }

        return $cents;
    }

    /**
     * Calculate a line total with integer arithmetic and half-up rounding.
     */
    private function calculateLineTotal(
        int $unitCostCents,
        int $quantityMilli
    ): int {
        if ($unitCostCents === 0) {
            return 0;
        }

        $maximumProduct = (
            self::MAX_MONEY_CENTS * 1000
        ) + 499;

        if (
            $quantityMilli > intdiv(
                $maximumProduct,
                $unitCostCents
            )
        ) {
            throw ValidationException::withMessages([
                'items' => 'A purchase line exceeds the supported monetary limit.',
            ]);
        }

        $product = $unitCostCents * $quantityMilli;
        $lineTotal = intdiv($product + 500, 1000);

        if ($lineTotal > self::MAX_MONEY_CENTS) {
            throw ValidationException::withMessages([
                'items' => 'A purchase line exceeds the database monetary limit.',
            ]);
        }

        return $lineTotal;
    }

    /**
     * Add two monetary values without integer overflow.
     */
    private function addMoney(
        int $first,
        int $second,
        string $field
    ): int {
        if (
            $first < 0 ||
            $second < 0 ||
            $first > self::MAX_MONEY_CENTS - $second
        ) {
            throw ValidationException::withMessages([
                $field => 'The total exceeds the supported monetary limit.',
            ]);
        }

        return $first + $second;
    }

    /**
     * Format integer cents as a two-decimal monetary string.
     */
    private function formatMoney(int $cents): string
    {
        if ($cents < 0 || $cents > self::MAX_MONEY_CENTS) {
            throw ValidationException::withMessages([
                'amount' => 'The monetary result exceeds the supported limit.',
            ]);
        }

        return intdiv($cents, 100)
            .'.'
            .str_pad(
                (string) ($cents % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }

    /**
     * Normalize optional text values.
     */
    private function normalizeOptionalText(
        ?string $value,
        string $field,
        int $maximumLength
    ): ?string {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if (mb_strlen($value, 'UTF-8') > $maximumLength) {
            throw ValidationException::withMessages([
                $field => "The {$field} field is too long.",
            ]);
        }

        return $value === '' ? null : $value;
    }

    /**
     * Find and optionally lock a business.
     */
    private function findBusiness(
        Connection $connection,
        Business $business,
        bool $lock = false
    ): Business {
        $query = Business::on($connection->getName())
            ->whereKey($business->getKey());

        if ($lock) {
            $query->lockForUpdate();
        }

        $record = $query->first();

        if (! $record) {
            $this->notFound();
        }

        return $record;
    }

    /**
     * Find an active membership in this exact business.
     */
    private function findActorMembership(
        Connection $connection,
        User $actor,
        Business $business,
        bool $lock = false
    ): stdClass {
        $query = $connection->table('business_user')
            ->where('business_id', $business->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if ($lock) {
            $query->lockForUpdate();
        }

        $membership = $query->first();

        if (! $membership) {
            throw new AuthorizationException(
                'You are not an active member of this business.'
            );
        }

        return $membership;
    }

    /**
     * Require a permission assigned to the member's business role.
     */
    private function requirePermission(
        Connection $connection,
        Business $business,
        int $roleId,
        string $permission
    ): void {
        $permissions = $connection->table('role_permissions')
            ->join(
                'permissions',
                'permissions.id',
                '=',
                'role_permissions.permission_id'
            )
            ->where(
                'role_permissions.business_id',
                $business->getKey()
            )
            ->where('role_permissions.role_id', $roleId)
            ->pluck('permissions.code')
            ->all();

        if (! in_array($permission, $permissions, true)) {
            throw new AuthorizationException(
                'You do not have permission to perform this purchase action.'
            );
        }
    }

    /**
     * Find an active, non-archived supplier inside the business.
     */
    private function findActiveSupplier(
        Connection $connection,
        Business $business,
        int $supplierId,
        bool $lock = false
    ): Supplier {
        $query = Supplier::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->where('status', Supplier::STATUS_ACTIVE)
            ->whereKey($supplierId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $supplier = $query->first();

        if (! $supplier) {
            throw (new ModelNotFoundException)
                ->setModel(Supplier::class);
        }

        return $supplier;
    }

    /**
     * Find a purchase scoped to the selected business.
     */
    private function findPurchase(
        Connection $connection,
        Business $business,
        int $purchaseId,
        bool $lock = false
    ): Purchase {
        $query = Purchase::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereKey($purchaseId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $purchase = $query->first();

        if (! $purchase) {
            $this->notFound();
        }

        return $purchase;
    }

    /**
     * Return a not-found response without revealing foreign records.
     */
    private function notFound(): never
    {
        throw (new ModelNotFoundException)
            ->setModel(Purchase::class);
    }
}
