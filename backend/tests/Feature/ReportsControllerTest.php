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
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportsControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_view_business_scoped_report_sections(): void
    {
        [$business, $owner, $location] = $this->createBusiness(
            'Primary Reports Store'
        );

        $this->createSale(
            $owner,
            $business,
            $location,
            '125.50',
            CarbonImmutable::now($business->timezone)
        );

        // A sale belonging to another business must never enter this report.
        [$otherBusiness, $otherOwner, $otherLocation] = $this->createBusiness(
            'Other Reports Store'
        );

        $this->createSale(
            $otherOwner,
            $otherBusiness,
            $otherLocation,
            '900.00',
            CarbonImmutable::now($otherBusiness->timezone)
        );

        Sanctum::actingAs($owner);

        $date = CarbonImmutable::now($business->timezone)->format('Y-m-d');

        $this->getJson(
            "/api/businesses/{$business->id}/reports?from={$date}&to={$date}"
        )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Reports retrieved successfully.'
            )
            ->assertJsonPath('data.business.id', $business->id)
            ->assertJsonPath('data.date.timezone', 'Africa/Lagos')
            ->assertJsonPath('data.sections.sales.available', true)
            ->assertJsonPath('data.sections.sales.metrics.sale_count', 1)
            ->assertJsonPath(
                'data.sections.sales.metrics.revenue',
                '125.50'
            )
            ->assertJsonPath('data.sections.purchases.available', true)
            ->assertJsonPath('data.sections.inventory.available', true);
    }

    public function test_reports_require_authentication(): void
    {
        [$business] = $this->createBusiness('Unauthenticated Reports Store');

        $date = CarbonImmutable::now('Africa/Lagos')->format('Y-m-d');

        $this->getJson(
            "/api/businesses/{$business->id}/reports?from={$date}&to={$date}"
        )->assertUnauthorized();
    }

    public function test_reports_require_reports_view_permission(): void
    {
        [$business, , , $roles] = $this->createBusiness(
            'Restricted Reports Store'
        );

        $cashier = User::factory()->create();

        $this->attachMember($business, $cashier, $roles['cashier']);

        Sanctum::actingAs($cashier);

        $date = CarbonImmutable::now($business->timezone)->format('Y-m-d');

        $this->getJson(
            "/api/businesses/{$business->id}/reports?from={$date}&to={$date}"
        )->assertForbidden();
    }

    public function test_reports_validate_required_and_ordered_dates(): void
    {
        [$business, $owner] = $this->createBusiness(
            'Date Validation Reports Store'
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/reports"
        )->assertUnprocessable()
            ->assertJsonValidationErrors(['from', 'to']);

        $this->getJson(
            "/api/businesses/{$business->id}/reports?from=2026-12-20&to=2026-12-19"
        )->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);
    }

    public function test_reports_reject_periods_longer_than_366_days(): void
    {
        [$business, $owner] = $this->createBusiness(
            'Long Period Reports Store'
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/reports?from=2025-01-01&to=2026-01-02"
        )->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);
    }

    /**
     * @return array{Business, User, StockLocation, array}
     */
    private function createBusiness(
        string $name = 'Reports Test Store'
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
        string $amount,
        CarbonImmutable $soldAt
    ): Sale {
        return Sale::query()->create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'sale_number' => 'RPT-'.$business->id.'-'.uniqid(),
            'status' => Sale::STATUS_COMPLETED,
            'payment_status' => Sale::PAYMENT_PAID,
            'currency' => $business->currency,
            'subtotal' => $amount,
            'total_amount' => $amount,
            'amount_paid' => $amount,
            'sold_at' => $soldAt->utc(),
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