@extends('ecom-admin.layouts.app')

@section('title', $promo->exists ? 'Edit promotion' : 'New promotion')

@section('actions')
    <a href="{{ route('ecom.admin.promotions') }}" class="ea-btn ea-btn-ghost">@include('ecom-admin.partials.icon', ['name' => 'back']) <span class="ea-hide-sm">Promotions</span></a>
@endsection

@section('content')
    @php
        $v = fn (string $key, $default = null) => old($key, $promo->{$key} ?? $default);
        $err = fn (string $key) => $errors->first($key);
        $target = $v('target', 'category');
        $dtype = $v('discount_type', 'percent');
        $dval = old('discount_value', $promo->exists && $promo->discount_type !== 'none' ? rtrim(rtrim(number_format((float) $promo->discount_value, 2, '.', ''), '0'), '.') : '');
        $active = old('_sent') ? (bool) old('is_active') : (bool) $promo->is_active;
    @endphp

    <form method="POST" action="{{ $promo->exists ? route('ecom.admin.promotions.update', $promo->id) : route('ecom.admin.promotions.store') }}" class="ea-grid-side" id="eaPromo" novalidate>
        @csrf
        <input type="hidden" name="_sent" value="1">

        <div class="ea-stack">
            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Promotion</h3></header>
                <div class="ea-fgrid">
                    <label class="ea-field ea-span-2"><span>Title <i class="ea-req">*</i></span>
                        <input type="text" name="title" value="{{ $v('title') }}" maxlength="120" required class="ea-input @if ($err('title')) is-bad @endif" placeholder="e.g. Summer vape deals">
                        @if ($err('title'))<em class="ea-ferr">{{ $err('title') }}</em>@endif
                    </label>
                    <label class="ea-field ea-span-2"><span>Subtitle</span>
                        <input type="text" name="subtitle" value="{{ $v('subtitle') }}" maxlength="191" class="ea-input" placeholder="Short line under the title (optional)">
                    </label>
                    <label class="ea-field"><span>Tag <small class="ea-muted">(when no discount, e.g. NEW)</small></span>
                        <input type="text" name="tag" value="{{ $v('tag') }}" maxlength="20" class="ea-input" style="text-transform: uppercase" placeholder="Optional">
                    </label>
                    <label class="ea-field"><span>Order <small class="ea-muted">(lower shows first)</small></span>
                        <input type="number" name="sort_order" value="{{ $v('sort_order', 0) }}" min="0" max="9999" class="ea-input">
                    </label>
                </div>
            </section>

            <section class="ea-card ea-reveal" style="--d:.05s">
                <header class="ea-card-head"><h3>Which products</h3></header>
                <div class="ea-seg ea-seg-radio" role="radiogroup">
                    @foreach (\App\Models\EcomPromotion::TARGETS as $key => $label)
                        <label><input type="radio" name="target" value="{{ $key }}" @checked($target === $key)><span>{{ $label }}</span></label>
                    @endforeach
                </div>

                <div class="ea-target" data-target="category" @if ($target !== 'category') hidden @endif>
                    <label class="ea-field"><span>Category</span>
                        <select name="category_id" class="ea-input ea-select @if ($err('category_id')) is-bad @endif">
                            <option value="">Choose a category</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" @selected((int) $v('category_id') === (int) $c->id)>{{ \App\Support\Store\StoreCatalog::displayName((string) $c->name) }}</option>
                            @endforeach
                        </select>
                        @if ($err('category_id'))<em class="ea-ferr">{{ $err('category_id') }}</em>@endif
                    </label>
                </div>

                <div class="ea-target" data-target="brand" @if ($target !== 'brand') hidden @endif>
                    <label class="ea-field"><span>Brand</span>
                        <select name="brand" class="ea-input ea-select @if ($err('brand')) is-bad @endif">
                            <option value="">Choose a brand</option>
                            @foreach ($brands as $b)
                                <option value="{{ $b->id }}" @selected($v('brand') === $b->id)>{{ $b->name }} ({{ $b->products_count }})</option>
                            @endforeach
                            @if ($v('brand') && ! $brands->firstWhere('id', $v('brand')))
                                <option value="{{ $v('brand') }}" selected>{{ $v('brand') }}</option>
                            @endif
                        </select>
                        @if ($err('brand'))<em class="ea-ferr">{{ $err('brand') }}</em>@endif
                    </label>
                </div>

                <div class="ea-target" data-target="items" @if ($target !== 'items') hidden @endif>
                    <label class="ea-search ea-picker-search">
                        @include('ecom-admin.partials.icon', ['name' => 'search'])
                        <input type="search" id="eaPickQ" class="ea-input" placeholder="Search products to add (name, code, brand, UPC)" autocomplete="off" aria-label="Search products">
                    </label>
                    <div class="ea-picker-results" id="eaPickRes" hidden></div>
                    @if ($err('item_ids'))<em class="ea-ferr">{{ $err('item_ids') }}</em>@endif
                    <ul class="ea-picked" id="eaPicked">
                        @foreach ($selectedItems as $it)
                            <li data-id="{{ $it->id }}">
                                <input type="hidden" name="item_ids[]" value="{{ $it->id }}">
                                <span class="ea-cell-2"><strong>{{ $it->description ?: $it->item_code }}</strong><small>{{ $it->item_code }} · ${{ number_format((float) $it->store_price, 2) }}</small></span>
                                <button type="button" class="ea-iconbtn ea-picked-x" aria-label="Remove">&times;</button>
                            </li>
                        @endforeach
                    </ul>
                    <p class="ea-muted ea-small" id="eaPickEmpty" @if ($selectedItems->isNotEmpty()) hidden @endif>No products added yet.</p>
                </div>
            </section>
        </div>

        <div class="ea-stack ea-sticky">
            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Discount</h3></header>
                <label class="ea-field"><span>Type</span>
                    <select name="discount_type" class="ea-input ea-select" id="eaDType">
                        @foreach (\App\Models\EcomPromotion::DISCOUNT_TYPES as $key => $label)
                            <option value="{{ $key }}" @selected($dtype === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="ea-field ea-mt" id="eaDValWrap" @if ($dtype === 'none') hidden @endif><span id="eaDValLabel">{{ $dtype === 'fixed' ? 'Amount off ($)' : 'Percent off (%)' }}</span>
                    <input type="number" name="discount_value" value="{{ $dval }}" min="0.01" step="0.01" class="ea-input @if ($err('discount_value')) is-bad @endif" inputmode="decimal">
                    @if ($err('discount_value'))<em class="ea-ferr">{{ $err('discount_value') }}</em>@endif
                </label>
            </section>

            <section class="ea-card ea-reveal" style="--d:.05s">
                <header class="ea-card-head"><h3>When</h3></header>
                <div class="ea-fgrid">
                    <label class="ea-field"><span>Starts</span><input type="date" name="starts_on" value="{{ old('starts_on', $promo->starts_on?->toDateString()) }}" class="ea-input"></label>
                    <label class="ea-field"><span>Ends</span><input type="date" name="ends_on" value="{{ old('ends_on', $promo->ends_on?->toDateString()) }}" class="ea-input @if ($err('ends_on')) is-bad @endif"></label>
                </div>
                @if ($err('ends_on'))<em class="ea-ferr">{{ $err('ends_on') }}</em>@endif
                <p class="ea-muted ea-small ea-mt">Leave empty to start now / never end.</p>
                <label class="ea-switch ea-mt"><input type="checkbox" name="is_active" value="1" @checked($active)><span class="ea-switch-ui"></span><span><b>Active</b><small>Off keeps it saved but hidden</small></span></label>
            </section>

            <div class="ea-savebar">
                <button type="submit" class="ea-btn ea-btn-dark ea-btn-block">@include('ecom-admin.partials.icon', ['name' => 'check']) {{ $promo->exists ? 'Save promotion' : 'Create promotion' }}</button>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('eaPromo');
    function showTarget() {
        var t = (form.querySelector('input[name=target]:checked') || {}).value;
        form.querySelectorAll('.ea-target').forEach(function (el) { el.hidden = el.getAttribute('data-target') !== t; });
    }
    form.querySelectorAll('input[name=target]').forEach(function (r) { r.addEventListener('change', showTarget); });

    var dType = document.getElementById('eaDType'), dWrap = document.getElementById('eaDValWrap'), dLabel = document.getElementById('eaDValLabel');
    dType.addEventListener('change', function () {
        dWrap.hidden = dType.value === 'none';
        dLabel.textContent = dType.value === 'fixed' ? 'Amount off ($)' : 'Percent off (%)';
    });

    var q = document.getElementById('eaPickQ'), res = document.getElementById('eaPickRes'), list = document.getElementById('eaPicked'), empty = document.getElementById('eaPickEmpty');
    var url = @json(route('ecom.admin.products.search')), timer = null, seq = 0;
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function picked() { return Array.prototype.map.call(list.querySelectorAll('li'), function (li) { return li.getAttribute('data-id'); }); }
    function syncEmpty() { empty.hidden = list.children.length > 0; }
    function add(p) {
        if (picked().indexOf(String(p.id)) !== -1) return;
        var li = document.createElement('li');
        li.setAttribute('data-id', p.id);
        li.innerHTML = '<input type="hidden" name="item_ids[]" value="' + p.id + '"><span class="ea-cell-2"><strong>' + esc(p.name) + '</strong><small>' + esc(p.code) + ' · $' + p.price.toFixed(2) + '</small></span><button type="button" class="ea-iconbtn ea-picked-x" aria-label="Remove">&times;</button>';
        list.appendChild(li); syncEmpty();
    }
    list.addEventListener('click', function (e) { var x = e.target.closest('.ea-picked-x'); if (x) { x.closest('li').remove(); syncEmpty(); } });
    function search() {
        var term = q.value.trim(), my = ++seq;
        if (term.length < 2) { res.hidden = true; res.innerHTML = ''; return; }
        fetch(url + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (rows) {
                if (my !== seq) return;
                var have = picked();
                rows = rows.filter(function (p) { return have.indexOf(String(p.id)) === -1; });
                res.innerHTML = rows.length ? rows.map(function (p, i) {
                    return '<button type="button" data-i="' + i + '"><span class="ea-cell-2"><strong>' + esc(p.name) + '</strong><small>' + esc(p.code) + '</small></span><b>$' + p.price.toFixed(2) + '</b></button>';
                }).join('') : '<p class="ea-muted ea-small">No matching products on the store.</p>';
                res.hidden = false;
                res.querySelectorAll('button').forEach(function (b) { b.addEventListener('click', function () { add(rows[+b.getAttribute('data-i')]); b.remove(); q.focus(); }); });
            })
            .catch(function () {});
    }
    q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 220); });
    q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var b = res.querySelector('button'); if (b) b.click(); } });
})();
</script>
@endpush
