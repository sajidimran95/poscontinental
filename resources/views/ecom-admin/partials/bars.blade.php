{{-- Simple bar chart. $series: [['label','short','amount','orders'], ...] --}}
@php
    $series = collect($series);
    $max = max(1, (float) $series->max('amount'));
    $total = (float) $series->sum('amount');
    $dense = $series->count() > 16;
@endphp
@if ($total <= 0)
    <div class="ea-chart-empty">@include('ecom-admin.partials.icon', ['name' => 'chart'])<span>No sales in this period yet.</span></div>
@else
    <div @class(['ea-bars', 'is-dense' => $dense]) role="img" aria-label="Sales chart">
        <div class="ea-bars-grid"><span></span><span></span><span></span><span></span></div>
        <div class="ea-bars-row">
            @foreach ($series as $i => $p)
                @php $h = $p['amount'] > 0 ? max(3, round($p['amount'] / $max * 100, 1)) : 0; @endphp
                <div class="ea-bar" style="--h: {{ $h }}%" tabindex="0" aria-label="{{ $p['label'] }}: ${{ number_format($p['amount'], 2) }} · {{ $p['orders'] }} orders">
                    <span class="ea-bar-tip"><b>${{ number_format($p['amount'], 2) }}</b>{{ $p['label'] }} · {{ $p['orders'] }} {{ \Illuminate\Support\Str::plural('order', $p['orders']) }}</span>
                    <span class="ea-bar-fill" style="--i: {{ $i }}"></span>
                    <span class="ea-bar-x">{{ $p['short'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
@endif
