@extends('ecom-admin.layouts.app')

@section('title', 'Products')

@section('actions')
    <a href="{{ route('ecom.admin.products.create') }}" class="ea-btn ea-btn-red">@include('ecom-admin.partials.icon', ['name' => 'plus']) <span>Add product</span></a>
@endsection

@section('content')
    <div class="ea-callout">
        @include('ecom-admin.partials.icon', ['name' => 'box'])
        <p><strong>Add and edit store products here.</strong> Use <b>Add product</b> for a new one, <b>Edit</b> to change name, price, photo or description, and the quick buttons to <b>show / hide</b>, <b>feature</b> or add a <b>badge</b>. Stock comes from inventory.</p>
    </div>

    <div class="ea-tabs" role="tablist">
        @foreach ($tabs as $key => $label)
            <a role="tab" href="{{ route('ecom.admin.products', array_filter(['tab' => $key === 'store' ? null : $key, 'q' => $filters['q'] ?: null, 'category' => $filters['category'] ?: null, 'stock' => $filters['stock'] !== 'all' ? $filters['stock'] : null])) }}" @class(['ea-tab', 'is-on' => $tab === $key])>
                {{ $label }} <b>{{ number_format($counts[$key] ?? 0) }}</b>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('ecom.admin.products') }}" class="ea-toolbar">
        @if ($tab !== 'store')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <label class="ea-search">
            @include('ecom-admin.partials.icon', ['name' => 'search'])
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Name, item code, brand, UPC" class="ea-input" aria-label="Search products">
        </label>
        <select name="category" class="ea-input ea-select" aria-label="Category" onchange="this.form.submit()">
            <option value="">All categories</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}" @selected($filters['category'] === (int) $cat->id)>{{ \App\Support\Store\StoreCatalog::displayName((string) $cat->name) }}</option>
            @endforeach
        </select>
        <select name="stock" class="ea-input ea-select" aria-label="Stock" onchange="this.form.submit()">
            <option value="all" @selected($filters['stock'] === 'all')>Any stock</option>
            <option value="in" @selected($filters['stock'] === 'in')>In stock</option>
            <option value="out" @selected($filters['stock'] === 'out')>Out of stock</option>
        </select>
        <button class="ea-btn ea-btn-dark" type="submit">Search</button>
    </form>

    @if ($items->isEmpty())
        <div class="ea-card ea-empty-card">
            @include('ecom-admin.partials.icon', ['name' => 'box'])
            <h3>No products here</h3>
            <p class="ea-muted">
                @if ($tab === 'featured') Mark products as featured from the "On the store" tab — they lead the home page "Featured" rail.
                @elseif ($tab === 'hidden') Products you hide from the store show here.
                @else Try another search or category, or <a class="ea-link" href="{{ route('ecom.admin.products.create') }}">add a product</a>. @endif
            </p>
        </div>
    @else
        <form method="POST" action="{{ route('ecom.admin.products.bulk') }}" id="eaBulk">
            @csrf
            <div class="ea-bulkbar" id="eaBulkBar" hidden>
                <span><b id="eaBulkN">0</b> selected</span>
                <button class="ea-btn ea-btn-sm ea-btn-gold" name="action" value="feature">@include('ecom-admin.partials.icon', ['name' => 'star']) Feature</button>
                <button class="ea-btn ea-btn-sm ea-btn-ghost" name="action" value="unfeature">Unfeature</button>
                <button class="ea-btn ea-btn-sm ea-btn-ghost" name="action" value="hide">@include('ecom-admin.partials.icon', ['name' => 'eyeoff']) Hide</button>
                <button class="ea-btn ea-btn-sm ea-btn-ghost" name="action" value="show">@include('ecom-admin.partials.icon', ['name' => 'eye']) Show</button>
                <button class="ea-btn ea-btn-sm ea-btn-ghost" name="action" value="clear_badge">Clear badge</button>
            </div>
        </form>

        <label class="ea-check ea-selectall"><input type="checkbox" id="eaAll"> <span>Select all on this page</span></label>

        <div class="ea-pgrid">
            @foreach ($items as $item)
                @php
                    $sellable = ! $item->is_inactive && $item->can_sell && (float) $item->store_price > 0;
                    $hidden = (bool) $item->eps_hidden;
                    $featured = (bool) $item->eps_featured;
                    $onStore = $sellable && ! $hidden;
                    $stock = (float) $item->quantity_in_stock - (float) $item->allocated_qty;
                    $reason = $item->is_inactive ? 'Inactive' : (! $item->can_sell ? 'Not for sale' : ((float) $item->store_price <= 0 ? 'No price in POS' : null));
                @endphp
                <article @class(['ea-pcard', 'ea-reveal', 'is-hidden' => ! $onStore, 'is-featured' => $featured]) style="--d: {{ min($loop->index, 12) * 0.03 }}s">
                    <label class="ea-pcard-check"><input type="checkbox" name="ids[]" value="{{ $item->id }}" form="eaBulk" class="ea-pick" aria-label="Select {{ $item->description }}"></label>
                    @if ($featured)<span class="ea-pcard-star" title="Featured">@include('ecom-admin.partials.icon', ['name' => 'star'])</span>@endif
                    <div class="ea-pcard-img">
                        <img src="{{ \App\Support\Store\StoreCatalog::imageUrl($item) }}" alt="" loading="lazy">
                        @if ($item->eps_badge)<span class="ea-pcard-badge">{{ $item->eps_badge }}</span>@endif
                    </div>
                    <div class="ea-pcard-body">
                        <small class="ea-muted">{{ $item->item_code }}{{ $item->category ? ' · '.\App\Support\Store\StoreCatalog::displayName((string) $item->category->name) : '' }}</small>
                        <h4 title="{{ $item->description }}">{{ $item->description ?: $item->item_code }}</h4>
                        <div class="ea-pcard-meta">
                            <b>${{ number_format((float) $item->store_price, 2) }}</b>
                            <span @class(['ea-stock', 'is-out' => $stock <= 0])>{{ $stock > 0 ? rtrim(rtrim(number_format($stock, 2), '0'), '.').' in stock' : 'Out of stock' }}</span>
                        </div>
                        <div class="ea-pcard-status">
                            @if ($reason)
                                <span class="ea-pill ea-pill-red" title="This product is not sellable">{{ $reason }}</span>
                            @elseif ($hidden)
                                <span class="ea-pill ea-pill-gold">Hidden from store</span>
                            @else
                                <span class="ea-pill ea-pill-green">On the store</span>
                            @endif
                        </div>
                    </div>
                    <div class="ea-pcard-actions">
                        @if ($sellable)
                            <form method="POST" action="{{ route('ecom.admin.products.update', $item->id) }}">
                                @csrf
                                <input type="hidden" name="is_hidden" value="{{ $hidden ? 0 : 1 }}">
                                <button class="ea-btn ea-btn-sm {{ $hidden ? 'ea-btn-green' : 'ea-btn-ghost' }}" type="submit">
                                    @include('ecom-admin.partials.icon', ['name' => $hidden ? 'eye' : 'eyeoff']) {{ $hidden ? 'Show' : 'Hide' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('ecom.admin.products.update', $item->id) }}">
                                @csrf
                                <input type="hidden" name="is_featured" value="{{ $featured ? 0 : 1 }}">
                                <button class="ea-btn ea-btn-sm {{ $featured ? 'ea-btn-gold' : 'ea-btn-ghost' }}" type="submit">
                                    @include('ecom-admin.partials.icon', ['name' => 'star']) {{ $featured ? 'Featured' : 'Feature' }}
                                </button>
                            </form>
                        @elseif ($hidden || $featured)
                            <form method="POST" action="{{ route('ecom.admin.products.update', $item->id) }}">
                                @csrf
                                <input type="hidden" name="is_hidden" value="0">
                                <input type="hidden" name="is_featured" value="0">
                                <button class="ea-btn ea-btn-sm ea-btn-ghost" type="submit">Reset store settings</button>
                            </form>
                        @endif
                        <a class="ea-btn ea-btn-sm ea-btn-ghost" href="{{ route('ecom.admin.products.edit', $item->id) }}">@include('ecom-admin.partials.icon', ['name' => 'edit']) Edit</a>
                    </div>
                    @if ($sellable)
                        <details class="ea-pcard-more">
                            <summary>Badge &amp; order</summary>
                            <form method="POST" action="{{ route('ecom.admin.products.update', $item->id) }}" class="ea-pcard-form">
                                @csrf
                                <label class="ea-field"><span>Badge <small class="ea-muted">(e.g. HOT, BEST DEAL)</small></span>
                                    <input type="text" name="badge" maxlength="30" value="{{ $item->eps_badge }}" class="ea-input" placeholder="No badge">
                                </label>
                                <label class="ea-field"><span>Featured order <small class="ea-muted">(lower shows first)</small></span>
                                    <input type="number" name="sort_order" min="-9999" max="9999" value="{{ (int) $item->eps_sort }}" class="ea-input">
                                </label>
                                <button class="ea-btn ea-btn-sm ea-btn-dark" type="submit">Save</button>
                            </form>
                        </details>
                    @endif
                </article>
            @endforeach
        </div>
        @include('ecom-admin.partials.pagination', ['paginator' => $items])
    @endif
@endsection

@push('scripts')
<script>
(function () {
    var picks = Array.prototype.slice.call(document.querySelectorAll('.ea-pick'));
    var bar = document.getElementById('eaBulkBar'), n = document.getElementById('eaBulkN'), all = document.getElementById('eaAll');
    if (!bar) return;
    function sync() {
        var c = picks.filter(function (p) { return p.checked; }).length;
        n.textContent = c; bar.hidden = c === 0;
        if (all) { all.checked = c > 0 && c === picks.length; all.indeterminate = c > 0 && c < picks.length; }
        picks.forEach(function (p) { p.closest('.ea-pcard').classList.toggle('is-picked', p.checked); });
    }
    picks.forEach(function (p) { p.addEventListener('change', sync); });
    if (all) all.addEventListener('change', function () { picks.forEach(function (p) { p.checked = all.checked; }); sync(); });
})();
</script>
@endpush
