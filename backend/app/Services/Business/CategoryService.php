<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class CategoryService
{
    /**
     * List categories belonging to a business.
     */
    public function listCategories(
        User $actor,
        Business $business,
        int $perPage = 20,
        ?string $status = null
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
            'categories.view'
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

        $query = Category::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with('creator:id,name');

        if ($status !== null) {
            $query->where('status', $status);
        }

        return $query
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * Create a category inside a business.
     */
    public function createCategory(
        User $actor,
        Business $business,
        string $name,
        ?string $description = null
    ): Category {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $name,
            $description
        ): Category {
            $this->findBusiness(
                $connection,
                $business,
                true
            );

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
                'categories.create'
            );

            $name = trim($name);

            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => 'Category name is required.',
                ]);
            }

            $this->assertUniqueName(
                $connection,
                $business,
                $name
            );

            $slug = $this->generateUniqueSlug(
                $connection,
                $business,
                $name
            );

            $category = Category::on($connection->getName())
                ->create([
                    'business_id' => $business->getKey(),
                    'created_by' => $actor->getKey(),
                    'name' => $name,
                    'slug' => $slug,
                    'description' => $description,
                    'status' => Category::STATUS_ACTIVE,
                ]);

            return $category->load('creator:id,name');
        });
    }

    /**
     * Update a category's name and description.
     */
    public function updateCategory(
        User $actor,
        Business $business,
        int $categoryId,
        string $name,
        ?string $description = null
    ): Category {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $categoryId,
            $name,
            $description
        ): Category {
            $this->findBusiness(
                $connection,
                $business,
                true
            );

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
                'categories.update'
            );

            $category = $this->findCategory(
                $connection,
                $business,
                $categoryId,
                true
            );

            $name = trim($name);

            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => 'Category name is required.',
                ]);
            }

            $this->assertUniqueName(
                $connection,
                $business,
                $name,
                $category->getKey()
            );

            if ($category->name !== $name) {
                $category->slug = $this->generateUniqueSlug(
                    $connection,
                    $business,
                    $name,
                    $category->getKey()
                );
            }

            $category->name = $name;
            $category->description = $description;

            $category->save();

            return $category->fresh()
                ->load('creator:id,name');
        });
    }

    /**
     * Activate or deactivate a category.
     */
    public function changeStatus(
        User $actor,
        Business $business,
        int $categoryId,
        string $status
    ): Category {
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
            $categoryId,
            $status
        ): Category {
            $this->findBusiness(
                $connection,
                $business,
                true
            );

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
                'categories.update'
            );

            $category = $this->findCategory(
                $connection,
                $business,
                $categoryId,
                true
            );

            $category->status = $status;
            $category->save();

            return $category->fresh()
                ->load('creator:id,name');
        });
    }

    /**
     * Archive a category without permanently deleting it.
     */
    public function archiveCategory(
        User $actor,
        Business $business,
        int $categoryId
    ): void {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $categoryId
        ): void {
            $this->findBusiness(
                $connection,
                $business,
                true
            );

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
                'categories.archive'
            );

            $category = $this->findCategory(
                $connection,
                $business,
                $categoryId,
                true
            );

            $category->delete();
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
                'You do not have permission to perform this category action.'
            );
        }
    }

    /**
     * Find a non-archived category inside the specified business.
     */
    private function findCategory(
        Connection $connection,
        Business $business,
        int $categoryId,
        bool $lock = false
    ): Category {
        $query = Category::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereKey($categoryId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $category = $query->first();

        if (! $category) {
            $this->notFound();
        }

        return $category;
    }

    /**
     * Ensure category names are unique within a business.
     *
     * Archived category names remain reserved to preserve history.
     */
    private function assertUniqueName(
        Connection $connection,
        Business $business,
        string $name,
        ?int $ignoreCategoryId = null
    ): void {
        $query = $connection->table('categories')
            ->where('business_id', $business->getKey())
            ->where('name', $name);

        if ($ignoreCategoryId !== null) {
            $query->where('id', '!=', $ignoreCategoryId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => 'A category with this name already exists in this business.',
            ]);
        }
    }

    /**
     * Generate a unique slug within the selected business.
     */
    private function generateUniqueSlug(
        Connection $connection,
        Business $business,
        string $name,
        ?int $ignoreCategoryId = null
    ): string {
        $baseSlug = Str::slug($name) ?: 'category';

        $slug = $baseSlug;
        $suffix = 2;

        while (true) {
            $query = $connection->table('categories')
                ->where('business_id', $business->getKey())
                ->where('slug', $slug);

            if ($ignoreCategoryId !== null) {
                $query->where('id', '!=', $ignoreCategoryId);
            }

            if (! $query->exists()) {
                return $slug;
            }

            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }
    }

    /**
     * Return a not-found response without revealing foreign records.
     */
    private function notFound(): never
    {
        throw (new ModelNotFoundException())
            ->setModel(Category::class);
    }
}