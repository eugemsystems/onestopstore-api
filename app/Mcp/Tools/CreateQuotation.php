<?php

namespace App\Mcp\Tools;

use App\Helpers\Helpers;
use App\Mcp\Support\Quotations;
use App\Models\Address;
use App\Models\Currency;
use App\Models\InvoiceQuotation;
use App\Models\Product;
use App\Models\ProductDeliveryOption;
use App\Models\ShippingRule;
use App\Models\User;
use App\Models\Variation;
use App\Services\ActivityLogger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Create a quotation the same way the admin Invoices & Quotations page does, for an existing customer (customer_id) or anyone else (customer). Lines are products by SKU, or manual lines with a name and price. Leave unit_price out for products: the store price is used, including an active sale price. Leave delivery_option out to quote the fastest delivery; give it only when the user names another. Prices are converted to the quotation currency, and the shipping fee, discount, VAT and total are calculated. It is saved as a draft and nothing is sent to the customer. Runs as a preview unless dry_run is false: show the user the preview and get their agreement before applying. Never guess customer, item or price details: ask the user.')]
class CreateQuotation extends Tool
{
    /** @var string[] Lines where the given unit_price differs from the store's. */
    private array $priceNotes = [];

    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('invoice-quotation.create')) {
            return Response::error("You need the 'invoice-quotation.create' permission to create quotations.");
        }

        $data = $request->validate([
            'customer_id' => 'nullable|integer',
            'address_id' => 'nullable|integer',
            'customer' => 'nullable|array',
            'customer.name' => 'nullable|string|max:255',
            'customer.email' => 'nullable|email|max:255',
            'customer.phone' => 'nullable|string|max:50',
            'customer.address' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:100',
            'items.*.sku' => 'nullable|string|max:100',
            'items.*.name' => 'nullable|string|max:255',
            'items.*.description' => 'nullable|string|max:2000',
            'items.*.quantity' => 'required|numeric|min:0.01|max:100000',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.delivery_option' => 'nullable|string|max:255',
            'currency' => 'nullable|string|size:3',
            'discount_type' => 'nullable|in:percentage,amount',
            'discount_value' => 'nullable|numeric|min:0',
            'include_vat' => 'nullable|boolean',
            'vat_percentage' => 'nullable|numeric|min:0|max:100',
            'include_shipping_fee' => 'nullable|boolean',
            'shipping_fee' => 'nullable|numeric|min:0',
            'delivery_method' => 'nullable|string|max:255',
            'delivery_price' => 'nullable|numeric|min:0',
            'delivery_interval' => 'nullable|string|max:255',
            'collection_point' => 'nullable|string|max:255',
            'issue_date' => 'nullable|date_format:Y-m-d',
            'valid_until' => 'nullable|date_format:Y-m-d',
            'notes' => 'nullable|string|max:5000',
            'terms_conditions' => 'nullable|string|max:5000',
            'allow_duplicate' => 'nullable|boolean',
            'dry_run' => 'nullable|boolean',
        ]);

        $dryRun = $data['dry_run'] ?? true;
        $this->priceNotes = [];

        DB::beginTransaction();
        try {
            $document = $this->build($data, $user);

            if ($dryRun) {
                $preview = Quotations::detail($document->load('items'));
                unset($preview['document_number']);
                DB::rollBack();

                return Response::json(['dry_run' => true] + $preview + array_filter(['price_notes' => $this->priceNotes]));
            }

            if (empty($data['allow_duplicate']) && ($same = $this->duplicateOf($document))) {
                DB::rollBack();

                return Response::error("Quotation {$same} for this customer with the same total was created in the last 10 minutes. Check it with get-quotation. Pass allow_duplicate true only if the user wants a second one.");
            }

            $document->logHistory(
                'created',
                "Created Quotation #{$document->document_number} for {$document->customer_name} via Claude (MCP)",
                null,
                null,
                null,
                [
                    'via' => 'mcp',
                    'document_type' => 'quotation',
                    'currency' => $document->currency_code,
                    'total_amount' => $document->total_amount,
                    'items_count' => $document->items()->count(),
                ]
            );
            DB::commit();
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();

            return Response::error($e->getMessage());
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        ActivityLogger::make()->useLog('invoice-quotation')->event('created')->on($document)->by($user)
            ->withProperties(['via' => 'mcp'])
            ->log("Quotation {$document->document_number} created via Claude (MCP) by {$user->email}");

        return Response::json([
            'dry_run' => false,
            'created' => Quotations::detail($document->load('items')),
            'pdf_url' => Quotations::pdfLink($document),
            'pdf_url_expires_in_minutes' => Quotations::LINK_MINUTES,
        ] + array_filter(['price_notes' => $this->priceNotes]));
    }

    /** Save the quotation and its lines. The caller commits, or rolls back for a preview. */
    private function build(array $data, User $user): InvoiceQuotation
    {
        $fail = fn (string $m) => throw new \InvalidArgumentException($m);

        $customer = $this->customer($data);
        [$currency, $convert] = $this->currency($data['currency'] ?? $user->preferred_currency ?? 'USD');
        $lines = $this->lines($data['items'], $convert);
        $subtotal = array_sum(array_map(fn ($l) => round($l['quantity'] * $l['unit_price'], 2), $lines));

        $discountType = $data['discount_type'] ?? 'amount';
        $discount = (float) ($data['discount_value'] ?? 0);
        if ($discountType === 'percentage' ? $discount > 100 : $discount > $subtotal) {
            $fail('The discount is larger than the items total.');
        }

        $issue = $data['issue_date'] ?? now()->toDateString();
        if (!empty($data['valid_until']) && $data['valid_until'] < $issue) {
            $fail('valid_until is before the issue date.');
        }

        $delivery = null;
        if (!empty($data['delivery_method'])) {
            $methods = collect(Helpers::getSettings()['delivery']['shipping_options'] ?? []);
            $delivery = $methods->first(fn ($o) => strcasecmp(trim($o['title'] ?? ''), trim($data['delivery_method'])) === 0)
                ?? $fail('Unknown delivery_method. Choose one of: ' . $methods->pluck('title')->implode(', ') . '.');
        }

        $shippingFee = 0;
        if ($data['include_shipping_fee'] ?? true) {
            $shippingFee = $data['shipping_fee'] ?? $convert($this->ruleFee($subtotal / $convert(1, false)));
        }

        $number = InvoiceQuotation::generateDocumentNumber('quotation');
        if (InvoiceQuotation::withTrashed()->where('document_number', $number)->exists()) {
            $fail("The document number {$number} is already taken. Try again.");
        }

        $document = InvoiceQuotation::create($customer + [
            'document_number' => $number,
            'document_type' => 'quotation',
            'currency_code' => $currency,
            'issue_date' => $issue,
            'valid_until' => $data['valid_until'] ?? null,
            'include_vat' => $data['include_vat'] ?? true,
            'vat_percentage' => $data['vat_percentage'] ?? config('tax.default_rate', 15),
            'shipping_total' => $shippingFee,
            'delivery_method' => $delivery['title'] ?? null,
            'delivery_description' => $delivery ? $delivery['title'] . ' | ' . ($delivery['description'] ?? '') : null,
            'delivery_price' => $delivery ? ($data['delivery_price'] ?? $convert((float) ($delivery['price'] ?? 0))) : 0,
            'delivery_interval' => $data['delivery_interval'] ?? null,
            'collection_point' => $data['collection_point'] ?? null,
            'discount_type' => $discountType,
            'discount_value' => $discount,
            'notes' => $data['notes'] ?? null,
            'terms_conditions' => $data['terms_conditions'] ?? null,
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        foreach ($lines as $line) {
            $document->items()->create($line);
        }

        $document->calculateTotals()->save();

        return $document;
    }

    /** The customer columns. An existing customer's details are filled in, and `customer` overrides them. */
    private function customer(array $data): array
    {
        $fail = fn (string $m) => throw new \InvalidArgumentException($m);
        $given = array_filter($data['customer'] ?? [], fn ($v) => trim((string) $v) !== '');
        $user = null;
        $address = $given['address'] ?? null;

        if (!empty($data['customer_id'])) {
            $user = User::find($data['customer_id']) ?? $fail("Customer {$data['customer_id']} not found.");

            $saved = Address::where('user_id', $user->id)->get()
                ->mapWithKeys(fn ($a) => [$a->id => implode(', ', array_filter([$a->street, $a->city, $a->pincode]))])
                ->filter();
            if (!empty($data['address_id'])) {
                $address = $saved[$data['address_id']] ?? $fail("address_id {$data['address_id']} is not an address of this customer.");
            } elseif (!$address) {
                if ($saved->count() > 1) {
                    $fail('This customer has several addresses. Ask which one and give address_id: '
                        . $saved->map(fn ($a, $id) => "{$id} = {$a}")->implode('; ') . '.');
                }
                $address = $saved->first();
            }
        } elseif (!empty($data['address_id'])) {
            $fail('address_id needs a customer_id.');
        }

        $name = $given['name'] ?? $user?->name ?? $fail('Give customer_id, or customer with at least a name.');

        return [
            'user_id' => $user?->id,
            'customer_name' => $name,
            'customer_email' => $given['email'] ?? $user?->email,
            'customer_phone' => $given['phone'] ?? ($user?->phone ? (string) $user->phone : null),
            'customer_address' => $address,
        ];
    }

    /**
     * Store prices are in USD. Returns the currency code and a converter:
     * $convert($usd) gives the quotation currency, $convert(1, false) the unrounded rate.
     */
    private function currency(string $code): array
    {
        $code = strtoupper($code);
        $rates = Currency::where('status', 1)->pluck('exchange_rate', 'code')->map(fn ($r) => (float) $r);
        $base = $rates['USD'] ?? 1.0;

        if ($code !== 'USD' && empty($rates[$code])) {
            throw new \InvalidArgumentException("No exchange rate for {$code}. Choose one of: USD, " . $rates->keys()->reject('USD')->implode(', ') . '.');
        }
        $rate = $code === 'USD' ? 1.0 : $rates[$code] / $base;

        return [$code, fn (float $usd, bool $round = true) => $round ? round($usd * $rate, 2) : $usd * $rate];
    }

    /** Input rows to quotation lines, named and priced as the admin product search adds them. */
    private function lines(array $rows, \Closure $convert): array
    {
        $fail = fn (string $m) => throw new \InvalidArgumentException($m);
        $lines = [];

        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $line = ['quantity' => (float) $row['quantity'], 'description' => $row['description'] ?? null];

            if ($sku === '') {
                if (empty($row['name']) || !isset($row['unit_price'])) {
                    $fail('A line without a sku needs a name and a unit_price.');
                }
                $lines[] = $line + ['product_name' => $row['name'], 'unit_price' => round((float) $row['unit_price'], 2)];
                continue;
            }

            $product = Product::where('sku', $sku)->first();
            $variation = null;
            if (!$product) {
                $variation = Variation::where('sku', $sku)->first() ?? $fail("No product or variation has SKU {$sku}.");
                $product = Product::find($variation->product_id) ?? $fail("The product for SKU {$sku} no longer exists.");
            }

            $options = ProductDeliveryOption::where('product_id', $product->id)->where('status', 1)->get();
            $option = null;
            $name = $product->name;
            $image = $product->product_thumbnail?->original_url;

            if ($variation) {
                if ($variation->stock_status === 'out_of_stock' || (string) $variation->quantity === '0') {
                    $fail("{$sku} is out of stock.");
                }
                $name .= ' - ' . $variation->name;
                $image = $variation->variation_image?->original_url ?? $image;
            } elseif ($options->isNotEmpty()) {
                $wanted = trim((string) ($row['delivery_option'] ?? ''));
                $option = $wanted === ''
                    ? $this->fastest($options)
                    : ($options->first(fn ($o) => strcasecmp(trim($o->label), $wanted) === 0)
                        ?? $fail("{$sku} has no delivery option '{$wanted}'. Choose from: " . $options->pluck('label')->implode(', ') . '.'));
                if (!$option->isInStock()) {
                    $others = $options->filter->isInStock()->pluck('label')->implode(', ');
                    $fail("{$sku} delivery option {$option->label} is out of stock." . ($others ? " In stock: {$others}. Ask the user which to quote." : ''));
                }
                $name .= " - {$option->label}" . ($option->delivery_text ? " ({$option->delivery_text})" : '');
            } else {
                if ($product->variations()->exists()) {
                    $fail("{$sku} has variations. Use one of these SKUs: " . $product->variations()->pluck('sku')->implode(', ') . '.');
                }
            }

            // The checkout's price rule: a sale price only while the sale is switched on and in date.
            $usd = (float) Helpers::getSalePrice([
                'product_id' => $product->id,
                'variation_id' => $variation?->id,
                'delivery_option_id' => $option?->id,
            ]);
            if (isset($row['unit_price']) && round((float) $row['unit_price'], 2) !== $convert($usd)) {
                $this->priceNotes[] = "{$sku}: quoted at " . round((float) $row['unit_price'], 2) . ' as given; the store price is ' . $convert($usd) . '.';
            }

            $lines[] = $line + [
                'product_id' => $product->id,
                'variation_id' => $variation?->id,
                'delivery_option_id' => $option?->id,
                'product_name' => $row['name'] ?? $name,
                'sku' => $sku,
                'image_url' => $image,
                'unit_price' => isset($row['unit_price']) ? round((float) $row['unit_price'], 2) : $convert($usd),
            ];
        }

        return $lines;
    }

    /** The "Fastest Delivery" option; without one, the shortest delivery time, then the recommended option. */
    private function fastest(Collection $options): ProductDeliveryOption
    {
        return $options->first(fn ($o) => str_contains(strtolower($o->label), 'fast'))
            ?? $options->whereNotNull('delivery_days')->sortBy('delivery_days')->first()
            ?? $options->firstWhere('is_default', true)
            ?? $options->sortBy('sort_order')->first();
    }

    /** The price-based shipping rule the admin form applies, in USD. */
    private function ruleFee(float $subtotalUsd): float
    {
        $subtotalUsd = round($subtotalUsd, 2);

        return (float) ShippingRule::where('status', 1)->where('rule_type', 'base_on_price')->orderBy('min')->get()
            ->first(fn ($r) => $subtotalUsd >= (float) $r->min && $subtotalUsd <= (float) $r->max)?->amount;
    }

    private function duplicateOf(InvoiceQuotation $document): ?string
    {
        return InvoiceQuotation::where('document_type', 'quotation')
            ->where('id', '!=', $document->id)
            ->where('status', '!=', 'autosave')
            ->where('customer_name', $document->customer_name)
            ->where('currency_code', $document->currency_code)
            ->where('total_amount', $document->total_amount)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->value('document_number');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->description('Existing customer, from find-customers. Their name, email, phone and address are filled in.'),
            'address_id' => $schema->integer()->description('Which saved address to print, when the customer has several.'),
            'customer' => $schema->object([
                'name' => $schema->string(),
                'email' => $schema->string(),
                'phone' => $schema->string(),
                'address' => $schema->string(),
            ])->description('For someone without an account (name required), or to override an existing customer\'s details. No account is created.'),
            'items' => $schema->array()->items($schema->object([
                'sku' => $schema->string()->description('Product or variation SKU. Leave out for a manual line.'),
                'name' => $schema->string()->description('Required for a manual line; overrides the product name otherwise.'),
                'description' => $schema->string(),
                'quantity' => $schema->number()->required(),
                'unit_price' => $schema->number()->description('In the quotation currency. Required for a manual line. For a product, give it only when the user states a price: otherwise the store or sale price is used.'),
                'delivery_option' => $schema->string()->description('Delivery option label. Default: the fastest delivery option.'),
            ]))->required(),
            'currency' => $schema->string()->description('USD, ZMW, ZAR, ... Default: your preferred currency.'),
            'discount_type' => $schema->string()->enum(['amount', 'percentage']),
            'discount_value' => $schema->number(),
            'include_vat' => $schema->boolean()->description('Default true.'),
            'vat_percentage' => $schema->number()->description('Default is the store tax rate.'),
            'include_shipping_fee' => $schema->boolean()->description('Rule-based shipping fee. Default true.'),
            'shipping_fee' => $schema->number()->description('Override the rule-based fee, in the quotation currency.'),
            'delivery_method' => $schema->string()->description('Delivery method title from the store settings. Leave out for none.'),
            'delivery_price' => $schema->number()->description('Override the delivery method price, in the quotation currency.'),
            'delivery_interval' => $schema->string()->description('Delivery time window.'),
            'collection_point' => $schema->string(),
            'issue_date' => $schema->string()->description('YYYY-MM-DD. Default today.'),
            'valid_until' => $schema->string()->description('YYYY-MM-DD.'),
            'notes' => $schema->string()->description('Printed on the quotation.'),
            'terms_conditions' => $schema->string()->description('Printed on the quotation.'),
            'allow_duplicate' => $schema->boolean()->description('Allow a second identical quotation within 10 minutes.'),
            'dry_run' => $schema->boolean()->description('Default true (preview only). Set false to save the quotation.'),
        ];
    }
}
