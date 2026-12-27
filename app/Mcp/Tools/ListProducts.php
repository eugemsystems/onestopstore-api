<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\ProductAdmin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search and browse products (newest first). Filter by text (name or SKU), exact SKUs, brand, category, on/off status, stock status or a low-stock threshold. Returns totals and up to 50 products per page.')]
#[IsReadOnly]
class ListProducts extends Tool
{
    public function handle(Request $request): Response
    {
        $f = $request->validate([
            'search' => 'nullable|string|max:150',
            'skus' => 'nullable|array|max:200',
            'skus.*' => 'string',
            'brand_id' => 'nullable|integer',
            'category_id' => 'nullable|integer',
            'status' => 'nullable|boolean',
            'stock_status' => 'nullable|in:in_stock,out_of_stock',
            'max_quantity' => 'nullable|integer|min:0',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $query = ProductAdmin::query()
            ->when($f['search'] ?? null, function ($q, $s) {
                $like = '%' . addcslashes($s, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'ILIKE', $like)->orWhere('sku', 'ILIKE', $like));
            })
            ->when($f['skus'] ?? null, fn ($q, $skus) => $q->whereIn('sku', $skus))
            ->when($f['brand_id'] ?? null, fn ($q, $id) => $q->where('brand_id', $id))
            ->when($f['category_id'] ?? null, fn ($q, $id) => $q->whereHas('categories', fn ($c) => $c->where('categories.id', $id)))
            ->when(isset($f['status']), fn ($q) => $q->where('status', (int) $f['status']))
            ->when($f['stock_status'] ?? null, fn ($q, $s) => $q->where('stock_status', $s))
            ->when(isset($f['max_quantity']), fn ($q) => $q->where('quantity', '<=', $f['max_quantity']));

        $perPage = $f['per_page'] ?? 25;
        $page = $f['page'] ?? 1;
        $total = (clone $query)->count();

        return Response::json([
            'total' => $total,
            'page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'products' => $query->orderByDesc('id')->forPage($page, $perPage)->get()
                ->map(fn ($p) => ProductAdmin::summary($p))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of a product name or SKU.'),
            'skus' => $schema->array()->items($schema->string())->description('Exact SKUs to look up.'),
            'brand_id' => $schema->integer(),
            'category_id' => $schema->integer(),
            'status' => $schema->boolean()->description('true = switched on, false = switched off.'),
            'stock_status' => $schema->string()->enum(['in_stock', 'out_of_stock']),
            'max_quantity' => $schema->integer()->description('Only products with quantity at or below this.'),
            'page' => $schema->integer(),
            'per_page' => $schema->integer()->description('Up to 50.'),
        ];
    }
}
