<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class SalesService
{
    private const MAX_MONEY_CENTS = 99999999999999;

    private const PAYMENT_METHODS = [
        SalePayment::METHOD_CASH,
        SalePayment::METHOD_BANK_TRANSFER,
        SalePayment::METHOD_CARD,
        SalePayment::METHOD_MOBILE_MONEY,
        SalePayment::METHOD_OTHER,
    ];

    /**
     * List sales visible to the current business member.
     */
    public function listSales(
        User $actor,
        Business $business,
        int $perPage = 20,
        ?string $status = null,
        ?string $paymentStatus = null,
        ?string $search = null
    ): LengthAwarePaginator {
        if (
            $status !== null
            && ! in_array($status, [
                Sale::STATUS_COMPLETED,
                Sale::STATUS_VOIDED,
            ], true)
        ) {
            throw ValidationException::withMessages([
                'status' => 'The selected sale status is invalid.',
            ]);
        }

        if (
            $paymentStatus !== null
            && ! in_array($paymentStatus, [
                Sale::PAYMENT_UNPAID,
                Sale::PAYMENT_PARTIALLY_PAID,
                Sale::PAYMENT_PAID,
            ], true)
        ) {
            throw ValidationException::withMessages([
                'payment_status' => 'The selected payment status is invalid.',
            ]);
        }

        $connection = DB::connection($business->getConnectionName());

        $this->findBusiness($connection, $business);

        $membership = $this->findActorMembership(
            $connection,
            $actor,
            $business
        );

        $permissions = $this->actorPermissions(
            $connection,
            $business,
            (int) $membership->role_id
        );

        $canViewAll = in_array('sales.view_all', $permissions, true);
        $canViewOwn = in_array('sales.view_own', $permissions, true);

        if (! $canViewAll && ! $canViewOwn) {
            throw new AuthorizationException(
                'You do not have permission to view sales.'
            );
        }

        $query = Sale::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with([
                'location:id,name,code',
                'cashier:id,name',
                'customer:id,name,phone,email',
            ])
            ->withCount([
                'items',
                'payments',
            ]);

        if (! $canViewAll) {
            $query->where('created_by', $actor->getKey());
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($paymentStatus !== null) {
            $query->where('payment_status', $paymentStatus);
        }

        if ($search !== null && trim($search) !== '') {
            $term = trim($search);

            $query->where(function ($builder) use ($term) {
                $builder
                    ->where('sale_number', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%")
                    ->orWhere('customer_phone', 'like', "%{$term}%");
            });
        }

        return $query
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->paginate(max(1, min($perPage, 100)));
    }

    /**
     * Retrieve one sale when the actor has permission to see it.
     */
    public function getSale(
        User $actor,
        Business $business,
        int $saleId
    ): Sale {
        $connection = DB::connection($business->getConnectionName());

        $this->findBusiness($connection, $business);

        $membership = $this->findActorMembership(
            $connection,
            $actor,
            $business
        );

        $permissions = $this->actorPermissions(
            $connection,
            $business,
            (int) $membership->role_id
        );

        $canViewAll = in_array('sales.view_all', $permissions, true);
        $canViewOwn = in_array('sales.view_own', $permissions, true);

        if (! $canViewAll && ! $canViewOwn) {
            throw new AuthorizationException(
                'You do not have permission to view sales.'
            );
        }

        $query = Sale::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereKey($saleId);

        if (! $canViewAll) {
            $query->where('created_by', $actor->getKey());
        }

        $sale = $query->first();

        if (! $sale) {
            throw (new ModelNotFoundException())
                ->setModel(Sale::class);
        }

        return $this->loadSale(
            $connection,
            (int) $sale->getKey()
        );
    }
    /**
     * Create a sale and deduct stock atomically.
     */
    public function createSale(
        User $actor,
        Business $business,
        int $locationId,
        array $items,
        array $options = []
    ): Sale {
        $preparedItems = $this->normalizeItems($items);

        $discountCents = $this->normalizeMoney(
            $options['discount_amount'] ?? '0.00',
            'discount_amount',
            false
        );

        if (array_key_exists('tax_amount', $options)) {
            throw ValidationException::withMessages([
                'tax_amount' => 'Tax must be calculated from business tax settings and cannot be supplied directly.',
            ]);
        }

        $taxCents = 0;

        $payments = $this->normalizePayments(
            $options['payments'] ?? []
        );

        $customerName = $this->normalizeOptionalText(
            $options['customer_name'] ?? null,
            'customer_name',
            150
        );

        $customerPhone = $this->normalizeOptionalText(
            $options['customer_phone'] ?? null,
            'customer_phone',
            30
        );

        $customerEmail = $this->normalizeOptionalText(
            $options['customer_email'] ?? null,
            'customer_email',
            255
        );

        $customerId = $options['customer_id'] ?? null;

        if ($customerId !== null) {
            if (is_string($customerId) && ctype_digit($customerId)) {
                $customerId = (int) $customerId;
            }

            if (! is_int($customerId) || $customerId < 1) {
                throw ValidationException::withMessages([
                    'customer_id' => 'A valid registered customer ID is required.',
                ]);
            }

            foreach ([
                'customer_name',
                'customer_phone',
                'customer_email',
            ] as $snapshotField) {
                if (
                    array_key_exists($snapshotField, $options) &&
                    $options[$snapshotField] !== null
                ) {
                    throw ValidationException::withMessages([
                        $snapshotField => 'Customer details must come from the selected registered customer.',
                    ]);
                }
            }
        }

        $notes = $this->normalizeOptionalText(
            $options['notes'] ?? null,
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
            $locationId,
            $preparedItems,
            $discountCents,
            $taxCents,
            $payments,
            $customerName,
            $customerPhone,
            $customerEmail,
            $customerId,
            $notes
        ): Sale {
            // Serialize sales and stock writes for this business.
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
                'sales.create'
            );

            if ($discountCents > 0) {
                $this->requirePermission(
                    $connection,
                    $lockedBusiness,
                    $membership->role_id,
                    'sales.discount'
                );
            }

            $customer = null;

            if ($customerId !== null) {
                $customer = Customer::on($connection->getName())
                    ->where('business_id', $lockedBusiness->getKey())
                    ->where('status', Customer::STATUS_ACTIVE)
                    ->whereKey($customerId)
                    ->lockForUpdate()
                    ->first();

                if (! $customer) {
                    throw (new ModelNotFoundException())
                        ->setModel(Customer::class);
                }

                // Receipt snapshots are copied from the registered profile.
                $customerName = $customer->name;
                $customerPhone = $customer->phone;
                $customerEmail = $customer->email;
            }

            $location = $this->findLocation(
                $connection,
                $lockedBusiness,
                $locationId,
                true
            );

            // Lock products in a stable order to reduce deadlock risk.
            $productIds = array_column(
                $preparedItems,
                'product_id'
            );

            sort($productIds, SORT_NUMERIC);

            $products = [];

            foreach ($productIds as $productId) {
                $products[$productId] = $this->findProduct(
                    $connection,
                    $lockedBusiness,
                    $productId,
                    true
                );
            }

            // Calculate every line from database product prices.
            $lineItems = [];
            $subtotalCents = 0;

            foreach ($preparedItems as $item) {
                $product = $products[$item['product_id']];

                if ($product->status !== Product::STATUS_ACTIVE) {
                    throw ValidationException::withMessages([
                        'items' => "Product {$product->name} is inactive.",
                    ]);
                }

                $unitPriceCents = $this->normalizeMoney(
                    $product->selling_price,
                    'selling_price',
                    false
                );

                $unitCostCents = $this->normalizeMoney(
                    $product->cost_price,
                    'cost_price',
                    false
                );

                $quantityMilli = $this->quantityToMilli(
                    $item['quantity']
                );

                $lineTotalCents = $this->calculateLineTotal(
                    $unitPriceCents,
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
                    'quantity_milli' => $quantityMilli,
                    'unit_price_cents' => $unitPriceCents,
                    'unit_cost_cents' => $unitCostCents,
                    'line_total_cents' => $lineTotalCents,
                ];
            }

            if ($discountCents > $subtotalCents) {
                throw ValidationException::withMessages([
                    'discount_amount' => 'Discount cannot exceed the sale subtotal.',
                ]);
            }

            $totalCents = $this->addMoney(
                $subtotalCents - $discountCents,
                $taxCents,
                'total_amount'
            );

            // Validate payment allocation before creating records.
            $amountPaidCents = 0;
            $paymentRecords = [];

            foreach ($payments as $payment) {
                if ($payment['amount_cents'] > $totalCents - $amountPaidCents) {
                    throw ValidationException::withMessages([
                        'payments' => 'Payments cannot exceed the sale total.',
                    ]);
                }

                $amountPaidCents += $payment['amount_cents'];

                $paymentRecords[] = [
                    ...$payment,
                    'change_cents' => (
                        $payment['tendered_cents']
                        - $payment['amount_cents']
                    ),
                ];
            }

            $paymentStatus = $this->resolvePaymentStatus(
                $amountPaidCents,
                $totalCents
            );

            $saleNumber = $this->generateSaleNumber(
                $connection,
                $lockedBusiness
            );

            $sale = Sale::on($connection->getName())->create([
                'business_id' => $lockedBusiness->getKey(),
                'customer_id' => $customer?->getKey(),
                'location_id' => $location->getKey(),
                'created_by' => $actor->getKey(),
                'sale_number' => $saleNumber,
                'status' => Sale::STATUS_COMPLETED,
                'payment_status' => $paymentStatus,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'customer_email' => $customerEmail,
                'currency' => $lockedBusiness->currency ?: 'NGN',
                'subtotal' => $this->formatMoney($subtotalCents),
                'discount_amount' => $this->formatMoney($discountCents),
                'tax_amount' => $this->formatMoney($taxCents),
                'total_amount' => $this->formatMoney($totalCents),
                'amount_paid' => $this->formatMoney($amountPaidCents),
                'notes' => $notes,
                'sold_at' => now(),
            ]);

            // Lock or initialize all stock balances in product order.
            $balances = [];

            foreach ($productIds as $productId) {
                $balances[$productId] = $this->getOrCreateBalance(
                    $connection,
                    $lockedBusiness,
                    $location,
                    $products[$productId]
                );
            }

            // Save item snapshots, deduct stock and append movements.
            foreach ($lineItems as $line) {
                $product = $line['product'];
                $productId = (int) $product->getKey();

                $balance = $balances[$productId];

                $before = $this->quantityToMilli(
                    $balance->quantity
                );

                $after = $before - $line['quantity_milli'];

                if ($after < 0) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock for {$product->name} at {$location->name}.",
                    ]);
                }

                $balance->quantity = $this->formatQuantity($after);
                $balance->save();

                SaleItem::on($connection->getName())->create([
                    'business_id' => $lockedBusiness->getKey(),
                    'sale_id' => $sale->getKey(),
                    'product_id' => $product->getKey(),
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'product_unit' => $product->unit,
                    'quantity' => $line['quantity'],
                    'unit_price' => $this->formatMoney(
                        $line['unit_price_cents']
                    ),
                    'unit_cost' => $this->formatMoney(
                        $line['unit_cost_cents']
                    ),
                    'line_total' => $this->formatMoney(
                        $line['line_total_cents']
                    ),
                ]);

                $this->recordSaleMovement(
                    $connection,
                    $lockedBusiness,
                    $actor,
                    $product,
                    $location,
                    $line['quantity'],
                    $before,
                    $after,
                    $saleNumber
                );
            }

            // Payments are append-only transaction records.
            foreach ($paymentRecords as $payment) {
                $this->createPaymentRecord(
                    $connection,
                    $lockedBusiness,
                    $sale,
                    $actor,
                    $payment
                );
            }

            return $this->loadSale(
                $connection,
                (int) $sale->getKey()
            );
        });
    }

    /**
     * Record an additional payment against an existing sale.
     */
    public function recordPayment(
        User $actor,
        Business $business,
        int $saleId,
        array $data
    ): Sale {
        $payment = $this->normalizePayment($data);

        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $saleId,
            $payment
        ): Sale {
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

            $permissions = $this->actorPermissions(
                $connection,
                $lockedBusiness,
                (int) $membership->role_id
            );

            if (! in_array('sales.create', $permissions, true)) {
                throw new AuthorizationException(
                    'You do not have permission to record sales payments.'
                );
            }

            $sale = Sale::on($connection->getName())
                ->where('business_id', $lockedBusiness->getKey())
                ->whereKey($saleId)
                ->lockForUpdate()
                ->first();

            if (! $sale) {
                throw (new ModelNotFoundException())
                    ->setModel(Sale::class);
            }

            // A cashier may only add payments to their own sales.
            if (
                ! in_array('sales.view_all', $permissions, true)
                && (int) $sale->created_by !== (int) $actor->getKey()
            ) {
                throw (new ModelNotFoundException())
                    ->setModel(Sale::class);
            }

            if ($sale->status !== Sale::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'sale' => 'Payments cannot be added to a voided sale.',
                ]);
            }

            $totalCents = $this->normalizeMoney(
                $sale->total_amount,
                'total_amount',
                false
            );

            $paidCents = $this->normalizeMoney(
                $sale->amount_paid,
                'amount_paid',
                false
            );

            $remainingCents = $totalCents - $paidCents;

            if ($remainingCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This sale has already been fully paid.',
                ]);
            }

            if ($payment['amount_cents'] > $remainingCents) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment cannot exceed the outstanding balance.',
                ]);
            }

            $this->createPaymentRecord(
                $connection,
                $lockedBusiness,
                $sale,
                $actor,
                [
                    ...$payment,
                    'change_cents' => (
                        $payment['tendered_cents']
                        - $payment['amount_cents']
                    ),
                ]
            );

            $paidCents += $payment['amount_cents'];

            $sale->amount_paid = $this->formatMoney($paidCents);
            $sale->payment_status = $this->resolvePaymentStatus(
                $paidCents,
                $totalCents
            );
            $sale->save();

            return $this->loadSale(
                $connection,
                (int) $sale->getKey()
            );
        });
    }

    /**
     * Prepare and normalize sale item input.
     *
     * @return array<int, array{product_id: int, quantity: string}>
     */
    private function normalizeItems(array $items): array
    {
        if (count($items) < 1 || count($items) > 100) {
            throw ValidationException::withMessages([
                'items' => 'A sale must contain between 1 and 100 product lines.',
            ]);
        }

        $normalized = [];
        $seen = [];

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    "items.{$index}" => 'Each sale item must be an object.',
                ]);
            }

            $productId = $item['product_id'] ?? null;

            if (
                (! is_int($productId) && ! (
                    is_string($productId)
                    && ctype_digit($productId)
                ))
                || (int) $productId < 1
            ) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'A valid product ID is required.',
                ]);
            }

            $productId = (int) $productId;

            if (isset($seen[$productId])) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'A product can only appear once in a sale. Combine its quantities.',
                ]);
            }

            $seen[$productId] = true;

            $normalized[] = [
                'product_id' => $productId,
                'quantity' => $this->normalizeQuantity(
                    $item['quantity'] ?? null,
                    "items.{$index}.quantity"
                ),
            ];
        }

        return $normalized;
    }

    /**
     * Normalize all initial payment records.
     */
    private function normalizePayments(mixed $payments): array
    {
        if (! is_array($payments)) {
            throw ValidationException::withMessages([
                'payments' => 'Payments must be supplied as an array.',
            ]);
        }

        if (count($payments) > 10) {
            throw ValidationException::withMessages([
                'payments' => 'A sale cannot contain more than 10 payment entries.',
            ]);
        }

        $normalized = [];

        foreach ($payments as $index => $payment) {
            if (! is_array($payment)) {
                throw ValidationException::withMessages([
                    "payments.{$index}" => 'Each payment must be an object.',
                ]);
            }

            $normalized[] = $this->normalizePayment($payment);
        }

        return $normalized;
    }

    /**
     * Normalize one payment entry.
     */
    private function normalizePayment(array $data): array
    {
        $method = $data['method'] ?? null;

        if (
            ! is_string($method)
            || ! in_array($method, self::PAYMENT_METHODS, true)
        ) {
            throw ValidationException::withMessages([
                'method' => 'The payment method is invalid.',
            ]);
        }

        $amountCents = $this->normalizeMoney(
            $data['amount'] ?? null,
            'amount',
            true
        );

        $tenderedCents = $this->normalizeMoney(
            $data['tendered_amount'] ?? $data['amount'] ?? null,
            'tendered_amount',
            true
        );

        if ($method === SalePayment::METHOD_CASH) {
            if ($tenderedCents < $amountCents) {
                throw ValidationException::withMessages([
                    'tendered_amount' => 'Cash tendered cannot be less than the amount applied to the sale.',
                ]);
            }
        } elseif ($tenderedCents !== $amountCents) {
            throw ValidationException::withMessages([
                'tendered_amount' => 'For non-cash payments, tendered amount must equal the payment amount.',
            ]);
        }

        return [
            'method' => $method,
            'amount_cents' => $amountCents,
            'tendered_cents' => $tenderedCents,
            'reference' => $this->normalizeOptionalText(
                $data['reference'] ?? null,
                'reference',
                100
            ),
            'notes' => $this->normalizeOptionalText(
                $data['notes'] ?? null,
                'notes',
                5000
            ),
        ];
    }

    /**
     * Calculate a line total using integer arithmetic and half-up rounding.
     */
    private function calculateLineTotal(
        int $unitPriceCents,
        int $quantityMilli
    ): int {
        if ($unitPriceCents === 0) {
            return 0;
        }

        $maximumProduct = (
            self::MAX_MONEY_CENTS * 1000
        ) + 499;

        if (
            $quantityMilli > intdiv(
                $maximumProduct,
                $unitPriceCents
            )
        ) {
            throw ValidationException::withMessages([
                'items' => 'A sale line exceeds the supported monetary limit.',
            ]);
        }

        $product = $unitPriceCents * $quantityMilli;

        $lineTotal = intdiv($product + 500, 1000);

        if ($lineTotal > self::MAX_MONEY_CENTS) {
            throw ValidationException::withMessages([
                'items' => 'A sale line exceeds the database monetary limit.',
            ]);
        }

        return $lineTotal;
    }

    /**
     * Append a stock movement for a completed sale.
     */
    private function recordSaleMovement(
        Connection $connection,
        Business $business,
        User $actor,
        Product $product,
        StockLocation $location,
        string $quantity,
        int $before,
        int $after,
        string $saleNumber
    ): StockMovement {
        return StockMovement::on($connection->getName())->create([
            'business_id' => $business->getKey(),
            'location_id' => $location->getKey(),
            'product_id' => $product->getKey(),
            'created_by' => $actor->getKey(),
            'type' => StockMovement::TYPE_SALE,
            'quantity' => $quantity,
            'quantity_before' => $this->formatQuantity($before),
            'quantity_after' => $this->formatQuantity($after),
            'transfer_id' => null,
            'reference' => $saleNumber,
            'notes' => 'Stock deducted for completed sale.',
        ]);
    }

    /**
     * Create a historical payment record.
     */
    private function createPaymentRecord(
        Connection $connection,
        Business $business,
        Sale $sale,
        User $actor,
        array $payment
    ): SalePayment {
        return SalePayment::on($connection->getName())->create([
            'business_id' => $business->getKey(),
            'sale_id' => $sale->getKey(),
            'recorded_by' => $actor->getKey(),
            'method' => $payment['method'],
            'amount' => $this->formatMoney(
                $payment['amount_cents']
            ),
            'tendered_amount' => $this->formatMoney(
                $payment['tendered_cents']
            ),
            'change_amount' => $this->formatMoney(
                $payment['change_cents']
            ),
            'reference' => $payment['reference'],
            'notes' => $payment['notes'],
            'paid_at' => now(),
        ]);
    }

    /**
     * Retrieve a stock balance or initialize it at zero.
     * The business row is already locked by the caller.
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

    /**
     * Load a sale with its receipt and payment information.
     */
    private function loadSale(
        Connection $connection,
        int $saleId
    ): Sale {
        return Sale::on($connection->getName())
            ->with([
                'location:id,name,code',
                'cashier:id,name',
                'customer:id,name,phone,email',
                'items',
                'payments.recorder:id,name',
            ])
            ->findOrFail($saleId);
    }

    /**
     * Generate a business-scoped daily sale number.
     * Business row locking serializes number generation.
     */
    private function generateSaleNumber(
        Connection $connection,
        Business $business
    ): string {
        $date = now()->toDateString();
        $dateCode = now()->format('Ymd');

        $sequence = Sale::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereDate('sold_at', $date)
            ->count() + 1;

        return 'SP-' . $dateCode . '-'
            . str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Find and optionally lock the business.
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
            throw (new ModelNotFoundException())
                ->setModel(Business::class);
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
     * Retrieve the permission codes assigned to a role.
     */
    private function actorPermissions(
        Connection $connection,
        Business $business,
        int $roleId
    ): array {
        return $connection->table('role_permissions')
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
    }

    /**
     * Enforce a business-scoped permission.
     */
    private function requirePermission(
        Connection $connection,
        Business $business,
        int $roleId,
        string $permission
    ): void {
        $permissions = $this->actorPermissions(
            $connection,
            $business,
            $roleId
        );

        if (! in_array($permission, $permissions, true)) {
            throw new AuthorizationException(
                'You do not have permission to create sales.'
            );
        }
    }

    /**
     * Find a non-archived product belonging to the business.
     */
    private function findProduct(
        Connection $connection,
        Business $business,
        int $productId,
        bool $lock = false
    ): Product {
        $query = Product::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereKey($productId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $product = $query->first();

        if (! $product) {
            throw (new ModelNotFoundException())
                ->setModel(Product::class);
        }

        return $product;
    }

    /**
     * Find an active stock location belonging to the business.
     */
    private function findLocation(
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
            throw (new ModelNotFoundException())
                ->setModel(StockLocation::class);
        }

        return $location;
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
                $field => 'Quantity must be positive and contain no more than three decimal places.',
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
                'quantity' => 'The resulting stock quantity exceeds the supported limit.',
            ]);
        }

        return intdiv($milli, 1000)
            . '.'
            . str_pad(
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
                $field => 'Money must be non-negative and contain no more than two decimal places.',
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
            . '.'
            . str_pad(
                (string) ($cents % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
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
            $first < 0
            || $second < 0
            || $first > self::MAX_MONEY_CENTS - $second
        ) {
            throw ValidationException::withMessages([
                $field => 'The total exceeds the supported monetary limit.',
            ]);
        }

        return $first + $second;
    }

    /**
     * Derive payment status from the recorded amount.
     */
    private function resolvePaymentStatus(
        int $amountPaid,
        int $total
    ): string {
        if ($amountPaid >= $total) {
            return Sale::PAYMENT_PAID;
        }

        if ($amountPaid > 0) {
            return Sale::PAYMENT_PARTIALLY_PAID;
        }

        return Sale::PAYMENT_UNPAID;
    }

    /**
     * Normalize optional text fields.
     */
    private function normalizeOptionalText(
        mixed $value,
        string $field,
        int $maximumLength
    ): ?string {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([
                $field => 'This field must be text.',
            ]);
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > $maximumLength) {
            throw ValidationException::withMessages([
                $field => "This field cannot exceed {$maximumLength} characters.",
            ]);
        }

        return $value;
    }
}