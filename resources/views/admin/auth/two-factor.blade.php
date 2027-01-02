<!DOCTYPE html>
<html lang="en" data-theme="dark" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Two-step login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #090b14; color: #e8ebf7; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .box { max-width: 440px; width: 100%; background: #121626; border: 1px solid rgba(148,163,204,.25); border-radius: 20px; padding: 32px; }
        .qr { background: #fff; border-radius: 12px; padding: 10px; display: inline-block; line-height: 0; }
        .code { font-size: 1.6rem; letter-spacing: .3em; text-align: center; }
        .codes { font-family: monospace; font-size: 1.1rem; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    </style>
</head>
<body>
<div class="box">
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @if($mode === 'saved')
        <h1 class="h4">Save your recovery codes</h1>
        <p>Two-step login is on. If you lose your phone, each of these codes lets you in <strong>once</strong>. Write them down or print them now. They will not be shown again.</p>
        <div class="codes mb-4">@foreach($codes as $c)<span>{{ $c }}</span>@endforeach</div>
        <a class="btn btn-primary w-100" href="{{ $next }}">I saved them, continue</a>
    @else
        @if($mode === 'setup')
            <h1 class="h4">Set up two-step login</h1>
            <ol class="ps-3">
                <li>Install <strong>Google Authenticator</strong> or <strong>Microsoft Authenticator</strong> on your phone.</li>
                <li>In the app, tap <strong>+</strong> and scan this picture.</li>
                <li>Type the 6-digit code that the app shows.</li>
            </ol>
            <div class="text-center mb-2"><span class="qr">{!! $qr !!}</span></div>
            <p class="small text-center">Cannot scan? Type this key in the app:<br><code>{{ $secret }}</code></p>
        @else
            <h1 class="h4">Enter your code</h1>
            <p>Open your authenticator app and type the 6-digit code for this site. Lost your phone? Type one of your recovery codes.</p>
        @endif
        <form method="POST" action="{{ route('admin.two-factor.submit') }}">
            @csrf
            <input name="code" class="form-control code mb-3" autocomplete="one-time-code" maxlength="11" required autofocus aria-label="Code">
            <button class="btn btn-primary w-100">Continue</button>
        </form>
        <form method="POST" action="{{ route('admin.logout') }}" class="text-center mt-3">
            @csrf
            <button class="btn btn-link btn-sm">Sign out</button>
        </form>
    @endif
</div>
</body>
</html>
