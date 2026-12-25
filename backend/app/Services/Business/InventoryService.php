<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class InventoryService
{
    /**
     * List stock locations belonging to a business.
     */
    public function listLocations(
        User $actor,
        Business $business,
        int $perPage = 20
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
            'inventory.view'
        );

        return StockLocation::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with('creator:id,name')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->paginate(max(1, min($perPage, 100)));
    }

    /**
     * Create an additional stock location.
     *
     * @param array<string, mixed> $attributes
     */
    public function createLocation(
        User $actor,
        Business $business,
        array $attributes
    ): StockLocation {
        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $attributes
        ): StockLocation {
            $this->lockBusiness($connection, $business);

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $business,
                true
            );

            $this->requirePermission(
                $connection,
                $business,
                $membership->role_id,
                'inventory.adjust'
            );

            $name = trim((string) ($attributes['name'] ?? ''));

            if ($name === '' || mb_strlen($name) > 120) {
                throw ValidationException::withMessages([
                    'name' => 'Location name is required and cannot exceed 120 characters.',
                ]);
            }

            if ($connection->table('stock_locations')
                ->where('business_id', $business->getKey())
                ->where('name', $name)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'This location name is already in use by this business.',
                ]);
            }

            $code = $this->normalizeLocationCode(
                $attributes['code'] ?? null
            );

            if ($code !== null && $connection->table('stock_locations')
                ->where('business_id', $business->getKey())
                ->where('code', $code)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'This location code is already in use by this business.',
                ]);
            }

            $address = $attributes['address'] ?? null;

            if ($address !== null && mb_strlen($address) > 10000) {
                throw ValidationException::withMessages([
                    'address' => 'Address cannot exceed 10,000 characters.',
                ]);
            }

            return StockLocation::on($connection->getName())
                ->create([
                    'business_id' => $business->getKey(),
                    'created_by' => $actor->getKey(),
                    'name' => $name,
                    'code' => $code,
                    'address' => $address,
                    'is_default' => false,
                    'status' => StockLocation::STATUS_ACTIVE,
                ]);
        });
    }

    /**
     * List stock balances with optional location, product and low-stock filters.
     */
    public function listBalances(
        User $actor,
        Business $business,
        int $perPage = 20,
        ?int $locationId = null,
        ?int $productId = null,
        bool $lowStockOnly = false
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
            'inventory.view'
        );

        $query = StockBalance::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with([
                'product:id,name,sku,barcode,unit,status',
                'location:id,name,code,status,is_default',
            ]);

        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }

        if ($productId !== null) {
            $query->where('product_id', $productId);
        }

        if ($lowStockOnly) {
            $query->where('reorder_level', '>', 0)
                ->whereColumn('quantity', '<=', 'reorder_level');
        }

        return $query
            ->orderBy('product_id')
            ->orderBy('location_id')
            ->paginate(max(1, min($perPage, 100)));
    }

    /**
     * Receive stock into a location.
     *
     * @return array{balance: StockBalance, movement: StockMovement}
     */
    public function receiveStock(
        User $actor,
        Business $business,
        int $productId,
        int $locationId,
        mixed $quantity,
        ?string $reference = null,
        ?string $notes = null
    ): array {
        $amount = $this->normalizeQuantity($quantity, 'quantity', true);
        $reference = $this->normalizeReference($reference);
        $notes = $this->normalizeNotes($notes);

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $productId,
            $locationId,
            $amount,
            $reference,
            $notes
        ): array {
            $this->lockBusiness($connection, $business);

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $business,
                true
            );

            $this->requirePermission(
                $connection,
                $business,
                $membership->role_id,
                'inventory.adjust'
            );

            $product = $this->findProduct(
                $connection,
                $business,
                $productId,
                true
            );

            $location = $this->findLocation(
                $connection,
                $business,
                $locationId,
                true
            );

            $balance = $this->getOrCreateBalance(
                $connection,
                $business,
                $location,
                $product
            );

            $before = $this->quantityToMilli($balance->quantity);
            $after = $before + $this->quantityToMilli($amount);

            $balance->quantity = $this->formatQuantity($after);
            $balance->save();

            $movement = $this->recordMovement(
                $connection,
                $business,
                $actor,
                $product,
                $location,
                StockMovement::TYPE_RECEIPT,
                $amount,
                $before,
                $after,
                null,
                $reference,
                $notes
            );

            return [
                'balance' => $balance->fresh()->load([
                    'product:id,name,sku,unit',
                    'location:id,name,code',
                ]),
                'movement' => $movement->load([
                    'product:id,name,sku,unit',
                    'location:id,name,code',
                    'creator:id,name',
                ]),
            ];
        });
    }

    /**
     * Increase or decrease stock through a manual adjustment.
     *
     * @return array{balance: StockBalance, movement: StockMovement}
     */
    public function adjustStock(
        User $actor,
        Business $business,
        int $productId,
        int $locationId,
        string $direction,
        mixed $quantity,
        ?string $reference = null,
        ?string $notes = null
    ): array {
        if (! in_array($direction, ['increase', 'decrease'], true)) {
            throw ValidationException::withMessages([
                'direction' => 'Direction must be increase or decrease.',
            ]);
        }

        $amount = $this->normalizeQuantity($quantity, 'quantity', true);
        $reference = $this->normalizeReference($reference);
        $notes = $this->normalizeNotes($notes);

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $productId,
            $locationId,
            $direction,
            $amount,
            $reference,
            $notes
        ): array {
            $this->lockBusiness($connection, $business);

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $business,
                true
            );

            $this->requirePermission(
                $connection,
                $business,
                $membership->role_id,
                'inventory.adjust'
            );

            $product = $this->findProduct(
                $connection,
                $business,
                $productId,
                true
            );

            $location = $this->findLocation(
                $connection,
                $business,
                $locationId,
                true
            );

            $balance = $this->getOrCreateBalance(
                $connection,
                $business,
                $location,
                $product
            );

            $before = $this->quantityToMilli($balance->quantity);
            $delta = $this->quantityToMilli($amount);

            $isIncrease = $direction === 'increase';

            $after = $isIncrease
                ? $before + $delta
                : $before - $delta;

            if ($after < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'This adjustment would result in negative stock.',
                ]);
            }

            $balance->quantity = $this->formatQuantity($after);
            $balance->save();

            $movement = $this->recordMovement(
                $connection,
                $business,
                $actor,
                $product,
                $location,
                $isIncrease
                    ? StockMovement::TYPE_ADJUSTMENT_IN
                    : StockMovement::TYPE_ADJUSTMENT_OUT,
                $amount,
                $before,
                $after,
                null,
                $reference,
                $notes
            );

            return [
                'balance' => $balance->fresh()->load([
                    'product:id,name,sku,unit',
                    'location:id,name,code',
                ]),
                'movement' => $movement->load([
                    'product:id,name,sku,unit',
                    'location:id,name,code',
                    'creator:id,name',
                ]),
            ];
        });
    }

    /**
     * Transfer stock between two active locations in the same business.
     *
     * @return array{
     *     transfer_id: string,
     *     from_balance: StockBalance,
     *     to_balance: StockBalance,
     *     movements: array{0: StockMovement, 1: StockMovement}
     * }
     */
    public function transferStock(
        User $actor,
        Business $business,
        int $productId,
        int $fromLocationId,
        int $toLocationId,
        mixed $quantity,
        ?string $reference = null,
        ?string $notes = null
    ): array {
        if ($fromLocationId === $toLocationId) {
            throw ValidationException::withMessages([
                'to_location_id' => 'Source and destination locations must be different.',
            ]);
        }

        $amount = $this->normalizeQuantity($quantity, 'quantity', true);
        $reference = $this->normalizeReference($reference);
        $notes = $this->normalizeNotes($notes);

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $productId,
            $fromLocationId,
            $toLocationId,
            $amount,
            $reference,
            $notes
        ): array {
            $this->lockBusiness($connection, $business);

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $business,
                true
            );

            $this->requirePermission(
                $connection,
                $business,
                $membership->role_id,
                'inventory.transfer'
            );

            $product = $this->findProduct(
                $connection,
                $business,
                $productId,
                true
            );

            // Resolve locations in a stable ID order.
            $locationIds = [$fromLocationId, $toLocationId];
            sort($locationIds, SORT_NUMERIC);

            $locations = [];

            foreach ($locationIds as $locationId) {
                $locations[$locationId] = $this->findLocation(
                    $connection,
                    $business,
                    $locationId,
                    true
                );
            }

            // Lock or create balances in the same stable order.
            $balances = [];

            foreach ($locationIds as $locationId) {
                $balances[$locationId] = $this->getOrCreateBalance(
                    $connection,
                    $business,
                    $locations[$locationId],
                    $product
                );
            }

            $fromBalance = $balances[$fromLocationId];
            $toBalance = $balances[$toLocationId];

            $quantityMilli = $this->quantityToMilli($amount);

            $fromBefore = $this->quantityToMilli($fromBalance->quantity);
            $toBefore = $this->quantityToMilli($toBalance->quantity);

            $fromAfter = $fromBefore - $quantityMilli;
            $toAfter = $toBefore + $quantityMilli;

            if ($fromAfter < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'There is insufficient stock at the source location.',
                ]);
            }

            $transferId = (string) Str::uuid();

            $fromBalance->quantity = $this->formatQuantity($fromAfter);
            $fromBalance->save();

            $toBalance->quantity = $this->formatQuantity($toAfter);
            $toBalance->save();

            $outgoing = $this->recordMovement(
                $connection,
                $business,
                $actor,
                $product,
                $locations[$fromLocationId],
                StockMovement::TYPE_TRANSFER_OUT,
                $amount,
                $fromBefore,
                $fromAfter,
                $transferId,
                $reference,
                $notes
            );

            $incoming = $this->recordMovement(
                $connection,
                $business,
                $actor,
                $product,
                $locations[$toLocationId],
                StockMovement::TYPE_TRANSFER_IN,
                $amount,
                $toBefore,
                $toAfter,
                $transferId,
                $reference,
                $notes
            );

            return [
                'transfer_id' => $transferId,
                'from_balance' => $fromBalance->fresh()->load([
                    'product:id,name,sku,unit',
                    'location:id,name,code',
                ]),
                'to_balance' => $toBalance->fresh()->load([
                    'product:id,name,sku,unit',
                    'location:id,name,code',
                ]),
                'movements' => [
                    $outgoing->load([
                        'location:id,name,code',
                        'creator:id,name',
                    ]),
                    $incoming->load([
                        'location:id,name,code',
                        'creator:id,name',
                    ]),
                ],
            ];
        });
    }

    /**
     * Update the low-stock threshold for a product at a location.
     *
     * This changes the alert threshold, not the physical stock quantity.
     */
    public function updateReorderLevel(
        User $actor,
        Business $business,
        int $productId,
        int $locationId,
        mixed $reorderLevel
    ): StockBalance {
        $threshold = $this->normalizeQuantity(
            $reorderLevel,
            'reorder_level',
            false
        );

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $productId,
            $locationId,
            $threshold
        ): StockBalance {
            $this->lockBusiness($connection, $business);

            $membership = $this->findActorMembership(
                $connection,
                $actor,
                $business,
                true
            );

            $this->requirePermission(
                $connection,
                $business,
                $membership->role_id,
                'inventory.adjust'
            );

            $product = $this->findProduct(
                $connection,
                $business,
                $productId,
                true
            );

            $location = $this->findLocation(
                $connection,
                $business,
                $locationId,
                true
            );

            $balance = $this->getOrCreateBalance(
                $connection,
                $business,
                $location,
                $product
            );

            $balance->reorder_level = $threshold;
            $balance->save();

            return $balance->fresh()->load([
                'product:id,name,sku,unit',
                'location:id,name,code',
            ]);
        });
    }

    /**
     * List stock movements with optional filters.
     *
     * @param array{
     *     product_id?: int|null,
     *     location_id?: int|null,
     *     type?: string|null,
     *     transfer_id?: string|null
     * } $filters
     */
    public function listMovements(
        User $actor,
        Business $business,
        int $perPage = 20,
        array $filters = []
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
            'inventory.view'
        );

        $query = StockMovement::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with([
                'product:id,name,sku,unit',
                'location:id,name,code',
                'creator:id,name',
            ]);

        foreach (['product_id', 'location_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['transfer_id'])) {
            $query->where('transfer_id', $filters['transfer_id']);
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(max(1, min($perPage, 100)));
    }

    /**
     * Lock a business row before any stock write.
     */
    private function lockBusiness(
        Connection $connection,
        Business $business
    ): void {
        $this->findBusiness($connection, $business, true);
    }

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
     * Find an active membership belonging to this exact business.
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
     * Check a permission assigned to the member's business role.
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
                'You do not have permission to perform this inventory action.'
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
     * Find an active, non-archived stock location in the business.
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
     * Retrieve or initialize a balance while the business is locked.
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

        return StockBalance::on($connection->getName())
            ->create([
                'business_id' => $business->getKey(),
                'location_id' => $location->getKey(),
                'product_id' => $product->getKey(),
                'quantity' => '0.000',
                'reorder_level' => '0.000',
            ]);
    }

    /**
     * Append a stock movement record.
     */
    private function recordMovement(
        Connection $connection,
        Business $business,
        User $actor,
        Product $product,
        StockLocation $location,
        string $type,
        string $quantity,
        int $before,
        int $after,
        ?string $transferId,
        ?string $reference,
        ?string $notes
    ): StockMovement {
        return StockMovement::on($connection->getName())
            ->create([
                'business_id' => $business->getKey(),
                'location_id' => $location->getKey(),
                'product_id' => $product->getKey(),
                'created_by' => $actor->getKey(),
                'type' => $type,
                'quantity' => $quantity,
                'quantity_before' => $this->formatQuantity($before),
                'quantity_after' => $this->formatQuantity($after),
                'transfer_id' => $transferId,
                'reference' => $reference,
                'notes' => $notes,
            ]);
    }

    /**
     * Normalize a positive or non-negative quantity without floats.
     */
    private function normalizeQuantity(
        mixed $value,
        string $field,
        bool $mustBePositive
    ): string {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([
                $field => 'Quantity must be supplied as a decimal string with up to three decimal places.',
            ]);
        }

        $value = trim((string) $value);

        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/D', $value)) {
            throw ValidationException::withMessages([
                $field => 'Quantity must be non-negative and contain no more than three decimal places.',
            ]);
        }

        $milli = $this->quantityToMilli($value);

        if ($mustBePositive && $milli <= 0) {
            throw ValidationException::withMessages([
                $field => 'Quantity must be greater than zero.',
            ]);
        }

        return $this->formatQuantity($milli);
    }

    /**
     * Convert a quantity string to integer thousandths.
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
     * Convert integer thousandths to a fixed three-decimal string.
     */
    private function formatQuantity(int $milli): string
    {
        if ($milli < 0) {
            throw new \InvalidArgumentException(
                'Stock quantity cannot be negative.'
            );
        }

        // DECIMAL(14,3) supports at most 99,999,999,999.999.
        if ($milli > 99999999999999) {
            throw ValidationException::withMessages([
                'quantity' => 'Stock quantity cannot exceed 99,999,999,999.999.',
            ]);
        }

        return intdiv($milli, 1000)
            . '.'
            . str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT);
    }

    private function normalizeLocationCode(?string $code): ?string
    {
        if ($code === null || trim($code) === '') {
            return null;
        }

        $code = Str::upper(trim($code));

        if (! preg_match('/^[A-Z0-9][A-Z0-9._-]{0,49}$/D', $code)) {
            throw ValidationException::withMessages([
                'code' => 'Location code must contain 1 to 50 letters, numbers, dots, underscores or hyphens.',
            ]);
        }

        return $code;
    }

    private function normalizeReference(?string $reference): ?string
    {
        if ($reference === null || trim($reference) === '') {
            return null;
        }

        $reference = trim($reference);

        if (mb_strlen($reference) > 100) {
            throw ValidationException::withMessages([
                'reference' => 'Reference cannot exceed 100 characters.',
            ]);
        }

        return $reference;
    }

    private function normalizeNotes(?string $notes): ?string
    {
        if ($notes === null || trim($notes) === '') {
            return null;
        }

        $notes = trim($notes);

        if (mb_strlen($notes) > 5000) {
            throw ValidationException::withMessages([
                'notes' => 'Notes cannot exceed 5,000 characters.',
            ]);
        }

        return $notes;
    }
}