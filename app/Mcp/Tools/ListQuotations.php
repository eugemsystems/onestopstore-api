<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\Quotations;
use App\Models\InvoiceQuotation;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search quotations by number, customer name or email, status or issue date, newest first.')]
#[IsReadOnly]
class ListQuotations extends Tool
{
    public function handle(Request $request): Response
    {
        if (!$request->user()?->can('invoice-quotation.index')) {
            return Response::error("You need the 'invoice-quotation.index' permission.");
        }

        $data = $request->validate([
            'search' => 'nullable|string|max:255',
            'status' => 'nullable|in:draft,sent,paid,cancelled,expired',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d',
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $query = InvoiceQuotation::where('document_type', 'quotation')->where('status', '!=', 'autosave');

        if (!empty($data['search'])) {
            $like = '%' . strtolower($data['search']) . '%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(document_number) LIKE ?', [$like])
                ->orWhereRaw('LOWER(customer_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(customer_email) LIKE ?', [$like]));
        }
        if (!empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (!empty($data['date_from'])) {
            $query->whereDate('issue_date', '>=', $data['date_from']);
        }
        if (!empty($data['date_to'])) {
            $query->whereDate('issue_date', '<=', $data['date_to']);
        }

        return Response::json([
            'total' => (clone $query)->count(),
            'quotations' => $query->latest('id')->limit($data['limit'] ?? 20)->get()
                ->map(fn ($d) => Quotations::row($d))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of the number, customer name or email.'),
            'status' => $schema->string()->enum(['draft', 'sent', 'paid', 'cancelled', 'expired']),
            'date_from' => $schema->string()->description('YYYY-MM-DD.'),
            'date_to' => $schema->string()->description('YYYY-MM-DD.'),
            'limit' => $schema->integer()->description('Default 20, at most 50.'),
        ];
    }
}
