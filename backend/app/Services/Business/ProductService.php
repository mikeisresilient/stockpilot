<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProductService
{
    /**
     * List products belonging to a business.
     */
    public function listProducts(
        User $actor,
        Business $business,
        int $perPage = 20,
        ?string $status = null,
        ?int $categoryId = null,
        ?string $search = null
    ): LengthAwarePaginator {
        $connection = DB::connection(
            $business->getConnectionName()
        );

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
            'products.view'
        );

        if (
            $status !== null &&
            ! in_array($status, ['active', 'inactive'], true)
        ) {
            throw ValidationException::withMessages([
                'status' => 'Status must be active or inactive.',
            ]);
        }

        $perPage = max(1, min($perPage, 100));

        $query = Product::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with([
                'category:id,name,slug,status',
                'creator:id,name',
            ]);

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%' . strtolower(trim($search)) . '%';

            $query->where(function ($builder) use ($term) {
                $builder->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(sku) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(barcode) LIKE ?', [$term]);
            });
        }

        return $query
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * Create a product inside a business.
     *
     * SKU is generated automatically when it is not supplied.
     *
     * @param array<string, mixed> $attributes
     */
    public function createProduct(
        User $actor,
        Business $business,
        array $attributes
    ): Product {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $attributes
        ): Product {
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
                'products.create'
            );

            $name = trim((string) ($attributes['name'] ?? ''));

            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => 'Product name is required.',
                ]);
            }

            $categoryId = $attributes['category_id'] ?? null;

            if ($categoryId !== null) {
                $this->findActiveCategory(
                    $connection,
                    $business,
                    (int) $categoryId,
                    true
                );
            }

            $sku = isset($attributes['sku'])
                ? $this->normalizeSku($attributes['sku'])
                : $this->generateUniqueSku(
                    $connection,
                    $business,
                    $name
                );

            $this->assertUniqueSku(
                $connection,
                $business,
                $sku
            );

            $barcode = $this->normalizeBarcode(
                $attributes['barcode'] ?? null
            );

            if ($barcode !== null) {
                $this->assertUniqueBarcode(
                    $connection,
                    $business,
                    $barcode
                );
            }

            return Product::on($connection->getName())
                ->create([
                    'business_id' => $business->getKey(),
                    'category_id' => $categoryId,
                    'created_by' => $actor->getKey(),
                    'name' => $name,
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'description' => $attributes['description'] ?? null,
                    'unit' => trim($attributes['unit'] ?? 'piece'),
                    'cost_price' => $this->normalizePrice(
                        $attributes['cost_price'] ?? '0',
                        'cost_price'
                    ),
                    'selling_price' => $this->normalizePrice(
                        $attributes['selling_price'] ?? '0',
                        'selling_price'
                    ),
                    'image_path' => $attributes['image_path'] ?? null,
                    'status' => Product::STATUS_ACTIVE,
                ])
                ->load([
                    'category:id,name,slug,status',
                    'creator:id,name',
                ]);
        });
    }

    /**
     * Update an existing product.
     *
     * Only supplied fields are changed.
     *
     * @param array<string, mixed> $attributes
     */
    public function updateProduct(
        User $actor,
        Business $business,
        int $productId,
        array $attributes
    ): Product {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $productId,
            $attributes
        ): Product {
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
                'products.update'
            );

            $product = $this->findProduct(
                $connection,
                $business,
                $productId,
                true
            );

            if (array_key_exists('name', $attributes)) {
                $name = trim((string) $attributes['name']);

                if ($name === '') {
                    throw ValidationException::withMessages([
                        'name' => 'Product name is required.',
                    ]);
                }

                $product->name = $name;
            }

            if (array_key_exists('category_id', $attributes)) {
                $categoryId = $attributes['category_id'];

                if ($categoryId !== null) {
                    $this->findActiveCategory(
                        $connection,
                        $business,
                        (int) $categoryId,
                        true
                    );
                }

                $product->category_id = $categoryId;
            }

            if (array_key_exists('sku', $attributes)) {
                $sku = $this->normalizeSku($attributes['sku']);

                $this->assertUniqueSku(
                    $connection,
                    $business,
                    $sku,
                    $product->getKey()
                );

                $product->sku = $sku;
            }

            if (array_key_exists('barcode', $attributes)) {
                $barcode = $this->normalizeBarcode(
                    $attributes['barcode']
                );

                if ($barcode !== null) {
                    $this->assertUniqueBarcode(
                        $connection,
                        $business,
                        $barcode,
                        $product->getKey()
                    );
                }

                $product->barcode = $barcode;
            }

            foreach ([
                'description',
                'unit',
                'image_path',
            ] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $product->{$field} = $attributes[$field];
                }
            }

            foreach ([
                'cost_price',
                'selling_price',
            ] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $product->{$field} = $this->normalizePrice(
                        $attributes[$field],
                        $field
                    );
                }
            }

            $product->save();

            return $product->fresh()->load([
                'category:id,name,slug,status',
                'creator:id,name',
            ]);
        });
    }

    /**
     * Activate or deactivate a product.
     */
    public function changeStatus(
        User $actor,
        Business $business,
        int $productId,
        string $status
    ): Product {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Status must be active or inactive.',
            ]);
        }

        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $productId,
            $status
        ): Product {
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
                'products.update'
            );

            $product = $this->findProduct(
                $connection,
                $business,
                $productId,
                true
            );

            $product->status = $status;
            $product->save();

            return $product->fresh()->load([
                'category:id,name,slug,status',
                'creator:id,name',
            ]);
        });
    }

    /**
     * Archive a product without permanently deleting it.
     */
    public function archiveProduct(
        User $actor,
        Business $business,
        int $productId
    ): void {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $productId
        ): void {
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
                'products.archive'
            );

            $product = $this->findProduct(
                $connection,
                $business,
                $productId,
                true
            );

            $product->delete();
        });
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
     * Lock a business before a write operation.
     */
    private function lockBusiness(
        Connection $connection,
        Business $business
    ): void {
        $this->findBusiness(
            $connection,
            $business,
            true
        );
    }

    /**
     * Find the actor's active business membership.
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
     * Require a permission assigned to the actor's business role.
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
                'You do not have permission to perform this product action.'
            );
        }
    }

    /**
     * Retrieve a category that is active and belongs to this business.
     */
    private function findActiveCategory(
        Connection $connection,
        Business $business,
        int $categoryId,
        bool $lock = false
    ): Category {
        $query = Category::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->where('status', 'active')
            ->whereKey($categoryId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $category = $query->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'The selected category is unavailable for this business.',
            ]);
        }

        return $category;
    }

    /**
     * Retrieve a product scoped to the selected business.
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
            $this->notFound();
        }

        return $product;
    }

    /**
     * Normalize and validate a manually supplied SKU.
     */
    private function normalizeSku(string $sku): string
    {
        $sku = Str::upper(trim($sku));

        if (! preg_match('/^[A-Z0-9][A-Z0-9._-]{0,79}$/D', $sku)) {
            throw ValidationException::withMessages([
                'sku' => 'SKU must contain 1 to 80 letters, numbers, dots, underscores or hyphens.',
            ]);
        }

        return $sku;
    }

    /**
     * Generate a unique SKU within a business.
     */
    private function generateUniqueSku(
        Connection $connection,
        Business $business,
        string $name
    ): string {
        $prefix = 'PRD-' . $business->getKey() . '-';
        $base = $prefix . Str::upper(
            Str::slug($name, '-')
        );

        $base = substr($base, 0, 74);

        $sku = $base;
        $suffix = 2;

        while (
            $connection->table('products')
                ->where('business_id', $business->getKey())
                ->where('sku', $sku)
                ->exists()
        ) {
            $ending = '-' . $suffix;
            $sku = substr($base, 0, 80 - strlen($ending)) . $ending;
            $suffix++;
        }

        return $sku;
    }

    /**
     * Ensure the SKU is unique, including archived product records.
     */
    private function assertUniqueSku(
        Connection $connection,
        Business $business,
        string $sku,
        ?int $ignoreProductId = null
    ): void {
        $query = $connection->table('products')
            ->where('business_id', $business->getKey())
            ->where('sku', $sku);

        if ($ignoreProductId !== null) {
            $query->where('id', '!=', $ignoreProductId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'sku' => 'This SKU is already in use by this business.',
            ]);
        }
    }

    /**
     * Normalize an optional barcode without removing leading zeros.
     */
    private function normalizeBarcode(?string $barcode): ?string
    {
        if ($barcode === null || trim($barcode) === '') {
            return null;
        }

        $barcode = trim($barcode);

        if (strlen($barcode) > 100) {
            throw ValidationException::withMessages([
                'barcode' => 'Barcode cannot exceed 100 characters.',
            ]);
        }

        return $barcode;
    }

    /**
     * Ensure a barcode is unique within a business.
     */
    private function assertUniqueBarcode(
        Connection $connection,
        Business $business,
        string $barcode,
        ?int $ignoreProductId = null
    ): void {
        $query = $connection->table('products')
            ->where('business_id', $business->getKey())
            ->where('barcode', $barcode);

        if ($ignoreProductId !== null) {
            $query->where('id', '!=', $ignoreProductId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'barcode' => 'This barcode is already in use by this business.',
            ]);
        }
    }

    /**
     * Validate and normalize a monetary value without floating-point arithmetic.
     */
    private function normalizePrice(mixed $value, string $field): string
    {
        $value = trim((string) $value);

        if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages([
                $field => 'Price must be non-negative and contain no more than two decimal places.',
            ]);
        }

        [$whole, $fraction] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );

        $whole = ltrim($whole, '0') ?: '0';
        $fraction = str_pad($fraction, 2, '0');

        return $whole . '.' . $fraction;
    }

    /**
     * Return a not-found response without revealing foreign records.
     */
    private function notFound(): never
    {
        throw (new ModelNotFoundException())
            ->setModel(Product::class);
    }
}