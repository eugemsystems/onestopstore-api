<!DOCTYPE html>
<html lang="en" data-theme="dark" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Choose a new password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #090b14; color: #e8ebf7; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .box { max-width: 440px; width: 100%; background: #121626; border: 1px solid rgba(148,163,204,.25); border-radius: 20px; padding: 32px; }
    </style>
</head>
<body>
<div class="box">
    <h1 class="h4">Choose a new password</h1>
    <p>You must choose your own password before you can go on. Use at least 10 characters. Three or four words that do not belong together are good, and easy to remember.</p>
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('admin.new-password.save') }}">
        @csrf
        <label class="form-label" for="p1">New password</label>
        <input id="p1" type="password" name="password" class="form-control mb-3" autocomplete="new-password" minlength="10" maxlength="72" required autofocus>
        <label class="form-label" for="p2">The same password again</label>
        <input id="p2" type="password" name="password_confirmation" class="form-control mb-4" autocomplete="new-password" minlength="10" maxlength="72" required>
        <button class="btn btn-primary w-100">Save and continue</button>
    </form>
    <form method="POST" action="{{ route('admin.logout') }}" class="text-center mt-3">
        @csrf
        <button class="btn btn-link btn-sm">Sign out</button>
    </form>
</div>
</body>
</html>
