<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receive_a_mobile_access_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Michael Ege',
            'email' => '  MICHAEL@example.com ',
            'password' => 'SecurePassword123',
            'password_confirmation' => 'SecurePassword123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Account created successfully.')
            ->assertJsonPath('data.user.name', 'Michael Ege')
            ->assertJsonPath('data.user.email', 'michael@example.com')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email', 'email_verified_at'],
                    'access_token',
                    'token_type',
                    'expires_at',
                ],
            ])
            ->assertJsonMissingPath('data.user.password');

        $this->assertDatabaseHas('users', [
            'email' => 'michael@example.com',
        ]);

        $user = User::query()
            ->where('email', 'michael@example.com')
            ->firstOrFail();

        $this->assertTrue(Hash::check('SecurePassword123', $user->password));
        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $token = $response->json('data.access_token');

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'michael@example.com');
    }

    public function test_registration_rejects_duplicate_emails_and_invalid_password_confirmation(): void
    {
        User::factory()->create([
            'email' => 'existing@example.com',
        ]);

        $this->postJson('/api/auth/register', [
            'name' => 'Another User',
            'email' => 'EXISTING@example.com',
            'password' => 'SecurePassword123',
            'password_confirmation' => 'SecurePassword123',
        ])->assertUnprocessable()
            ->assertInvalid(['email']);

        $this->postJson('/api/auth/register', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'SecurePassword123',
            'password_confirmation' => 'DifferentPassword123',
        ])->assertUnprocessable()
            ->assertInvalid(['password']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_user_can_login_and_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'CorrectPassword123',
        ]);

        $firstToken = $user->createToken(
            'another-device',
            ['*'],
            now()->addDays(30)
        );

        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => ' LOGIN@example.com ',
            'password' => 'CorrectPassword123',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('message', 'Login successful.')
            ->assertJsonPath('data.user.email', 'login@example.com')
            ->assertJsonPath('data.token_type', 'Bearer');

        $mobileToken = $loginResponse->json('data.access_token');

        $this->assertDatabaseCount('personal_access_tokens', 2);

        $this->withToken($mobileToken)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out successfully.');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        // Each simulated HTTP request must resolve authentication afresh.
        Auth::forgetGuards();

        $this->withToken($mobileToken)
            ->getJson('/api/user')
            ->assertUnauthorized();

        $this->withToken($firstToken->plainTextToken)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'login@example.com');
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'CorrectPassword123',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'login@example.com',
            'password' => 'IncorrectPassword123',
        ])->assertUnauthorized()
            ->assertJsonPath(
                'message',
                'The provided credentials are incorrect.'
            );

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_business_list_contains_only_active_memberships_and_business_scoped_permissions(): void
    {
        $this->seed(PermissionSeeder::class);

        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $activeResponse = $this->postJson('/api/businesses', [
            'name' => 'Active Branch',
        ])->assertCreated();

        $inactiveMembershipResponse = $this->postJson('/api/businesses', [
            'name' => 'Inactive Membership Branch',
        ])->assertCreated();

        $suspendedBusinessResponse = $this->postJson('/api/businesses', [
            'name' => 'Suspended Branch',
        ])->assertCreated();

        $activeBusinessId = (int) $activeResponse->json('data.business.id');
        $inactiveBusinessId = (int) $inactiveMembershipResponse->json('data.business.id');
        $suspendedBusinessId = (int) $suspendedBusinessResponse->json('data.business.id');

        DB::table('business_user')
            ->where('business_id', $inactiveBusinessId)
            ->where('user_id', $user->id)
            ->update(['status' => 'suspended']);

        DB::table('businesses')
            ->where('id', $suspendedBusinessId)
            ->update(['status' => 'suspended']);

        $response = $this->getJson('/api/businesses');

        $response->assertOk()
            ->assertJsonPath(
                'message',
                'Businesses retrieved successfully.'
            )
            ->assertJsonCount(1, 'data.businesses')
            ->assertJsonPath('data.businesses.0.id', $activeBusinessId)
            ->assertJsonPath('data.businesses.0.name', 'Active Branch')
            ->assertJsonPath('data.businesses.0.membership.status', 'active')
            ->assertJsonPath('data.businesses.0.membership.role.slug', 'owner');

        $ownerRole = DB::table('roles')
            ->where('business_id', $activeBusinessId)
            ->where('slug', 'owner')
            ->first();

        $expectedPermissions = DB::table('role_permissions as role_permission')
            ->join(
                'permissions',
                'permissions.id',
                '=',
                'role_permission.permission_id'
            )
            ->where('role_permission.business_id', $activeBusinessId)
            ->where('role_permission.role_id', $ownerRole->id)
            ->orderBy('permissions.code')
            ->pluck('permissions.code')
            ->all();

        $this->assertSame(
            $expectedPermissions,
            $response->json('data.businesses.0.permissions')
        );

        $this->assertNotContains(
            $inactiveBusinessId,
            array_column($response->json('data.businesses'), 'id')
        );

        $this->assertNotContains(
            $suspendedBusinessId,
            array_column($response->json('data.businesses'), 'id')
        );
    }
}
