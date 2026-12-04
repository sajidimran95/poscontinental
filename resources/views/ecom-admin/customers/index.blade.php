@extends('ecom-admin.layouts.app')

@section('title', 'Customers')

@section('content')
    <p class="ea-intro">Retailers who use the online store: registered online, have a store login, or ordered online. Approve an account here to unlock checkout.</p>

    <div class="ea-tabs" role="tablist">
        @foreach (['all' => 'All', 'pending' => 'Pending approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'buyers' => 'Ordered online'] as $key => $label)
            <a role="tab" href="{{ route('ecom.admin.customers', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $filters['q'] ?: null])) }}" @class(['ea-tab', 'is-on' => $filters['status'] === $key])>{{ $label }} <b>{{ $counts[$key] ?? 0 }}</b></a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('ecom.admin.customers') }}" class="ea-toolbar">
        @if ($filters['status'] !== 'all')<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
        <label class="ea-search">
            @include('ecom-admin.partials.icon', ['name' => 'search'])
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Store name, contact, number, email, phone" class="ea-input" aria-label="Search customers">
        </label>
        <button class="ea-btn ea-btn-dark" type="submit">Search</button>
        @if ($filters['q'] !== '')<a class="ea-link" href="{{ route('ecom.admin.customers', array_filter(['status' => $filters['status'] === 'all' ? null : $filters['status']])) }}">Clear</a>@endif
    </form>

    @if ($customers->isEmpty())
        <div class="ea-card ea-empty-card">
            @include('ecom-admin.partials.icon', ['name' => 'users'])
            <h3>No customers found</h3>
        </div>
    @else
        <div class="ea-card ea-table-card">
            <table class="ea-table ea-table-stack">
                <thead><tr><th>Customer</th><th>Contact</th><th>Store access</th><th class="ea-r">Online orders</th><th class="ea-r">Spent online</th><th>Last order</th><th>Cart</th><th></th></tr></thead>
                <tbody>
                @foreach ($customers as $c)
                    @php $st = \App\Http\Controllers\EcomAdmin\EcomAdminCustomerController::statusOf($c); @endphp
                    <tr data-href="{{ route('ecom.admin.customers.show', $c->id) }}" class="ea-row-link">
                        <td data-l="Customer">
                            <span class="ea-person ea-person-sm">
                                <span class="ea-avatar ea-avatar-sm">{{ mb_strtoupper(mb_substr($c->displayName(), 0, 1)) }}</span>
                                <span class="ea-cell-2"><a href="{{ route('ecom.admin.customers.show', $c->id) }}" class="ea-strong">{{ $c->displayName() }}</a><small>#{{ $c->customer_id }}{{ $c->city ? ' · '.$c->city.($c->state ? ', '.$c->state : '') : '' }}</small></span>
                            </span>
                        </td>
                        <td data-l="Contact"><span class="ea-cell-2"><span>{{ $c->loginEmail() ?: '—' }}</span><small>{{ $c->mobile ?: $c->telephone }}</small></span></td>
                        <td data-l="Store access">@include('ecom-admin.partials.web-status', ['status' => $st])@if ($c->is_inactive)<span class="ea-tag">Inactive in POS</span>@endif</td>
                        <td data-l="Online orders" class="ea-r">{{ (int) $c->ecom_orders_count }}</td>
                        <td data-l="Spent online" class="ea-r ea-strong">${{ number_format((float) $c->ecom_orders_total, 2) }}</td>
                        <td data-l="Last order">{{ $c->ecom_last_order_at ? \Illuminate\Support\Carbon::parse($c->ecom_last_order_at)->format('M j, Y') : '—' }}</td>
                        <td data-l="Cart">@if ((float) $c->cart_qty > 0)<span class="ea-pill ea-pill-navy">{{ rtrim(rtrim(number_format((float) $c->cart_qty, 2), '0'), '.') }} units</span>@else <span class="ea-muted">—</span> @endif</td>
                        <td data-l="" class="ea-r">
                            @if ($st !== 'approved')
                                <form method="POST" action="{{ route('ecom.admin.customers.status', $c->id) }}" class="ea-inline">
                                    @csrf
                                    <input type="hidden" name="status" value="approved">
                                    <button class="ea-btn ea-btn-sm ea-btn-green" type="submit">Approve</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @include('ecom-admin.partials.pagination', ['paginator' => $customers])
    @endif
@endsection
