<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\ProductAdmin;
use App\Models\Product;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Create a new simple product. It is created switched OFF with no images, so it is not visible in the shop until someone adds images and switches it on (update-products, status true). Confirm the details with the user first.')]
class CreateProduct extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('product.create')) {
            return Response::error("You need the 'product.create' permission to create products.");
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:100',
            'price' => 'required|numeric|min:0.01',
            'quantity' => 'required|integer|min:0',
            'short_description' => 'nullable|string',
            'description' => 'nullable|string',
            'unit' => 'nullable|string|max:50',
            'weight' => 'nullable|integer|min:0',
            'brand_id' => 'nullable|integer|exists:product_brands,id',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'integer|exists:categories,id',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'integer|exists:tags,id',
        ]);

        if (ProductAdmin::query()->withTrashed()->where('sku', $data['sku'])->exists()) {
            return Response::error("SKU {$data['sku']} is already used.");
        }

        $slug = $base = Str::slug($data['name']);
        for ($i = 1; ProductAdmin::query()->withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        try {
            $product = DB::transaction(function () use ($data, $slug, $user) {
                $attributes = collect($data)->except(['category_ids', 'tag_ids'])->all() + [
                    'slug' => $slug,
                    'type' => 'simple',
                    'status' => 0,
                    'is_approved' => 1,
                    'stock_status' => $data['quantity'] > 0 ? 'in_stock' : 'out_of_stock',
                ];
                $product = Product::create($attributes);
                $product->categories()->sync($data['category_ids'] ?? []);
                $product->tags()->sync($data['tag_ids'] ?? []);
                ProductAdmin::record($user, $product, 'created', ['sku' => [null, $product->sku], 'price' => [null, $product->price]]);

                return $product;
            });
        } catch (\Throwable $e) {
            report($e);

            return Response::error("Something failed while creating. Check for SKU {$data['sku']} with get-product before retrying.");
        }
        ProductAdmin::bumpCache();

        return Response::json(['created' => ProductAdmin::summary($product)]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'sku' => $schema->string()->required(),
            'price' => $schema->number()->required(),
            'quantity' => $schema->integer()->required(),
            'short_description' => $schema->string(),
            'description' => $schema->string(),
            'unit' => $schema->string(),
            'weight' => $schema->integer(),
            'brand_id' => $schema->integer(),
            'category_ids' => $schema->array()->items($schema->integer()),
            'tag_ids' => $schema->array()->items($schema->integer()),
        ];
    }
}
