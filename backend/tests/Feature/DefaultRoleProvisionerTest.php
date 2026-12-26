<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Permission;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DefaultRoleProvisionerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_five_default_roles_with_correct_permissions(): void
    {
        $this->seed(PermissionSeeder::class);

        $owner = User::factory()->create();
        $business = $this->createBusiness($owner, 'test-store');

        $roles = app(DefaultRoleProvisioner::class)
            ->provisionFor($business);

        $this->assertCount(5, $roles);
        $this->assertDatabaseCount('roles', 5);

        $this->assertSame(
            48,
            $roles['owner']->permissions()->count()
        );

        foreach (['owner', 'admin', 'manager'] as $roleName) {
            $this->assertTrue(
                $roles[$roleName]->permissions()
                    ->where('code', 'sales.discount')
                    ->exists(),
                "The {$roleName} role should have sales.discount."
            );
        }

        foreach (['owner', 'admin', 'manager'] as $roleName) {
            $this->assertTrue(
                $roles[$roleName]->permissions()
                    ->where('code', 'suppliers.archive')
                    ->exists(),
                "The {$roleName} role should have suppliers.archive."
            );
        }

        foreach (['cashier', 'inventory-manager'] as $roleName) {
            $this->assertFalse(
                $roles[$roleName]->permissions()
                    ->where('code', 'suppliers.archive')
                    ->exists(),
                "The {$roleName} role must not have suppliers.archive."
            );
        }

        foreach (['owner', 'admin', 'manager'] as $roleName) {
            $this->assertTrue(
                $roles[$roleName]->permissions()
                    ->where('code', 'customers.archive')
                    ->exists(),
                "The {$roleName} role should have customers.archive."
            );
        }

        foreach (['cashier', 'inventory-manager'] as $roleName) {
            $this->assertFalse(
                $roles[$roleName]->permissions()
                    ->where('code', 'customers.archive')
                    ->exists(),
                "The {$roleName} role must not have customers.archive."
            );
        }


        $this->assertTrue(
            $roles['admin']->permissions()
                ->where('code', 'business.update')
                ->exists()
        );

        $this->assertFalse(
            $roles['admin']->permissions()
                ->where('code', 'business.delete')
                ->exists()
        );

        $this->assertTrue(
            $roles['cashier']->permissions()
                ->where('code', 'sales.create')
                ->exists()
        );

        $this->assertFalse(
            $roles['cashier']->permissions()
                ->where('code', 'sales.refund')
                ->exists()
        );

        $this->assertFalse(
            $roles['cashier']->permissions()
                ->where('code', 'sales.discount')
                ->exists()
        );

        $salesPermission = Permission::where(
            'code',
            'sales.create'
        )->firstOrFail();

        $this->assertDatabaseHas('role_permissions', [
            'business_id' => $business->id,
            'role_id' => $roles['cashier']->id,
            'permission_id' => $salesPermission->id,
        ]);

        $this->assertSame(
            0,
            DB::table('role_permissions')
                ->where('business_id', '!=', $business->id)
                ->count()
        );
    }

    public function test_reprovisioning_preserves_custom_permissions_without_duplicates(): void
    {
        $this->seed(PermissionSeeder::class);

        $owner = User::factory()->create();
        $business = $this->createBusiness($owner, 'repeat-store');

        $provisioner = app(DefaultRoleProvisioner::class);

        $roles = $provisioner->provisionFor($business);

        // Add a permission that is not part of the default Cashier role.
        $refundPermission = Permission::where(
            'code',
            'sales.refund'
        )->firstOrFail();

        $roles['cashier']->permissions()->attach(
            $refundPermission->id,
            ['business_id' => $business->id]
        );

        // Provision again.
        $provisioner->provisionFor($business->fresh());

        $this->assertDatabaseCount('roles', 5);

        $cashier = $business->roles()
            ->where('slug', 'cashier')
            ->firstOrFail();

        // The customized permission must remain assigned.
        $this->assertTrue(
            $cashier->permissions()
                ->where('code', 'sales.refund')
                ->exists()
        );
    }

    public function test_each_business_receives_its_own_role_records(): void
    {
        $this->seed(PermissionSeeder::class);

        $ownerOne = User::factory()->create();
        $ownerTwo = User::factory()->create();

        $businessOne = $this->createBusiness(
            $ownerOne,
            'business-one'
        );

        $businessTwo = $this->createBusiness(
            $ownerTwo,
            'business-two'
        );

        $provisioner = app(DefaultRoleProvisioner::class);

        $rolesOne = $provisioner->provisionFor($businessOne);
        $rolesTwo = $provisioner->provisionFor($businessTwo);

        $this->assertDatabaseCount('roles', 10);

        $this->assertNotSame(
            $rolesOne['owner']->id,
            $rolesTwo['owner']->id
        );

        $this->assertSame(
            $businessOne->id,
            $rolesOne['owner']->business_id
        );

        $this->assertSame(
            $businessTwo->id,
            $rolesTwo['owner']->business_id
        );

        $this->assertSame(
            48,
            $rolesOne['owner']->permissions()->count()
        );

        $this->assertSame(
            48,
            $rolesTwo['owner']->permissions()->count()
        );
    }

    private function createBusiness(
        User $owner,
        string $slug
    ): Business {
        return $owner->createdBusinesses()->create([
            'name' => 'Store ' . $slug,
            'slug' => $slug,
            'industry' => 'retail',
            'currency' => 'NGN',
            'timezone' => 'Africa/Lagos',
            'status' => 'active',
            'settings' => [],
        ]);
    }
}
