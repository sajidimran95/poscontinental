@extends('store.layouts.store')
@section('title', 'My Account')
@section('content')
@php
    $badge = match($approval) {
        'pending' => 'bg-amber-100 text-amber-900 border-amber-200',
        'rejected' => 'bg-rose-100 text-rose-900 border-rose-200',
        default => 'bg-emerald-100 text-emerald-900 border-emerald-200',
    };
    $first = $first_name;
    $company = trim((string) ($contact->company_name ?? ''));
    $displayName = $company !== '' ? $company : ($contact->contact ?: $first);
    $initial = strtoupper(mb_substr($displayName, 0, 1));
    $links = [
        ['Orders', 'View & track wholesale orders', route('ecommerce.account.orders'), 'M4 6h12l-1 10H5L4 6z M8 6V4a2 2 0 014 0v2'],
        ['Licenses', 'Upload & manage state licenses', route('ecommerce.account.licenses'), 'M6 3h7l3 3v10a1 1 0 01-1 1H6a1 1 0 01-1-1V4a1 1 0 011-1z M13 3v3h3'],
        ['Profile', 'Business & contact details', route('ecommerce.account.profile'), 'M8 3a3 3 0 110 6 3 3 0 010-6z M3 14c1.5-2.5 8.5-2.5 10 0'],
        ['Addresses', 'Shipping & billing locations', route('ecommerce.account.addresses'), 'M8 14s5-4.2 5-7.2A5 5 0 003 6.8C3 9.8 8 14 8 14z M8 7a1.6 1.6 0 110-3.2A1.6 1.6 0 018 7z'],
        ['Wishlist', 'Saved products for later', route('ecommerce.wishlist'), 'M8 13.5S3 10.2 3 6.8A2.8 2.8 0 018 4.6 2.8 2.8 0 0113 6.8C13 10.2 8 13.5 8 13.5z'],
        ['Quick Order', 'Reorder by SKU / item code', route('ecommerce.quick_order'), 'M8 2v7M5 6l3 3 3-3 M3 12h10'],
        ['Order Lists', 'Saved lists for one-click restock', route('ecommerce.lists'), 'M6 4h8M6 8h8M6 12h8 M2.5 4h.01M2.5 8h.01M2.5 12h.01'],
        ['Password', 'Update account security', route('ecommerce.account.password'), 'M3 7h10v7a1.5 1.5 0 01-1.5 1.5h-7A1.5 1.5 0 013 14V7z M5.5 7V5a2.5 2.5 0 015 0v2'],
    ];
@endphp

<style>
    .ecom-dash-hero {
        position: relative;
        overflow: hidden;
        border-radius: 20px;
        background:
            radial-gradient(ellipse 80% 120% at 100% 0%, rgba(200,16,46,.35), transparent 55%),
            linear-gradient(135deg, #0a1a33 0%, #1d3f75 48%, #0a1a33 100%);
        color: #fff;
        padding: 1.75rem 1.75rem 1.6rem;
        box-shadow: 0 18px 40px rgba(28, 8, 8, .18);
    }
    .ecom-dash-hero::after {
        content: '';
        position: absolute;
        inset: auto -10% -40% 40%;
        height: 160%;
        background: radial-gradient(circle, rgba(255,255,255,.06), transparent 60%);
        pointer-events: none;
    }
    .ecom-dash-avatar {
        width: 56px; height: 56px; border-radius: 16px;
        display: inline-flex; align-items: center; justify-content: center;
        font-weight: 800; font-size: 1.35rem; letter-spacing: -.02em;
        background: #c8102e; color: #fff;
        box-shadow: 0 8px 20px rgba(200,16,46,.35);
        flex-shrink: 0;
    }
    .ecom-dash-tile {
        display: flex; flex-direction: column; gap: .55rem;
        height: 100%;
        padding: 1.15rem 1.15rem 1.05rem;
        border-radius: 16px;
        border: 1px solid #e4e8ef;
        background: #fff;
        text-decoration: none;
        color: inherit;
        transition: border-color .15s, box-shadow .15s, transform .15s;
    }
    .ecom-dash-tile:hover {
        border-color: #c9d6ea;
        box-shadow: 0 10px 28px rgba(28, 8, 8, .08);
        transform: translateY(-2px);
    }
    .ecom-dash-tile__icon {
        width: 42px; height: 42px; border-radius: 12px;
        display: inline-flex; align-items: center; justify-content: center;
        background: #eaf0f8; color: #c8102e;
    }
    .ecom-dash-order {
        display: grid;
        grid-template-columns: minmax(0,1.4fr) minmax(0,.9fr) minmax(0,.7fr) auto auto;
        gap: 1rem;
        align-items: center;
        padding: 1rem 1.15rem;
        border-bottom: 1px solid #e7ebf1;
    }
    .ecom-dash-order:last-child { border-bottom: 0; }
</style>

@include('store.partials.page_hero', ['deskOnly' => true, 'eyebrow' => 'Account', 'title' => 'My account', 'img' => 2, 'crumbs' => [['Account', null]], 'sub' => 'Orders, licenses and account settings for your business.'])
<div class="ecom-acc max-w-5xl mx-auto px-4 py-10 lg:py-10">
    {{-- Mobile app home --}}
    <div class="ecom-acc-mobile-only">
        <div class="ecom-acc-hero">
            <div class="flex items-center gap-3">
                <div class="ecom-dash-avatar" style="width:48px;height:48px;border-radius:14px;font-size:1.15rem">{{ $initial }}</div>
                <div class="min-w-0">
                    <div class="ecom-acc-hero__name">Hello, {{ $first }}</div>
                    <div class="ecom-acc-hero__meta flex flex-wrap items-center gap-2">
                        <span class="inline-flex rounded-full border px-2.5 py-1 text-[11px] font-bold {{ $badge }}">
                            {{ \App\Support\Store\WholesaleAccount::label($approval) }}
                        </span>
                        @if($contact->email)
                            <span class="truncate">{{ $contact->email }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @if($approval === 'pending')
            <div class="ecom-acc-banner border border-amber-200 bg-amber-50 text-amber-950">
                Approval pending.
                <a href="{{ route('ecommerce.account.licenses') }}" class="font-bold underline">Upload licenses</a>
            </div>
        @endif

        <div class="ecom-acc-section">Account</div>
        <div class="ecom-acc-list">
            @foreach($links as [$label, $hint, $url, $path])
                <a href="{{ $url }}">
                    <span class="ecom-acc-list__icon" aria-hidden="true">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 16 16"><path d="{{ $path }}"/></svg>
                    </span>
                    <span>{{ $label }}</span>
                    <span class="ecom-acc-list__chev">›</span>
                </a>
            @endforeach
            <form action="{{ route('ecommerce.logout', absolute: false) }}" method="post" class="ecom-acc-list__danger">
                @csrf
                <button type="submit">
                    <span class="ecom-acc-list__icon" aria-hidden="true">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 16 16"><path d="M6 4H4v8h2M9 8h5M12 5l3 3-3 3"/></svg>
                    </span>
                    <span>Logout</span>
                    <span class="ecom-acc-list__chev">›</span>
                </button>
            </form>
        </div>

        <div class="ecom-acc-section">Recent orders</div>
        <div class="ecom-acc-list">
            @forelse($orders as $order)
                <a href="{{ route('ecommerce.account.orders.show', $order) }}" class="ecom-acc-order" style="text-decoration:none;color:inherit">
                    <div class="ecom-acc-order__row">
                        <span class="font-bold text-[15px]">{{ $order->order_number }}</span>
                        <span class="font-bold tabular-nums text-[15px]">${{ number_format($order->total, 2) }}</span>
                    </div>
                    <div class="text-[12px] text-black/45">
                        {{ optional($order->order_date)->toFormattedDateString() }}
                        @if($order->status)
                            · {{ $order->status }}
                        @endif
                    </div>
                </a>
            @empty
                <div class="px-4 py-6 text-sm text-black/45 text-center">No orders yet.</div>
            @endforelse
        </div>
        @if($orders->count())
            <div class="px-4 pb-4">
                <a href="{{ route('ecommerce.account.orders') }}" class="block text-center text-sm font-bold text-brand py-2">View all orders</a>
            </div>
        @endif
    </div>

    {{-- Desktop dashboard --}}
    <div class="ecom-acc-desktop-only space-y-8">
        <section class="ecom-dash-hero">
            <div class="relative z-[1] flex flex-wrap items-center justify-between gap-5">
                <div class="flex items-center gap-4 min-w-0">
                    <div class="ecom-dash-avatar">{{ $initial }}</div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold tracking-[0.18em] uppercase text-white/55 mb-1">My account</p>
                        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight truncate">Hello, {{ $first }}</h1>
                        <p class="mt-1 text-sm text-white/70 truncate">
                            @if($company !== '')
                                <span class="text-white/90 font-medium">{{ $company }}</span>
                                @if($contact->email) <span class="text-white/40 mx-1">·</span> @endif
                            @endif
                            @if($contact->email)
                                {{ $contact->email }}
                            @endif
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex rounded-full border px-3 py-1.5 text-xs font-bold {{ $badge }}">
                        {{ \App\Support\Store\WholesaleAccount::label($approval) }}
                    </span>
                    <a href="{{ route('ecommerce.account.orders') }}" class="inline-flex items-center rounded-full bg-white text-[#0a1a33] px-4 py-1.5 text-xs font-bold hover:bg-[#eaf0f8] transition">
                        Order history
                    </a>
                </div>
            </div>
        </section>

        @if($approval === 'pending')
            <div class="rounded-2xl border border-amber-200 bg-amber-50 text-amber-950 text-sm p-4 flex flex-wrap items-center justify-between gap-3">
                <span>Wholesale approval pending — checkout unlocks after admin review.</span>
                <a href="{{ route('ecommerce.account.licenses') }}" class="font-bold underline shrink-0">Upload licenses</a>
            </div>
        @elseif($approval === 'rejected')
            <div class="rounded-2xl border border-rose-200 bg-rose-50 text-rose-950 text-sm p-4">
                Wholesale account was not approved. Please update licenses or contact support.
            </div>
        @endif

        <section>
            <div class="flex items-end justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-lg font-extrabold tracking-tight">Quick links</h2>
                    <p class="text-sm text-black/45 mt-0.5">Manage orders, account, and ordering tools</p>
                </div>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                @foreach($links as [$label, $hint, $url, $path])
                    <a href="{{ $url }}" class="ecom-dash-tile">
                        <span class="ecom-dash-tile__icon" aria-hidden="true">
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 16 16"><path d="{{ $path }}"/></svg>
                        </span>
                        <span>
                            <span class="block font-bold text-[15px]">{{ $label }}</span>
                            <span class="block text-[12px] text-black/45 mt-0.5 leading-snug">{{ $hint }}</span>
                        </span>
                    </a>
                @endforeach
                <form action="{{ route('ecommerce.logout', absolute: false) }}" method="post" class="h-full">
                    @csrf
                    <button type="submit" class="ecom-dash-tile w-full text-left cursor-pointer">
                        <span class="ecom-dash-tile__icon" style="background:#eaf0f8;color:#c8102e" aria-hidden="true">
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 16 16"><path d="M6 4H4v8h2M9 8h5M12 5l3 3-3 3"/></svg>
                        </span>
                        <span>
                            <span class="block font-bold text-[15px]">Logout</span>
                            <span class="block text-[12px] text-black/45 mt-0.5 leading-snug">Sign out of this device</span>
                        </span>
                    </button>
                </form>
            </div>
        </section>

        <section>
            <div class="flex items-end justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-lg font-extrabold tracking-tight">Recent orders</h2>
                    <p class="text-sm text-black/45 mt-0.5">Your latest wholesale purchases</p>
                </div>
                @if($orders->count())
                    <a href="{{ route('ecommerce.account.orders') }}" class="text-sm font-bold text-brand hover:underline shrink-0">View all</a>
                @endif
            </div>

            <div class="rounded-2xl border border-[#e4e8ef] bg-white overflow-hidden shadow-[0_8px_24px_rgba(28,8,8,.04)]">
                @forelse($orders as $order)
                    @php
                        $status = strtoupper(trim((string) $order->status));
                        $statusClass = match(true) {
                            in_array($status, ['NEW', 'OPEN'], true) => 'bg-sky-50 text-sky-800 border-sky-100',
                            in_array($status, ['INVOICED', 'COMPLETED', 'CLOSED'], true) => 'bg-emerald-50 text-emerald-800 border-emerald-100',
                            in_array($status, ['VOID', 'CANCELLED', 'CANCELED'], true) => 'bg-rose-50 text-rose-800 border-rose-100',
                            default => 'bg-stone-50 text-stone-700 border-stone-100',
                        };
                    @endphp
                    <div class="ecom-dash-order">
                        <div class="min-w-0">
                            <div class="font-bold text-[15px] truncate">{{ $order->order_number }}</div>
                        </div>
                        <div class="text-sm text-black/50">
                            {{ optional($order->order_date)->format('M j, Y') }}
                        </div>
                        <div>
                            @if($order->status)
                                <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-bold {{ $statusClass }}">
                                    {{ $order->status }}
                                </span>
                            @endif
                        </div>
                        <div class="font-extrabold tabular-nums text-[15px] justify-self-end">
                            ${{ number_format($order->total, 2) }}
                        </div>
                        <a href="{{ route('ecommerce.account.orders.show', $order) }}"
                           class="inline-flex items-center justify-center rounded-lg border border-[#e4e8ef] px-3 py-1.5 text-xs font-bold text-brand hover:border-brand hover:bg-[#eaf0f8] transition">
                            View
                        </a>
                    </div>
                @empty
                    <div class="px-6 py-12 text-center">
                        <div class="mx-auto mb-3 h-12 w-12 rounded-2xl bg-[#eaf0f8] text-brand flex items-center justify-center">
                            <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 16 16"><path d="M4 6h12l-1 10H5L4 6z M8 6V4a2 2 0 014 0v2"/></svg>
                        </div>
                        <p class="font-bold text-[15px]">No orders yet</p>
                        <p class="text-sm text-black/45 mt-1 mb-4">Browse the catalog and place your first wholesale order.</p>
                        <a href="{{ route('ecommerce.shop') }}" class="inline-flex rounded-lg bg-brand text-white px-4 py-2 text-sm font-bold hover:bg-brandDark">Shop now</a>
                    </div>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
