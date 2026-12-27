<?php

namespace App\Mcp\Tools;

use App\Enums\RoleEnum;
use App\Helpers\Helpers;
use App\Mcp\Support\CheckoutQuote;
use App\Models\Address;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductDeliveryOption;
use App\Models\State;
use App\Models\Tax;
use App\Models\User;
use App\Models\Variation;
use App\Repositories\Eloquents\OrderRepository;
use App\Services\ActivityLogger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Spatie\Permission\Models\Role;

#[Description('Place a complete order for an existing customer (customer_id) or a new one (new_customer), to a saved address (address_id) or a new one (new_address), the same way the admin Create Order page does. Prices, stock, shipping and totals are calculated by the store. Runs as a preview unless dry_run is false: show the user the preview (items, totals, customer, address, delivery and payment method) and get their agreement before applying. Applying notifies the customer and the admin. Never guess customer, address, item or payment details: ask the user.')]
#[IsDestructive]
class CreateOrder extends Tool
{
    /** The methods the admin Create Order page offers. */
    public const PAYMENT_METHODS = ['cod', 'bank_transfer'];

    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('order.create')) {
            return Response::error("You need the 'order.create' permission to create orders.");
        }

        $data = $request->validate([
            'customer_id' => 'nullable|integer',
            'new_customer' => 'nullable|array',
            'new_customer.name' => 'required_with:new_customer|string|max:255',
            'new_customer.email' => 'required_with:new_customer|email|max:255',
            'new_customer.country_code' => ['required_with:new_customer', 'regex:/^\+?\d{1,4}$/'],
            'new_customer.phone' => ['required_with:new_customer', 'regex:/^\d{7,15}$/'],
            'address_id' => 'nullable|integer',
            'billing_address_id' => 'nullable|integer',
            'new_address' => 'nullable|array',
            'new_address.title' => 'required_with:new_address|string|max:255',
            'new_address.street' => 'required_with:new_address|string|max:500',
            'new_address.city' => 'required_with:new_address|string|max:255',
            'new_address.country_id' => 'required_with:new_address|integer|exists:countries,id',
            'new_address.state_id' => 'nullable|integer',
            'new_address.pincode' => 'nullable|string|max:20',
            'new_address.phone' => ['required_with:new_address', 'regex:/^\d{7,15}$/'],
            'items' => 'required|array|min:1|max:50',
            'items.*.sku' => 'required|string|max:100',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
            'items.*.delivery_option' => 'nullable|string|max:255',
            'items.*.fast_shipping' => 'nullable|boolean',
            'delivery_method' => 'required|string|max:255',
            'payment_method' => 'required|in:' . implode(',', self::PAYMENT_METHODS),
            'currency' => 'nullable|string|size:3',
            'apply_tax' => 'nullable|boolean',
            'use_wallet' => 'nullable|boolean',
            'use_points' => 'nullable|boolean',
            'allow_duplicate' => 'nullable|boolean',
            'dry_run' => 'nullable|boolean',
        ]);

        try {
            $order = $this->resolve($data, $user);
            $quote = $this->quote($data, $order);
        } catch (\InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        if ($data['dry_run'] ?? true) {
            return Response::json(['dry_run' => true] + $this->summary($data, $order, $quote) + [
                'effects' => array_values(array_filter([
                    !empty($data['new_customer']) ? 'A customer account is created. They have no password until they use "Forgot password".' : null,
                    'The order is placed with payment ' . ($quote['totals']['to_pay'] <= 0.01
                        && $quote['totals']['wallet_used'] + $quote['totals']['points_used'] > 0
                        ? 'COMPLETED (fully covered by wallet or points).' : 'PENDING.'),
                    'The customer and the admin are notified, and the order is sent to the CRM.',
                    'Stock is updated, and the customer\'s website cart is emptied.',
                ])),
            ]);
        }

        if (empty($data['allow_duplicate']) && ($recent = $this->recentDuplicate($order))) {
            return Response::error("Order #{$recent} with the same items was placed for this customer in the last 10 minutes. Check it with get-order. Pass allow_duplicate true only if the user wants a second order.");
        }

        return $this->place($data, $order, $quote, $user);
    }

    /** Turn the input into ids, refusing anything missing or ambiguous. */
    private function resolve(array $data, User $user): array
    {
        $fail = fn (string $m) => throw new \InvalidArgumentException($m);

        $customer = null;
        if (!empty($data['customer_id']) === !empty($data['new_customer'])) {
            $fail('Give either customer_id or new_customer.');
        }
        if (!empty($data['customer_id'])) {
            $customer = User::find($data['customer_id']) ?? $fail("Customer {$data['customer_id']} not found.");
        } else {
            if (!$user->can('user.create')) {
                $fail("You need the 'user.create' permission to create a customer.");
            }
            $new = $data['new_customer'];
            $existing = User::withTrashed()->whereRaw('LOWER(email) = ?', [strtolower(trim($new['email']))])->first()
                ?? User::where('phone', $new['phone'])->first();
            if ($existing) {
                $fail($existing->trashed()
                    ? 'A deleted account already uses that email. Restore it in the admin first.'
                    : "A customer with that email or phone already exists (customer_id {$existing->id}, {$existing->name}). Use customer_id.");
            }
        }

        if (!empty($data['address_id']) === !empty($data['new_address'])) {
            $fail('Give either address_id or new_address.');
        }
        foreach (['address_id', 'billing_address_id'] as $key) {
            if (!empty($data[$key]) && (!$customer || !Address::where('id', $data[$key])->where('user_id', $customer->id)->exists())) {
                $fail("{$key} {$data[$key]} is not an address of this customer.");
            }
        }
        $stateId = $data['new_address']['state_id'] ?? null;
        if ($stateId && !State::where('id', $stateId)->where('country_id', $data['new_address']['country_id'])->exists()) {
            $fail('That state_id is not in the chosen country. Use order-options with country_id.');
        }

        $settings = Helpers::getSettings();
        if (empty($settings['payment_methods'][$data['payment_method']]['status'])) {
            $fail("The payment method {$data['payment_method']} is turned off in settings.");
        }
        $methods = collect($settings['delivery']['shipping_options'] ?? []);
        $delivery = $methods->first(fn ($o) => strcasecmp(trim($o['title'] ?? ''), trim($data['delivery_method'])) === 0)
            ?? $fail('Unknown delivery_method. Choose one of: ' . $methods->pluck('title')->implode(', ') . '.');

        return [
            'customer' => $customer,
            'delivery' => $delivery,
            'items' => $this->items($data['items']),
        ];
    }

    /** SKUs to order lines. Identical lines are merged, because checkout drops repeats. */
    private function items(array $rows): array
    {
        $fail = fn (string $m) => throw new \InvalidArgumentException($m);
        $lines = [];

        foreach ($rows as $row) {
            $sku = trim($row['sku']);
            $product = Product::where('sku', $sku)->first();
            $variation = null;
            if (!$product) {
                $variation = Variation::where('sku', $sku)->first() ?? $fail("No product or variation has SKU {$sku}.");
                $product = Product::find($variation->product_id) ?? $fail("The product for SKU {$sku} no longer exists.");
            } elseif ($product->type === 'classified' && $product->variations()->exists()) {
                $fail("{$sku} has variations. Use one of these SKUs: " . $product->variations()->pluck('sku')->implode(', ') . '.');
            }
            if ((int) $product->status !== 1) {
                $fail("{$sku} ({$product->name}) is switched off.");
            }

            $options = ProductDeliveryOption::where('product_id', $product->id)->where('status', 1)->get();
            $option = null;
            if ($options->isNotEmpty()) {
                $wanted = trim((string) ($row['delivery_option'] ?? ''));
                $option = $options->first(fn ($o) => strcasecmp(trim($o->label), $wanted) === 0)
                    ?? $fail("{$sku} needs a delivery_option: " . $options->pluck('label')->implode(', ') . '.');
            }

            $line = [
                'product_id' => $product->id,
                'variation_id' => $variation?->id,
                'delivery_option_id' => $option?->id,
                'quantity' => (int) $row['quantity'],
            ];
            if (!empty($row['fast_shipping'])) {
                $price = (float) $product->expedited_shipping_price;
                if ($price <= 0) {
                    $fail("{$sku} has no fast shipping price.");
                }
                $line += ['has_fast_shipping' => 1, 'fast_shipping_cost' => $price];
            }

            $key = implode('-', [$product->id, $variation?->id, $option?->id]);
            if (isset($lines[$key])) {
                $lines[$key]['line']['quantity'] += $line['quantity'];
            } else {
                $lines[$key] = [
                    'line' => $line,
                    'sku' => $sku,
                    'name' => $product->name,
                    'delivery_option' => $option?->label,
                    'tax_id' => $product->tax_id,
                ];
            }
        }

        return array_values($lines);
    }

    /** The request the checkout code expects, as the admin Create Order page builds it. */
    private function checkoutRequest(array $data, array $order, int $customerId, int $addressId, int $billingId): HttpRequest
    {
        $title = $order['delivery']['title'];
        $request = new HttpRequest();
        $request->merge(array_filter([
            'consumer_id' => $customerId,
            'shipping_address_id' => $addressId,
            'billing_address_id' => $billingId,
            'payment_method' => $data['payment_method'],
            'payment_status' => 'PENDING',
            'products' => array_map(fn ($i) => $i['line'] + ['item_shipping_method' => $title], $order['items']),
            'delivery_description' => $title . ' | ' . ($order['delivery']['description'] ?? ''),
            'delivery_price' => (float) ($order['delivery']['price'] ?? 0),
            'currency' => strtoupper($data['currency'] ?? 'USD'),
            'wallet_balance' => !empty($data['use_wallet']) ?: null,
            'points_amount' => !empty($data['use_points']) ?: null,
        ], fn ($v) => $v !== null));

        return $request;
    }

    /** Price the order without keeping anything: a new customer and address are rolled back. */
    private function quote(array $data, array $order): array
    {
        DB::beginTransaction();
        try {
            [$customerId, $addressId, $billingId] = $this->saveCustomerAndAddress($data, $order);
            $request = $this->checkoutRequest($data, $order, $customerId, $addressId, $billingId);
            $costs = $this->calculate($request);

            $tax = null;
            if (!empty($data['apply_tax'])) {
                $rate = collect($order['items'])
                    ->map(fn ($i) => (float) Tax::where('id', $i['tax_id'])->where('status', true)->value('rate'))
                    ->first(fn ($r) => $r > 0)
                    ?? (float) ($request->currency === 'ZMW' ? config('tax.zambia_rate', 16) : config('tax.zimbabwe_rate', 15));
                $t = $costs['total'];
                $tax = round(((float) $t['sub_total'] + (float) $t['delivery_price'] + (float) $t['shipping_total'] + (float) $t['fast_shipping_total']) * $rate / 100, 2);
                $request->merge(['tax_total' => $tax]);
                $costs = $this->calculate($request);
            }

            $t = $costs['total'];
            $lines = collect($costs['items'])->flatMap(fn ($s) => $s['products']);

            return [
                'tax_override' => $tax,
                'unit_prices' => $lines->pluck('single_price')->all(),
                'totals' => [
                    'currency_of_amounts' => 'USD',
                    'items' => round((float) $t['sub_total'], 2),
                    'delivery_method' => round((float) $t['delivery_price'], 2),
                    'shipping_fee' => round((float) $t['shipping_total'], 2),
                    'fast_shipping' => round((float) $t['fast_shipping_total'], 2),
                    'tax' => round((float) ($tax ?? $t['tax_total']), 2),
                    'wallet_used' => round(abs((float) $t['convert_wallet_balance']), 2),
                    'points_used' => round(abs((float) $t['convert_point_amount']), 2),
                    'to_pay' => round((float) $t['total'], 2),
                ],
            ];
        } finally {
            DB::rollBack();
        }
    }

    private function calculate(HttpRequest $request): array
    {
        try {
            $costs = app(CheckoutQuote::class)->calculate($request);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
        if (!is_array($costs)) {
            throw new \InvalidArgumentException($costs->getData(true)['message'] ?? 'The order could not be priced.');
        }

        return $costs;
    }

    /** @return array{0:int,1:int,2:int} customer, shipping address and billing address ids */
    private function saveCustomerAndAddress(array $data, array $order): array
    {
        $customer = $order['customer'];
        if (!$customer) {
            $new = $data['new_customer'];
            $customer = User::create([
                'name' => $new['name'],
                'email' => strtolower(trim($new['email'])),
                'country_code' => ltrim($new['country_code'], '+'),
                'phone' => $new['phone'],
                'password' => Hash::make(Str::random(40)),
            ]);
            $customer->assignRole(Role::where('name', RoleEnum::CONSUMER)->where('guard_name', 'web')->firstOrFail());
            if (Helpers::walletIsEnable()) {
                $customer->wallet()->create();
            }
        }

        $addressId = $data['address_id'] ?? null;
        if (!$addressId) {
            $a = $data['new_address'];
            $addressId = Address::create([
                'user_id' => $customer->id,
                'title' => $a['title'],
                'street' => $a['street'],
                'city' => $a['city'],
                'country_id' => $a['country_id'],
                'state_id' => $a['state_id'] ?? null,
                'pincode' => $a['pincode'] ?? null,
                'phone' => $a['phone'],
            ])->id;
        }

        return [$customer->id, (int) $addressId, (int) ($data['billing_address_id'] ?? $addressId)];
    }

    private function summary(array $data, array $order, array $quote): array
    {
        return [
            'customer' => $order['customer']
                ? ['customer_id' => $order['customer']->id, 'name' => $order['customer']->name, 'email' => $order['customer']->email]
                : ['new' => true] + $data['new_customer'],
            'shipping_address' => $data['new_address'] ?? ['address_id' => (int) $data['address_id']]
                + Address::find($data['address_id'])->only(['title', 'street', 'city']),
            'items' => array_map(fn ($i, $price) => array_filter([
                'sku' => $i['sku'],
                'name' => $i['name'],
                'quantity' => $i['line']['quantity'],
                'unit_price' => $price,
                'delivery_option' => $i['delivery_option'],
                'fast_shipping' => !empty($i['line']['has_fast_shipping']) ?: null,
            ], fn ($v) => $v !== null), $order['items'], $quote['unit_prices']),
            'delivery_method' => $order['delivery']['title'],
            'payment_method' => $data['payment_method'],
            'totals' => $quote['totals'],
        ];
    }

    private function recentDuplicate(array $order): ?int
    {
        if (!$order['customer']) {
            return null;
        }
        $signature = fn ($rows) => collect($rows)->map(fn ($r) => implode(':', [$r[0], $r[1], $r[2], $r[3]]))->sort()->implode('|');
        $wanted = $signature(array_map(fn ($i) => [$i['line']['product_id'], $i['line']['variation_id'], $i['line']['delivery_option_id'], $i['line']['quantity']], $order['items']));

        foreach (Order::where('consumer_id', $order['customer']->id)->whereNull('parent_id')->where('created_at', '>=', now()->subMinutes(10))->get() as $recent) {
            $rows = DB::table('order_products')->where('order_id', $recent->id)->get()
                ->map(fn ($p) => [$p->product_id, $p->variation_id, $p->delivery_option_id, $p->quantity]);
            if ($signature($rows) === $wanted) {
                return (int) $recent->order_number;
            }
        }

        return null;
    }

    private function place(array $data, array $order, array $quote, User $user): Response
    {
        [$customerId, $addressId, $billingId] = DB::transaction(fn () => $this->saveCustomerAndAddress($data, $order));
        $lastId = (int) Order::where('consumer_id', $customerId)->max('id');

        $request = $this->checkoutRequest($data, $order, $customerId, $addressId, $billingId);
        if ($quote['tax_override'] !== null) {
            $request->merge(['tax_total' => $quote['tax_override']]);
        }

        $error = null;
        try {
            app(OrderRepository::class)->placeOrder($request);
        } catch (\Throwable $e) {
            report($e);
            $error = $e->getMessage();
        }

        $placed = Order::where('consumer_id', $customerId)->whereNull('parent_id')->where('id', '>', $lastId)->latest('id')->first();
        if (!$placed) {
            return Response::error('The order was not created: ' . ($error ?? 'unknown error')
                . ". The customer (customer_id {$customerId}) and address (address_id {$addressId}) are saved: use those ids when retrying.");
        }

        // Nobody is signed in on the `api` guard here, so record the admin as the creator.
        DB::table('orders')->where('id', $placed->id)->orWhere('parent_id', $placed->id)->update(['created_by_id' => $user->id]);

        ActivityLogger::make()->useLog('order')->event('created')->on($placed)->by($user)
            ->withProperties(['via' => 'mcp', 'customer_id' => $customerId])
            ->log("Order #{$placed->order_number} created via Claude (MCP) by {$user->email}");

        return Response::json(['dry_run' => false, 'created' => [
            'order_number' => (int) $placed->order_number,
            'customer_id' => $customerId,
            'address_id' => $addressId,
            'total_to_pay_usd' => (float) $placed->total,
            'payment_method' => $placed->payment_method,
            'payment_status' => $placed->payment_status,
        ]] + ($error ? ['warning' => "The order exists, but a later step failed: {$error}. Do not create it again."] : []));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->description('Existing customer, from find-customers. Or give new_customer.'),
            'new_customer' => $schema->object([
                'name' => $schema->string()->required(),
                'email' => $schema->string()->required(),
                'country_code' => $schema->string()->description('Dialling code, e.g. 263 or 260.')->required(),
                'phone' => $schema->string()->description('Digits only, without the dialling code.')->required(),
            ]),
            'address_id' => $schema->integer()->description('Saved shipping address of the customer. Or give new_address.'),
            'billing_address_id' => $schema->integer()->description('Defaults to the shipping address.'),
            'new_address' => $schema->object([
                'title' => $schema->string()->description('e.g. Home or Work.')->required(),
                'street' => $schema->string()->required(),
                'city' => $schema->string()->required(),
                'country_id' => $schema->integer()->description('From order-options.')->required(),
                'state_id' => $schema->integer()->description('From order-options with country_id.'),
                'pincode' => $schema->string(),
                'phone' => $schema->string()->description('Digits only.')->required(),
            ]),
            'items' => $schema->array()->items($schema->object([
                'sku' => $schema->string()->description('Product or variation SKU.')->required(),
                'quantity' => $schema->integer()->required(),
                'delivery_option' => $schema->string()->description('Delivery option label, when the product has delivery options.'),
                'fast_shipping' => $schema->boolean(),
            ]))->required(),
            'delivery_method' => $schema->string()->description('Delivery method title, from order-options.')->required(),
            'payment_method' => $schema->string()->enum(self::PAYMENT_METHODS)->description('cod is cash at the office.')->required(),
            'currency' => $schema->string()->description('Currency code shown on the order. Default USD; amounts are stored in USD.'),
            'apply_tax' => $schema->boolean()->description('Add tax, like the Apply Tax box. Default false.'),
            'use_wallet' => $schema->boolean(),
            'use_points' => $schema->boolean(),
            'allow_duplicate' => $schema->boolean()->description('Allow a second identical order within 10 minutes.'),
            'dry_run' => $schema->boolean()->description('Default true (preview only). Set false to place the order.'),
        ];
    }
}
