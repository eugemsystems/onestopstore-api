<?php

namespace App\Support;

use App\Models\Handover;
use App\Models\WhatsappAgent;
use Illuminate\Support\Collection;

/**
 * Says which bot a handover came from, using the WhatsApp Chat Agents list:
 * first by the number the bot runs on, else by the account it is signed in with.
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

    /** @return array{key:string,label:string,colour:string} */
    public function of(Handover $handover): array
    {
        $agent = null;
        if ($number = self::digits($handover->agent_number)) {
            $agent = $this->agents->first(fn (WhatsappAgent $a) => self::digits($a->whatsapp_number) === $number);
        }
        if (!$agent && $handover->created_by_id) {
            $own = $this->agents->where('user_id', $handover->created_by_id);
            $named = $own->first(fn (WhatsappAgent $a) => strcasecmp(trim($a->name), (string) $handover->agent_name) === 0);
            // With several agents on one account there is no telling which, unless the name matches.
            $agent = $named ?? ($own->count() === 1 ? $own->first() : null);
        }

        if ($agent) {
            return [
                'key' => 'agent:' . $agent->id,
                'label' => trim(implode(' ', array_filter([trim($agent->name), trim((string) $agent->jobTitle?->name)]))) . ' Bot',
                'colour' => self::COLOURS[($agent->id - 1) % count(self::COLOURS)],
            ];
        }

        $label = $handover->agentLabel();

        return ['key' => 'name:' . $label, 'label' => $label, 'colour' => '#64748b'];
    }

    /** One handover standing for each distinct sender, to work out who has sent anything. */
    private function senders(): Collection
    {
        return Handover::with('createdBy:id,name')->select('agent_name', 'agent_number', 'created_by_id')->distinct()->get();
    }

    /** @return Collection<string,string> filter key => label */
    public function options(): Collection
    {
        return $this->senders()->map(fn (Handover $h) => $this->of($h))->pluck('label', 'key')->sort();
    }

    /** Narrows a handover query to one choice in the filter: "all", "mine" or a bot's key. */
    public function filter($query, string $bot, int $userId)
    {
        if ($bot === 'mine') {
            return $query->where('created_by_id', $userId);
        }
        if (!str_starts_with($bot, 'agent:') && !str_starts_with($bot, 'name:')) {
            return $query;
        }
        $matches = $this->senders()->filter(fn (Handover $h) => $this->of($h)['key'] === $bot);

        return $query->where(function ($q) use ($matches) {
            $q->whereRaw('1 = 0');
            foreach ($matches as $m) {
                $q->orWhere(fn ($q) => $q->where('agent_name', $m->agent_name)
                    ->where('agent_number', $m->agent_number)
                    ->where('created_by_id', $m->created_by_id));
            }
        });
    }
}
