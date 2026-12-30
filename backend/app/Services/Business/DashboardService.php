<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * Build the dashboard summary using only data the actor may view.
     *
     * @return array<string, mixed>
     */
    public function summary(User $actor, Business $business): array
    {
        $connection = DB::connection($business->getConnectionName());
        $businessId = (int) $business->getKey();

        $membership = $connection->table('business_user')
            ->where('business_id', $businessId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            throw new AuthorizationException(
                'You are not an active member of this business.'
            );
        }

        $permissions = $connection->table('role_permissions')
            ->join(
                'permissions',
                'permissions.id',
                '=',
                'role_permissions.permission_id'
            )
            ->where('role_permissions.business_id', $businessId)
            ->where('role_permissions.role_id', $membership->role_id)
            ->pluck('permissions.code')
            ->all();

        if (! in_array('dashboard.view', $permissions, true)) {
            throw new AuthorizationException(
                'You do not have permission to view this dashboard.'
            );
        }

        $canViewAllSales = in_array('sales.view_all', $permissions, true);
        $canViewOwnSales = in_array('sales.view_own', $permissions, true);
        $canViewSales = $canViewAllSales || $canViewOwnSales;
        $canViewInventory = in_array('inventory.view', $permissions, true);
        $canViewPurchases = in_array('purchases.view', $permissions, true);
        $canViewProducts = in_array('products.view', $permissions, true);

        $timezone = $business->timezone ?: config('app.timezone', 'UTC');
        $localNow = CarbonImmutable::now($timezone);
        $localDay = $localNow->startOfDay();
        $startUtc = $localDay->utc()->format('Y-m-d H:i:s');
        $endUtcExclusive = $localDay->addDay()->utc()->format('Y-m-d H:i:s');

        $salesTodayCount = null;
        $salesTodayAmount = null;
        $recentSales = null;

        if ($canViewSales) {
            $salesQuery = Sale::on($connection->getName())
                ->where('business_id', $businessId);

            if (! $canViewAllSales) {
                $salesQuery->where('created_by', $actor->getKey());
            }

            $salesTodayQuery = (clone $salesQuery)
                ->where('status', Sale::STATUS_COMPLETED)
                ->where('sold_at', '>=', $startUtc)
                ->where('sold_at', '<', $endUtcExclusive);

            $salesTodayCount = (clone $salesTodayQuery)->count();
            $salesTodayAmount = $this->formatMoney(
                (clone $salesTodayQuery)->sum('total_amount')
            );

            $recentSales = (clone $salesQuery)
                ->where('status', Sale::STATUS_COMPLETED)
                ->orderByDesc('sold_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get([
                    'id',
                    'sale_number',
                    'customer_name',
                    'total_amount',
                    'currency',
                    'sold_at',
                ])
                ->map(fn (Sale $sale): array => [
                    'id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'customer_name' => $sale->customer_name,
                    'total_amount' => $sale->total_amount,
                    'currency' => $sale->currency,
                    'sold_at' => $sale->sold_at?->toISOString(),
                ])
                ->all();
        }

        $lowStockProductsCount = null;

        if ($canViewInventory) {
            $lowStockProductsCount = $connection->table('stock_balances as balances')
                ->join(
                    'stock_locations as locations',
                    'locations.id',
                    '=',
                    'balances.location_id'
                )
                ->whereColumn('locations.business_id', 'balances.business_id')
                ->where('balances.business_id', $businessId)
                ->where('locations.status', 'active')
                ->whereNull('locations.deleted_at')
                ->where('balances.reorder_level', '>', 0)
                ->whereColumn('balances.quantity', '<=', 'balances.reorder_level')
                ->distinct()
                ->count('balances.product_id');
        }

        $openPurchasesCount = null;

        if ($canViewPurchases) {
            $openPurchasesCount = Purchase::on($connection->getName())
                ->where('business_id', $businessId)
                ->whereIn('status', [
                    Purchase::STATUS_ORDERED,
                    Purchase::STATUS_PARTIALLY_RECEIVED,
                ])
                ->count();
        }

        $activeProductsCount = null;

        if ($canViewProducts) {
            $activeProductsCount = Product::on($connection->getName())
                ->where('business_id', $businessId)
                ->where('status', 'active')
                ->count();
        }

        return [
            'message' => 'Dashboard retrieved successfully.',
            'data' => [
                'business' => [
                    'id' => $business->id,
                    'name' => $business->name,
                    'currency' => $business->currency,
                    'timezone' => $timezone,
                ],
                'date' => [
                    'today' => $localDay->toDateString(),
                    'timezone' => $timezone,
                ],
                'metrics' => [
                    'sales_today' => [
                        'available' => $canViewSales,
                        'amount' => $salesTodayAmount,
                        'count' => $salesTodayCount,
                    ],
                    'low_stock_products' => [
                        'available' => $canViewInventory,
                        'count' => $lowStockProductsCount,
                    ],
                    'open_purchases' => [
                        'available' => $canViewPurchases,
                        'count' => $openPurchasesCount,
                    ],
                    'active_products' => [
                        'available' => $canViewProducts,
                        'count' => $activeProductsCount,
                    ],
                ],
                'recent_sales' => [
                    'available' => $canViewSales,
                    'items' => $recentSales,
                ],
            ],
        ];
    }

    private function formatMoney(mixed $amount): string
    {
        $value = trim((string) ($amount ?? '0'));

        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $value)) {
            return '0.00';
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return $whole.'.'.str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
