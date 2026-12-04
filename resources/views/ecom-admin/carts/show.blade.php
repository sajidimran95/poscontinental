@extends('ecom-admin.layouts.app')

@php $name = $cart->customer?->displayName() ?? 'Guest visitor'; @endphp

@section('title', 'Cart · '.$name)

@section('actions')
    <a href="{{ route('ecom.admin.carts') }}" class="ea-btn ea-btn-ghost">@include('ecom-admin.partials.icon', ['name' => 'back']) <span class="ea-hide-sm">Carts</span></a>
    @if ($cart->customer)
        <a href="{{ route('ecom.admin.customers.show', $cart->customer->id) }}" class="ea-btn ea-btn-dark">@include('ecom-admin.partials.icon', ['name' => 'users']) <span class="ea-hide-sm">Customer</span></a>
    @endif
@endsection

@section('content')
    <div class="ea-grid-side">
        <section class="ea-card ea-table-card ea-reveal">
            <header class="ea-card-head ea-pad">
                <div><h3>{{ $lines->count() }} {{ \Illuminate\Support\Str::plural('product', $lines->count()) }} in cart</h3><p class="ea-muted">Last change {{ optional($cart->items->max('updated_at') ?? $cart->updated_at)->diffForHumans() }}</p></div>
            </header>
            @if ($lines->isEmpty())
                <p class="ea-empty ea-pad">This cart is empty now.</p>
            @else
                <table class="ea-table ea-table-stack">
                    <thead><tr><th>Product</th><th>Stock</th><th class="ea-r">Price</th><th class="ea-r">Qty</th><th class="ea-r">Total</th></tr></thead>
                    <tbody>
                    @foreach ($lines as $l)
                        <tr>
                            <td data-l="Product">
                                <span class="ea-prod">
                                    <img src="{{ $l->product->image_url }}" alt="" loading="lazy">
                                    <span class="ea-cell-2"><strong>{{ $l->product->name }}</strong><small>{{ $l->product->sku }} · added {{ optional($l->added_at)->diffForHumans() }}</small></span>
                                </span>
                            </td>
                            <td data-l="Stock">
                                @if ($l->unavailable)
                                    <span class="ea-pill ea-pill-red">Not sellable</span>
                                @elseif ($l->product->in_stock)
                                    <span class="ea-pill ea-pill-green">{{ rtrim(rtrim(number_format((float) $l->product->stock, 2), '0'), '.') }} in stock</span>
                                @else
                                    <span class="ea-pill ea-pill-gold">Out of stock</span>
                                @endif
                            </td>
                            <td data-l="Price" class="ea-r">${{ number_format($l->unit_price, 2) }}@if ($l->product->compare)<small class="ea-strike">${{ number_format($l->product->compare, 2) }}</small>@endif</td>
                            <td data-l="Qty" class="ea-r">{{ rtrim(rtrim(number_format($l->quantity, 2), '0'), '.') }}</td>
                            <td data-l="Total" class="ea-r ea-strong">${{ number_format($l->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="ea-totals">
                    <div><span>Subtotal</span><span>${{ number_format($totals['subtotal'], 2) }}</span></div>
                    <div><span>Est. tax</span><span>${{ number_format($totals['tax'], 2) }}</span></div>
                    <div class="ea-total-big"><span>Cart value</span><span>${{ number_format($totals['total'], 2) }}</span></div>
                </div>
            @endif
        </section>

        <section class="ea-card ea-reveal">
            <header class="ea-card-head"><h3>Shopper</h3></header>
            <div class="ea-person">
                <span class="ea-avatar">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
                <div><strong>{{ $name }}</strong><small>{{ $cart->customer ? '#'.$cart->customer->customer_id : 'Not logged in' }}</small></div>
            </div>
            @if ($cart->customer)
                @php $c = $cart->customer; $phone = $c->mobile ?: $c->telephone; $mail = $c->loginEmail(); @endphp
                <dl class="ea-dl">
                    <dt>Email</dt><dd>@if ($mail)<a href="mailto:{{ $mail }}">{{ $mail }}</a>@else — @endif</dd>
                    <dt>Phone</dt><dd>@if ($phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a>@else — @endif</dd>
                    <dt>City</dt><dd>{{ trim(implode(', ', array_filter([$c->city, $c->state]))) ?: '—' }}</dd>
                </dl>
                <p class="ea-muted ea-small">Tip: call or email to help them finish the order.</p>
            @endif
        </section>
    </div>
@endsection
