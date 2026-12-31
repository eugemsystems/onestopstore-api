@php
    $tz = 'Africa/Harare';
    $labels = \App\Models\Handover::CATEGORIES;
    $icons = ['order_follow_up' => 'bi-box-seam', 'sales_enquiry' => 'bi-bag-heart', 'other' => 'bi-chat-square-dots', 'attended' => 'bi-check2-all'];
    // The name saved in our system wins over whatever the bot was told.
    $nameOf = fn ($h) => $knownNames[$h->phone] ?? trim((string) $h->customer_name);
    $initials = fn ($h) => mb_strtoupper(mb_substr($nameOf($h), 0, 1)) ?: '#';
    $hue = fn ($h) => (crc32($h->phone) % 360);
@endphp

<div data-part="tabs" data-open-total="{{ $openCounts->sum() }}">
    @foreach ($labels + ['attended' => 'Attended'] as $key => $label)
        <a class="hx-tab {{ $tab === $key ? 'on' : '' }}" data-tab="{{ $key }}" href="{{ route('admin.handovers.index', ['tab' => $key]) }}">
            <i class="bi {{ $icons[$key] }}"></i> {{ $label }}
            @if ($key !== 'attended')<b class="{{ ($openCounts[$key] ?? 0) ? 'hot' : '' }}">{{ $openCounts[$key] ?? 0 }}</b>@endif
        </a>
    @endforeach
</div>

<div data-part="list">
    @forelse ($handovers as $h)
        <a class="hx-item {{ $selected?->id === $h->id ? 'on' : '' }} {{ $h->is_urgent && $h->status === 'open' ? 'urgent' : '' }}"
           data-id="{{ $h->id }}" href="{{ route('admin.handovers.index', ['tab' => $tab, 'id' => $h->id]) }}">
            <span class="hx-avatar" style="--h:{{ $hue($h) }}">{{ $initials($h) }}</span>
            <span class="hx-item-body">
                <span class="hx-row"><strong>{{ $nameOf($h) ?: $h->phone }}</strong><time>{{ ($tab === 'attended' ? $h->attended_at : $h->created_at)?->diffForHumans(null, true, true) }}</time></span>
                <span class="hx-preview">{{ $h->summary }}</span>
                <span class="hx-flags">
                    @php $who = $identity->of($h); @endphp
                    <em class="hx-bot-badge" style="--bot:{{ $who['colour'] }}"><i class="bi bi-robot"></i> {{ $who['label'] }}</em>
                    @if ($h->is_urgent && $h->status === 'open')<em class="red">Urgent</em>@endif
                    @if ($h->customer_reply && !$h->reply_delivered_at)<em class="amber">Reply waiting</em>@elseif ($h->customer_reply)<em class="green">Replied</em>@endif
                    @if ($tab === 'attended')<em>{{ $labels[$h->category] ?? $h->category }}</em>@endif
                </span>
            </span>
        </a>
    @empty
        <div class="hx-empty"><i class="bi bi-inbox"></i>{{ $search !== '' ? 'Nothing matches your search.' : ($tab === 'attended' ? 'Nothing has been attended yet.' : 'Nothing is waiting.') }}</div>
    @endforelse
    @if ($handovers->hasPages())
        <div class="hx-pages">
            @if (!$handovers->onFirstPage())<a data-page="{{ $handovers->currentPage() - 1 }}" href="{{ $handovers->previousPageUrl() }}">&larr; Previous</a>@endif
            @if ($handovers->hasMorePages())<a data-page="{{ $handovers->currentPage() + 1 }}" href="{{ $handovers->nextPageUrl() }}">Next &rarr;</a>@endif
        </div>
    @endif
</div>

@if ($selected)
    <div data-part="thread" data-id="{{ $selected->id }}" data-status="{{ $selected->status }}"
         data-pending="{{ $selected->customer_reply && !$selected->reply_delivered_at ? 1 : 0 }}"
         data-reply-url="{{ route('admin.handovers.reply', $selected) }}" data-attend-url="{{ route('admin.handovers.attend', $selected) }}">
        <header class="hx-head">
            <button type="button" class="hx-back" data-back aria-label="Back to the list"><i class="bi bi-arrow-left"></i></button>
            <span class="hx-avatar" style="--h:{{ $hue($selected) }}">{{ $initials($selected) }}</span>
            <div class="hx-who">
                <strong>{{ $nameOf($selected) ?: 'Unknown name' }}@isset($knownNames[$selected->phone]) <i class="bi bi-patch-check-fill" title="Name from your customer records"></i>@endisset</strong>
                <a href="https://wa.me/{{ preg_replace('/\D/', '', $selected->phone) }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> {{ $selected->phone }}</a>
            </div>
            <div class="hx-tags">
                @if ($selected->is_urgent)<em class="red">Urgent</em>@endif
                <em>{{ $labels[$selected->category] ?? $selected->category }}</em>
                @php $who = $identity->of($selected); @endphp
                <em class="hx-bot-badge" style="--bot:{{ $who['colour'] }}"><i class="bi bi-robot"></i> {{ $who['label'] }}</em>
                @if ($who['number'])<em>Customer chatted to {{ $who['number'] }}</em>@endif
                @if ($selected->order_number)
                    @if (isset($orderIds[$selected->order_number]) && auth()->user()->can('order.show'))
                        <a class="hx-order" href="{{ route('admin.orders.show', $selected->order_number) }}" target="_blank">Order #{{ $selected->order_number }} <i class="bi bi-box-arrow-up-right"></i></a>
                    @else
                        <em>Order #{{ $selected->order_number }}{{ isset($orderIds[$selected->order_number]) ? '' : ' (not found)' }}</em>
                    @endif
                @endif
            </div>
        </header>

        <div class="hx-chat">
            <div class="hx-day">Handover #{{ $selected->id }} · {{ $selected->created_at->timezone($tz)->format('d M Y, H:i') }}</div>

            @foreach ($messages as $m)
                <div class="hx-msg {{ $m['from'] }}">
                    @if ($m['who'])<small>{{ $m['who'] }}</small>@endif
                    <p>{{ $m['text'] }}</p>
                </div>
            @endforeach

            <div class="hx-brief">
                <span class="hx-brief-label"><i class="bi bi-stars"></i> Bot handover</span>
                <h6>{{ $selected->summary }}</h6>
                @if ($selected->details)<p>{{ $selected->details }}</p>@endif
                @if ($selected->extra)
                    <dl>
                        @foreach ($selected->extra as $name => $value)
                            <div><dt>{{ $name }}</dt><dd>{{ is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</dd></div>
                        @endforeach
                    </dl>
                @endif
            </div>

            @foreach ($replies as $r)
                <div class="hx-msg staff {{ $r['state'] }}">
                    <small>{{ $r['by'] }}</small>
                    <p>{{ $r['text'] }}</p>
                    <span class="hx-meta">
                        {{ $r['at']->timezone($tz)->format('d M H:i') }} ·
                        @if ($r['state'] === 'sent')<i class="bi bi-check2-all"></i> Sent by the bot
                        @elseif ($r['state'] === 'waiting')<i class="bi bi-clock"></i> Waiting for the bot
                        @else Replaced before it was sent
                        @endif
                    </span>
                </div>
            @endforeach

            @if ($selected->status === 'attended')
                <div class="hx-done">
                    <i class="bi bi-check-circle-fill"></i>
                    Attended by <strong>{{ $selected->attendedBy->name ?? 'a removed user' }}</strong> on {{ $selected->attended_at?->timezone($tz)->format('d M Y, H:i') }}
                    @if ($selected->attended_note)<p><i class="bi bi-lock"></i> {{ $selected->attended_note }}</p>@endif
                </div>
            @endif
        </div>
    </div>
@else
    <div data-part="thread" data-id="">
        <div class="hx-empty big"><i class="bi bi-chat-heart"></i>All caught up. New handovers appear here by themselves.</div>
    </div>
@endif
