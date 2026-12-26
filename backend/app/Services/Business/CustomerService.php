<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Customer;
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

class CustomerService
{
    /**
     * List customers belonging to a business.
     */
    public function listCustomers(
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
            'customers.view'
        );

        if (
            $status !== null &&
            ! in_array($status, [
                Customer::STATUS_ACTIVE,
                Customer::STATUS_INACTIVE,
            ], true)
        ) {
            throw ValidationException::withMessages([
                'status' => 'Status must be active or inactive.',
            ]);
        }

        $perPage = max(1, min($perPage, 100));
        $search = $search !== null ? trim($search) : null;

        $query = Customer::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with('creator:id,name');

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($search !== null && $search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $term = '%' . mb_strtolower($search, 'UTF-8') . '%';

                $builder->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(phone) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$term]);
            });
        }

        return $query
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * Retrieve a customer belonging to a business.
     */
    public function getCustomer(
        User $actor,
        Business $business,
        int $customerId
    ): Customer {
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
            'customers.view'
        );

        return $this->findCustomer(
            $connection,
            $business,
            $customerId
        )->load('creator:id,name');
    }

    /**
     * Create a customer inside a business.
     */
    public function createCustomer(
        User $actor,
        Business $business,
        array $attributes
    ): Customer {
        $validated = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ])->validate();

        $name = trim($validated['name']);

        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'Customer name is required.',
            ]);
        }

        $connection = DB::connection($business->getConnectionName());

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $validated,
            $name
        ): Customer {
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
                'customers.create'
            );

            $customer = Customer::on($connection->getName())->create([
                'business_id' => $business->getKey(),
                'created_by' => $actor->getKey(),
                'name' => $name,
                'phone' => $this->normalizeOptionalString(
                    $validated['phone'] ?? null
                ),
                'email' => $this->normalizeOptionalString(
                    $validated['email'] ?? null
                ),
                'address' => $this->normalizeOptionalString(
                    $validated['address'] ?? null
                ),
                'notes' => $this->normalizeOptionalString(
                    $validated['notes'] ?? null
                ),
                'status' => Customer::STATUS_ACTIVE,
            ]);

            return $customer->load('creator:id,name');
        });
    }

    /**
     * Update customer details without changing omitted fields.
     */
    public function updateCustomer(
        User $actor,
        Business $business,
        int $customerId,
        array $attributes
    ): Customer {
        $validated = Validator::make($attributes, [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ])->validate();

        if ($validated === []) {
            throw ValidationException::withMessages([
                'customer' => 'At least one customer field must be supplied.',
            ]);
        }

        if (array_key_exists('name', $validated)) {
            $validated['name'] = trim($validated['name']);

            if ($validated['name'] === '') {
                throw ValidationException::withMessages([
                    'name' => 'Customer name is required.',
                ]);
            }
        }

        foreach (['phone', 'email', 'address', 'notes'] as $field) {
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
            $customerId,
            $validated
        ): Customer {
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
                'customers.update'
            );

            $customer = $this->findCustomer(
                $connection,
                $business,
                $customerId,
                true
            );

            $customer->fill($validated);
            $customer->save();

            return $customer->fresh()
                ->load('creator:id,name');
        });
    }

    /**
     * Activate or deactivate a customer.
     */
    public function changeStatus(
        User $actor,
        Business $business,
        int $customerId,
        string $status
    ): Customer {
        if (! in_array($status, [
            Customer::STATUS_ACTIVE,
            Customer::STATUS_INACTIVE,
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
            $customerId,
            $status
        ): Customer {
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
                'customers.update'
            );

            $customer = $this->findCustomer(
                $connection,
                $business,
                $customerId,
                true
            );

            $customer->status = $status;
            $customer->save();

            return $customer->fresh()
                ->load('creator:id,name');
        });
    }

    /**
     * Archive a customer without permanently deleting the record.
     */
    public function archiveCustomer(
        User $actor,
        Business $business,
        int $customerId
    ): void {
        $connection = DB::connection($business->getConnectionName());

        $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $customerId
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
                'customers.archive'
            );

            $customer = $this->findCustomer(
                $connection,
                $business,
                $customerId,
                true
            );

            $customer->delete();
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
                'You do not have permission to perform this customer action.'
            );
        }
    }

    /**
     * Find a non-archived customer inside the specified business.
     */
    private function findCustomer(
        Connection $connection,
        Business $business,
        int $customerId,
        bool $lock = false
    ): Customer {
        $query = Customer::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereKey($customerId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $customer = $query->first();

        if (! $customer) {
            $this->notFound();
        }

        return $customer;
    }

    /**
     * Return a not-found response without revealing foreign records.
     */
    private function notFound(): never
    {
        throw (new ModelNotFoundException())
            ->setModel(Customer::class);
    }
}