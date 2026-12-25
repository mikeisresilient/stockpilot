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

class EnsureBusinessPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_permission_in_one_business_does_not_grant_access_to_another(): void
    {
        [$businessOne, , $rolesOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo, , $rolesTwo] = $this->createBusiness(
            'business-two'
        );

        $employee = User::factory()->create();

        // The employee is a Manager in Business One.
        $this->attachMember(
            $businessOne,
            $employee,
            $rolesOne['manager']
        );

        // The same employee is a Cashier in Business Two.
        $this->attachMember(
            $businessTwo,
            $employee,
            $rolesTwo['cashier']
        );

        Sanctum::actingAs($employee);

        // Manager has staff.view.
        $this->getJson(
            "/api/businesses/{$businessOne->id}/members"
        )->assertOk();

        // Cashier does not have staff.view.
        $this->getJson(
            "/api/businesses/{$businessTwo->id}/members"
        )->assertForbidden();
    }

    public function test_suspended_membership_cannot_access_business_resources(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $employee = User::factory()->create();

        $this->attachMember(
            $business,
            $employee,
            $roles['manager'],
            'suspended'
        );

        Sanctum::actingAs($employee);

        $this->getJson(
            "/api/businesses/{$business->id}/members"
        )->assertForbidden();
    }

    public function test_cashier_cannot_access_staff_listing(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $employee = User::factory()->create();

        $this->attachMember(
            $business,
            $employee,
            $roles['cashier']
        );

        Sanctum::actingAs($employee);

        $this->getJson(
            "/api/businesses/{$business->id}/members"
        )->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_access_protected_business_route(): void
    {
        [$business] = $this->createBusiness();

        $this->getJson(
            "/api/businesses/{$business->id}/members"
        )->assertUnauthorized();
    }

    /**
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
        Role $role,
        string $status = 'active'
    ): void {
        $business->users()->attach($user->id, [
            'role_id' => $role->id,
            'status' => $status,
            'joined_at' => now(),
        ]);
    }
}