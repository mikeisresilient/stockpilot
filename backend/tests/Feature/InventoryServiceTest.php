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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_receive_fractional_stock_and_record_movement(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        $result = app(InventoryService::class)->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            '10.375',
            'PO-001',
            'Initial stock receipt'
        );

        $this->assertSame('10.375', $result['balance']->quantity);
        $this->assertSame('10.375', $result['movement']->quantity);
        $this->assertSame('0.000', $result['movement']->quantity_before);
        $this->assertSame('10.375', $result['movement']->quantity_after);
        $this->assertSame('receipt', $result['movement']->type);
        $this->assertSame('PO-001', $result['movement']->reference);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '10.375',
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $business->id,
            'product_id' => $product->id,
            'created_by' => $owner->id,
            'type' => 'receipt',
            'quantity' => '10.375',
        ]);
    }

    public function test_stock_adjustments_increase_and_decrease_quantity_correctly(): void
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

        $decrease = $service->adjustStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            'decrease',
            '2.125',
            'ADJ-001'
        );

        $this->assertSame('7.875', $decrease['balance']->quantity);
        $this->assertSame(
            'adjustment_out',
            $decrease['movement']->type
        );

        $increase = $service->adjustStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            'increase',
            '1.125',
            'ADJ-002'
        );

        $this->assertSame('9.000', $increase['balance']->quantity);
        $this->assertSame(
            'adjustment_in',
            $increase['movement']->type
        );

        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_adjustment_cannot_create_negative_stock(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        $service = app(InventoryService::class);

        $service->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            '2.000'
        );

        $this->expectValidationException(function () use (
            $service,
            $owner,
            $business,
            $product,
            $location
        ): void {
            $service->adjustStock(
                $owner,
                $business,
                $product->id,
                $location->id,
                'decrease',
                '3.000'
            );
        });

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '2.000',
        ]);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_owner_can_transfer_stock_between_locations(): void
    {
        [$business, $owner, $source] = $this->createBusiness();

        $destination = $this->createLocation(
            $business,
            $owner,
            'Second Store',
            'STORE-2'
        );

        $product = $this->createProduct($business, $owner);
        $service = app(InventoryService::class);

        $service->receiveStock(
            $owner,
            $business,
            $product->id,
            $source->id,
            '10.000'
        );

        $result = $service->transferStock(
            $owner,
            $business,
            $product->id,
            $source->id,
            $destination->id,
            '3.125',
            'TRANSFER-001'
        );

        $this->assertSame('6.875', $result['from_balance']->quantity);
        $this->assertSame('3.125', $result['to_balance']->quantity);

        $this->assertSame(
            'transfer_out',
            $result['movements'][0]->type
        );

        $this->assertSame(
            'transfer_in',
            $result['movements'][1]->type
        );

        $this->assertNotEmpty($result['transfer_id']);

        $this->assertSame(
            $result['transfer_id'],
            $result['movements'][0]->transfer_id
        );

        $this->assertSame(
            $result['transfer_id'],
            $result['movements'][1]->transfer_id
        );

        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_insufficient_transfer_rolls_back_both_balances_and_movements(): void
    {
        [$business, $owner, $source] = $this->createBusiness();

        $destination = $this->createLocation(
            $business,
            $owner,
            'Second Store',
            'STORE-2'
        );

        $product = $this->createProduct($business, $owner);
        $service = app(InventoryService::class);

        $service->receiveStock(
            $owner,
            $business,
            $product->id,
            $source->id,
            '1.000'
        );

        $this->expectValidationException(function () use (
            $service,
            $owner,
            $business,
            $product,
            $source,
            $destination
        ): void {
            $service->transferStock(
                $owner,
                $business,
                $product->id,
                $source->id,
                $destination->id,
                '5.000'
            );
        });

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $source->id,
            'product_id' => $product->id,
            'quantity' => '1.000',
        ]);

        // Destination balance creation must also roll back.
        $this->assertDatabaseMissing('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $destination->id,
            'product_id' => $product->id,
        ]);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_transfer_to_the_same_location_is_rejected(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        $this->expectValidationException(function () use (
            $owner,
            $business,
            $location,
            $product
        ): void {
            app(InventoryService::class)->transferStock(
                $owner,
                $business,
                $product->id,
                $location->id,
                $location->id,
                '1.000'
            );
        });

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_low_stock_threshold_and_filter_work_correctly(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct($business, $owner);
        $anotherProduct = $this->createProduct(
            $business,
            $owner,
            'Wireless Keyboard'
        );

        $service = app(InventoryService::class);

        $service->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            '4.500'
        );

        $service->receiveStock(
            $owner,
            $business,
            $anotherProduct->id,
            $location->id,
            '20.000'
        );

        $updatedBalance = $service->updateReorderLevel(
            $owner,
            $business,
            $product->id,
            $location->id,
            '5.250'
        );

        $this->assertSame('5.250', $updatedBalance->reorder_level);

        $lowStock = $service->listBalances(
            $owner,
            $business,
            20,
            null,
            null,
            true
        );

        $this->assertSame(1, $lowStock->total());
        $this->assertSame(
            $product->id,
            $lowStock->items()[0]->product_id
        );
    }

    public function test_location_names_and_codes_are_unique_within_a_business(): void
    {
        [$business, $owner] = $this->createBusiness();

        $service = app(InventoryService::class);

        $this->expectValidationException(function () use (
            $service,
            $owner,
            $business
        ): void {
            $service->createLocation($owner, $business, [
                'name' => 'Main Store',
                'code' => 'OTHER',
            ]);
        });

        $this->expectValidationException(function () use (
            $service,
            $owner,
            $business
        ): void {
            $service->createLocation($owner, $business, [
                'name' => 'Another Store',
                'code' => 'MAIN',
            ]);
        });

        $this->assertDatabaseCount('stock_locations', 1);
    }

    public function test_cashier_can_view_stock_but_cannot_adjust_or_transfer(): void
    {
        [$business, $owner, $location, $roles] = $this->createBusiness();

        $product = $this->createProduct($business, $owner);
        $service = app(InventoryService::class);

        $service->receiveStock(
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

        $balances = $service->listBalances(
            $cashier,
            $business
        );

        $this->assertSame(1, $balances->total());

        try {
            $service->adjustStock(
                $cashier,
                $business,
                $product->id,
                $location->id,
                'increase',
                '1.000'
            );

            $this->fail('Cashier should not be allowed to adjust stock.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('stock_movements', 1);
        }

        $this->expectAuthorizationException(function () use (
            $service,
            $cashier,
            $business,
            $product,
            $location
        ): void {
            $service->transferStock(
                $cashier,
                $business,
                $product->id,
                $location->id,
                $location->id + 1,
                '1.000'
            );
        });
    }

    public function test_non_members_cannot_view_inventory(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        $this->expectAuthorizationException(function () use (
            $outsider,
            $business
        ): void {
            app(InventoryService::class)->listLocations(
                $outsider,
                $business
            );
        });
    }

    public function test_product_from_another_business_cannot_receive_stock(): void
    {
        [$businessOne, $ownerOne, $locationOne] =
            $this->createBusiness('inventory-business-one');

        [$businessTwo, $ownerTwo] =
            $this->createBusiness('inventory-business-two');

        $foreignProduct = $this->createProduct(
            $businessTwo,
            $ownerTwo
        );

        $this->expectNotFoundException(function () use (
            $ownerOne,
            $businessOne,
            $locationOne,
            $foreignProduct
        ): void {
            app(InventoryService::class)->receiveStock(
                $ownerOne,
                $businessOne,
                $foreignProduct->id,
                $locationOne->id,
                '5.000'
            );
        });

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_location_from_another_business_cannot_receive_stock(): void
    {
        [$businessOne, $ownerOne] =
            $this->createBusiness('inventory-business-one');

        [$businessTwo, $ownerTwo] =
            $this->createBusiness('inventory-business-two');

        $product = $this->createProduct($businessOne, $ownerOne);
        $foreignLocation = StockLocation::query()
            ->where('business_id', $businessTwo->id)
            ->firstOrFail();

        $this->expectNotFoundException(function () use (
            $ownerOne,
            $businessOne,
            $product,
            $foreignLocation
        ): void {
            app(InventoryService::class)->receiveStock(
                $ownerOne,
                $businessOne,
                $product->id,
                $foreignLocation->id,
                '5.000'
            );
        });

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_invalid_quantities_are_rejected(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        $service = app(InventoryService::class);

        foreach ([
            '0',
            '0.000',
            '-1.000',
            '1.1234',
            '100000000000',
        ] as $quantity) {
            $this->expectValidationException(function () use (
                $service,
                $owner,
                $business,
                $product,
                $location,
                $quantity
            ): void {
                $service->receiveStock(
                    $owner,
                    $business,
                    $product->id,
                    $location->id,
                    $quantity
                );
            });
        }

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stock_cannot_exceed_decimal_column_capacity(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct($business, $owner);

        $service = app(InventoryService::class);

        $service->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            '99999999999.999'
        );

        $this->expectValidationException(function () use (
            $service,
            $owner,
            $business,
            $product,
            $location
        ): void {
            $service->receiveStock(
                $owner,
                $business,
                $product->id,
                $location->id,
                '0.001'
            );
        });

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '99999999999.999',
        ]);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_movement_history_can_be_filtered_by_product_and_type(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct($business, $owner);
        $anotherProduct = $this->createProduct(
            $business,
            $owner,
            'Wireless Keyboard'
        );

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

        $service->receiveStock(
            $owner,
            $business,
            $anotherProduct->id,
            $location->id,
            '20.000'
        );

        $movements = $service->listMovements(
            $owner,
            $business,
            20,
            [
                'product_id' => $product->id,
                'type' => 'adjustment_out',
            ]
        );

        $this->assertSame(1, $movements->total());
        $this->assertSame(
            'adjustment_out',
            $movements->items()[0]->type
        );
        $this->assertSame(
            $product->id,
            $movements->items()[0]->product_id
        );
    }

    private function createBusiness(
        string $slug = 'inventory-test-business'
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

        $location = StockLocation::query()->create([
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Main Store',
            'code' => 'MAIN',
            'is_default' => true,
            'status' => 'active',
        ]);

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
        string $code
    ): StockLocation {
        return app(InventoryService::class)->createLocation(
            $owner,
            $business,
            [
                'name' => $name,
                'code' => $code,
            ]
        );
    }

    private function attachMember(
        Business $business,
        User $user,
        Role $role,
        string $status = 'active'
    ): void {
        $business->users()->attach($user->id, [
            'role_id' => $role->id,
            'status' => $status,
            'joined_at' => now(),
        ]);
    }

    private function expectValidationException(
        callable $callback
    ): void {
        try {
            $callback();
            $this->fail('Expected a validation exception.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    private function expectAuthorizationException(
        callable $callback
    ): void {
        try {
            $callback();
            $this->fail('Expected an authorization exception.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    private function expectNotFoundException(
        callable $callback
    ): void {
        try {
            $callback();
            $this->fail('Expected a not-found exception.');
        } catch (ModelNotFoundException) {
            $this->assertTrue(true);
        }
    }
}