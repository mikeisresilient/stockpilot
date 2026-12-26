<?php

namespace App\Services\Business;

use App\Models\Business;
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

class SupplierService
{
    /**
     * List suppliers belonging to a business.
     */
    public function listSuppliers(
        User $actor,
        Business $business,
        int $perPage = 20,
        ?string $status = null,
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
            'suppliers.view'
        );

        if (
            $status !== null &&
            ! in_array($status, [
                Supplier::STATUS_ACTIVE,
                Supplier::STATUS_INACTIVE,
            ], true)
        ) {
            throw ValidationException::withMessages([
                'status' => 'Status must be active or inactive.',
            ]);
        }

        $perPage = max(1, min($perPage, 100));
        $search = $search !== null ? trim($search) : null;

        $query = Supplier::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with('creator:id,name');

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($search !== null && $search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $term = '%' . mb_strtolower($search, 'UTF-8') . '%';

                $builder->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(contact_person) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(phone) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(tax_id) LIKE ?', [$term]);
            });
        }

        return $query
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * Retrieve a supplier belonging to a business.
     */
    public function getSupplier(
        User $actor,
        Business $business,
        int $supplierId
    ): Supplier {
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
            'suppliers.view'
        );

        return $this->findSupplier(
            $connection,
            $business,
            $supplierId
        )->load('creator:id,name');
    }

    /**
     * Create a supplier inside a business.
     */
    public function createSupplier(
        User $actor,
        Business $business,
        array $attributes
    ): Supplier {
        $validated = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ])->validate();

        $name = trim($validated['name']);

        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'Supplier name is required.',
            ]);
        }

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $validated,
            $name
        ): Supplier {
            $this->findBusiness($connection, $business, true);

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
                'suppliers.create'
            );

            $supplier = Supplier::on($connection->getName())->create([
                'business_id' => $business->getKey(),
                'created_by' => $actor->getKey(),
                'name' => $name,
                'contact_person' => $this->normalizeOptionalString(
                    $validated['contact_person'] ?? null
                ),
                'phone' => $this->normalizeOptionalString(
                    $validated['phone'] ?? null
                ),
                'email' => $this->normalizeOptionalString(
                    $validated['email'] ?? null
                ),
                'tax_id' => $this->normalizeOptionalString(
                    $validated['tax_id'] ?? null
                ),
                'address' => $this->normalizeOptionalString(
                    $validated['address'] ?? null
                ),
                'notes' => $this->normalizeOptionalString(
                    $validated['notes'] ?? null
                ),
                'status' => Supplier::STATUS_ACTIVE,
            ]);

            return $supplier->load('creator:id,name');
        });
    }

    /**
     * Update supplier details without changing omitted fields.
     */
    public function updateSupplier(
        User $actor,
        Business $business,
        int $supplierId,
        array $attributes
    ): Supplier {
        $validated = Validator::make($attributes, [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ])->validate();

        if ($validated === []) {
            throw ValidationException::withMessages([
                'supplier' => 'At least one supplier field must be supplied.',
            ]);
        }

        if (array_key_exists('name', $validated)) {
            $validated['name'] = trim($validated['name']);

            if ($validated['name'] === '') {
                throw ValidationException::withMessages([
                    'name' => 'Supplier name is required.',
                ]);
            }
        }

        foreach (['contact_person', 'phone', 'email', 'address', 'tax_id', 'notes'] as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = $this->normalizeOptionalString(
                    $validated[$field]
                );
            }
        }

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $supplierId,
            $validated
        ): Supplier {
            $this->findBusiness($connection, $business, true);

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
                'suppliers.update'
            );

            $supplier = $this->findSupplier(
                $connection,
                $business,
                $supplierId,
                true
            );

            $supplier->fill($validated);
            $supplier->save();

            return $supplier->fresh()
                ->load('creator:id,name');
        });
    }

    /**
     * Activate or deactivate a supplier.
     */
    public function changeStatus(
        User $actor,
        Business $business,
        int $supplierId,
        string $status
    ): Supplier {
        if (! in_array($status, [
            Supplier::STATUS_ACTIVE,
            Supplier::STATUS_INACTIVE,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => 'Status must be active or inactive.',
            ]);
        }

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $supplierId,
            $status
        ): Supplier {
            $this->findBusiness($connection, $business, true);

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
                'suppliers.update'
            );

            $supplier = $this->findSupplier(
                $connection,
                $business,
                $supplierId,
                true
            );

            $supplier->status = $status;
            $supplier->save();

            return $supplier->fresh()
                ->load('creator:id,name');
        });
    }

    /**
     * Archive a supplier without permanently deleting the record.
     */
    public function archiveSupplier(
        User $actor,
        Business $business,
        int $supplierId
    ): void {
        $connection = DB::connection($business->getConnectionName());

        $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $supplierId
        ): void {
            $this->findBusiness($connection, $business, true);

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
                'suppliers.archive'
            );

            $supplier = $this->findSupplier(
                $connection,
                $business,
                $supplierId,
                true
            );

            $supplier->delete();
        });
    }

    /**
     * Normalize optional text fields.
     */
    private function normalizeOptionalString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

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
     * Find the actor's active membership.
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
     * Require a particular permission for the selected business role.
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
                'You do not have permission to perform this supplier action.'
            );
        }
    }

    /**
     * Find a non-archived supplier inside the specified business.
     */
    private function findSupplier(
        Connection $connection,
        Business $business,
        int $supplierId,
        bool $lock = false
    ): Supplier {
        $query = Supplier::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereKey($supplierId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $supplier = $query->first();

        if (! $supplier) {
            $this->notFound();
        }

        return $supplier;
    }

    /**
     * Return a not-found response without revealing foreign records.
     */
    private function notFound(): never
    {
        throw (new ModelNotFoundException())
            ->setModel(Supplier::class);
    }
}