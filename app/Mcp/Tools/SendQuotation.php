<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Admin\AdminInvoiceQuotationController;
use App\Mail\InvoiceQuotationMail;
use App\Models\InvoiceQuotation;
use App\Services\ActivityLogger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Email a quotation to the client with the PDF attached, like Send Email on the admin page. Runs as a preview unless dry_run is false: show the user the recipient, subject and message, and send only after they agree. A sent email cannot be taken back. Never guess or change an email address: use the one on the quotation or the one the user gives.')]
#[IsDestructive]
class SendQuotation extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('invoice-quotation.edit')) {
            return Response::error("You need the 'invoice-quotation.edit' permission to email quotations.");
        }

        $data = $request->validate([
            'document_number' => 'required|string|max:50',
            'email' => 'nullable|email|max:255',
            'message' => 'nullable|string|max:2000',
            'sender_name' => 'nullable|string|max:255',
            'allow_resend' => 'nullable|boolean',
            'dry_run' => 'nullable|boolean',
        ]);

        $document = InvoiceQuotation::with('items')
            ->where('document_type', 'quotation')->where('status', '!=', 'autosave')
            ->where('document_number', strtoupper(trim($data['document_number'])))
            ->first();
        if (!$document) {
            return Response::error("No quotation has the number {$data['document_number']}. Use list-quotations.");
        }

        $email = $data['email'] ?? $document->customer_email;
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Response::error('This quotation has no valid customer email. Ask the user for the address.');
        }
        $message = trim((string) ($data['message'] ?? '')) ?: $this->defaultMessage($document);
        $sender = trim((string) ($data['sender_name'] ?? '')) ?: 'One Stop Store';

        $lastSent = $document->histories()->where('action', 'email_sent')->where('new_value', $email)
            ->where('created_at', '>=', now()->subMinutes(10))->first();

        if ($data['dry_run'] ?? true) {
            return Response::json([
                'dry_run' => true,
                'to' => $email,
                'subject' => $document->getDocumentTypeLabel() . ' #' . $document->document_number,
                'sender_name' => $sender,
                'message' => $message,
                'attachment' => strtolower($document->document_number) . '.pdf',
                'customer_name' => $document->customer_name,
                'total' => $document->currency_code . ' ' . number_format((float) $document->total_amount, 2),
            ] + ($lastSent ? ['warning' => 'It was already emailed to this address in the last 10 minutes.'] : []));
        }

        if ($lastSent && empty($data['allow_resend'])) {
            return Response::error("This quotation was already emailed to {$email} in the last 10 minutes. Pass allow_resend true only if the user wants it sent again.");
        }

        // The mail leaves the PDF off silently when rendering fails, so check that first.
        if (!(new InvoiceQuotationMail($document, $message, $sender))->attachments()) {
            return Response::error('Nothing was sent: the PDF could not be generated.');
        }

        // The admin action sends the mail and records it in the quotation's history.
        $send = HttpRequest::create('/', 'POST', ['email' => $email, 'message' => $message, 'sender_name' => $sender]);
        $send->headers->set('Accept', 'application/json');
        $result = app(AdminInvoiceQuotationController::class)->sendEmail($send, $document->id)->getData(true);

        if (empty($result['success'])) {
            return Response::error($result['message'] ?? 'The email was not sent.');
        }

        ActivityLogger::make()->useLog('invoice-quotation')->event('email_sent')->on($document)->by($user)
            ->withProperties(['via' => 'mcp', 'recipient' => $email])
            ->log("Quotation {$document->document_number} emailed via Claude (MCP) by {$user->email}");

        return Response::json(['dry_run' => false, 'sent_to' => $email, 'document_number' => $document->document_number]);
    }

    /** The text the admin's email window starts with. */
    private function defaultMessage(InvoiceQuotation $document): string
    {
        return "Please find attached {$document->getDocumentTypeLabel()} #{$document->document_number} for your reference.\n\n"
            . "We appreciate your business and look forward to serving you.\n\n"
            . "If you have any questions, please don't hesitate to contact us.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'document_number' => $schema->string()->required(),
            'email' => $schema->string()->description("Recipient. Default: the quotation's customer email."),
            'message' => $schema->string()->description('Default: the standard covering message. At most 2000 characters.'),
            'sender_name' => $schema->string()->description('Signs the email. Default One Stop Store.'),
            'allow_resend' => $schema->boolean()->description('Send again within 10 minutes of the last send.'),
            'dry_run' => $schema->boolean()->description('Default true (preview only). Set false to send.'),
        ];
    }
}
