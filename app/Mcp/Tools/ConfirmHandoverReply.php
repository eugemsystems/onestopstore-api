<?php

namespace App\Mcp\Tools;

use App\Models\Handover;
use App\Services\ActivityLogger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Record that a staff reply from list-handover-replies has been sent to the customer. Call it only after the WhatsApp message was really sent.')]
class ConfirmHandoverReply extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->can('handover.edit')) {
            return Response::error("You need the 'handover.edit' permission to confirm replies.");
        }

        $data = $request->validate([
            'handover_id' => 'required|integer',
            'reply_version' => 'required|integer|min:1',
        ]);

        $handover = Handover::find($data['handover_id']);
        if (!$handover || (int) $handover->created_by_id !== (int) $user->id) {
            return Response::error("No handover {$data['handover_id']}.");
        }
        if ($handover->reply_version !== (int) $data['reply_version']) {
            return Response::error('Staff have written a newer reply since. Read list-handover-replies again and send that one.');
        }

        $updated = Handover::whereKey($handover->id)->replyPending()
            ->where('reply_version', $data['reply_version'])
            ->update(['reply_delivered_at' => now()]);

        if ($updated) {
            ActivityLogger::make()->useLog('handover')->event('reply_sent')->on($handover)->by($user)
                ->withProperties(['via' => 'mcp', 'phone' => $handover->phone, 'reply' => $handover->customer_reply])
                ->log("Reply for handover #{$handover->id} sent to {$handover->phone} by the bot");
        }

        return Response::json(['confirmed' => ['handover_id' => $handover->id, 'reply_version' => (int) $data['reply_version']]]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'handover_id' => $schema->integer()->required(),
            'reply_version' => $schema->integer()->description('The reply_version of the reply you sent.')->required(),
        ];
    }
}
