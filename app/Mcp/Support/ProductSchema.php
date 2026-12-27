<?php

namespace App\Mcp\Support;

use Illuminate\Contracts\JsonSchema\JsonSchema;

/** The editable product fields, as described to the MCP client. */
class ProductSchema
{
    public static function fields(JsonSchema $schema): array
    {
        $ids = fn () => $schema->array()->items($schema->integer());
        $stock = fn () => $schema->string()->enum(['in_stock', 'out_of_stock']);

        $fields = [
            'new_sku' => $schema->string()->description('Change the SKU to this.'),
            'name' => $schema->string()->description('Renaming also changes the product URL.'),
            'type' => $schema->string()->enum(['simple', 'classified']),
            'short_description' => $schema->string(),
            'description' => $schema->string()->description('Full description (HTML allowed).'),
            'unit' => $schema->string(),
            'weight' => $schema->integer(),
            'price' => $schema->number()->description('Regular price.'),
            'sale_price' => $schema->number()->description('Lower than price. null removes it.'),
            'discount' => $schema->number()->description('Percent.'),
            'sale_starts_at' => $schema->string()->description('YYYY-MM-DD'),
            'sale_expired_at' => $schema->string()->description('YYYY-MM-DD HH:MM:SS'),
            'quantity' => $schema->integer(),
            'stock_status' => $stock(),
            'voucher_validity_days' => $schema->integer(),
            'external_url' => $schema->string(),
            'external_button_text' => $schema->string(),
            'shipping_days' => $schema->string(),
            'standard_shipping_days' => $schema->integer(),
            'expedited_shipping_days' => $schema->integer(),
            'standard_shipping_price' => $schema->number(),
            'expedited_shipping_price' => $schema->number(),
            'brand_id' => $schema->integer(),
            'tax_id' => $schema->integer(),
            'estimated_delivery_text' => $schema->string(),
            'return_policy_text' => $schema->string(),
            'meta_title' => $schema->string(),
            'meta_description' => $schema->string(),
        ];

        foreach ([
            'is_sale_enable', 'status', 'is_approved', 'is_permanently_disabled', 'is_featured', 'is_trending',
            'is_return', 'is_cod', 'is_layby_disabled', 'is_free_shipping', 'is_gift_card', 'is_external',
            'zambia_only', 'zimbabwe_only', 'sa_only', 'safe_checkout', 'secure_checkout', 'social_share',
            'encourage_order', 'encourage_view', 'has_expedited_shipping',
        ] as $flag) {
            $fields[$flag] = $schema->boolean();
        }

        foreach (['category_ids', 'tag_ids'] as $key) {
            $fields[$key] = $ids()->description('Replaces the whole list.');
            $fields["add_{$key}"] = $ids();
            $fields["remove_{$key}"] = $ids();
        }

        return $fields + [
            'thumbnail_url' => $schema->string()->description('https image URL. null removes.'),
            'meta_image_url' => $schema->string(),
            'size_chart_url' => $schema->string(),
            'add_gallery_urls' => $schema->array()->items($schema->string()),
            'remove_gallery_ids' => $ids()->description('Gallery image ids from get-product.'),
            'gallery_order' => $ids()->description('Gallery image ids in display order.'),
            'delivery_options' => $schema->array()->items($schema->object([
                'id' => $schema->integer()->description('Omit to match by label, or add a new one.'),
                'label' => $schema->string(),
                'delivery_text' => $schema->string(),
                'delivery_days' => $schema->integer(),
                'price' => $schema->number(),
                'sale_price' => $schema->number(),
                'quantity' => $schema->integer(),
                'stock_status' => $stock(),
                'sku' => $schema->string(),
                'status' => $schema->boolean(),
                'is_default' => $schema->boolean(),
            ]))->description('Options to change or add. Others are left alone.'),
            'remove_delivery_option_ids' => $ids(),
            'variations' => $schema->array()->items($schema->object([
                'id' => $schema->integer()->description('Omit (with a new sku) to add a variation.'),
                'name' => $schema->string(),
                'sku' => $schema->string(),
                'price' => $schema->number(),
                'sale_price' => $schema->number(),
                'quantity' => $schema->integer(),
                'stock_status' => $stock(),
                'status' => $schema->boolean(),
                'zambia_only' => $schema->boolean(),
                'zimbabwe_only' => $schema->boolean(),
                'sa_only' => $schema->boolean(),
                'image_url' => $schema->string(),
                'attribute_value_ids' => $ids()->description('From list-catalog kind attribute_values.'),
                'new_attributes' => $schema->array()->items($schema->object([
                    'name' => $schema->string(),
                    'value' => $schema->string(),
                ]))->description('Found by name and value, or created.'),
            ]))->description('Variations to change or add.'),
            'remove_variation_ids' => $ids(),
        ];
    }
}
