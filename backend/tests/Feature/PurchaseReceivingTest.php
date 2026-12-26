<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReceipt;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\PurchaseService;
use App\Services\Business\SupplierService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PurchaseReceivingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_partial_receipts_can_be_posted_to_different_locations(): void
    {
        [
            $business,
            $owner,
            $supplier,
            $product,
            $purchase,
            $mainLocation,
        ] = $this->createPurchaseOrder();

        $purchaseItem = $purchase->items->first();

        $service = app(PurchaseService::class);

        // First delivery: 4 of the 10 ordered units.
        $firstReceipt = $service->recordReceipt(
            $owner,
            $business,
            $purchase->id,
            $mainLocation->id,
            [
                [
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => '4.000',
                ],
            ],
            [
                'supplier_delivery_reference' => 'DELIVERY-001',
                'notes' => 'First partial delivery.',
            ]
        );

        $this->assertStringStartsWith('GR-', $firstReceipt->receipt_number);
        $this->assertSame('DELIVERY-001', $firstReceipt->supplier_delivery_reference);
        $this->assertCount(1, $firstReceipt->items);
        $this->assertCount(1, $firstReceipt->stockMovements);

        $purchase->refresh();

        $this->assertSame(
            Purchase::STATUS_PARTIALLY_RECEIVED,
            $purchase->status
        );

        $this->assertDatabaseHas('purchase_items', [
            'id' => $purchaseItem->id,
            'quantity_received' => '4.000',
        ]);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $mainLocation->id,
            'product_id' => $product->id,
            'quantity' => '4.000',
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $business->id,
            'location_id' => $mainLocation->id,
            'product_id' => $product->id,
            'purchase_receipt_id' => $firstReceipt->id,
            'type' => StockMovement::TYPE_RECEIPT,
            'quantity' => '4.000',
            'quantity_before' => '0.000',
            'quantity_after' => '4.000',
            'reference' => $firstReceipt->receipt_number,
        ]);

        // Second delivery goes to another active location.
        $secondLocation = $this->createLocation(
            $business,
            $owner,
            'Branch Store',
            'BRANCH'
        );

        $secondReceipt = $service->recordReceipt(
            $owner,
            $business,
            $purchase->id,
            $secondLocation->id,
            [
                [
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => '6.000',
                ],
            ]
        );

        $purchase->refresh();

        $this->assertSame(
            Purchase::STATUS_RECEIVED,
            $purchase->status
        );

        $this->assertDatabaseHas('purchase_items', [
            'id' => $purchaseItem->id,
            'quantity_received' => '10.000',
        ]);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $secondLocation->id,
            'product_id' => $product->id,
            'quantity' => '6.000',
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $business->id,
            'location_id' => $secondLocation->id,
            'product_id' => $product->id,
            'purchase_receipt_id' => $secondReceipt->id,
            'quantity' => '6.000',
            'quantity_before' => '0.000',
            'quantity_after' => '6.000',
        ]);

        $this->assertSame(
            2,
            PurchaseReceipt::query()
                ->where('business_id', $business->id)
                ->where('purchase_id', $purchase->id)
                ->count()
        );

        $this->assertDatabaseCount('purchase_receipt_items', 2);

        $this->assertSame(
            2,
            StockMovement::query()
                ->where('business_id', $business->id)
                ->where('purchase_receipt_id', '>', 0)
                ->count()
        );
    }

    public function test_over_receiving_is_rejected_without_creating_receipt_or_stock(): void
    {
        [
            $business,
            $owner,
            ,
            $product,
            $purchase,
            $location,
        ] = $this->createPurchaseOrder();

        $purchaseItem = $purchase->items->first();
        $service = app(PurchaseService::class);

        // Receive 7 of the 10 ordered units.
        $service->recordReceipt(
            $owner,
            $business,
            $purchase->id,
            $location->id,
            [
                [
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => '7.000',
                ],
            ]
        );

        // Only 3 remain. A request for 4 must fail atomically.
        try {
            $service->recordReceipt(
                $owner,
                $business,
                $purchase->id,
                $location->id,
                [
                    [
                        'purchase_item_id' => $purchaseItem->id,
                        'quantity' => '4.000',
                    ],
                ]
            );

            $this->fail('Over-receiving was unexpectedly accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $this->assertDatabaseCount('purchase_receipts', 1);
        $this->assertDatabaseCount('purchase_receipt_items', 1);
        $this->assertDatabaseCount('stock_movements', 1);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '7.000',
        ]);

        $this->assertDatabaseHas('purchase_items', [
            'id' => $purchaseItem->id,
            'quantity_received' => '7.000',
        ]);

        $this->assertSame(
            Purchase::STATUS_PARTIALLY_RECEIVED,
            $purchase->fresh()->status
        );
    }

    public function test_cashier_without_receive_permission_cannot_receive_goods(): void
    {
        [
            $business,
            $owner,
            ,
            ,
            $purchase,
            $location,
            $roles,
        ] = $this->createPurchaseOrder();

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        try {
            app(PurchaseService::class)->recordReceipt(
                $cashier,
                $business,
                $purchase->id,
                $location->id,
                [
                    [
                        'purchase_item_id' => $purchase->items->first()->id,
                        'quantity' => '1.000',
                    ],
                ]
            );

            $this->fail('A cashier unexpectedly received purchase goods.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('purchase_receipts', 0);
            $this->assertDatabaseCount('stock_movements', 0);
        }
    }

    public function test_receiving_does_not_require_inventory_adjust_permission(): void
    {
        [
            $business,
            $owner,
            ,
            ,
            $purchase,
            $location,
            $roles,
        ] = $this->createPurchaseOrder();

        $inventoryManager = User::factory()->create();

        $this->attachMember(
            $business,
            $inventoryManager,
            $roles['inventory-manager']
        );

        // Remove inventory.adjust while retaining purchases.receive.
        $inventoryAdjustId = $business->getConnection()
            ->table('permissions')
            ->where('code', 'inventory.adjust')
            ->value('id');

        $business->getConnection()
            ->table('role_permissions')
            ->where('business_id', $business->id)
            ->where('role_id', $roles['inventory-manager']->id)
            ->where('permission_id', $inventoryAdjustId)
            ->delete();

        $purchaseReceiveId = $business->getConnection()
            ->table('permissions')
            ->where('code', 'purchases.receive')
            ->value('id');

        $this->assertDatabaseHas('role_permissions', [
            'business_id' => $business->id,
            'role_id' => $roles['inventory-manager']->id,
            'permission_id' => $purchaseReceiveId,
        ]);

        $receipt = app(PurchaseService::class)->recordReceipt(
            $inventoryManager,
            $business,
            $purchase->id,
            $location->id,
            [
                [
                    'purchase_item_id' => $purchase->items->first()->id,
                    'quantity' => '2.000',
                ],
            ]
        );

        $this->assertNotNull($receipt->id);

        $this->assertDatabaseHas('stock_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $purchase->items->first()->product_id,
            'quantity' => '2.000',
        ]);
    }

    public function test_location_from_another_business_cannot_receive_purchase_goods(): void
    {
        [
            $business,
            $owner,
            ,
            ,
            $purchase,
        ] = $this->createPurchaseOrder();

        [$otherBusiness, $otherOwner] = $this->createBusiness(
            'other-business'
        );

        $foreignLocation = $this->createLocation(
            $otherBusiness,
            $otherOwner,
            'Foreign Store',
            'FOREIGN'
        );

        try {
            app(PurchaseService::class)->recordReceipt(
                $owner,
                $business,
                $purchase->id,
                $foreignLocation->id,
                [
                    [
                        'purchase_item_id' => $purchase->items->first()->id,
                        'quantity' => '1.000',
                    ],
                ]
            );

            $this->fail('A foreign business location was accepted.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseCount('purchase_receipts', 0);
            $this->assertDatabaseCount('stock_movements', 0);
        }
    }

    public function test_purchase_item_from_another_order_cannot_be_received(): void
    {
        [
            $business,
            $owner,
            $supplier,
            $product,
            $firstPurchase,
            $location,
        ] = $this->createPurchaseOrder();

        $secondPurchase = app(PurchaseService::class)->createPurchase(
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

        $foreignPurchaseItem = $secondPurchase->items->first();

        try {
            app(PurchaseService::class)->recordReceipt(
                $owner,
                $business,
                $firstPurchase->id,
                $location->id,
                [
                    [
                        'purchase_item_id' => $foreignPurchaseItem->id,
                        'quantity' => '1.000',
                    ],
                ]
            );

            $this->fail('A purchase item from another order was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
            $this->assertDatabaseCount('purchase_receipts', 0);
            $this->assertDatabaseCount('stock_movements', 0);
        }
    }

    public function test_zero_receipt_quantity_is_rejected(): void
    {
        [
            $business,
            $owner,
            ,
            ,
            $purchase,
            $location,
        ] = $this->createPurchaseOrder();

        $this->expectException(ValidationException::class);

        app(PurchaseService::class)->recordReceipt(
            $owner,
            $business,
            $purchase->id,
            $location->id,
            [
                [
                    'purchase_item_id' => $purchase->items->first()->id,
                    'quantity' => '0',
                ],
            ]
        );
    }

    public function test_cancelled_purchase_cannot_receive_goods(): void
    {
        [
            $business,
            $owner,
            ,
            ,
            $purchase,
            $location,
        ] = $this->createPurchaseOrder();

        // Set cancellation state directly to isolate the receipt guard.
        $purchase->status = Purchase::STATUS_CANCELLED;
        $purchase->save();

        try {
            app(PurchaseService::class)->recordReceipt(
                $owner,
                $business,
                $purchase->id,
                $location->id,
                [
                    [
                        'purchase_item_id' => $purchase->items->first()->id,
                        'quantity' => '1.000',
                    ],
                ]
            );

            $this->fail('A cancelled purchase accepted a receipt.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('purchase', $exception->errors());
            $this->assertDatabaseCount('purchase_receipts', 0);
            $this->assertDatabaseCount('stock_movements', 0);
        }
    }

    private function createPurchaseOrder(): array
    {
        [$business, $owner, $roles] = $this->createBusiness();

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Purchase Test Supplier']
        );

        $product = $this->createProduct($business, $owner);

        $location = $this->createLocation(
            $business,
            $owner,
            'Main Store',
            'MAIN',
            true
        );

        $purchase = app(PurchaseService::class)->createPurchase(
            $owner,
            $business,
            $supplier->id,
            [
                [
                    'product_id' => $product->id,
                    'quantity' => '10.000',
                    'unit_cost' => '250.00',
                ],
            ]
        );

        return [
            $business,
            $owner,
            $supplier,
            $product,
            $purchase,
            $location,
            $roles,
        ];
    }

    private function createBusiness(
        string $slug = 'purchase-receiving-test'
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

    private function createProduct(
        Business $business,
        User $owner
    ): Product {
        return Product::create([
            'business_id' => $business->id,
            'name' => 'Purchase Test Product',
            'sku' => 'PURCHASE-TEST-'.$business->id,
            'unit' => 'piece',
            'cost_price' => '250.00',
            'selling_price' => '350.00',
            'status' => Product::STATUS_ACTIVE,
        ]);
    }

    private function createLocation(
        Business $business,
        User $owner,
        string $name,
        string $code,
        bool $isDefault = false
    ): StockLocation {
        return StockLocation::create([
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'name' => $name,
            'code' => $code,
            'is_default' => $isDefault,
            'status' => StockLocation::STATUS_ACTIVE,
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
