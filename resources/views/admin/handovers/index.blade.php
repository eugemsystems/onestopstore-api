@extends('admin.layout')

@section('title', 'Handovers — Admin')

@push('styles')
<style>
.hx { --line:rgba(171,161,162,.14); --panel:#1e1818; --soft:#282021; --text:#eeeaeb; --dim:#a09697; --accent:#f27981; --mint:#34d399;
      color:var(--text); display:flex; flex-direction:column; gap:12px; height:calc(100vh - 40px); min-height:520px; }
.hx a { text-decoration:none; }
.hx-top { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; }
.hx-title { display:flex; align-items:center; gap:10px; margin:0; font-weight:700; font-size:1.25rem; color:var(--text); }
.hx-dot { width:9px; height:9px; border-radius:50%; background:var(--mint); box-shadow:0 0 0 0 rgba(52,211,153,.6); animation:hx-pulse 2s infinite; }
.hx-stale .hx-dot { background:#f87171; animation:none; }
@keyframes hx-pulse { 70% { box-shadow:0 0 0 8px rgba(52,211,153,0); } 100% { box-shadow:0 0 0 0 rgba(52,211,153,0); } }
@media (prefers-reduced-motion:reduce) { .hx-dot { animation:none; } }
#hx-status { font-size:.75rem; color:var(--dim); }
.hx-stale #hx-status { color:#f87171; font-weight:700; }
.hx input, .hx textarea, .hx select { background:var(--soft); border:1px solid var(--line); color:var(--text); border-radius:12px; padding:9px 13px; outline:none; font-size:.85rem; }
.hx input:focus, .hx textarea:focus, .hx select:focus { border-color:var(--accent); box-shadow:0 0 0 3px rgba(242,121,129,.18); }
.hx em.hx-bot-badge, html[data-theme="light"] .hx em.hx-bot-badge { background:var(--bot); color:#fff; font-weight:700; font-style:normal; font-size:.74rem; padding:3px 10px; border-radius:999px; }
.hx ::placeholder { color:#7b7071; }
#hx-search, #hx-bot { width:280px; max-width:100%; }
#hx-bot { width:190px; margin-left:auto; }
.hx-tabs { display:flex; gap:8px; flex-wrap:wrap; }
.hx-tab { display:flex; align-items:center; gap:7px; padding:8px 14px; border-radius:999px; border:1px solid var(--line); color:var(--dim); font-size:.82rem; font-weight:600; background:var(--panel); }
.hx-tab:hover { color:var(--text); }
.hx-tab.on { color:#fff; border-color:transparent; background:linear-gradient(135deg,#f06a73,#b91c1c); }
.hx-tab b { font-size:.7rem; min-width:20px; text-align:center; padding:1px 6px; border-radius:999px; background:rgba(171,161,162,.2); }
.hx-tab b.hot { background:#f43f5e; color:#fff; }

.hx-shell { flex:1; min-height:0; display:grid; grid-template-columns:340px minmax(0,1fr); border:1px solid var(--line); border-radius:20px; overflow:hidden; background:var(--panel); box-shadow:0 20px 50px rgba(0,0,0,.45); }
#hx-list { overflow-y:auto; border-right:1px solid var(--line); }
.hx-item { display:flex; gap:11px; padding:13px 14px; border-bottom:1px solid var(--line); color:var(--text); border-left:3px solid transparent; }
.hx-item:hover { background:var(--soft); color:var(--text); }
.hx-item.on { background:linear-gradient(90deg,rgba(242,121,129,.2),rgba(242,121,129,.04)); border-left-color:var(--accent); }
.hx-item.urgent:not(.on) { border-left-color:#f43f5e; }
.hx-avatar { flex:none; width:40px; height:40px; border-radius:14px; display:grid; place-items:center; font-weight:700; color:#fff; background:linear-gradient(135deg,hsl(var(--h) 65% 52%),hsl(calc(var(--h) + 45) 65% 40%)); }
.hx-item-body { flex:1; min-width:0; display:flex; flex-direction:column; gap:2px; }
.hx-row { display:flex; justify-content:space-between; gap:8px; font-size:.84rem; }
.hx-row strong, .hx-preview { overflow:hidden; white-space:nowrap; text-overflow:ellipsis; }
.hx-row time { flex:none; color:var(--dim); font-size:.72rem; }
.hx-preview { color:var(--dim); font-size:.78rem; }
.hx-flags, .hx-tags { display:flex; flex-wrap:wrap; gap:5px; }
.hx em, .hx-order { font-style:normal; font-size:.66rem; font-weight:700; padding:2px 8px; border-radius:999px; background:rgba(171,161,162,.16); color:#d2cbcc; }
.hx em.red { background:rgba(244,63,94,.18); color:#fda4af; }
.hx em.amber { background:rgba(251,191,36,.16); color:#fcd34d; }
.hx em.green { background:rgba(52,211,153,.16); color:#6ee7b7; }
.hx-order { background:rgba(56,189,249,.16); color:#7dd3fc; }
.hx-pages { display:flex; justify-content:space-between; padding:12px 14px; font-size:.78rem; }
.hx-pages a { color:#a5b4fc; }

.hx-pane { display:flex; flex-direction:column; min-width:0; min-height:0; background:radial-gradient(circle at 15% 0%,rgba(242,121,129,.12),transparent 45%),radial-gradient(circle at 100% 100%,rgba(52,211,153,.07),transparent 40%),#191414; }
#hx-thread { flex:1; min-height:0; display:flex; flex-direction:column; }
#hx-thread > [data-part] { flex:1; min-height:0; display:flex; flex-direction:column; }
.hx-head { display:flex; align-items:center; gap:12px; padding:12px 18px; border-bottom:1px solid var(--line); background:rgba(30,24,24,.85); flex-wrap:wrap; }
.hx-who { display:flex; flex-direction:column; flex:1; min-width:130px; }
.hx-who a { color:var(--mint); font-size:.78rem; }
.hx-back { display:none; background:none; border:0; color:var(--text); font-size:1.2rem; padding:0; }
.hx-chat { flex:1; min-height:0; overflow-y:auto; padding:18px; display:flex; flex-direction:column; gap:10px; }
.hx-chat > * { flex:none; }
.hx-day { align-self:center; font-size:.68rem; color:var(--dim); background:var(--soft); border-radius:999px; padding:3px 12px; }
.hx-msg { max-width:min(78%,560px); padding:9px 13px; border-radius:16px; font-size:.85rem; }
.hx-msg p, .hx-brief p { margin:0; white-space:pre-wrap; word-break:break-word; }
.hx-msg small { display:block; font-size:.66rem; font-weight:700; opacity:.65; margin-bottom:2px; }
.hx-msg.customer { align-self:flex-start; background:#2f2727; border-bottom-left-radius:4px; }
.hx-msg.bot { align-self:flex-end; background:#123430; border:1px solid rgba(52,211,153,.18); border-bottom-right-radius:4px; }
.hx-msg.staff { align-self:flex-end; background:linear-gradient(135deg,#ed4e58,#b91c1c); color:#fff; border-bottom-right-radius:4px; }
.hx-msg.staff.waiting { background:transparent; border:1px dashed #fbbf24; }
.hx-msg.staff.replaced { background:transparent; border:1px solid var(--line); color:var(--dim); text-decoration:line-through; }
.hx-meta { display:block; text-align:right; font-size:.66rem; opacity:.8; margin-top:4px; }
.hx-msg.replaced .hx-meta, .hx-msg.replaced small { text-decoration:none; }
.hx-brief { align-self:center; width:min(100%,620px); border-radius:16px; padding:14px 16px; background:rgba(242,121,129,.09); border:1px solid rgba(242,121,129,.35); font-size:.84rem; }
.hx-brief-label { font-size:.66rem; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:#f7b1b5; }
.hx-brief h6 { margin:4px 0 6px; font-weight:700; color:#fff; word-break:break-word; }
.hx-brief dl { margin:10px 0 0; display:flex; flex-wrap:wrap; gap:6px; }
.hx-brief dl div { display:flex; gap:5px; background:rgba(18,14,14,.55); border-radius:8px; padding:3px 9px; font-size:.74rem; }
.hx-brief dt { color:var(--dim); font-weight:500; } .hx-brief dd { margin:0; word-break:break-word; }
.hx-done { align-self:center; text-align:center; font-size:.78rem; color:#6ee7b7; background:rgba(52,211,153,.1); border-radius:14px; padding:9px 16px; max-width:100%; }
.hx-done p { margin:5px 0 0; color:#d2cbcc; white-space:pre-wrap; word-break:break-word; }
.hx-empty { display:flex; flex-direction:column; align-items:center; gap:8px; padding:40px 18px; text-align:center; color:var(--dim); font-size:.84rem; }
.hx-empty i { font-size:2rem; color:#65595a; }
.hx-empty.big { flex:1; justify-content:center; } .hx-empty.big i { font-size:3rem; }

#hx-composer { border-top:1px solid var(--line); background:rgba(30,24,24,.9); padding:12px 16px; }
#hx-composer[hidden], #hx-confirm[hidden] { display:none !important; }
.hx-compose { display:flex; gap:10px; align-items:flex-end; }
.hx-compose textarea { flex:1; resize:none; min-height:44px; max-height:140px; }
.hx-btn { border:0; border-radius:12px; font-weight:700; font-size:.8rem; padding:11px 16px; color:#fff; white-space:nowrap; }
.hx-btn:disabled { opacity:.45; }
.hx-send { background:linear-gradient(135deg,#f06a73,#b91c1c); }
.hx-attend { background:rgba(52,211,153,.16); color:#6ee7b7; }
.hx-confirm { background:#059669; }
.hx-hint { font-size:.7rem; color:var(--dim); margin-top:6px; }
#hx-error { color:#fda4af; font-weight:700; }
#hx-confirm { display:flex; gap:10px; margin-top:10px; flex-wrap:wrap; }
#hx-confirm input { flex:1; min-width:180px; }

/* light theme */
html[data-theme="light"] .hx { --line:rgba(140,62,67,.13); --panel:#fff; --soft:#f9f6f6; --text:#2b2324; --dim:#7d7474; }
html[data-theme="light"] .hx-shell { box-shadow:0 16px 36px -26px rgba(130,40,46,.45); }
html[data-theme="light"] .hx-pane { background:radial-gradient(circle at 15% 0%,rgba(242,121,129,.10),transparent 45%),#fdfbfb; }
html[data-theme="light"] .hx-head, html[data-theme="light"] #hx-composer { background:#fff; }
html[data-theme="light"] .hx-msg.customer { background:#fff; border:1px solid var(--line); }
html[data-theme="light"] .hx-msg.bot { background:#e7f8f1; }
html[data-theme="light"] .hx-msg.staff { color:#fff; }
html[data-theme="light"] .hx-msg.staff.waiting { color:var(--text); }
html[data-theme="light"] .hx-msg.staff.replaced { color:var(--dim); }
html[data-theme="light"] .hx-brief h6 { color:var(--text); }
html[data-theme="light"] .hx-brief-label { color:#e0454f; }
html[data-theme="light"] .hx-brief dl div { background:#fff; }
html[data-theme="light"] .hx em { background:rgba(140,62,67,.09); color:#635859; }
html[data-theme="light"] .hx em.red { background:#ffe4e9; color:#be123c; }
html[data-theme="light"] .hx em.amber { background:#fef3c7; color:#92400e; }
html[data-theme="light"] .hx em.green, html[data-theme="light"] .hx-attend, html[data-theme="light"] .hx-done { background:#dcfce7; color:#047857; }
html[data-theme="light"] .hx-done p { color:#484041; }
html[data-theme="light"] .hx-order { background:#e0f2fe; color:#0369a1; }
html[data-theme="light"] .hx-who a { color:#047857; }
html[data-theme="light"] #hx-error { color:#be123c; }

@media (max-width:860px) {
    .hx-shell { grid-template-columns:minmax(0,1fr); }
    #hx-list { border-right:0; }
    .hx-pane, .hx.show-thread #hx-list { display:none; }
    .hx.show-thread .hx-pane { display:flex; }
    .hx-back { display:block; }
    .hx-msg { max-width:90%; }

    /* The list: one compact line for the filters, one swipeable line for the tabs. */
    .hx { height:calc(100vh - 6.5rem); height:calc(100dvh - 6.5rem); min-height:0; gap:8px; }
    .hx-top { display:grid; grid-template-columns:minmax(0,2fr) minmax(0,3fr); gap:8px; }
    .hx-top > div { grid-column:1 / -1; }
    .hx-title { font-size:1.05rem; }
    .hx:not(.hx-stale) #hx-status { display:none; }
    #hx-bot, #hx-search { width:100%; min-width:0; margin:0; }
    .hx input, .hx textarea, .hx select { font-size:16px; padding:7px 10px; }   /* 16px stops phones zooming in */
    .hx-tabs { flex-wrap:nowrap; overflow-x:auto; flex:none; scrollbar-width:none; }
    .hx-tabs::-webkit-scrollbar { display:none; }
    .hx-tab { flex:none; padding:6px 11px; font-size:.78rem; }

    /* A conversation takes the whole screen; the back arrow returns to the list. */
    .hx.show-thread { position:fixed; inset:0; z-index:1042; height:100vh; height:100dvh; gap:0; background:var(--panel); }
    .hx.show-thread .hx-top, .hx.show-thread .hx-tabs { display:none; }
    .hx.show-thread .hx-shell { border:0; border-radius:0; box-shadow:none; }
    body:has(.hx.show-thread) .nav-toggle { display:none !important; }
    .hx-head { padding:8px 10px; gap:8px; }
    .hx-head .hx-avatar { width:34px; height:34px; border-radius:11px; }
    .hx-back { padding:4px 6px; }
    .hx-head .hx-tags { flex-basis:100%; flex-wrap:nowrap; overflow-x:auto; scrollbar-width:none; }
    .hx-head .hx-tags > * { flex:none; }
    .hx-chat { padding:12px 10px; }

    /* Reply box and two round buttons on one line */
    #hx-composer { padding:8px 10px calc(8px + env(safe-area-inset-bottom)); }
    .hx-compose { gap:8px; }
    .hx-compose textarea { min-width:0; min-height:42px; max-height:110px; }
    .hx-compose .hx-btn { flex:none; width:44px; height:42px; padding:0; font-size:0; }
    .hx-compose .hx-btn i { font-size:1.15rem; }
    #hx-hint { display:none; }
    #hx-confirm:not([hidden]) ~ .hx-hint #hx-hint { display:inline; }
}
</style>
@endpush

@section('content')
<div class="hx" id="hx">
    <div class="hx-top">
        <div>
            <h4 class="hx-title"><span class="hx-dot"></span> Handovers</h4>
            <span id="hx-status">Live. Refreshes every 10 seconds.</span>
        </div>
        <select id="hx-bot" aria-label="Filter by agent">
            <option value="all">All agents</option>
            <option value="mine" @selected($bot === 'mine')>My agents only</option>
            @foreach ($bots as $key => $label)
                <option value="{{ $key }}" @selected($bot === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <input id="hx-search" type="search" placeholder="Search number, name, order or words" value="{{ $search }}">
    </div>

    <nav class="hx-tabs" id="hx-tabs"></nav>

    <div class="hx-shell">
        <div id="hx-list"></div>
        <section class="hx-pane">
            <div id="hx-thread"></div>
            @can('handover.edit')
                <form id="hx-composer" hidden>
                    <div class="hx-compose">
                        <textarea id="hx-reply" rows="1" maxlength="4000" placeholder="Write a reply…"></textarea>
                        <button type="submit" class="hx-btn hx-send" aria-label="Send"><i class="bi bi-send-fill"></i> Send</button>
                        <button type="button" class="hx-btn hx-attend" id="hx-attend" aria-label="Mark attended"><i class="bi bi-check2"></i> Mark attended</button>
                    </div>
                    <div id="hx-confirm" hidden>
                        <input id="hx-note" maxlength="5000" placeholder="Private staff note (optional)">
                        <button type="button" class="hx-btn hx-confirm" id="hx-confirm-btn">Confirm attended</button>
                    </div>
                    <div class="hx-hint"><span id="hx-hint"></span> <span id="hx-error"></span></div>
                </form>
            @endcan
        </section>
    </div>

    <div id="hx-initial" hidden>@include('admin.handovers.parts')</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const root = document.getElementById('hx');
    const $ = id => document.getElementById(id);
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const url = new URL(window.location.href);
    const form = $('hx-composer'), reply = $('hx-reply'), note = $('hx-note');
    const drafts = {};          // unsent text, kept per handover
    let current = null;         // the thread on screen: what the composer acts on
    let request = 0, timer = null, knownOpen = null, busy = false;

    if (url.searchParams.get('id')) root.classList.add('show-thread');

    function paint(container) {
        const part = name => container.querySelector('[data-part="' + name + '"]');
        const tabs = part('tabs'), list = part('list'), thread = part('thread');

        $('hx-tabs').innerHTML = tabs.innerHTML;
        const listTop = $('hx-list').scrollTop;
        $('hx-list').innerHTML = list.innerHTML;
        $('hx-list').scrollTop = listTop;

        const chat = $('hx-thread').querySelector('.hx-chat');
        const same = current && current.id === thread.dataset.id;
        const stick = !same || !chat || chat.scrollHeight - chat.scrollTop - chat.clientHeight < 60;
        const top = chat ? chat.scrollTop : 0;
        $('hx-thread').replaceChildren(thread);
        const next = thread.querySelector('.hx-chat');
        if (next) next.scrollTop = stick ? next.scrollHeight : top;

        setCurrent(thread.dataset);
        if (next && stick) next.scrollTop = next.scrollHeight;   // the reply box has taken its room by now

        const total = Number(tabs.dataset.openTotal || 0);
        document.title = (knownOpen !== null && total > knownOpen ? '🔔 ' : '') + (total ? '(' + total + ') ' : '') + 'Handovers — Admin';
        knownOpen = total;
    }

    function setCurrent(data) {
        const changed = !current || current.id !== data.id;
        current = { id: data.id, status: data.status, pending: data.pending === '1', replyUrl: data.replyUrl, attendUrl: data.attendUrl };
        // Pin what is on screen, so a new urgent arrival cannot swap the thread while someone types.
        if (current.id) url.searchParams.set('id', current.id); else url.searchParams.delete('id');
        history.replaceState(null, '', url);
        if (!form) return;
        form.hidden = !current.id;
        if (changed) {
            reply.value = drafts[current.id]?.reply || '';
            note.value = drafts[current.id]?.note || '';
            $('hx-confirm').hidden = true;
            $('hx-error').textContent = '';
        }
        $('hx-attend').hidden = current.status === 'attended';
        if (current.status === 'attended') $('hx-confirm').hidden = true;
        $('hx-hint').textContent = current.pending
            ? 'A reply is still waiting for the bot. Sending again replaces it.'
            : 'The bot sends the customer exactly what you write. Ctrl+Enter sends.';
        enable(!busy);
    }

    function enable(on) { form?.querySelectorAll('button').forEach(b => b.disabled = !on); }

    async function refresh() {
        const mine = ++request;
        const target = new URL(url);
        target.searchParams.set('partial', '1');
        try {
            const res = await fetch(target, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
            // A signed-out session answers with the login page: never paint that into the inbox.
            if (!res.ok || !res.headers.get('X-Handovers')) throw new Error();
            const box = document.createElement('div');
            box.innerHTML = await res.text();
            if (mine !== request) return;
            paint(box);
            $('hx-status').textContent = 'Live. Last updated ' + new Date().toLocaleTimeString() + '.';
            root.classList.remove('hx-stale');
        } catch (e) {
            if (mine !== request) return;
            $('hx-status').textContent = 'Not updating. Reload the page and sign in again if asked.';
            root.classList.add('hx-stale');
        }
    }

    function go(changes) {
        for (const [key, value] of Object.entries(changes)) {
            value ? url.searchParams.set(key, value) : url.searchParams.delete(key);
        }
        history.replaceState(null, '', url);
        enable(false);          // nothing can be sent until the chosen thread is on screen
        refresh();
    }

    root.addEventListener('click', e => {
        const tab = e.target.closest('[data-tab]'), item = e.target.closest('.hx-item'), page = e.target.closest('[data-page]');
        if (tab) { e.preventDefault(); root.classList.remove('show-thread'); go({ tab: tab.dataset.tab, id: null, page: null }); }
        else if (item) { e.preventDefault(); root.classList.add('show-thread'); go({ id: item.dataset.id }); }
        else if (page) { e.preventDefault(); go({ page: page.dataset.page, id: null }); }
        else if (e.target.closest('[data-back]')) root.classList.remove('show-thread');
    });

    $('hx-bot').addEventListener('change', () => go({ bot: $('hx-bot').value, id: null, page: null }));
    $('hx-search').addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => go({ q: $('hx-search').value.trim(), id: null, page: null }), 400);
    });

    async function post(target, body) {
        const id = current.id;
        busy = true; enable(false);
        $('hx-error').textContent = '';
        try {
            const res = await fetch(target, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify(body),
            });
            if (!res.ok) throw new Error(res.status === 409 ? (await res.json()).message : 'It was not saved. Reload the page and try again.');
            delete drafts[id];
            if (current.id === id) { reply.value = ''; note.value = ''; $('hx-confirm').hidden = true; }
            return true;
        } catch (error) {
            $('hx-error').textContent = error.message;
            return false;
        } finally {
            busy = false; enable(true);
            refresh();
        }
    }

    if (form) {
        const keep = () => drafts[current.id] = { reply: reply.value, note: note.value };
        reply.addEventListener('input', keep);
        note.addEventListener('input', keep);
        reply.addEventListener('keydown', e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); form.requestSubmit(); } });
        note.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
        form.addEventListener('submit', e => {
            e.preventDefault();
            if (!busy && reply.value.trim()) post(current.replyUrl, { reply: reply.value });
        });
        $('hx-attend').addEventListener('click', () => {
            $('hx-confirm').hidden = !$('hx-confirm').hidden;
            if (!$('hx-confirm').hidden) {
                $('hx-hint').textContent = reply.value.trim() ? 'The reply in the box will be sent too.' : 'This moves it to Attended.';
                note.focus();
            }
        });
        $('hx-confirm-btn').addEventListener('click', async () => {
            // Attending closes this one, so move on to the next in the list.
            if (await post(current.attendUrl, { reply: reply.value, note: note.value })) {
                root.classList.remove('show-thread');
                go({ id: null });
            }
        });
    }

    paint($('hx-initial'));
    $('hx-initial').remove();
    setInterval(() => { if (!busy) refresh(); }, 10000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
</script>
@endpush
