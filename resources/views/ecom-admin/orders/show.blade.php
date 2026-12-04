@extends('ecom-admin.layouts.app')

@section('title', 'Order #'.$order->order_number)

@section('actions')
    <a href="{{ route('ecom.admin.orders') }}" class="ea-btn ea-btn-ghost">@include('ecom-admin.partials.icon', ['name' => 'back']) <span class="ea-hide-sm">Orders</span></a>
@endsection

@section('content')
    @php
        $flow = ['placed', 'confirmed', 'processing', 'ready', 'shipped', 'delivered'];
        $pos = array_search($status, $flow, true);
        $customer = $order->customer;
        $shipCity = trim(implode(', ', array_filter([$order->ship_to_city, trim($order->ship_to_state.' '.$order->ship_to_zip)])));
    @endphp

    <section class="ea-card ea-order-head ea-reveal">
        <div class="ea-order-title">
            <div>
                <p class="ea-eyebrow">Online order · {{ optional($order->created_at)->format('M j, Y g:i A') }}</p>
                <h2 class="ea-serif">#{{ $order->order_number }}</h2>
            </div>
            <div class="ea-order-pills">
                @include('ecom-admin.partials.order-status', ['status' => $status])
                <span class="ea-tag" title="POS sales order status (read-only)">POS: {{ $order->status }}</span>
                @if ($order->invoice)<span class="ea-tag ea-tag-green">Invoice #{{ $order->invoice->invoice_number }} · {{ $order->invoice->status }}</span>@endif
            </div>
        </div>

        @if ($status === 'cancelled')
            <div class="ea-flash ea-flash-err">This order is cancelled online. Cancel or void the POS sales order in the POS if it should not ship.</div>
        @else
            <ol class="ea-steps" aria-label="Order progress">
                @foreach ($flow as $i => $step)
                    <li @class(['is-done' => $pos !== false && $i < $pos, 'is-now' => $pos === $i])>
                        <span class="ea-step-dot">@if ($pos !== false && $i < $pos)@include('ecom-admin.partials.icon', ['name' => 'check'])@else{{ $i + 1 }}@endif</span>
                        <span class="ea-step-t">{{ $statuses[$step] }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        <form method="POST" action="{{ route('ecom.admin.orders.status', $order->id) }}" class="ea-status-form">
            @csrf
            <label class="ea-field">
                <span>Update online status</span>
                <select name="status" class="ea-input ea-select">
                    @foreach ($statuses as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="ea-field ea-grow">
                <span>Message to customer <small class="ea-muted">(optional, shows on their tracking page)</small></span>
                <input type="text" name="message" maxlength="500" class="ea-input" placeholder="e.g. Delivery Tuesday morning">
            </label>
            <button class="ea-btn ea-btn-red" type="submit">Save status</button>
        </form>
    </section>

    <div class="ea-grid-side">
        <div class="ea-stack">
            <section class="ea-card ea-table-card ea-reveal">
                <header class="ea-card-head ea-pad"><h3>Items ({{ $order->lines->count() }})</h3></header>
                <table class="ea-table ea-table-stack">
                    <thead><tr><th>Product</th><th class="ea-r">Price</th><th class="ea-r">Qty</th><th class="ea-r">Shipped</th><th class="ea-r">Total</th></tr></thead>
                    <tbody>
                    @foreach ($order->lines as $line)
                        <tr>
                            <td data-l="Product">
                                <span class="ea-prod">
                                    <img src="{{ $line->item ? \App\Support\Store\StoreCatalog::imageUrl($line->item) : asset('img/default.png') }}" alt="" loading="lazy">
                                    <span class="ea-cell-2"><strong>{{ $line->description ?: $line->item_code }}</strong><small>{{ $line->item_code }}{{ $line->uom ? ' · '.$line->uom : '' }}</small></span>
                                </span>
                            </td>
                            <td data-l="Price" class="ea-r">${{ number_format((float) $line->price, 2) }}</td>
                            <td data-l="Qty" class="ea-r">{{ rtrim(rtrim(number_format((float) $line->qty_ordered, 2), '0'), '.') }}</td>
                            <td data-l="Shipped" class="ea-r">{{ rtrim(rtrim(number_format((float) $line->qty_shipped, 2), '0'), '.') }}</td>
                            <td data-l="Total" class="ea-r ea-strong">${{ number_format((float) $line->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="ea-totals">
                    <div><span>Subtotal</span><span>${{ number_format((float) $order->subtotal, 2) }}</span></div>
                    @if ((float) $order->trade_discount)<div><span>Discount</span><span>−${{ number_format((float) $order->trade_discount, 2) }}</span></div>@endif
                    @if ((float) $order->freight)<div><span>Freight</span><span>${{ number_format((float) $order->freight, 2) }}</span></div>@endif
                    <div><span>Tax</span><span>${{ number_format((float) $order->tax, 2) }}</span></div>
                    <div class="ea-total-big"><span>Total</span><span>${{ number_format((float) $order->total, 2) }}</span></div>
                </div>
            </section>

            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Timeline</h3>@if ($trackUrl)<a class="ea-link" href="{{ $trackUrl }}" target="_blank" rel="noopener">Customer tracking page →</a>@endif</header>
                <ol class="ea-timeline">
                    @forelse (array_reverse($meta?->timeline ?? []) as $t)
                        <li>
                            <span class="ea-tl-dot ea-tone-{{ \App\Support\EcomAdmin\EcomOrderStatus::tone($t['status'] ?? null) }}"></span>
                            <div><strong>{{ $t['label'] ?? '' }}</strong><small>{{ $t['at'] ?? '' }}{{ ($t['by'] ?? '') === 'admin' ? ' · by staff' : '' }}</small></div>
                        </li>
                    @empty
                        <li><span class="ea-tl-dot"></span><div><strong>Order placed online</strong><small>{{ optional($order->created_at)->format('M j, Y g:i A') }}</small></div></li>
                    @endforelse
                </ol>
            </section>
        </div>

        <div class="ea-stack">
            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Customer</h3>@if ($customer)<a class="ea-link" href="{{ route('ecom.admin.customers.show', $customer->id) }}">Profile →</a>@endif</header>
                @if ($customer)
                    <div class="ea-person">
                        <span class="ea-avatar">{{ mb_strtoupper(mb_substr($customer->displayName(), 0, 1)) }}</span>
                        <div><strong>{{ $customer->displayName() }}</strong><small>#{{ $customer->customer_id }}{{ $customer->contact && $customer->contact !== $customer->company_name ? ' · '.$customer->contact : '' }}</small></div>
                    </div>
                @endif
                <dl class="ea-dl">
                    <dt>Email</dt><dd>@if ($meta?->email)<a href="mailto:{{ $meta->email }}">{{ $meta->email }}</a>@else — @endif</dd>
                    <dt>Phone</dt><dd>@if ($meta?->phone ?: $order->ship_to_phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $meta?->phone ?: $order->ship_to_phone) }}">{{ $meta?->phone ?: $order->ship_to_phone }}</a>@else — @endif</dd>
                    <dt>Payment</dt><dd>{{ $order->paymentTerm?->name ?: (($meta?->payment_method ?? 'cod') === 'cod' ? 'Pay on delivery' : strtoupper((string) $meta?->payment_method)) }}</dd>
                    @if ($order->salesRep)<dt>Sales rep</dt><dd>{{ $order->salesRep->name }}</dd>@endif
                </dl>
            </section>

            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Ship to</h3></header>
                <address class="ea-address">
                    <strong>{{ $order->ship_to_name ?: $customer?->displayName() }}</strong><br>
                    {{ $order->ship_to_address ?: '—' }}<br>
                    {{ $shipCity }}
                </address>
                @if (filled($order->comments))
                    <p class="ea-note"><small>Order note</small>{{ $order->comments }}</p>
                @endif
            </section>

            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Internal note</h3></header>
                <form method="POST" action="{{ route('ecom.admin.orders.note', $order->id) }}" class="ea-form">
                    @csrf
                    <textarea name="admin_note" rows="3" maxlength="2000" class="ea-input" placeholder="Only staff see this note.">{{ old('admin_note', $meta?->admin_note) }}</textarea>
                    <button class="ea-btn ea-btn-dark" type="submit">Save note</button>
                </form>
            </section>
        </div>
    </div>
@endsection
