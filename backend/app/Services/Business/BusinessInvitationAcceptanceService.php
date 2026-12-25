<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BusinessInvitationAcceptanceService
{
    /**
     * Accept an invitation and create the user's business membership.
     *
     * Only the verified email address associated with the invitation
     * may accept it.
     */
    public function accept(
        User $user,
        string $plainToken
    ): BusinessInvitation {
        if ($user->email_verified_at === null) {
            throw new AuthorizationException(
                'You must verify your email address before accepting an invitation.'
            );
        }

        if (! preg_match('/^[a-f0-9]{64}$/i', $plainToken)) {
            $this->notFound();
        }

        $connection = DB::connection($user->getConnectionName());

        $tokenHash = hash('sha256', $plainToken);

        $result = $connection->transaction(function () use (
            $connection,
            $user,
            $tokenHash
        ): array {
            // Initial lookup obtains the business ID. The final record
            // is reloaded and locked below before any state changes.
            $initialInvitation = BusinessInvitation::on(
                $connection->getName()
            )
                ->where('token_hash', $tokenHash)
                ->first();

            if (! $initialInvitation) {
                $this->notFound();
            }

            // Keep the lock order consistent with invitation revocation:
            // business first, invitation second.
            $business = Business::on($connection->getName())
                ->whereKey($initialInvitation->business_id)
                ->lockForUpdate()
                ->first();

            if (! $business) {
                $this->notFound();
            }

            $invitation = BusinessInvitation::on(
                $connection->getName()
            )
                ->whereKey($initialInvitation->getKey())
                ->where('business_id', $business->getKey())
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $invitation || ! $invitation->isPending()) {
                $this->notFound();
            }

            // Check email ownership before changing invitation state.
            if (
                mb_strtolower(trim($user->email))
                !== mb_strtolower(trim($invitation->email))
            ) {
                throw new AuthorizationException(
                    'This invitation was issued to a different email address.'
                );
            }

            // Persist expiry status rather than deleting old invitations.
            if ($invitation->isExpired()) {
                $invitation->status =
                    BusinessInvitation::STATUS_EXPIRED;

                $invitation->save();

                return [
                    'expired' => true,
                    'invitation' => null,
                ];
            }

            // Reconfirm that the role still belongs to this business.
            $role = Role::on($connection->getName())
                ->where('business_id', $business->getKey())
                ->whereKey($invitation->role_id)
                ->lockForUpdate()
                ->first();

            if (! $role) {
                $this->notFound();
            }

            // Revalidate the inviter's current authority.
            // A deleted or removed inviter cannot authorize acceptance.
            $inviter = $invitation->invited_by
                ? User::on($connection->getName())
                    ->whereKey($invitation->invited_by)
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $inviter) {
                throw new AuthorizationException(
                    'The person who issued this invitation is no longer eligible to authorize it.'
                );
            }

            $this->assertInviterCanStillGrantRole(
                $connection,
                $business,
                $inviter,
                $role
            );

            // Never overwrite an existing membership, including a
            // suspended membership. Reactivation is a separate workflow.
            $existingMembership = $connection->table('business_user')
                ->where('business_id', $business->getKey())
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($existingMembership) {
                throw ValidationException::withMessages([
                    'invitation' => 'You already have a membership in this business.',
                ]);
            }

            $now = now();

            // Create the membership and invitation acceptance atomically.
            $connection->table('business_user')->insert([
                'business_id' => $business->getKey(),
                'user_id' => $user->getKey(),
                'role_id' => $role->getKey(),
                'status' => 'active',
                'invited_by' => $inviter->getKey(),
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $invitation->status =
                BusinessInvitation::STATUS_ACCEPTED;

            $invitation->accepted_by = $user->getKey();
            $invitation->accepted_at = $now;

            $invitation->save();

            return [
                'expired' => false,
                'invitation' => $invitation,
            ];
        });

        if ($result['expired']) {
            $this->notFound();
        }

        return $result['invitation'];
    }

    /**
     * Ensure the inviter still has permission to invite staff and
     * grant every permission assigned to the invitation's role.
     */
    private function assertInviterCanStillGrantRole(
        Connection $connection,
        Business $business,
        User $inviter,
        Role $targetRole
    ): void {
        $membership = $connection->table('business_user')
            ->where('business_id', $business->getKey())
            ->where('user_id', $inviter->getKey())
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        if (! $membership) {
            throw new AuthorizationException(
                'The person who issued this invitation is no longer an active business member.'
            );
        }

        $inviterPermissions = $connection->table('role_permissions')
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

        if (! in_array('staff.invite', $inviterPermissions, true)) {
            throw new AuthorizationException(
                'The person who issued this invitation no longer has permission to invite staff.'
            );
        }

        $targetPermissions = $connection->table('role_permissions')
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
                $targetRole->getKey()
            )
            ->pluck('permissions.code')
            ->all();

        $excessPermissions = array_diff(
            $targetPermissions,
            $inviterPermissions
        );

        if ($excessPermissions !== []) {
            throw new AuthorizationException(
                'The person who issued this invitation can no longer grant all permissions assigned to this role.'
            );
        }
    }

    /**
     * Return a generic not-found response for invalid invitations.
     */
    private function notFound(): never
    {
        throw (new ModelNotFoundException())
            ->setModel(BusinessInvitation::class);
    }
}