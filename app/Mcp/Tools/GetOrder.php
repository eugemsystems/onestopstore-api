<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\OrderReports;
use App\Models\Order;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get one order by its order number, with customer, items, addresses, coupon, payments/transactions, status history, public notes and sub-orders.')]
#[IsReadOnly]
class GetOrder extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['order_number' => 'required|integer']);

        $order = OrderReports::withRelations(
            Order::query()->excludeAuctionDeposits()->whereNull('deleted_at')->where('order_number', $data['order_number'])
        )->first();

        return $order
            ? Response::json(OrderReports::present($order))
            : Response::error("Order {$data['order_number']} not found.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_number' => $schema->integer()->description('The order number, e.g. 48390.')->required(),
        ];
    }
}
