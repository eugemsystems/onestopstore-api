<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\Helpers;
use App\Models\Coupon;
use App\Models\Product;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin > Customers > Coupons.
 *
 * A coupon gives either a percentage or a fixed amount off, optionally capped by `max_discount`
 * (e.g. COMIC = 5% off, never more than $100 on one order), optionally limited by dates, minimum
 * spend, total uses, uses per customer, and the products it applies to. Amounts are in the store's
 * base currency (USD).
 */
class AdminCouponController extends BaseAdminController
{
    protected string $permissionPrefix = 'coupon';

    public function index(Request $request)
    {
        $this->checkPermission('index');

        $today = now()->toDateString();
        $query = Coupon::query()->withCount(['products', 'exclude_products'])->latest('id');

        if ($request->filled('search')) {
            $term = '%' . strtolower(trim($request->search)) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(code) LIKE ?', [$term])->orWhereRaw('LOWER(title) LIKE ?', [$term]);
            });
        }

        switch ($request->input('state')) {
            case 'active':
                $query->where('status', 1)->where(function ($q) use ($today) {
                    $q->where('is_expired', 0)->orWhere(function ($d) use ($today) {
                        $d->where(fn ($s) => $s->whereNull('start_date')->orWhere('start_date', '<=', $today))
                          ->where(fn ($e) => $e->whereNull('end_date')->orWhere('end_date', '>=', $today));
                    });
                });
                break;
            case 'inactive':
                $query->where('status', 0);
                break;
            case 'expired':
                $query->where('status', 1)->where('is_expired', 1)->whereNotNull('end_date')->where('end_date', '<', $today);
                break;
            case 'scheduled':
                $query->where('status', 1)->where('is_expired', 1)->whereNotNull('start_date')->where('start_date', '>', $today);
                break;
        }

        $coupons = $query->paginate(20)->withQueryString();

        $stats = [
            'total' => Coupon::count(),
            'active' => Coupon::where('status', 1)->where(function ($q) use ($today) {
                $q->where('is_expired', 0)->orWhere(function ($d) use ($today) {
                    $d->where(fn ($s) => $s->whereNull('start_date')->orWhere('start_date', '<=', $today))
                      ->where(fn ($e) => $e->whereNull('end_date')->orWhere('end_date', '>=', $today));
                });
            })->count(),
            'expired' => Coupon::where('status', 1)->where('is_expired', 1)->whereNotNull('end_date')->where('end_date', '<', $today)->count(),
            'used' => (int) Coupon::sum('used'),
        ];

        $couponFeatureEnabled = true;
        try {
            $couponFeatureEnabled = (bool) Helpers::couponIsEnable();
        } catch (\Throwable $e) {
            // settings unavailable - don't block the page
        }

        return view('admin.coupons.index', compact('coupons', 'stats', 'couponFeatureEnabled'));
    }

    public function create()
    {
        $this->checkPermission('create');

        return view('admin.coupons.form', [
            'coupon' => new Coupon(['type' => 'percentage', 'status' => 1, 'is_unlimited' => 1, 'is_apply_all' => 1, 'min_spend' => 0]),
            'products' => collect(),
            'excluded' => collect(),
        ]);
    }

    public function store(Request $request)
    {
        $this->checkPermission('create');

        $data = $this->validated($request);

        $coupon = DB::transaction(function () use ($data, $request) {
            $coupon = Coupon::create($data);
            $this->syncProducts($coupon, $request);

            return $coupon;
        });

        $this->forgetCaches();
        $this->log('created', $coupon, "Coupon '{$coupon->code}' created");

        return redirect()->route('admin.coupons.index')->with('success', "Coupon {$coupon->code} created.");
    }

    public function edit($id)
    {
        $this->checkPermission('edit');

        $coupon = Coupon::with(['products:id,name,sku', 'exclude_products:id,name,sku'])->findOrFail($id);

        return view('admin.coupons.form', [
            'coupon' => $coupon,
            'products' => $coupon->products,
            'excluded' => $coupon->exclude_products,
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->checkPermission('edit');

        $coupon = Coupon::findOrFail($id);
        $data = $this->validated($request, $coupon->id);

        DB::transaction(function () use ($coupon, $data, $request) {
            $coupon->update($data);
            $this->syncProducts($coupon, $request);
        });

        $this->forgetCaches();
        $this->log('updated', $coupon, "Coupon '{$coupon->code}' updated");

        return redirect()->route('admin.coupons.index')->with('success', "Coupon {$coupon->code} updated.");
    }

    public function toggle($id)
    {
        $this->checkPermission('edit');

        $coupon = Coupon::findOrFail($id);
        $coupon->status = $coupon->status ? 0 : 1;
        $coupon->save();

        $this->forgetCaches();
        $this->log('updated', $coupon, "Coupon '{$coupon->code}' " . ($coupon->status ? 'activated' : 'deactivated'));

        return back()->with('success', "Coupon {$coupon->code} " . ($coupon->status ? 'activated' : 'deactivated') . '.');
    }

    public function destroy($id)
    {
        $this->checkPermission('destroy');

        $coupon = Coupon::findOrFail($id);
        $code = $coupon->code;
        $coupon->delete(); // soft delete: orders that used it keep their coupon_id

        $this->forgetCaches();
        $this->log('deleted', $coupon, "Coupon '{$code}' deleted");

        return redirect()->route('admin.coupons.index')->with('success', "Coupon {$code} deleted.");
    }

    /** Product picker for the "apply to / exclude" fields. */
    public function searchProducts(Request $request)
    {
        $this->checkAnyPermission(['coupon.create', 'coupon.edit']);

        $term = trim((string) $request->get('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $like = '%' . strtolower($term) . '%';

        return response()->json(
            DB::table('products')
                ->whereNull('deleted_at')
                ->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(sku) LIKE ?', [$like]);
                })
                ->orderBy('name')
                ->limit(15)
                ->get(['id', 'name', 'sku'])
        );
    }

    // ------------------------------------------------------------------------------------------

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $rules = [
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[A-Z0-9_\-]+$/',
                Rule::unique('coupons', 'code')->whereNull('deleted_at')->ignore($ignoreId),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'amount' => ['required', 'numeric', 'gt:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'min_spend' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'usage_per_coupon' => ['nullable', 'integer', 'min:0'],
            'usage_per_customer' => ['nullable', 'integer', 'min:0'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer'],
            'exclude_product_ids' => ['nullable', 'array'],
            'exclude_product_ids.*' => ['integer'],
        ];

        $request->validate($rules, [
            'code.regex' => 'The code may only contain letters, numbers, dashes and underscores.',
            'code.unique' => 'A coupon with this code already exists.',
            'end_date.after_or_equal' => 'The end date cannot be before the start date.',
        ]);

        if ($request->input('type') === 'percentage' && (float) $request->input('amount') > 100) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'A percentage discount cannot be more than 100.']);
        }

        $unlimited = $request->boolean('is_unlimited');
        if (!$unlimited && (int) $request->input('usage_per_coupon') < 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['usage_per_coupon' => 'Enter how many times the coupon can be used, or tick "Unlimited uses".']);
        }

        $applyAll = $request->input('apply_to', 'all') === 'all';
        if (!$applyAll && empty($request->input('product_ids'))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['product_ids' => 'Pick at least one product, or choose "All products".']);
        }

        $hasDates = $request->filled('start_date') || $request->filled('end_date');
        $max = (float) $request->input('max_discount');

        return [
            'code' => $request->input('code'),
            'title' => $request->input('title'),
            'description' => $request->input('description'),
            'type' => $request->input('type'),
            'amount' => $request->input('amount'),
            'max_discount' => $max > 0 ? $max : null,
            'min_spend' => (int) ceil((float) $request->input('min_spend', 0)),
            // is_expired = "this coupon has a validity window" (the checkout only checks dates when it is 1)
            'is_expired' => $hasDates ? 1 : 0,
            'start_date' => $request->input('start_date') ?: null,
            'end_date' => $request->input('end_date') ?: null,
            'is_unlimited' => $unlimited ? 1 : 0,
            'usage_per_coupon' => $unlimited ? 0 : (int) $request->input('usage_per_coupon'),
            'usage_per_customer' => (int) $request->input('usage_per_customer', 0),
            'is_apply_all' => $applyAll ? 1 : 0,
            'status' => $request->boolean('status') ? 1 : 0,
        ];
    }

    private function syncProducts(Coupon $coupon, Request $request): void
    {
        $applyAll = $request->input('apply_to', 'all') === 'all';

        // "All products" ignores the include list; "Specific products" ignores the exclude list
        $include = $applyAll ? [] : array_values(array_unique(array_map('intval', (array) $request->input('product_ids', []))));
        $exclude = $applyAll ? array_values(array_unique(array_map('intval', (array) $request->input('exclude_product_ids', [])))) : [];

        $coupon->products()->sync(Product::whereIn('id', $include)->pluck('id')->all());
        $coupon->exclude_products()->sync(Product::whereIn('id', $exclude)->pluck('id')->all());
    }

    private function forgetCaches(): void
    {
        try {
            \Cache::forget('coupons');
            $ver = (int) \Cache::get('coupons_cache_version', 1);
            \Cache::put('coupons_cache_version', $ver + 1, now()->addDays(365));
        } catch (\Throwable $e) {
            // cache is best effort
        }
    }

    private function log(string $event, Coupon $coupon, string $message): void
    {
        try {
            ActivityLogger::make()->useLog('coupon')->event($event)->on($coupon)->log($message);
        } catch (\Throwable $e) {
            // audit log is best effort
        }
    }
}
