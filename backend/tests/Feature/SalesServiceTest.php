<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\InventoryService;
use App\Services\Business\ProductService;
use App\Services\Business\SalesService;
use App\Services\Business\CustomerService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_create_sale_and_deduct_stock_atomically(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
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

        $sale = app(SalesService::class)->createSale(
            $owner,
            $business,
            $location->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '2.000',
                    // Client-supplied price must never be trusted.
                    'unit_price' => '0.01',
                ],
            ],
            [
                'customer_name' => 'Ada Customer',
                'customer_phone' => '08012345678',
                'payments' => [
                    [
                        'method' => 'cash',
                        'amount' => '25.00',
                        'tendered_amount' => '30.00',
                    ],
                ],
            ]
        );

        $this->assertSame(Sale::STATUS_COMPLETED, $sale->status);
        $this->assertSame(Sale::PAYMENT_PAID, $sale->payment_status);
        $this->assertSame('NGN', $sale->currency);
        $this->assertSame('25.00', $sale->subtotal);
        $this->assertSame('25.00', $sale->total_amount);
        $this->assertSame('25.00', $sale->amount_paid);
        $this->assertSame('Ada Customer', $sale->customer_name);
        $this->assertSame('Wireless Mouse', $sale->items->first()->product_name);

        $item = $sale->items->first();

        $this->assertSame('12.50', $item->unit_price);
        $this->assertSame('7.25', $item->unit_cost);
        $this->assertSame('2.000', $item->quantity);
        $this->assertSame('25.00', $item->line_total);

        $payment = $sale->payments->first();

        $this->assertSame('cash', $payment->method);
        $this->assertSame('25.00', $payment->amount);
        $this->assertSame('30.00', $payment->tendered_amount);
        $this->assertSame('5.00', $payment->change_amount);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '3.000',
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'type' => 'sale',
            'quantity' => '2.000',
            'quantity_before' => '5.000',
            'quantity_after' => '3.000',
            'reference' => $sale->sale_number,
        ]);
    }

    public function test_sale_supports_split_payments_and_later_payment_collection(): void
    {
        [$business, $owner, $location] = $this->createBusiness();
        $product = $this->createProduct(
            $business,
            $owner,
            'Keyboard',
            '50.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        $service = app(SalesService::class);

        $sale = $service->createSale(
            $owner,
            $business,
            $location->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '2.000',
                ],
            ],
            [
                'payments' => [
                    [
                        'method' => 'cash',
                        'amount' => '30.00',
                        'tendered_amount' => '30.00',
                    ],
                    [
                        'method' => 'bank_transfer',
                        'amount' => '40.00',
                    ],
                ],
            ]
        );

        $this->assertSame('100.00', $sale->total_amount);
        $this->assertSame('70.00', $sale->amount_paid);
        $this->assertSame(
            Sale::PAYMENT_PARTIALLY_PAID,
            $sale->payment_status
        );
        $this->assertCount(2, $sale->payments);

        $sale = $service->recordPayment(
            $owner,
            $business,
            $sale->id,
            [
                'method' => 'card',
                'amount' => '30.00',
            ]
        );

        $this->assertSame('100.00', $sale->amount_paid);
        $this->assertSame(Sale::PAYMENT_PAID, $sale->payment_status);
        $this->assertCount(3, $sale->payments);

        $this->assertDatabaseCount('sale_payments', 3);
    }

    public function test_insufficient_stock_rolls_back_entire_sale(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $firstProduct = $this->createProduct(
            $business,
            $owner,
            'First Product',
            '10.00'
        );

        $secondProduct = $this->createProduct(
            $business,
            $owner,
            'Second Product',
            '20.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $firstProduct,
            $location,
            '5.000'
        );

        // The second product has no stock.
        $this->expectValidationException(function () use (
            $owner,
            $business,
            $location,
            $firstProduct,
            $secondProduct
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $firstProduct->id,
                        'quantity' => '2.000',
                    ],
                    [
                        'product_id' => $secondProduct->id,
                        'quantity' => '1.000',
                    ],
                ],
                [
                    'payments' => [
                        [
                            'method' => 'cash',
                            'amount' => '40.00',
                        ],
                    ],
                ]
            );
        });

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertDatabaseCount('sale_payments', 0);

        // The initial stock receipt remains, but sale movement is rolled back.
        $this->assertDatabaseCount('stock_movements', 1);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $firstProduct->id,
            'quantity' => '5.000',
        ]);
    }

    public function test_cashier_can_create_sale_without_inventory_adjust_permission(): void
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
            'Cashier Product',
            '15.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '10.000'
        );

        $sale = app(SalesService::class)->createSale(
            $cashier,
            $business,
            $location->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '1.000',
                ],
            ],
            [
                'payments' => [
                    [
                        'method' => 'cash',
                        'amount' => '15.00',
                    ],
                ],
            ]
        );

        $this->assertSame($cashier->id, $sale->created_by);
        $this->assertSame('15.00', $sale->total_amount);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '9.000',
        ]);
    }

    public function test_foreign_business_product_cannot_be_sold(): void
    {
        [$business, $owner, $location] = $this->createBusiness(
            'first-sales-business'
        );

        [$otherBusiness, $otherOwner] = $this->createBusiness(
            'second-sales-business'
        );

        $foreignProduct = $this->createProduct(
            $otherBusiness,
            $otherOwner,
            'Foreign Product',
            '10.00'
        );

        $this->expectNotFoundException(function () use (
            $owner,
            $business,
            $location,
            $foreignProduct
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $foreignProduct->id,
                        'quantity' => '1.000',
                    ],
                ]
            );
        });

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_cashier_cannot_record_payment_for_another_cashiers_sale(): void
    {
        [$business, $owner, $location, $roles] = $this->createBusiness();

        $firstCashier = User::factory()->create();
        $secondCashier = User::factory()->create();

        $this->attachMember($business, $firstCashier, $roles['cashier']);
        $this->attachMember($business, $secondCashier, $roles['cashier']);

        $product = $this->createProduct(
            $business,
            $owner,
            'Payment Privacy Product',
            '50.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        $sale = app(SalesService::class)->createSale(
            $firstCashier,
            $business,
            $location->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '1.000',
                ],
            ]
        );

        $this->expectNotFoundException(function () use (
            $secondCashier,
            $business,
            $sale
        ): void {
            app(SalesService::class)->recordPayment(
                $secondCashier,
                $business,
                $sale->id,
                [
                    'method' => 'cash',
                    'amount' => '50.00',
                ]
            );
        });

        $this->assertDatabaseCount('sale_payments', 0);
    }

    public function test_duplicate_products_and_invalid_quantities_are_rejected(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'Validation Product',
            '10.00'
        );

        $this->expectValidationException(function () use (
            $owner,
            $business,
            $location,
            $product
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                    [
                        'product_id' => $product->id,
                        'quantity' => '2.000',
                    ],
                ]
            );
        });

        $this->expectValidationException(function () use (
            $owner,
            $business,
            $location,
            $product
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => 1.5,
                    ],
                ]
            );
        });

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_payment_cannot_exceed_sale_total(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'Overpayment Product',
            '20.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        $this->expectValidationException(function () use (
            $owner,
            $business,
            $location,
            $product
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
                [
                    'payments' => [
                        [
                            'method' => 'cash',
                            'amount' => '25.00',
                            'tendered_amount' => '30.00',
                        ],
                    ],
                ]
            );
        });

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_payments', 0);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
        ]);
    }

    public function test_owner_can_apply_sale_discount(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'Discount Product',
            '100.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        $sale = app(SalesService::class)->createSale(
            $owner,
            $business,
            $location->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '1.000',
                ],
            ],
            [
                'discount_amount' => '10.00',
                'payments' => [
                    [
                        'method' => 'cash',
                        'amount' => '90.00',
                    ],
                ],
            ]
        );

        $this->assertSame('100.00', $sale->subtotal);
        $this->assertSame('10.00', $sale->discount_amount);
        $this->assertSame('0.00', $sale->tax_amount);
        $this->assertSame('90.00', $sale->total_amount);
        $this->assertSame('90.00', $sale->amount_paid);
    }

    public function test_cashier_cannot_apply_sale_discount(): void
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
            'Cashier Discount Product',
            '100.00'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        $this->expectAuthorizationException(function () use (
            $cashier,
            $business,
            $location,
            $product
        ): void {
            app(SalesService::class)->createSale(
                $cashier,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
                [
                    'discount_amount' => '10.00',
                ]
            );
        });

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
        ]);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_client_cannot_supply_tax_amount_directly(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'Tax Validation Product',
            '100.00'
        );

        $this->expectValidationException(function () use (
            $owner,
            $business,
            $location,
            $product
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
                [
                    'tax_amount' => '7.50',
                ]
            );
        });

        $this->assertDatabaseCount('sales', 0);
    }
    public function test_invalid_payment_shapes_are_rejected_by_service(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $createSale = function (mixed $payments) use (
            $owner,
            $business,
            $location
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => 1,
                        'quantity' => '1.000',
                    ],
                ],
                [
                    'payments' => $payments,
                ]
            );
        };

        $this->expectValidationException(function () use ($createSale): void {
            $createSale('invalid');
        });

        $this->expectValidationException(function () use ($createSale): void {
            $createSale([
                [
                    'method' => 'cash',
                    'amount' => '1.00',
                ],
                'invalid',
            ]);
        });

        $this->assertDatabaseCount('sales', 0);
    }
    public function test_registered_customer_is_linked_to_sale_and_receipt_snapshots_remain_unchanged(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $product = $this->createProduct(
            $business,
            $owner,
            'Wireless Mouse',
            '12.50'
        );

        $this->receiveStock(
            $owner,
            $business,
            $product,
            $location,
            '5.000'
        );

        $customerService = app(CustomerService::class);

        $customer = $customerService->createCustomer(
            $owner,
            $business,
            [
                'name' => 'Ada Lovelace',
                'phone' => '08012345678',
                'email' => 'ada@example.com',
            ]
        );

        $sale = app(SalesService::class)->createSale(
            $owner,
            $business,
            $location->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '1.000',
                ],
            ],
            [
                'customer_id' => $customer->id,
            ]
        );

        $this->assertSame($customer->id, $sale->customer_id);
        $this->assertSame('Ada Lovelace', $sale->customer_name);
        $this->assertSame('08012345678', $sale->customer_phone);
        $this->assertSame('ada@example.com', $sale->customer_email);
        $this->assertSame('Ada Lovelace', $sale->customer->name);

        $customerService->updateCustomer(
            $owner,
            $business,
            $customer->id,
            [
                'name' => 'Ada Byron',
                'phone' => '08099998888',
                'email' => 'ada.byron@example.com',
            ]
        );

        $receipt = app(SalesService::class)->getSale(
            $owner,
            $business,
            $sale->id
        );

        // Historical sale snapshots must not change after profile edits.
        $this->assertSame('Ada Lovelace', $receipt->customer_name);
        $this->assertSame('08012345678', $receipt->customer_phone);
        $this->assertSame('ada@example.com', $receipt->customer_email);

        // The linked profile reflects the customer's current details.
        $this->assertSame('Ada Byron', $receipt->customer->name);
        $this->assertSame('08099998888', $receipt->customer->phone);
        $this->assertSame(
            'ada.byron@example.com',
            $receipt->customer->email
        );
    }

    public function test_sale_rejects_customer_from_another_business(): void
    {
        [$businessOne, $ownerOne, $location] = $this->createBusiness(
            'sales-business-one'
        );

        [$businessTwo, $ownerTwo] = $this->createBusiness(
            'sales-business-two'
        );

        $product = $this->createProduct(
            $businessOne,
            $ownerOne,
            'Test Product',
            '20.00'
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

        $this->expectNotFoundException(function () use (
            $ownerOne,
            $businessOne,
            $location,
            $product,
            $customer
        ): void {
            app(SalesService::class)->createSale(
                $ownerOne,
                $businessOne,
                $location->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
                ['customer_id' => $customer->id]
            );
        });

        $this->assertDatabaseCount('sales', 0);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $businessOne->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
        ]);
    }

    public function test_sale_rejects_inactive_registered_customer(): void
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
            '5.000'
        );

        $customerService = app(CustomerService::class);

        $customer = $customerService->createCustomer(
            $owner,
            $business,
            ['name' => 'Inactive Customer']
        );

        $customerService->changeStatus(
            $owner,
            $business,
            $customer->id,
            'inactive'
        );

        $this->expectNotFoundException(function () use (
            $owner,
            $business,
            $location,
            $product,
            $customer
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
                ['customer_id' => $customer->id]
            );
        });

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_sale_rejects_archived_registered_customer(): void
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
            '5.000'
        );

        $customerService = app(CustomerService::class);

        $customer = $customerService->createCustomer(
            $owner,
            $business,
            ['name' => 'Archived Customer']
        );

        $customerService->archiveCustomer(
            $owner,
            $business,
            $customer->id
        );

        $this->expectNotFoundException(function () use (
            $owner,
            $business,
            $location,
            $product,
            $customer
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => $product->id,
                        'quantity' => '1.000',
                    ],
                ],
                ['customer_id' => $customer->id]
            );
        });

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_registered_customer_cannot_be_combined_with_manual_snapshot_details(): void
    {
        [$business, $owner, $location] = $this->createBusiness();

        $customer = app(CustomerService::class)->createCustomer(
            $owner,
            $business,
            ['name' => 'Ada Lovelace']
        );

        $this->expectValidationException(function () use (
            $owner,
            $business,
            $location,
            $customer
        ): void {
            app(SalesService::class)->createSale(
                $owner,
                $business,
                $location->id,
                [
                    [
                        'product_id' => 1,
                        'quantity' => '1.000',
                    ],
                ],
                [
                    'customer_id' => $customer->id,
                    'customer_name' => 'Different Customer',
                ]
            );
        });
    }
    private function createBusiness(
        string $slug = 'sales-test-business'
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

        $this->attachMember($business, $owner, $roles['owner']);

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