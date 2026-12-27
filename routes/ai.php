<?php

use App\Http\Controllers\McpQuotationPdfController;
use App\Http\Middleware\EnsureMcpAdmin;
use App\Mcp\Servers\OrdersServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// OAuth discovery + dynamic client registration for MCP clients (Claude, etc.)
Mcp::oauthRoutes();

// Temporary signed links to a quotation PDF, handed out by the quotation tools.
Route::get('/mcp/quotations/{id}/pdf', McpQuotationPdfController::class)
    ->whereNumber('id')
    ->middleware(['signed:relative', 'throttle:30,1'])
    ->name('mcp.quotation-pdf');

// The admin connector: sign in once as an admin, no secret ever goes through the chat.
Mcp::web('/mcp/orders', OrdersServer::class)
    ->middleware(['auth:mcp', EnsureMcpAdmin::class, 'throttle:60,1']);
