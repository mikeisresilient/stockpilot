<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\InventoryService;
use App\Services\Business\ProductService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_list_locations_balances_and_movements(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        app(InventoryService::class)->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            '12.500'
        );

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/inventory";

        $this->getJson("{$baseUrl}/locations")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Main Store');

        $this->getJson("{$baseUrl}/balances")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.quantity', '12.500')
            ->assertJsonPath('data.0.product.id', $product->id);

        $this->getJson("{$baseUrl}/movements")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.type', 'receipt');
    }

    public function test_owner_can_create_stock_location_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/inventory/locations",
            [
                'name' => 'Lekki Branch',
                'code' => 'lekki-001',
                'address' => 'Lekki, Lagos',
            ]
        )
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Stock location created successfully.'
            )
            ->assertJsonPath('data.name', 'Lekki Branch')
            ->assertJsonPath('data.code', 'LEKKI-001')
            ->assertJsonPath('data.is_default', false);

        $this->assertDatabaseHas('stock_locations', [
            'business_id' => $business->id,
            'name' => 'Lekki Branch',
            'code' => 'LEKKI-001',
        ]);
    }

    public function test_location_creation_rejects_invalid_and_duplicate_details(): void
    {
        [$business, $owner] = $this->createBusiness();

        Sanctum::actingAs($owner);

        $url = "/api/businesses/{$business->id}/inventory/locations";

        $this->postJson($url, [
            'name' => '',
        ])
            ->assertUnprocessable()
            ->assertInvalid('name');

        $this->postJson($url, [
            'name' => 'Another Store',
            'code' => 'invalid code!',
        ])
            ->assertUnprocessable()
            ->assertInvalid('code');

        $this->postJson($url, [
            'name' => 'Main Store',
            'code' => 'ANOTHER',
        ])
            ->assertUnprocessable()
            ->assertInvalid('name');

        $this->assertDatabaseCount('stock_locations', 1);
    }

    public function test_owner_can_receive_stock_through_api(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/inventory/products/{$product->id}/receive",
            [
                'location_id' => $location->id,
                'quantity' => '15.375',
                'reference' => 'PO-API-001',
                'notes' => 'Received through inventory API.',
            ]
        )
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Stock received successfully.'
            )
            ->assertJsonPath('data.balance.quantity', '15.375')
            ->assertJsonPath('data.movement.type', 'receipt')
            ->assertJsonPath('data.movement.quantity', '15.375')
            ->assertJsonPath(
                'data.movement.reference',
                'PO-API-001'
            );

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '15.375',
        ]);
    }

    public function test_owner_can_adjust_stock_through_api(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        $service = app(InventoryService::class);

        $service->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            '10.000'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/inventory/products/{$product->id}/adjust",
            [
                'location_id' => $location->id,
                'direction' => 'decrease',
                'quantity' => '2.250',
                'reference' => 'ADJ-API-001',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Stock adjusted successfully.'
            )
            ->assertJsonPath('data.balance.quantity', '7.750')
            ->assertJsonPath(
                'data.movement.type',
                'adjustment_out'
            );

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '7.750',
        ]);
    }

    public function test_owner_can_transfer_stock_through_api(): void
    {
        [$business, $owner, $source] = $this->createBusiness();

        $destination = $this->createLocation(
            $business,
            $owner,
            'Second Store',
            'STORE-2'
        );

        $product = $this->createProduct($business, $owner);

        app(InventoryService::class)->receiveStock(
            $owner,
            $business,
            $product->id,
            $source->id,
            '10.000'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/inventory/products/{$product->id}/transfer",
            [
                'from_location_id' => $source->id,
                'to_location_id' => $destination->id,
                'quantity' => '3.500',
                'reference' => 'TRANSFER-API-001',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Stock transferred successfully.'
            )
            ->assertJsonPath('data.from_balance.quantity', '6.500')
            ->assertJsonPath('data.to_balance.quantity', '3.500')
            ->assertJsonPath(
                'data.movements.0.type',
                'transfer_out'
            )
            ->assertJsonPath(
                'data.movements.1.type',
                'transfer_in'
            );

        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_owner_can_update_reorder_level_through_api(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/inventory/products/{$product->id}/locations/{$location->id}/reorder-level",
            [
                'reorder_level' => '5.250',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Reorder level updated successfully.'
            )
            ->assertJsonPath('data.reorder_level', '5.250')
            ->assertJsonPath('data.quantity', '0.000');

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'reorder_level' => '5.250',
        ]);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_owner_can_filter_balances_to_low_stock_only(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $lowProduct = $this->createProduct($business, $owner);

        $normalProduct = $this->createProduct(
            $business,
            $owner,
            'Wireless Keyboard'
        );

        $service = app(InventoryService::class);

        $service->receiveStock(
            $owner,
            $business,
            $lowProduct->id,
            $location->id,
            '4.000'
        );

        $service->receiveStock(
            $owner,
            $business,
            $normalProduct->id,
            $location->id,
            '20.000'
        );

        $service->updateReorderLevel(
            $owner,
            $business,
            $lowProduct->id,
            $location->id,
            '5.000'
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/inventory/balances?low_stock_only=1"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath(
                'data.0.product.id',
                $lowProduct->id
            );
    }

    public function test_owner_can_filter_movement_history_through_api(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct($business, $owner);

        $service = app(InventoryService::class);

        $service->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            '10.000'
        );

        $service->adjustStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            'decrease',
            '2.000'
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/inventory/movements?product_id={$product->id}&type=adjustment_out"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath(
                'data.0.type',
                'adjustment_out'
            )
            ->assertJsonPath(
                'data.0.quantity',
                '2.000'
            );
    }

    public function test_invalid_stock_inputs_are_rejected_through_api(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        Sanctum::actingAs($owner);

        $receiveUrl =
            "/api/businesses/{$business->id}/inventory/products/{$product->id}/receive";

        $this->postJson($receiveUrl, [
            'location_id' => $location->id,
            'quantity' => '1.1234',
        ])
            ->assertUnprocessable()
            ->assertInvalid('quantity');

        $this->postJson($receiveUrl, [
            'location_id' => $location->id,
            'quantity' => 1.5,
        ])
            ->assertUnprocessable()
            ->assertInvalid('quantity');

        $adjustUrl =
            "/api/businesses/{$business->id}/inventory/products/{$product->id}/adjust";

        $this->postJson($adjustUrl, [
            'location_id' => $location->id,
            'direction' => 'sideways',
            'quantity' => '1.000',
        ])
            ->assertUnprocessable()
            ->assertInvalid('direction');

        $transferUrl =
            "/api/businesses/{$business->id}/inventory/products/{$product->id}/transfer";

        $this->postJson($transferUrl, [
            'from_location_id' => $location->id,
            'to_location_id' => $location->id,
            'quantity' => '1.000',
        ])
            ->assertUnprocessable()
            ->assertInvalid('to_location_id');

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_foreign_business_product_cannot_receive_stock_through_api(): void
    {
        [$businessOne, $ownerOne, $locationOne] =
            $this->createBusiness('inventory-api-one');

        [$businessTwo, $ownerTwo] =
            $this->createBusiness('inventory-api-two');

        $foreignProduct = $this->createProduct(
            $businessTwo,
            $ownerTwo
        );

        Sanctum::actingAs($ownerOne);

        $this->postJson(
            "/api/businesses/{$businessOne->id}/inventory/products/{$foreignProduct->id}/receive",
            [
                'location_id' => $locationOne->id,
                'quantity' => '5.000',
            ]
        )->assertNotFound();

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_foreign_business_location_cannot_receive_stock_through_api(): void
    {
        [$businessOne, $ownerOne] =
            $this->createBusiness('inventory-api-one');

        [$businessTwo, $ownerTwo, $foreignLocation] =
            $this->createBusiness('inventory-api-two');

        $product = $this->createProduct(
            $businessOne,
            $ownerOne
        );

        Sanctum::actingAs($ownerOne);

        $this->postJson(
            "/api/businesses/{$businessOne->id}/inventory/products/{$product->id}/receive",
            [
                'location_id' => $foreignLocation->id,
                'quantity' => '5.000',
            ]
        )->assertNotFound();

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_cashier_can_view_inventory_but_cannot_adjust_or_transfer(): void
    {
        [$business, $owner, $location, $roles] = $this->createBusiness();

        $product = $this->createProduct($business, $owner);

        app(InventoryService::class)->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            '5.000'
        );

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        Sanctum::actingAs($cashier);

        $baseUrl = "/api/businesses/{$business->id}/inventory";

        $this->getJson("{$baseUrl}/balances")
            ->assertOk();

        $this->getJson("{$baseUrl}/locations")
            ->assertOk();

        $this->postJson(
            "{$baseUrl}/products/{$product->id}/adjust",
            [
                'location_id' => $location->id,
                'direction' => 'increase',
                'quantity' => '1.000',
            ]
        )->assertForbidden();

        $this->postJson(
            "{$baseUrl}/products/{$product->id}/transfer",
            [
                'from_location_id' => $location->id,
                'to_location_id' => $location->id + 1,
                'quantity' => '1.000',
            ]
        )->assertForbidden();

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_users_without_inventory_permissions_are_forbidden(): void
    {
        [$business] = $this->createBusiness();

        $restrictedUser = User::factory()->create();

        $restrictedRole = $business->roles()->create([
            'name' => 'Restricted Staff',
            'slug' => 'restricted-inventory-staff',
            'description' => 'No inventory permissions.',
            'is_system' => false,
            'is_default' => false,
        ]);

        $this->attachMember(
            $business,
            $restrictedUser,
            $restrictedRole
        );

        Sanctum::actingAs($restrictedUser);

        $baseUrl = "/api/businesses/{$business->id}/inventory";

        $this->getJson("{$baseUrl}/locations")
            ->assertForbidden();

        $this->postJson("{$baseUrl}/locations", [
            'name' => 'Unauthorized Store',
        ])->assertForbidden();
    }

    public function test_non_members_cannot_access_inventory(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson(
            "/api/businesses/{$business->id}/inventory/balances"
        )->assertForbidden();

        $this->postJson(
            "/api/businesses/{$business->id}/inventory/locations",
            ['name' => 'Unauthorized Store']
        )->assertForbidden();
    }

    public function test_unauthenticated_users_cannot_access_inventory(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct($business, $owner);

        $baseUrl = "/api/businesses/{$business->id}/inventory";

        $this->getJson("{$baseUrl}/locations")
            ->assertUnauthorized();

        $this->getJson("{$baseUrl}/balances")
            ->assertUnauthorized();

        $this->getJson("{$baseUrl}/movements")
            ->assertUnauthorized();

        $this->postJson("{$baseUrl}/locations", [
            'name' => 'Unauthorized Store',
        ])->assertUnauthorized();

        $this->postJson(
            "{$baseUrl}/products/{$product->id}/receive",
            [
                'location_id' => $location->id,
                'quantity' => '1.000',
            ]
        )->assertUnauthorized();
    }

    public function test_inventory_listing_is_scoped_to_the_requested_business(): void
    {
        [$businessOne, $ownerOne, $locationOne] =
            $this->createBusiness('inventory-scope-one');

        [$businessTwo, $ownerTwo, $locationTwo] =
            $this->createBusiness('inventory-scope-two');

        $productOne = $this->createProduct(
            $businessOne,
            $ownerOne
        );

        $productTwo = $this->createProduct(
            $businessTwo,
            $ownerTwo
        );

        $service = app(InventoryService::class);

        $service->receiveStock(
            $ownerOne,
            $businessOne,
            $productOne->id,
            $locationOne->id,
            '5.000'
        );

        $service->receiveStock(
            $ownerTwo,
            $businessTwo,
            $productTwo->id,
            $locationTwo->id,
            '20.000'
        );

        Sanctum::actingAs($ownerOne);

        $this->getJson(
            "/api/businesses/{$businessOne->id}/inventory/balances"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath(
                'data.0.product.id',
                $productOne->id
            )
            ->assertJsonMissing([
                'id' => $productTwo->id,
            ]);
    }

    private function createBusiness(
        string $slug = 'inventory-controller-business'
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

        $location = $this->createLocation(
            $business,
            $owner,
            'Main Store',
            'MAIN',
            true
        );

        return [$business, $owner, $location, $roles];
    }

    private function createProduct(
        Business $business,
        User $owner,
        string $name = 'Wireless Mouse'
    ): Product {
        return app(ProductService::class)->createProduct(
            $owner,
            $business,
            ['name' => $name]
        );
    }

    private function createLocation(
        Business $business,
        User $owner,
        string $name,
        string $code,
        bool $isDefault = false
    ): StockLocation {
        return StockLocation::query()->create([
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => $name,
            'code' => $code,
            'is_default' => $isDefault,
            'status' => 'active',
        ]);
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