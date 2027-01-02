<?php

namespace App\Http\Middleware;

use App\Models\Product;
use App\Support\AccessGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * What a seller may change through the API. Anything not listed here is refused: before, a new seller
 * could delete, switch off or approve every product in the shop with the "All" and status functions.
 */
class SellerLimits
{
    /** Only staff decide these. */
    private const STAFF_FIELDS = ['status', 'is_approved', 'is_banned', 'ban_reason', 'vendor_id', 'created_by_id', 'is_featured', 'is_trending', 'is_permanently_disabled'];

    /** Shopping and account functions that every signed-in person has. */
    private const OWN = '#^(login|logout|backend/login|register|forgot-password|verify-token|update-password|email/.*|contact-us.*|'
        . 'updateProfile|updatePassword|updateStoreProfile|paymentAccount(/\d+)?|notifications/.*|address(/\d+)?|'
        . 'cart(/\d+)?|sync/cart|clear/cart|replace/cart|wishlist(/.*)?|compare(/.*)?|checkout(/quotation-pdf)?|rePayment|'
        . 'layby/.*|auctions?/.*|auction-events|tickets(/.*)?|analytics/.*)$#';

    /** These may be added, but not changed or deleted. */
    private const ADD = '#^(order|order-notes|refund|returns|withdrawRequest|review|question-and-answer(/feedback)?|attachment)$#';

    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }
        $user = $request->user('sanctum');
        if (!AccessGuard::isVendor($user) || AccessGuard::isStaff($user)) {
            return $next($request);
        }

        $path = preg_replace('#^api/+#', '', trim($request->path(), '/'));
        $this->forget($request, self::STAFF_FIELDS);

        if (preg_match(self::OWN, $path) || ($request->isMethod('POST') && preg_match(self::ADD, $path))) {
            return $next($request);
        }

        $store = $user->store()->first();
        $open = $store && $store->is_approved && $store->status && !$store->is_banned;
        $isNew = $request->isMethod('POST') && $path === 'product';
        $isOwn = preg_match('#^product/(\d+)$#', $path, $m)
            && $open && Product::whereKey((int) $m[1])->where('store_id', $store->id)->exists();
        if ($open && ($isNew || $isOwn)) {
            $this->forget($request, ['store_id']);
            $request->merge(['store_id' => $store->id]);

            return $next($request);
        }

        return response()->json(['message' => 'Your seller account may not do this.', 'success' => false], 403);
    }

    private function forget(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            $request->query->remove($field);
        }
        if (Arr::hasAny($request->input(), $fields)) {
            $request->replace(Arr::except($request->input(), $fields));
        }
    }
}
