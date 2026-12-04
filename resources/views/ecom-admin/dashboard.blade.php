@extends('ecom-admin.layouts.app')

@section('title', 'Dashboard')

@section('actions')
    <a href="{{ route('ecom.admin.reports') }}" class="ea-btn ea-btn-ghost ea-hide-sm">@include('ecom-admin.partials.icon', ['name' => 'chart']) Reports</a>
    <a href="{{ route('ecom.admin.orders', ['status' => 'placed']) }}" class="ea-btn ea-btn-red">@include('ecom-admin.partials.icon', ['name' => 'bag']) New orders <b class="ea-count">{{ $kpi['new_orders'] }}</b></a>
@endsection

@section('content')
    <section class="ea-hero ea-reveal">
        <div>
            <p class="ea-eyebrow ea-eyebrow-light">{{ now()->format('l, F j') }}</p>
            <h2 class="ea-serif">Hello {{ \Illuminate\Support\Str::of(auth('web')->user()->name)->before(' ') }}, here is your store today.</h2>
            <p class="ea-hero-sub">{{ $kpi['today_orders'] }} online {{ \Illuminate\Support\Str::plural('order', $kpi['today_orders']) }} today · {{ $kpi['carts'] }} customers have items in their cart right now.</p>
        </div>
        <div class="ea-hero-big">
            <small>Sales today</small>
            <strong data-count="{{ $kpi['today'] }}" data-money>${{ number_format($kpi['today'], 2) }}</strong>
        </div>
    </section>

    <section class="ea-kpis">
        <a href="{{ route('ecom.admin.reports', ['range' => 'month']) }}" class="ea-kpi ea-reveal" style="--d:.05s">
            <span class="ea-kpi-ic ea-tone-red">@include('ecom-admin.partials.icon', ['name' => 'chart'])</span>
            <small>This month</small>
            <strong data-count="{{ $kpi['month'] }}" data-money>${{ number_format($kpi['month'], 2) }}</strong>
            <em>{{ number_format($kpi['month_orders']) }} orders</em>
        </a>
        <a href="{{ route('ecom.admin.orders', ['status' => 'open']) }}" class="ea-kpi ea-reveal" style="--d:.1s">
            <span class="ea-kpi-ic ea-tone-gold">@include('ecom-admin.partials.icon', ['name' => 'bag'])</span>
            <small>Open orders</small>
            <strong data-count="{{ $kpi['open_orders'] }}">{{ number_format($kpi['open_orders']) }}</strong>
            <em>{{ $kpi['new_orders'] }} new, not yet confirmed</em>
        </a>
        <a href="{{ route('ecom.admin.carts') }}" class="ea-kpi ea-reveal" style="--d:.15s">
            <span class="ea-kpi-ic ea-tone-navy">@include('ecom-admin.partials.icon', ['name' => 'cart'])</span>
            <small>Live carts</small>
            <strong data-count="{{ $kpi['carts'] }}">{{ number_format($kpi['carts']) }}</strong>
            <em>{{ rtrim(rtrim(number_format($kpi['cart_qty'], 2), '0'), '.') }} units waiting</em>
        </a>
        <a href="{{ route('ecom.admin.customers', ['status' => 'pending']) }}" class="ea-kpi ea-reveal" style="--d:.2s">
            <span class="ea-kpi-ic ea-tone-green">@include('ecom-admin.partials.icon', ['name' => 'users'])</span>
            <small>Online customers</small>
            <strong data-count="{{ $kpi['customers'] }}">{{ number_format($kpi['customers']) }}</strong>
            <em>{{ $kpi['pending_apps'] }} waiting for approval</em>
        </a>
    </section>

    <div class="ea-grid-2">
        <section class="ea-card ea-reveal">
            <header class="ea-card-head">
                <div><h3>Sales, last 14 days</h3><p class="ea-muted">${{ number_format($kpi['last30'], 2) }} in the last 30 days · {{ number_format($kpi['last30_orders']) }} orders</p></div>
                <a class="ea-link" href="{{ route('ecom.admin.reports') }}">Full report →</a>
            </header>
            @include('ecom-admin.partials.bars', ['series' => $chart])
        </section>

        <section class="ea-card ea-reveal">
            <header class="ea-card-head">
                <div><h3>Top products</h3><p class="ea-muted">Last 30 days, online</p></div>
            </header>
            @forelse ($topProducts as $i => $p)
                <div class="ea-rank">
                    <span class="ea-rank-n">{{ $i + 1 }}</span>
                    <span class="ea-rank-t"><strong>{{ $p->description ?: $p->item_code }}</strong><small>{{ $p->item_code }} · {{ rtrim(rtrim(number_format((float) $p->qty, 2), '0'), '.') }} sold</small></span>
                    <span class="ea-rank-v">${{ number_format((float) $p->amount, 2) }}</span>
                </div>
            @empty
                <p class="ea-empty">No online sales yet.</p>
            @endforelse
        </section>
    </div>

    <div class="ea-grid-2 ea-grid-wide">
        <section class="ea-card ea-reveal">
            <header class="ea-card-head">
                <div><h3>Latest orders</h3></div>
                <a class="ea-link" href="{{ route('ecom.admin.orders') }}">All orders →</a>
            </header>
            <div class="ea-list">
                @forelse ($recentOrders as $o)
                    <a class="ea-list-row" href="{{ route('ecom.admin.orders.show', $o->id) }}">
                        <span class="ea-list-main">
                            <strong>#{{ $o->order_number }}</strong>
                            <small>{{ $o->customer?->displayName() ?? $o->ship_to_name ?? 'Customer' }} · {{ optional($o->created_at)->diffForHumans() }}</small>
                        </span>
                        @include('ecom-admin.partials.order-status', ['status' => $o->ecom_status])
                        <span class="ea-list-amt">${{ number_format((float) $o->total, 2) }}</span>
                    </a>
                @empty
                    <p class="ea-empty">No online orders yet.</p>
                @endforelse
            </div>
        </section>

        <section class="ea-card ea-reveal">
            <header class="ea-card-head">
                <div><h3>Shopping now</h3><p class="ea-muted">Carts with items, latest first</p></div>
                <a class="ea-link" href="{{ route('ecom.admin.carts') }}">All carts →</a>
            </header>
            <div class="ea-list">
                @forelse ($activeCarts as $c)
                    <a class="ea-list-row" href="{{ route('ecom.admin.carts.show', $c->id) }}">
                        <span class="ea-avatar ea-avatar-sm">{{ mb_strtoupper(mb_substr($c->customer?->displayName() ?? 'G', 0, 1)) }}</span>
                        <span class="ea-list-main">
                            <strong>{{ $c->customer?->displayName() ?? 'Guest' }}</strong>
                            <small>{{ $c->items_count }} {{ \Illuminate\Support\Str::plural('product', $c->items_count) }} · {{ rtrim(rtrim(number_format((float) $c->qty_sum, 2), '0'), '.') }} units · {{ optional($c->updated_at)->diffForHumans() }}</small>
                        </span>
                        <span class="ea-chev">@include('ecom-admin.partials.icon', ['name' => 'arrow'])</span>
                    </a>
                @empty
                    <p class="ea-empty">No open carts right now.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
