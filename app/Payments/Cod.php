<?php

namespace  App\Payments;

use Exception;
use App\Models\Order;
use App\Enums\PaymentStatus;
use App\Http\Traits\PaymentTrait;
use App\GraphQL\Exceptions\ExceptionHandler;

class Cod {

  use PaymentTrait;

  public static function status(Order $order, $request)
  {
    try {

      $orderTransactions = $order->order_transactions()->where('order_id', $order->id)->first();
      if ($orderTransactions) {
        $orderTransactions->delete();
      }

      $order = self::updateOrderPaymentMethod($order, $request->payment_method);
      // Already settled in full by wallet or points: there is nothing left to collect.
      if ($order->payment_status === PaymentStatus::COMPLETED && (float) $order->total <= 0.01) {
        // Same relations as updateOrderPaymentStatus, so checkout responses keep their shape.
        $order->load(config('enums.order.with'));
        $order->loadMissing(['products', 'sub_orders.products']);
        return $order;
      }
      return self::updateOrderPaymentStatus($order, PaymentStatus::PENDING);

    } catch (Exception $e) {

      throw new ExceptionHandler($e->getMessage(), $e->getCode());
    }
  }
}
