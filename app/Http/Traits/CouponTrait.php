<?php

namespace App\Http\Traits;

use Exception;
use Carbon\Carbon;
use App\Models\Coupon;
use App\Helpers\Helpers;

trait CouponTrait
{

  public function updateCouponUsage($coupon_id)
  {
    $coupon = Coupon::findOrFail($coupon_id);
    $coupon->increment('used');

    // usage_per_coupon is the number of uses LEFT; unlimited coupons never run out
    if (!$coupon->is_unlimited && $coupon->usage_per_coupon > 0) {
      $coupon->decrement('usage_per_coupon');
    }

    return true;
  }

  public function isValidCoupon($coupon, $amount, $consumer)
  {
    if (Helpers::couponIsEnable()) {
      if (!$coupon) {
        throw new Exception('This coupon code is not valid.', 422);
      }

      if ($coupon && $this->isValidSpend($coupon, $amount)) {
        if ($this->isCouponUsable($coupon, $consumer) && $this->isNotExpired($coupon)) {
          return true;
        }
      }

      throw new Exception("To apply coupon code {$coupon->code}, your order total should be {$coupon->min_spend} or higher.", 422);
    }

    throw new Exception('The coupon code cannot be used as the coupon feature is currently disabled.', 422);
  }

  public function isCouponUsable($coupon, $consumer)
  {
    // Per-customer limit applies whether or not the total number of uses is limited
    if ($coupon->usage_per_customer) {
      $countUsedPerConsumer = Helpers::getCountUsedPerConsumer($consumer, $coupon->id);
      if ($coupon->usage_per_customer <= $countUsedPerConsumer) {
        throw new Exception("The coupon code {$coupon->code} has reached its maximum usage of {$coupon->usage_per_customer} times per consumer.", 422);
      }
    }

    if (!$coupon->is_unlimited) {
      if ($coupon->usage_per_coupon <= 0) {
        throw new Exception("The coupon code {$coupon->code} can only be used up to {$coupon->usage_per_coupon} times per coupon.", 422);
      }
    }

    return true;
  }

  public function isValidSpend($coupon, $amount)
  {
    return $amount >= $coupon->min_spend;
  }

  public function isNotExpired($coupon)
  {
    if ($coupon->is_expired) {
      if (!$this->isOptimumDate($coupon)) {
        throw new Exception("The coupon code {$coupon->code} was applicable from {$coupon->start_date} to {$coupon->end_date}", 422);
      }
    }

    return true;
  }

  public function isOptimumDate($coupon)
  {
    $currentDate = Carbon::now()->format('Y-m-d');
    $start = $coupon->start_date ? substr((string) $coupon->start_date, 0, 10) : null;
    $end = $coupon->end_date ? substr((string) $coupon->end_date, 0, 10) : null;

    if ($start && $currentDate < $start) {
      return false;
    }

    if ($end && $currentDate > $end) {
      return false;
    }

    return true;
  }

  public function isIncludeOrExclude($coupon, $product)
  {
    if ($coupon->is_apply_all) {
      if (isset($coupon->exclude_products)) {
        if (in_array($product['product_id'], array_column($coupon->exclude_products->toArray(), 'id'))) {
          return false;
        }
      }

      return true;
    }

    if (isset($coupon->products)) {
      if (in_array($product['product_id'], array_column($coupon->products->toArray(), 'id'))) {
        return true;
      }
    }

    return false;
  }

  /**
   * Keep the TOTAL discount of a coupon (across all cart lines) at or below its max_discount.
   * $alreadyGiven is what earlier lines of the same cart have already received.
   * No cap (null / 0) leaves the discount untouched.
   */
  public function capCouponDiscount($coupon, $discount, $alreadyGiven = 0)
  {
    $max = (float) ($coupon->max_discount ?? 0);
    if ($max > 0) {
      return max(0, min($discount, $max - (float) $alreadyGiven));
    }

    return $discount;
  }

  public function fixedDiscount($subtotal, $couponAmount)
  {
    if ($subtotal >= $couponAmount && $subtotal > 0) {
      return $couponAmount;
    }

    return 0;
  }

  public function percentageDiscount($subtotal, $couponAmount)
  {
    if ($subtotal >= $couponAmount && $subtotal > 0) {
      return ($subtotal * $couponAmount) / 100;
    }

    return 0;
  }
}
