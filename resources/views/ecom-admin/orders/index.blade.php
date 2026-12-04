@extends('ecom-admin.layouts.app')

@section('title', 'Orders')

@section('actions')
    <a href="{{ route('ecom.admin.orders.export', request()->query()) }}" class="ea-btn ea-btn-ghost">@include('ecom-admin.partials.icon', ['name' => 'download']) <span class="ea-hide-sm">Export CSV</span></a>
@endsection

@section('content')
    @php
        $tabs = ['all' => 'All', 'open' => 'Open'] + $statuses;
        $tabCount = function ($key) use ($counts) {
            if ($key === 'all') return (int) $counts->sum();
            if ($key === 'open') return (int) collect(\App\Support\EcomAdmin\EcomOrderStatus::open())->sum(fn ($s) => $counts[$s] ?? 0);
            return (int) ($counts[$key] ?? 0);
        };
    @endphp

    <div class="ea-tabs" role="tablist">
        @foreach ($tabs as $key => $label)
            <a role="tab" href="{{ route('ecom.admin.orders', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $filters['q'] ?: null, 'range' => $filters['range'] !== 'all' ? $filters['range'] : null, 'from' => $filters['range'] === 'custom' ? $filters['from'] : null, 'to' => $filters['range'] === 'custom' ? $filters['to'] : null])) }}"
               @class(['ea-tab', 'is-on' => $filters['status'] === $key]) aria-selected="{{ $filters['status'] === $key ? 'true' : 'false' }}">
                {{ $label }} <b>{{ $tabCount($key) }}</b>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('ecom.admin.orders') }}" class="ea-toolbar">
        @if ($filters['status'] !== 'all')<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
        <label class="ea-search">
            @include('ecom-admin.partials.icon', ['name' => 'search'])
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Order #, customer, email, phone" class="ea-input" aria-label="Search orders">
        </label>
        <select name="range" class="ea-input ea-select" aria-label="Date" onchange="this.form.submit()">
            @foreach (['all' => 'Any date', 'today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'year' => 'This year'] as $k => $l)
                <option value="{{ $k }}" @selected($filters['range'] === $k)>{{ $l }}</option>
            @endforeach
            @if ($filters['range'] === 'custom')<option value="custom" selected>{{ $filters['from'] }} – {{ $filters['to'] }}</option>@endif
        </select>
        <button class="ea-btn ea-btn-dark" type="submit">Search</button>
        @if ($filters['q'] !== '' || $filters['range'] !== 'all')
            <a class="ea-link" href="{{ route('ecom.admin.orders', array_filter(['status' => $filters['status'] === 'all' ? null : $filters['status']])) }}">Clear</a>
        @endif
    </form>

    @if ($orders->isEmpty())
        <div class="ea-card ea-empty-card">
            @include('ecom-admin.partials.icon', ['name' => 'bag'])
            <h3>No orders found</h3>
            <p class="ea-muted">Online orders show here as soon as a customer checks out on the store.</p>
        </div>
    @else
        <div class="ea-card ea-table-card">
            <table class="ea-table ea-table-stack">
                <thead>
                <tr>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Items</th>
                    <th>Online status</th>
                    <th>POS</th>
                    <th class="ea-r">Total</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($orders as $o)
                    <tr data-href="{{ route('ecom.admin.orders.show', $o->id) }}" class="ea-row-link">
                        <td data-l="Order"><a href="{{ route('ecom.admin.orders.show', $o->id) }}" class="ea-strong">#{{ $o->order_number }}</a></td>
                        <td data-l="Customer">
                            <span class="ea-cell-2"><strong>{{ $o->customer?->displayName() ?? $o->ship_to_name ?? '—' }}</strong><small>{{ $o->customer?->customer_id }}{{ $o->meta_email ? ' · '.$o->meta_email : '' }}</small></span>
                        </td>
                        <td data-l="Date"><span class="ea-cell-2"><span>{{ optional($o->created_at)->format('M j, Y') }}</span><small>{{ optional($o->created_at)->format('g:i A') }}</small></span></td>
                        <td data-l="Items">{{ $o->lines_count }}</td>
                        <td data-l="Online status">@include('ecom-admin.partials.order-status', ['status' => $o->ecom_status])</td>
                        <td data-l="POS"><span class="ea-tag">{{ $o->status }}</span>@if ($o->invoice)<span class="ea-tag ea-tag-green">Inv #{{ $o->invoice->invoice_number }}</span>@endif</td>
                        <td data-l="Total" class="ea-r ea-strong">${{ number_format((float) $o->total, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @include('ecom-admin.partials.pagination', ['paginator' => $orders])
    @endif
@endsection
