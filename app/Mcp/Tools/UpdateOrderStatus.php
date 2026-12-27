<?php

namespace App\Mcp\Tools;

use App\Enums\OrderEnum;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\OrderStatusHistory;
use App\Repositories\Eloquents\OrderRepository;
use App\Services\ActivityLogger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Change the status of one or more orders (up to 25) to a status slug such as pending, processing, shipped, out-for-delivery, delivered, collected, cancelled. This does exactly what the admin order page does, so it can email or message the customer, mark an unpaid order as paid, award loyalty points and calculate commission. Runs as a preview unless dry_run is false: show the user the preview, including those effects, and get their agreement before applying.')]
#[IsDestructive]
class UpdateOrderStatus extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('order.edit')) {
            return Response::error("You need the 'order.edit' permission to change orders.");
        }

        $data = $request->validate([
            'order_numbers' => 'required|array|min:1|max:25',
            'order_numbers.*' => 'integer',
            'status' => 'required|string|max:100',
            'dry_run' => 'nullable|boolean',
        ]);

        $status = OrderStatus::where('slug', trim($data['status']))->where('status', 1)->first();
        if (!$status) {
            $valid = OrderStatus::where('status', 1)->orderBy('sequence')->pluck('slug')->implode(', ');

            return Response::error("Unknown status '{$data['status']}'. Valid statuses: {$valid}.");
        }

        $dryRun = (bool) ($data['dry_run'] ?? true);
        $results = [];
        $changed = 0;

        foreach (array_unique($data['order_numbers']) as $number) {
            $result = $this->handleOrder((int) $number, $status, $user, $dryRun);
            $changed += !empty($result['changes']) ? 1 : 0;
            $results[] = $result;
        }

        return Response::json([
            'dry_run' => $dryRun,
            'new_status' => $status->slug,
            $dryRun ? 'would_change' : 'changed' => $changed,
            'errors' => count(array_filter($results, fn ($r) => isset($r['error']))),
            'results' => $results,
        ]);
    }

    private function handleOrder(int $number, OrderStatus $status, $user, bool $dryRun): array
    {
        $result = ['order_number' => $number];

        $order = Order::query()->excludeAuctionDeposits()->whereNull('parent_id')->whereNull('deleted_at')
            ->where('order_number', $number)->first();
        if (!$order) {
            return $result + ['error' => 'Order not found.'];
        }

        $old = $order->order_status_id ? OrderStatus::find($order->order_status_id) : null;
        $result['from'] = $old?->slug;
        if ((int) $order->order_status_id === (int) $status->id) {
            return $result + ['changes' => [], 'note' => 'Already has this status.'];
        }

        $effects = $this->effects($order, $status, $old);
        $result['changes'] = ['order_status' => [$old?->slug, $status->slug]] + ($effects['payment'] ? ['payment_status' => $effects['payment']] : []);
        $result['effects'] = $effects['notes'];
        if ($dryRun) {
            return $result;
        }

        try {
            // The same repository method the admin order page uses: item statuses, history, CRM, notifications.
            app(OrderRepository::class)->update(['order_status_id' => $status->id], $order->id);
        } catch (\Throwable $e) {
            report($e);

            return ['order_number' => $number, 'error' => 'The status could not be changed: ' . $e->getMessage() . '. Check the order with get-order before retrying.'];
        }

        // The history row is stamped from the `api` guard, which a connector sign-in does not use.
        OrderStatusHistory::where('order_id', $order->id)->where('new_status_id', $status->id)
            ->whereNull('updated_by_id')->latest('id')->limit(1)->update(['updated_by_id' => $user->id]);

        ActivityLogger::make()->useLog('order')->event('status_updated')->on($order)->by($user)
            ->withProperties(['via' => 'mcp', 'from' => $old?->slug, 'to' => $status->slug])
            ->log("Order #{$order->order_number} status changed from " . ($old?->slug ?? 'none') . " to {$status->slug} via Claude (MCP) by {$user->email}");

        return $result;
    }

    /** What the admin repository will do besides setting the status, so the preview is honest. */
    private function effects(Order $order, OrderStatus $status, ?OrderStatus $old): array
    {
        $name = $status->name;
        $payment = null;
        if ($order->payment_status == PaymentStatus::PENDING) {
            if ($name == OrderEnum::CANCELLED) {
                $payment = [$order->payment_status, PaymentStatus::CANCELLED];
            } elseif ($name != OrderEnum::PENDING) {
                $payment = [$order->payment_status, PaymentStatus::COMPLETED];
            }
        }

        $notes = ['Order items that follow the order status are updated to match.'];
        $notes[] = $order->consumer_id
            ? 'The customer is sent the order status notification (unless the CRM sends customer emails).'
            : 'No customer on this order, so no customer notification.';
        if ($payment && $payment[1] === PaymentStatus::COMPLETED) {
            $notes[] = 'The payment is still pending, so it will be marked COMPLETED.';
        }
        if (in_array($name, [OrderEnum::DELIVERED, OrderEnum::COLLECTED], true)) {
            $notes[] = 'Commission is calculated if the payment is completed' . (in_array($old?->name, [OrderEnum::DELIVERED, OrderEnum::COLLECTED], true) ? '.' : ', and loyalty points may be awarded.');
        }
        $notes[] = 'The change is sent to the CRM.';

        return ['payment' => $payment, 'notes' => $notes];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_numbers' => $schema->array()->items($schema->integer())->description('Order numbers, e.g. [48390]. Up to 25.')->required(),
            'status' => $schema->string()->description('Status slug, e.g. processing, shipped, delivered, cancelled.')->required(),
            'dry_run' => $schema->boolean()->description('Default true (preview only). Set false to apply.'),
        ];
    }
}
