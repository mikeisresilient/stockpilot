<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessInvitationService
{
    private const EXPIRY_HOURS = 72;

    /**
     * List invitations for a business without exposing invitation tokens.
     */
    public function listForBusiness(
        User $actor,
        Business $business,
        int $perPage = 20,
        ?string $status = null
    ): LengthAwarePaginator {
        $connection = DB::connection($business->getConnectionName());

        $this->authorizeInviter($connection, $actor, $business);

        $perPage = max(1, min($perPage, 100));

        // Normalize pending invitations whose expiry has passed.
        $connection->table('business_invitations')
            ->where('business_id', $business->getKey())
            ->where('status', BusinessInvitation::STATUS_PENDING)
            ->where('expires_at', '<=', now())
            ->update([
                'status' => BusinessInvitation::STATUS_EXPIRED,
                'updated_at' => now(),
            ]);

        $query = BusinessInvitation::on($connection->getName())
            ->where('business_id', $business->getKey())
            ->with([
                'role:id,name,slug',
                'inviter:id,name,email',
            ]);

        if ($status !== null) {
            $query->where('status', $status);
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
    /**
     * Create a business invitation.
     *
     * The raw token is returned once so the caller can deliver it
     * through a notification. Only its SHA-256 hash is persisted.
     *
     * @return array{
     *     invitation: BusinessInvitation,
     *     plain_token: string
     * }
     */
    public function invite(
        User $inviter,
        Business $business,
        string $email,
        int $roleId
    ): array {
        $email = Str::lower(trim($email));

        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $inviter,
            $business,
            $email,
            $roleId
        ): array {
            // Serialize invitation changes within this business.
            $lockedBusiness = Business::on($connection->getName())
                ->whereKey($business->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $inviterPermissions = $this->authorizeInviter(
                $connection,
                $inviter,
                $lockedBusiness
            );

            // The selected role must belong to this business.
            $role = $lockedBusiness->roles()
                ->whereKey($roleId)
                ->first();

            if (! $role) {
                throw ValidationException::withMessages([
                    'role_id' => 'The selected role does not belong to this business.',
                ]);
            }

            // Never allow an inviter to grant permissions they do not have.
            $targetPermissions = $connection->table('role_permissions')
                ->join(
                    'permissions',
                    'permissions.id',
                    '=',
                    'role_permissions.permission_id'
                )
                ->where(
                    'role_permissions.business_id',
                    $lockedBusiness->getKey()
                )
                ->where('role_permissions.role_id', $role->getKey())
                ->pluck('permissions.code')
                ->all();

            $excessPermissions = array_diff(
                $targetPermissions,
                $inviterPermissions
            );

            if ($excessPermissions !== []) {
                throw new AuthorizationException(
                    'You cannot assign a role with permissions you do not possess.'
                );
            }

            // Reject invitations for people who are already active members.
            $alreadyMember = $connection->table('business_user')
                ->join(
                    'users',
                    'users.id',
                    '=',
                    'business_user.user_id'
                )
                ->where(
                    'business_user.business_id',
                    $lockedBusiness->getKey()
                )
                ->whereRaw('LOWER(users.email) = ?', [$email])
                ->exists();

            if ($alreadyMember) {
                throw ValidationException::withMessages([
                    'email' => 'This person already has a membership in this business.',
                ]);
            }

            $now = now();

            // Mark previous expired invitations before creating a new one.
            $connection->table('business_invitations')
                ->where(
                    'business_id',
                    $lockedBusiness->getKey()
                )
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('status', BusinessInvitation::STATUS_PENDING)
                ->where('expires_at', '<=', $now)
                ->update([
                    'status' => BusinessInvitation::STATUS_EXPIRED,
                    'updated_at' => $now,
                ]);

            // Only one unexpired pending invitation per email and business.
            $existingInvitation = BusinessInvitation::on(
                $connection->getName()
            )
                ->where('business_id', $lockedBusiness->getKey())
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('status', BusinessInvitation::STATUS_PENDING)
                ->where('expires_at', '>', $now)
                ->exists();

            if ($existingInvitation) {
                throw ValidationException::withMessages([
                    'email' => 'An active invitation already exists for this email address.',
                ]);
            }

            // Generate a cryptographically secure 256-bit token.
            $plainToken = bin2hex(random_bytes(32));

            // Store only the SHA-256 hash.
            $tokenHash = hash('sha256', $plainToken);

            $invitation = new BusinessInvitation();

            $invitation->setConnection($connection->getName());

            $invitation->business_id = $lockedBusiness->getKey();
            $invitation->role_id = $role->getKey();
            $invitation->invited_by = $inviter->getKey();
            $invitation->email = $email;
            $invitation->token_hash = $tokenHash;
            $invitation->status = BusinessInvitation::STATUS_PENDING;
            $invitation->expires_at = $now->copy()->addHours(
                self::EXPIRY_HOURS
            );

            $invitation->save();

            return [
                'invitation' => $invitation,
                'plain_token' => $plainToken,
            ];
        });
    }

    /**
     * Revoke a pending business invitation.
     */
    public function revoke(
        User $actor,
        Business $business,
        int $invitationId
    ): BusinessInvitation {
        $connection = DB::connection(
            $business->getConnectionName()
        );

        return $connection->transaction(function () use (
            $connection,
            $actor,
            $business,
            $invitationId
        ): BusinessInvitation {
            $lockedBusiness = Business::on($connection->getName())
                ->whereKey($business->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeInviter(
                $connection,
                $actor,
                $lockedBusiness
            );

            // Restrict lookup to this business to prevent cross-tenant access.
            $invitation = BusinessInvitation::on(
                $connection->getName()
            )
                ->where('business_id', $lockedBusiness->getKey())
                ->whereKey($invitationId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $invitation->isPending()) {
                throw ValidationException::withMessages([
                    'invitation' => 'Only pending invitations can be revoked.',
                ]);
            }

            if ($invitation->isExpired()) {
                $invitation->status = BusinessInvitation::STATUS_EXPIRED;
            } else {
                $invitation->status = BusinessInvitation::STATUS_REVOKED;
                $invitation->revoked_at = now();
            }

            $invitation->save();

            return $invitation;
        });
    }

    /**
     * Retrieve a valid invitation using its original raw token.
     *
     * The raw token is never stored in the database.
     */
    public function findValidByToken(
        string $plainToken
    ): BusinessInvitation {
        if (! preg_match('/^[a-f0-9]{64}$/i', $plainToken)) {
            throw (new ModelNotFoundException())
                ->setModel(BusinessInvitation::class);
        }

        $tokenHash = hash('sha256', $plainToken);

        $invitation = BusinessInvitation::query()
            ->pending()
            ->unexpired()
            ->where('token_hash', $tokenHash)
            ->first();

        if (! $invitation) {
            throw (new ModelNotFoundException())
                ->setModel(BusinessInvitation::class);
        }

        return $invitation;
    }

    /**
     * Ensure the actor is an active member with staff.invite permission.
     *
     * @return array<int, string>
     */
    private function authorizeInviter(
        Connection $connection,
        User $actor,
        Business $business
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
            ->where('role_permissions.role_id', $membership->role_id)
            ->pluck('permissions.code')
            ->all();

        if (! in_array('staff.invite', $permissions, true)) {
            throw new AuthorizationException(
                'You do not have permission to invite staff.'
            );
        }

        return $permissions;
    }
}