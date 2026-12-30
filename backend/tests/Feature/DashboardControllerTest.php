<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use App\Services\Business\ProductService;
use App\Services\Business\PurchaseService;
use App\Services\Business\SupplierService;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_view_business_scoped_dashboard_metrics(): void
    {
        [$business, $owner, $location] = $this->createBusiness(
            'Primary Dashboard Store'
        );

        $product = $this->createProduct(
            $business,
            $owner,
            'Primary Dashboard Product'
        );

        StockBalance::query()->create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => '2.000',
            'reorder_level' => '5.000',
        ]);

        $supplier = app(SupplierService::class)->createSupplier(
            $owner,
            $business,
            ['name' => 'Primary Dashboard Supplier']
        );

        app(PurchaseService::class)->createPurchase(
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

        $sale = $this->createSale(
            $owner,
            $business,
            $location,
            '125.50'
        );

        // Create another business with records that must not leak into
        // the primary business dashboard.
        [$otherBusiness, $otherOwner, $otherLocation] = $this->createBusiness(
            'Other Dashboard Store'
        );

        $otherProduct = $this->createProduct(
            $otherBusiness,
            $otherOwner,
            'Other Business Product'
        );

        StockBalance::query()->create([
            'business_id' => $otherBusiness->id,
            'location_id' => $otherLocation->id,
            'product_id' => $otherProduct->id,
            'quantity' => '0.000',
            'reorder_level' => '10.000',
        ]);

        $this->createSale(
            $otherOwner,
            $otherBusiness,
            $otherLocation,
            '900.00'
        );

        Sanctum::actingAs($owner);

        $this->getJson("/api/businesses/{$business->id}/dashboard")
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Dashboard retrieved successfully.'
            )
            ->assertJsonPath('data.business.id', $business->id)
            ->assertJsonPath('data.business.name', $business->name)
            ->assertJsonPath(
                'data.date.timezone',
                'Africa/Lagos'
            )
            ->assertJsonPath(
                'data.metrics.sales_today.available',
                true
            )
            ->assertJsonPath(
                'data.metrics.sales_today.amount',
                '125.50'
            )
            ->assertJsonPath(
                'data.metrics.sales_today.count',
                1
            )
            ->assertJsonPath(
                'data.metrics.low_stock_products.available',
                true
            )
            ->assertJsonPath(
                'data.metrics.low_stock_products.count',
                1
            )
            ->assertJsonPath(
                'data.metrics.open_purchases.available',
                true
            )
            ->assertJsonPath(
                'data.metrics.open_purchases.count',
                1
            )
            ->assertJsonPath(
                'data.metrics.active_products.available',
                true
            )
            ->assertJsonPath(
                'data.metrics.active_products.count',
                1
            )
            ->assertJsonPath('data.recent_sales.available', true)
            ->assertJsonPath('data.recent_sales.items.0.id', $sale->id)
            ->assertJsonPath(
                'data.recent_sales.items.0.total_amount',
                '125.50'
            )
            ->assertJsonCount(1, 'data.recent_sales.items');
    }

    public function test_cashier_dashboard_only_includes_their_own_sales(): void
    {
        [$business, $owner, $location, $roles] = $this->createBusiness(
            'Cashier Dashboard Store'
        );

        $cashier = User::factory()->create();

        $this->attachMember(
            $business,
            $cashier,
            $roles['cashier']
        );

        $this->createSale(
            $owner,
            $business,
            $location,
            '300.00'
        );

        $cashierSale = $this->createSale(
            $cashier,
            $business,
            $location,
            '40.00'
        );

        $product = $this->createProduct(
            $business,
            $owner,
            'Cashier Dashboard Product'
        );

        Sanctum::actingAs($cashier);

        $this->getJson("/api/businesses/{$business->id}/dashboard")
            ->assertOk()
            ->assertJsonPath(
                'data.metrics.sales_today.available',
                true
            )
            ->assertJsonPath(
                'data.metrics.sales_today.amount',
                '40.00'
            )
            ->assertJsonPath(
                'data.metrics.sales_today.count',
                1
            )
            ->assertJsonPath(
                'data.recent_sales.available',
                true
            )
            ->assertJsonPath(
                'data.recent_sales.items.0.id',
                $cashierSale->id
            )
            ->assertJsonCount(1, 'data.recent_sales.items')
            ->assertJsonPath(
                'data.metrics.low_stock_products.available',
                true
            )
            ->assertJsonPath(
                'data.metrics.low_stock_products.count',
                0
            )
            ->assertJsonPath(
                'data.metrics.open_purchases.available',
                false
            )
            ->assertJsonPath(
                'data.metrics.open_purchases.count',
                null
            )
            ->assertJsonPath(
                'data.metrics.active_products.available',
                true
            )
            ->assertJsonPath(
                'data.metrics.active_products.count',
                1
            );
    }

    public function test_dashboard_requires_authentication(): void
    {
        [$business] = $this->createBusiness(
            'Authentication Dashboard Store'
        );

        $this->getJson("/api/businesses/{$business->id}/dashboard")
            ->assertUnauthorized();
    }

    public function test_dashboard_rejects_users_who_are_not_active_members(): void
    {
        [$business] = $this->createBusiness(
            'Membership Dashboard Store'
        );

        $outsider = User::factory()->create();

        Sanctum::actingAs($outsider);

        $this->getJson("/api/businesses/{$business->id}/dashboard")
            ->assertForbidden();
    }

    public function test_dashboard_returns_zero_counts_for_an_empty_business(): void
    {
        [$business, $owner] = $this->createBusiness(
            'Empty Dashboard Store'
        );

        Sanctum::actingAs($owner);

        $this->getJson("/api/businesses/{$business->id}/dashboard")
            ->assertOk()
            ->assertJsonPath(
                'data.metrics.sales_today.amount',
                '0.00'
            )
            ->assertJsonPath(
                'data.metrics.sales_today.count',
                0
            )
            ->assertJsonPath(
                'data.metrics.low_stock_products.count',
                0
            )
            ->assertJsonPath(
                'data.metrics.open_purchases.count',
                0
            )
            ->assertJsonPath(
                'data.metrics.active_products.count',
                0
            )
            ->assertJsonCount(0, 'data.recent_sales.items');
    }

    /**
     * @return array{Business, User, StockLocation, array}
     */
    private function createBusiness(
        string $name = 'Dashboard Test Store'
    ): array {
        $owner = User::factory()->create();

        $business = $owner->createdBusinesses()->create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name))
                .'-'.uniqid(),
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
        string $name
    ): Product {
        return app(ProductService::class)->createProduct(
            $owner,
            $business,
            ['name' => $name]
        );
    }

    private function createSale(
        User $actor,
        Business $business,
        StockLocation $location,
        string $amount
    ): Sale {
        $sale = Sale::query()->create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'sale_number' => 'DASH-'.$business->id.'-'.uniqid(),
            'status' => Sale::STATUS_COMPLETED,
            'payment_status' => Sale::PAYMENT_PAID,
            'currency' => $business->currency,
            'subtotal' => $amount,
            'total_amount' => $amount,
            'amount_paid' => $amount,
            'sold_at' => CarbonImmutable::now($business->timezone)->utc(),
        ]);

        return $sale;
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
