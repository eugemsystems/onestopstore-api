<?php

namespace App\Mcp\Support;

use App\Models\InvoiceQuotation;
use Illuminate\Support\Facades\URL;

/** What the MCP quotation tools show, and the temporary PDF link. */
class Quotations
{
    public const LINK_MINUTES = 30;

    /** A link to the same PDF the admin "Download PDF" button gives. Anyone holding it can open it until it expires. */
    public static function pdfLink(InvoiceQuotation $document): string
    {
        // Signed without the host, so it still verifies behind the proxy.
        return url(URL::temporarySignedRoute(
            'mcp.quotation-pdf',
            now()->addMinutes(self::LINK_MINUTES),
            ['id' => $document->id],
            absolute: false,
        ));
    }

    public static function row(InvoiceQuotation $d): array
    {
        return [
            'document_number' => $d->document_number,
            'status' => $d->status,
            'customer_name' => $d->customer_name,
            'currency' => $d->currency_code,
            'total' => (float) $d->total_amount,
            'issue_date' => $d->issue_date?->toDateString(),
            'valid_until' => $d->valid_until?->toDateString(),
        ];
    }

    public static function detail(InvoiceQuotation $d): array
    {
        return self::row($d) + [
            'customer' => array_filter([
                'customer_id' => $d->user_id,
                'email' => $d->customer_email,
                'phone' => $d->customer_phone,
                'address' => $d->customer_address,
            ]),
            'items' => $d->items->map(fn ($i) => array_filter([
                'sku' => $i->sku,
                'name' => $i->product_name,
                'description' => $i->description,
                'quantity' => (float) $i->quantity,
                'unit_price' => (float) $i->unit_price,
                'subtotal' => (float) $i->subtotal,
            ], fn ($v) => $v !== null && $v !== ''))->values()->all(),
            'totals' => [
                'subtotal' => (float) $d->subtotal,
                'discount' => (float) $d->discount_amount,
                'shipping_fee' => (float) $d->shipping_total,
                'delivery' => (float) $d->delivery_price,
                'vat' => (float) $d->vat_amount,
                'vat_percentage' => $d->include_vat ? (float) $d->vat_percentage : 0.0,
                'total' => (float) $d->total_amount,
            ],
            'delivery_method' => $d->delivery_method,
            'collection_point' => $d->collection_point,
            'notes' => $d->notes,
            'terms_conditions' => $d->terms_conditions,
        ];
    }
}
