<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\AdminInvoiceQuotationController;
use App\Models\InvoiceQuotation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The PDF behind the temporary links the MCP quotation tools hand out. The signature is the
 * authorisation; the PDF itself is built by the admin "Download PDF" action, so they match.
 */
class McpQuotationPdfController extends Controller
{
    public function __invoke(Request $request, int $id)
    {
        abort_unless(InvoiceQuotation::where('id', $id)->where('document_type', 'quotation')->exists(), 404);

        $response = app(AdminInvoiceQuotationController::class)->downloadPdf($request, $id);

        // The admin action redirects back with a message when rendering fails.
        abort_if($response instanceof RedirectResponse, 500, 'The PDF could not be generated.');

        return $response;
    }
}
