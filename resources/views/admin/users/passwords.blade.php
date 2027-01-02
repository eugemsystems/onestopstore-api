@extends('admin.layout')

@section('title', 'Reset team passwords')

@section('content')
<div class="container-fluid py-4" style="max-width: 900px;">
    <h2 class="mb-1"><i class="bi bi-key-fill"></i> Reset team passwords</h2>
    <p class="text-muted">Cancels the passwords of the people you choose and signs them out everywhere. Each person gets a temporary password and must choose a new one at the next login. Customers are not changed.</p>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @if($list !== null)
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="alert alert-warning">Print or copy this now. It is shown <strong>only once</strong>. Give each person only their own line.</div>
                <table class="table">
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Temporary password</th></tr></thead>
                    <tbody>
                    @foreach($list as $row)
                        <tr><td>{{ $row['name'] }}</td><td>{{ $row['email'] }}</td><td>{{ $row['role'] }}</td>
                            <td>@if($row['password'])<code>{{ $row['password'] }}</code>@else That is you. You choose a new one on the next page.@endif</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('admin.users.passwords.reset') }}" class="card border-0 shadow-sm mb-4" onsubmit="return confirm('Cancel these passwords now? Those people are signed out at once.');">
            @csrf
            <div class="card-body">
                @foreach($groups as $key => $group)
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="group" id="g-{{ $key }}" value="{{ $key }}" required>
                        <label class="form-check-label" for="g-{{ $key }}">{{ $group['name'] }} ({{ $group['count'] }})</label>
                    </div>
                @endforeach
                <div class="form-check my-3">
                    <input class="form-check-input" type="checkbox" name="phone_codes" id="phone-codes" value="1">
                    <label class="form-check-label" for="phone-codes">Also make them set up their phone code again. Use this if someone else may have set one up.</label>
                </div>
                <label class="form-label" for="code">{{ config('two_factor.required', true) ? 'Your own 6-digit code' : 'Your own password' }}</label>
                <input id="code" name="code" type="{{ config('two_factor.required', true) ? 'text' : 'password' }}" class="form-control mb-3" style="max-width: 220px;" autocomplete="one-time-code" required>
                <button class="btn btn-danger">Cancel their passwords</button>
            </div>
        </form>
    @endif

    <h5>Still have to choose a new password ({{ count($waiting) }})</h5>
    <p class="text-muted">{{ count($waiting) ? $waiting->implode(', ') : 'Nobody.' }}</p>
</div>
@endsection
