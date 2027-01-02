<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AdminAuthController extends Controller
{
    /**
     * Show login form
     */
    public function showLoginForm(Request $request)
    {
        // Ensure a session cookie is issued on the login GET request
        // This prevents CSRF mismatch when the browser didn't accept a cookie previously
        $request->session()->put('admin_login_boot', Str::random(16));
        $request->session()->regenerateToken();

        return view('admin.auth.login');
    }

    /**
     * Handle login
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        // Match the email case-insensitively (phone keyboards capitalise it, and
        // Postgres compares exactly).
        $email = strtolower(trim($credentials['email']));
        $attempt = [
            'password' => $credentials['password'],
            fn ($query) => $query->whereRaw('LOWER(email) = ?', [$email]),
        ];

        if (Auth::attempt($attempt, $request->filled('remember'))) {
            $request->session()->regenerate();

            $user = auth()->user();

            // Block consumer role from logging in
            if ($user->hasRole('consumer')) {
                Auth::logout();
                return back()->withErrors([
                    'email' => 'Consumer accounts cannot access the admin panel.',
                ]);
            }

            // Sellers wait until their store is approved.
            if ($user->hasRole('vendor') && !$user->store()->where('is_approved', 1)->where('status', 1)->exists()) {
                Auth::logout();
                return back()->withErrors([
                    'email' => 'Your store is not approved yet. Please wait for our email.',
                ]);
            }

            // Redirect vendor to vendor dashboard
            if ($user->hasRole('vendor')) {
                return redirect()->intended(route('admin.vendor.dashboard'));
            }

            // Any staff role may sign in (consumers are rejected above);
            // what they can do inside is governed by their permissions.
            if ($user->roles()->exists()) {
                // Audit log the login
                try {
                    ActivityLogger::make()->useLog('auth')->event('login')->by($user)
                        ->log("Admin login: {$user->name} ({$user->email})");
                } catch (\Throwable) {}
                return redirect()->intended(route('admin.dashboard'));
            }

            Auth::logout();
            return back()->withErrors([
                'email' => 'You do not have admin access.',
            ]);
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ]);
    }

    /**
     * Handle logout
     */
    public function logout(Request $request)
    {
        $user = auth()->user();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Audit log logout (use the captured $user since Auth::user() is now null)
        try {
            if ($user) {
                ActivityLogger::make()->useLog('auth')->event('logout')->by($user)
                    ->log("Admin logout: {$user->name} ({$user->email})");
            }
        } catch (\Throwable) {}

        return redirect()->route('admin.login');
    }

    /**
     * Show dashboard
     */
    public function dashboard(Request $request)
    {
        // Redirect vendors to their own dashboard
        if (auth()->user()->hasRole('vendor')) {
            return redirect()->route('admin.vendor.dashboard');
        }

        $isAdmin = auth()->user()->hasRole('admin');

        // ── Date range filter ────────────────────────────────────────────────────
        $range    = $request->input('range', '7d');
        $dateFrom = null;
        $dateTo   = now();

        switch ($range) {
            case '24h':   $dateFrom = now()->subDay();         break;
            case '7d':    $dateFrom = now()->subDays(7);       break;
            case '30d':   $dateFrom = now()->subDays(30);      break;
            case '90d':   $dateFrom = now()->subDays(90);      break;
            case '365d':  $dateFrom = now()->subDays(365);     break;
            case 'custom':
                $dateFrom = $request->filled('date_from') ? \Carbon\Carbon::parse($request->input('date_from'))->startOfDay() : null;
                $dateTo   = $request->filled('date_to')   ? \Carbon\Carbon::parse($request->input('date_to'))->endOfDay()     : now();
                break;
            default: $dateFrom = null; // lifetime
        }

        // Helper closure: apply date window to a query builder
        $applyDate = function ($query) use ($dateFrom, $dateTo) {
            if ($dateFrom) $query->where('created_at', '>=', $dateFrom);
            $query->where('created_at', '<=', $dateTo);
            return $query;
        };

        // Helper closure: apply date window to orders table (with table prefix)
        $applyOrderDate = function ($query, $prefix = 'orders') use ($dateFrom, $dateTo) {
            if ($dateFrom) $query->where("{$prefix}.created_at", '>=', $dateFrom);
            $query->where("{$prefix}.created_at", '<=', $dateTo);
            return $query;
        };



        // ── Helper: base paid orders query scoped to the date window ────────────────
        // Used by KPI cards AND section queries so EVERYTHING respects the filter.
        // Exclude orders that were paid then later cancelled (payment_status stays COMPLETED).
        $cancelledStatusIds = \App\Models\OrderStatus::whereIn('slug', ['cancelled', 'canceled'])->pluck('id')->toArray();

        // Delivery-only statuses: changing TO these must NOT attribute revenue to anyone.
        $deliveryStatusIds = \App\Models\OrderStatus::where(function ($q) {
            $q->whereIn(\Illuminate\Support\Facades\DB::raw('lower(trim(slug))'), [
                'shipped', 'out-for-delivery', 'out for delivery',
                'ready-for-collection', 'ready for collection',
                'collected', 'delivered',
                'in-transit-to-zim', 'in transit to zim',
                'dropped-at-the-deport', 'dropped at the deport',
                'arrived-at-local-branch', 'arrived at local branch',
            ])->orWhereIn(\Illuminate\Support\Facades\DB::raw('lower(trim(name))'), [
                'shipped', 'out for delivery', 'ready for collection',
                'collected', 'delivered',
            ]);
        })->pluck('id')->toArray();

        // All status IDs that should NOT trigger revenue attribution (delivery + cancelled).
        $nonRevenueStatusIds = array_values(array_unique(array_merge($deliveryStatusIds, $cancelledStatusIds)));

        $basePaidOrders = function () use ($dateFrom, $dateTo, $cancelledStatusIds) {
            $q = \Illuminate\Support\Facades\DB::table('orders')
                ->whereNull('parent_id')->whereNull('deleted_at')
                ->whereIn('payment_status', ['COMPLETED','COMPLETE','SUCCESS'])
                ->when(!empty($cancelledStatusIds), fn($q) => $q->whereNotIn('order_status_id', $cancelledStatusIds))
                ->where('created_at', '<=', $dateTo);
            if ($dateFrom) $q->where('created_at', '>=', $dateFrom);
            return $q;
        };

        $baseAllOrders = function () use ($dateFrom, $dateTo) {
            $q = \App\Models\Order::whereNull('parent_id')
                ->where('created_at', '<=', $dateTo);
            if ($dateFrom) $q->where('created_at', '>=', $dateFrom);
            return $q;
        };

        // Canonical currency_symbol per currency code, from the currencies table — the
        // per-order currency_symbol column has drifted (e.g. ZMW rows stored as both
        // "ZK" and "k"), so MIN(currency_symbol) picked an inconsistent/wrong symbol.
        $currencySymbols = \App\Models\Currency::query()->pluck('symbol', 'code')
            ->mapWithKeys(fn ($symbol, $code) => [strtoupper($code) => $symbol]);

        // Order each currency row by its exchange-rate-normalised total, not the raw
        // currency amount — ZMW's raw totals are numerically much larger than USD's
        // for the same real value (weak exchange rate), so ordering by raw total let
        // a Kwacha total be sorted first/bolded and misread as the USD figure.
        $normaliseCurrencyRows = function ($rows) use ($currencySymbols) {
            return $rows->map(function ($row) use ($currencySymbols) {
                $row->currency_symbol = $currencySymbols[strtoupper($row->currency)] ?? $row->currency_symbol;
                return $row;
            })->sortByDesc('normalised_total')->values();
        };

        // exchange_rate is stored as "local units per 1 USD" (USD itself is always 1),
        // so converting a local total back to its USD-equivalent means DIVIDING by the
        // rate, not multiplying — multiplying inflates weak currencies like ZMW even
        // further and was why Kwacha kept out-ranking USD.
        $normalisedTotalExpr = 'SUM(total / COALESCE(NULLIF(exchange_rate, 0), 1)) as normalised_total';

        // ── Revenue KPI (date-filtered, GROUP BY currency only to avoid duplicates) ──
        $revenueByCurrency = $normaliseCurrencyRows(
            $basePaidOrders()
                ->selectRaw("currency, MIN(currency_symbol) as currency_symbol, SUM(total) as total_amount, {$normalisedTotalExpr}")
                ->groupBy('currency')->get()
        );

        // "This Month" KPI: when a range is active show period totals, otherwise true month
        if ($range === 'all') {
            $thisMonthByCurrency = $normaliseCurrencyRows(
                \Illuminate\Support\Facades\DB::table('orders')
                    ->whereNull('parent_id')->whereNull('deleted_at')->whereIn('payment_status', ['COMPLETED','COMPLETE','SUCCESS'])
                    ->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)
                    ->selectRaw("currency, MIN(currency_symbol) as currency_symbol, SUM(total) as total_amount, {$normalisedTotalExpr}")
                    ->groupBy('currency')->get()
            );
        } else {
            // Re-use the same date-filtered totals so the column is consistent with range
            $thisMonthByCurrency = $revenueByCurrency;
        }

        // Month-over-month % change (always vs calendar months, not date range).
        // Divide by exchange_rate to get the USD-equivalent (see note above) — this was
        // previously multiplying, which let Kwacha orders swamp the comparison and made
        // the "vs last month" % on the This Month card meaningless whenever ZMW sales existed.
        $lastMonthNormalised = \Illuminate\Support\Facades\DB::table('orders')
            ->whereNull('parent_id')->whereNull('deleted_at')->whereIn('payment_status', ['COMPLETED','COMPLETE','SUCCESS'])
            ->whereMonth('created_at', now()->subMonth()->month)->whereYear('created_at', now()->subMonth()->year)
            ->sum(\Illuminate\Support\Facades\DB::raw('total / COALESCE(NULLIF(exchange_rate, 0), 1)'));

        $thisMonthNormalised = \Illuminate\Support\Facades\DB::table('orders')
            ->whereNull('parent_id')->whereNull('deleted_at')->whereIn('payment_status', ['COMPLETED','COMPLETE','SUCCESS'])
            ->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)
            ->sum(\Illuminate\Support\Facades\DB::raw('total / COALESCE(NULLIF(exchange_rate, 0), 1)'));

        $revChange = $lastMonthNormalised > 0
            ? round((($thisMonthNormalised - $lastMonthNormalised) / $lastMonthNormalised) * 100, 1)
            : null;

        // ── KPI Stats (ALL date-filtered) ─────────────────────────────────────
        $stats = [
            'total_orders'        => $baseAllOrders()->count(),
            'pending_orders'      => $baseAllOrders()->whereHas('order_status', fn($q) => $q->where('name', 'pending'))->count(),
            'total_customers'     => \App\Models\User::whereHas('roles', fn($q) => $q->where('name', 'consumer'))->count(),
            'new_customers_month' => \App\Models\User::whereHas('roles', fn($q) => $q->where('name', 'consumer'))
                ->when($dateFrom, fn($q) => $q->where('created_at', '>=', $dateFrom))
                ->where('created_at', '<=', $dateTo)->count(),
            'total_products'      => \App\Models\Product::whereNull('deleted_at')->count(),
            'active_products'     => \App\Models\Product::whereNull('deleted_at')->where('status', 1)->count(),
            'total_refunds'       => \App\Models\Refund::whereNull('deleted_at')
                ->when($dateFrom, fn($q) => $q->where('created_at', '>=', $dateFrom))
                ->where('created_at', '<=', $dateTo)->count(),
            'processing_orders'   => $baseAllOrders()->whereHas('order_status', fn($q) => $q->where('name', 'processing'))->count(),
            'completed_orders'    => $baseAllOrders()->whereHas('order_status', fn($q) => $q->whereIn('name', ['completed', 'delivered']))->count(),
            'rev_change'          => $revChange,
        ];

        // ── Monthly revenue & order chart (last 12 months — always for trend context) ──
        $monthLabels   = [];
        $monthlyOrders = [];
        $monthlyRevenueByCurrency = [];

        $activeCurrencies = \App\Models\Order::whereNull('parent_id')->whereIn('payment_status', ['COMPLETED','COMPLETE','SUCCESS'])
            ->where('created_at', '>=', now()->subMonths(11)->startOfMonth())
            ->whereNotNull('currency')->distinct()->pluck('currency')->toArray();

        foreach ($activeCurrencies as $cur) { $monthlyRevenueByCurrency[$cur] = []; }

        for ($i = 11; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $monthLabels[] = $m->format('M Y');
            $monthlyOrders[] = \App\Models\Order::whereNull('parent_id')
                ->whereMonth('created_at', $m->month)->whereYear('created_at', $m->year)->count();
            $monthRevRows = \Illuminate\Support\Facades\DB::table('orders')
                ->whereNull('parent_id')->whereNull('deleted_at')->whereIn('payment_status', ['COMPLETED','COMPLETE','SUCCESS'])
                ->whereMonth('created_at', $m->month)->whereYear('created_at', $m->year)
                ->whereNotNull('currency')->selectRaw('currency, SUM(total) as total_amount')->groupBy('currency')
                ->pluck('total_amount', 'currency')->toArray();
            foreach ($activeCurrencies as $cur) {
                $monthlyRevenueByCurrency[$cur][] = round($monthRevRows[$cur] ?? 0, 2);
            }
        }
        $monthlyRevenue = array_fill(0, 12, 0);


        // ── Order status breakdown (date-filtered) ───────────────────────────────
        $statusQuery = \App\Models\Order::whereNull('orders.parent_id')
            ->join('order_status', 'orders.order_status_id', '=', 'order_status.id')
            ->selectRaw('order_status.name as status_name, count(*) as cnt')
            ->groupBy('order_status.name');
        $applyOrderDate($statusQuery);
        $orderStatuses = $statusQuery->pluck('cnt', 'status_name')->toArray();

        // ── Top Products — PAID (paid & non-cancelled orders only, date-filtered) ──
        $topPaidQuery = \Illuminate\Support\Facades\DB::table('order_products')
            ->join('products', 'order_products.product_id', '=', 'products.id')
            ->join('orders',   'order_products.order_id',   '=', 'orders.id')
            ->whereNull('orders.deleted_at')
            ->whereNull('orders.parent_id')
            ->whereIn('orders.payment_status', ['COMPLETED','COMPLETE','SUCCESS'])
            ->when(!empty($cancelledStatusIds), fn($q) => $q->whereNotIn('orders.order_status_id', $cancelledStatusIds))
            ->selectRaw('products.id, products.name, products.sku,
                         SUM(order_products.quantity) as total_qty,
                         SUM(order_products.subtotal)  as total_revenue')
            ->groupBy('products.id', 'products.name', 'products.sku')
            ->orderByDesc('total_qty')
            ->limit(10);
        $applyOrderDate($topPaidQuery);
        $topProductsPaid = $topPaidQuery->get();

        // Back-compat alias so existing blade references still work if any
        $topProducts = $topProductsPaid;

        // ── Top Products — DEMAND (unpaid / pending, non-cancelled, date-filtered) ─
        $topDemandQuery = \Illuminate\Support\Facades\DB::table('order_products')
            ->join('products', 'order_products.product_id', '=', 'products.id')
            ->join('orders',   'order_products.order_id',   '=', 'orders.id')
            ->whereNull('orders.deleted_at')
            ->whereNull('orders.parent_id')
            ->whereIn('orders.payment_status', ['PENDING', 'UNPAID', 'pending', 'unpaid'])
            ->when(!empty($cancelledStatusIds), fn($q) => $q->whereNotIn('orders.order_status_id', $cancelledStatusIds))
            ->selectRaw('products.id, products.name, products.sku,
                         SUM(order_products.quantity) as total_qty,
                         SUM(order_products.subtotal)  as total_revenue')
            ->groupBy('products.id', 'products.name', 'products.sku')
            ->orderByDesc('total_qty')
            ->limit(10);
        $applyOrderDate($topDemandQuery);
        $topProductsDemand = $topDemandQuery->get();

        // ── Payment method breakdown (date-filtered) ──────────────────────────────
        $pmQuery = \App\Models\Order::whereNull('parent_id')->whereNotNull('payment_method')
            ->selectRaw('payment_method, count(*) as cnt')->groupBy('payment_method');
        $applyDate($pmQuery);
        $paymentMethods = $pmQuery->pluck('cnt', 'payment_method')->toArray();

        // ── Recent PAID orders (date-filtered) ────────────────────────────────────
        $recentQuery = \App\Models\Order::with(['consumer', 'order_status'])
            ->whereNull('parent_id')
            ->whereIn('payment_status', ['COMPLETED','COMPLETE','SUCCESS'])
            ->latest()
            ->limit(15);
        $applyDate($recentQuery);
        $recentOrders = $recentQuery->get();

        return view('admin.dashboard', compact(
            'stats', 'recentOrders', 'isAdmin',
            'monthlyRevenue', 'monthlyOrders', 'monthLabels', 'monthlyRevenueByCurrency',
            'orderStatuses', 'topProducts', 'topProductsPaid', 'topProductsDemand', 'paymentMethods',
            'revenueByCurrency', 'thisMonthByCurrency',
            'range', 'dateFrom', 'dateTo'
        ));
    }


    /**
     * Show profile
     */
    public function profile()
    {
        return view('admin.profile');
    }
}
