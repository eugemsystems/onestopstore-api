<?php

namespace App\Mcp\Support;

use App\Models\Order;
use App\Models\OrderStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read-only order queries shared by the MCP tools. Never exposes feedback tokens.
 */
class OrderReports
{
    public const MAX_PER_PAGE = 50;
    private const MAX_LIST_VALUES = 20;
    private const PAID = ['completed', 'complete', 'success'];

    /** Validation rules shared by every tool that filters orders. */
    public static function filterRules(): array
    {
        return [
            'from'           => 'nullable|date',
            'to'             => 'nullable|date',
            'status'         => 'nullable|string|max:300',
            'payment_status' => 'nullable|string|max:300',
            'payment_method' => 'nullable|string|max:300',
            'customer'       => 'nullable|string|min:2|max:100',
            'consumer_id'    => 'nullable|integer',
        ];
    }

    /** Top-level orders only (sub-orders come nested), no auction deposits, no deleted rows. */
    public static function base(array $f = [])
    {
        return Order::query()
            ->excludeAuctionDeposits()
            ->whereNull('parent_id')
            ->whereNull('deleted_at')
            ->when(!empty($f['from']), fn ($q) => $q->where('created_at', '>=', Carbon::parse($f['from'])->startOfDay()))
            ->when(!empty($f['to']), fn ($q) => $q->where('created_at', '<=', Carbon::parse($f['to'])->endOfDay()))
            ->when(!empty($f['consumer_id']), fn ($q) => $q->where('consumer_id', $f['consumer_id']))
            ->when(!empty($f['payment_status']), fn ($q) => self::whereAnyOf($q, 'payment_status', $f['payment_status']))
            ->when(!empty($f['payment_method']), fn ($q) => self::whereAnyOf($q, 'payment_method', $f['payment_method']))
            ->when(!empty($f['status']), function ($q) use ($f) {
                $slugs = array_map('strtolower', self::splitList($f['status']));
                $ids = OrderStatus::whereIn('slug', $slugs)->pluck('id')->all();
                $ids ? $q->whereIn('order_status_id', $ids) : $q->whereRaw('1 = 0');
            })
            ->when(!empty($f['customer']), function ($q) use ($f) {
                $like = '%' . addcslashes($f['customer'], '%_\\') . '%';
                $q->whereHas('consumer', fn ($u) => $u->where(
                    fn ($w) => $w->where('name', 'ILIKE', $like)
                        ->orWhere('email', 'ILIKE', $like)
                        ->orWhere('phone', 'ILIKE', $like)
                ));
            });
    }

    public static function withRelations($query)
    {
        return $query->with([
            'shipping_address',
            'billing_address',
            'coupon',
            'transactions',
            'order_transactions',
            'commission_history',
            'reminderEmails',
            'apologyEmail',
            'products' => self::lightProducts(),
            'sub_orders' => fn ($q) => $q
                ->without(['consumer', 'status_histories', 'status_histories.updated_by', 'status_histories.old_status', 'status_histories.new_status', 'notes'])
                ->with(['products' => self::lightProducts()]),
        ]);
    }

    /** Order as a plain array: products reduced to basics, secrets removed. */
    public static function present(Order $order): array
    {
        $hide = ['feedback_token', 'feedback_token_expires_at'];
        $order->makeHidden($hide);

        $items = fn ($products) => $products->map(fn ($p) => [
            'id'    => $p->id,
            'name'  => $p->name,
            'sku'   => $p->sku,
            'slug'  => $p->slug,
            'pivot' => $p->pivot ? $p->pivot->toArray() : null,
        ])->values();

        $order->setRelation('products', $items($order->products));
        foreach ($order->sub_orders as $sub) {
            $sub->makeHidden($hide);
            $sub->setRelation('products', $items($sub->products));
        }

        return $order->toArray();
    }

    /** Expression: total of paid orders that are not cancelled. */
    public static function paidRevenueSql(): string
    {
        $cancelled = OrderStatus::whereIn('slug', ['cancelled', 'refunded'])->pluck('id')->map(fn ($i) => (int) $i)->all();
        $notCancelled = $cancelled ? ' AND order_status_id NOT IN (' . implode(',', $cancelled) . ')' : '';
        $paid = "'" . implode("','", self::PAID) . "'";

        return "COALESCE(SUM(CASE WHEN LOWER(payment_status) IN ($paid)$notCancelled THEN total ELSE 0 END), 0)";
    }

    public static function splitList(string $value): array
    {
        return array_slice(array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen')), 0, self::MAX_LIST_VALUES);
    }

    private static function whereAnyOf($query, string $column, string $value)
    {
        $values = array_map('strtolower', self::splitList($value));
        return $values ? $query->whereIn(DB::raw("LOWER($column)"), $values) : $query;
    }

    private static function lightProducts(): \Closure
    {
        return fn ($q) => $q
            ->without(['variations', 'variations.attribute_values', 'deliveryOptions', 'product_thumbnail', 'product_meta_image', 'product_galleries', 'brand'])
            ->select('products.id', 'products.name', 'products.sku', 'products.slug');
    }
}
