<?php

namespace App\Mcp\Support;

use App\Models\Product;
use App\Models\ProductDeliveryOption;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Shared product reads and writes for the MCP tools. Nothing here deletes a product. */
class ProductAdmin
{
    /** Columns copied as-is from an update request onto the product: every field on the edit page. */
    private const COLUMNS = [
        'name', 'type', 'short_description', 'description', 'unit', 'weight', 'price', 'sale_price', 'discount',
        'is_sale_enable', 'sale_starts_at', 'sale_expired_at', 'quantity', 'stock_status',
        'status', 'is_approved', 'is_permanently_disabled', 'is_featured', 'is_trending', 'is_return',
        'is_cod', 'is_layby_disabled', 'is_free_shipping', 'is_gift_card', 'voucher_validity_days',
        'is_external', 'external_url', 'external_button_text', 'zambia_only', 'zimbabwe_only', 'sa_only',
        'safe_checkout', 'secure_checkout', 'social_share', 'encourage_order', 'encourage_view',
        'shipping_days', 'has_expedited_shipping', 'standard_shipping_days', 'expedited_shipping_days',
        'standard_shipping_price', 'expedited_shipping_price', 'brand_id', 'tax_id',
        'estimated_delivery_text', 'return_policy_text', 'meta_title', 'meta_description',
    ];

    private const FLAGS = [
        'is_sale_enable', 'status', 'is_approved', 'is_permanently_disabled', 'is_featured', 'is_trending',
        'is_return', 'is_cod', 'is_layby_disabled', 'is_free_shipping', 'is_gift_card', 'is_external',
        'zambia_only', 'zimbabwe_only', 'sa_only', 'safe_checkout', 'secure_checkout', 'social_share',
        'encourage_order', 'encourage_view', 'has_expedited_shipping',
    ];

    /** Keys that hold lists; an empty list is meaningful ("remove all"). */
    public const LIST_KEYS = ['category_ids', 'tag_ids'];

    public static function changeRules(string $prefix = ''): array
    {
        $rules = [
            'name' => 'sometimes|required|string|max:255',
            'new_sku' => 'sometimes|required|string|max:100',
            'type' => 'sometimes|required|in:simple,classified',
            'short_description' => 'sometimes|nullable|string',
            'description' => 'sometimes|nullable|string',
            'unit' => 'sometimes|nullable|string|max:50',
            'weight' => 'sometimes|nullable|integer|min:0',
            'price' => 'sometimes|required|numeric|min:0.01',
            'sale_price' => 'sometimes|nullable|numeric|min:0.01',
            'discount' => 'sometimes|nullable|numeric|min:0|max:100',
            'sale_starts_at' => 'sometimes|nullable|date',
            'sale_expired_at' => 'sometimes|nullable|date',
            'quantity' => 'sometimes|required|integer|min:0',
            'stock_status' => 'sometimes|required|in:in_stock,out_of_stock',
            'voucher_validity_days' => 'sometimes|nullable|integer|min:0',
            'external_url' => 'sometimes|nullable|url',
            'external_button_text' => 'sometimes|nullable|string|max:255',
            'shipping_days' => 'sometimes|nullable|string|max:255',
            'standard_shipping_days' => 'sometimes|nullable|integer|min:0',
            'expedited_shipping_days' => 'sometimes|nullable|integer|min:0',
            'standard_shipping_price' => 'sometimes|nullable|numeric|min:0',
            'expedited_shipping_price' => 'sometimes|nullable|numeric|min:0',
            'brand_id' => 'sometimes|nullable|integer|exists:product_brands,id',
            'tax_id' => 'sometimes|nullable|integer|exists:taxes,id',
            'estimated_delivery_text' => 'sometimes|nullable|string|max:255',
            'return_policy_text' => 'sometimes|nullable|string',
            'meta_title' => 'sometimes|nullable|string|max:255',
            'meta_description' => 'sometimes|nullable|string',
        ];
        foreach (self::FLAGS as $flag) {
            $rules[$flag] = 'sometimes|required|boolean';
        }
        foreach (['category_ids' => 'categories', 'tag_ids' => 'tags'] as $key => $table) {
            foreach (['', 'add_', 'remove_'] as $op) {
                $rules[$op . $key] = 'sometimes|array';
                $rules[$op . $key . '.*'] = "integer|exists:{$table},id";
            }
        }
        $rules += ProductExtras::rules();

        return collect($rules)->mapWithKeys(fn ($rule, $key) => [$prefix . $key => $rule])->all();
    }

    /** A query without the model's heavy default eager loads and counts. */
    public static function query(): Builder
    {
        return Product::query()->setEagerLoads([])->withOnly([]);
    }

    public static function find(array $ref): ?Product
    {
        if (!empty($ref['id'])) {
            return self::query()->find($ref['id']);
        }
        if (!empty($ref['sku'])) {
            return self::query()->where('sku', $ref['sku'])->first();
        }

        return null;
    }

    public static function summary(Product $p): array
    {
        return [
            'id' => $p->id,
            'sku' => $p->sku,
            'name' => $p->name,
            'type' => $p->type,
            'price' => $p->price,
            'sale_price' => $p->sale_price,
            'is_sale_enable' => (bool) $p->is_sale_enable,
            'quantity' => $p->quantity,
            'stock_status' => $p->stock_status,
            'status' => (bool) $p->status,
            'is_approved' => (bool) $p->is_approved,
            'brand_id' => $p->brand_id,
        ];
    }

    /**
     * Apply (or, on a dry run, only describe) a set of changes to one product.
     * Returns ['id', 'sku', 'name', 'changes' => [field => [from, to]]] or ['error' => ...].
     */
    public static function update(Product $product, array $changes, $user, bool $dryRun): array
    {
        $result = ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name];

        $update = array_intersect_key($changes, array_flip(self::COLUMNS));
        if (!empty($update['is_permanently_disabled'])) {
            // Same as the edit page: permanently disabled products are always off.
            $update['status'] = false;
            $update['is_approved'] = false;
        }
        if (array_key_exists('new_sku', $changes)) {
            $update['sku'] = $changes['new_sku'];
            if (self::query()->withTrashed()->where('sku', $update['sku'])->where('id', '!=', $product->id)->exists()) {
                return $result + ['error' => "SKU {$update['sku']} is already used by another product."];
            }
        }

        // Price and stock come from the delivery options; the delivery text stays free to edit.
        $managed = array_diff(
            array_intersect(array_keys($update), ProductDeliveryOption::MANAGED_PRODUCT_FIELDS),
            ['estimated_delivery_text']
        );
        if ($managed && ProductExtras::willHaveDeliveryOptions($product, $changes)) {
            return $result + ['error' => 'This product has delivery options, which control ' . implode(', ', $managed) . '. Change them through delivery_options instead.'];
        }

        $stillDisabled = $update['is_permanently_disabled'] ?? $product->is_permanently_disabled;
        if ($stillDisabled && (!empty($update['status']) || !empty($update['is_approved']))) {
            return $result + ['error' => 'This product is permanently disabled and cannot be switched on.'];
        }

        $price = (float) ($update['price'] ?? $product->price);
        $sale = array_key_exists('sale_price', $update) ? $update['sale_price'] : $product->sale_price;
        $touchesPrice = array_key_exists('price', $update) || array_key_exists('sale_price', $update);
        if ($touchesPrice && $sale > 0 && $sale >= $price) {
            return $result + ['error' => "Sale price {$sale} must be lower than the regular price {$price}."];
        }

        $diff = [];
        foreach ($update as $field => $value) {
            $from = $product->getAttribute($field);
            $from = $from instanceof \DateTimeInterface ? $from->format('Y-m-d H:i:s') : $from;
            if ($from != $value || ($from === null) !== ($value === null)) {
                $diff[$field] = [$from, $value];
            } else {
                unset($update[$field]);
            }
        }

        // Like the edit page, renaming a product also renews its slug (its shop URL).
        if (isset($diff['name'])) {
            $slug = $base = Str::slug($update['name']);
            for ($i = 1; self::query()->withTrashed()->where('slug', $slug)->where('id', '!=', $product->id)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }
            if ($slug !== $product->slug) {
                $update['slug'] = $slug;
                $diff['slug'] = [$product->slug, $slug];
            }
        }

        $syncs = [];
        foreach (['category_ids' => 'categories', 'tag_ids' => 'tags'] as $key => $relation) {
            if (!array_key_exists($key, $changes) && empty($changes["add_{$key}"]) && empty($changes["remove_{$key}"])) {
                continue;
            }
            $from = $product->{$relation}()->allRelatedIds()->map(fn ($id) => (int) $id)->sort()->values()->all();
            $to = collect(array_key_exists($key, $changes) ? $changes[$key] : $from)
                ->merge($changes["add_{$key}"] ?? [])->map(fn ($id) => (int) $id)->unique()
                ->diff(array_map('intval', $changes["remove_{$key}"] ?? []))->sort()->values()->all();
            if ($from !== $to) {
                $diff[$key] = [$from, $to];
                $syncs[$relation] = $to;
            }
        }

        $extras = ProductExtras::plan($product, $changes);
        if (is_string($extras)) {
            return $result + ['error' => $extras];
        }
        $diff += $extras['diff'];

        $result['changes'] = $diff;
        if ($dryRun || !$diff) {
            return $result;
        }

        // The audit entry is written in the same transaction: no change without a record.
        DB::transaction(function () use ($product, $update, $syncs, $extras, $user, $diff) {
            foreach ($syncs as $relation => $ids) {
                $product->{$relation}()->sync($ids);
            }
            // Images first (they set columns), then the product, then delivery options,
            // which re-derive the product's price and stock.
            $update += $extras['images']($product);
            self::save($product, $update);
            $extras['after']($product);
            self::record($user, $product, 'updated', $diff);
        });

        return $result;
    }

    /** Save through Eloquent so search indexing and cache refresh run. */
    public static function save(Product $product, array $attributes): void
    {
        $product->load(['categories', 'tags', 'brand']); // used to rebuild search keywords
        $product->forceFill($attributes)->save();
    }

    public static function record($user, Product $product, string $verb, array $diff): void
    {
        ActivityLogger::make()->useLog('product')->event($verb)->on($product)->by($user)
            ->withProperties(['via' => 'mcp', 'changes' => $diff])
            ->log("Product '{$product->name}' (#{$product->id}) {$verb} via Claude (MCP) by {$user->email}");
    }

    public static function bumpCache(): void
    {
        Cache::put('products_cache_version', (int) Cache::get('products_cache_version', 1) + 1, now()->addDays(365));
    }
}
