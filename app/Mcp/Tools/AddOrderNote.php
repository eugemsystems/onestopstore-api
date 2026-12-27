<?php

namespace App\Mcp\Tools;

use App\Models\Order;
use App\Models\OrderNote;
use App\Services\ActivityLogger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Add a note to an order, the same as the Order Notes box on the admin order page. privacy "private" is only visible to staff. privacy "public" is shown to the customer on their order page: only use it when the user clearly wants the customer to read it, and confirm the wording with them first. The note is saved straight away and recorded under the signed-in admin.')]
class AddOrderNote extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('order.edit')) {
            return Response::error("You need the 'order.edit' permission to add order notes.");
        }

        $data = $request->validate([
            'order_number' => 'required|integer',
            'note' => 'required|string|max:5000',
            'privacy' => 'required|in:private,public',
        ]);

        $order = Order::query()->excludeAuctionDeposits()->whereNull('deleted_at')
            ->where('order_number', $data['order_number'])->first();
        if (!$order) {
            return Response::error("Order {$data['order_number']} not found.");
        }

        $note = DB::transaction(function () use ($order, $data, $user) {
            $note = OrderNote::create([
                'order_id' => $order->id,
                'note' => trim($data['note']),
                'privacy' => $data['privacy'],
                'created_by_id' => $user->id,
            ]);

            ActivityLogger::make()->useLog('order')->event('note_added')->on($order)->by($user)
                ->withProperties(['via' => 'mcp', 'privacy' => $data['privacy'], 'note_id' => $note->id])
                ->log("{$data['privacy']} note added to order #{$order->order_number} via Claude (MCP) by {$user->email}");

            return $note;
        });

        return Response::json([
            'added' => [
                'id' => $note->id,
                'order_number' => $order->order_number,
                'privacy' => $note->privacy,
                'note' => $note->note,
                'visible_to_customer' => $note->privacy === 'public',
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_number' => $schema->integer()->description('The order number, e.g. 48390.')->required(),
            'note' => $schema->string()->description('The note text.')->required(),
            'privacy' => $schema->string()->enum(['private', 'public'])->description('private = staff only, public = the customer can see it.')->required(),
        ];
    }
}
