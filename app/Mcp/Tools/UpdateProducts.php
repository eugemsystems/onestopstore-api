<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\ProductAdmin;
use App\Mcp\Support\ProductSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Edit existing products: everything on the admin edit product page, including images (by https URL), delivery options and variations. Two ways to use it. BULK, the same change to many products: give "skus" (up to 200 per call, split longer lists) and "set". INDIVIDUAL, different values per product: give "products", each with its sku or id and its own fields. category_ids and tag_ids replace the lists; add_/remove_ variants keep the others. Runs as a preview unless dry_run is false: show the user the preview and get their agreement before applying. Cannot delete products.')]
#[IsDestructive]
class UpdateProducts extends Tool
{
    private const MAX = 200;

    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('product.edit')) {
            return Response::error("You need the 'product.edit' permission to change products.");
        }

        $data = $request->validate([
            'dry_run' => 'nullable|boolean',
            'skus' => 'required_without:products|array|max:' . self::MAX,
            'skus.*' => 'required|string',
            'set' => 'required_with:skus|array',
            'products' => 'required_without:skus|array|max:' . self::MAX,
            'products.*.id' => 'nullable|integer',
            'products.*.sku' => 'nullable|string',
        ] + ProductAdmin::changeRules('products.*.') + ProductAdmin::changeRules('set.'));

        $bulk = !empty($data['skus']);
        if ($bulk && !empty($data['products'])) {
            return Response::error('Give either "skus" with "set", or "products", not both.');
        }

        if ($bulk) {
            $skus = array_values(array_unique(array_map('trim', $data['skus'])));
            $set = $this->keepEmptyLists($data['set'] ?? [], (array) $request->get('set'));
            if (!$set) {
                return Response::error('"set" has no recognised fields.');
            }
            if (count($skus) > 1 && array_intersect_key($set, array_flip(['name', 'new_sku']))) {
                return Response::error('name and new_sku must be different for each product: use "products".');
            }
            $items = array_map(fn ($sku) => ['sku' => $sku] + $set, $skus);
        } else {
            $raw = array_values((array) $request->get('products'));
            $items = [];
            foreach (array_values($data['products']) as $i => $item) {
                $items[] = $this->keepEmptyLists($item, (array) ($raw[$i] ?? []));
            }
        }

        set_time_limit(300);
        $dryRun = (bool) ($data['dry_run'] ?? true);
        $results = [];
        $changed = 0;

        foreach ($items as $item) {
            $product = ProductAdmin::find($item);
            if (!$product) {
                $results[] = $this->notFound($item);
                continue;
            }

            try {
                $result = ProductAdmin::update($product, $item, $user, $dryRun);
            } catch (\Throwable $e) {
                report($e);
                $result = ['id' => $product->id, 'sku' => $product->sku, 'error' => 'Something failed while saving. Check this product with get-product before retrying.'];
            }
            $changed += !empty($result['changes']) ? 1 : 0;
            if (count($items) > 10 && !empty($result['changes'])) {
                array_walk_recursive($result['changes'], function (&$v) {
                    $v = is_string($v) ? mb_strimwidth($v, 0, 80, '...') : $v;
                });
            }
            $results[] = $result;
        }

        if (!$dryRun && $changed) {
            ProductAdmin::bumpCache();
        }

        return Response::json([
            'dry_run' => $dryRun,
            'requested' => count($items),
            $dryRun ? 'would_change' : 'changed' => $changed,
            'errors' => count(array_filter($results, fn ($r) => isset($r['error']))),
            'results' => $results,
        ]);
    }

    /** Validation drops empty lists, but "category_ids": [] means "remove them all". */
    private function keepEmptyLists(array $validated, array $raw): array
    {
        foreach (ProductAdmin::LIST_KEYS as $key) {
            if (array_key_exists($key, $raw) && $raw[$key] === []) {
                $validated[$key] = [];
            }
        }

        return $validated;
    }

    private function notFound(array $item): array
    {
        $result = ['id' => $item['id'] ?? null, 'sku' => $item['sku'] ?? null, 'error' => 'Product not found.'];
        if (!empty($item['sku'])) {
            $parent = DB::table('variations')->where('sku', $item['sku'])->whereNull('deleted_at')->value('product_id');
            if ($parent) {
                $result['error'] = "This is a variation SKU of product id {$parent}. Edit it through that product's variations.";
            }
        }

        return $result;
    }

    public function schema(JsonSchema $schema): array
    {
        $item = $schema->object([
            'id' => $schema->integer()->description('Product id (give this or sku).'),
            'sku' => $schema->string()->description('Current SKU (give this or id).'),
        ] + ProductSchema::fields($schema));

        return [
            'skus' => $schema->array()->items($schema->string())->description('BULK: SKUs that all get the changes in "set".'),
            'set' => $schema->object(ProductSchema::fields($schema))->description('BULK: the changes applied to every SKU in "skus".'),
            'products' => $schema->array()->items($item)->description('INDIVIDUAL: products with their own changes.'),
            'dry_run' => $schema->boolean()->description('Default true (preview only). Set false to save.'),
        ];
    }
}
