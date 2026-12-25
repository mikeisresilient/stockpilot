<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\BusinessMembershipService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BusinessMembershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_business_members(): void
    {
        [$business, $owner] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember(
            $business,
            $staff,
            $business->roles()->where('slug', 'cashier')->firstOrFail()
        );

        $result = app(BusinessMembershipService::class)
            ->listMembers($owner, $business);

        $this->assertSame(2, $result->total());
        $this->assertSame(20, $result->perPage());
        $this->assertCount(2, $result->items());
    }

    public function test_owner_can_change_a_staff_members_role(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        $result = app(BusinessMembershipService::class)->changeRole(
            $owner,
            $business,
            $staff->id,
            $roles['manager']->id
        );

        $this->assertSame($roles['manager']->id, $result->role_id);
        $this->assertSame('manager', $result->role_slug);

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $staff->id,
            'role_id' => $roles['manager']->id,
        ]);
    }

    public function test_owner_can_suspend_and_reactivate_a_staff_member(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        $service = app(BusinessMembershipService::class);

        $suspended = $service->changeStatus(
            $owner,
            $business,
            $staff->id,
            'suspended'
        );

        $this->assertSame('suspended', $suspended->status);

        $reactivated = $service->changeStatus(
            $owner,
            $business,
            $staff->id,
            'active'
        );

        $this->assertSame('active', $reactivated->status);

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $staff->id,
            'status' => 'active',
        ]);
    }

    public function test_owner_can_remove_a_regular_staff_member(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        app(BusinessMembershipService::class)->removeMember(
            $owner,
            $business,
            $staff->id
        );

        $this->assertDatabaseMissing('business_user', [
            'business_id' => $business->id,
            'user_id' => $staff->id,
        ]);

        // Removing a membership must not delete the user account.
        $this->assertDatabaseHas('users', [
            'id' => $staff->id,
        ]);
    }

    public function test_owner_membership_cannot_be_changed_or_removed(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $secondOwner = User::factory()->create();

        $this->attachMember(
            $business,
            $secondOwner,
            $roles['owner']
        );

        $service = app(BusinessMembershipService::class);

        try {
            $service->changeStatus(
                $owner,
                $business,
                $secondOwner->id,
                'suspended'
            );

            $this->fail('An Owner membership was suspended.');
        } catch (AuthorizationException) {
            // Expected.
        }

        try {
            $service->removeMember(
                $owner,
                $business,
                $secondOwner->id
            );

            $this->fail('An Owner membership was removed.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $secondOwner->id,
            'status' => 'active',
        ]);
    }

    public function test_users_cannot_modify_their_own_membership(): void
    {
        [$business, $owner] = $this->createBusiness();

        try {
            app(BusinessMembershipService::class)->changeStatus(
                $owner,
                $business,
                $owner->id,
                'suspended'
            );

            $this->fail('An Owner modified their own membership.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $owner->id,
            'status' => 'active',
        ]);
    }

    public function test_non_members_cannot_list_business_staff(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(BusinessMembershipService::class)
            ->listMembers($outsider, $business);
    }

    public function test_members_cannot_access_another_business_staff_records(): void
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

        $this->expectException(ModelNotFoundException::class);

        app(BusinessMembershipService::class)->changeStatus(
            $ownerOne,
            $businessOne,
            $foreignStaff->id,
            'suspended'
        );
    }

    public function test_admin_cannot_assign_permissions_they_do_not_possess(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $admin = User::factory()->create();
        $staff = User::factory()->create();

        $this->attachMember($business, $admin, $roles['admin']);
        $this->attachMember($business, $staff, $roles['cashier']);

        // Create a custom role with a permission the Admin does not have.
        $privilegedRole = $business->roles()->create([
            'name' => 'Privileged Staff',
            'slug' => 'privileged-staff',
            'description' => 'Custom privileged role.',
            'is_system' => false,
            'is_default' => false,
        ]);

        $deletePermission = Permission::where(
            'code',
            'business.delete'
        )->firstOrFail();

        $privilegedRole->permissions()->attach(
            $deletePermission->id,
            ['business_id' => $business->id]
        );

        $this->expectException(AuthorizationException::class);

        app(BusinessMembershipService::class)->changeRole(
            $admin,
            $business,
            $staff->id,
            $privilegedRole->id
        );
    }

    public function test_role_from_another_business_cannot_be_assigned(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness(
            'business-one'
        );

        [$businessTwo, , $rolesTwo] = $this->createBusiness(
            'business-two'
        );

        $staff = User::factory()->create();

        $this->attachMember(
            $businessOne,
            $staff,
            $businessOne->roles()->where('slug', 'cashier')->firstOrFail()
        );

        $this->expectException(ValidationException::class);

        app(BusinessMembershipService::class)->changeRole(
            $ownerOne,
            $businessOne,
            $staff->id,
            $rolesTwo['manager']->id
        );
    }

    public function test_invalid_membership_status_is_rejected(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $staff = User::factory()->create();

        $this->attachMember($business, $staff, $roles['cashier']);

        $this->expectException(ValidationException::class);

        app(BusinessMembershipService::class)->changeStatus(
            $owner,
            $business,
            $staff->id,
            'deleted'
        );
    }

    /**
     * Create a business, its roles and an active Owner membership.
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