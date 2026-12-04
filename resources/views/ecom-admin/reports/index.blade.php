@extends('ecom-admin.layouts.app')

@section('title', 'Sales report')

@section('actions')
    <a href="{{ route('ecom.admin.reports.export', ['from' => $filters['from'], 'to' => $filters['to']]) }}" class="ea-btn ea-btn-ghost">@include('ecom-admin.partials.icon', ['name' => 'download']) <span class="ea-hide-sm">Export CSV</span></a>
@endsection

@section('content')
    @include('ecom-admin.partials.range', ['action' => route('ecom.admin.reports'), 'filters' => $filters])

    <p class="ea-intro">Online store orders from <b>{{ \Illuminate\Support\Carbon::parse($filters['from'])->format('M j, Y') }}</b> to <b>{{ \Illuminate\Support\Carbon::parse($filters['to'])->format('M j, Y') }}</b>. Cancelled online orders are left out of sales.</p>

    <section class="ea-kpis">
        <div class="ea-kpi ea-kpi-feature ea-reveal">
            <small>Revenue</small>
            <strong data-count="{{ $summary['revenue'] }}" data-money>${{ number_format($summary['revenue'], 2) }}</strong>
            @if ($summary['change'] !== null)
                <em @class(['ea-delta', 'is-up' => $summary['change'] >= 0, 'is-down' => $summary['change'] < 0])>{{ $summary['change'] >= 0 ? '▲' : '▼' }} {{ number_format(abs($summary['change']), 1) }}% vs previous period</em>
            @else
                <em>No sales in the previous period</em>
            @endif
        </div>
        <div class="ea-kpi ea-reveal" style="--d:.05s"><small>Orders</small><strong data-count="{{ $summary['orders'] }}">{{ number_format($summary['orders']) }}</strong><em>{{ $summary['cancelled'] }} cancelled</em></div>
        <div class="ea-kpi ea-reveal" style="--d:.1s"><small>Average order</small><strong>${{ number_format($summary['aov'], 2) }}</strong><em>Tax ${{ number_format($summary['tax'], 2) }}</em></div>
        <div class="ea-kpi ea-reveal" style="--d:.15s"><small>Units sold</small><strong data-count="{{ $summary['units'] }}">{{ number_format($summary['units']) }}</strong><em>{{ $summary['customers'] }} {{ \Illuminate\Support\Str::plural('customer', $summary['customers']) }}</em></div>
    </section>

    <section class="ea-card ea-reveal">
        <header class="ea-card-head"><div><h3>{{ $monthly ? 'Sales by month' : 'Sales by day' }}</h3></div></header>
        @include('ecom-admin.partials.bars', ['series' => $daily])
    </section>

    <div class="ea-grid-2">
        <section class="ea-card ea-table-card ea-reveal">
            <header class="ea-card-head ea-pad"><h3>Top products</h3></header>
            @if ($products->isEmpty())
                <p class="ea-empty ea-pad">No sales in this period.</p>
            @else
                @php $pmax = max(1, (float) $products->max('amount')); @endphp
                <table class="ea-table ea-table-stack">
                    <thead><tr><th>#</th><th>Product</th><th class="ea-r">Qty</th><th class="ea-r">Revenue</th></tr></thead>
                    <tbody>
                    @foreach ($products as $i => $p)
                        <tr>
                            <td data-l="#">{{ $i + 1 }}</td>
                            <td data-l="Product">
                                <span class="ea-cell-2"><strong>{{ $p->description ?: $p->item_code }}</strong><small>{{ $p->item_code }} · {{ (int) $p->orders }} {{ \Illuminate\Support\Str::plural('order', (int) $p->orders) }}</small></span>
                                <span class="ea-meter"><span style="width: {{ round((float) $p->amount / $pmax * 100, 1) }}%"></span></span>
                            </td>
                            <td data-l="Qty" class="ea-r">{{ rtrim(rtrim(number_format((float) $p->qty, 2), '0'), '.') }}</td>
                            <td data-l="Revenue" class="ea-r ea-strong">${{ number_format((float) $p->amount, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <div class="ea-stack">
            <section class="ea-card ea-table-card ea-reveal">
                <header class="ea-card-head ea-pad"><h3>Top customers</h3></header>
                @if ($customers->isEmpty())
                    <p class="ea-empty ea-pad">No sales in this period.</p>
                @else
                    <table class="ea-table ea-table-stack">
                        <thead><tr><th>Customer</th><th class="ea-r">Orders</th><th class="ea-r">Revenue</th></tr></thead>
                        <tbody>
                        @foreach ($customers as $c)
                            <tr @if ($c->id) data-href="{{ route('ecom.admin.customers.show', $c->id) }}" class="ea-row-link" @endif>
                                <td data-l="Customer"><span class="ea-cell-2"><strong>{{ $c->name ?: 'Customer' }}</strong><small>{{ $c->code ? '#'.$c->code : '' }}</small></span></td>
                                <td data-l="Orders" class="ea-r">{{ (int) $c->orders }}</td>
                                <td data-l="Revenue" class="ea-r ea-strong">${{ number_format((float) $c->amount, 2) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Orders by online status</h3></header>
                @php $smax = max(1, (int) $statuses->max('orders')); @endphp
                @foreach ($statuses as $s)
                    <a class="ea-statrow" href="{{ route('ecom.admin.orders', ['status' => $s['key'], 'from' => $filters['from'], 'to' => $filters['to']]) }}">
                        <span class="ea-statrow-l"><span class="ea-tl-dot ea-tone-{{ $s['tone'] }}"></span>{{ $s['label'] }}</span>
                        <span class="ea-meter"><span class="ea-tone-{{ $s['tone'] }}" style="width: {{ round($s['orders'] / $smax * 100, 1) }}%"></span></span>
                        <span class="ea-statrow-v">{{ $s['orders'] }}</span>
                    </a>
                @endforeach
            </section>
        </div>
    </div>
@endsection
