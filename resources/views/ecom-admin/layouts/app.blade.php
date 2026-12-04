@php
    $adminUser = auth('web')->user();
    $shopInfo = \App\Support\Store\StoreContext::shopInfo();
    $cidNav = (int) ($adminUser?->company_id ?? 0);
    $badge = function (callable $count) {
        try { return (int) $count(); } catch (\Throwable $e) { return 0; }
    };
    $badges = [
        'orders' => $badge(fn () => \Illuminate\Support\Facades\DB::table('ecom_order_meta')->where('company_id', $cidNav)->where('ecom_status', 'placed')->count()),
        'applications' => $badge(fn () => \App\Models\Customer::query()->where('company_id', $cidNav)->where('web_status', 'pending')->count()),
        'messages' => $badge(fn () => \App\Models\EcomContactMessage::query()->where('company_id', $cidNav)->whereNull('read_at')->count()),
    ];
    $isApps = request()->routeIs('ecom.admin.customers') && request()->query('status') === 'pending';
    $navGroups = [
        'Sales' => [
            ['href' => route('ecom.admin.dashboard'), 'on' => request()->routeIs('ecom.admin.dashboard'), 'label' => 'Dashboard', 'icon' => 'grid'],
            ['href' => route('ecom.admin.orders'), 'on' => request()->routeIs('ecom.admin.orders*'), 'label' => 'Orders', 'icon' => 'bag', 'badge' => $badges['orders']],
            ['href' => route('ecom.admin.carts'), 'on' => request()->routeIs('ecom.admin.carts*'), 'label' => 'Live carts', 'icon' => 'cart'],
            ['href' => route('ecom.admin.reports'), 'on' => request()->routeIs('ecom.admin.reports*'), 'label' => 'Reports', 'icon' => 'chart'],
        ],
        'Customers' => [
            ['href' => route('ecom.admin.customers'), 'on' => request()->routeIs('ecom.admin.customers*') && ! $isApps, 'label' => 'Customers', 'icon' => 'users'],
            ['href' => route('ecom.admin.customers', ['status' => 'pending']), 'on' => $isApps, 'label' => 'Applications', 'icon' => 'idcard', 'badge' => $badges['applications']],
            ['href' => route('ecom.admin.messages'), 'on' => request()->routeIs('ecom.admin.messages*'), 'label' => 'Messages', 'icon' => 'mail', 'badge' => $badges['messages']],
        ],
        'Catalog' => [
            ['href' => route('ecom.admin.products'), 'on' => request()->routeIs('ecom.admin.products*'), 'label' => 'Products', 'icon' => 'box'],
            ['href' => route('ecom.admin.promotions'), 'on' => request()->routeIs('ecom.admin.promotions*'), 'label' => 'Promotions', 'icon' => 'tag'],
        ],
        'Store' => [
            ['href' => route('ecom.admin.settings'), 'on' => request()->routeIs('ecom.admin.settings*'), 'label' => 'Settings', 'icon' => 'settings'],
        ],
    ];
    $flatNav = collect($navGroups)->flatten(1)->keyBy('label');
    $bottomNav = $flatNav->only(['Dashboard', 'Orders', 'Products', 'Customers'])->all();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0a1a33">
    <title>@yield('title', 'Dashboard') · Store Admin — {{ $shopInfo['name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/ecom-admin.css') }}?v={{ @filemtime(public_path('css/ecom-admin.css')) ?: 1 }}">
    <script>try{if(localStorage.getItem('ea_side_min')==='1'){document.documentElement.classList.add('ea-min')}}catch(e){}</script>
</head>
<body class="ea">
<div class="ea-shell">
    {{-- Sidebar (desktop) / drawer (mobile) --}}
    <aside class="ea-side" id="eaSide" aria-label="Store admin menu">
        <div class="ea-brand">
            <span class="ea-logo">{{ $shopInfo['initial'] }}</span>
            <span class="ea-brand-text">
                <strong>{{ $shopInfo['logo_line1_title'] ?: $shopInfo['name'] }}</strong>
                <small>Store Admin</small>
            </span>
        </div>
        <nav class="ea-nav">
            @foreach ($navGroups as $cap => $items)
                <p class="ea-nav-cap">{{ $cap }}</p>
                @foreach ($items as $n)
                    <a href="{{ $n['href'] }}" @class(['ea-nav-a', 'is-on' => $n['on']]) data-tip="{{ $n['label'] }}">
                        @include('ecom-admin.partials.icon', ['name' => $n['icon']])
                        <span>{{ $n['label'] }}</span>
                        @if (! empty($n['badge']))<b class="ea-nav-badge" aria-label="{{ $n['badge'] }} new">{{ $n['badge'] > 99 ? '99+' : $n['badge'] }}</b>@endif
                    </a>
                @endforeach
            @endforeach
            @if (Route::has('ecommerce.home'))
                <a href="{{ route('ecommerce.home') }}" target="_blank" rel="noopener" class="ea-nav-a" data-tip="Open store">
                    @include('ecom-admin.partials.icon', ['name' => 'store'])
                    <span>Open store</span>
                </a>
            @endif
        </nav>
        <div class="ea-side-foot">
            <div class="ea-me">
                <span class="ea-avatar">{{ mb_strtoupper(mb_substr((string) ($adminUser?->name ?: 'A'), 0, 1)) }}</span>
                <span class="ea-me-text"><strong>{{ $adminUser?->name }}</strong><small>{{ $adminUser?->email }}</small></span>
            </div>
            <form method="POST" action="{{ route('ecom.admin.logout') }}">
                @csrf
                <button type="submit" class="ea-nav-a ea-logout" data-tip="Sign out">
                    @include('ecom-admin.partials.icon', ['name' => 'logout'])
                    <span>Sign out</span>
                </button>
            </form>
        </div>
    </aside>
    <div class="ea-scrim" id="eaScrim" hidden></div>

    <div class="ea-main">
        <header class="ea-top">
            <button type="button" class="ea-iconbtn ea-burger" id="eaBurger" aria-label="Open menu" aria-controls="eaSide" aria-expanded="false">
                @include('ecom-admin.partials.icon', ['name' => 'menu'])
            </button>
            <button type="button" class="ea-iconbtn ea-collapse" id="eaCollapse" aria-label="Collapse menu">
                @include('ecom-admin.partials.icon', ['name' => 'menu'])
            </button>
            <div class="ea-top-title">
                <span class="ea-crumb">Store Admin</span>
                <h1>@yield('title', 'Dashboard')</h1>
            </div>
            <div class="ea-top-actions">
                @yield('actions')
            </div>
        </header>

        <main class="ea-content">
            @if (session('status'))
                <div class="ea-flash ea-flash-ok" role="status" data-flash>{{ session('status') }}<button type="button" aria-label="Close" data-flash-x>&times;</button></div>
            @endif
            @if (session('error'))
                <div class="ea-flash ea-flash-err" role="alert" data-flash>{{ session('error') }}<button type="button" aria-label="Close" data-flash-x>&times;</button></div>
            @endif
            @if ($errors->any())
                <div class="ea-flash ea-flash-err" role="alert" data-flash>{{ $errors->first() }}<button type="button" aria-label="Close" data-flash-x>&times;</button></div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

{{-- Mobile bottom navigation --}}
<nav class="ea-bottom" aria-label="Quick menu">
    @foreach ($bottomNav as $n)
        <a href="{{ $n['href'] }}" @class(['is-on' => $n['on']])>
            @include('ecom-admin.partials.icon', ['name' => $n['icon']])
            <span>{{ $n['label'] }}</span>
            @if (! empty($n['badge']))<b class="ea-nav-badge">{{ $n['badge'] > 99 ? '99+' : $n['badge'] }}</b>@endif
        </a>
    @endforeach
    @php $moreBadge = $badges['applications'] + $badges['messages']; @endphp
    <button type="button" id="eaMore" @class(['is-on' => ! collect($bottomNav)->contains('on', true)]) aria-controls="eaSide">
        @include('ecom-admin.partials.icon', ['name' => 'more'])
        <span>More</span>
        @if ($moreBadge > 0)<b class="ea-nav-badge">{{ $moreBadge > 99 ? '99+' : $moreBadge }}</b>@endif
    </button>
</nav>

<script>
(function () {
    var html = document.documentElement, side = document.getElementById('eaSide'), scrim = document.getElementById('eaScrim'), burger = document.getElementById('eaBurger');
    function setOpen(open) {
        html.classList.toggle('ea-open', open);
        scrim.hidden = !open;
        burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    burger.addEventListener('click', function () { setOpen(!html.classList.contains('ea-open')); });
    var more = document.getElementById('eaMore');
    if (more) more.addEventListener('click', function () { setOpen(true); });
    scrim.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
    document.getElementById('eaCollapse').addEventListener('click', function () {
        var min = html.classList.toggle('ea-min');
        try { localStorage.setItem('ea_side_min', min ? '1' : '0'); } catch (e) {}
    });
    document.querySelectorAll('[data-flash-x]').forEach(function (b) {
        b.addEventListener('click', function () { b.closest('[data-flash]').remove(); });
    });
    // Rows that link somewhere (tables + cards)
    document.querySelectorAll('[data-href]').forEach(function (row) {
        row.addEventListener('click', function (e) {
            if (e.target.closest('a,button,input,select,textarea,label,form')) return;
            window.location = row.getAttribute('data-href');
        });
    });
    // Confirm buttons
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) { if (!window.confirm(el.getAttribute('data-confirm'))) { e.preventDefault(); } });
    });
    // Count-up numbers
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll('[data-count]').forEach(function (el) {
        var end = parseFloat(el.getAttribute('data-count')) || 0, money = el.hasAttribute('data-money');
        var fmt = function (v) { return money ? '$' + v.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : Math.round(v).toLocaleString('en-US'); };
        if (reduce || end === 0) { el.textContent = fmt(end); return; }
        var t0 = null, dur = 900;
        function step(ts) { if (!t0) t0 = ts; var p = Math.min(1, (ts - t0) / dur); el.textContent = fmt(end * (1 - Math.pow(1 - p, 3))); if (p < 1) requestAnimationFrame(step); }
        requestAnimationFrame(step);
    });
})();
</script>
@stack('scripts')
</body>
</html>
