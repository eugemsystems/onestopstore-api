<?php

namespace App\Mcp\Tools;

use App\Models\Handover;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List conversations handed over to staff, newest first. Use it to see whether a person has attended to a customer (status "attended") or to check what is still open. Only customer_reply is meant for the customer; attended_note is private to staff and must never be passed on.')]
#[IsReadOnly]
class ListHandovers extends Tool
{
    public function handle(Request $request): Response
    {
        if (!$request->user()?->can('handover.index')) {
            return Response::error("You need the 'handover.index' permission to read handovers.");
        }

        $data = $request->validate([
            'status' => 'nullable|in:open,attended',
            'category' => 'nullable|in:' . implode(',', array_keys(Handover::CATEGORIES)),
            'phone' => 'nullable|string|max:40',
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $handovers = Handover::visibleTo($request->user())
            ->when($data['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($data['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($data['phone'] ?? null, fn ($q, $v) => $q->where('phone', 'like', '%' . trim($v) . '%'))
            ->orderByDesc('id')
            ->limit($data['limit'] ?? 20)
            ->get();

        return Response::json([
            'count' => $handovers->count(),
            'handovers' => $handovers->map->toBot()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['open', 'attended'])->description('Leave out for both.'),
            'category' => $schema->string()->enum(array_keys(Handover::CATEGORIES)),
            'phone' => $schema->string()->description('All or part of the number.'),
            'limit' => $schema->integer()->description('How many, up to 50. Default 20.'),
        ];
    }
}
