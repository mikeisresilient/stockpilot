<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class BusinessRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_register_a_business_and_becomes_owner(): void
    {
        $this->seed(PermissionSeeder::class);

        $owner = User::factory()->create();
        $anotherUser = User::factory()->create();

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/businesses', [
            'name' => 'Mike Retail Store',
            'industry' => 'retail',
            'email' => 'store@example.com',
            'phone' => '+2348000000000',
            'currency' => 'NGN',
            'timezone' => 'Africa/Lagos',

            // These fields must not be controlled by the client.
            'created_by' => $anotherUser->id,
            'status' => 'suspended',
            'slug' => 'attacker-controlled',
        ]);

        $response->assertCreated()
            ->assertJsonPath(
                'message',
                'Business created successfully.'
            )
            ->assertJsonPath(
                'data.membership.role',
                'owner'
            )
            ->assertJsonPath(
                'data.membership.status',
                'active'
            );

        $business = Business::where(
            'slug',
            'mike-retail-store'
        )->firstOrFail();

        // Every new business must receive its default stock location.
        $this->assertDatabaseHas('stock_locations', [
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Main Store',
            'code' => 'MAIN',
            'is_default' => true,
            'status' => 'active',
        ]);

        $this->assertSame(
            1,
            $business->stockLocations()->count()
        );

        // Ownership must come from the authenticated user.
        $this->assertEquals($owner->id, $business->created_by);

        $this->assertEquals('active', $business->status);

        // Five default roles must be created.
        $this->assertDatabaseCount('roles', 5);

        $ownerRole = $business->roles()
            ->where('slug', 'owner')
            ->firstOrFail();

        // The creator must receive an active Owner membership.
        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'status' => 'active',
        ]);

        // Owner must have every registered permission.
        $this->assertSame(
            47,
            $ownerRole->permissions()->count()
        );
    }

    public function test_unauthenticated_users_cannot_register_businesses(): void
    {
        $response = $this->postJson('/api/businesses', [
            'name' => 'Unauthorized Store',
        ]);

        $response->assertUnauthorized();

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_invalid_business_details_are_rejected(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/businesses', [
            'name' => str_repeat('A', 151),
            'currency' => 'naira',
            'timezone' => 'Invalid/Timezone',
        ]);

        $response->assertUnprocessable()
            ->assertInvalid([
                'name',
                'currency',
                'timezone',
            ]);

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_failed_role_provisioning_rolls_back_business_creation(): void
    {
        $user = User::factory()->create();

        $provisioner = \Mockery::mock(
            DefaultRoleProvisioner::class
        );

        $provisioner->shouldReceive('provisionFor')
            ->once()
            ->andThrow(
                new RuntimeException('Role provisioning failed.')
            );

        $this->app->instance(
            DefaultRoleProvisioner::class,
            $provisioner
        );

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/businesses', [
            'name' => 'Rollback Store',
        ]);

        $response->assertStatus(500);

        // All business registration records must roll back.
        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('roles', 0);
        $this->assertDatabaseCount('business_user', 0);
        $this->assertDatabaseCount('stock_locations', 0);
    }
}