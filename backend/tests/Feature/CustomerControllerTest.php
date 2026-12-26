<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\Business\CustomerService;
use App\Services\Business\DefaultRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_customers_with_pagination_and_search(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $service->createCustomer($owner, $business, [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
        ]);

        $service->createCustomer($owner, $business, [
            'name' => 'Grace Hopper',
            'email' => 'grace@example.com',
        ]);

        $service->createCustomer($owner, $business, [
            'name' => 'Katherine Johnson',
            'email' => 'katherine@example.com',
        ]);

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/customers?per_page=2"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(2, 'data');

        $this->getJson(
            "/api/businesses/{$business->id}/customers?search=Grace"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Grace Hopper');
    }

    public function test_owner_can_filter_customers_by_status(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(CustomerService::class);

        $service->createCustomer($owner, $business, [
            'name' => 'Active Customer',
        ]);

        $inactive = $service->createCustomer($owner, $business, [
            'name' => 'Inactive Customer',
        ]);

        $service->changeStatus(
            $owner,
            $business,
            $inactive->id,
            Customer::STATUS_INACTIVE
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/customers?status=inactive"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Inactive Customer');
    }

    public function test_owner_can_create_customer_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/customers",
            [
                'name' => 'Ada Lovelace',
                'phone' => '08012345678',
                'email' => 'ada@example.com',
                'address' => 'Lagos, Nigeria',
                'notes' => 'Regular customer.',
            ]
        )
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Customer created successfully.'
            )
            ->assertJsonPath('data.name', 'Ada Lovelace')
            ->assertJsonPath('data.phone', '08012345678')
            ->assertJsonPath('data.email', 'ada@example.com')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.business_id', $business->id)
            ->assertJsonPath('data.created_by', $owner->id);

        $this->assertDatabaseHas('customers', [
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'status' => 'active',
        ]);
    }

    public function test_owner_can_view_customer_details_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            [
                'name' => 'Ada Lovelace',
                'email' => 'ada@example.com',
            ]
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/customers/{$customer->id}"
        )
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.name', 'Ada Lovelace')
            ->assertJsonPath('data.email', 'ada@example.com');
    }

    public function test_owner_can_update_customer_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            [
                'name' => 'Ada Lovelace',
                'phone' => '08012345678',
                'email' => 'ada@example.com',
            ]
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/customers/{$customer->id}",
            [
                'phone' => '08099998888',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Customer updated successfully.'
            )
            ->assertJsonPath('data.name', 'Ada Lovelace')
            ->assertJsonPath('data.phone', '08099998888')
            ->assertJsonPath('data.email', 'ada@example.com');
    }

    public function test_owner_can_update_customer_status_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/customers/{$customer->id}/status",
            ['status' => 'inactive']
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Customer status updated successfully.'
            )
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_owner_can_archive_customer_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        Sanctum::actingAs($owner);

        $this->deleteJson(
            "/api/businesses/{$business->id}/customers/{$customer->id}"
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Customer archived successfully.'
            );

        $this->assertSoftDeleted('customers', [
            'id' => $customer->id,
        ]);
    }

    public function test_archived_customer_cannot_be_retrieved_or_updated_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/customers/{$customer->id}";

        $this->deleteJson($baseUrl)->assertOk();

        $this->getJson($baseUrl)->assertNotFound();

        $this->patchJson($baseUrl, [
            'name' => 'Updated Customer',
        ])->assertNotFound();

        $this->deleteJson($baseUrl)->assertNotFound();
    }

    public function test_customer_from_another_business_cannot_be_updated_through_api(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $customer = app(CustomerService::class)->createCustomer(
            $ownerTwo,
            $businessTwo,
            ['name' => 'Foreign Customer']
        );

        Sanctum::actingAs($ownerOne);

        $this->patchJson(
            "/api/businesses/{$businessOne->id}/customers/{$customer->id}",
            ['name' => 'Unauthorized Update']
        )->assertNotFound();
    }

    public function test_cashier_can_create_customers_but_cannot_update_or_archive_them_through_api(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        Sanctum::actingAs($cashier);

        $response = $this->postJson(
            "/api/businesses/{$business->id}/customers",
            ['name' => 'Cashier Customer']
        )->assertCreated();

        $customerId = $response->json('data.id');

        $this->patchJson(
            "/api/businesses/{$business->id}/customers/{$customerId}",
            ['name' => 'Unauthorized Update']
        )->assertForbidden();

        $this->deleteJson(
            "/api/businesses/{$business->id}/customers/{$customerId}"
        )->assertForbidden();
    }

    public function test_non_members_cannot_access_customer_endpoints(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson(
            "/api/businesses/{$business->id}/customers"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/customers",
            ['name' => 'Unauthorized Customer']
        )->assertForbidden();
    }

    public function test_unauthenticated_users_cannot_access_customer_endpoints(): void
    {
        [$business] = $this->createBusiness();

        $this->getJson(
            "/api/businesses/{$business->id}/customers"
        )->assertUnauthorized();

        $this->postJson(
            "/api/businesses/{$business->id}/customers",
            ['name' => 'Unauthorized Customer']
        )->assertUnauthorized();
    }

    public function test_invalid_customer_inputs_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/customers";

        $this->postJson($baseUrl, [
            'name' => '',
        ])
            ->assertUnprocessable()
            ->assertInvalid('name');

        $this->postJson($baseUrl, [
            'name' => 'Ada Lovelace',
            'email' => 'invalid-email',
        ])
            ->assertUnprocessable()
            ->assertInvalid('email');

        $this->getJson("{$baseUrl}?status=deleted")
            ->assertUnprocessable()
            ->assertInvalid('status');

        $this->getJson("{$baseUrl}?per_page=101")
            ->assertUnprocessable()
            ->assertInvalid('per_page');
    }

    public function test_empty_customer_update_is_rejected_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/customers/{$customer->id}",
            []
        )
            ->assertUnprocessable()
            ->assertInvalid('customer');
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