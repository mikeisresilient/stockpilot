<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\PurchaseService;
use App\Services\Business\SupplierService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PurchaseControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_create_purchase_order_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Rice',
            'RICE-01',
            '120.00'
        );

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/purchases",
            [
                'supplier_id' => $supplier->id,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '5.000',
                    ],
                ],
                'order_date' => '2026-12-26',
                'expected_delivery_date' => '2026-12-29',
                'notes' => 'API purchase order test.',
            ]
        )
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Purchase order created successfully.'
            )
            ->assertJsonPath('data.business_id', $business->id)
            ->assertJsonPath('data.supplier_id', $supplier->id)
            ->assertJsonPath('data.status', Purchase::STATUS_ORDERED)
            ->assertJsonPath('data.payment_status', Purchase::PAYMENT_UNPAID)
            ->assertJsonPath('data.subtotal', '600.00')
            ->assertJsonPath('data.total_amount', '600.00')
            ->assertJsonPath('data.amount_paid', '0.00')
            ->assertJsonPath('data.items.0.product_name', 'Rice')
            ->assertJsonPath('data.items.0.product_sku', 'RICE-01')
            ->assertJsonPath('data.items.0.quantity_ordered', '5.000')
            ->assertJsonPath('data.items.0.unit_cost', '120.00')
            ->assertJsonPath('data.items.0.line_total', '600.00');

        $this->assertDatabaseHas('purchases', [
            'business_id' => $business->id,
            'supplier_id' => $supplier->id,
            'created_by' => $owner->id,
            'status' => Purchase::STATUS_ORDERED,
            'total_amount' => '600.00',
        ]);

        $this->assertDatabaseHas('purchase_items', [
            'business_id' => $business->id,
            'product_id' => $product->id,
            'product_name' => 'Rice',
            'quantity_ordered' => '5.000',
        ]);
    }

    public function test_owner_can_list_purchase_orders_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier(
            $owner,
            $business,
            'Alpha Distributors'
        );

        $product = $this->createProduct(
            $business,
            'Flour',
            'FLOUR-01',
            '300.00'
        );

        app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '2',
                ],
            ]
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/purchases?search=Alpha&per_page=10"
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('data.0.supplier.name', 'Alpha Distributors')
            ->assertJsonPath('data.0.status', Purchase::STATUS_ORDERED);
    }

    public function test_owner_can_view_purchase_details_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Sugar',
            'SUGAR-01',
            '450.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '3',
                ],
            ]
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/purchases/{$purchase->id}"
        )
            ->assertOk()
            ->assertJsonPath('data.id', $purchase->id)
            ->assertJsonPath('data.purchase_number', $purchase->purchase_number)
            ->assertJsonPath('data.supplier.name', 'Test Supplier')
            ->assertJsonPath('data.items.0.product_name', 'Sugar')
            ->assertJsonCount(0, 'data.receipts')
            ->assertJsonCount(0, 'data.payments');
    }

    public function test_owner_can_record_partial_goods_receipt_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Rice',
            'RICE-RECEIPT-API',
            '120.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '5.000',
                ],
            ]
        );

        $purchaseItem = $purchase->items()->firstOrFail();
        $location = $this->createStockLocation($business, $owner);

        Sanctum::actingAs($owner);

        $this->postJson(
            "/api/businesses/{$business->id}/purchases/{$purchase->id}/receipts",
            [
                'location_id' => $location->id,
                'items' => [
                    [
                        'purchase_item_id' => $purchaseItem->id,
                        'quantity' => '2.500',
                    ],
                ],
                'supplier_delivery_reference' => 'DN-API-001',
                'notes' => 'First partial delivery.',
            ]
        )
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Purchase goods received successfully.'
            )
            ->assertJsonPath('data.business_id', $business->id)
            ->assertJsonPath('data.purchase_id', $purchase->id)
            ->assertJsonPath('data.location_id', $location->id)
            ->assertJsonPath(
                'data.supplier_delivery_reference',
                'DN-API-001'
            );

        $this->assertDatabaseHas('purchase_receipts', [
            'business_id' => $business->id,
            'purchase_id' => $purchase->id,
            'location_id' => $location->id,
            'supplier_delivery_reference' => 'DN-API-001',
        ]);

        $this->assertDatabaseHas('purchase_receipt_items', [
            'business_id' => $business->id,
            'purchase_id' => $purchase->id,
            'purchase_item_id' => $purchaseItem->id,
            'quantity_received' => '2.500',
        ]);

        $this->assertDatabaseHas('purchase_items', [
            'id' => $purchaseItem->id,
            'quantity_received' => '2.500',
        ]);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => Purchase::STATUS_PARTIALLY_RECEIVED,
        ]);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '2.500',
        ]);
    }

    public function test_cashier_cannot_record_goods_receipts_through_api(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Beans',
            'BEANS-RECEIPT-API',
            '200.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '4.000',
                ],
            ]
        );

        $purchaseItem = $purchase->items()->firstOrFail();
        $location = $this->createStockLocation($business, $owner);

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        Sanctum::actingAs($cashier);

        $this->postJson(
            "/api/businesses/{$business->id}/purchases/{$purchase->id}/receipts",
            [
                'location_id' => $location->id,
                'items' => [
                    [
                        'purchase_item_id' => $purchaseItem->id,
                        'quantity' => '1.000',
                    ],
                ],
            ]
        )->assertForbidden();

        $this->assertDatabaseCount('purchase_receipts', 0);
        $this->assertDatabaseCount('purchase_receipt_items', 0);
    }

    public function test_invalid_goods_receipt_inputs_are_rejected_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Sugar',
            'SUGAR-RECEIPT-API',
            '450.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '3.000',
                ],
            ]
        );

        $purchaseItem = $purchase->items()->firstOrFail();
        $location = $this->createStockLocation($business, $owner);

        Sanctum::actingAs($owner);

        $url = "/api/businesses/{$business->id}/purchases/{$purchase->id}/receipts";

        $this->postJson($url, [
            'items' => [
                [
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => '1.000',
                ],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid('location_id');

        $this->postJson($url, [
            'location_id' => $location->id,
            'items' => [],
        ])
            ->assertUnprocessable()
            ->assertInvalid('items');

        $this->postJson($url, [
            'location_id' => $location->id,
            'items' => [
                [
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => '1.0000',
                ],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid('items.0.quantity');

        $this->assertDatabaseCount('purchase_receipts', 0);
    }

    public function test_owner_can_record_purchase_payment_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'API Payment Product',
            'API-PAY-01',
            '120.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '5',
                ],
            ]
        );

        Sanctum::actingAs($owner);

        $url = "/api/businesses/{$business->id}/purchases/{$purchase->id}/payments";

        $this->postJson($url, [
            'method' => 'bank_transfer',
            'amount' => '200.00',
            'reference' => 'API-BANK-001',
            'notes' => 'API supplier payment.',
        ])
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Purchase payment recorded successfully.'
            )
            ->assertJsonPath('data.id', $purchase->id)
            ->assertJsonPath('data.amount_paid', '200.00')
            ->assertJsonPath(
                'data.payment_status',
                Purchase::PAYMENT_PARTIALLY_PAID
            )
            ->assertJsonPath('data.status', Purchase::STATUS_ORDERED)
            ->assertJsonPath('data.payments.0.method', 'bank_transfer')
            ->assertJsonPath('data.payments.0.amount', '200.00')
            ->assertJsonPath('data.payments.0.reference', 'API-BANK-001');

        $this->assertDatabaseHas('purchase_payments', [
            'business_id' => $business->id,
            'purchase_id' => $purchase->id,
            'recorded_by' => $owner->id,
            'method' => 'bank_transfer',
            'amount' => '200.00',
            'reference' => 'API-BANK-001',
        ]);

        // The outstanding balance is 400.00. An overpayment must fail.
        $this->postJson($url, [
            'method' => 'cash',
            'amount' => '400.01',
        ])
            ->assertUnprocessable()
            ->assertInvalid('amount');

        $this->assertDatabaseCount('purchase_payments', 1);
        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'amount_paid' => '200.00',
            'payment_status' => Purchase::PAYMENT_PARTIALLY_PAID,
        ]);
    }

    public function test_cashier_cannot_record_purchase_payment_through_api(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Restricted API Payment Product',
            'API-RESTRICT-PAY-01',
            '100.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '2',
                ],
            ]
        );

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        Sanctum::actingAs($cashier);

        $this->postJson(
            "/api/businesses/{$business->id}/purchases/{$purchase->id}/payments",
            [
                'method' => 'cash',
                'amount' => '50.00',
            ]
        )->assertForbidden();

        $this->assertDatabaseCount('purchase_payments', 0);
        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'amount_paid' => '0.00',
            'payment_status' => Purchase::PAYMENT_UNPAID,
        ]);
    }

    public function test_invalid_purchase_payment_inputs_are_rejected_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Invalid API Payment Product',
            'API-INVALID-PAY-01',
            '100.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '2',
                ],
            ]
        );

        Sanctum::actingAs($owner);

        $url = "/api/businesses/{$business->id}/purchases/{$purchase->id}/payments";

        $this->postJson($url, [
            'method' => 'cheque',
            'amount' => '10.00',
        ])
            ->assertUnprocessable()
            ->assertInvalid('method');

        $this->postJson($url, [
            'method' => 'cash',
            'amount' => '10.999',
        ])
            ->assertUnprocessable()
            ->assertInvalid('amount');

        $this->postJson($url, [
            'method' => 'cash',
            'amount' => '0.00',
        ])
            ->assertUnprocessable()
            ->assertInvalid('amount');

        $this->assertDatabaseCount('purchase_payments', 0);
    }

    public function test_owner_can_cancel_purchase_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'API Cancellation Product',
            'API-CANCEL-01',
            '150.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '2',
                ],
            ]
        );

        Sanctum::actingAs($owner);

        $this->patchJson(
            "/api/businesses/{$business->id}/purchases/{$purchase->id}/cancel"
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Purchase order cancelled successfully.'
            )
            ->assertJsonPath(
                'data.status',
                Purchase::STATUS_CANCELLED
            )
            ->assertJsonPath(
                'data.payment_status',
                Purchase::PAYMENT_UNPAID
            );

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => Purchase::STATUS_CANCELLED,
        ]);
    }

    public function test_cashier_cannot_cancel_purchase_through_api(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Restricted API Cancellation Product',
            'API-CANCEL-RESTRICT-01',
            '100.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '2',
                ],
            ]
        );

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        Sanctum::actingAs($cashier);

        $this->patchJson(
            "/api/businesses/{$business->id}/purchases/{$purchase->id}/cancel"
        )->assertForbidden();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => Purchase::STATUS_ORDERED,
        ]);
    }

    public function test_cashier_cannot_access_purchase_endpoints(): void
    {
        [$business, , $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        Sanctum::actingAs($cashier);

        $baseUrl = "/api/businesses/{$business->id}/purchases";

        $this->getJson($baseUrl)->assertForbidden();

        $this->postJson($baseUrl, [
            'supplier_id' => 1,
            'items' => [],
        ])->assertForbidden();
    }

    public function test_non_members_cannot_access_purchase_endpoints(): void
    {
        [$business] = $this->createBusiness();

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $baseUrl = "/api/businesses/{$business->id}/purchases";

        $this->getJson($baseUrl)->assertForbidden();

        $this->postJson($baseUrl, [
            'supplier_id' => 1,
            'items' => [],
        ])->assertForbidden();
    }

    public function test_unauthenticated_users_cannot_access_purchase_endpoints(): void
    {
        [$business] = $this->createBusiness();

        $baseUrl = "/api/businesses/{$business->id}/purchases";

        $this->getJson($baseUrl)->assertUnauthorized();

        $this->postJson($baseUrl, [
            'supplier_id' => 1,
            'items' => [],
        ])->assertUnauthorized();
    }

    public function test_invalid_purchase_order_inputs_are_rejected_through_api(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Beans',
            'BEANS-01',
            '200.00'
        );

        Sanctum::actingAs($owner);

        $baseUrl = "/api/businesses/{$business->id}/purchases";

        $this->postJson($baseUrl, [
            'supplier_id' => $supplier->id,
            'items' => [],
        ])
            ->assertUnprocessable()
            ->assertInvalid('items');

        $this->postJson($baseUrl, [
            'supplier_id' => $supplier->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => '1',
                    'unit_cost' => '10.999',
                ],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid('items.0.unit_cost');

        $this->postJson($baseUrl, [
            'supplier_id' => $supplier->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => '1',
                ],
            ],
            'order_date' => '26-12-2026',
        ])
            ->assertUnprocessable()
            ->assertInvalid('order_date');

        $this->getJson("{$baseUrl}?status=invalid")
            ->assertUnprocessable()
            ->assertInvalid('status');

        $this->getJson("{$baseUrl}?per_page=101")
            ->assertUnprocessable()
            ->assertInvalid('per_page');

        $this->assertDatabaseCount('purchases', 0);
    }

    private function createStockLocation(
        Business $business,
        User $owner
    ): StockLocation {
        return StockLocation::create([
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Main Store',
            'code' => 'MAIN',
            'is_default' => true,
            'status' => 'active',
        ]);
    }

    private function createBusiness(
        string $slug = 'test-business'
    ): array {
        $owner = User::factory()->create();

        $business = $owner->createdBusinesses()->create([
            'name' => 'Store '.$slug,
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

    private function createSupplier(
        User $owner,
        Business $business,
        string $name = 'Test Supplier'
    ): Supplier {
        return app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => $name]
        );
    }

    private function createProduct(
        Business $business,
        string $name,
        string $sku,
        string $costPrice
    ): Product {
        return Product::create([
            'business_id' => $business->id,
            'name' => $name,
            'sku' => $sku,
            'unit' => 'piece',
            'cost_price' => $costPrice,
            'selling_price' => '0.00',
            'status' => Product::STATUS_ACTIVE,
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
