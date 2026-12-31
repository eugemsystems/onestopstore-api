<?php

namespace App\Support;

use App\Models\Handover;
use App\Models\WhatsappAgent;
use Illuminate\Support\Collection;

/**
 * Says which agent a customer was chatting to: the WhatsApp number they messaged, looked up in
 * the WhatsApp Chat Agents list. The account a bot signs in with plays no part.
 */
class BotIdentity
{
    /** Dark enough for white text. */
    private const COLOURS = ['#2563eb', '#db2777', '#059669', '#d97706', '#7c3aed', '#0891b2', '#dc2626', '#4d7c0f', '#c026d3', '#475569'];

    private Collection $agents;

    public function __construct()
    {
        $this->agents = WhatsappAgent::with('jobTitle:id,name')->orderBy('sort_order')->orderBy('id')->get();
    }

    private static function digits(?string $number): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $number);

        return strlen($digits) >= 9 ? substr($digits, -9) : null;
    }

    /** @return array{key:string,label:string,number:?string,colour:string,user_id:?int} */
    public function of(Handover $handover): array
    {
        $number = self::digits($handover->agent_number);
        if (!$number) {
            return ['key' => 'unsent', 'label' => 'Agent number not sent', 'number' => null, 'colour' => '#64748b', 'user_id' => null];
        }

        $agent = $this->agents->first(fn (WhatsappAgent $a) => self::digits($a->whatsapp_number) === $number);
        if (!$agent) {
            return ['key' => 'number:' . $number, 'label' => 'Unlisted agent ' . $handover->agent_number, 'number' => $handover->agent_number, 'colour' => '#64748b', 'user_id' => null];
        }

        return [
            'key' => 'agent:' . $agent->id,
            'label' => trim(implode(' ', array_filter([trim($agent->name), trim((string) $agent->jobTitle?->name)]))) . ' Bot',
            'number' => $agent->whatsapp_number,
            'colour' => self::COLOURS[($agent->id - 1) % count(self::COLOURS)],
            'user_id' => $agent->user_id,
        ];
    }

    /** One handover standing for each distinct sender, to work out who has sent anything. */
    private function senders(): Collection
    {
        return Handover::query()->select('agent_number')->distinct()->get();
    }

    /** @return Collection<string,string> filter key => label */
    public function options(): Collection
    {
        return $this->senders()->map(fn (Handover $h) => $this->of($h))->pluck('label', 'key')->sort();
    }

    /** Narrows a handover query to one choice in the filter: "all", "mine" (agents assigned to this user) or a key from options(). */
    public function filter($query, string $bot, int $userId)
    {
        if ($bot === '' || $bot === 'all') {
            return $query;
        }
        $numbers = $this->senders()->filter(function (Handover $h) use ($bot, $userId) {
            $who = $this->of($h);

            return $bot === 'mine' ? (int) $who['user_id'] === $userId : $who['key'] === $bot;
        })->pluck('agent_number');

        return $query->where(function ($q) use ($numbers) {
            $q->whereIn('agent_number', $numbers->filter()->values());
            if ($numbers->contains(null)) {
                $q->orWhereNull('agent_number');
            }
        });
    }
}
