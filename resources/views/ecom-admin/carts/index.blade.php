@extends('ecom-admin.layouts.app')

@section('title', 'Live carts')

@section('content')
    <p class="ea-intro">Customers who have products in their store cart right now and have not checked out yet. Prices are what the store shows that customer (their price level and promotions).</p>

    <div class="ea-tabs" role="tablist">
        @foreach (['customers' => 'Customers', 'guests' => 'Guests', 'all' => 'All'] as $key => $label)
            <a role="tab" href="{{ route('ecom.admin.carts', array_filter(['who' => $key === 'customers' ? null : $key, 'age' => $filters['age'] !== 'all' ? $filters['age'] : null, 'q' => $filters['q'] ?: null])) }}" @class(['ea-tab', 'is-on' => $filters['who'] === $key])>{{ $label }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('ecom.admin.carts') }}" class="ea-toolbar">
        @if ($filters['who'] !== 'customers')<input type="hidden" name="who" value="{{ $filters['who'] }}">@endif
        <label class="ea-search">
            @include('ecom-admin.partials.icon', ['name' => 'search'])
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Customer name, number or email" class="ea-input" aria-label="Search carts">
        </label>
        <select name="age" class="ea-input ea-select" aria-label="Last activity" onchange="this.form.submit()">
            <option value="all" @selected($filters['age'] === 'all')>Any activity</option>
            <option value="today" @selected($filters['age'] === 'today')>Active today</option>
            <option value="stale" @selected($filters['age'] === 'stale')>Idle 24h+ (abandoned)</option>
        </select>
        <button class="ea-btn ea-btn-dark" type="submit">Search</button>
    </form>

    @if ($carts->isEmpty())
        <div class="ea-card ea-empty-card">
            @include('ecom-admin.partials.icon', ['name' => 'cart'])
            <h3>No open carts</h3>
            <p class="ea-muted">When a customer adds products to the cart, they show here until they check out.</p>
        </div>
    @else
        <div class="ea-cards">
            @foreach ($carts as $cart)
                @php $name = $cart->customer?->displayName() ?? 'Guest visitor'; $idle = $cart->last_touch && $cart->last_touch->lt(now()->subDay()); @endphp
                <article class="ea-card ea-cart-card ea-reveal" data-href="{{ route('ecom.admin.carts.show', $cart->id) }}" style="--d: {{ min($loop->index, 8) * 0.04 }}s">
                    <header class="ea-person">
                        <span class="ea-avatar">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
                        <div>
                            <strong>{{ $name }}</strong>
                            <small>{{ $cart->customer ? '#'.$cart->customer->customer_id : 'Not logged in' }} · {{ optional($cart->last_touch)->diffForHumans() }}</small>
                        </div>
                        <span @class(['ea-pill', 'ea-pill-gold' => $idle, 'ea-pill-green' => ! $idle])>{{ $idle ? 'Idle' : 'Active' }}</span>
                    </header>
                    <div class="ea-thumbs">
                        @foreach ($cart->est_lines->take(5) as $l)
                            <img src="{{ $l->product->image_url }}" alt="{{ $l->product->name }}" title="{{ $l->product->name }} × {{ rtrim(rtrim(number_format($l->quantity, 2), '0'), '.') }}" loading="lazy">
                        @endforeach
                        @if ($cart->est_lines->count() > 5)<span class="ea-thumb-more">+{{ $cart->est_lines->count() - 5 }}</span>@endif
                    </div>
                    <footer class="ea-cart-foot">
                        <span><small>Products</small><b>{{ $cart->est_lines->count() }}</b></span>
                        <span><small>Units</small><b>{{ rtrim(rtrim(number_format($cart->est_qty, 2), '0'), '.') }}</b></span>
                        <span><small>Cart value</small><b>${{ number_format($cart->est_total, 2) }}</b></span>
                        <a href="{{ route('ecom.admin.carts.show', $cart->id) }}" class="ea-btn ea-btn-ghost ea-btn-sm">View</a>
                    </footer>
                </article>
            @endforeach
        </div>
        @include('ecom-admin.partials.pagination', ['paginator' => $carts])
    @endif
@endsection
