<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\BusinessInvitationService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessInvitationListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_paginated_invitations_without_token_hashes(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();
        $service = app(BusinessInvitationService::class);

        $first = $service->invite(
            $owner,
            $business,
            'first@example.com',
            $roles['cashier']->id
        );
        $second = $service->invite(
            $owner,
            $business,
            'second@example.com',
            $roles['cashier']->id
        );

        Sanctum::actingAs($owner);

        $response = $this->getJson(
            "/api/businesses/{$business->id}/invitations?per_page=1"
        );

        $response->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.email', 'second@example.com')
            ->assertJsonPath('data.0.role.name', 'Cashier')
            ->assertJsonPath('data.0.inviter.name', $owner->name)
            ->assertJsonMissingPath('data.0.token_hash')
            ->assertJsonMissingPath('data.0.token');

        $content = $response->getContent();

        $this->assertStringNotContainsString(
            $first['invitation']->token_hash,
            $content
        );
        $this->assertStringNotContainsString(
            $second['invitation']->token_hash,
            $content
        );
    }

    public function test_owner_can_filter_invitations_by_status(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();
        $service = app(BusinessInvitationService::class);

        $pending = $service->invite(
            $owner,
            $business,
            'pending@example.com',
            $roles['cashier']->id
        );
        $revoked = $service->invite(
            $owner,
            $business,
            'revoked@example.com',
            $roles['cashier']->id
        );

        $service->revoke(
            $owner,
            $business,
            $revoked['invitation']->id
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/invitations?status=pending"
        )->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.email', 'pending@example.com')
            ->assertJsonPath('data.0.status', BusinessInvitation::STATUS_PENDING);

        $this->getJson(
            "/api/businesses/{$business->id}/invitations?status=revoked"
        )->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.email', 'revoked@example.com')
            ->assertJsonPath('data.0.status', BusinessInvitation::STATUS_REVOKED);
    }

    public function test_invalid_invitation_status_filter_is_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();
        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/invitations?status=unknown"
        )->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_cashier_cannot_list_business_invitations(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        app(BusinessInvitationService::class)->invite(
            $owner,
            $business,
            'employee@example.com',
            $roles['cashier']->id
        );

        $cashier = User::factory()->create();
        $business->users()->attach($cashier->id, [
            'role_id' => $roles['cashier']->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($cashier);

        $this->getJson(
            "/api/businesses/{$business->id}/invitations"
        )->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_list_invitations(): void
    {
        [$business] = $this->createBusiness();

        $this->getJson(
            "/api/businesses/{$business->id}/invitations"
        )->assertUnauthorized();
    }

    public function test_invitations_are_scoped_to_the_requested_business(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('store-one');
        [$businessTwo] = $this->createBusiness('store-two');

        Sanctum::actingAs($ownerOne);

        $this->getJson(
            "/api/businesses/{$businessTwo->id}/invitations"
        )->assertForbidden();
    }

    /**
     * @return array{0: Business, 1: User, 2: array<string, Role>}
     */
    private function createBusiness(string $slug = 'test-business'): array
    {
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
}