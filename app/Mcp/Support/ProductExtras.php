<?php

namespace App\Mcp\Support;

use App\Models\Attachment;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductDeliveryOption;
use App\Models\Variation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The parts of the edit product page that are not plain columns: images, delivery options, variations. */
class ProductExtras
{
    private const IMAGE_COLUMNS = [
        'thumbnail_url' => 'product_thumbnail_id',
        'meta_image_url' => 'product_meta_image_id',
        'size_chart_url' => 'size_chart_image_id',
    ];

    private const OPTION_FIELDS = ['label', 'delivery_text', 'delivery_days', 'price', 'sale_price', 'quantity', 'stock_status', 'sku', 'status', 'is_default'];

    private const VARIATION_FIELDS = ['name', 'sku', 'price', 'sale_price', 'quantity', 'stock_status', 'status', 'zambia_only', 'zimbabwe_only', 'sa_only'];

    public static function rules(): array
    {
        $url = 'sometimes|nullable|url|starts_with:https://|max:2000';

        return [
            'thumbnail_url' => $url,
            'meta_image_url' => $url,
            'size_chart_url' => $url,
            'add_gallery_urls' => 'sometimes|array|max:20',
            'add_gallery_urls.*' => 'url|starts_with:https://|max:2000',
            'remove_gallery_ids' => 'sometimes|array',
            'remove_gallery_ids.*' => 'integer',
            'gallery_order' => 'sometimes|array',
            'gallery_order.*' => 'integer',

            'delivery_options' => 'sometimes|array|max:10',
            'delivery_options.*.id' => 'nullable|integer',
            'delivery_options.*.label' => 'sometimes|required|string|max:100',
            'delivery_options.*.delivery_text' => 'sometimes|nullable|string|max:150',
            'delivery_options.*.delivery_days' => 'sometimes|nullable|integer|min:0',
            'delivery_options.*.price' => 'sometimes|required|numeric|min:0',
            'delivery_options.*.sale_price' => 'sometimes|nullable|numeric|min:0',
            'delivery_options.*.quantity' => 'sometimes|required|integer|min:0',
            'delivery_options.*.stock_status' => 'sometimes|required|in:in_stock,out_of_stock',
            'delivery_options.*.sku' => 'sometimes|nullable|string|max:100',
            'delivery_options.*.status' => 'sometimes|required|boolean',
            'delivery_options.*.is_default' => 'sometimes|required|boolean',
            'remove_delivery_option_ids' => 'sometimes|array',
            'remove_delivery_option_ids.*' => 'integer',

            'variations' => 'sometimes|array|max:50',
            'variations.*.id' => 'nullable|integer',
            'variations.*.name' => 'sometimes|required|string|max:255',
            'variations.*.sku' => 'sometimes|nullable|string|max:100',
            'variations.*.price' => 'sometimes|required|numeric|min:0',
            'variations.*.sale_price' => 'sometimes|nullable|numeric|min:0',
            'variations.*.quantity' => 'sometimes|required|integer|min:0',
            'variations.*.stock_status' => 'sometimes|required|in:in_stock,out_of_stock',
            'variations.*.status' => 'sometimes|required|boolean',
            'variations.*.zambia_only' => 'sometimes|required|boolean',
            'variations.*.zimbabwe_only' => 'sometimes|required|boolean',
            'variations.*.sa_only' => 'sometimes|required|boolean',
            'variations.*.image_url' => $url,
            'variations.*.attribute_value_ids' => 'sometimes|array|min:1',
            'variations.*.attribute_value_ids.*' => 'integer|exists:attribute_values,id',
            'variations.*.new_attributes' => 'sometimes|array',
            'variations.*.new_attributes.*.name' => 'required|string|max:255',
            'variations.*.new_attributes.*.value' => 'required|string|max:255',
            'remove_variation_ids' => 'sometimes|array',
            'remove_variation_ids.*' => 'integer',
        ];
    }

    public static function willHaveDeliveryOptions(Product $product, array $changes): bool
    {
        foreach ($changes['delivery_options'] ?? [] as $row) {
            if (empty($row['id']) && ($row['status'] ?? true)) {
                return true;
            }
        }

        return ProductDeliveryOption::where('product_id', $product->id)->where('status', 1)
            ->whereNotIn('id', $changes['remove_delivery_option_ids'] ?? [])->exists();
    }

    /**
     * Check the requested image, delivery option and variation changes without writing anything.
     * Returns an error message, or ['diff' => [...], 'images' => fn(Product): array, 'after' => fn(Product): void].
     */
    public static function plan(Product $product, array $changes): array|string
    {
        $diff = [];

        foreach (self::IMAGE_COLUMNS as $key => $column) {
            if (!array_key_exists($key, $changes)) {
                continue;
            }
            $from = $product->{$column} ? DB::table('attachments')->where('id', $product->{$column})->value('image_url') : null;
            if ($from !== $changes[$key]) {
                $diff[$key] = [$from, $changes[$key]];
            }
        }

        $gallery = DB::table('product_images')->where('product_id', $product->id)->pluck('attachment_id')->map(fn ($id) => (int) $id)->all();
        $removeImages = array_values(array_intersect($gallery, array_map('intval', $changes['remove_gallery_ids'] ?? [])));
        $addImages = $changes['add_gallery_urls'] ?? [];
        $order = array_map('intval', $changes['gallery_order'] ?? []);
        if ($addImages) {
            $diff['gallery_added'] = $addImages;
        }
        if ($removeImages) {
            $diff['gallery_removed'] = $removeImages;
        }
        if ($order) {
            if (array_diff($order, $gallery)) {
                return 'gallery_order contains images that are not in this product\'s gallery.';
            }
            $diff['gallery_order'] = $order;
        }

        $options = self::planOptions($product, $changes);
        if (is_string($options)) {
            return $options;
        }
        $variations = self::planVariations($product, $changes);
        if (is_string($variations)) {
            return $variations;
        }
        $diff += $options['diff'] + $variations['diff'];

        return [
            'diff' => $diff,
            'images' => function (Product $product) use ($changes, $diff, $addImages, $removeImages, $order) {
                $columns = [];
                foreach (self::IMAGE_COLUMNS as $key => $column) {
                    if (isset($diff[$key])) {
                        $columns[$column] = $changes[$key] ? self::attachment($changes[$key]) : null;
                    }
                }
                if ($removeImages) {
                    $product->product_galleries()->detach($removeImages);
                }
                if ($addImages) {
                    $product->product_galleries()->syncWithoutDetaching(array_map(fn ($url) => self::attachment($url), $addImages));
                }
                if ($order && Product::galleryPositionColumnExists()) {
                    foreach ($order as $position => $attachmentId) {
                        DB::table('product_images')->where('product_id', $product->id)
                            ->where('attachment_id', $attachmentId)->update(['position' => $position]);
                    }
                }

                return $columns;
            },
            'after' => function (Product $product) use ($options, $variations) {
                $variations['apply']($product);
                $options['apply']($product);
            },
        ];
    }

    private static function planOptions(Product $product, array $changes): array|string
    {
        $existing = ProductDeliveryOption::where('product_id', $product->id)->get();
        $diff = [];
        $writes = [];

        foreach ($changes['delivery_options'] ?? [] as $row) {
            // Match by id, else by label, so one bulk instruction works across many SKUs.
            $option = !empty($row['id'])
                ? $existing->firstWhere('id', (int) $row['id'])
                : $existing->first(fn ($o) => isset($row['label']) && strcasecmp($o->label, trim($row['label'])) === 0);
            if (!empty($row['id']) && !$option) {
                return "Delivery option {$row['id']} does not belong to this product.";
            }
            if (!$option && !isset($row['label'], $row['price'], $row['quantity'])) {
                return 'A new delivery option needs label, price and quantity.';
            }

            $data = array_intersect_key($row, array_flip(self::OPTION_FIELDS));
            if ($option) {
                unset($data['label']);
                if (!empty($row['id']) && isset($row['label'])) {
                    $data['label'] = $row['label']; // renaming needs the id
                }
            }
            $price = (float) ($data['price'] ?? $option?->price);
            $sale = array_key_exists('sale_price', $data) ? $data['sale_price'] : $option?->sale_price;
            if ((array_key_exists('price', $data) || array_key_exists('sale_price', $data)) && $sale > 0 && $sale >= $price) {
                return "Delivery option sale price {$sale} must be lower than its price {$price}.";
            }
            if (isset($data['quantity']) && (int) $data['quantity'] === 0) {
                $data['stock_status'] = 'out_of_stock';
            }

            $changed = [];
            foreach ($data as $field => $value) {
                if (!$option || $option->{$field} != $value) {
                    $changed[$field] = [$option?->{$field}, $value];
                }
            }
            if ($changed) {
                $diff['delivery option ' . ($option?->label ?? $row['label'])] = $changed;
                $writes[] = [$option, $data];
            }
        }

        $remove = $existing->whereIn('id', array_map('intval', $changes['remove_delivery_option_ids'] ?? []));
        if ($remove->isNotEmpty()) {
            $diff['delivery_options_removed'] = $remove->pluck('label')->values()->all();
        }

        return [
            'diff' => $diff,
            'apply' => function (Product $product) use ($writes, $remove, $existing) {
                foreach ($writes as [$option, $data]) {
                    if (!empty($data['is_default'])) {
                        ProductDeliveryOption::where('product_id', $product->id)->update(['is_default' => false]);
                    }
                    if ($option) {
                        $option->update($data);
                    } else {
                        ProductDeliveryOption::create($data + [
                            'product_id' => $product->id,
                            'stock_status' => 'in_stock',
                            'status' => true,
                            'sort_order' => (int) $existing->max('sort_order') + 1,
                        ]);
                    }
                }
                $remove->each->delete();
                if ($writes || $remove->isNotEmpty()) {
                    ProductDeliveryOption::syncProduct($product->id);
                }
            },
        ];
    }

    private static function planVariations(Product $product, array $changes): array|string
    {
        $existing = Variation::query()->setEagerLoads([])->where('product_id', $product->id)->whereNull('deleted_at')->get();
        $diff = [];
        $writes = [];

        foreach ($changes['variations'] ?? [] as $row) {
            $variation = !empty($row['id'])
                ? $existing->firstWhere('id', (int) $row['id'])
                : (!empty($row['sku']) ? $existing->firstWhere('sku', $row['sku']) : null);
            if (!empty($row['id']) && !$variation) {
                return "Variation {$row['id']} does not belong to this product.";
            }
            $hasAttributes = !empty($row['attribute_value_ids']) || !empty($row['new_attributes']);
            if (!$variation && (!isset($row['name'], $row['price'], $row['quantity']) || !$hasAttributes)) {
                return 'A new variation needs name, price, quantity and attribute_value_ids or new_attributes.';
            }

            $data = array_intersect_key($row, array_flip(self::VARIATION_FIELDS));
            $price = (float) ($data['price'] ?? $variation?->price);
            $sale = array_key_exists('sale_price', $data) ? $data['sale_price'] : $variation?->sale_price;
            if ((array_key_exists('price', $data) || array_key_exists('sale_price', $data)) && $sale > 0 && $sale >= $price) {
                return "Variation sale price {$sale} must be lower than its price {$price}.";
            }

            $changed = [];
            foreach ($data as $field => $value) {
                if (!$variation || $variation->{$field} != $value) {
                    $changed[$field] = [$variation?->{$field}, $value];
                }
            }
            foreach (['image_url', 'attribute_value_ids', 'new_attributes'] as $key) {
                if (!empty($row[$key])) {
                    $changed[$key] = $row[$key];
                }
            }
            if ($changed) {
                $diff['variation ' . ($variation?->id ?? 'new: ' . $row['name'])] = $changed;
                $writes[] = [$variation, $data, $row];
            }
        }

        $remove = $existing->whereIn('id', array_map('intval', $changes['remove_variation_ids'] ?? []));
        if ($remove->isNotEmpty()) {
            $diff['variations_removed'] = $remove->pluck('name')->values()->all();
        }

        return [
            'diff' => $diff,
            'apply' => function (Product $product) use ($writes, $remove) {
                $attributesChanged = $remove->isNotEmpty();

                foreach ($writes as [$variation, $data, $row]) {
                    if (!empty($row['image_url'])) {
                        $data['variation_image_id'] = self::attachment($row['image_url']);
                        $product->product_galleries()->syncWithoutDetaching([$data['variation_image_id']]);
                    }
                    if ($variation) {
                        $variation->forceFill($data)->save();
                    } else {
                        $variation = Variation::create($data + [
                            'product_id' => $product->id,
                            'status' => 1,
                            'stock_status' => (int) $data['quantity'] > 0 ? 'in_stock' : 'out_of_stock',
                        ]);
                    }

                    $valueIds = $row['attribute_value_ids'] ?? [];
                    foreach ($row['new_attributes'] ?? [] as $new) {
                        $valueIds[] = self::attributeValue($new['name'], $new['value']);
                    }
                    if ($valueIds) {
                        $variation->attribute_values()->sync(array_unique($valueIds));
                        $attributesChanged = true;
                    }
                }

                foreach ($remove as $variation) {
                    $variation->attribute_values()->detach();
                    $variation->delete();
                }

                if ($attributesChanged) {
                    // The shop reads a product's attributes from product_attributes.
                    $product->attributes()->sync(DB::table('variation_attribute_values as vav')
                        ->join('attribute_values as av', 'vav.attribute_value_id', '=', 'av.id')
                        ->join('variations as v', 'vav.variation_id', '=', 'v.id')
                        ->where('v.product_id', $product->id)->whereNull('v.deleted_at')
                        ->pluck('av.attribute_id')->unique()->all());
                }
            },
        ];
    }

    /** Images are referenced by URL (as the product imports do); nothing is downloaded. */
    public static function attachment(string $url): int
    {
        $existing = Attachment::where('image_url', $url)->value('id');
        if ($existing) {
            return (int) $existing;
        }
        $name = basename((string) parse_url($url, PHP_URL_PATH)) ?: 'image';
        $uuid = (string) Str::uuid();

        Attachment::create([
            'uuid' => $uuid,
            'name' => $name,
            'file_name' => $url,
            'disk' => 'public',
            'mime_type' => 'image/jpeg',
            'size' => 0,
            'image_url' => $url,
            'original_url' => $url,
        ]);

        // Read the id back by uuid.
        return (int) Attachment::where('uuid', $uuid)->value('id');
    }

    private static function attributeValue(string $name, string $value): int
    {
        $name = trim($name);
        $value = trim($value);
        $attribute = Attribute::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? self::createOwned(Attribute::class, ['name' => $name, 'slug' => Str::slug($name), 'status' => 1]);

        $found = AttributeValue::where('attribute_id', $attribute->id)
            ->whereRaw('LOWER(value) = ?', [mb_strtolower($value)])->first()
            ?? self::createOwned(AttributeValue::class, ['attribute_id' => $attribute->id, 'value' => $value, 'slug' => Str::slug($value)]);

        return (int) $found->id;
    }

    /**
     * These models take created_by_id from the `api` guard, which is empty for a connector sign-in,
     * so create them without that hook and record the signed-in admin.
     */
    private static function createOwned(string $model, array $attributes)
    {
        return $model::withoutEvents(fn () => $model::create($attributes + ['created_by_id' => auth()->id()]));
    }
}
