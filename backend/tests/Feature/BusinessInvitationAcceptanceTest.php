<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\BusinessInvitationAcceptanceService;
use App\Services\Business\BusinessInvitationService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BusinessInvitationAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_verified_invitee_can_accept_invitation_and_become_a_member(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $result = $this->createInvitation(
            $business,
            $owner,
            $roles['cashier'],
            'employee@example.com'
        );

        $invitee = $this->verifiedUser('employee@example.com');

        $accepted = app(BusinessInvitationAcceptanceService::class)
            ->accept($invitee, $result['plain_token']);

        $this->assertSame(
            BusinessInvitation::STATUS_ACCEPTED,
            $accepted->status
        );

        $this->assertSame(
            $invitee->id,
            $accepted->accepted_by
        );

        $this->assertNotNull($accepted->accepted_at);

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $invitee->id,
            'role_id' => $roles['cashier']->id,
            'status' => 'active',
            'invited_by' => $owner->id,
        ]);

        $this->assertDatabaseHas('business_invitations', [
            'id' => $accepted->id,
            'status' => BusinessInvitation::STATUS_ACCEPTED,
            'accepted_by' => $invitee->id,
        ]);
    }

    public function test_unverified_user_cannot_accept_invitation(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $result = $this->createInvitation(
            $business,
            $owner,
            $roles['cashier'],
            'unverified@example.com'
        );

        $invitee = $this->verifiedUser('unverified@example.com');

        $invitee->forceFill([
            'email_verified_at' => null,
        ])->save();

        try {
            app(BusinessInvitationAcceptanceService::class)
                ->accept($invitee, $result['plain_token']);

            $this->fail('An unverified user accepted an invitation.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseHas('business_invitations', [
            'id' => $result['invitation']->id,
            'status' => BusinessInvitation::STATUS_PENDING,
        ]);

        $this->assertDatabaseMissing('business_user', [
            'business_id' => $business->id,
            'user_id' => $invitee->id,
        ]);
    }

    public function test_user_with_different_email_cannot_accept_invitation(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $result = $this->createInvitation(
            $business,
            $owner,
            $roles['cashier'],
            'invited@example.com'
        );

        $invitee = $this->verifiedUser('different@example.com');

        try {
            app(BusinessInvitationAcceptanceService::class)
                ->accept($invitee, $result['plain_token']);

            $this->fail('A different email address accepted the invitation.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseHas('business_invitations', [
            'id' => $result['invitation']->id,
            'status' => BusinessInvitation::STATUS_PENDING,
        ]);
    }

    public function test_expired_invitation_is_marked_expired_and_rejected(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $result = $this->createInvitation(
            $business,
            $owner,
            $roles['cashier'],
            'expired@example.com'
        );

        $invitee = $this->verifiedUser('expired@example.com');

        $this->travel(73)->hours();

        try {
            app(BusinessInvitationAcceptanceService::class)
                ->accept($invitee, $result['plain_token']);

            $this->fail('An expired invitation was accepted.');
        } catch (ModelNotFoundException) {
            // Expected.
        }

        $this->assertDatabaseHas('business_invitations', [
            'id' => $result['invitation']->id,
            'status' => BusinessInvitation::STATUS_EXPIRED,
        ]);

        $this->assertDatabaseMissing('business_user', [
            'business_id' => $business->id,
            'user_id' => $invitee->id,
        ]);
    }

    public function test_revoked_invitation_cannot_be_accepted(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $invitationService = app(BusinessInvitationService::class);

        $result = $this->createInvitation(
            $business,
            $owner,
            $roles['cashier'],
            'revoked@example.com'
        );

        $invitationService->revoke(
            $owner,
            $business,
            $result['invitation']->id
        );

        $invitee = $this->verifiedUser('revoked@example.com');

        try {
            app(BusinessInvitationAcceptanceService::class)
                ->accept($invitee, $result['plain_token']);

            $this->fail('A revoked invitation was accepted.');
        } catch (ModelNotFoundException) {
            // Expected.
        }

        $this->assertDatabaseHas('business_invitations', [
            'id' => $result['invitation']->id,
            'status' => BusinessInvitation::STATUS_REVOKED,
        ]);
    }

    public function test_acceptance_fails_if_inviter_loses_staff_invite_permission(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $result = $this->createInvitation(
            $business,
            $owner,
            $roles['cashier'],
            'staff@example.com'
        );

        $staffInvitePermission = Permission::where(
            'code',
            'staff.invite'
        )->firstOrFail();

        $roles['owner']->permissions()->detach(
            $staffInvitePermission->id
        );

        $invitee = $this->verifiedUser('staff@example.com');

        try {
            app(BusinessInvitationAcceptanceService::class)
                ->accept($invitee, $result['plain_token']);

            $this->fail('Invitation was accepted after inviter lost permission.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseCount('business_user', 1);
    }

    public function test_acceptance_fails_if_role_permissions_exceed_inviters_current_permissions(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        // The Admin can initially invite someone into the Cashier role.
        $admin = User::factory()->create();

        $business->users()->attach($admin->id, [
            'role_id' => $roles['admin']->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $result = $this->createInvitation(
            $business,
            $admin,
            $roles['cashier'],
            'cashier@example.com'
        );

        // Simulate a permission change after invitation creation.
        $businessDeletePermission = Permission::where(
            'code',
            'business.delete'
        )->firstOrFail();

        $roles['cashier']->permissions()->attach(
            $businessDeletePermission->id,
            ['business_id' => $business->id]
        );

        $invitee = $this->verifiedUser('cashier@example.com');

        try {
            app(BusinessInvitationAcceptanceService::class)
                ->accept($invitee, $result['plain_token']);

            $this->fail('The inviter granted a permission they no longer possess.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseCount('business_user', 2);
    }

    public function test_existing_suspended_membership_is_not_overwritten(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $result = $this->createInvitation(
            $business,
            $owner,
            $roles['cashier'],
            'returning@example.com'
        );

        $invitee = $this->verifiedUser('returning@example.com');

        $business->users()->attach($invitee->id, [
            'role_id' => $roles['manager']->id,
            'status' => 'suspended',
            'joined_at' => now(),
        ]);

        try {
            app(BusinessInvitationAcceptanceService::class)
                ->accept($invitee, $result['plain_token']);

            $this->fail('An existing suspended membership was overwritten.');
        } catch (ValidationException) {
            // Expected.
        }

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $invitee->id,
            'role_id' => $roles['manager']->id,
            'status' => 'suspended',
        ]);

        $this->assertDatabaseHas('business_invitations', [
            'id' => $result['invitation']->id,
            'status' => BusinessInvitation::STATUS_PENDING,
        ]);
    }

    public function test_accepted_invitation_token_cannot_be_reused(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $result = $this->createInvitation(
            $business,
            $owner,
            $roles['cashier'],
            'once@example.com'
        );

        $invitee = $this->verifiedUser('once@example.com');

        $service = app(BusinessInvitationAcceptanceService::class);

        $service->accept($invitee, $result['plain_token']);

        try {
            $service->accept($invitee, $result['plain_token']);

            $this->fail('An accepted invitation token was reused.');
        } catch (ModelNotFoundException) {
            // Expected.
        }

        $this->assertDatabaseCount('business_user', 2);
    }

    /**
     * Create a business, provision its roles and attach its Owner.
     *
     * @return array{0: Business, 1: User, 2: array<string, Role>}
     */
    private function createBusiness(
        string $slug = 'test-business'
    ): array {
        $owner = User::factory()->create();

        $business = $owner->createdBusinesses()->create([
            'name' => 'Store ' . $slug,
            'slug' => $slug,
            'industry' => 'retail',
            'currency' => 'NGN',
            'timezone' => 'Africa/Lagos',
            'status' => 'active',
            'settings' => [],
        ]);

        $roles = app(DefaultRoleProvisioner::class)
            ->provisionFor($business);

        $business->users()->attach($owner->id, [
            'role_id' => $roles['owner']->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return [$business, $owner, $roles];
    }

    private function createInvitation(
        Business $business,
        User $inviter,
        Role $role,
        string $email
    ): array {
        return app(BusinessInvitationService::class)->invite(
            $inviter,
            $business,
            $email,
            $role->id
        );
    }

    private function verifiedUser(string $email): User
    {
        $user = User::factory()->create([
            'email' => $email,
        ]);

        $user->forceFill([
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }
}