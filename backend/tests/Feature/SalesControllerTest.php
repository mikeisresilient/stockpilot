<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\InventoryService;
use App\Services\Business\ProductService;
use App\Services\Business\SalesService;
use App\Services\Business\CustomerService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_cashier_can_complete_sale_through_api(): void
    {
        [$business, $owner, $location, $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        $product = $this->createProduct(
            $business,
            $owner,
            'Wireless Mouse',
            '12.50',
            '7.25'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        Sanctum::actingAs($cashier);

        $this->postJson(
            "/api/businesses/{$business->id}/sales",
            [
                'location_id' => $location->id,
                'customer_name' => 'Ada Customer',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '2.000',
                    ],
                ],
                'payments' => [
                    [
                        'method' => 'cash',
                        'amount' => '25.00',
                        'tendered_amount' => '30.00',
                    ],
                ],
            ]
        )
            ->assertCreated()
            ->assertJsonPath('message', 'Sale completed successfully.')
            ->assertJsonPath('data.status', Sale::STATUS_COMPLETED)
            ->assertJsonPath('data.payment_status', Sale::PAYMENT_PAID)
            ->assertJsonPath('data.customer_name', 'Ada Customer')
            ->assertJsonPath('data.subtotal', '25.00')
            ->assertJsonPath('data.total_amount', '25.00')
            ->assertJsonPath('data.amount_paid', '25.00')
            ->assertJsonPath('data.items.0.product_name', 'Wireless Mouse')
            ->assertJsonPath('data.items.0.unit_price', '12.50')
            ->assertJsonPath('data.payments.0.change_amount', '5.00');

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '3.000',
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $business->id,
            'product_id' => $product->id,
            'type' => 'sale',
            'quantity' => '2.000',
        ]);
    }

    public function test_owner_can_list_and_search_business_sales(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'Test Product',
            '20.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '10.000'
        );

        $this->createSaleFor(
            $owner,
            $business,
            $location,
            $product,
            '1.000',
            ['customer_name' => 'Alice Customer']
        );

        $this->createSaleFor(
            $owner,
            $business,
            $location,
            $product,
            '1.000',
            ['customer_name' => 'Bob Customer']
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/sales?search=Alice&payment_status=unpaid&per_page=1"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.customer_name', 'Alice Customer');
    }

    public function test_cashier_can_only_list_and_view_own_sales(): void
    {
        [$business, $owner, $location, $roles] = $this->createBusiness();

        $firstCashier = User::factory()->create();
        $secondCashier = User::factory()->create();

        $this->attachMember(
            $business,
            $firstCashier,
            $roles['cashier']
        );

        $this->attachMember(
            $business,
            $secondCashier,
            $roles['cashier']
        );

        $product = $this->createProduct(
            $business,
            $owner,
            'Shared Product',
            '30.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '10.000'
        );

        $firstSale = $this->createSaleFor(
            $firstCashier,
            $business,
            $location,
            $product,
            '1.000',
            ['customer_name' => 'First Cashier Customer']
        );

        $secondSale = $this->createSaleFor(
            $secondCashier,
            $business,
            $location,
            $product,
            '1.000',
            ['customer_name' => 'Second Cashier Customer']
        );

        Sanctum::actingAs($firstCashier);

        $this->getJson("/api/businesses/{$business->id}/sales")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath(
                'data.0.id',
                $firstSale->id
            );

        $this->getJson(
            "/api/businesses/{$business->id}/sales/{$firstSale->id}"
        )->assertOk()
            ->assertJsonPath(
                'data.customer_name',
                'First Cashier Customer'
            );

        $this->getJson(
            "/api/businesses/{$business->id}/sales/{$secondSale->id}"
        )->assertNotFound();
    }

    public function test_owner_can_record_additional_sale_payment_through_api(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'Payment Product',
            '40.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        $sale = $this->createSaleFor(
            $owner,
            $business,
            $location,
            $product,
            '1.000'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/sales/{$sale->id}/payments",
            [
                'method' => 'bank_transfer',
                'amount' => '40.00',
                'reference' => 'TRANSFER-001',
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Sale payment recorded successfully.'
            )
            ->assertJsonPath('data.amount_paid', '40.00')
            ->assertJsonPath(
                'data.payment_status',
                Sale::PAYMENT_PAID
            )
            ->assertJsonPath(
                'data.payments.0.reference',
                'TRANSFER-001'
            );

        $this->assertDatabaseCount('sale_payments', 1);
    }

    public function test_duplicate_sale_items_are_rejected_by_api(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'Duplicate Product',
            '10.00'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/sales",
            [
                'location_id' => $location->id,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                    [
                        'product_id' => $product->id,
                        'quantity' => '2.000',
                    ],
                ],
            ]
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.1.product_id']);

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
    }

    public function test_non_member_cannot_access_business_sales(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson(
            "/api/businesses/{$business->id}/sales"
        )->assertForbidden();
    }

    public function test_unauthenticated_users_cannot_access_sales(): void
    {
        [$business] = $this->createBusiness();

        $this->getJson(
            "/api/businesses/{$business->id}/sales"
        )->assertUnauthorized();

        $this->postJson(
            "/api/businesses/{$business->id}/sales",
            []
        )->assertUnauthorized();
    }

    public function test_cashier_cannot_apply_sale_discount_through_api(): void
    {
        [$business, $owner, $location, $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        $product = $this->createProduct(
            $business,
            $owner,
            'API Discount Product',
            '100.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        Sanctum::actingAs($cashier);

        $this->postJson(
            "/api/businesses/{$business->id}/sales",
            [
                'location_id' => $location->id,
                'discount_amount' => '10.00',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
            ]
        )->assertForbidden();

        $this->assertDatabaseCount('sales', 0);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
        ]);
    }

    public function test_api_rejects_client_supplied_tax_amount(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'API Tax Product',
            '100.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/sales",
            [
                'location_id' => $location->id,
                'tax_amount' => '7.50',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
            ]
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tax_amount');

        $this->assertDatabaseCount('sales', 0);
    }
    public function test_cashier_can_complete_sale_with_registered_customer_through_api(): void
    {
        [$business, $owner, $location, $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        $product = $this->createProduct(
            $business,
            $owner,
            'Registered Customer Product',
            '25.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            [
                'name' => 'Ada Lovelace',
                'phone' => '08012345678',
                'email' => 'ada@example.com',
            ]
        );

        Sanctum::actingAs($cashier);

        $this->postJson(
            "/api/businesses/{$business->id}/sales",
            [
                'location_id' => $location->id,
                'customer_id' => $customer->id,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
            ]
        )
            ->assertCreated()
            ->assertJsonPath('message', 'Sale completed successfully.')
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.customer_name', 'Ada Lovelace')
            ->assertJsonPath('data.customer_phone', '08012345678')
            ->assertJsonPath('data.customer_email', 'ada@example.com')
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.customer.name', 'Ada Lovelace');

        $this->assertDatabaseHas('sales', [
            'business_id' => $business->id,
            'customer_id' => $customer->id,
            'customer_name' => 'Ada Lovelace',
            'customer_phone' => '08012345678',
            'customer_email' => 'ada@example.com',
        ]);
    }

    public function test_sale_api_rejects_customer_from_another_business(): void
    {
        [$businessOne, $ownerOne, $location] = $this->createBusiness();

        [$businessTwo, $ownerTwo] = $this->createBusiness();

        $product = $this->createProduct(
            $businessOne,
            $ownerOne,
            'Business One Product',
            '25.00'
        );

        $this->receiveStock(
            $ownerOne,
            $businessOne,
            $product,
            $location,
            '5.000'
        );

        $customer = app(CustomerService::class)->createCustomer(
            $ownerTwo,
            $businessTwo,
            ['name' => 'Foreign Customer']
        );

        Sanctum::actingAs($ownerOne);

        $this->postJson(
            "/api/businesses/{$businessOne->id}/sales",
            [
                'location_id' => $location->id,
                'customer_id' => $customer->id,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
            ]
        )->assertNotFound();

        $this->assertDatabaseCount('sales', 0);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $businessOne->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
        ]);
    }

    public function test_sale_api_rejects_manual_customer_details_with_registered_customer_id(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        $product = $this->createProduct(
            $business,
            $owner,
            'Customer Validation Product',
            '25.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/sales",
            [
                'location_id' => $location->id,
                'customer_id' => $customer->id,
                'customer_name' => 'Different Customer',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
            ]
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_name');

        $this->assertDatabaseCount('sales', 0);
    }
    private function createBusiness(): array
    {
        $owner = User::factory()->create();

        $business = $owner->createdBusinesses()->create([
            'name' => 'StockPilot Sales Test Store',
            'slug' => 'sales-test-' . uniqid(),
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
        string $name,
        string $sellingPrice,
        string $costPrice = '0.00'
    ): Product {
        $product = app(ProductService::class)->createProduct(
            $owner,
            $business,
            ['name' => $name]
        );

        $product->update([
            'selling_price' => $sellingPrice,
            'cost_price' => $costPrice,
        ]);

        return $product->fresh();
    }

    private function receiveStock(
        User $owner,
        Business $business,
        Product $product,
        StockLocation $location,
        string $quantity
    ): void {
        app(InventoryService::class)->receiveStock(
            $owner,
            $business,
            $product->id,
            $location->id,
            $quantity
        );
    }

    private function createSaleFor(
        User $actor,
        Business $business,
        StockLocation $location,
        Product $product,
        string $quantity,
        array $options = []
    ): Sale {
        return app(SalesService::class)->createSale(
            $actor,
            $business,
            $location->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                ],
            ],
            $options
        );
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