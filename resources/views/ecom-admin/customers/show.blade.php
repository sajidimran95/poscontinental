@extends('ecom-admin.layouts.app')

@section('title', $customer->displayName())

@section('actions')
    <a href="{{ route('ecom.admin.customers') }}" class="ea-btn ea-btn-ghost">@include('ecom-admin.partials.icon', ['name' => 'back']) <span class="ea-hide-sm">Customers</span></a>
@endsection

@section('content')
    @php $phone = $customer->mobile ?: $customer->telephone; $mail = $customer->loginEmail(); @endphp

    <section class="ea-card ea-profile ea-reveal">
        <div class="ea-person ea-person-lg">
            <span class="ea-avatar ea-avatar-lg">{{ mb_strtoupper(mb_substr($customer->displayName(), 0, 1)) }}</span>
            <div>
                <h2 class="ea-serif">{{ $customer->displayName() }}</h2>
                <small>#{{ $customer->customer_id }}{{ $customer->contact && $customer->contact !== $customer->company_name ? ' · '.$customer->contact : '' }}{{ $customer->web_registered_at ? ' · registered online '.$customer->web_registered_at->format('M j, Y') : '' }}</small>
                <div class="ea-order-pills">
                    @include('ecom-admin.partials.web-status', ['status' => $status])
                    @if ($customer->is_inactive)<span class="ea-tag">Inactive in POS</span>@endif
                    @if ($customer->priceLevel)<span class="ea-tag">Price level: {{ $customer->priceLevel->name ?? $customer->priceLevel->id }}</span>@endif
                </div>
            </div>
        </div>
        <form method="POST" action="{{ route('ecom.admin.customers.status', $customer->id) }}" class="ea-status-btns">
            @csrf
            <span class="ea-muted ea-small">Store access:</span>
            <button name="status" value="approved" @class(['ea-btn ea-btn-sm', 'ea-btn-green' => $status === 'approved', 'ea-btn-ghost' => $status !== 'approved'])>Approve</button>
            <button name="status" value="pending" @class(['ea-btn ea-btn-sm', 'ea-btn-gold' => $status === 'pending', 'ea-btn-ghost' => $status !== 'pending'])>Pending</button>
            <button name="status" value="rejected" @class(['ea-btn ea-btn-sm', 'ea-btn-red' => $status === 'rejected', 'ea-btn-ghost' => $status !== 'rejected'])
                    data-confirm="Reject this wholesale account? They will not be able to check out.">Reject</button>
        </form>
    </section>

    <section class="ea-kpis ea-kpis-sm">
        <div class="ea-kpi"><small>Online orders</small><strong>{{ $stats['orders'] }}</strong></div>
        <div class="ea-kpi"><small>Spent online</small><strong>${{ number_format($stats['total'], 2) }}</strong></div>
        <div class="ea-kpi"><small>Average order</small><strong>${{ number_format($stats['avg'], 2) }}</strong></div>
        <div class="ea-kpi"><small>Last order</small><strong class="ea-kpi-date">{{ $stats['last'] ? $stats['last']->format('M j, Y') : '—' }}</strong></div>
    </section>

    <div class="ea-grid-side">
        <section class="ea-card ea-table-card ea-reveal">
            <header class="ea-card-head ea-pad"><h3>Online orders</h3></header>
            @if ($orders->isEmpty())
                <p class="ea-empty ea-pad">No online orders yet.</p>
            @else
                <table class="ea-table ea-table-stack">
                    <thead><tr><th>Order</th><th>Date</th><th>Items</th><th>Status</th><th class="ea-r">Total</th></tr></thead>
                    <tbody>
                    @foreach ($orders as $o)
                        <tr data-href="{{ route('ecom.admin.orders.show', $o->id) }}" class="ea-row-link">
                            <td data-l="Order"><a class="ea-strong" href="{{ route('ecom.admin.orders.show', $o->id) }}">#{{ $o->order_number }}</a></td>
                            <td data-l="Date">{{ optional($o->created_at)->format('M j, Y') }}</td>
                            <td data-l="Items">{{ $o->lines_count }}</td>
                            <td data-l="Status">@include('ecom-admin.partials.order-status', ['status' => $o->ecom_status])</td>
                            <td data-l="Total" class="ea-r ea-strong">${{ number_format((float) $o->total, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <div class="ea-stack">
            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Contact</h3></header>
                <dl class="ea-dl">
                    <dt>Login email</dt><dd>@if ($mail)<a href="mailto:{{ $mail }}">{{ $mail }}</a>@else — @endif</dd>
                    <dt>Phone</dt><dd>@if ($phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a>@else — @endif</dd>
                    <dt>Address</dt><dd>{{ trim(implode(', ', array_filter([$customer->address, $customer->city, trim($customer->state.' '.$customer->zip_code)]))) ?: '—' }}</dd>
                    <dt>Terms</dt><dd>{{ $customer->paymentTerm?->name ?: '—' }}</dd>
                    <dt>Sales rep</dt><dd>{{ $customer->salesRep?->name ?: '—' }}</dd>
                    <dt>Wishlist</dt><dd>{{ $wishlistCount }} {{ \Illuminate\Support\Str::plural('product', $wishlistCount) }}</dd>
                </dl>
            </section>

            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Cart now</h3>@if ($cart)<a class="ea-link" href="{{ route('ecom.admin.carts.show', $cart->id) }}">View cart →</a>@endif</header>
                @if ($cart)
                    <p><strong>{{ $cart->items_count }}</strong> {{ \Illuminate\Support\Str::plural('product', $cart->items_count) }} · {{ rtrim(rtrim(number_format((float) $cart->qty_sum, 2), '0'), '.') }} units <span class="ea-muted">· {{ optional($cart->updated_at)->diffForHumans() }}</span></p>
                @else
                    <p class="ea-muted">Cart is empty.</p>
                @endif
            </section>

            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Licenses &amp; certificates</h3></header>
                @forelse ($licenses as $lic)
                    <div class="ea-file">
                        @include('ecom-admin.partials.icon', ['name' => 'file'])
                        <span class="ea-cell-2">
                            <strong>{{ $lic->displayLabel() }}</strong>
                            <small>{{ $lic->certificate_number ?: 'No number' }}{{ $lic->expires_at ? ' · expires '.$lic->expires_at->format('M j, Y') : '' }}@if ($lic->expires_at && $lic->expires_at->isPast()) · <b class="ea-red">expired</b>@endif</small>
                        </span>
                        @if ($lic->file_path)
                            <a class="ea-btn ea-btn-ghost ea-btn-sm" href="{{ route('ecom.admin.customers.license', [$customer->id, $lic->id]) }}" target="_blank" rel="noopener">Open</a>
                        @endif
                    </div>
                @empty
                    <p class="ea-muted">No documents uploaded.</p>
                @endforelse
            </section>

            @if ($customer->shippingAddresses->isNotEmpty())
                <section class="ea-card ea-reveal">
                    <header class="ea-card-head"><h3>Ship-to addresses</h3></header>
                    @foreach ($customer->shippingAddresses as $a)
                        <address class="ea-address ea-address-sm">
                            <strong>{{ $a->name ?? $a->ship_to_name ?? 'Address' }}</strong>@if ($a->is_primary ?? false) <span class="ea-tag">Primary</span>@endif<br>
                            {{ trim(implode(', ', array_filter([$a->address ?? $a->address_line_1 ?? null, $a->city ?? null, trim(($a->state ?? '').' '.($a->zip_code ?? ''))]))) }}
                        </address>
                    @endforeach
                </section>
            @endif
        </div>
    </div>
@endsection
