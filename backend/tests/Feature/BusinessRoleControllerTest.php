<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessRoleControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_business_roles_and_permissions_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->getJson("/api/businesses/{$business->id}/roles")
            ->assertOk()
            ->assertJsonCount(5, 'data');

        $this->getJson("/api/businesses/{$business->id}/permissions")
            ->assertOk()
            ->assertJsonCount(47, 'data');
    }

    public function test_owner_can_create_a_custom_role_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $response = $this->postJson(
            "/api/businesses/{$business->id}/roles",
            [
                'name' => 'Sales Supervisor',
                'description' => 'Supervises daily sales activities.',
            ]
        );

        $response->assertCreated()
            ->assertJsonPath('message', 'Role created successfully.')
            ->assertJsonPath('data.name', 'Sales Supervisor')
            ->assertJsonPath('data.slug', 'sales-supervisor')
            ->assertJsonPath('data.is_default', false)
            ->assertJsonPath('data.is_system', false);

        $this->assertDatabaseHas('roles', [
            'business_id' => $business->id,
            'slug' => 'sales-supervisor',
        ]);
    }

    public function test_owner_can_update_a_custom_role_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $role = app(\App\Services\Business\BusinessRoleService::class)
            ->createRole(
                $owner,
                $business,
                'Sales Assistant',
                'Original description.'
            );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/roles/{$role->id}",
            [
                'name' => 'Senior Sales Assistant',
            ]
        )
            ->assertOk()
            ->assertJsonPath('message', 'Role updated successfully.')
            ->assertJsonPath('data.name', 'Senior Sales Assistant')
            ->assertJsonPath('data.slug', 'senior-sales-assistant')
            ->assertJsonPath('data.description', 'Original description.');
    }

    public function test_owner_can_replace_custom_role_permissions_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $role = app(\App\Services\Business\BusinessRoleService::class)
            ->createRole($owner, $business, 'Stock Supervisor');

        Sanctum::actingAs($owner);

        $url = "/api/businesses/{$business->id}/roles/{$role->id}/permissions";

        $this->putJson($url, [
            'permissions' => [
                'products.view',
                'inventory.view',
                'inventory.adjust',
            ],
        ])
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Role permissions updated successfully.'
            )
            ->assertJsonCount(3, 'data.permissions');

        $this->putJson($url, [
            'permissions' => ['products.view'],
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data.permissions');

        $this->assertDatabaseHas('role_permissions', [
            'business_id' => $business->id,
            'role_id' => $role->id,
            'permission_id' => Permission::where(
                'code',
                'products.view'
            )->firstOrFail()->id,
        ]);

        $this->assertDatabaseMissing('role_permissions', [
            'business_id' => $business->id,
            'role_id' => $role->id,
            'permission_id' => Permission::where(
                'code',
                'inventory.view'
            )->firstOrFail()->id,
        ]);
    }

    public function test_owner_can_delete_an_unused_custom_role_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $role = app(\App\Services\Business\BusinessRoleService::class)
            ->createRole($owner, $business, 'Temporary Role');

        Sanctum::actingAs($owner);

        $this->deleteJson(
            "/api/businesses/{$business->id}/roles/{$role->id}"
        )
            ->assertOk()
            ->assertJsonPath('message', 'Role deleted successfully.');

        $this->assertDatabaseMissing('roles', [
            'id' => $role->id,
            'business_id' => $business->id,
        ]);
    }

    public function test_unknown_permissions_are_rejected_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $role = app(\App\Services\Business\BusinessRoleService::class)
            ->createRole($owner, $business, 'Stock Supervisor');

        Sanctum::actingAs($owner);

        $this->putJson(
            "/api/businesses/{$business->id}/roles/{$role->id}/permissions",
            [
                'permissions' => [
                    'products.view',
                    'unknown.permission',
                ],
            ]
        )
            ->assertUnprocessable()
            ->assertInvalid('permissions');

        $this->assertDatabaseMissing('role_permissions', [
            'business_id' => $business->id,
            'role_id' => $role->id,
        ]);
    }

    public function test_admin_cannot_assign_permissions_they_do_not_possess_through_api(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $admin = User::factory()->create();

        $this->attachMember($business, $admin, $roles['admin']);

        $role = app(\App\Services\Business\BusinessRoleService::class)
            ->createRole($admin, $business, 'Restricted Role');

        Sanctum::actingAs($admin);

        $this->putJson(
            "/api/businesses/{$business->id}/roles/{$role->id}/permissions",
            [
                'permissions' => ['business.delete'],
            ]
        )->assertForbidden();

        $this->assertDatabaseMissing('role_permissions', [
            'business_id' => $business->id,
            'role_id' => $role->id,
        ]);
    }

    public function test_default_roles_cannot_be_updated_or_deleted_through_api(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/roles/{$roles['manager']->id}",
            [
                'name' => 'Modified Manager',
            ]
        )->assertForbidden();

        $this->deleteJson(
            "/api/businesses/{$business->id}/roles/{$roles['cashier']->id}"
        )->assertForbidden();
    }

    public function test_cashier_cannot_manage_business_roles_through_api(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember($business, $cashier, $roles['cashier']);

        Sanctum::actingAs($cashier);

        $this->getJson(
            "/api/businesses/{$business->id}/roles"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/roles",
            ['name' => 'Unauthorized Role']
        )->assertForbidden();
    }

    public function test_non_members_cannot_manage_business_roles_through_api(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson(
            "/api/businesses/{$business->id}/roles"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/roles",
            ['name' => 'Unauthorized Role']
        )->assertForbidden();
    }

    public function test_role_from_another_business_cannot_be_updated_through_api(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');

        [$businessTwo, , $rolesTwo] = $this->createBusiness('business-two');

        Sanctum::actingAs($ownerOne);

        $this->patchJson(
            "/api/businesses/{$businessOne->id}/roles/{$rolesTwo['manager']->id}",
            [
                'name' => 'Foreign Manager',
            ]
        )->assertNotFound();

        $this->assertDatabaseHas('roles', [
            'id' => $rolesTwo['manager']->id,
            'business_id' => $businessTwo->id,
            'name' => 'Manager',
        ]);
    }

    public function test_unauthenticated_users_cannot_manage_business_roles(): void
    {
        [$business] = $this->createBusiness();

        $baseUrl = "/api/businesses/{$business->id}";

        $this->getJson("{$baseUrl}/roles")
            ->assertUnauthorized();

        $this->getJson("{$baseUrl}/permissions")
            ->assertUnauthorized();

        $this->postJson("{$baseUrl}/roles", [
            'name' => 'Unauthorized Role',
        ])->assertUnauthorized();
    }

    public function test_invalid_role_and_permission_inputs_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/roles",
            ['name' => '']
        )
            ->assertUnprocessable()
            ->assertInvalid('name');

        $role = app(\App\Services\Business\BusinessRoleService::class)
            ->createRole($owner, $business, 'Stock Supervisor');

        $this->putJson(
            "/api/businesses/{$business->id}/roles/{$role->id}/permissions",
            [
                'permissions' => [
                    'products.view',
                    'products.view',
                ],
            ]
        )
            ->assertUnprocessable()
            ->assertInvalid('permissions.1');
    }

    public function test_role_assigned_to_staff_cannot_be_deleted_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $role = app(\App\Services\Business\BusinessRoleService::class)
            ->createRole($owner, $business, 'Sales Assistant');

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $role);

        Sanctum::actingAs($owner);

        $this->deleteJson(
            "/api/businesses/{$business->id}/roles/{$role->id}"
        )
            ->assertUnprocessable()
            ->assertInvalid('role');

        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'business_id' => $business->id,
        ]);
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