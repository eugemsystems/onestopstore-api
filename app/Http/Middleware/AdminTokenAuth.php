<?php

namespace App\Http\Middleware;

use Closure;
use App\Enums\RoleEnum;
use App\Models\Order;
use App\Models\Product;
use App\Support\AccessGuard;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AdminTokenAuth
{
    public function handle(Request $request, Closure $next)
    {
        // If already authenticated via web session, check role
        if (auth()->check()) {
            // Cache user permissions for the session
            $user = auth()->user();
            if ($user && $user->id) {
                getCachedUserPermissions($user->id);
            }
            return $this->checkUserRole($request, $next);
        }

        // Bearer token or cookie
        $token = $request->bearerToken() ?: $request->cookie('admin_token');

        // Treat only /api/* as API. All other routes are pages and should redirect.
        $isApiRequest = $request->is('api/*');

        if (!$token) {
            if ($isApiRequest) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            return redirect()->route('admin.login');
        }

        $accessToken = PersonalAccessToken::findToken($token);

        if (!$accessToken || !$accessToken->tokenable) {
            if ($isApiRequest) {
                return response()->json(['message' => 'Invalid token.'], 401);
            }
            cookie()->queue(cookie()->forget('admin_token'));
            return redirect()->route('admin.login')->with('error', 'Session expired. Please login again.');
        }

        // Authenticate request as token owner
        auth()->setUser($accessToken->tokenable);

        // Check user role after authentication
        return $this->checkUserRole($request, $next);
    }

    /**
     * Check if the authenticated user has permission to access admin panel
     */
    protected function checkUserRole(Request $request, Closure $next)
    {
        $user = auth()->user();
        $isApiRequest = $request->is('api/*');

        // Block consumers from accessing admin panel
        if ($user && $user->hasRole(RoleEnum::CONSUMER)) {
            if ($isApiRequest) {
                return response()->json([
                    'message' => 'Access denied. Consumers cannot access the admin panel.',
                    'success' => false
                ], 403);
            }

            // Log them out and redirect
            auth()->logout();
            cookie()->queue(cookie()->forget('admin_token'));
            return redirect()->route('admin.login')
                ->with('error', 'Access denied. Consumers cannot access the admin panel.');
        }

        // Staff may go on. Vendors only reach their own pages, products and orders.
        // Any other account, such as one with no role, is refused. (Before, only
        // customers were refused, so a vendor could open every admin page.)
        if (AccessGuard::isStaff($user) || $request->routeIs('admin.logout')) {
            return $next($request);
        }

        $isVendor = AccessGuard::isVendor($user);
        if ($isVendor && $this->vendorMayOpen($request, $user)) {
            return $next($request);
        }

        if ($isApiRequest || $request->expectsJson()) {
            return response()->json(['message' => 'Access denied.', 'success' => false], 403);
        }

        return redirect()->route($isVendor ? 'admin.vendor.dashboard' : 'admin.login')
            ->with('error', 'You do not have access to that page.');
    }

    private function vendorMayOpen(Request $request, $user): bool
    {
        // Changing products needs an approved store.
        $store = $user->store;
        $open = $store && $store->is_approved && $store->status && !$store->is_banned;
        if (!$open && !$request->isMethodSafe()) {
            return false;
        }

        if ($request->routeIs(
            'admin.vendor.*', 'admin.profile', 'admin.products.create', 'admin.products.store',
            'admin.products.categories.search', 'admin.products.brands.search', 'admin.products.attributes.search'
        )) {
            return true;
        }

        $storeId = $store?->id;
        if (!$storeId) {
            return false;
        }

        if ($request->routeIs('admin.products.edit', 'admin.products.update')) {
            return Product::whereKey((int) $request->route('id'))->where('store_id', $storeId)->exists();
        }

        if ($request->routeIs('admin.orders.show')) {
            return Order::where('order_number', (int) $request->route('orderNumber'))
                ->whereHas('products', fn ($query) => $query->where('products.store_id', $storeId))
                ->exists();
        }

        return false;
    }
}
