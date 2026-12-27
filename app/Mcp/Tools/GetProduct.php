<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\ProductAdmin;
use App\Models\Product;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get one product by id or SKU with descriptions, categories, tags, brand, variations and delivery options.')]
#[IsReadOnly]
class GetProduct extends Tool
{
    public function handle(Request $request): Response
    {
        $ref = $request->validate([
            'id' => 'nullable|integer|required_without:sku',
            'sku' => 'nullable|string|required_without:id',
        ]);

        $product = ProductAdmin::find($ref);
        if (!$product) {
            return Response::error('Product not found.');
        }

        $product->load(['categories:id,name', 'tags:id,name', 'brand:id,name', 'allDeliveryOptions']);
        $url = fn ($id) => $id ? DB::table('attachments')->where('id', $id)->value('image_url') : null;
        $gallery = DB::table('product_images')
            ->join('attachments', 'attachments.id', '=', 'product_images.attachment_id')
            ->where('product_images.product_id', $product->id)
            ->when(Product::galleryPositionColumnExists(), fn ($q) => $q->orderByRaw('product_images.position asc nulls last'))
            ->orderBy('product_images.id')->get(['attachments.id', 'attachments.image_url']);
        $variations = \App\Models\Variation::query()->setEagerLoads([])->with('attribute_values:id,value,attribute_id')
            ->where('product_id', $product->id)->whereNull('deleted_at')->orderBy('id')->get();

        return Response::json(ProductAdmin::summary($product) + [
            'slug' => $product->slug,
            'thumbnail_url' => $url($product->product_thumbnail_id),
            'meta_image_url' => $url($product->product_meta_image_id),
            'size_chart_url' => $url($product->size_chart_image_id),
            'gallery' => $gallery,
            'short_description' => $product->short_description,
            'description' => $product->getAttribute('description'),
            'unit' => $product->unit,
            'weight' => $product->weight,
            'sale_starts_at' => $product->sale_starts_at?->toDateTimeString(),
            'sale_expired_at' => $product->sale_expired_at?->toDateTimeString(),
            'is_featured' => (bool) $product->is_featured,
            'is_trending' => (bool) $product->is_trending,
            'is_cod' => (bool) $product->is_cod,
            'is_layby_disabled' => (bool) $product->is_layby_disabled,
            'is_free_shipping' => (bool) $product->is_free_shipping,
            'is_permanently_disabled' => (bool) $product->is_permanently_disabled,
            'estimated_delivery_text' => $product->estimated_delivery_text,
            'meta_title' => $product->meta_title,
            'meta_description' => $product->getAttribute('meta_description'),
            'categories' => $product->categories->map->only(['id', 'name'])->all(),
            'tags' => $product->tags->map->only(['id', 'name'])->all(),
            'brand' => $product->brand?->only(['id', 'name']),
            'variations' => $variations->map(fn ($v) => $v->only(['id', 'name', 'sku', 'price', 'sale_price', 'quantity', 'stock_status', 'status', 'zambia_only', 'zimbabwe_only', 'sa_only']) + [
                'image_url' => $url($v->variation_image_id),
                'attribute_value_ids' => $v->attribute_values->pluck('id')->all(),
                'attribute_values' => $v->attribute_values->pluck('value')->all(),
            ])->all(),
            'delivery_options' => $product->allDeliveryOptions->map(fn ($o) => $o->only(['id', 'label', 'delivery_text', 'delivery_days', 'price', 'sale_price', 'quantity', 'stock_status', 'sku', 'status', 'is_default']))->all(),
        ] + $product->only([
            'discount', 'is_return', 'is_gift_card', 'voucher_validity_days', 'is_external', 'external_url',
            'external_button_text', 'zambia_only', 'zimbabwe_only', 'sa_only', 'safe_checkout', 'secure_checkout',
            'social_share', 'encourage_order', 'encourage_view', 'shipping_days', 'has_expedited_shipping',
            'standard_shipping_days', 'expedited_shipping_days', 'standard_shipping_price',
            'expedited_shipping_price', 'tax_id', 'return_policy_text',
        ]));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Product id (give this or sku).'),
            'sku' => $schema->string()->description('Product SKU (give this or id).'),
        ];
    }
}
