<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Handover;
use App\Models\Order;
use App\Models\User;
use App\Support\BotIdentity;
use App\Support\CustomerNames;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

class AdminHandoverController extends Controller
{
    public function index(Request $request)
    {
        $tabs = array_keys(Handover::CATEGORIES);
        $tab = in_array($request->query('tab'), [...$tabs, 'attended'], true) ? $request->query('tab') : $tabs[0];
        $search = trim((string) $request->query('q'));

        $user = $request->user();
        // Each person's choice of bot is remembered in their browser.
        $cookie = 'handover_bot_' . $user->id;
        $bot = (string) ($request->query('bot') ?? $request->cookie($cookie) ?? 'all');
        if ($request->has('bot')) {
            Cookie::queue($cookie, $bot, 60 * 24 * 365);
        }
        $bots = new BotIdentity();
        $byBot = fn ($q) => $bots->filter($q, $bot, $user->id);
        // The page shows names from our system, so a search must find those too.
        $knownMatches = $search === '' || ctype_digit($search) ? [] : array_keys(array_filter(
            CustomerNames::forPhones(Handover::query()->tap($byBot)->distinct()->pluck('phone')),
            fn (string $name) => str_contains(mb_strtolower($name), mb_strtolower($search))
        ));
        $handovers = Handover::with('attendedBy:id,name', 'replyBy:id,name', 'createdBy:id,name')
            ->tap($byBot)
            ->when($tab === 'attended',
                fn ($q) => $q->where('status', 'attended')->orderByDesc('attended_at'),
                // Waiting work: urgent first, then whoever has waited longest.
                fn ($q) => $q->open()->where('category', $tab)->orderByDesc('is_urgent')->orderBy('created_at'))
            ->when($search !== '', function ($q) use ($search, $knownMatches) {
                $like = '%' . mb_strtolower($search) . '%';
                $q->where(function ($q) use ($like, $search, $knownMatches) {
                    $q->whereRaw('LOWER(phone) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(customer_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(summary) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(agent_name) LIKE ?', [$like])
                        ->orWhereIn('phone', $knownMatches);
                    if (ctype_digit($search) && strlen($search) < 12) {
                        $q->orWhere('order_number', (int) $search);
                    }
                });
            })
            ->paginate(30)
            ->withQueryString();

        // The open thread. Asked for by id, it stays on screen even after it leaves the list,
        // so a half-typed reply never ends up in front of a different customer.
        $selected = $request->integer('id')
            ? Handover::with('attendedBy:id,name', 'replyBy:id,name', 'createdBy:id,name')->find($request->integer('id'))
            : null;
        $selected ??= $handovers->getCollection()->first();

        $data = [
            'selected' => $selected,
            'knownNames' => CustomerNames::forPhones($handovers->getCollection()->pluck('phone')->push($selected?->phone)->filter()),
            'messages' => $selected ? $this->messages($selected) : [],
            'replies' => $selected ? $this->replies($selected) : [],
            'tab' => $tab,
            'search' => $search,
            'bot' => $bot,
            'bots' => $bots->options(),
            'identity' => $bots,
            'handovers' => $handovers,
            'openCounts' => Handover::open()->tap($byBot)->selectRaw('category, COUNT(*) as total')->groupBy('category')->pluck('total', 'category'),
            'orderIds' => Order::whereIn('order_number', array_filter([$selected?->order_number]))
                ->whereNull('parent_id')->pluck('id', 'order_number'),
        ];

        if ($request->boolean('partial')) {
            return response()->view('admin.handovers.parts', $data)->header('X-Handovers', '1')->header('Cache-Control', 'no-store');
        }

        return view('admin.handovers.index', $data);
    }

    /**
     * The WhatsApp transcript as chat bubbles. Lines look like "Name: text"; only known
     * speakers start a new bubble, so "Address: 1 Main St" stays inside its message.
     */
    private function messages(Handover $handover): array
    {
        $bot = ['bot', 'assistant', 'agent', 'ai', 'me', 'staff', 'system', 'onestop', 'one stop store'];
        $customer = ['customer', 'client', 'user'];
        if ($name = mb_strtolower(trim((string) $handover->customer_name))) {
            array_push($customer, $name, explode(' ', $name)[0]);
        }

        $messages = [];
        foreach (preg_split('/\R/u', trim((string) $handover->conversation)) ?: [] as $line) {
            $speaker = preg_match('/^\s*([^:]{1,60}):\s+(.*)$/u', $line, $m) ? mb_strtolower(trim($m[1])) : null;
            if ($speaker !== null && (in_array($speaker, $bot, true) || in_array($speaker, $customer, true))) {
                $messages[] = ['from' => in_array($speaker, $bot, true) ? 'bot' : 'customer', 'who' => trim($m[1]), 'text' => $m[2]];
            } elseif ($messages) {
                $messages[count($messages) - 1]['text'] .= "\n" . $line;
            } elseif (trim($line) !== '') {
                $messages[] = ['from' => 'customer', 'who' => null, 'text' => $line];
            }
        }

        return $messages;
    }

    /** Every reply staff have written, oldest first, with what became of it. */
    private function replies(Handover $handover): array
    {
        $logs = ActivityLog::with('causer')
            ->where('subject_type', Handover::class)->where('subject_id', $handover->id)
            ->whereIn('event', ['reply_written', 'reply_sent'])
            ->orderBy('id')->get();

        $replies = [];
        foreach ($logs as $log) {
            if ($log->event === 'reply_written') {
                $replies[] = ['text' => $log->properties['reply'] ?? '', 'by' => $log->causer->name ?? 'Staff', 'at' => $log->created_at, 'state' => 'replaced'];
            } elseif ($replies) {
                $replies[count($replies) - 1]['state'] = 'sent';
            }
        }
        if ($replies && !$handover->reply_delivered_at) {
            $replies[count($replies) - 1]['state'] = 'waiting';
        }

        return $replies;
    }

    public function attend(Request $request, Handover $handover): JsonResponse
    {
        $data = $request->validate([
            'note' => 'nullable|string|max:5000',
            'reply' => 'nullable|string|max:4000',
        ]);
        $user = $request->user();
        $reply = trim((string) ($data['reply'] ?? ''));

        // Only an open one can be taken, so two people cannot both record it.
        $updated = DB::transaction(function () use ($handover, $data, $user, $reply) {
            $updated = Handover::whereKey($handover->id)->open()->update([
                'status' => 'attended',
                'attended_by_id' => $user->id,
                'attended_at' => now(),
                'attended_note' => trim((string) ($data['note'] ?? '')) ?: null,
            ]);
            if ($updated && $reply !== '') {
                $this->saveReply($handover->refresh(), $reply, $user);
            }

            return $updated;
        });

        if (!$updated) {
            return response()->json(['message' => 'Someone has already marked this one as attended.'], 409);
        }

        ActivityLogger::make()->useLog('handover')->event('attended')->on($handover)->by($user)
            ->withProperties(['phone' => $handover->phone, 'note' => $data['note'] ?? null])
            ->log("Handover #{$handover->id} from {$handover->phone} attended by {$user->name}");

        return response()->json(['message' => 'Marked as attended.']);
    }

    /** A reply for the bot to pass on, without closing the handover. */
    public function reply(Request $request, Handover $handover): JsonResponse
    {
        $data = $request->validate(['reply' => 'required|string|max:4000']);

        DB::transaction(fn () => $this->saveReply(
            Handover::lockForUpdate()->findOrFail($handover->id), trim($data['reply']), $request->user()
        ));

        return response()->json(['message' => 'Saved. The bot will pick it up.']);
    }

    private function saveReply(Handover $handover, string $reply, User $user): void
    {
        $handover->setReply($reply, $user);

        // The log keeps every reply, since a later one replaces the text on the handover.
        ActivityLogger::make()->useLog('handover')->event('reply_written')->on($handover)->by($user)
            ->withProperties(['phone' => $handover->phone, 'reply' => $reply])
            ->log("{$user->name} wrote a reply for handover #{$handover->id} to {$handover->phone}");
    }
}
