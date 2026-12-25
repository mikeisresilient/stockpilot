<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessRoleService
{
    /**
     * List roles belonging to a business.
     *
     * @return Collection<int, Role>
     */
    public function listRoles(
        User $actor,
        Business $business
    ): Collection {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        $this->findBusiness($connection, $business);

        $this->authorize(
            $connection,
            $actor,
            $business,
            'roles.view'
        );

        return Role::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with('permissions:id,code,name,module')
            ->orderBy('name')
            ->get();
    }

    /**
     * List the global permission catalogue.
     *
     * @return Collection<int, Permission>
     */
    public function listPermissions(
        User $actor,
        Business $business
    ): Collection {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        $this->findBusiness($connection, $business);

        $this->authorize(
            $connection,
            $actor,
            $business,
            'roles.view'
        );

        return Permission::on($connection->getName())
            ->select([
                'id',
                'code',
                'name',
                'module',
                'description',
            ])
            ->orderBy('module')
            ->orderBy('name')
            ->get();
    }

    /**
     * Create a custom role inside a business.
     */
    public function createRole(
        User $actor,
        Business $business,
        string $name,
        ?string $description = null
    ): Role {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $name,
            $description
        ): Role {
            $this->lockBusiness($connection, $business);

            $this->authorize(
                $connection,
                $actor,
                $business,
                'roles.create'
            );

            $name = trim($name);

            $slug = $this->generateUniqueSlug(
                $connection,
                $business,
                $name
            );

            return $business->roles()->create([
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
                'is_system' => false,
                'is_default' => false,
            ]);
        });
    }

    /**
     * Update the name and description of a custom role.
     *
     * The role slug is regenerated from its new name.
     */
    public function updateRole(
        User $actor,
        Business $business,
        int $roleId,
        string $name,
        ?string $description = null
    ): Role {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $roleId,
            $name,
            $description
        ): Role {
            $this->lockBusiness($connection, $business);

            $this->authorize(
                $connection,
                $actor,
                $business,
                'roles.update'
            );

            $role = $this->findRole(
                $connection,
                $business,
                $roleId,
                true
            );

            $this->assertCustomRole($role);

            $name = trim($name);

            $role->name = $name;
            $role->slug = $this->generateUniqueSlug(
                $connection,
                $business,
                $name,
                $role->getKey()
            );
            $role->description = $description;

            $role->save();

            return $role->fresh();
        });
    }

    /**
     * Replace the permissions assigned to a custom role.
     *
     * The actor must possess every permission being assigned.
     *
     * @param array<int, string> $permissionCodes
     */
    public function assignPermissions(
        User $actor,
        Business $business,
        int $roleId,
        array $permissionCodes
    ): Role {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $roleId,
            $permissionCodes
        ): Role {
            $this->lockBusiness($connection, $business);

            $actorPermissions = $this->authorize(
                $connection,
                $actor,
                $business,
                'roles.assign_permissions'
            );

            $role = $this->findRole(
                $connection,
                $business,
                $roleId,
                true
            );

            $this->assertCustomRole($role);

            $permissionCodes = array_values(
                array_unique($permissionCodes)
            );

            // Resolve every requested permission from the global catalogue.
            $permissions = Permission::on($connection->getName())
                ->whereIn('code', $permissionCodes)
                ->get(['id', 'code']);

            if ($permissions->count() !== count($permissionCodes)) {
                throw ValidationException::withMessages([
                    'permissions' => 'One or more selected permissions do not exist.',
                ]);
            }

            // Prevent an actor from granting permissions they do not have.
            $excessPermissions = array_diff(
                $permissionCodes,
                $actorPermissions
            );

            if ($excessPermissions !== []) {
                throw new AuthorizationException(
                    'You cannot assign permissions you do not possess.'
                );
            }

            $permissionIds = $permissions
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            // Replace the permission set atomically.
            // An empty array removes all permissions from this custom role.
            $role->permissions()->syncWithPivotValues(
                $permissionIds,
                ['business_id' => $business->getKey()]
            );

            return $role->fresh()
                ->load('permissions:id,code,name,module');
        });
    }

    /**
     * Delete an unused custom role.
     *
     * Membership and invitation history must not reference the role.
     */
    public function deleteRole(
        User $actor,
        Business $business,
        int $roleId
    ): void {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $roleId
        ): void {
            $this->lockBusiness($connection, $business);

            $this->authorize(
                $connection,
                $actor,
                $business,
                'roles.delete'
            );

            $role = $this->findRole(
                $connection,
                $business,
                $roleId,
                true
            );

            $this->assertCustomRole($role);

            $hasMemberships = $connection->table('business_user')
                ->where('business_id', $business->getKey())
                ->where('role_id', $role->getKey())
                ->exists();

            if ($hasMemberships) {
                throw ValidationException::withMessages([
                    'role' => 'This role is assigned to one or more staff members and cannot be deleted.',
                ]);
            }

            // Preserve invitation history, including accepted, expired
            // and revoked invitations.
            $hasInvitations = $connection->table('business_invitations')
                ->where('business_id', $business->getKey())
                ->where('role_id', $role->getKey())
                ->exists();

            if ($hasInvitations) {
                throw ValidationException::withMessages([
                    'role' => 'This role is referenced by invitation records and cannot be deleted.',
                ]);
            }

            $role->delete();
        });
    }

    /**
     * Require an active business membership and a specific permission.
     *
     * @return array<int, string> Actor's permission codes.
     */
    private function authorize(
        Connection $connection,
        User $actor,
        Business $business,
        string $requiredPermission
    ): array {
        $membership = $connection->table('business_user')
            ->where('business_id', $business->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            throw new AuthorizationException(
                'You are not an active member of this business.'
            );
        }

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
            ->where(
                'role_permissions.role_id',
                $membership->role_id
            )
            ->pluck('permissions.code')
            ->all();

        if (! in_array($requiredPermission, $permissions, true)) {
            throw new AuthorizationException(
                'You do not have permission to perform this role management action.'
            );
        }

        return $permissions;
    }

    /**
     * Lock the business row before changing its roles.
     */
    private function lockBusiness(
        Connection $connection,
        Business $business
    ): Business {
        $record = Business::on($connection->getName())
            ->whereKey($business->getKey())
            ->lockForUpdate()
            ->first();

        if (! $record) {
            throw (new ModelNotFoundException())
                ->setModel(Business::class);
        }

        return $record;
    }

    /**
     * Retrieve a role belonging to the specified business.
     */
    private function findRole(
        Connection $connection,
        Business $business,
        int $roleId,
        bool $lock = false
    ): Role {
        $query = Role::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->whereKey($roleId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $role = $query->first();

        if (! $role) {
            throw (new ModelNotFoundException())
                ->setModel(Role::class);
        }

        return $role;
    }

    /**
     * Protect system and default roles from ordinary custom-role operations.
     */
    private function assertCustomRole(Role $role): void
    {
        if ($role->is_system || $role->is_default) {
            throw new AuthorizationException(
                'System and default roles cannot be modified through custom role management.'
            );
        }
    }

    /**
     * Generate a unique slug within the selected business.
     */
    private function generateUniqueSlug(
        Connection $connection,
        Business $business,
        string $name,
        ?int $ignoreRoleId = null
    ): string {
        $baseSlug = Str::slug($name) ?: 'custom-role';

        $slug = $baseSlug;
        $suffix = 2;

        while (true) {
            $query = $connection->table('roles')
                ->where('business_id', $business->getKey())
                ->where('slug', $slug);

            if ($ignoreRoleId !== null) {
                $query->where('id', '!=', $ignoreRoleId);
            }

            if (! $query->exists()) {
                return $slug;
            }

            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }
    }

    /**
     * Ensure the selected business exists.
     */
    private function findBusiness(
        Connection $connection,
        Business $business
    ): Business {
        $record = Business::on($connection->getName())
            ->whereKey($business->getKey())
            ->first();

        if (! $record) {
            throw (new ModelNotFoundException())
                ->setModel(Business::class);
        }

        return $record;
    }
}