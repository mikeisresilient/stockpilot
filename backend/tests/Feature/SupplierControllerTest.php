<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\SupplierService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupplierControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_suppliers_with_pagination_and_search(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $service->createSupplier($owner, $business, [
            'name' => 'Alpha Supplies',
            'email' => 'alpha@example.com',
        ]);

        $service->createSupplier($owner, $business, [
            'name' => 'Beta Distributors',
            'email' => 'beta@example.com',
        ]);

        $service->createSupplier($owner, $business, [
            'name' => 'Gamma Traders',
            'email' => 'gamma@example.com',
        ]);

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/suppliers?per_page=2"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(2, 'data');

        $this->getJson(
            "/api/businesses/{$business->id}/suppliers?search=Beta"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Beta Distributors');
    }

    public function test_owner_can_filter_suppliers_by_status(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(SupplierService::class);

        $service->createSupplier($owner, $business, [
            'name' => 'Active Supplier',
        ]);

        $inactive = $service->createSupplier($owner, $business, [
            'name' => 'Inactive Supplier',
        ]);

        $service->changeStatus(
            $owner,
            $business,
            $inactive->id,
            Supplier::STATUS_INACTIVE
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/suppliers?status=inactive"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Inactive Supplier');
    }

    public function test_owner_can_create_supplier_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/suppliers",
            [
                'name' => 'Acme Distribution',
                'contact_person' => 'John Doe',
                'phone' => '08012345678',
                'email' => 'john@acme.example',
                'tax_id' => 'TIN-123456',
                'address' => 'Lagos, Nigeria',
                'notes' => 'Primary product supplier.',
            ]
        )
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Supplier created successfully.'
            )
            ->assertJsonPath('data.name', 'Acme Distribution')
            ->assertJsonPath('data.contact_person', 'John Doe')
            ->assertJsonPath('data.phone', '08012345678')
            ->assertJsonPath('data.email', 'john@acme.example')
            ->assertJsonPath('data.tax_id', 'TIN-123456')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.business_id', $business->id)
            ->assertJsonPath('data.created_by', $owner->id);

        $this->assertDatabaseHas('suppliers', [
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Acme Distribution',
            'email' => 'john@acme.example',
            'tax_id' => 'TIN-123456',
            'status' => 'active',
        ]);
    }

    public function test_owner_can_view_supplier_details_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            [
                'name' => 'Acme Distribution',
                'contact_person' => 'John Doe',
                'email' => 'john@acme.example',
                'tax_id' => 'TIN-123456',
            ]
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/suppliers/{$supplier->id}"
        )
            ->assertOk()
            ->assertJsonPath('data.id', $supplier->id)
            ->assertJsonPath('data.name', 'Acme Distribution')
            ->assertJsonPath('data.contact_person', 'John Doe')
            ->assertJsonPath('data.email', 'john@acme.example')
            ->assertJsonPath('data.tax_id', 'TIN-123456');
    }

    public function test_owner_can_update_supplier_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            [
                'name' => 'Acme Distribution',
                'phone' => '08012345678',
                'email' => 'john@acme.example',
            ]
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/suppliers/{$supplier->id}",
            [
                'phone' => '08099998888',
                'contact_person' => 'Jane Doe',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Supplier updated successfully.'
            )
            ->assertJsonPath('data.name', 'Acme Distribution')
            ->assertJsonPath('data.phone', '08099998888')
            ->assertJsonPath('data.contact_person', 'Jane Doe')
            ->assertJsonPath('data.email', 'john@acme.example');
    }

    public function test_owner_can_update_supplier_status_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Distribution']
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/suppliers/{$supplier->id}/status",
            ['status' => 'inactive']
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Supplier status updated successfully.'
            )
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_owner_can_archive_supplier_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Distribution']
        );

        Sanctum::actingAs($owner);

        $this->deleteJson(
            "/api/businesses/{$business->id}/suppliers/{$supplier->id}"
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Supplier archived successfully.'
            );

        $this->assertSoftDeleted('suppliers', [
            'id' => $supplier->id,
        ]);
    }

    public function test_archived_supplier_cannot_be_retrieved_or_updated_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Distribution']
        );

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/suppliers/{$supplier->id}";

        $this->deleteJson($baseUrl)->assertOk();

        $this->getJson($baseUrl)->assertNotFound();

        $this->patchJson($baseUrl, [
            'name' => 'Updated Supplier',
        ])->assertNotFound();

        $this->deleteJson($baseUrl)->assertNotFound();
    }

    public function test_supplier_from_another_business_cannot_be_viewed_or_updated(): void
    {
        [$businessOne, $ownerOne] = $this->createBusiness('business-one');
        [$businessTwo, $ownerTwo] = $this->createBusiness('business-two');

        $supplier = app(SupplierService::class)->createSupplier(
            $ownerTwo,
            $businessTwo,
            ['name' => 'Foreign Supplier']
        );

        Sanctum::actingAs($ownerOne);

        $baseUrl = "/api/businesses/{$businessOne->id}/suppliers/{$supplier->id}";

        $this->getJson($baseUrl)->assertNotFound();

        $this->patchJson($baseUrl, [
            'name' => 'Unauthorized Update',
        ])->assertNotFound();
    }

    public function test_inventory_manager_can_view_create_and_update_suppliers_but_cannot_archive(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $inventoryManager = User::factory()->create();

        $this->attachMember(
            $business,
            $inventoryManager,
            $roles['inventory-manager']
        );

        Sanctum::actingAs($inventoryManager);

        $this->postJson(
            "/api/businesses/{$business->id}/suppliers",
            ['name' => 'Inventory Manager Supplier']
        )
            ->assertCreated()
            ->assertJsonPath('data.name', 'Inventory Manager Supplier');

        $supplier = Supplier::query()
            ->where('business_id', $business->id)
            ->where('name', 'Inventory Manager Supplier')
            ->firstOrFail();

        $baseUrl = "/api/businesses/{$business->id}/suppliers/{$supplier->id}";

        $this->getJson($baseUrl)
            ->assertOk()
            ->assertJsonPath('data.id', $supplier->id);

        $this->patchJson($baseUrl, [
            'name' => 'Updated Inventory Supplier',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Inventory Supplier');

        $this->deleteJson($baseUrl)->assertForbidden();

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'business_id' => $business->id,
            'deleted_at' => null,
        ]);
    }

    public function test_cashier_cannot_access_supplier_endpoints(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Owner Supplier']
        );

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        Sanctum::actingAs($cashier);

        $this->getJson(
            "/api/businesses/{$business->id}/suppliers"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/suppliers",
            ['name' => 'Cashier Supplier']
        )->assertForbidden();

        $this->patchJson(
            "/api/businesses/{$business->id}/suppliers/{$supplier->id}",
            ['name' => 'Unauthorized Update']
        )->assertForbidden();

        $this->deleteJson(
            "/api/businesses/{$business->id}/suppliers/{$supplier->id}"
        )->assertForbidden();
    }

    public function test_non_members_cannot_access_supplier_endpoints(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson(
            "/api/businesses/{$business->id}/suppliers"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/suppliers",
            ['name' => 'Unauthorized Supplier']
        )->assertForbidden();
    }

    public function test_unauthenticated_users_cannot_access_supplier_endpoints(): void
    {
        [$business] = $this->createBusiness();

        $this->getJson(
            "/api/businesses/{$business->id}/suppliers"
        )->assertUnauthorized();

        $this->postJson(
            "/api/businesses/{$business->id}/suppliers",
            ['name' => 'Unauthorized Supplier']
        )->assertUnauthorized();
    }

    public function test_invalid_supplier_inputs_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/suppliers";

        $this->postJson($baseUrl, [
            'name' => '',
        ])
            ->assertUnprocessable()
            ->assertInvalid('name');

        $this->postJson($baseUrl, [
            'name' => 'Acme Distribution',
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

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Distribution']
        );

        $this->patchJson(
            "{$baseUrl}/{$supplier->id}/status",
            ['status' => 'deleted']
        )
            ->assertUnprocessable()
            ->assertInvalid('status');
    }

    public function test_empty_supplier_update_is_rejected_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Acme Distribution']
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/suppliers/{$supplier->id}",
            []
        )
            ->assertUnprocessable()
            ->assertInvalid('supplier');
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