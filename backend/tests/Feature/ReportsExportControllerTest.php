<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\Business\DefaultRoleProvisioner;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportsExportControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_owner_can_export_a_spreadsheet_safe_csv_report(): void
    {
        [$business, $owner, $location] = $this->createBusiness(
            '=HYPERLINK("https://invalid.test","Store")'
        );

        $this->createSale(
            $owner,
            $business,
            $location,
            '250.00'
        );

        Sanctum::actingAs($owner);

        $date = CarbonImmutable::now($business->timezone)->format('Y-m-d');

        $response = $this->get(
            "/api/businesses/{$business->id}/reports/export?from={$date}&to={$date}"
        );

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('x-content-type-options', 'nosniff');

        $this->assertStringContainsString(
            'stockpilot-report-'.$date.'-'.$date.'.csv',
            $response->headers->get('content-disposition')
        );

        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Sales performance', $csv);
        $this->assertStringContainsString('250.00', $csv);
    }

    public function test_export_requires_reports_export_permission(): void
    {
        [$business, , , $roles] = $this->createBusiness(
            'Restricted Export Store'
        );

        $cashier = User::factory()->create();
        $this->attachMember($business, $cashier, $roles['cashier']);

        Sanctum::actingAs($cashier);

        $date = CarbonImmutable::now($business->timezone)->format('Y-m-d');

        $this->getJson(
            "/api/businesses/{$business->id}/reports/export?from={$date}&to={$date}"
        )->assertForbidden();
    }

    public function test_export_requires_authentication(): void
    {
        [$business] = $this->createBusiness('Private Export Store');

        $date = CarbonImmutable::now('Africa/Lagos')->format('Y-m-d');

        $this->getJson(
            "/api/businesses/{$business->id}/reports/export?from={$date}&to={$date}"
        )->assertUnauthorized();
    }

    public function test_export_uses_the_same_date_validation_as_json_reports(): void
    {
        [$business, $owner] = $this->createBusiness(
            'Date Validation Export Store'
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            "/api/businesses/{$business->id}/reports/export?from=2026-12-20&to=2026-12-19"
        )->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);
    }

    /**
     * @return array{Business, User, StockLocation, array}
     */
    private function createBusiness(string $name): array
    {
        $owner = User::factory()->create();

        $business = $owner->createdBusinesses()->create([
            'name' => $name,
            'slug' => 'export-'.uniqid(),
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

    private function createSale(
        User $actor,
        Business $business,
        StockLocation $location,
        string $amount
    ): Sale {
        return Sale::query()->create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'sale_number' => 'CSV-'.$business->id.'-'.uniqid(),
            'status' => Sale::STATUS_COMPLETED,
            'payment_status' => Sale::PAYMENT_PAID,
            'currency' => $business->currency,
            'subtotal' => $amount,
            'total_amount' => $amount,
            'amount_paid' => $amount,
            'sold_at' => CarbonImmutable::now($business->timezone)->utc(),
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