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

#[Description('One quotation by its number (e.g. QUO-2026-001): customer, lines, totals and a temporary link to download the PDF.')]
#[IsReadOnly]
class GetQuotation extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('invoice-quotation.show')) {
            return Response::error("You need the 'invoice-quotation.show' permission.");
        }

        $data = $request->validate(['document_number' => 'required|string|max:50']);

        $document = InvoiceQuotation::with('items')
            ->where('document_type', 'quotation')->where('status', '!=', 'autosave')
            ->where('document_number', strtoupper(trim($data['document_number'])))
            ->first();
        if (!$document) {
            return Response::error("No quotation has the number {$data['document_number']}. Use list-quotations.");
        }

        $result = Quotations::detail($document);
        if ($user->can('invoice-quotation.download-pdf')) {
            $result['pdf_url'] = Quotations::pdfLink($document);
            $result['pdf_url_expires_in_minutes'] = Quotations::LINK_MINUTES;
        }

        return Response::json($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['document_number' => $schema->string()->required()];
    }
}
