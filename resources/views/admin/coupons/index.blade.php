@extends('admin.layout')

@section('title', 'Coupons')

@section('content')
@php
    $today = now()->toDateString();
    $stateOf = function ($c) use ($today) {
        if (!$c->status) return ['Inactive', 'secondary'];
        if ($c->is_expired) {
            $end = $c->end_date ? substr((string) $c->end_date, 0, 10) : null;
            $start = $c->start_date ? substr((string) $c->start_date, 0, 10) : null;
            if ($end && $end < $today) return ['Expired', 'danger'];
            if ($start && $start > $today) return ['Scheduled', 'info'];
        }
        if (!$c->is_unlimited && (int) $c->usage_per_coupon <= 0) return ['Used up', 'warning'];
        return ['Active', 'success'];
    };
@endphp
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="mb-0"><i class="bi bi-ticket-perforated"></i> Coupons</h2>
            <p class="text-muted mb-0">Discount codes customers can apply at checkout</p>
        </div>
        @can('coupon.create')
        <a href="{{ route('admin.coupons.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New Coupon</a>
        @endcan
    </div>

    @if(!$couponFeatureEnabled)
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-1"></i>
            The coupon feature is switched <strong>off</strong> in Settings (Activation), so customers cannot use any coupon at checkout until it is enabled.
        </div>
    @endif

    <div class="row mb-4 g-3">
        <div class="col-6 col-md-3"><div class="card"><div class="card-body"><p class="text-muted mb-1">Total coupons</p><h3 class="mb-0">{{ number_format($stats['total']) }}</h3></div></div></div>
        <div class="col-6 col-md-3"><div class="card"><div class="card-body"><p class="text-muted mb-1">Active now</p><h3 class="mb-0 text-success">{{ number_format($stats['active']) }}</h3></div></div></div>
        <div class="col-6 col-md-3"><div class="card"><div class="card-body"><p class="text-muted mb-1">Expired</p><h3 class="mb-0 text-danger">{{ number_format($stats['expired']) }}</h3></div></div></div>
        <div class="col-6 col-md-3"><div class="card"><div class="card-body"><p class="text-muted mb-1">Times used</p><h3 class="mb-0">{{ number_format($stats['used']) }}</h3></div></div></div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.coupons.index') }}" class="row g-2">
                <div class="col-md-5">
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by code or title…">
                </div>
                <div class="col-md-3">
                    <select name="state" class="form-select">
                        <option value="">All coupons</option>
                        @foreach(['active' => 'Active now', 'scheduled' => 'Scheduled', 'expired' => 'Expired', 'inactive' => 'Inactive'] as $v => $label)
                            <option value="{{ $v }}" {{ request('state') === $v ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2"><button class="btn btn-outline-primary w-100"><i class="bi bi-search me-1"></i>Filter</button></div>
                @if(request()->hasAny(['search','state']))
                    <div class="col-md-2"><a href="{{ route('admin.coupons.index') }}" class="btn btn-outline-secondary w-100">Clear</a></div>
                @endif
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Code</th>
                        <th>Discount</th>
                        <th>Min. spend</th>
                        <th>Valid</th>
                        <th>Uses</th>
                        <th>Applies to</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($coupons as $c)
                    @php [$stateLabel, $stateColor] = $stateOf($c); @endphp
                    <tr>
                        <td>
                            <strong class="font-monospace">{{ $c->code }}</strong>
                            @if($c->title)<div class="small text-muted">{{ \Illuminate\Support\Str::limit($c->title, 40) }}</div>@endif
                        </td>
                        <td>
                            @if($c->type === 'percentage')
                                <strong>{{ rtrim(rtrim(number_format($c->amount, 2), '0'), '.') }}%</strong> off
                            @else
                                <strong>${{ number_format($c->amount, 2) }}</strong> off
                            @endif
                            @if($c->max_discount)
                                <div class="small text-muted">up to ${{ number_format($c->max_discount, 2) }}</div>
                            @endif
                        </td>
                        <td>{{ $c->min_spend > 0 ? '$' . number_format($c->min_spend) : '—' }}</td>
                        <td class="small">
                            @if($c->is_expired && ($c->start_date || $c->end_date))
                                {{ $c->start_date ? \Illuminate\Support\Carbon::parse($c->start_date)->format('d M Y') : 'Any time' }}
                                →
                                {{ $c->end_date ? \Illuminate\Support\Carbon::parse($c->end_date)->format('d M Y') : 'No end' }}
                            @else
                                No expiry
                            @endif
                        </td>
                        <td class="small">
                            {{ number_format((int) $c->used) }} used
                            <div class="text-muted">
                                {{ $c->is_unlimited ? 'Unlimited' : number_format((int) $c->usage_per_coupon) . ' left' }}
                                @if($c->usage_per_customer) · {{ $c->usage_per_customer }}/customer @endif
                            </div>
                        </td>
                        <td class="small">
                            @if($c->is_apply_all)
                                All products
                                @if($c->exclude_products_count)<div class="text-muted">except {{ $c->exclude_products_count }}</div>@endif
                            @else
                                {{ $c->products_count }} product{{ $c->products_count == 1 ? '' : 's' }}
                            @endif
                        </td>
                        <td><span class="badge bg-{{ $stateColor }}">{{ $stateLabel }}</span></td>
                        <td class="text-end text-nowrap">
                            @can('coupon.edit')
                            <a href="{{ route('admin.coupons.edit', $c->id) }}" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                            <form method="POST" action="{{ route('admin.coupons.toggle', $c->id) }}" class="d-inline">
                                @csrf
                                <button class="btn btn-sm btn-outline-{{ $c->status ? 'warning' : 'success' }}" title="{{ $c->status ? 'Deactivate' : 'Activate' }}">
                                    <i class="bi bi-{{ $c->status ? 'pause-circle' : 'play-circle' }}"></i>
                                </button>
                            </form>
                            @endcan
                            @can('coupon.destroy')
                            <form method="POST" action="{{ route('admin.coupons.destroy', $c->id) }}" class="d-inline" onsubmit="return confirm('Delete coupon {{ $c->code }}? Orders that already used it are not affected.');">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                            </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-5">No coupons yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($coupons->hasPages())
            <div class="card-footer">{{ $coupons->links() }}</div>
        @endif
    </div>
</div>
@endsection
