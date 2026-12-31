<?php

namespace App\Mcp\Tools;

use App\Models\Handover;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Replies staff have written for customers that have not been sent yet, oldest first. Check this often. For each one, send "reply" to "phone" on WhatsApp from the number in "agent_number" (the one that customer messaged), then call confirm-handover-reply with its handover_id and reply_version so it is not sent twice.')]
#[IsReadOnly]
class ListHandoverReplies extends Tool
{
    public function handle(Request $request): Response
    {
        if (!$request->user()?->can('handover.index')) {
            return Response::error("You need the 'handover.index' permission to read handover replies.");
        }

        $data = $request->validate(['phone' => 'nullable|string|max:40']);

        // Only this account's own conversations, admin or not: a reply must go out from the bot the customer wrote to.
        $replies = Handover::replyPending()->where('created_by_id', $request->user()->id)
            ->when($data['phone'] ?? null, fn ($q, $v) => $q->where('phone', 'like', '%' . trim($v) . '%'))
            ->orderBy('reply_at')
            ->limit(50)
            ->get()
            ->map(fn (Handover $h) => [
                'handover_id' => $h->id,
                'reply_version' => $h->reply_version,
                'phone' => $h->phone,
                'agent_name' => $h->agent_name,
                'agent_number' => $h->agent_number,
                'customer_name' => $h->customer_name,
                'their_request' => $h->summary,
                'order_number' => $h->order_number,
                'reply' => $h->customer_reply,
                'written_at' => $h->reply_at?->toIso8601String(),
            ]);

        return Response::json(['count' => $replies->count(), 'replies' => $replies->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'phone' => $schema->string()->description('Only replies for this number (all or part of it).'),
        ];
    }
}
