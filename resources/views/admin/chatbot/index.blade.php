@extends('admin.layout')

@section('title', 'Ask Raines')

@push('styles')
<style>
    .bot-wrap { max-width: 980px; margin: 0 auto; }
    .bot-card { border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; background: #fff; box-shadow: 0 4px 18px rgba(15,23,42,.06); }
    .bot-head { padding: 14px 18px; background: linear-gradient(135deg,#0a2d6b,#1a5cb8); color: #fff; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .bot-head h4 { margin: 0; font-size: 1.05rem; font-weight: 700; }
    .bot-scope { font-size: .72rem; font-weight: 700; padding: 3px 10px; border-radius: 20px; background: rgba(255,255,255,.18); }
    .bot-msgs { height: 58vh; min-height: 340px; overflow-y: auto; padding: 18px; background: #f8fafc; display: flex; flex-direction: column; gap: 12px; }
    .bot-row { display: flex; }
    .bot-row.user { justify-content: flex-end; }
    .bot-bubble { max-width: 88%; padding: 10px 14px; border-radius: 14px; font-size: .9rem; line-height: 1.5; word-wrap: break-word; }
    .bot-row.user .bot-bubble { background: #0f3d8c; color: #fff; border-bottom-right-radius: 4px; white-space: pre-wrap; }
    .bot-row.assistant .bot-bubble { background: #fff; border: 1px solid #e2e8f0; color: #0f172a; border-bottom-left-radius: 4px; }
    .bot-row.note .bot-bubble { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: .82rem; }
    .bot-bubble table { width: 100%; border-collapse: collapse; margin: 8px 0; font-size: .8rem; display: block; overflow-x: auto; }
    .bot-bubble th, .bot-bubble td { border: 1px solid #e2e8f0; padding: 5px 8px; text-align: left; white-space: nowrap; }
    .bot-bubble th { background: #f1f5f9; }
    .bot-bubble p:last-child, .bot-bubble ul:last-child { margin-bottom: 0; }
    .bot-tools { font-size: .68rem; color: #94a3b8; margin-top: 6px; }
    .bot-sugg { padding: 10px 18px 0; display: flex; gap: 8px; flex-wrap: wrap; background: #fff; }
    .bot-chip { border: 1px solid #bfdbfe; background: #eff6ff; color: #1e40af; border-radius: 20px; font-size: .78rem; padding: 4px 12px; cursor: pointer; }
    .bot-chip:hover { background: #dbeafe; }
    .bot-form { padding: 12px 18px 16px; background: #fff; display: flex; gap: 10px; }
    .bot-form textarea { flex: 1; resize: none; border-radius: 10px; }
    .bot-typing span { display: inline-block; width: 7px; height: 7px; margin-right: 3px; background: #94a3b8; border-radius: 50%; animation: botb 1s infinite; }
    .bot-typing span:nth-child(2) { animation-delay: .15s; } .bot-typing span:nth-child(3) { animation-delay: .3s; }
    @keyframes botb { 0%,60%,100% { transform: translateY(0); opacity: .5; } 30% { transform: translateY(-5px); opacity: 1; } }
</style>
@endpush

@section('content')
@php
    $isFull = $scope === 'full';
    $welcome = $isFull
        ? 'Hi! I can answer questions about orders, late orders, sales, products, staff and customers. What would you like to know?'
        : 'Hi! I can help you track **your orders**: late orders, pending orders, ETAs and status breakdowns. What would you like to know?';
@endphp
<div class="container-fluid bot-wrap">
    <div class="bot-card">
        <div class="bot-head">
            <div>
                <h4><i class="bi bi-robot me-2"></i>Ask Raines</h4>
                <small style="opacity:.8;">{{ $isFull ? 'Ask about orders, sales, products, staff and customers.' : 'Ask about your own orders: statuses, ETAs, late and pending orders.' }}</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="bot-scope"><i class="bi bi-{{ $isFull ? 'unlock' : 'lock' }} me-1"></i>{{ $isFull ? 'Full access' : 'My orders only' }}</span>
                <span class="bot-scope" id="botPowered"><i class="bi bi-cpu me-1"></i>{{ $ai['providers'][$ai['active']]['label'] }}</span>
                @if($isFull)
                    <button type="button" class="btn btn-sm btn-outline-light" id="botSettingsBtn"><i class="bi bi-sliders me-1"></i>AI settings</button>
                @endif
                <button type="button" class="btn btn-sm btn-outline-light" id="botClear"><i class="bi bi-arrow-counterclockwise me-1"></i>New chat</button>
            </div>
        </div>

        @if($isFull)
            <div id="botSettings" class="px-3 py-3" style="display:none;border-bottom:1px solid #e2e8f0;background:#f8fafc;">
                <div class="fw-bold mb-2"><i class="bi bi-sliders me-1"></i>AI provider <span class="fw-normal text-muted small">(admin / developer only; applies to everyone using the chatbot)</span></div>
                <div class="row g-2">
                    @foreach($ai['providers'] as $p)
                        <div class="col-md-6">
                            <div class="border rounded p-2 bg-white h-100">
                                <div class="d-flex align-items-center justify-content-between">
                                    <label class="mb-0" style="cursor:pointer;"><input type="radio" name="botProvider" value="{{ $p['id'] }}" class="form-check-input me-2" {{ $ai['active'] === $p['id'] ? 'checked' : '' }}><strong>{{ $p['label'] }}</strong></label>
                                    <span class="badge {{ $p['key_set'] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $p['key_set'] ? 'key set' : 'no key' }}</span>
                                </div>
                                <div class="small text-muted mt-1">Key: {{ $p['key_hint'] }}</div>
                                <div class="small text-muted mt-2">Model <span class="opacity-75">(empty = {{ $p['default_model'] }})</span></div>
                                <input type="text" class="form-control form-control-sm bot-model" data-provider="{{ $p['id'] }}" value="{{ $p['model_override'] }}" placeholder="{{ $p['default_model'] }}" maxlength="100">
                                <button type="button" class="btn btn-sm btn-outline-primary mt-2 bot-test" data-provider="{{ $p['id'] }}"><i class="bi bi-plug me-1"></i>Test connection</button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" id="botFallback" {{ $ai['fallback'] ? 'checked' : '' }}>
                    <label class="form-check-label small" for="botFallback">If the chosen provider is busy or its quota runs out, automatically use the other one (needs its key). Questions are then sent to that provider instead.</label>
                </div>
                <div class="mt-2 d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-primary" id="botSave"><i class="bi bi-save me-1"></i>Save</button>
                    <span class="small text-muted" id="botSaveMsg"></span>
                </div>
                <div id="botTestResult" class="small mt-2 p-2 rounded" style="display:none;"></div>
            </div>
        @endif

        <div class="bot-msgs" id="botMsgs"></div>

        <div class="bot-sugg" id="botSugg">
            @if($isFull)
                @foreach(['How many orders are late right now?', 'Revenue for the last 30 days by week', 'Top 10 products this month', 'Staff leaderboard this month', 'Status breakdown of all orders'] as $s)
                    <button type="button" class="bot-chip">{{ $s }}</button>
                @endforeach
            @else
                @foreach(['Which of my orders are late?', 'Which of my orders are still pending?', 'Give me a status breakdown of my orders', 'Which of my orders have an ETA this week?', 'Who should I call today about late orders?'] as $s)
                    <button type="button" class="bot-chip">{{ $s }}</button>
                @endforeach
            @endif
        </div>

        <form class="bot-form" id="botForm" autocomplete="off">
            <textarea class="form-control" id="botInput" rows="2" maxlength="2000" placeholder="{{ $isFull ? 'Ask anything about the system…' : 'Ask about your orders…' }}" required></textarea>
            <button type="submit" class="btn btn-primary align-self-end" id="botSend"><i class="bi bi-send"></i></button>
        </form>
    </div>
    <p class="text-muted small mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>Read-only. Answers come from live system data{{ $isFull ? '' : ' and are limited to orders you handled' }}. Check important details in the order itself.</p>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/marked@12.0.2/marked.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3.1.6/dist/purify.min.js"></script>
<script>
(function () {
    const msgs = document.getElementById('botMsgs'), form = document.getElementById('botForm'),
          input = document.getElementById('botInput'), send = document.getElementById('botSend'), sugg = document.getElementById('botSugg');
    const url = @json(route('admin.chatbot.message'));
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const KEY = 'raines-chatbot-{{ auth()->id() }}';
    // One id per chat: lets the server remember what was looked up so follow-ups ("the cheapest one", "those") work.
    const newId = () => (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : (Date.now().toString(16) + Math.random().toString(16).slice(2)).slice(0, 40);
    let convId = null;
    try { convId = sessionStorage.getItem(KEY + '-cid'); } catch (e) {}
    if (!convId) { convId = newId(); try { sessionStorage.setItem(KEY + '-cid', convId); } catch (e) {} }
    let history = [];
    try { history = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch (e) { history = []; }

    function render(role, text, tools) {
        const row = document.createElement('div'); row.className = 'bot-row ' + role;
        const b = document.createElement('div'); b.className = 'bot-bubble';
        if (role === 'assistant' && window.marked && window.DOMPurify) {
            b.innerHTML = DOMPurify.sanitize(marked.parse(text));
        } else { b.textContent = text; }
        if (tools && tools.length) {
            const t = document.createElement('div'); t.className = 'bot-tools'; t.textContent = 'Looked up: ' + tools.join(', ').replace(/_/g, ' ');
            b.appendChild(t);
        }
        row.appendChild(b); msgs.appendChild(row); msgs.scrollTop = msgs.scrollHeight;
        return row;
    }
    function save() { try { sessionStorage.setItem(KEY, JSON.stringify(history.slice(-24))); } catch (e) {} }
    function welcome() {
        render('assistant', @json($welcome));
    }
    history.length ? history.forEach(m => render(m.role, m.content)) : welcome();
    if (history.length) sugg.style.display = 'none';

    async function ask(text) {
        text = text.trim(); if (!text) return;
        sugg.style.display = 'none';
        history.push({role: 'user', content: text}); render('user', text); save();
        input.value = ''; send.disabled = true;
        const typing = render('assistant', ''); typing.querySelector('.bot-bubble').innerHTML = '<span class="bot-typing"><span></span><span></span><span></span></span>';
        try {
            const res = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
                                          body: JSON.stringify({messages: history, conversation_id: convId})});
            const data = await res.json().catch(() => ({}));
            typing.remove();
            if (!res.ok) { history.pop(); save(); render('note', data.message || 'Something went wrong. Please try again.'); }
            else { history.push({role: 'assistant', content: data.reply}); save(); render('assistant', data.reply, data.tools); }
        } catch (e) {
            typing.remove(); history.pop(); save(); render('note', 'Could not reach the server. Check your connection and try again.');
        }
        send.disabled = false; input.focus();
    }
    form.addEventListener('submit', e => { e.preventDefault(); ask(input.value); });
    input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(input.value); } });
    sugg.querySelectorAll('.bot-chip').forEach(c => c.addEventListener('click', () => ask(c.textContent)));
    @if($isFull)
    // AI provider settings + connection test (admin / developer only)
    const panel = document.getElementById('botSettings'), testOut = document.getElementById('botTestResult'),
          saveBtn = document.getElementById('botSave'), saveMsg = document.getElementById('botSaveMsg'), powered = document.getElementById('botPowered');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const post = (u, body) => fetch(u, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)});
    const modelInputs = () => Object.fromEntries([...document.querySelectorAll('.bot-model')].map(i => [i.dataset.provider, i.value.trim()]));

    document.getElementById('botSettingsBtn').addEventListener('click', () => { panel.style.display = panel.style.display === 'none' ? 'block' : 'none'; });

    document.querySelectorAll('.bot-test').forEach(btn => btn.addEventListener('click', async () => {
        const provider = btn.dataset.provider; btn.disabled = true; testOut.style.display = 'block';
        testOut.className = 'small mt-2 p-2 rounded bg-light text-muted'; testOut.textContent = 'Testing the connection…';
        try {
            const res = await post(@json(route('admin.chatbot.test-connection')), {provider, model: modelInputs()[provider] || null});
            const d = await res.json().catch(() => ({}));
            if (!res.ok && !d.model) { testOut.className = 'small mt-2 p-2 rounded text-danger bg-light'; testOut.textContent = d.message || 'The test could not be run.'; }
            else {
                testOut.className = 'small mt-2 p-2 rounded ' + (d.ok ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis');
                testOut.innerHTML = '<strong>' + (d.ok ? '<i class="bi bi-check-circle-fill me-1"></i>' : '<i class="bi bi-x-circle-fill me-1"></i>') + esc(d.label) + (d.ok ? ' connected' : ' not connected') + '</strong> · ' + esc(d.message)
                    + '<br><span class="opacity-75">Model: ' + esc(d.model) + ' · Key: ' + esc(d.key_hint)
                    + (d.workspace_id_set === null ? '' : ' · Workspace ID: ' + (d.workspace_id_set ? 'set' : 'not set'))
                    + ' · ' + esc(d.latency_ms) + ' ms' + (d.status ? ' · HTTP ' + esc(d.status) : '') + '</span>'
                    + (d.hint ? '<br><i class="bi bi-lightbulb me-1"></i>' + esc(d.hint) : '');
            }
        } catch (e) { testOut.className = 'small mt-2 p-2 rounded text-danger bg-light'; testOut.textContent = 'Could not reach the server.'; }
        btn.disabled = false;
    }));

    saveBtn.addEventListener('click', async () => {
        const provider = (document.querySelector('input[name=botProvider]:checked') || {}).value;
        if (!provider) { saveMsg.textContent = 'Pick a provider first.'; return; }
        saveBtn.disabled = true; saveMsg.className = 'small text-muted'; saveMsg.textContent = 'Saving…';
        try {
            const res = await post(@json(route('admin.chatbot.settings')), {provider, models: modelInputs(), fallback: document.getElementById('botFallback').checked});
            const d = await res.json().catch(() => ({}));
            if (res.ok) {
                saveMsg.className = 'small text-success'; saveMsg.textContent = d.message;
                powered.innerHTML = '<i class="bi bi-cpu me-1"></i>' + esc(d.ai.providers[d.ai.active].label);
            } else {
                saveMsg.className = 'small text-danger';
                saveMsg.textContent = (d.errors ? Object.values(d.errors).flat().join(' ') : d.message) || 'Could not save.';
            }
        } catch (e) { saveMsg.className = 'small text-danger'; saveMsg.textContent = 'Could not reach the server.'; }
        saveBtn.disabled = false;
    });
    @endif

    document.getElementById('botClear').addEventListener('click', () => { convId = newId(); try { sessionStorage.setItem(KEY + '-cid', convId); } catch (e) {} history = []; save(); msgs.innerHTML = ''; welcome(); sugg.style.display = 'flex'; });
})();
</script>
@endpush
