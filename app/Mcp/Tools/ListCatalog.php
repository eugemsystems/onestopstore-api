<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Look up category, tag, brand, tax or attribute value ids by name, for filtering or assigning products.')]
#[IsReadOnly]
class ListCatalog extends Tool
{
    private const TABLES = ['categories' => 'categories', 'tags' => 'tags', 'brands' => 'product_brands'];

    public function handle(Request $request): Response
    {
        $f = $request->validate([
            'kind' => 'required|in:categories,tags,brands,taxes,attribute_values',
            'search' => 'nullable|string|max:100',
        ]);

        if ($f['kind'] === 'attribute_values') {
            $query = DB::table('attribute_values as av')->join('attributes as a', 'a.id', '=', 'av.attribute_id');
            if (!empty($f['search'])) {
                $like = '%' . addcslashes($f['search'], '%_\\') . '%';
                $query->where(fn ($q) => $q->where('av.value', 'ILIKE', $like)->orWhere('a.name', 'ILIKE', $like));
            }

            return Response::json(['items' => $query->orderBy('a.name')->orderBy('av.value')->limit(100)
                ->get(['av.id', 'a.name as attribute', 'av.value'])]);
        }
        if ($f['kind'] === 'taxes') {
            return Response::json(['items' => DB::table('taxes')->get(['id', 'name', 'rate'])]);
        }

        $table = self::TABLES[$f['kind']];
        $columns = ['id', 'name', 'slug'];
        if ($f['kind'] === 'categories') {
            $columns[] = 'parent_id';
        }

        $query = DB::table($table)->select($columns);
        if (Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        if (!empty($f['search'])) {
            $query->where('name', 'ILIKE', '%' . addcslashes($f['search'], '%_\\') . '%');
        }

        return Response::json(['total' => (clone $query)->count(), 'items' => $query->orderBy('name')->limit(200)->get()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['categories', 'tags', 'brands', 'taxes', 'attribute_values'])->required(),
            'search' => $schema->string()->description('Part of a name. Use it for brands, there are thousands.'),
        ];
    }
}
