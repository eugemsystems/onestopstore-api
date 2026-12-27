<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Authorize connector - {{ config('app.name') }}</title>
    <meta name="robots" content="noindex, nofollow">
    <style>
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background:#f4f5f7; margin:0; display:flex; min-height:100vh; align-items:center; justify-content:center; padding:16px; }
        .card { background:#fff; max-width:440px; width:100%; border-radius:12px; box-shadow:0 2px 12px rgba(0,0,0,.1); padding:28px; }
        h1 { font-size:20px; margin:0 0 8px; text-align:center; }
        p { color:#555; font-size:14px; line-height:1.5; }
        .box { background:#f4f5f7; border-radius:8px; padding:10px 14px; font-size:14px; margin:14px 0; word-break:break-all; }
        .warn { background:#fff4e5; color:#8a4b00; border-radius:8px; padding:10px 14px; font-size:13px; margin:14px 0; }
        .err { background:#fdecea; color:#a1262b; border-radius:8px; padding:10px 14px; font-size:14px; margin:14px 0; }
        .row { display:flex; gap:10px; margin-top:18px; }
        .row form { flex:1; }
        button { width:100%; padding:11px; font-size:15px; border-radius:8px; border:1px solid #ccc; background:#fff; cursor:pointer; }
        button.primary { background:#1f2937; color:#fff; border-color:#1f2937; }
    </style>
</head>
<body>
<div class="card">
    <h1>Authorize {{ $client->name }}</h1>
    <p style="text-align:center">This app wants access to your store orders and products through the One Stop Store MCP connector.</p>

    <div class="box">Signed in as <strong>{{ $user->email }}</strong></div>

    @if (! $user->hasRole('admin'))
        <div class="err">Only admin users can use this connector. Sign out and sign in with an admin account.</div>
        <div class="row">
            <form method="POST" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->id }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit">Cancel</button>
            </form>
        </div>
    @else
        <div class="warn">It will be able to read every order, including customer names, emails, phone numbers and addresses. It can also <strong>create and change products</strong> (prices, stock, on/off status, categories and details). It cannot change orders or delete anything. You can revoke it any time by deleting the connector in Claude.</div>
        @php($redirectUri = request()->query('redirect_uri'))
        @if ($redirectUri)
            <p style="font-size:12px; word-break:break-all">You will be sent back to: {{ $redirectUri }}</p>
        @endif
        <div class="row">
            <form method="POST" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->id }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit">Cancel</button>
            </form>
            <form method="POST" action="{{ route('passport.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->id }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="primary">Authorize</button>
            </form>
        </div>
    @endif
</div>
</body>
</html>
