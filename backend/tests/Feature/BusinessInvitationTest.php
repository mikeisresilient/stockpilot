<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\User;
use App\Services\Business\BusinessInvitationService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;

class BusinessInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_it_creates_an_invitation_with_a_hashed_token(): void
    {
        [$business, $owner] = $this->createBusiness();

        $roles = $business->roles()->get()->keyBy('slug');

        $result = app(BusinessInvitationService::class)->invite(
            $owner,
            $business,
            'employee@example.com',
            $roles['cashier']->id
        );

        $invitation = $result['invitation'];
        $plainToken = $result['plain_token'];

        $this->assertSame(64, strlen($plainToken));

        $this->assertSame(
            hash('sha256', $plainToken),
            $invitation->token_hash
        );

        $this->assertNotSame(
            $plainToken,
            $invitation->token_hash
        );

        $this->assertSame(
            BusinessInvitation::STATUS_PENDING,
            $invitation->status
        );

        $this->assertEquals(
            now()->addHours(72)->timestamp,
            $invitation->expires_at->timestamp
        );

        $this->assertArrayNotHasKey(
            'token_hash',
            $invitation->toArray()
        );

        $this->assertSame(
            $invitation->id,
            app(BusinessInvitationService::class)
                ->findValidByToken($plainToken)
                ->id
        );

        $this->assertDatabaseHas('business_invitations', [
            'business_id' => $business->id,
            'email' => 'employee@example.com',
            'token_hash' => hash('sha256', $plainToken),
            'status' => BusinessInvitation::STATUS_PENDING,
        ]);
    }

    public function test_it_rejects_duplicate_pending_invitations(): void
    {
        [$business, $owner] = $this->createBusiness();

        $roles = $business->roles()->get()->keyBy('slug');

        $service = app(BusinessInvitationService::class);

        $service->invite(
            $owner,
            $business,
            'employee@example.com',
            $roles['cashier']->id
        );

        try {
            $service->invite(
                $owner,
                $business,
                'EMPLOYEE@example.com',
                $roles['manager']->id
            );

            $this->fail('A duplicate invitation was accepted.');
        } catch (ValidationException) {
            // Expected.
        }

        $this->assertDatabaseCount('business_invitations', 1);
    }

    public function test_cashier_cannot_invite_staff(): void
    {
        [$business] = $this->createBusiness();

        $roles = $business->roles()->get()->keyBy('slug');

        $cashier = User::factory()->create();

        $business->users()->attach($cashier->id, [
            'role_id' => $roles['cashier']->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        try {
            app(BusinessInvitationService::class)->invite(
                $cashier,
                $business,
                'newstaff@example.com',
                $roles['manager']->id
            );

            $this->fail('A cashier was allowed to invite staff.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseCount('business_invitations', 0);
    }

    public function test_admin_cannot_assign_owner_permissions(): void
    {
        [$business] = $this->createBusiness();

        $roles = $business->roles()->get()->keyBy('slug');

        $admin = User::factory()->create();

        $business->users()->attach($admin->id, [
            'role_id' => $roles['admin']->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        try {
            app(BusinessInvitationService::class)->invite(
                $admin,
                $business,
                'newowner@example.com',
                $roles['owner']->id
            );

            $this->fail('Admin was allowed to assign Owner permissions.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseCount('business_invitations', 0);
    }

    public function test_business_cannot_assign_another_business_role(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo] = $this->createBusiness(
            'business-two'
        );

        $foreignRole = $businessTwo->roles()
            ->where('slug', 'cashier')
            ->firstOrFail();

        try {
            app(BusinessInvitationService::class)->invite(
                $ownerOne,
                $businessOne,
                'employee@example.com',
                $foreignRole->id
            );

            $this->fail('Cross-business role assignment was accepted.');
        } catch (ValidationException) {
            // Expected.
        }

        $this->assertDatabaseCount('business_invitations', 0);
    }

    public function test_pending_invitation_can_be_revoked(): void
    {
        [$business, $owner] = $this->createBusiness();

        $cashier = $business->roles()
            ->where('slug', 'cashier')
            ->firstOrFail();

        $service = app(BusinessInvitationService::class);

        $result = $service->invite(
            $owner,
            $business,
            'employee@example.com',
            $cashier->id
        );

        $revoked = $service->revoke(
            $owner,
            $business,
            $result['invitation']->id
        );

        $this->assertSame(
            BusinessInvitation::STATUS_REVOKED,
            $revoked->status
        );

        $this->assertNotNull($revoked->revoked_at);

        $this->expectException(ModelNotFoundException::class);

        $service->findValidByToken($result['plain_token']);
    }

    public function test_expired_invitation_cannot_be_retrieved(): void
    {
        [$business, $owner] = $this->createBusiness();

        $cashier = $business->roles()
            ->where('slug', 'cashier')
            ->firstOrFail();

        $service = app(BusinessInvitationService::class);

        $result = $service->invite(
            $owner,
            $business,
            'employee@example.com',
            $cashier->id
        );

        $this->travel(73)->hours();

        $this->assertTrue(
            $result['invitation']->fresh()->isExpired()
        );

        $this->expectException(ModelNotFoundException::class);

        $service->findValidByToken($result['plain_token']);
    }

    public function test_existing_members_cannot_receive_duplicate_invitations(): void
    {
        [$business, $owner] = $this->createBusiness();

        $cashier = $business->roles()
            ->where('slug', 'cashier')
            ->firstOrFail();

        $existingMember = User::factory()->create([
            'email' => 'employee@example.com',
        ]);

        // A suspended member must not receive another invitation.
        $business->users()->attach($existingMember->id, [
            'role_id' => $cashier->id,
            'status' => 'suspended',
            'joined_at' => now(),
        ]);

        try {
            app(BusinessInvitationService::class)->invite(
                $owner,
                $business,
                'employee@example.com',
                $cashier->id
            );

            $this->fail('An existing member received another invitation.');
        } catch (ValidationException) {
            // Expected.
        }

        $this->assertDatabaseCount('business_invitations', 0);
    }

    /**
     * Create a business, its default roles and an active Owner membership.
     *
     * @return array{0: Business, 1: User}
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

        return [$business, $owner];
    }
}