<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\OrderReports;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Counts and revenue for orders, optionally grouped by day, month, year, status, payment_status or payment_method. "revenue_paid" only counts paid orders that are not cancelled/refunded; "total_value" is the sum of every matching order. Use this for reports instead of paging through orders.')]
#[IsReadOnly]
class OrderSummary extends Tool
{
    private const GROUPS = [
        'day'            => "TO_CHAR(created_at, 'YYYY-MM-DD')",
        'month'          => "TO_CHAR(created_at, 'YYYY-MM')",
        'year'           => "TO_CHAR(created_at, 'YYYY')",
        'payment_status' => 'LOWER(payment_status)',
        'payment_method' => 'LOWER(payment_method)',
    ];

    public function handle(Request $request): Response
    {
        $data = $request->validate(OrderReports::filterRules() + [
            'group_by' => 'nullable|in:day,month,year,status,payment_status,payment_method',
        ]);

        $query = OrderReports::base($data);
        $sums = 'COUNT(*) as orders, COALESCE(SUM(total), 0) as total_value, ' . OrderReports::paidRevenueSql() . ' as revenue_paid';

        $group = $data['group_by'] ?? null;

        if (!$group) {
            return Response::json(['filters' => $this->filters($data), 'summary' => (array) $query->selectRaw($sums)->toBase()->first()]);
        }

        if ($group === 'status') {
            $names = \App\Models\OrderStatus::pluck('slug', 'id');
            $rows = $query->selectRaw("order_status_id, $sums")
                ->groupBy('order_status_id')->orderByDesc('orders')->toBase()->get()
                ->map(fn ($r) => ['group' => $names[$r->order_status_id] ?? 'unknown'] + (array) $r)
                ->map(function ($r) { unset($r['order_status_id']); return $r; });
        } else {
            $expr = self::GROUPS[$group];
            $rows = $query->selectRaw("$expr as \"group\", $sums")
                ->groupBy(DB::raw($expr))->orderBy(DB::raw($expr), in_array($group, ['day', 'month', 'year']) ? 'asc' : 'desc')
                ->limit(500)->toBase()->get();
        }

        return Response::json(['filters' => $this->filters($data), 'group_by' => $group, 'rows' => $rows]);
    }

    private function filters(array $data): array
    {
        return array_filter(array_diff_key($data, ['group_by' => 1]), fn ($v) => $v !== null && $v !== '');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'group_by'       => $schema->string()->enum(['day', 'month', 'year', 'status', 'payment_status', 'payment_method'])->description('Leave empty for one overall total.'),
            'from'           => $schema->string()->description('Orders placed on/after this date (YYYY-MM-DD).'),
            'to'             => $schema->string()->description('Orders placed on/before this date (YYYY-MM-DD).'),
            'status'         => $schema->string()->description('Order status slug(s), comma separated.'),
            'payment_status' => $schema->string()->description('Payment status value(s), comma separated.'),
            'payment_method' => $schema->string()->description('Payment method(s), comma separated.'),
            'customer'       => $schema->string()->description('Customer name, email or phone (min 2 characters).'),
            'consumer_id'    => $schema->integer()->description('Exact customer id.'),
        ];
    }
}
