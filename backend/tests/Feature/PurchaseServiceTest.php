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
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PurchaseServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_create_purchase_order_with_calculated_totals_and_snapshots(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00', 'UTC'));
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);

        $firstProduct = $this->createProduct(
            $business,
            'Rice 50kg',
            'RICE-50',
            '250.50'
        );

        $secondProduct = $this->createProduct(
            $business,
            'Vegetable Oil',
            'OIL-5',
            '100.00'
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $firstProduct->id,
                    'quantity' => '2.500',
                ],
                [
                    'product_id' => $secondProduct->id,
                    'quantity' => '1.250',
                    'unit_cost' => '120.00',
                ],
            ],
            [
                'order_date' => '2026-12-26',
                'expected_delivery_date' => '2026-12-30',
                'notes' => 'First purchase order.',
            ]
        );

        $this->assertSame(Purchase::STATUS_ORDERED, $purchase->status);
        $this->assertSame(Purchase::PAYMENT_UNPAID, $purchase->payment_status);
        $this->assertSame('NGN', $purchase->currency);
        $this->assertSame('776.25', $purchase->subtotal);
        $this->assertSame('776.25', $purchase->total_amount);
        $this->assertSame('0.00', $purchase->amount_paid);
        $this->assertStringStartsWith('PO-20261226-', $purchase->purchase_number);
        $this->assertSame('First purchase order.', $purchase->notes);
        $this->assertCount(2, $purchase->items);

        $firstItem = $purchase->items->firstWhere(
            'product_id',
            $firstProduct->id
        );

        $secondItem = $purchase->items->firstWhere(
            'product_id',
            $secondProduct->id
        );

        $this->assertSame('Rice 50kg', $firstItem->product_name);
        $this->assertSame('RICE-50', $firstItem->product_sku);
        $this->assertSame('piece', $firstItem->unit);
        $this->assertSame('2.500', $firstItem->quantity_ordered);
        $this->assertSame('0.000', $firstItem->quantity_received);
        $this->assertSame('250.50', $firstItem->unit_cost);
        $this->assertSame('626.25', $firstItem->line_total);

        $this->assertSame('120.00', $secondItem->unit_cost);
        $this->assertSame('150.00', $secondItem->line_total);

        // Product changes must not rewrite historical purchase details.
        $firstProduct->update([
            'name' => 'Updated Rice Name',
            'cost_price' => '999.00',
        ]);

        $firstItem->refresh();

        $this->assertSame('Rice 50kg', $firstItem->product_name);
        $this->assertSame('250.50', $firstItem->unit_cost);

        // An order does not increase inventory before goods are received.
        $this->assertDatabaseCount('stock_balances', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_owner_can_list_and_search_purchase_orders(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier(
            $owner,
            $business,
            'Alpha Wholesale'
        );

        $product = $this->createProduct(
            $business,
            'Flour',
            'FLOUR-01',
            '500.00'
        );

        $service = app(PurchaseService::class);

        $service->createPurchase(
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

        $results = $service->listPurchases(
            $owner,
            $business,
            20,
            Purchase::STATUS_ORDERED,
            Purchase::PAYMENT_UNPAID,
            'Alpha'
        );

        $this->assertSame(1, $results->total());
        $this->assertSame(20, $results->perPage());
        $this->assertSame('Alpha Wholesale', $results->items()[0]->supplier->name);
    }

    public function test_owner_can_retrieve_purchase_details(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Sugar',
            'SUGAR-01',
            '200.00'
        );

        $service = app(PurchaseService::class);

        $created = $service->createPurchase(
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

        $purchase = $service->getPurchase(
            $owner,
            $business,
            $created->id
        );

        $this->assertSame($created->id, $purchase->id);
        $this->assertSame($supplier->id, $purchase->supplier->id);
        $this->assertCount(1, $purchase->items);
        $this->assertSame('Sugar', $purchase->items[0]->product_name);
        $this->assertCount(0, $purchase->receipts);
        $this->assertCount(0, $purchase->payments);
    }

    public function test_purchase_cannot_use_supplier_from_another_business(): void
    {
        [$business, $owner] = $this->createBusiness('first-business');
        [$otherBusiness, $otherOwner] = $this->createBusiness('other-business');

        $foreignSupplier = $this->createSupplier(
            $otherOwner,
            $otherBusiness
        );

        $product = $this->createProduct(
            $business,
            'Local Product',
            'LOCAL-01',
            '100.00'
        );

        try {
            app(PurchaseService::class)->createPurchase(
                $owner,
                $business,
                $foreignSupplier->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1',
                    ],
                ]
            );

            $this->fail('A supplier from another business was accepted.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseCount('purchases', 0);
        }
    }

    public function test_purchase_cannot_include_product_from_another_business(): void
    {
        [$business, $owner] = $this->createBusiness('first-business');
        [$otherBusiness] = $this->createBusiness('other-business');

        $supplier = $this->createSupplier($owner, $business);

        $foreignProduct = $this->createProduct(
            $otherBusiness,
            'Foreign Product',
            'FOREIGN-01',
            '100.00'
        );

        try {
            app(PurchaseService::class)->createPurchase(
                $owner,
                $business,
                $supplier->id,
                [
                    [
                        'product_id' => $foreignProduct->id,
                        'quantity' => '1',
                    ],
                ]
            );

            $this->fail('A product from another business was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
            $this->assertDatabaseCount('purchases', 0);
        }
    }

    public function test_user_without_purchase_permission_cannot_create_order(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        $supplier = $this->createSupplier($owner, $business);

        $product = $this->createProduct(
            $business,
            'Milk',
            'MILK-01',
            '250.00'
        );

        try {
            app(PurchaseService::class)->createPurchase(
                $cashier,
                $business,
                $supplier->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1',
                    ],
                ]
            );

            $this->fail('A cashier unexpectedly created a purchase order.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('purchases', 0);
        }
    }

    public function test_invalid_purchase_quantities_and_unit_costs_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);

        $product = $this->createProduct(
            $business,
            'Beans',
            'BEANS-01',
            '500.00'
        );

        $service = app(PurchaseService::class);

        try {
            $service->createPurchase(
                $owner,
                $business,
                $supplier->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '0',
                    ],
                ]
            );

            $this->fail('Zero quantity was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        try {
            $service->createPurchase(
                $owner,
                $business,
                $supplier->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1',
                        'unit_cost' => '10.999',
                    ],
                ]
            );

            $this->fail('A unit cost with three decimal places was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.unit_cost', $exception->errors());
        }

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_owner_can_record_partial_and_full_purchase_payments(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Payment Product',
            'PAYMENT-01',
            '100.00'
        );

        $service = app(PurchaseService::class);

        $purchase = $service->createPurchase(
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

        $partiallyPaid = $service->recordPayment(
            $owner,
            $business,
            $purchase->id,
            [
                'method' => 'bank_transfer',
                'amount' => '125.50',
                'reference' => 'BANK-001',
                'notes' => 'First supplier payment.',
            ]
        );

        $this->assertSame('125.50', $partiallyPaid->amount_paid);
        $this->assertSame(
            Purchase::PAYMENT_PARTIALLY_PAID,
            $partiallyPaid->payment_status
        );
        $this->assertSame(Purchase::STATUS_ORDERED, $partiallyPaid->status);
        $this->assertCount(1, $partiallyPaid->payments);
        $this->assertSame('bank_transfer', $partiallyPaid->payments[0]->method);
        $this->assertSame('125.50', $partiallyPaid->payments[0]->amount);
        $this->assertSame('BANK-001', $partiallyPaid->payments[0]->reference);
        $this->assertSame($owner->id, $partiallyPaid->payments[0]->recorded_by);

        $fullyPaid = $service->recordPayment(
            $owner,
            $business,
            $purchase->id,
            [
                'method' => 'cash',
                'amount' => '374.50',
            ]
        );

        $this->assertSame('500.00', $fullyPaid->amount_paid);
        $this->assertSame(
            Purchase::PAYMENT_PAID,
            $fullyPaid->payment_status
        );

        // Payment status must not change the goods-received lifecycle.
        $this->assertSame(Purchase::STATUS_ORDERED, $fullyPaid->status);
        $this->assertCount(2, $fullyPaid->payments);
        $this->assertSame('cash', $fullyPaid->payments[1]->method);
        $this->assertSame('374.50', $fullyPaid->payments[1]->amount);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'amount_paid' => '500.00',
            'payment_status' => Purchase::PAYMENT_PAID,
            'status' => Purchase::STATUS_ORDERED,
        ]);

        $this->assertDatabaseCount('purchase_payments', 2);
    }

    public function test_purchase_payment_cannot_exceed_outstanding_balance(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Overpayment Product',
            'OVERPAY-01',
            '100.00'
        );

        $service = app(PurchaseService::class);

        $purchase = $service->createPurchase(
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

        $service->recordPayment(
            $owner,
            $business,
            $purchase->id,
            [
                'method' => 'cash',
                'amount' => '300.00',
            ]
        );

        try {
            $service->recordPayment(
                $owner,
                $business,
                $purchase->id,
                [
                    'method' => 'bank_transfer',
                    'amount' => '200.01',
                ]
            );

            $this->fail('An overpayment was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $purchase->refresh();

        $this->assertSame('300.00', $purchase->amount_paid);
        $this->assertSame(
            Purchase::PAYMENT_PARTIALLY_PAID,
            $purchase->payment_status
        );
        $this->assertDatabaseCount('purchase_payments', 1);
    }

    public function test_user_without_purchase_create_permission_cannot_record_payment(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Restricted Payment Product',
            'RESTRICT-PAY-01',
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

        try {
            app(PurchaseService::class)->recordPayment(
                $cashier,
                $business,
                $purchase->id,
                [
                    'method' => 'cash',
                    'amount' => '50.00',
                ]
            );

            $this->fail('A cashier unexpectedly recorded a purchase payment.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('purchase_payments', 0);
            $this->assertDatabaseHas('purchases', [
                'id' => $purchase->id,
                'amount_paid' => '0.00',
                'payment_status' => Purchase::PAYMENT_UNPAID,
            ]);
        }
    }

    public function test_owner_can_cancel_unreceived_and_unpaid_purchase(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Cancellation Product',
            'CANCEL-01',
            '100.00'
        );

        $service = app(PurchaseService::class);

        $purchase = $service->createPurchase(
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

        $cancelled = $service->cancelPurchase(
            $owner,
            $business,
            $purchase->id
        );

        $this->assertSame(
            Purchase::STATUS_CANCELLED,
            $cancelled->status
        );
        $this->assertSame(
            Purchase::PAYMENT_UNPAID,
            $cancelled->payment_status
        );
        $this->assertSame('0.00', $cancelled->amount_paid);
        $this->assertCount(1, $cancelled->items);
        $this->assertCount(0, $cancelled->receipts);
        $this->assertCount(0, $cancelled->payments);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => Purchase::STATUS_CANCELLED,
        ]);

        $this->assertDatabaseCount('purchase_receipts', 0);
        $this->assertDatabaseCount('purchase_payments', 0);
    }

    public function test_purchase_cannot_be_cancelled_after_goods_are_received(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Received Cancellation Product',
            'CANCEL-RECEIVED-01',
            '100.00'
        );

        $service = app(PurchaseService::class);

        $purchase = $service->createPurchase(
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

        $purchaseItem = $purchase->items->firstOrFail();

        $location = StockLocation::create([
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => 'Cancellation Store',
            'code' => 'CANCEL',
            'is_default' => true,
            'status' => 'active',
        ]);

        $service->recordReceipt(
            $owner,
            $business,
            $purchase->id,
            $location->id,
            [
                [
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => '1.000',
                ],
            ]
        );

        try {
            $service->cancelPurchase(
                $owner,
                $business,
                $purchase->id
            );

            $this->fail('A purchase with received goods was cancelled.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('purchase', $exception->errors());
        }

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => Purchase::STATUS_PARTIALLY_RECEIVED,
        ]);

        $this->assertDatabaseCount('purchase_receipts', 1);
    }

    public function test_purchase_cannot_be_cancelled_after_supplier_payment(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Paid Cancellation Product',
            'CANCEL-PAID-01',
            '100.00'
        );

        $service = app(PurchaseService::class);

        $purchase = $service->createPurchase(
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

        $service->recordPayment(
            $owner,
            $business,
            $purchase->id,
            [
                'method' => 'bank_transfer',
                'amount' => '100.00',
            ]
        );

        try {
            $service->cancelPurchase(
                $owner,
                $business,
                $purchase->id
            );

            $this->fail('A purchase with a supplier payment was cancelled.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('purchase', $exception->errors());
        }

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => Purchase::STATUS_ORDERED,
            'amount_paid' => '100.00',
        ]);

        $this->assertDatabaseCount('purchase_payments', 1);
    }

    public function test_user_without_purchase_cancel_permission_cannot_cancel_order(): void
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Restricted Cancellation Product',
            'CANCEL-RESTRICT-01',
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

        try {
            app(PurchaseService::class)->cancelPurchase(
                $cashier,
                $business,
                $purchase->id
            );

            $this->fail('A cashier unexpectedly cancelled a purchase.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('purchases', [
                'id' => $purchase->id,
                'status' => Purchase::STATUS_ORDERED,
            ]);
        }
    }

    public function test_duplicate_products_in_one_purchase_order_are_rejected(): void
    {
        [$business, $owner] = $this->createBusiness();

        $supplier = $this->createSupplier($owner, $business);
        $product = $this->createProduct(
            $business,
            'Maize',
            'MAIZE-01',
            '150.00'
        );

        $this->expectException(ValidationException::class);

        app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '1',
                ],
                [
                    'product_id' => $product->id,
                    'quantity' => '2',
                ],
            ]
        );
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
