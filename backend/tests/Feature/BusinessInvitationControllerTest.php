<?php

namespace Tests\Feature;

use App\Mail\BusinessInvitationMail;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\BusinessInvitationService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class BusinessInvitationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_invite_staff_and_email_is_generated(): void
    {
        Mail::fake();

        [$business, $owner, $roles] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $response = $this->postJson(
            "/api/businesses/{$business->id}/invitations",
            [
                'email' => 'employee@example.com',
                'role_id' => $roles['cashier']->id,
            ]
        );

        $response->assertCreated()
            ->assertJsonPath(
                'message',
                'Invitation sent successfully.'
            )
            ->assertJsonPath(
                'data.email',
                'employee@example.com'
            )
            ->assertJsonPath(
                'data.role.name',
                'Cashier'
            )
            ->assertJsonPath(
                'data.status',
                BusinessInvitation::STATUS_PENDING
            )
            ->assertJsonMissingPath('data.token')
            ->assertJsonMissingPath('data.token_hash');

        $invitation = BusinessInvitation::where(
            'email',
            'employee@example.com'
        )->firstOrFail();

        $this->assertSame($business->id, $invitation->business_id);
        $this->assertSame($roles['cashier']->id, $invitation->role_id);
        $this->assertSame($owner->id, $invitation->invited_by);

        $sentMail = null;

        Mail::assertSent(
            BusinessInvitationMail::class,
            function (BusinessInvitationMail $mail) use (&$sentMail): bool {
                if (! $mail->hasTo('employee@example.com')) {
                    return false;
                }

                $sentMail = $mail;

                return $mail->businessName === 'Store test-business'
                    && $mail->roleName === 'Cashier';
            }
        );

        $this->assertNotNull($sentMail);

        // Extract the raw token from the generated email URL.
        $query = parse_url(
            $sentMail->acceptUrl,
            PHP_URL_QUERY
        );

        parse_str($query ?? '', $parameters);

        $plainToken = $parameters['token'] ?? '';

        $this->assertSame(64, strlen($plainToken));

        // Only the hash is stored in the database.
        $this->assertSame(
            hash('sha256', $plainToken),
            $invitation->token_hash
        );

        // The API response must never expose the raw token.
        $this->assertStringNotContainsString(
            $plainToken,
            $response->getContent()
        );
    }

    public function test_failed_email_delivery_revokes_the_invitation(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        Mail::shouldReceive('to')
            ->once()
            ->with('employee@example.com')
            ->andThrow(new RuntimeException('SMTP unavailable'));

        Sanctum::actingAs($owner);

        $response = $this->postJson(
            "/api/businesses/{$business->id}/invitations",
            [
                'email' => 'employee@example.com',
                'role_id' => $roles['cashier']->id,
            ]
        );

        $response->assertStatus(503)
            ->assertJsonPath(
                'message',
                'The invitation could not be delivered. Please try again.'
            );

        $this->assertDatabaseHas('business_invitations', [
            'business_id' => $business->id,
            'email' => 'employee@example.com',
            'status' => BusinessInvitation::STATUS_REVOKED,
        ]);
    }

    public function test_cashier_cannot_invite_staff_through_api(): void
    {
        Mail::fake();

        [$business, , $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $business->users()->attach($cashier->id, [
            'role_id' => $roles['cashier']->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($cashier);

        $response = $this->postJson(
            "/api/businesses/{$business->id}/invitations",
            [
                'email' => 'employee@example.com',
                'role_id' => $roles['cashier']->id,
            ]
        );

        $response->assertForbidden();

        $this->assertDatabaseCount('business_invitations', 0);

        Mail::assertNothingSent();
    }

    public function test_owner_can_revoke_an_invitation_through_api(): void
    {
        Mail::fake();

        [$business, $owner, $roles] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/invitations",
            [
                'email' => 'employee@example.com',
                'role_id' => $roles['cashier']->id,
            ]
        )->assertCreated();

        $invitation = BusinessInvitation::where(
            'email',
            'employee@example.com'
        )->firstOrFail();

        $response = $this->deleteJson(
            "/api/businesses/{$business->id}/invitations/{$invitation->id}"
        );

        $response->assertOk()
            ->assertJsonPath(
                'message',
                'Invitation revoked successfully.'
            )
            ->assertJsonPath(
                'data.status',
                BusinessInvitation::STATUS_REVOKED
            );

        $this->assertDatabaseHas('business_invitations', [
            'id' => $invitation->id,
            'status' => BusinessInvitation::STATUS_REVOKED,
        ]);
    }

    public function test_verified_invitee_can_accept_through_api(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $invitationResult = app(BusinessInvitationService::class)->invite(
            $owner,
            $business,
            'employee@example.com',
            $roles['cashier']->id
        );

        $invitee = User::factory()->create([
            'email' => 'employee@example.com',
        ]);

        $invitee->forceFill([
            'email_verified_at' => now(),
        ])->save();

        Sanctum::actingAs($invitee);

        $response = $this->postJson('/api/invitations/accept', [
            'token' => $invitationResult['plain_token'],
        ]);

        $response->assertOk()
            ->assertJsonPath(
                'message',
                'Invitation accepted successfully.'
            )
            ->assertJsonPath(
                'data.business.id',
                $business->id
            )
            ->assertJsonPath(
                'data.role.slug',
                'cashier'
            )
            ->assertJsonPath(
                'data.membership_status',
                'active'
            );

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $invitee->id,
            'role_id' => $roles['cashier']->id,
            'status' => 'active',
        ]);
    }

    public function test_unauthenticated_users_cannot_manage_invitations(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $this->postJson(
            "/api/businesses/{$business->id}/invitations",
            [
                'email' => 'employee@example.com',
                'role_id' => $roles['cashier']->id,
            ]
        )->assertUnauthorized();

        $this->postJson('/api/invitations/accept', [
            'token' => str_repeat('a', 64),
        ])->assertUnauthorized();

        $this->assertDatabaseCount('business_invitations', 0);
    }

    /**
     * Create a business with default roles and an active Owner membership.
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

        $business->users()->attach($owner->id, [
            'role_id' => $roles['owner']->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return [$business, $owner, $roles];
    }
}