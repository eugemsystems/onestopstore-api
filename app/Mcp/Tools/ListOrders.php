<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\OrderReports;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List orders (newest first by default), paginated, with customer, items, addresses, payments, status history and public notes. Filter by date, status slug, payment status/method or customer. Use order-summary instead for totals and counts.')]
#[IsReadOnly]
class ListOrders extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(OrderReports::filterRules() + [
            'per_page' => 'nullable|integer|min:1',
            'page'     => 'nullable|integer|min:1',
            'sort'     => 'nullable|in:asc,desc',
        ]);

        $perPage = min((int) ($data['per_page'] ?? 10), OrderReports::MAX_PER_PAGE);

        $page = OrderReports::withRelations(
            OrderReports::base($data)->orderBy('id', $data['sort'] ?? 'desc')
        )->paginate($perPage, ['*'], 'page', (int) ($data['page'] ?? 1));

        return Response::json([
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
            'per_page'     => $page->perPage(),
            'total'        => $page->total(),
            'data'         => $page->getCollection()->map(fn ($o) => OrderReports::present($o))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from'           => $schema->string()->description('Orders placed on/after this date (YYYY-MM-DD).'),
            'to'             => $schema->string()->description('Orders placed on/before this date (YYYY-MM-DD).'),
            'status'         => $schema->string()->description('Order status slug(s), comma separated, e.g. "pending,delivered".'),
            'payment_status' => $schema->string()->description('Payment status value(s), comma separated, case-insensitive.'),
            'payment_method' => $schema->string()->description('Payment method(s), comma separated, case-insensitive.'),
            'customer'       => $schema->string()->description('Search the customer by name, email or phone (min 2 characters).'),
            'consumer_id'    => $schema->integer()->description('Exact customer id.'),
            'per_page'       => $schema->integer()->description('Orders per page, max 50, default 10.'),
            'page'           => $schema->integer()->description('Page number, starting at 1.'),
            'sort'           => $schema->string()->enum(['asc', 'desc'])->description('By order id; default desc (newest first).'),
        ];
    }
}
