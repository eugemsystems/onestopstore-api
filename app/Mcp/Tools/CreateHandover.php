<?php

namespace App\Mcp\Tools;

use App\Models\Handover;
use App\Services\ActivityLogger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Hand a WhatsApp conversation over to a person. Use it whenever a customer needs a human: it appears straight away on the admin Handovers page. category "order_follow_up" is about an existing order, "sales_enquiry" is about buying something, "other" is anything not to do with orders or sales. Send everything you know: the number they wrote from, their name, a one line summary, the full details and the conversation. It is saved immediately; there is no preview.')]
class CreateHandover extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('handover.edit')) {
            return Response::error("You need the 'handover.edit' permission to create handovers.");
        }

        $data = $request->validate([
            'category' => 'required|in:' . implode(',', array_keys(Handover::CATEGORIES)),
            'phone' => ['required', 'string', 'max:40', 'regex:/^\+?[0-9 ()\-]{6,}$/'],
            'customer_name' => 'nullable|string|max:255',
            'summary' => 'required|string|max:500',
            'details' => 'nullable|string|max:20000',
            'conversation' => 'nullable|string|max:50000',
            'order_number' => 'nullable|integer|min:1',
            'urgent' => 'nullable|boolean',
            'agent_name' => 'nullable|string|max:100',
            'agent_number' => 'nullable|string|max:40',
            'extra' => 'nullable|array|max:50',
        ]);

        $agentNumber = trim((string) ($data['agent_number'] ?? '')) ?: Handover::agentNumberIn($data['details'] ?? null);

        $attributes = [
            'category' => $data['category'],
            'phone' => trim($data['phone']),
            'summary' => trim($data['summary']),
        ];

        // A bot retrying after a timeout must not put the same request on the page twice.
        $existing = Handover::open()->where($attributes)->where('created_by_id', $user->id)
            ->where('agent_number', $agentNumber)
            ->where('created_at', '>=', now()->subMinutes(10))->get()
            ->first(fn (Handover $h) => (string) $h->details === (string) ($data['details'] ?? ''));
        if ($existing) {
            return Response::json(['already_received' => $existing->toBot()]);
        }

        $handover = Handover::create($attributes + [
            'status' => 'open',
            'is_urgent' => (bool) ($data['urgent'] ?? false),
            'customer_name' => $data['customer_name'] ?? null,
            'details' => $data['details'] ?? null,
            'conversation' => $data['conversation'] ?? null,
            'order_number' => $data['order_number'] ?? null,
            'agent_name' => trim((string) ($data['agent_name'] ?? '')) ?: null,
            'agent_number' => $agentNumber,
            'extra' => $data['extra'] ?? null,
            'created_by_id' => $user->id,
        ]);

        ActivityLogger::make()->useLog('handover')->event('created')->on($handover)->by($user)
            ->withProperties(['via' => 'mcp', 'category' => $handover->category, 'phone' => $handover->phone])
            ->log("Handover #{$handover->id} received from {$handover->phone}");

        return Response::json(['received' => $handover->toBot()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'category' => $schema->string()->enum(array_keys(Handover::CATEGORIES))->description('order_follow_up, sales_enquiry or other (not to do with orders or sales).')->required(),
            'phone' => $schema->string()->description('The WhatsApp number the customer wrote from, with country code, e.g. +263771234567.')->required(),
            'customer_name' => $schema->string()->description('The customer name, if known.'),
            'summary' => $schema->string()->description('One line saying what the person needs.')->required(),
            'details' => $schema->string()->description('Everything staff need to act: what was asked, what you already answered, products, addresses and so on.'),
            'conversation' => $schema->string()->description('The WhatsApp messages, oldest first, one per line, each starting "Customer: " or "Bot: ".'),
            'order_number' => $schema->integer()->description('The order number, if this is about an order.'),
            'agent_name' => $schema->string()->description('Your own agent name, as saved in your settings. Always send it: staff use it to tell which bot the message came from.'),
            'agent_number' => $schema->string()->description('The WhatsApp number the customer sent their message to, i.e. the agent number this chat is on (not the customer\'s number, and not a login account), with country code. Never guess it.')->required(),
            'urgent' => $schema->boolean()->description('True when it cannot wait.'),
            'extra' => $schema->object()->description('Any other facts as name/value pairs, e.g. {"email": "...", "product_sku": "..."}.'),
        ];
    }
}
