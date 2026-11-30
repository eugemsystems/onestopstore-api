@extends('admin.layout')

@php $isEdit = $coupon->exists; @endphp

@section('title', $isEdit ? 'Edit Coupon' : 'New Coupon')

@section('content')
<div class="container-fluid" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-0"><i class="bi bi-ticket-perforated"></i> {{ $isEdit ? 'Edit coupon ' . $coupon->code : 'New coupon' }}</h2>
            <p class="text-muted mb-0">All amounts are in USD (the store's base currency).</p>
        </div>
        <a href="{{ route('admin.coupons.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $isEdit ? route('admin.coupons.update', $coupon->id) : route('admin.coupons.store') }}">
        @csrf
        @if($isEdit) @method('PUT') @endif

        @php
            $v = fn ($key, $default = null) => old($key, $coupon->{$key} ?? $default);
            $type = $v('type', 'percentage');
            $applyTo = old('apply_to', $coupon->is_apply_all || !$isEdit ? 'all' : 'specific');
            $unlimited = old('is_unlimited', $isEdit ? $coupon->is_unlimited : 1);
            $selectedProducts = old('product_ids') !== null
                ? \App\Models\Product::whereIn('id', (array) old('product_ids'))->get(['id', 'name', 'sku'])
                : $products;
            $selectedExcluded = old('exclude_product_ids') !== null
                ? \App\Models\Product::whereIn('id', (array) old('exclude_product_ids'))->get(['id', 'name', 'sku'])
                : $excluded;
        @endphp

        <div class="card mb-4">
            <div class="card-header"><strong>Coupon</strong></div>
            <div class="card-body row g-3">
                <div class="col-md-5">
                    <label class="form-label">Code <span class="text-danger">*</span></label>
                    <input type="text" name="code" id="couponCode" class="form-control font-monospace text-uppercase" maxlength="50"
                           value="{{ $v('code') }}" placeholder="e.g. COMIC" required>
                    <div class="form-text">What customers type at checkout. Not case sensitive.</div>
                </div>
                <div class="col-md-7">
                    <label class="form-label">Title <span class="text-muted">(internal)</span></label>
                    <input type="text" name="title" class="form-control" maxlength="255" value="{{ $v('title') }}" placeholder="e.g. Comic week promotion">
                </div>
                <div class="col-12">
                    <label class="form-label">Description <span class="text-muted">(optional)</span></label>
                    <textarea name="description" class="form-control" rows="2">{{ $v('description') }}</textarea>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><strong>Discount</strong></div>
            <div class="card-body row g-3">
                <div class="col-md-3">
                    <label class="form-label">Type <span class="text-danger">*</span></label>
                    <select name="type" id="couponType" class="form-select">
                        <option value="percentage" {{ $type === 'percentage' ? 'selected' : '' }}>Percentage (%)</option>
                        <option value="fixed" {{ $type === 'fixed' ? 'selected' : '' }}>Fixed amount ($)</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label"><span id="amountLabel">Percent off</span> <span class="text-danger">*</span></label>
                    <input type="number" name="amount" id="couponAmount" class="form-control" step="0.01" min="0.01"
                           value="{{ $v('amount') !== null ? (float) $v('amount') : '' }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Maximum discount ($)</label>
                    <input type="number" name="max_discount" id="couponMax" class="form-control" step="0.01" min="0"
                           value="{{ $v('max_discount') ? (float) $v('max_discount') : '' }}" placeholder="No limit">
                    <div class="form-text">The most this coupon can take off <em>one order</em>, however big the cart.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Minimum spend ($)</label>
                    <input type="number" name="min_spend" class="form-control" step="1" min="0" value="{{ (int) $v('min_spend', 0) }}">
                    <div class="form-text">Order total needed to use it. 0 = none.</div>
                </div>
                <div class="col-12">
                    <div class="alert alert-light border mb-0" id="couponPreview"></div>
                    <div class="form-text" id="fixedNote" style="display:none;">
                        A fixed amount is taken off <strong>each eligible product line</strong> in the cart. Use "Maximum discount" to limit the total.
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><strong>Duration</strong></div>
            <div class="card-body row g-3">
                <div class="col-md-4">
                    <label class="form-label">Starts</label>
                    <input type="date" name="start_date" class="form-control" value="{{ $v('start_date') ? substr((string) $v('start_date'), 0, 10) : '' }}">
                    <div class="form-text">Leave empty to start immediately.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Ends</label>
                    <input type="date" name="end_date" class="form-control" value="{{ $v('end_date') ? substr((string) $v('end_date'), 0, 10) : '' }}">
                    <div class="form-text">Last day it can be used (inclusive). Empty = never expires.</div>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="status" value="1" id="couponStatus" {{ old('status', $isEdit ? $coupon->status : 1) ? 'checked' : '' }}>
                        <label class="form-check-label" for="couponStatus">Active</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><strong>Usage limits</strong></div>
            <div class="card-body row g-3">
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="is_unlimited" value="1" id="couponUnlimited" {{ $unlimited ? 'checked' : '' }}>
                        <label class="form-check-label" for="couponUnlimited">Unlimited total uses</label>
                    </div>
                </div>
                <div class="col-md-4" id="usesWrap">
                    <label class="form-label">{{ $isEdit ? 'Uses remaining' : 'Total uses allowed' }}</label>
                    <input type="number" name="usage_per_coupon" class="form-control" min="0" step="1" value="{{ (int) $v('usage_per_coupon', 0) ?: '' }}">
                    <div class="form-text">Across all customers.@if($isEdit) Used so far: {{ (int) $coupon->used }}.@endif</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Uses per customer</label>
                    <input type="number" name="usage_per_customer" class="form-control" min="0" step="1" value="{{ (int) $v('usage_per_customer', 0) ?: '' }}" placeholder="No limit">
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><strong>Applies to</strong></div>
            <div class="card-body">
                <div class="mb-3">
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="apply_to" id="applyAll" value="all" {{ $applyTo === 'all' ? 'checked' : '' }}>
                        <label class="form-check-label" for="applyAll">All products</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="apply_to" id="applySpecific" value="specific" {{ $applyTo === 'specific' ? 'checked' : '' }}>
                        <label class="form-check-label" for="applySpecific">Only specific products</label>
                    </div>
                </div>

                <div id="includeBox" style="display:none;">
                    <label class="form-label">Products this coupon works on</label>
                    <input type="text" class="form-control product-search" data-target="includeChips" data-field="product_ids[]" placeholder="Search by name or SKU…" autocomplete="off">
                    <div class="list-group position-absolute shadow-sm product-results" style="z-index:20;display:none;"></div>
                    <div id="includeChips" class="d-flex flex-wrap gap-2 mt-2">
                        @foreach($selectedProducts as $p)
                            <span class="badge text-bg-primary d-flex align-items-center gap-1 chip">{{ \Illuminate\Support\Str::limit($p->name, 40) }}
                                <input type="hidden" name="product_ids[]" value="{{ $p->id }}">
                                <button type="button" class="btn-close btn-close-white btn-sm chip-x" aria-label="Remove"></button></span>
                        @endforeach
                    </div>
                </div>

                <div id="excludeBox">
                    <label class="form-label">Products to exclude <span class="text-muted">(optional)</span></label>
                    <input type="text" class="form-control product-search" data-target="excludeChips" data-field="exclude_product_ids[]" placeholder="Search by name or SKU…" autocomplete="off">
                    <div class="list-group position-absolute shadow-sm product-results" style="z-index:20;display:none;"></div>
                    <div id="excludeChips" class="d-flex flex-wrap gap-2 mt-2">
                        @foreach($selectedExcluded as $p)
                            <span class="badge text-bg-secondary d-flex align-items-center gap-1 chip">{{ \Illuminate\Support\Str::limit($p->name, 40) }}
                                <input type="hidden" name="exclude_product_ids[]" value="{{ $p->id }}">
                                <button type="button" class="btn-close btn-close-white btn-sm chip-x" aria-label="Remove"></button></span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 mb-5">
            <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>{{ $isEdit ? 'Save changes' : 'Create coupon' }}</button>
            <a href="{{ route('admin.coupons.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const type = $('couponType'), amount = $('couponAmount'), max = $('couponMax'), code = $('couponCode');

    function money(n) { return '$' + Number(n).toLocaleString(undefined, {minimumFractionDigits: 0, maximumFractionDigits: 2}); }

    function refresh() {
        const pct = type.value === 'percentage';
        $('amountLabel').textContent = pct ? 'Percent off' : 'Amount off ($)';
        amount.max = pct ? 100 : '';
        $('fixedNote').style.display = pct ? 'none' : 'block';

        const a = parseFloat(amount.value), m = parseFloat(max.value);
        const c = (code.value || 'CODE').toUpperCase();
        let text = '<strong>' + c + '</strong>: ';
        if (!a) { text += 'enter the discount to see a preview.'; }
        else {
            text += pct ? (a + '% off') : (money(a) + ' off');
            if (m > 0) {
                text += ', <strong>never more than ' + money(m) + '</strong> in total';
                if (pct) text += ' (the cap is reached on orders of ' + money(m * 100 / a) + ' or more)';
            } else { text += ', no maximum'; }
        }
        $('couponPreview').innerHTML = text;
    }
    [type, amount, max, code].forEach(el => el.addEventListener('input', refresh));
    type.addEventListener('change', refresh);
    code.addEventListener('input', () => { code.value = code.value.toUpperCase().replace(/[^A-Z0-9_\-]/g, ''); });
    refresh();

    // total-uses field only matters when uses are limited
    const unl = $('couponUnlimited');
    function uses() { $('usesWrap').style.opacity = unl.checked ? .4 : 1; $('usesWrap').querySelector('input').disabled = unl.checked; }
    unl.addEventListener('change', uses); uses();

    // include / exclude boxes
    function applyTo() {
        const specific = $('applySpecific').checked;
        $('includeBox').style.display = specific ? 'block' : 'none';
        $('excludeBox').style.display = specific ? 'none' : 'block';
    }
    document.querySelectorAll('input[name=apply_to]').forEach(r => r.addEventListener('change', applyTo));
    applyTo();

    // product search -> chips
    const url = @json(route('admin.coupons.search-products'));
    document.querySelectorAll('.product-search').forEach(input => {
        const results = input.nextElementSibling; let timer;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            const q = input.value.trim();
            if (q.length < 2) { results.style.display = 'none'; return; }
            timer = setTimeout(() => {
                fetch(url + '?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}})
                    .then(r => r.json()).then(list => {
                        results.innerHTML = '';
                        list.forEach(p => {
                            const b = document.createElement('button');
                            b.type = 'button'; b.className = 'list-group-item list-group-item-action small';
                            b.textContent = p.name + (p.sku ? '  (' + p.sku + ')' : '');
                            b.addEventListener('click', () => addChip(input, p));
                            results.appendChild(b);
                        });
                        if (!list.length) results.innerHTML = '<div class="list-group-item small text-muted">No products found</div>';
                        results.style.display = 'block';
                    });
            }, 250);
        });
    });
    function addChip(input, p) {
        const box = $(input.dataset.target), field = input.dataset.field;
        if (!box.querySelector('input[value="' + p.id + '"]')) {
            const chip = document.createElement('span');
            chip.className = 'badge d-flex align-items-center gap-1 chip text-bg-' + (field.startsWith('exclude') ? 'secondary' : 'primary');
            chip.appendChild(document.createTextNode(p.name.length > 40 ? p.name.slice(0, 40) + '…' : p.name));
            const h = document.createElement('input'); h.type = 'hidden'; h.name = field; h.value = p.id; chip.appendChild(h);
            const x = document.createElement('button'); x.type = 'button'; x.className = 'btn-close btn-close-white btn-sm chip-x'; chip.appendChild(x);
            box.appendChild(chip);
        }
        input.value = ''; input.nextElementSibling.style.display = 'none';
    }
    document.addEventListener('click', (e) => {
        if (e.target.classList.contains('chip-x')) e.target.closest('.chip').remove();
        else if (!e.target.classList.contains('product-search')) document.querySelectorAll('.product-results').forEach(r => r.style.display = 'none');
    });
})();
</script>
@endpush
