<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use stdClass;

class BusinessMembershipService
{
    /**
     * List staff belonging to a business.
     */
    public function listMembers(
        User $actor,
        Business $business,
        int $perPage = 20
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
            'staff.view'
        );

        $perPage = max(1, min($perPage, 100));

        return $connection->table('business_user')
            ->join(
                'users',
                'users.id',
                '=',
                'business_user.user_id'
            )
            ->join(
                'roles',
                function ($join) {
                    $join->on(
                        'roles.id',
                        '=',
                        'business_user.role_id'
                    )->on(
                        'roles.business_id',
                        '=',
                        'business_user.business_id'
                    );
                }
            )
            ->where(
                'business_user.business_id',
                $business->getKey()
            )
            ->select([
                'users.id as user_id',
                'users.name',
                'users.email',
                'business_user.status',
                'business_user.joined_at',
                'roles.id as role_id',
                'roles.name as role_name',
                'roles.slug as role_slug',
            ])
            ->orderBy('users.name')
            ->paginate($perPage);
    }

    /**
     * Change a staff member's business-specific role.
     */
    public function changeRole(
        User $actor,
        Business $business,
        int $userId,
        int $roleId
    ): stdClass {
        return $this->executeMembershipChange(
            $actor,
            $business,
            $userId,
            'staff.change_role',
            function (
                Connection $connection,
                stdClass $membership,
                array $actorPermissions
            ) use ($business, $roleId): stdClass {
                $targetRole = Role::on($connection->getName())
                    ->where('business_id', $business->getKey())
                    ->whereKey($roleId)
                    ->lockForUpdate()
                    ->first();

                if (! $targetRole) {
                    throw ValidationException::withMessages([
                        'role_id' => 'The selected role does not belong to this business.',
                    ]);
                }

                if ($targetRole->slug === 'owner') {
                    throw new AuthorizationException(
                        'Owner privileges must be transferred through a dedicated ownership process.'
                    );
                }

                $targetPermissions = $this->permissionsForRole(
                    $connection,
                    $business,
                    $targetRole->getKey()
                );

                $excessPermissions = array_diff(
                    $targetPermissions,
                    $actorPermissions
                );

                if ($excessPermissions !== []) {
                    throw new AuthorizationException(
                        'You cannot assign a role with permissions you do not possess.'
                    );
                }

                $connection->table('business_user')
                    ->where('business_id', $business->getKey())
                    ->where('user_id', $membership->user_id)
                    ->update([
                        'role_id' => $targetRole->getKey(),
                        'updated_at' => now(),
                    ]);

                return $this->getMembership(
                    $connection,
                    $business,
                    $membership->user_id
                );
            }
        );
    }

    /**
     * Activate or suspend a staff membership.
     */
    public function changeStatus(
        User $actor,
        Business $business,
        int $userId,
        string $status
    ): stdClass {
        if (! in_array($status, ['active', 'suspended'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Status must be active or suspended.',
            ]);
        }

        return $this->executeMembershipChange(
            $actor,
            $business,
            $userId,
            'staff.change_status',
            function (
                Connection $connection,
                stdClass $membership
            ) use ($business, $status): stdClass {
                $connection->table('business_user')
                    ->where('business_id', $business->getKey())
                    ->where('user_id', $membership->user_id)
                    ->update([
                        'status' => $status,
                        'updated_at' => now(),
                    ]);

                return $this->getMembership(
                    $connection,
                    $business,
                    $membership->user_id
                );
            }
        );
    }

    /**
     * Remove a staff member from a business.
     */
    public function removeMember(
        User $actor,
        Business $business,
        int $userId
    ): void {
        $this->executeMembershipChange(
            $actor,
            $business,
            $userId,
            'staff.remove',
            function (
                Connection $connection,
                stdClass $membership
            ) use ($business): void {
                $connection->table('business_user')
                    ->where('business_id', $business->getKey())
                    ->where('user_id', $membership->user_id)
                    ->delete();
            }
        );
    }

    /**
     * Execute a protected membership change transactionally.
     */
    private function executeMembershipChange(
        User $actor,
        Business $business,
        int $targetUserId,
        string $requiredPermission,
        callable $operation
    ): mixed {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $targetUserId,
            $requiredPermission,
            $operation
        ): mixed {
            // Serialize membership changes for this business.
            $this->findBusiness(
                $connection,
                $business,
                true
            );

            $actorMembership = $this->findActorMembership(
                $connection,
                $actor,
                $business,
                true
            );

            $actorPermissions = $this->permissionsForRole(
                $connection,
                $business,
                $actorMembership->role_id
            );

            if (! in_array(
                $requiredPermission,
                $actorPermissions,
                true
            )) {
                throw new AuthorizationException(
                    'You do not have permission to perform this staff management action.'
                );
            }

            if ($actor->getKey() === $targetUserId) {
                throw new AuthorizationException(
                    'You cannot modify your own business membership.'
                );
            }

            // This lookup is always scoped to the selected business.
            $targetMembership = $connection->table('business_user')
                ->where('business_id', $business->getKey())
                ->where('user_id', $targetUserId)
                ->lockForUpdate()
                ->first();

            if (! $targetMembership) {
                $this->notFound();
            }

            // Protect Owner membership from ordinary staff operations.
            $targetRole = Role::on($connection->getName())
                ->where('business_id', $business->getKey())
                ->whereKey($targetMembership->role_id)
                ->first();

            if (! $targetRole) {
                $this->notFound();
            }

            if ($targetRole->slug === 'owner') {
                throw new AuthorizationException(
                    'Owner membership cannot be modified through ordinary staff management.'
                );
            }

            return $operation(
                $connection,
                $targetMembership,
                $actorPermissions
            );
        });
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
     * Ensure the actor has a particular permission.
     */
    private function requirePermission(
        Connection $connection,
        Business $business,
        int $roleId,
        string $permission
    ): void {
        $permissions = $this->permissionsForRole(
            $connection,
            $business,
            $roleId
        );

        if (! in_array($permission, $permissions, true)) {
            throw new AuthorizationException(
                'You do not have permission to perform this action.'
            );
        }
    }

    /**
     * Retrieve permission codes assigned to a business role.
     *
     * @return array<int, string>
     */
    private function permissionsForRole(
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
     * Retrieve a membership after updating it.
     */
    private function getMembership(
        Connection $connection,
        Business $business,
        int $userId
    ): stdClass {
        $membership = $connection->table('business_user')
            ->join(
                'roles',
                function ($join) {
                    $join->on(
                        'roles.id',
                        '=',
                        'business_user.role_id'
                    )->on(
                        'roles.business_id',
                        '=',
                        'business_user.business_id'
                    );
                }
            )
            ->where('business_user.business_id', $business->getKey())
            ->where('business_user.user_id', $userId)
            ->select([
                'business_user.business_id',
                'business_user.user_id',
                'business_user.role_id',
                'business_user.status',
                'roles.name as role_name',
                'roles.slug as role_slug',
            ])
            ->first();

        if (! $membership) {
            $this->notFound();
        }

        return $membership;
    }

    /**
     * Avoid revealing whether a foreign business membership exists.
     */
    private function notFound(): never
    {
        throw (new ModelNotFoundException())
            ->setModel(Business::class);
    }
}