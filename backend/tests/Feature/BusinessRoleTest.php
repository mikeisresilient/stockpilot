<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\BusinessInvitationService;
use App\Services\Business\BusinessRoleService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_business_roles_and_permissions(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(BusinessRoleService::class);

        $roles = $service->listRoles($owner, $business);
        $permissions = $service->listPermissions($owner, $business);

        $this->assertCount(5, $roles);
        $this->assertCount(46, $permissions);
    }

    public function test_owner_can_create_a_custom_role(): void
    {
        [$business, $owner] = $this->createBusiness();

        $role = app(BusinessRoleService::class)->createRole(
            $owner,
            $business,
            'Sales Supervisor',
            'Supervises daily sales activities.'
        );

        $this->assertSame('Sales Supervisor', $role->name);
        $this->assertSame('sales-supervisor', $role->slug);
        $this->assertFalse($role->is_system);
        $this->assertFalse($role->is_default);

        $this->assertDatabaseHas('roles', [
            'business_id' => $business->id,
            'slug' => 'sales-supervisor',
        ]);
    }

    public function test_duplicate_role_names_receive_unique_slugs(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(BusinessRoleService::class);

        $first = $service->createRole(
            $owner,
            $business,
            'Sales Supervisor'
        );

        $second = $service->createRole(
            $owner,
            $business,
            'Sales Supervisor'
        );

        $this->assertSame('sales-supervisor', $first->slug);
        $this->assertSame('sales-supervisor-2', $second->slug);
    }

    public function test_owner_can_update_a_custom_role(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(BusinessRoleService::class);

        $role = $service->createRole(
            $owner,
            $business,
            'Sales Assistant'
        );

        $updated = $service->updateRole(
            $owner,
            $business,
            $role->id,
            'Senior Sales Assistant',
            'Handles senior sales responsibilities.'
        );

        $this->assertSame(
            'Senior Sales Assistant',
            $updated->name
        );

        $this->assertSame(
            'senior-sales-assistant',
            $updated->slug
        );

        $this->assertSame(
            'Handles senior sales responsibilities.',
            $updated->description
        );
    }

    public function test_owner_can_assign_and_replace_custom_role_permissions(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(BusinessRoleService::class);

        $role = $service->createRole(
            $owner,
            $business,
            'Stock Supervisor'
        );

        $updated = $service->assignPermissions(
            $owner,
            $business,
            $role->id,
            [
                'products.view',
                'inventory.view',
                'inventory.adjust',
            ]
        );

        $this->assertCount(3, $updated->permissions);

        $service->assignPermissions(
            $owner,
            $business,
            $role->id,
            ['products.view']
        );

        $this->assertSame(
            ['products.view'],
            $role->fresh()->permissions()->pluck('code')->all()
        );

        $this->assertDatabaseHas('role_permissions', [
            'business_id' => $business->id,
            'role_id' => $role->id,
            'permission_id' => Permission::where(
                'code',
                'products.view'
            )->firstOrFail()->id,
        ]);
    }

    public function test_unknown_permissions_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(BusinessRoleService::class);

        $role = $service->createRole(
            $owner,
            $business,
            'Custom Manager'
        );

        try {
            $service->assignPermissions(
                $owner,
                $business,
                $role->id,
                ['products.view', 'nonexistent.permission']
            );

            $this->fail('An unknown permission was accepted.');
        } catch (\Illuminate\Validation\ValidationException) {
            // Expected.
        }

        $this->assertDatabaseMissing('role_permissions', [
            'role_id' => $role->id,
            'business_id' => $business->id,
        ]);
    }

    public function test_admin_cannot_assign_permissions_they_do_not_possess(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $admin = User::factory()->create();

        $this->attachMember(
            $business,
            $admin,
            $roles['admin']
        );

        $service = app(BusinessRoleService::class);

        $customRole = $service->createRole(
            $admin,
            $business,
            'Restricted Custom Role'
        );

        try {
            $service->assignPermissions(
                $admin,
                $business,
                $customRole->id,
                ['business.delete']
            );

            $this->fail('Admin granted a permission they do not possess.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseMissing('role_permissions', [
            'business_id' => $business->id,
            'role_id' => $customRole->id,
        ]);
    }

    public function test_default_roles_cannot_be_modified(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $this->expectException(AuthorizationException::class);

        app(BusinessRoleService::class)->updateRole(
            $owner,
            $business,
            $roles['manager']->id,
            'Modified Manager'
        );
    }

    public function test_default_roles_cannot_be_deleted(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $this->expectException(AuthorizationException::class);

        app(BusinessRoleService::class)->deleteRole(
            $owner,
            $business,
            $roles['cashier']->id
        );
    }

    public function test_custom_role_cannot_be_deleted_while_assigned_to_staff(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(BusinessRoleService::class);

        $role = $service->createRole(
            $owner,
            $business,
            'Sales Assistant'
        );

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $role);

        try {
            $service->deleteRole(
                $owner,
                $business,
                $role->id
            );

            $this->fail('An assigned role was deleted.');
        } catch (\Illuminate\Validation\ValidationException) {
            // Expected.
        }

        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'business_id' => $business->id,
        ]);
    }

    public function test_custom_role_cannot_be_deleted_while_invitation_references_it(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(BusinessRoleService::class);

        $role = $service->createRole(
            $owner,
            $business,
            'Invited Staff'
        );

        app(BusinessInvitationService::class)->invite(
            $owner,
            $business,
            'employee@example.com',
            $role->id
        );

        $this->expectException(
            \Illuminate\Validation\ValidationException::class
        );

        $service->deleteRole(
            $owner,
            $business,
            $role->id
        );
    }

    public function test_custom_role_can_be_deleted_when_unused(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(BusinessRoleService::class);

        $role = $service->createRole(
            $owner,
            $business,
            'Temporary Role'
        );

        $service->deleteRole(
            $owner,
            $business,
            $role->id
        );

        $this->assertDatabaseMissing('roles', [
            'id' => $role->id,
        ]);
    }

    public function test_role_from_another_business_cannot_be_updated(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo, , $rolesTwo] = $this->createBusiness(
            'business-two'
        );

        $this->expectException(ModelNotFoundException::class);

        app(BusinessRoleService::class)->updateRole(
            $ownerOne,
            $businessOne,
            $rolesTwo['manager']->id,
            'Foreign Manager'
        );
    }

    public function test_non_members_cannot_manage_business_roles(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(BusinessRoleService::class)->createRole(
            $outsider,
            $business,
            'Unauthorized Role'
        );
    }

    /**
     * Create a business, provision its default roles and attach its Owner.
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