<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessMembershipControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_staff_with_pagination(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        // Add three employees, giving us four members in total.
        for ($i = 1; $i <= 3; $i++) {
            $staff = User::factory()->create();

            $this->attachMember(
                $business,
                $staff,
                $roles['cashier']
            );
        }

        Sanctum::actingAs($owner);

        $response = $this->getJson(
            "/api/businesses/{$business->id}/members?per_page=2"
        );

        $response->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(2, 'data');
    }

    public function test_owner_can_change_a_staff_members_role(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        Sanctum::actingAs($owner);

        $response = $this->patchJson(
            "/api/businesses/{$business->id}/members/{$staff->id}/role",
            [
                'role_id' => $roles['manager']->id,
            ]
        );

        $response->assertOk()
            ->assertJsonPath(
                'message',
                'Staff role updated successfully.'
            )
            ->assertJsonPath(
                'data.role_slug',
                'manager'
            );

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $staff->id,
            'role_id' => $roles['manager']->id,
        ]);
    }

    public function test_owner_can_suspend_and_reactivate_staff_through_api(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/members/{$staff->id}/status";

        $this->patchJson($baseUrl, [
            'status' => 'suspended',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $staff->id,
            'status' => 'suspended',
        ]);

        $this->patchJson($baseUrl, [
            'status' => 'active',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $staff->id,
            'status' => 'active',
        ]);
    }

    public function test_owner_can_remove_staff_through_api(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        Sanctum::actingAs($owner);

        $response = $this->deleteJson(
            "/api/businesses/{$business->id}/members/{$staff->id}"
        );

        $response->assertOk()
            ->assertJsonPath(
                'message',
                'Staff member removed successfully.'
            );

        $this->assertDatabaseMissing('business_user', [
            'business_id' => $business->id,
            'user_id' => $staff->id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $staff->id,
        ]);
    }

    public function test_unauthenticated_users_cannot_manage_business_members(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        $this->getJson(
            "/api/businesses/{$business->id}/members"
        )->assertUnauthorized();

        $this->patchJson(
            "/api/businesses/{$business->id}/members/{$staff->id}/status",
            ['status' => 'suspended']
        )->assertUnauthorized();

        $this->patchJson(
            "/api/businesses/{$business->id}/members/{$staff->id}/role",
            ['role_id' => $roles['manager']->id]
        )->assertUnauthorized();

        $this->deleteJson(
            "/api/businesses/{$business->id}/members/{$staff->id}"
        )->assertUnauthorized();
    }

    public function test_non_members_cannot_list_business_staff(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson(
            "/api/businesses/{$business->id}/members"
        )->assertForbidden();
    }

    public function test_business_member_cannot_modify_another_business_staff(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo, , $rolesTwo] = $this->createBusiness(
            'business-two'
        );

        $foreignStaff = User::factory()->create();

        $this->attachMember(
            $businessTwo,
            $foreignStaff,
            $rolesTwo['cashier']
        );

        Sanctum::actingAs($ownerOne);

        $this->patchJson(
            "/api/businesses/{$businessOne->id}/members/{$foreignStaff->id}/status",
            ['status' => 'suspended']
        )->assertNotFound();

        $this->assertDatabaseHas('business_user', [
            'business_id' => $businessTwo->id,
            'user_id' => $foreignStaff->id,
            'status' => 'active',
        ]);
    }

    public function test_staff_cannot_remove_or_suspend_owner_through_api(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $secondOwner = User::factory()->create();

        $this->attachMember(
            $business,
            $secondOwner,
            $roles['owner']
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/members/{$secondOwner->id}/status",
            ['status' => 'suspended']
        )->assertForbidden();

        $this->deleteJson(
            "/api/businesses/{$business->id}/members/{$secondOwner->id}"
        )->assertForbidden();

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $secondOwner->id,
            'status' => 'active',
        ]);
    }

    public function test_invalid_status_and_role_inputs_are_rejected(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/members/{$staff->id}/status",
            ['status' => 'deleted']
        )->assertUnprocessable()
         ->assertInvalid('status');

        $this->patchJson(
            "/api/businesses/{$business->id}/members/{$staff->id}/role",
            ['role_id' => 'invalid']
        )->assertUnprocessable()
         ->assertInvalid('role_id');
    }

    /**
     * Create a business with its default roles and an active Owner.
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

        $this->attachMember(
            $business,
            $owner,
            $roles['owner']
        );

        return [$business, $owner, $roles];
    }

    private function attachMember(
        Business $business,
        User $user,
        Role $role
    ): void {
        $business->users()->attach($user->id, [
            'role_id' => $role->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
    }
}