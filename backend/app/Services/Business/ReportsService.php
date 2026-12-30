<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ReportsService
{
    public function generate(User $actor, Business $business, string $from, string $to): array
    {
        $connection = DB::connection($business->getConnectionName());
        $businessId = (int) $business->getKey();

        $membership = $connection->table('business_user')
            ->where('business_id', $businessId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if (!$membership) {
            throw new AuthorizationException('You are not an active member of this business.');
        }

        $permissions = $connection->table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.business_id', $businessId)
            ->where('role_permissions.role_id', $membership->role_id)
            ->pluck('permissions.code')
            ->all();

        $viewAllSales = in_array('sales.view_all', $permissions, true);
        $viewSales = $viewAllSales || in_array('sales.view_own', $permissions, true);
        $viewPurchases = in_array('purchases.view', $permissions, true);
        $viewInventory = in_array('inventory.view', $permissions, true);

        $timezone = $business->timezone ?: config('app.timezone', 'UTC');
        $startUtc = CarbonImmutable::createFromFormat('!Y-m-d', $from, $timezone)->startOfDay()->utc();
        $endUtc = CarbonImmutable::createFromFormat('!Y-m-d', $to, $timezone)->addDay()->startOfDay()->utc();

        return [
            'business' => [
                'id' => $businessId,
                'name' => $business->name,
                'currency' => $business->currency,
            ],
            'date' => ['from' => $from, 'to' => $to, 'timezone' => $timezone],
            'sections' => [
                'sales' => [
                    'available' => $viewSales,
                    'metrics' => $viewSales ? $this->sales($connection, $businessId, (int) $actor->getKey(), $viewAllSales, $startUtc, $endUtc) : null,
                ],
                'purchases' => [
                    'available' => $viewPurchases,
                    'metrics' => $viewPurchases ? $this->purchases($connection, $businessId, $from, $to, $startUtc, $endUtc) : null,
                ],
                'inventory' => [
                    'available' => $viewInventory,
                    'metrics' => $viewInventory ? $this->inventory($connection, $businessId, $startUtc, $endUtc, $timezone) : null,
                ],
            ],
        ];
    }

    /**
     * Build a spreadsheet-safe CSV export using the same permission-filtered
     * report payload as the JSON endpoint.
     */
    public function toCsv(
        User $actor,
        Business $business,
        string $from,
        string $to
    ): string {
        $report = $this->generate($actor, $business, $from, $to);
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new \RuntimeException('Could not create the CSV export stream.');
        }

        $writeRow = function (array $cells) use ($stream): void {
            $safeCells = array_map(
                fn ($cell) => is_string($cell)
                    ? $this->safeSpreadsheetText($cell)
                    : $cell,
                $cells
            );

            fputcsv($stream, $safeCells, ',', '"', '');
        };

        $businessData = $report['business'];
        $period = $report['date'];

        $writeRow(['StockPilot Business Report']);
        $writeRow(['Business', $businessData['name']]);
        $writeRow(['Business ID', (string) $businessData['id']]);
        $writeRow(['Currency', $businessData['currency'] ?? '']);
        $writeRow(['From', $period['from']]);
        $writeRow(['To', $period['to']]);
        $writeRow(['Timezone', $period['timezone']]);
        $writeRow([]);

        $sales = $report['sections']['sales'];
        if ($sales['available'] && is_array($sales['metrics'])) {
            $metrics = $sales['metrics'];
            $writeRow(['Sales performance']);
            $writeRow(['Metric', 'Value', 'Notes']);
            $writeRow(['Completed sales', $metrics['sale_count'], 'Sales dated within the selected period']);
            $writeRow(['Revenue', $metrics['revenue'], $businessData['currency'] ?? '']);
            $writeRow(['Subtotal', $metrics['subtotal'], $businessData['currency'] ?? '']);
            $writeRow(['Discounts', $metrics['discounts'], $businessData['currency'] ?? '']);
            $writeRow(['Taxes', $metrics['taxes'], $businessData['currency'] ?? '']);
            $writeRow(['Amount paid on selected sales', $metrics['amount_paid_on_sales'], 'Current payment totals for these sales']);
            $writeRow(['Payments collected during period', $metrics['payments_collected_during_period'], 'Based on payment date']);
            $writeRow(['Outstanding on selected sales', $metrics['outstanding_balance_on_period_sales'], 'Current outstanding balance for sales in the selected period']);
            $writeRow(['Average sale value', $metrics['average_sale_value'], $businessData['currency'] ?? '']);
            $writeRow([]);
            $writeRow(['Top-selling products']);
            $writeRow(['Product', 'Quantity sold', 'Revenue']);
            foreach ($metrics['top_products'] as $product) {
                $writeRow([
                    $product['product_name'],
                    $product['quantity_sold'],
                    $product['revenue'],
                ]);
            }
            $writeRow([]);
        }

        $purchases = $report['sections']['purchases'];
        if ($purchases['available'] && is_array($purchases['metrics'])) {
            $metrics = $purchases['metrics'];
            $writeRow(['Purchasing']);
            $writeRow(['Metric', 'Value', 'Notes']);
            $writeRow(['Purchase orders', $metrics['order_count'], 'Orders dated within the selected period']);
            $writeRow(['Order value', $metrics['order_value'], $businessData['currency'] ?? '']);
            $writeRow(['Open orders', $metrics['open_orders'], 'Current open status']);
            $writeRow(['Cancelled orders', $metrics['cancelled_orders'], 'Orders cancelled']);
            $writeRow(['Amount paid on selected orders', $metrics['amount_paid_on_period_orders'], 'Current payment totals for these orders']);
            $writeRow(['Payments made during period', $metrics['payments_made_during_period'], 'Based on payment date']);
            $writeRow(['Outstanding on selected orders', $metrics['outstanding_balance_on_period_orders'], 'Current outstanding balance for orders in the selected period']);
            $writeRow([]);
        }

        $inventory = $report['sections']['inventory'];
        if ($inventory['available'] && is_array($inventory['metrics'])) {
            $metrics = $inventory['metrics'];
            $snapshot = $metrics['current_snapshot'];
            $writeRow(['Inventory snapshot']);
            $writeRow(['Metric', 'Value', 'Notes']);
            $writeRow(['Snapshot as of', $snapshot['as_of'], 'Current stock snapshot, not a historical end-of-period balance']);
            $writeRow(['Stock lines', $snapshot['stock_lines'], 'Business-wide stock balance rows']);
            $writeRow(['Total units', $snapshot['total_units'], 'Sum of current stock quantities']);
            $writeRow(['Low-stock lines', $snapshot['low_stock_lines'], 'Current quantities at or below reorder level']);
            $writeRow([]);
            $writeRow(['Inventory movement activity']);
            $writeRow(['Movement type', 'Record count', 'Quantity']);
            foreach ($metrics['movement_activity'] as $movement) {
                $writeRow([
                    $movement['type'],
                    $movement['count'],
                    $movement['quantity'],
                ]);
            }
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        if ($csv === false) {
            throw new \RuntimeException('Could not read the generated CSV export.');
        }

        // UTF-8 BOM improves opening names correctly in common spreadsheet apps.
        return "\xEF\xBB\xBF".$csv;
    }

    /**
     * Prevent spreadsheet formula execution for user-controlled text cells.
     */
    private function safeSpreadsheetText(string $value): string
    {
        if (preg_match('/^[\x00-\x20]*[=+\-@]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
    private function sales($connection, int $businessId, int $actorId, bool $viewAll, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $sales = $connection->table('sales')
            ->where('business_id', $businessId)
            ->where('status', 'completed')
            ->where('sold_at', '>=', $start)
            ->where('sold_at', '<', $end);
        if (!$viewAll) $sales->where('created_by', $actorId);

        $summary = (clone $sales)->selectRaw(
            'COUNT(*) as sale_count, COALESCE(SUM(total_amount), 0) as revenue, COALESCE(SUM(subtotal), 0) as subtotal, COALESCE(SUM(discount_amount), 0) as discounts, COALESCE(SUM(tax_amount), 0) as taxes, COALESCE(SUM(amount_paid), 0) as amount_paid'
        )->first();

        $payments = $connection->table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sale_payments.business_id', $businessId)
            ->where('sales.business_id', $businessId)
            ->where('sales.status', 'completed')
            ->where('sale_payments.paid_at', '>=', $start)
            ->where('sale_payments.paid_at', '<', $end);
        if (!$viewAll) $payments->where('sales.created_by', $actorId);
        $collected = $payments->sum('sale_payments.amount');

        $topProducts = $connection->table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sale_items.business_id', $businessId)
            ->where('sales.business_id', $businessId)
            ->where('sales.status', 'completed')
            ->where('sales.sold_at', '>=', $start)
            ->where('sales.sold_at', '<', $end)
            ->when(!$viewAll, fn ($query) => $query->where('sales.created_by', $actorId))
            ->selectRaw('sale_items.product_name as product_name, SUM(sale_items.quantity) as quantity_sold, SUM(sale_items.line_total) as revenue')
            ->groupBy('sale_items.product_name')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get()
            ->map(fn ($item) => [
                'product_name' => $item->product_name,
                'quantity_sold' => $this->quantity($item->quantity_sold),
                'revenue' => $this->money($item->revenue),
            ])->values()->all();

        $count = (int) ($summary->sale_count ?? 0);
        $revenue = (float) ($summary->revenue ?? 0);
        $paid = (float) ($summary->amount_paid ?? 0);
        return [
            'sale_count' => $count,
            'revenue' => $this->money($revenue),
            'subtotal' => $this->money($summary->subtotal ?? 0),
            'discounts' => $this->money($summary->discounts ?? 0),
            'taxes' => $this->money($summary->taxes ?? 0),
            'amount_paid_on_sales' => $this->money($paid),
            'payments_collected_during_period' => $this->money($collected),
            'outstanding_balance_on_period_sales' => $this->money(max(0, $revenue - $paid)),
            'average_sale_value' => $this->money($count ? $revenue / $count : 0),
            'top_products' => $topProducts,
        ];
    }

    private function purchases($connection, int $businessId, string $from, string $to, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $orders = $connection->table('purchases')->where('business_id', $businessId)
            ->whereDate('order_date', '>=', $from)->whereDate('order_date', '<=', $to);
        $active = (clone $orders)->where('status', '<>', 'cancelled');
        $totals = (clone $active)->selectRaw(
            'COUNT(*) as order_count, COALESCE(SUM(total_amount), 0) as order_value, COALESCE(SUM(amount_paid), 0) as amount_paid'
        )->first();
        $open = (clone $active)->whereIn('status', ['ordered', 'partially_received'])->count();
        $cancelled = (clone $orders)->where('status', 'cancelled')->count();
        $payments = $connection->table('purchase_payments')->where('business_id', $businessId)
            ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)->sum('amount');
        $value = (float) ($totals->order_value ?? 0);
        $paid = (float) ($totals->amount_paid ?? 0);
        return [
            'order_count' => (int) ($totals->order_count ?? 0),
            'order_value' => $this->money($value),
            'open_orders' => $open,
            'cancelled_orders' => $cancelled,
            'amount_paid_on_period_orders' => $this->money($paid),
            'payments_made_during_period' => $this->money($payments),
            'outstanding_balance_on_period_orders' => $this->money(max(0, $value - $paid)),
        ];
    }

    private function inventory($connection, int $businessId, CarbonImmutable $start, CarbonImmutable $end, string $timezone): array
    {
        $balances = $connection->table('stock_balances')->where('business_id', $businessId);
        $stock = (clone $balances)->selectRaw('COUNT(*) as stock_lines, COALESCE(SUM(quantity), 0) as total_units')->first();
        $lowStock = (clone $balances)->where('reorder_level', '>', 0)->whereColumn('quantity', '<=', 'reorder_level')->count();
        $movements = $connection->table('stock_movements')->where('business_id', $businessId)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('type, COUNT(*) as movement_count, COALESCE(SUM(quantity), 0) as quantity')
            ->groupBy('type')->orderBy('type')->get()
            ->map(fn ($row) => [
                'type' => $row->type,
                'count' => (int) $row->movement_count,
                'quantity' => $this->quantity($row->quantity),
            ])->values()->all();
        return [
            'current_snapshot' => [
                'as_of' => CarbonImmutable::now($timezone)->toIso8601String(),
                'stock_lines' => (int) ($stock->stock_lines ?? 0),
                'total_units' => $this->quantity($stock->total_units ?? 0),
                'low_stock_lines' => $lowStock,
            ],
            'movement_activity' => $movements,
        ];
    }

    private function money(mixed $value): string
    {
        return number_format((float) ($value ?? 0), 2, '.', '');
    }

    private function quantity(mixed $value): string
    {
        return number_format((float) ($value ?? 0), 3, '.', '');
    }
}