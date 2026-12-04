<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, maximum-scale=1">
    <script>try{if(localStorage.getItem('gc_side_min')==='1')document.documentElement.classList.add('gc-min')}catch(e){}</script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a1a33">
    <meta name="apple-mobile-web-app-title" content="{{ $shop['name'] }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('pwa/customer-icon-192.png') }}">
    <title>@yield('title', $shop['name'].' | Wholesale Store')</title>
    <meta name="description" content="@yield('meta_description', $shop['tagline'])">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/store.css') }}?v={{ @filemtime(public_path('css/store.css')) ?: 1 }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: '#c8102e',
                        brandDark: '#a50d26',
                        navy: '#0a1a33',
                        navy2: '#13294b',
                        gold: '#c99a2e',
                        ink: '#0f1b2d',
                        slatebar: '#0e2240',
                        mist: '#f3f5f9',
                        line: '#e4e8ef'
                    },
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'system-ui', 'sans-serif'],
                        serif: ['Fraunces', 'Georgia', 'serif']
                    }
                }
            }
        }
    </script>
    <style>
        html { height: 100%; }
        body {
            font-family: "Plus Jakarta Sans", system-ui, sans-serif;
            background: #f6f5f1;
            color: #0f1b2d;
            min-height: 100%;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
        }
        body.gc-store > .gc-shell { flex: 1 0 auto; width: 100%; }
        .mega.is-active > .cat-link, .cat-link:hover { color: #fff !important; }
        .btn-brand { background: linear-gradient(180deg, #e0213f, #c8102e); color: #fff; font-weight: 700; border-radius: 12px; padding: .75rem 1.35rem; box-shadow: 0 8px 18px -8px rgba(200,16,46,.55); }
        .btn-brand:hover { background: #a50d26; }
        .input-w:focus { border-color: #c8102e; box-shadow: 0 0 0 3px rgba(200,16,46,.15); }
        .app-tab.active, .app-tab:active { color: #a50d26; }
        .app-chip.active { background: #eaf0f8; color: #a50d26; border-color: #c9d6ea; }
        .cat-nav-wrap { position: relative; overflow: visible; }
        .gc-nav { overflow: visible; }
        .gc-menubar {
            display: flex; align-items: stretch; justify-content: space-evenly;
            width: 100%; margin: 0; padding: 0; list-style: none;
            overflow: visible;
        }
        .gc-menubar > li { flex: 1 1 0; min-width: 0; position: relative; }
        .mega { position: relative; }
        .mega > a { position: relative; z-index: 2; }
        .cat-link.gc-nav-item {
            display: flex; align-items: center; justify-content: center; gap: 6px;
            min-height: 54px; padding: 8px 8px; color: rgba(255,255,255,.9);
            font-size: 13px; font-weight: 700; line-height: 1.15; text-align: left;
            white-space: pre-line;
        }
        .cat-link.gc-nav-item:hover, .mega:hover > .cat-link, .mega.is-active > .cat-link { background: rgba(255,255,255,.08); color: #fff !important; box-shadow: inset 0 -3px 0 #e8c46a; }
        .gc-nav-item .gc-nav-text { display: block; }
        .mega-panel {
            display: none;
            position: absolute;
            left: 0;
            right: auto;
            top: 100%;
            z-index: 120;
            min-width: 220px;
            width: max-content;
            max-width: 280px;
            background: #fff;
            color: #0f1b2d;
            border: 1px solid #e4e8ef;
            box-shadow: 0 16px 40px rgba(0,0,0,.16);
            border-radius: 0 0 14px 14px;
            padding: 8px 0;
        }
        .mega:hover > .mega-panel,
        .mega-panel.is-open { display: block; }
        .mega-panel a { display: block; padding: 8px 16px; font-size: 13px; color: #0f1b2d; }
        .mega-panel a:hover { background: #eaf0f8; color: #c8102e; }
        .brand-tile {
            display: flex; align-items: center; justify-content: center;
            min-height: 64px; border: 1px solid #ececec; border-radius: 8px;
            background: #fafafa; padding: 8px; text-align: center;
            transition: border-color .15s, box-shadow .15s;
        }
        .brand-tile:hover { border-color: #c8102e; box-shadow: 0 2px 10px rgba(200,16,46,.12); }
        .input-w {
            width: 100%; border: 1px solid #d6dbe4; border-radius: 10px; padding: .7rem .9rem; font-size: .875rem;
            background: #fff; outline: none;
        }
        .pc-qty-input::-webkit-outer-spin-button,
        .pc-qty-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        .pc-qty-input { -moz-appearance: textfield; }
        .product-card { transition: box-shadow .2s, transform .2s; }
        .product-card:hover { transform: translateY(-4px); box-shadow: 0 1px 2px rgba(10,26,51,.04), 0 18px 36px -14px rgba(10,26,51,.22); }
        .ecom-suggest {
            position: absolute; left: 0; right: 0; top: calc(100% + 6px); z-index: 80;
            background: #fff; border: 1px solid #e4e8ef; border-radius: 12px;
            box-shadow: 0 16px 40px rgba(0,0,0,.14); overflow: hidden; max-height: min(70vh, 420px);
            overflow-y: auto;
        }
        .ecom-suggest__item {
            display: flex; align-items: center; gap: 12px; padding: 10px 12px;
            text-decoration: none; color: inherit; border-bottom: 1px solid #eef1f5;
        }
        .ecom-suggest__item:last-child { border-bottom: 0; }
        .ecom-suggest__item:hover, .ecom-suggest__item.is-active { background: #eaf0f8; }
        .ecom-suggest__img {
            width: 44px; height: 44px; border-radius: 8px; object-fit: contain;
            background: #fafafa; border: 1px solid #e7ebf1; flex-shrink: 0;
        }
        .ecom-suggest__name { font-size: 13px; font-weight: 700; line-height: 1.25; }
        .ecom-suggest__meta { font-size: 11px; color: #7a7a7a; margin-top: 2px; }
        .ecom-suggest__price { margin-left: auto; font-size: 13px; font-weight: 800; white-space: nowrap; }
        .ecom-suggest__more {
            display: block; text-align: center; padding: 11px 12px;
            font-size: 12px; font-weight: 800; color: #c8102e; text-decoration: none;
            border-top: 1px solid #e7ebf1; background: #f7f9fc;
        }
        .ecom-suggest__empty { padding: 16px 12px; text-align: center; font-size: 13px; color: #8a8a8a; }

        /* App-like mobile shell */
        .app-bottom-nav {
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 90;
            background: rgba(255,255,255,.94);
            backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
            border-top: 1px solid #e8e8e8;
            padding-bottom: env(safe-area-inset-bottom, 0);
        }
        .app-tab {
            flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 2px; min-height: 56px; color: #6b6b6b; font-size: 10px; font-weight: 600;
            text-decoration: none; background: transparent; border: 0; cursor: pointer;
            -webkit-tap-highlight-color: transparent;
        }
        .app-tab.active, .app-tab:active { color: #c8102e; }
        .app-chip-scroll {
            display: flex; gap: 8px; overflow-x: auto; -webkit-overflow-scrolling: touch;
            scrollbar-width: none; padding: 0 16px 10px;
        }
        .app-chip-scroll::-webkit-scrollbar { display: none; }
        .app-chip {
            flex: 0 0 auto; padding: 8px 14px; border-radius: 999px; background: #f0f0f0;
            font-size: 13px; font-weight: 600; color: #1a1a1a; white-space: nowrap;
            border: 1px solid transparent; text-decoration: none;
        }
        .app-chip.active { background: #eaf0f8; color: #c8102e; border-color: #c9d6ea; }
        .app-sheet {
            position: fixed; inset: 0; z-index: 90; display: none;
        }
        .app-sheet.is-open { display: block; }
        .app-sheet__backdrop {
            position: absolute; inset: 0; background: rgba(0,0,0,.45);
        }
        .app-sheet__panel {
            position: absolute; left: 0; right: 0; bottom: 0;
            max-height: min(88vh, 720px);
            background: #fff; border-radius: 18px 18px 0 0;
            box-shadow: 0 -12px 40px rgba(0,0,0,.18);
            padding-bottom: calc(12px + env(safe-area-inset-bottom, 0));
            transform: translateY(100%);
            transition: transform .28s ease;
            overflow: auto;
        }
        .app-sheet.is-open .app-sheet__panel { transform: translateY(0); }
        .app-sheet__handle {
            width: 40px; height: 4px; border-radius: 999px; background: #d4d4d4;
            margin: 10px auto 6px;
        }
        @media (max-width: 1023px) {
            body.app-mobile { overscroll-behavior-y: none; }
            body.app-mobile main { padding-bottom: calc(72px + env(safe-area-inset-bottom, 0)); }
            body.app-mobile .desktop-footer { display: none; }
            .product-card:hover { transform: none; box-shadow: none; }

            /* Customer account panel — app layout (mobile only) */
            body.ecom-account-panel .ecom-acc {
                padding: 0;
                max-width: none;
                margin: 0;
            }
            body.ecom-account-panel .ecom-acc-top {
                position: sticky;
                top: calc(3.5rem + env(safe-area-inset-top, 0px));
                z-index: 35;
                display: flex;
                align-items: center;
                gap: 8px;
                min-height: 48px;
                padding: 8px 12px;
                background: rgba(255,255,255,.96);
                backdrop-filter: blur(12px);
                -webkit-backdrop-filter: blur(12px);
                border-bottom: 1px solid #e8e8e8;
            }
            body.ecom-account-panel .ecom-acc-top__back {
                width: 40px; height: 40px; border-radius: 999px;
                display: inline-flex; align-items: center; justify-content: center;
                background: #f0f0f0; color: #1a1a1a; text-decoration: none; flex-shrink: 0;
                font-size: 18px; line-height: 1; border: 0;
            }
            body.ecom-account-panel .ecom-acc-top__title {
                flex: 1; min-width: 0;
                font-size: 16px; font-weight: 800; letter-spacing: -0.02em;
                white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            }
            body.ecom-account-panel .ecom-acc-hero {
                padding: 16px 16px 12px;
                background: linear-gradient(180deg, #fff 0%, #f7f7f7 100%);
            }
            body.ecom-account-panel .ecom-acc-hero__name {
                font-size: 22px; font-weight: 800; letter-spacing: -0.03em; line-height: 1.2;
            }
            body.ecom-account-panel .ecom-acc-hero__meta {
                margin-top: 6px; font-size: 13px; color: #6b6b6b;
            }
            body.ecom-account-panel .ecom-acc-list {
                margin: 0 12px 12px;
                background: #fff;
                border: 1px solid #e8e8e8;
                border-radius: 14px;
                overflow: hidden;
            }
            body.ecom-account-panel .ecom-acc-list a,
            body.ecom-account-panel .ecom-acc-list button {
                display: flex;
                align-items: center;
                gap: 12px;
                width: 100%;
                text-align: left;
                padding: 14px 14px;
                border: 0;
                background: #fff;
                border-bottom: 1px solid #f0f0f0;
                font-size: 15px;
                font-weight: 600;
                color: #1a1a1a;
                text-decoration: none;
                cursor: pointer;
                -webkit-tap-highlight-color: transparent;
            }
            body.ecom-account-panel .ecom-acc-list a:last-child,
            body.ecom-account-panel .ecom-acc-list form:last-child button {
                border-bottom: 0;
            }
            body.ecom-account-panel .ecom-acc-list a:active,
            body.ecom-account-panel .ecom-acc-list button:active {
                background: #f5f5f5;
            }
            body.ecom-account-panel .ecom-acc-list__icon {
                width: 34px; height: 34px; border-radius: 10px;
                display: inline-flex; align-items: center; justify-content: center;
                background: #eaf0f8; color: #c8102e; flex-shrink: 0;
                font-size: 14px;
            }
            body.ecom-account-panel .ecom-acc-list__chev {
                margin-left: auto; color: #c0c0c0; font-weight: 400; font-size: 18px;
            }
            body.ecom-account-panel .ecom-acc-list__danger .ecom-acc-list__icon {
                background: #eaf0f8; color: #c8102e;
            }
            body.ecom-account-panel .ecom-acc-section {
                padding: 4px 16px 8px;
                font-size: 12px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: .08em;
                color: #8a8a8a;
            }
            body.ecom-account-panel .ecom-acc-card {
                margin: 0 12px 12px;
                background: #fff;
                border: 1px solid #e8e8e8;
                border-radius: 14px;
                padding: 14px;
            }
            body.ecom-account-panel .ecom-acc-order {
                display: flex;
                flex-direction: column;
                gap: 4px;
                padding: 12px 14px;
                border-bottom: 1px solid #f0f0f0;
            }
            body.ecom-account-panel .ecom-acc-order:last-child { border-bottom: 0; }
            body.ecom-account-panel .ecom-acc-order__row {
                display: flex; justify-content: space-between; gap: 8px; align-items: center;
            }
            body.ecom-account-panel .ecom-acc-form .input-w,
            body.ecom-account-panel .ecom-acc-form input,
            body.ecom-account-panel .ecom-acc-form select,
            body.ecom-account-panel .ecom-acc-form textarea {
                border-radius: 12px !important;
                min-height: 46px;
                font-size: 15px;
            }
            body.ecom-account-panel .ecom-acc-form .btn-brand,
            body.ecom-account-panel .ecom-acc-form button[type=submit] {
                min-height: 48px;
                border-radius: 12px;
                width: 100%;
                font-weight: 700;
            }
            body.ecom-account-panel .ecom-acc-table-wrap {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            body.ecom-account-panel .ecom-acc-banner {
                margin: 0 12px 12px;
                border-radius: 12px;
                padding: 12px 14px;
                font-size: 13px;
                line-height: 1.4;
            }
        }
        @media (min-width: 1024px) {
            .app-mobile-only { display: none !important; }
            .app-bottom-nav { display: none !important; }
            .app-sheet { display: none !important; }
            body.ecom-account-panel .ecom-acc-top { display: none; }
            body.ecom-account-panel .ecom-acc-mobile-only { display: none !important; }
            body.ecom-account-panel .ecom-acc-desktop-only { display: block; }
        }
        @media (max-width: 1023px) {
            body.ecom-account-panel .ecom-acc-desktop-only { display: none !important; }
        }
    </style>
    @stack('head')
</head>
@php
    $nav_categories = $nav_categories ?? collect();
    $store = $shop['name'];
    $routeName = optional(request()->route())->getName();
    $isHome = request()->is('/') || $routeName === 'ecommerce.home';
    $isShop = in_array($routeName, ['ecommerce.shop', 'ecommerce.category', 'ecommerce.product', 'ecommerce.collection'], true);
    $isCart = $routeName === 'ecommerce.cart' || $routeName === 'ecommerce.checkout';
    $isAccount = str_starts_with((string) $routeName, 'ecommerce.account')
        || in_array($routeName, ['ecommerce.login', 'ecommerce.register', 'ecommerce.wishlist'], true);
    $isAccountPanel = str_starts_with((string) $routeName, 'ecommerce.account')
        || str_starts_with((string) $routeName, 'ecommerce.lists')
        || in_array($routeName, ['ecommerce.wishlist', 'ecommerce.quick_order'], true);

    $storeLogoUrl = $shop['logo_url'];
@endphp
<body class="antialiased app-mobile gc-store{{ ! empty($isAccountPanel) ? ' ecom-account-panel' : '' }}">

<div id="gcAgeGate" class="gc-age" role="dialog" aria-modal="true" aria-label="Age verification">
    <div class="gc-age__card">
        <div class="gc-age__top">
            <div class="gc-age__seal">21+</div>
        </div>
        <div class="gc-age__body">
            <h2 class="gc-serif text-[26px] font-semibold mb-2">Age Verification Required</h2>
            <p class="text-sm text-black/60 mb-1">You must be <b class="text-ink">21 years of age or older</b> to enter this site.</p>
            <p class="text-xs text-black/45 mb-6">This site sells tobacco, nicotine and age-restricted products for licensed retailers only.</p>
            <div class="grid gap-2.5">
                <button type="button" id="gcAgeYes" class="gc-age__yes">Yes, I am 21 or older — enter site</button>
                <button type="button" id="gcAgeNo" class="gc-age__no">No, I am under 21 — exit site</button>
            </div>
            <p class="text-[11px] text-black/45 mt-5">By entering, you confirm you are 21+ and agree to our
                <a href="{{ route('ecommerce.page', 'terms-of-service') }}" class="underline">Terms of Service</a> and
                <a href="{{ route('ecommerce.page', 'privacy-policy') }}" class="underline">Privacy Policy</a>.</p>
        </div>
    </div>
</div>

{{-- Mobile app header --}}
<header class="app-mobile-only sticky top-0 z-50 bg-white/95 backdrop-blur border-b border-line pt-[env(safe-area-inset-top,0)]">
    <div class="px-3 h-14 flex items-center gap-2">
        <a href="{{ url('/') }}" class="shrink-0 flex items-center" aria-label="{{ $store }}">
            @if($storeLogoUrl)
                <img src="{{ $storeLogoUrl }}" alt="{{ $store }}" class="h-9 w-auto max-w-[140px] object-contain object-left">
            @else
                <span class="h-9 w-9 rounded-full bg-brandDark text-white flex items-center justify-center font-extrabold text-sm">{{ $shop['initial'] }}</span>
            @endif
        </a>
        <form action="{{ route('ecommerce.shop') }}" method="get" class="flex-1 min-w-0 relative" data-ecom-search>
            <div class="flex items-center rounded-full bg-mist border border-line px-3 h-10">
                <svg width="16" height="16" class="text-black/40 shrink-0" fill="none" stroke="currentColor" stroke-width="2"><circle cx="7" cy="7" r="5"/><path d="M11 11l3.5 3.5"/></svg>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search SKU, brands..."
                       class="flex-1 bg-transparent border-0 outline-none text-[13px] px-2 min-w-0" data-ecom-search-input autocomplete="off" aria-autocomplete="list">
            </div>
            <div class="ecom-suggest" data-ecom-suggest hidden></div>
        </form>
    </div>
    @if($nav_categories->count())
        <div class="app-chip-scroll">
            <a href="{{ route('ecommerce.shop') }}" class="app-chip {{ $routeName === 'ecommerce.shop' && ! request('category') ? 'active' : '' }}">All</a>
            @foreach($nav_categories as $cat)
                <a href="{{ route('ecommerce.category', $cat->id) }}"
                   class="app-chip {{ (request('category') == $cat->id || (string) request()->route('slug') === (string) $cat->id) ? 'active' : '' }}">
                    {{ $cat->name }}
                </a>
            @endforeach
        </div>
    @endif
</header>

{{-- Desktop: navy side rail + content column --}}
<div class="gc-shell">
<aside class="gc-side hidden lg:flex" aria-label="Store navigation">
    <button type="button" class="gc-side__toggle" id="gcSideToggle" aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar"><svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12.5 4.5L7 10l5.5 5.5"/></svg></button>
    <a href="{{ url('/') }}" class="gc-side__logo" aria-label="{{ $store }}">
        @if($storeLogoUrl)
            <img src="{{ $storeLogoUrl }}" alt="{{ $store }}" class="h-10 w-auto max-w-[190px] object-contain object-left brightness-0 invert">
        @else
            <span class="gc-side__mark">{{ $shop['initial'] }}</span>
            <span class="leading-tight min-w-0 gc-side__txt">
                <span class="block font-extrabold tracking-[0.06em] text-[14px] text-white truncate">{{ $shop['logo_line1'] }}</span>
                <span class="block text-[10px] font-bold tracking-[0.28em] text-[#e8c46a]">{{ $shop['logo_line2'] }}</span>
            </span>
        @endif
    </a>

    <nav class="gc-side__scroll">
        <div class="gc-side__label">Shop</div>
        <a href="{{ url('/') }}" data-tip="Home" class="gc-side__link {{ $isHome ? 'is-active' : '' }}">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M2.5 8L9 2.5 15.5 8v7.5h-4.5V11H7v4.5H2.5z"/></svg><span class="gc-side__txt">Home</span>
        </a>
        <a href="{{ route('ecommerce.shop') }}" data-tip="All Products" class="gc-side__link {{ $routeName === 'ecommerce.shop' && ! request('new') ? 'is-active' : '' }}">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2.5" y="2.5" width="5.5" height="5.5" rx="1.2"/><rect x="10" y="2.5" width="5.5" height="5.5" rx="1.2"/><rect x="2.5" y="10" width="5.5" height="5.5" rx="1.2"/><rect x="10" y="10" width="5.5" height="5.5" rx="1.2"/></svg><span class="gc-side__txt">All Products</span>
        </a>
        <a href="{{ route('ecommerce.shop', ['new' => 1]) }}" data-tip="New Arrivals" class="gc-side__link {{ request('new') ? 'is-active' : '' }}">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M9 2v3M9 13v3M2 9h3M13 9h3M4 4l2 2M12 12l2 2M4 14l2-2M12 6l2-2"/></svg><span class="gc-side__txt">New Arrivals</span>
        </a>
        <a href="{{ route('ecommerce.promotions') }}" data-tip="Promotions" class="gc-side__link {{ str_starts_with((string) $routeName, 'ecommerce.promotion') ? 'is-active' : '' }}">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M2.5 9V2.5H9l7 7-6.5 6.5z"/><circle cx="6" cy="6" r="1.1"/></svg><span class="gc-side__txt">Promotions</span> <span class="gc-side__hot">HOT</span>
        </a>
        <a href="{{ route('ecommerce.brands') }}" data-tip="Brands" class="gc-side__link {{ $routeName === 'ecommerce.brands' ? 'is-active' : '' }}">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M9 2l2 4.2 4.5.6-3.3 3.1.8 4.6L9 12.3l-4 2.2.8-4.6L2.5 6.8 7 6.2z"/></svg><span class="gc-side__txt">Brands</span>
        </a>
        <a href="{{ route('ecommerce.quick_order') }}" data-tip="Quick Order" class="gc-side__link {{ $routeName === 'ecommerce.quick_order' ? 'is-active' : '' }}">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M10 2L4 10h5l-1 6 6-8H9z"/></svg><span class="gc-side__txt">Quick Order</span>
        </a>
        <a href="{{ route('ecommerce.lists') }}" data-tip="Order Lists" class="gc-side__link {{ str_starts_with((string) $routeName, 'ecommerce.lists') ? 'is-active' : '' }}">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M7 4.5h8.5M7 9h8.5M7 13.5h8.5M2.8 4.5h.01M2.8 9h.01M2.8 13.5h.01"/></svg><span class="gc-side__txt">Order Lists</span>
        </a>

        @if($nav_categories->count())
            <div class="gc-side__label mt-5">Departments</div>
            @foreach($nav_categories as $cat)
                @php
                    $subs = $cat->sub_categories ?? collect();
                    $catActive = (string) request()->route('slug') === (string) $cat->id || request('category') == $cat->id;
                @endphp
                @if($subs->count())
                    <details class="gc-side__dept" @if($catActive) open @endif>
                        <summary class="gc-side__link {{ $catActive ? 'is-active' : '' }}" data-tip="{{ $cat->name }}">
                            <span class="gc-side__dot"></span><span class="gc-side__ini" aria-hidden="true">{{ mb_strtoupper(mb_substr($cat->name, 0, 1)) }}</span><span class="truncate gc-side__txt">{{ $cat->name }}</span>
                            <svg class="gc-side__chev" width="12" height="12" viewBox="0 0 20 20" fill="currentColor"><path d="M5 8l5 5 5-5"/></svg>
                        </summary>
                        <div class="gc-side__subs">
                            <a href="{{ route('ecommerce.category', $cat->id) }}">All {{ $cat->name }}</a>
                            @foreach($subs as $sub)
                                <a href="{{ route('ecommerce.category', ['slug' => $cat->id, 'sub' => $sub->id]) }}">{{ $sub->name }}</a>
                            @endforeach
                        </div>
                    </details>
                @else
                    <a href="{{ route('ecommerce.category', $cat->id) }}" class="gc-side__link {{ $catActive ? 'is-active' : '' }}" data-tip="{{ $cat->name }}">
                        <span class="gc-side__dot"></span><span class="gc-side__ini" aria-hidden="true">{{ mb_strtoupper(mb_substr($cat->name, 0, 1)) }}</span><span class="truncate gc-side__txt">{{ $cat->name }}</span>
                    </a>
                @endif
            @endforeach
        @endif
    </nav>

    <div class="gc-side__foot">
        <a href="{{ route('ecommerce.contact') }}" class="gc-side__helpmini" data-tip="Need help? Contact sales" aria-label="Contact sales team"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/></svg></a>
        <div class="gc-side__help">
            <div class="text-[11px] font-extrabold tracking-[.14em] text-[#e8c46a] uppercase">Need help ordering?</div>
            @if($shop['phone'])
                <a href="tel:{{ $shop['phone_tel'] }}" class="block text-white font-bold mt-1.5">{{ $shop['phone'] }}</a>
            @endif
            @if($shop['hours'])
                <div class="text-[12px] text-white/55 mt-0.5">{{ $shop['hours'] }}</div>
            @endif
            <a href="{{ route('ecommerce.contact') }}" class="inline-flex mt-3 text-[12px] font-bold text-white/85 hover:text-white">Contact sales team →</a>
        </div>
    </div>
</aside>

<div class="gc-col">
    {{-- Desktop top bar --}}
    <div class="hidden lg:block sticky top-0 z-50 transition-shadow" id="gcStickyHead">
        <div class="gc-ann">
            <div class="px-6 h-[38px] flex items-center justify-between gap-3 text-[13px]" id="gcAnnounce">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" class="opacity-60 hover:opacity-100" data-ann-prev aria-label="Previous">‹</button>
                    <a href="{{ $shop['announcements'][0]['href'] }}" class="text-white font-semibold truncate" data-ann-text>{{ $shop['announcements'][0]['t'] }}</a>
                    <a href="{{ $shop['announcements'][0]['href'] }}" class="rounded-full text-[11px] font-extrabold px-3 py-0.5 shrink-0" data-ann-cta>{{ $shop['announcements'][0]['a'] }}</a>
                    <button type="button" class="opacity-60 hover:opacity-100" data-ann-next aria-label="Next">›</button>
                </div>
                <div class="hidden xl:flex items-center gap-4 text-white/60 shrink-0">
                    <span>{{ $shop['tagline'] }}</span>
                    @if($shop['email'])<a href="mailto:{{ $shop['email'] }}" class="hover:text-white">{{ $shop['email'] }}</a>@endif
                </div>
            </div>
        </div>
        <header class="gc-top">
            <div class="px-6 h-[74px] flex items-center gap-4">
                <form action="{{ route('ecommerce.shop') }}" method="get" class="flex-1 max-w-3xl relative" data-ecom-search>
                    <div class="flex w-full items-center rounded-2xl border-2 border-transparent bg-mist overflow-hidden focus-within:border-navy2 focus-within:bg-white transition p-1 pl-4">
                        <svg width="18" height="18" class="text-black/35 shrink-0" fill="none" stroke="currentColor" stroke-width="2"><circle cx="8" cy="8" r="5.5"/><path d="M12 12l4 4"/></svg>
                        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search products, brands or SKU…"
                               class="flex-1 bg-transparent border-0 outline-none text-[14px] px-3 py-2" data-ecom-search-input autocomplete="off" aria-autocomplete="list">
                        <button class="rounded-xl bg-navy text-white text-[13px] font-bold px-5 py-2.5 hover:bg-navy2" aria-label="Search">Search</button>
                    </div>
                    <div class="ecom-suggest" data-ecom-suggest hidden></div>
                </form>
                <div class="ml-auto flex items-center gap-1.5 text-[14px] font-semibold shrink-0">
                    <a href="{{ route('ecommerce.wishlist') }}" class="gc-top__icon" title="Wishlist" aria-label="Wishlist">
                        <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9.5 16S2.5 12 2.5 7A3.5 3.5 0 019.5 5a3.5 3.5 0 017 2c0 5-7 9-7 9z"/></svg>
                    </a>
                    <a href="{{ route('ecommerce.account.orders') }}" class="gc-top__icon" title="My orders" aria-label="My orders">
                        <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M4 2.5h11v14l-2.5-1.5-3 1.5-3-1.5L4 16.5z"/><path d="M7 7h5M7 10h5"/></svg>
                    </a>
                    <a href="{{ auth('customer')->check() ? route('ecommerce.account') : route('ecommerce.login') }}" class="inline-flex items-center gap-2 h-11 pl-1.5 pr-3 rounded-2xl hover:bg-mist">
                        <span class="h-8 w-8 rounded-xl bg-[#13294b] text-[#e8c46a] inline-flex items-center justify-center text-[13px] font-extrabold">{{ mb_strtoupper(mb_substr((string) (optional(auth('customer')->user())->company_name ?: 'A'), 0, 1)) }}</span>
                        <span class="leading-tight text-left">
                            <span class="block text-[11px] text-black/45 font-semibold">Account</span>
                            <span class="block text-[13px] font-bold text-navy max-w-[150px] truncate">{{ optional(auth('customer')->user())->company_name ?: 'My Account' }}</span>
                        </span>
                    </a>
                    @auth('customer')
                        <form method="post" action="{{ route('ecommerce.logout', absolute: false) }}" class="inline-flex">
                            @csrf
                            <button type="submit" class="gc-top__icon" title="Log out" aria-label="Log out">
                                <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 3H4v13h3.5M12 6l3.5 3.5L12 13M15.5 9.5H8"/></svg>
                            </button>
                        </form>
                    @endauth
                    <a href="{{ route('ecommerce.cart') }}" data-gc-cart class="ml-1 inline-flex items-center gap-2.5 rounded-2xl bg-gradient-to-b from-[#e0213f] to-[#c8102e] text-white pl-4 pr-3 h-11 shadow-lg shadow-red-900/25 hover:brightness-105">
                        <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M2 3h2.5l2 9.5h8.5l1.8-7H5.3"/><circle cx="7.5" cy="15.8" r="1.2"/><circle cx="14" cy="15.8" r="1.2"/></svg>
                        <span class="font-bold">Cart</span>
                        <span class="bg-white text-[#c8102e] text-[11px] font-extrabold rounded-lg min-w-[24px] h-[24px] inline-flex items-center justify-center px-1" data-cart-count>{{ $cart_totals['count'] ?? 0 }}</span>
                    </a>
                </div>
            </div>
        </header>
    </div>

@if(! empty($store_group))
    {{-- Customer group login: pick which store this order is for --}}
    <div class="bg-amber-50 border-b border-amber-200">
        <div class="max-w-[1400px] mx-auto px-4 py-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[13px]">
            <form method="post" action="{{ route('ecommerce.switch_store') }}" class="flex flex-1 min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5">
                @csrf
                <span class="font-bold text-amber-900">{{ $store_group['name'] }}</span>
                <label for="ecomStoreSwitch" class="text-black/60">Ordering for</label>
                <select id="ecomStoreSwitch" name="customer_id" onchange="this.form.submit()"
                        class="min-w-0 max-w-full flex-1 sm:flex-none rounded-lg border border-amber-300 bg-white px-2.5 py-1.5 font-semibold text-ink">
                    @foreach($store_group['stores'] as $groupStore)
                        <option value="{{ $groupStore['id'] }}" @selected($groupStore['id'] === $store_group['current_id'])>{{ $groupStore['label'] }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="rounded-lg bg-brand text-white px-3 py-1.5 font-semibold">Switch</button></noscript>
                <span class="text-black/50">{{ count($store_group['stores']) }} {{ count($store_group['stores']) === 1 ? 'store' : 'stores' }}</span>
            </form>
            <form method="post" action="{{ route('ecommerce.logout', absolute: false) }}" class="shrink-0">
                @csrf
                <button type="submit" class="rounded-lg border border-amber-300 bg-white px-3 py-1.5 font-semibold text-amber-900 hover:bg-amber-100">Sign out</button>
            </form>
        </div>
    </div>
@endif

@if(session('success'))
    <div data-flash="ok" class="bg-emerald-50 text-emerald-900 text-sm text-center py-2.5 border-b border-emerald-100">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div data-flash="err" class="bg-rose-50 text-rose-900 text-sm text-center py-2.5 border-b border-rose-100">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div data-flash="err" class="bg-rose-50 text-rose-900 text-sm text-center py-2.5 border-b border-rose-100">{{ $errors->first() }}</div>
@endif

<div class="gc-progress" id="gcProgress" aria-hidden="true"></div>
<main>@yield('content')</main>
<button type="button" class="gc-totop" id="gcToTop" aria-label="Back to top"><svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 19V5M5 12l7-7 7 7"/></svg></button>

<footer class="desktop-footer mt-16 gc-foot">
    <div class="gc-foot__cta">
        <div>
            <div class="gc-serif text-[26px] font-semibold text-white">Questions about an order?</div>
            <div class="text-white/60 text-sm mt-1">Our sales team is here {{ $shop['hours'] ? '· '.$shop['hours'] : '' }}</div>
        </div>
        <div class="flex flex-wrap gap-3">
            @if($shop['phone'])<a href="tel:{{ $shop['phone_tel'] }}" class="btn-brand">Call {{ $shop['phone'] }}</a>@endif
            <a href="{{ route('ecommerce.contact') }}" class="rounded-xl border border-white/25 px-5 py-3 font-bold text-white hover:bg-white/10">Send a message</a>
        </div>
    </div>
    <div class="px-6 xl:px-10 py-12 grid grid-cols-2 xl:grid-cols-4 gap-8 gc-footer-grid">
        <div>
            <div class="flex items-center gap-2.5 mb-3">
                <span class="gc-side__mark">{{ $shop['initial'] }}</span>
                <span>
                    <span class="block font-extrabold tracking-[0.08em] text-xs text-white">{{ $shop['logo_line1'] }}</span>
                    <span class="block text-[10px] font-bold tracking-[0.28em] text-[#e8c46a]">{{ $shop['logo_line2'] }}</span>
                </span>
            </div>
            <p class="text-white/55 text-sm leading-relaxed">{{ $shop['about_short'] }}</p>
            @if($shop['email'])<a class="block text-sm text-white/80 mt-3" href="mailto:{{ $shop['email'] }}">{{ $shop['email'] }}</a>@endif
        </div>
        <div>
            <h3 class="gc-foot__h">Shop</h3>
            <div class="space-y-2 text-sm text-white/65">
                <a class="block hover:text-white" href="{{ route('ecommerce.shop', ['new' => 1]) }}">New Arrivals</a>
                @foreach($nav_categories->take(6) as $cat)
                    <a class="block hover:text-white" href="{{ route('ecommerce.category', $cat->id) }}">{{ $cat->name }}</a>
                @endforeach
                <a class="block hover:text-white" href="{{ route('ecommerce.brands') }}">All Brands</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.promotions') }}">Promotions &amp; Deals</a>
            </div>
        </div>
        <div>
            <h3 class="gc-foot__h">Account</h3>
            <div class="space-y-2 text-sm text-white/65">
                <a class="block hover:text-white" href="{{ route('ecommerce.account') }}">My Account</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.account.orders') }}">Order History</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.account.addresses') }}">Saved Addresses</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.quick_order') }}">Quick Order</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.cart') }}">Shopping Cart</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.checkout') }}">Checkout</a>
            </div>
        </div>
        <div>
            <h3 class="gc-foot__h">Company</h3>
            <div class="space-y-2 text-sm text-white/65">
                <a class="block hover:text-white" href="{{ route('ecommerce.page', 'about-us') }}">About Us</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.page', 'wholesale-faq') }}">Wholesale FAQ</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.page', 'shipping-policy') }}">Shipping Policy</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.page', 'return-policy') }}">Return Policy</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.page', 'privacy-policy') }}">Privacy Policy</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.page', 'terms-of-service') }}">Terms of Service</a>
                <a class="block hover:text-white" href="{{ route('ecommerce.page', 'age-compliance') }}">Age Compliance</a>
            </div>
        </div>
    </div>
    <div class="border-t border-white/10">
        <div class="px-6 xl:px-10 py-4 text-xs text-white/40 flex flex-wrap justify-between gap-2">
            <span>© {{ date('Y') }} {{ $shop['name'] }}. All rights reserved.@if($shop['address_line']) · {{ $shop['address_line'] }}@endif</span>
            <span>Age-restricted products are sold only to licensed retailers 21+.</span>
        </div>
    </div>
</footer>
</div>{{-- /.gc-col --}}
</div>{{-- /.gc-shell --}}

{{-- Mobile bottom tabs --}}
<nav class="app-bottom-nav app-mobile-only" aria-label="Primary">
    <div class="flex items-stretch">
        <a href="{{ url('/') }}" class="app-tab {{ $isHome ? 'active' : '' }}">
            <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5v-6H9v6H4a1 1 0 01-1-1v-9.5z"/></svg>
            Home
        </a>
        <a href="{{ route('ecommerce.shop') }}" class="app-tab {{ $isShop ? 'active' : '' }}">
            <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Shop
        </a>
        <button type="button" id="openCatSheet" class="app-tab">
            <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            Menu
        </button>
        <a href="{{ route('ecommerce.cart') }}" data-gc-cart class="app-tab {{ $isCart ? 'active' : '' }}">
            <span class="relative inline-flex">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 4h12l-1 9H4L3 4z"/><path d="M7 7V4a2 2 0 014 0v3"/></svg>
                <span class="absolute -top-1 -right-2 bg-brand text-white text-[9px] font-bold rounded-full min-w-[14px] h-[14px] inline-flex items-center justify-center px-0.5" data-cart-count data-hide-zero @if(($cart_totals['count'] ?? 0) < 1) style="display:none" @endif>{{ $cart_totals['count'] ?? 0 }}</span>
            </span>
            Cart
        </a>
        <a href="{{ auth('customer')->check() ? route('ecommerce.account') : route('ecommerce.login') }}"
           class="app-tab {{ $isAccount ? 'active' : '' }}">
            <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="8" r="3.5"/><path d="M4 19c1.8-3.5 12.2-3.5 14 0"/></svg>
            Account
        </a>
    </div>
</nav>

{{-- Mobile menu sheet --}}
<div id="catSheet" class="app-sheet app-mobile-only" aria-hidden="true">
    <div class="app-sheet__backdrop" data-close-sheet></div>
    <div class="app-sheet__panel" role="dialog" aria-label="Menu">
        <div class="app-sheet__handle"></div>
        <div class="px-4 pb-2">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-lg font-extrabold">Browse</h2>
                <button type="button" class="h-9 w-9 rounded-full bg-mist inline-flex items-center justify-center" data-close-sheet aria-label="Close">✕</button>
            </div>
            <div class="grid grid-cols-2 gap-2 mb-4">
                <a href="{{ route('ecommerce.quick_order') }}" class="rounded-xl border border-line bg-mist px-3 py-3 font-semibold text-sm">Quick Order</a>
                <a href="{{ route('ecommerce.track') }}" class="rounded-xl border border-line bg-mist px-3 py-3 font-semibold text-sm">Track order</a>
                @auth('customer')
                    <a href="{{ route('ecommerce.account') }}" class="rounded-xl border border-line bg-mist px-3 py-3 font-semibold text-sm">My account</a>
                    <a href="{{ route('ecommerce.contact') }}" class="rounded-xl border border-line bg-mist px-3 py-3 font-semibold text-sm">Contact</a>
                    <form method="post" action="{{ route('ecommerce.logout', absolute: false) }}" class="col-span-2">
                        @csrf
                        <button type="submit" class="w-full rounded-xl border border-line bg-mist px-3 py-3 font-semibold text-sm text-left text-brand">Logout</button>
                    </form>
                @else
                    <a href="{{ route('ecommerce.login') }}" class="col-span-2 rounded-xl border border-line bg-mist px-3 py-3 font-semibold text-sm text-brand">Login</a>
                @endauth
            </div>
            <div class="text-xs font-bold uppercase tracking-wider text-black/40 mb-2">Departments</div>
            <div class="divide-y divide-line rounded-xl border border-line overflow-hidden bg-white">
                @foreach($nav_categories as $cat)
                    <a href="{{ route('ecommerce.category', $cat->id) }}" class="flex items-center justify-between px-4 py-3.5 font-semibold text-[15px] active:bg-mist">
                        <span>{{ $cat->name }}</span>
                        <span class="text-black/30">›</span>
                    </a>
                @endforeach
            </div>
            <p class="text-[11px] text-black/40 text-center mt-4 px-2">
                WARNING: This product contains nicotine. Nicotine is an addictive chemical.
            </p>
        </div>
    </div>
</div>

<script>
(function () {
    const sheet = document.getElementById('catSheet');
    const openBtn = document.getElementById('openCatSheet');
    const open = () => {
        if (!sheet) return;
        sheet.classList.add('is-open');
        sheet.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };
    const close = () => {
        if (!sheet) return;
        sheet.classList.remove('is-open');
        sheet.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };
    openBtn?.addEventListener('click', open);
    sheet?.querySelectorAll('[data-close-sheet]').forEach(el => el.addEventListener('click', close));
})();

(function () {
    const suggestUrl = @json(route('ecommerce.search.suggest'));
    const money = (n) => '$' + (Number(n) || 0).toFixed(2);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    document.querySelectorAll('[data-ecom-search]').forEach((form) => {
        const input = form.querySelector('[data-ecom-search-input]');
        const box = form.querySelector('[data-ecom-suggest]');
        if (!input || !box) return;

        let timer = null;
        let seq = 0;
        let active = -1;
        let items = [];

        const hide = () => {
            box.hidden = true;
            box.innerHTML = '';
            active = -1;
            items = [];
        };

        const render = (products, moreUrl, q) => {
            if (!products.length) {
                box.innerHTML = '<div class="ecom-suggest__empty">No products for “' + esc(q) + '”</div>';
                box.hidden = false;
                return;
            }
            items = products;
            active = -1;
            box.innerHTML = products.map((p, i) => `
                <a class="ecom-suggest__item" href="${esc(p.url)}" data-idx="${i}">
                    <img class="ecom-suggest__img" src="${esc(p.image_url)}" alt="" loading="lazy">
                    <span class="min-w-0">
                        <span class="ecom-suggest__name block truncate">${esc(p.name)}</span>
                        <span class="ecom-suggest__meta block truncate">${esc(p.sku)}${p.brand ? ' · ' + esc(p.brand) : ''}${p.in_stock ? '' : ' · Out of stock'}</span>
                    </span>
                    <span class="ecom-suggest__price">${money(p.price)}</span>
                </a>
            `).join('') + (moreUrl ? `<a class="ecom-suggest__more" href="${esc(moreUrl)}">See all results</a>` : '');
            box.hidden = false;
        };

        const mark = () => {
            box.querySelectorAll('.ecom-suggest__item').forEach((el, i) => {
                el.classList.toggle('is-active', i === active);
            });
        };

        const fetchSuggest = (q) => {
            const my = ++seq;
            fetch(suggestUrl + '?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then((r) => r.ok ? r.json() : Promise.reject())
                .then((data) => {
                    if (my !== seq) return;
                    render(data.products || [], data.more_url || '', q);
                })
                .catch(() => {
                    if (my !== seq) return;
                    hide();
                });
        };

        input.addEventListener('input', () => {
            const q = input.value.trim();
            clearTimeout(timer);
            if (q.length < 2) {
                hide();
                return;
            }
            timer = setTimeout(() => fetchSuggest(q), 180);
        });

        input.addEventListener('keydown', (e) => {
            if (box.hidden || !items.length) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                active = (active + 1) % items.length;
                mark();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                active = (active - 1 + items.length) % items.length;
                mark();
            } else if (e.key === 'Enter' && active >= 0 && items[active]) {
                e.preventDefault();
                window.location.href = items[active].url;
            } else if (e.key === 'Escape') {
                hide();
            }
        });

        input.addEventListener('focus', () => {
            const q = input.value.trim();
            if (q.length >= 2) fetchSuggest(q);
        });

        document.addEventListener('click', (e) => {
            if (!form.contains(e.target)) hide();
        });
    });
})();

document.querySelectorAll('.product-card-form').forEach(form => {
    const input = form.querySelector('.pc-qty-input');
    const minus = form.querySelector('.pc-qty-minus');
    const plus = form.querySelector('.pc-qty-plus');
    if (!input || !minus || !plus) return;
    const setQty = (v) => { input.value = Math.max(1, parseInt(v, 10) || 1); };
    minus.addEventListener('click', () => setQty((parseInt(input.value, 10) || 1) - 1));
    plus.addEventListener('click', () => setQty((parseInt(input.value, 10) || 1) + 1));
    input.addEventListener('change', () => setQty(input.value));
});

(function () {
    const gate = document.getElementById('gcAgeGate');
    if (gate && !localStorage.getItem('gc_age_ok')) {
        gate.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }
    document.getElementById('gcAgeYes')?.addEventListener('click', () => {
        localStorage.setItem('gc_age_ok', '1');
        gate?.classList.remove('is-open');
        document.body.style.overflow = '';
    });
    document.getElementById('gcAgeNo')?.addEventListener('click', () => {
        window.location.href = 'https://www.google.com';
    });
    const msgs = @json($shop['announcements']);
    let i = 0;
    const text = document.querySelector('[data-ann-text]');
    const cta = document.querySelector('[data-ann-cta]');
    const show = () => {
        if (!text) return;
        text.textContent = msgs[i].t;
        text.href = msgs[i].href;
        if (cta) { cta.textContent = msgs[i].a; cta.href = msgs[i].href; }
    };
    document.querySelector('[data-ann-next]')?.addEventListener('click', () => { i = (i + 1) % msgs.length; show(); });
    document.querySelector('[data-ann-prev]')?.addEventListener('click', () => { i = (i + msgs.length - 1) % msgs.length; show(); });
})();
</script>
<script>
(function () {
    // Header shadow once the page scrolls.
    const head = document.getElementById('gcStickyHead');
    const bar = document.getElementById('gcProgress');
    const toTop = document.getElementById('gcToTop');
    const parallax = [...document.querySelectorAll('[data-parallax]')];
    let ticking = false;
    const onScroll = () => {
        if (ticking) return;
        ticking = true;
        requestAnimationFrame(() => {
            ticking = false;
            const y = window.scrollY;
            head && head.classList.toggle('gc-head-scrolled', y > 8);
            const max = document.documentElement.scrollHeight - window.innerHeight;
            if (bar) bar.style.transform = 'scaleX(' + (max > 0 ? Math.min(y / max, 1) : 0) + ')';
            toTop && toTop.classList.toggle('is-on', y > 600);
            parallax.forEach((el) => {
                if (!el.isConnected || !el.parentElement) return;
                const r = el.parentElement.getBoundingClientRect();
                if (r.bottom < 0 || r.top > window.innerHeight) return;
                const p = (r.top + r.height / 2 - window.innerHeight / 2) / window.innerHeight;
                el.style.transform = 'translate3d(0,' + (p * -60).toFixed(1) + 'px,0)';
            });
        });
    };
    toTop?.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    // Scroll reveal: cards and sections fade up, staggered within their row.
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const targets = document.querySelectorAll('main .gc-card, main .gc-name-card, main .gc-tile, main .gc-trust > div, main .gc-step, main .gc-section-title, main .gc-ticker, main .gc-cta-band, main [data-reveal]');

    // Count-up numbers (data-count) when they scroll into view.
    const counters = document.querySelectorAll('[data-count]');
    const runCount = (el) => {
        const to = Number(el.dataset.count) || 0, start = performance.now(), dur = 1400;
        const tick = (t) => {
            const k = Math.min((t - start) / dur, 1), eased = 1 - Math.pow(1 - k, 3);
            el.textContent = Math.round(to * eased).toLocaleString() + (el.dataset.suffix || '');
            if (k < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    };
    if (!reduce && 'IntersectionObserver' in window) {
        const co = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { runCount(e.target); co.unobserve(e.target); } }), { threshold: 0.4 });
        counters.forEach((c) => co.observe(c));
    }
    if (!reduce && 'IntersectionObserver' in window) {
        const io = new IntersectionObserver((entries) => {
            entries.forEach((e) => {
                if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
            });
        }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
        targets.forEach((el) => {
            const sibs = el.parentElement ? [...el.parentElement.children] : [el];
            el.style.setProperty('--d', (Math.min(sibs.indexOf(el), 8) * 0.06) + 's');
            el.classList.add('gc-reveal');
            io.observe(el);
        });
    }

    // Add to cart: the product photo flies into the cart, the cart bumps,
    // then the form posts as before (same request, ~0.6s later).
    const visibleCart = () => [...document.querySelectorAll('[data-gc-cart]')].find((c) => {
        const r = c.getBoundingClientRect();
        return r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < window.innerHeight;
    });
    const bumpCart = () => document.querySelectorAll('[data-gc-cart]').forEach((c) => {
        c.classList.remove('gc-cart-bump'); void c.offsetWidth; c.classList.add('gc-cart-bump');
    });
    // Remember where the shopper was, so the page comes back to the same
    // spot (and the same rail position) after the add-to-cart reload.
    const KEEP = 'gcKeepScroll';
    const remember = () => {
        try {
            const rails = {};
            document.querySelectorAll('.gc-rail[id]').forEach((r) => { rails[r.id] = r.scrollLeft; });
            sessionStorage.setItem(KEEP, JSON.stringify({ path: location.pathname + location.search, y: window.scrollY, rails, t: Date.now() }));
        } catch (err) {}
    };
    (function restore() {
        let k = null;
        try { k = JSON.parse(sessionStorage.getItem(KEEP) || 'null'); sessionStorage.removeItem(KEEP); } catch (err) {}
        if (!k || k.path !== location.pathname + location.search || Date.now() - k.t > 20000) return;
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
        Object.entries(k.rails || {}).forEach(([id, x]) => {
            const r = document.getElementById(id);
            if (r) { r.style.scrollBehavior = 'auto'; r.scrollLeft = x; r.style.scrollBehavior = ''; }
        });
        window.scrollTo({ top: k.y, left: 0, behavior: 'instant' });
        requestAnimationFrame(() => window.scrollTo({ top: k.y, left: 0, behavior: 'instant' }));
        // The flash bar is at the top of the page, out of view: show it as a toast too.
        const flash = document.querySelector('[data-flash]');
        if (flash) {
            const t = document.createElement('div');
            t.className = 'gc-toast' + (flash.dataset.flash === 'err' ? ' gc-toast--err' : '');
            t.setAttribute('role', 'status');
            t.textContent = flash.textContent.trim();
            document.body.appendChild(t);
            requestAnimationFrame(() => t.classList.add('is-on'));
            setTimeout(() => { t.classList.remove('is-on'); setTimeout(() => t.remove(), 400); }, 2800);
        }
    })();

    const toast = (msg, isErr) => {
        document.querySelectorAll('.gc-toast').forEach((x) => x.remove());
        const t = document.createElement('div');
        t.className = 'gc-toast' + (isErr ? ' gc-toast--err' : '');
        t.setAttribute('role', 'status');
        t.textContent = msg;
        document.body.appendChild(t);
        requestAnimationFrame(() => t.classList.add('is-on'));
        setTimeout(() => { t.classList.remove('is-on'); setTimeout(() => t.remove(), 400); }, 2600);
    };
    const setCount = (n) => document.querySelectorAll('[data-cart-count]').forEach((el) => {
        el.textContent = n;
        if (el.hasAttribute('data-hide-zero')) el.style.display = n > 0 ? '' : 'none';
    });
    const flyToCart = (form) => {
        const img = form.closest('.product-card')?.querySelector('img');
        const cart = visibleCart();
        if (reduce || !img || !cart) return Promise.resolve();
        const a = img.getBoundingClientRect(), b = cart.getBoundingClientRect();
        const fly = img.cloneNode();
        fly.className = 'gc-fly';
        Object.assign(fly.style, { left: a.left + 'px', top: a.top + 'px', width: a.width + 'px', height: a.height + 'px' });
        document.body.appendChild(fly);
        const dx = b.left + b.width / 2 - (a.left + a.width / 2), dy = b.top + b.height / 2 - (a.top + a.height / 2);
        return new Promise((done) => {
            fly.animate([
                { transform: 'translate(0,0) scale(1)', opacity: 1 },
                { transform: 'translate(' + dx * 0.55 + 'px,' + (dy * 0.55 - 90) + 'px) scale(.5) rotate(-12deg)', opacity: 1, offset: 0.55 },
                { transform: 'translate(' + dx + 'px,' + dy + 'px) scale(.08) rotate(-24deg)', opacity: .4 },
            ], { duration: 620, easing: 'cubic-bezier(.5,0,.3,1)' }).onfinish = () => { fly.remove(); done(); };
        });
    };

    // Add to cart without leaving the page: post in the background, fly the
    // photo into the cart and update the badge. If anything goes wrong
    // (session expired, network), fall back to the normal form post.
    document.querySelectorAll('.product-card-form').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (form.dataset.fallback) { remember(); return; }
            e.preventDefault();
            if (form.querySelector('.pc-add')?.disabled) { toast('This item is out of stock.', true); return; }
            if (form.dataset.busy) return;
            form.dataset.busy = '1';
            const btn = form.querySelector('.pc-add');
            btn?.classList.remove('is-adding'); void btn?.offsetWidth; btn?.classList.add('is-adding');
            const req = fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).then(async (res) => {
                const data = await res.json().catch(() => null);
                if (res.status === 422 && data) { const m = data.errors ? Object.values(data.errors)[0][0] : data.message; return { err: m || 'Could not add this item.' }; }
                if (!res.ok || !data || !data.ok) throw new Error('fallback');
                return data;
            });
            Promise.all([req, flyToCart(form)]).then(([data]) => {
                delete form.dataset.busy;
                if (data.err) { toast(data.err, true); return; }
                setCount(data.count);
                bumpCart();
                toast(data.message || 'Added to cart.');
            }).catch(() => {
                delete form.dataset.busy;
                form.dataset.fallback = '1';
                remember();
                form.submit();
            });
        });
    });

    // Desktop sidebar: collapse to an icon rail (remembered per browser),
    // with a floating label when hovering an icon in the collapsed rail.
    const sideBtn = document.getElementById('gcSideToggle');
    const setMin = (on) => {
        document.documentElement.classList.toggle('gc-min', on);
        if (sideBtn) {
            sideBtn.setAttribute('aria-expanded', on ? 'false' : 'true');
            sideBtn.setAttribute('aria-label', on ? 'Expand sidebar' : 'Collapse sidebar');
            sideBtn.title = on ? 'Expand sidebar' : 'Collapse sidebar';
        }
        try { localStorage.setItem('gc_side_min', on ? '1' : '0'); } catch (err) {}
        setTimeout(() => window.dispatchEvent(new Event('resize')), 320);
    };
    if (sideBtn) {
        setMin(document.documentElement.classList.contains('gc-min'));
        sideBtn.addEventListener('click', () => setMin(!document.documentElement.classList.contains('gc-min')));
    }
    const tip = document.createElement('div');
    tip.className = 'gc-side-tip';
    document.body.appendChild(tip);
    document.querySelectorAll('.gc-side [data-tip]').forEach((el) => {
        el.addEventListener('mouseenter', () => {
            if (!document.documentElement.classList.contains('gc-min')) return;
            const r = el.getBoundingClientRect();
            tip.textContent = el.dataset.tip;
            tip.style.top = (r.top + r.height / 2) + 'px';
            tip.style.left = (r.right + 12) + 'px';
            tip.classList.add('is-on');
        });
        el.addEventListener('mouseleave', () => tip.classList.remove('is-on'));
    });
    // Clicking a department in the collapsed rail opens its page instead of an inline list.
    document.querySelectorAll('.gc-side__dept > summary').forEach((sum) => {
        sum.addEventListener('click', (ev) => {
            if (!document.documentElement.classList.contains('gc-min')) return;
            ev.preventDefault();
            const first = sum.parentElement.querySelector('.gc-side__subs a');
            if (first) location.href = first.href;
        });
    });

    // 3D tilt with a moving light on tiles and cards (mouse only).
    if (!reduce && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        document.querySelectorAll('.gc-dept a, .gc-bento__tile, .gc-name-card').forEach((el) => {
            el.classList.add('gc-tilt');
            if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
            el.insertAdjacentHTML('beforeend', '<span class="gc-glare" aria-hidden="true"></span>');
            el.addEventListener('pointermove', (ev) => {
                const r = el.getBoundingClientRect();
                const x = (ev.clientX - r.left) / r.width, y = (ev.clientY - r.top) / r.height;
                el.style.setProperty('--rx', ((0.5 - y) * 10).toFixed(2) + 'deg');
                el.style.setProperty('--ry', ((x - 0.5) * 12).toFixed(2) + 'deg');
                el.style.setProperty('--gx', (x * 100).toFixed(1) + '%');
                el.style.setProperty('--gy', (y * 100).toFixed(1) + '%');
            });
            el.addEventListener('pointerleave', () => {
                el.style.removeProperty('--rx'); el.style.removeProperty('--ry');
            });
        });
    }
})();
</script>
@stack('scripts')
</body>
</html>
