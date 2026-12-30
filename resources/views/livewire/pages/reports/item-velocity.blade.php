<?php

use App\Livewire\Concerns\InteractsWithReportCriteria;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Item;
use App\Support\Reports\ItemVelocityExport;
use App\Support\Reports\ItemVelocityReport;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app'), Title('Item Velocity Report')] class extends Component
{
    use InteractsWithReportCriteria;

    public string $customerId = '';

    /** @var array<int, string> multiple categories (empty = all) */
    public array $categoryIds = [];

    public string $manufacturer = '';

    /** qty | sales — what the rank + ABC class is based on */
    public string $basis = 'qty';

    /** rank | qty | sales | orders | supply | code */
    public string $sortBy = 'rank';

    /** '' (all) | A | B | C | N */
    public string $velocityClass = '';

    public bool $includeNoSales = false;

    public function mount(): void
    {
        $this->initReportCriteria('reports.item-velocity');
        // Velocity needs a window — default to the last 30 days as a range.
        $this->dateMode = 'range';
        $this->dateFrom = now()->subDays(29)->toDateString();
        $this->dateTo = now()->toDateString();
    }

    public function applyCriteria(): void
    {
        $this->resetErrorBag();
        $this->resolveDateWindow();
        $this->categoryIds = array_values(array_filter(array_map('strval', (array) $this->categoryIds), fn ($v) => ctype_digit($v)));
        foreach (['customerId'] as $prop) {
            if ($this->{$prop} !== '' && ! ctype_digit((string) $this->{$prop})) {
                $this->{$prop} = '';
            }
        }
        $this->basis = $this->basis === 'sales' ? 'sales' : 'qty';
        if (! in_array($this->sortBy, ['rank', 'qty', 'sales', 'orders', 'supply', 'code'], true)) {
            $this->sortBy = 'rank';
        }
        if (! array_key_exists($this->velocityClass, ItemVelocityReport::CLASS_LABELS)) {
            $this->velocityClass = '';
        }
        $this->reportReady = true;
        $this->showCriteria = false;
    }

    /** Quick date presets inside the criteria dialog. */
    public function presetRange(string $preset): void
    {
        $this->dateMode = 'range';
        $this->dateTo = now()->toDateString();
        $this->dateFrom = match ($preset) {
            '7' => now()->subDays(6)->toDateString(),
            '90' => now()->subDays(89)->toDateString(),
            '365' => now()->subDays(364)->toDateString(),
            'ytd' => now()->startOfYear()->toDateString(),
            'mtd' => now()->startOfMonth()->toDateString(),
            default => now()->subDays(29)->toDateString(),
        };
    }

    protected function reportData(): array
    {
        return ItemVelocityReport::build((int) auth()->user()->company_id, [
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'customerId' => $this->customerId !== '' ? (int) $this->customerId : null,
            'categoryIds' => array_map('intval', $this->categoryIds),
            'manufacturer' => $this->manufacturer,
            'basis' => $this->basis,
            'sort' => $this->sortBy,
            'includeNoSales' => $this->includeNoSales,
            'velocityClass' => $this->velocityClass,
        ]);
    }

    protected function filtersLabel(): string
    {
        $companyId = (int) auth()->user()->company_id;
        $parts = [];
        if ($this->customerId !== '') {
            $c = Customer::query()->where('company_id', $companyId)->find((int) $this->customerId);
            $parts[] = 'Customer: '.($c ? trim($c->customer_id.' '.$c->company_name) : '#'.$this->customerId);
        }
        if ($this->categoryIds !== []) {
            $names = Category::query()->where('company_id', $companyId)
                ->whereIn('id', array_map('intval', $this->categoryIds))
                ->orderBy('name')->pluck('name')->all();
            $parts[] = (count($names) > 1 ? 'Categories: ' : 'Category: ').implode(', ', $names);
        }
        if (trim($this->manufacturer) !== '') {
            $parts[] = 'Manufacturer: '.$this->manufacturer;
        }
        if ($this->velocityClass !== '') {
            $parts[] = 'Class: '.$this->velocityClass.' ('.ItemVelocityReport::CLASS_LABELS[$this->velocityClass].')';
        }
        $parts[] = 'Ranked by '.($this->basis === 'sales' ? 'Invoice $' : 'Invoice Qty');
        if ($this->includeNoSales) {
            $parts[] = 'Incl. items with no sales';
        }

        return implode(' · ', $parts);
    }

    protected function exportBasename(): string
    {
        return 'item-velocity-'.$this->dateFrom.'_to_'.$this->dateTo;
    }

    public function downloadCsv(): mixed
    {
        if (! $this->requireReportReady()) {
            return null;
        }

        return ItemVelocityExport::csv($this->exportBasename(), $this->reportData()['rows']);
    }

    public function downloadExcel(): mixed
    {
        if (! $this->requireReportReady()) {
            return null;
        }
        $data = $this->reportData();
        $user = auth()->user();

        return ItemVelocityExport::xlsx($this->exportBasename(), $data['rows'], $data['summary'], [
            'company' => (string) ($user->company?->name ?? ''),
            'period' => $this->periodLabel(),
            'days' => $data['days'],
            'filters' => $this->filtersLabel(),
            'generated' => now()->format('n/j/Y g:i A').' by '.($user->name ?? ''),
        ]);
    }

    public function with(): array
    {
        $companyId = (int) auth()->user()->company_id;

        // Walk-in (WALKIN) is not a real account — keep it out of the customer filter.
        $customers = Customer::query()
            ->where('company_id', $companyId)
            ->where('is_inactive', false)
            ->where(function ($q) {
                $q->whereNull('customer_id')
                    ->orWhereRaw('UPPER(customer_id) <> ?', [Customer::WALK_IN_CODE]);
            })
            ->orderBy('company_name')
            ->get(['id', 'customer_id', 'company_name']);

        $categories = Category::query()
            ->where('company_id', $companyId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $manufacturers = Item::query()
            ->where('company_id', $companyId)
            ->whereNotNull('manufacturer')
            ->where('manufacturer', '!=', '')
            ->distinct()
            ->orderBy('manufacturer')
            ->pluck('manufacturer');

        $report = $this->reportReady
            ? $this->reportData()
            : ['rows' => collect(), 'summary' => null, 'days' => 0];

        return [
            'customers' => $customers,
            'categories' => $categories,
            'manufacturers' => $manufacturers,
            'rows' => $report['rows'],
            'summary' => $report['summary'],
            'days' => $report['days'],
            'periodLabel' => $this->periodLabel(),
            'filtersLabel' => $this->reportReady ? $this->filtersLabel() : '',
            'classLabels' => ItemVelocityReport::CLASS_LABELS,
        ];
    }
}; ?>

@php
    $money = fn ($n) => ((float) $n < 0 ? '-$' : '$').number_format(abs((float) $n), 2);
    $qty = fn ($n) => number_format((float) $n, 2);
@endphp

<div class="sbr-root">
    @include('livewire.pages.reports.partials.report-styles')
    <style>
        .ivr-busy {
            display: none; align-items: center; gap: 0.4rem; margin-left: 0.35rem;
            padding: 0.2rem 0.65rem; border-radius: 999px; white-space: nowrap;
            background: #fff7ed; color: #c2410c; border: 1px solid #fdba74;
            font: 600 12px/1.2 system-ui, -apple-system, "Segoe UI", sans-serif;
            animation: ivr-pulse 1.2s ease-in-out infinite;
        }
        .ivr-spin {
            width: 12px; height: 12px; border-radius: 50%;
            border: 2px solid #fdba74; border-top-color: #c2410c;
            animation: ivr-rot 0.7s linear infinite;
        }
        .ivr-btn-busy { opacity: 0.55; cursor: progress !important; }
        @keyframes ivr-rot { to { transform: rotate(360deg); } }
        @keyframes ivr-pulse { 50% { background: #ffedd5; } }
        .ivr-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr)); gap: 0.5rem; margin: 0 0 0.9rem; }
        .ivr-kpi { border: 1px solid #cbd5e1; border-radius: 4px; padding: 0.45rem 0.6rem; background: #f8fafc; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
        .ivr-kpi-lbl { display: block; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #64748b; }
        .ivr-kpi-val { display: block; font-size: 17px; font-weight: 700; color: #1e3a5f; font-variant-numeric: tabular-nums; }
        .ivr-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 1rem; border-bottom: 2px solid #000; padding-bottom: 0.35rem; margin-bottom: 0.7rem; }
        .ivr-title { font-size: 17px; font-weight: 700; }
        .ivr-sub { font-size: 12px; color: #334155; }
        .ivr-classes { display: flex; flex-wrap: wrap; gap: 0.4rem; margin-bottom: 0.8rem; }
        .ivr-chip { display: inline-flex; gap: 0.35rem; align-items: center; padding: 0.2rem 0.55rem; border-radius: 999px; font-size: 11.5px; font-weight: 600; font-family: system-ui, sans-serif; border: 1px solid transparent; cursor: pointer; }
        .ivr-chip.is-on { outline: 2px solid #1e3a5f; outline-offset: 1px; }
        .ivr-cls-A { background: #dcfce7; color: #166534; border-color: #86efac; }
        .ivr-cls-B { background: #fef3c7; color: #92400e; border-color: #fcd34d; }
        .ivr-cls-C { background: #ffe4e6; color: #9f1239; border-color: #fda4af; }
        .ivr-cls-N { background: #e5e7eb; color: #374151; border-color: #cbd5e1; }
        .ivr-badge { display: inline-block; min-width: 4.2rem; text-align: center; padding: 0.05rem 0.4rem; border-radius: 3px; font-size: 11px; font-weight: 700; font-family: system-ui, sans-serif; }
        .ivr-scroll { width: 100%; overflow-x: auto; }
        .sbr-table.ivr-table {
            table-layout: fixed !important; width: 100% !important; min-width: 1340px;
            border-collapse: collapse; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; font-size: 12px;
        }
        .ivr-table th, .ivr-table td {
            padding: 0.3rem 0.4rem !important; vertical-align: top; text-align: left;
            word-break: normal !important; overflow-wrap: anywhere; white-space: normal;
            writing-mode: horizontal-tb !important;
        }
        .ivr-table thead th {
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            background: #1e3a5f; color: #fff; font-weight: 600; font-size: 11.5px;
            border-bottom: 0 !important; position: sticky; top: 0; z-index: 1;
        }
        .ivr-table th.col-num, .ivr-table td.col-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .ivr-table td.ivr-code { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-weight: 600; }
        .ivr-table td.ivr-nowrap { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ivr-table td.ivr-desc { line-height: 1.3; }
        .ivr-table tbody td { border-bottom: 1px solid #e2e8f0; }
        .ivr-table tbody tr:nth-child(even) td { background: #f6f8fb; }
        .ivr-table tbody tr:hover td { background: #eaf1fb; }
        .ivr-low { color: #b91c1c; font-weight: 700; }
        .ivr-warn { color: #b45309; font-weight: 700; }
        .ivr-muted { color: #94a3b8; }
        .ivr-bar { position: relative; height: 4px; background: #e2e8f0; border-radius: 2px; margin-top: 2px; }
        .ivr-bar > span { position: absolute; inset: 0 auto 0 0; background: #1e3a5f; border-radius: 2px; }
        .ivr-presets { display: flex; flex-wrap: wrap; gap: 0.3rem; margin: 0.2rem 0 0.6rem 1.6rem; }
        .ivr-presets button { font-size: 11px; padding: 0.1rem 0.45rem; border: 1px solid #94a3b8; background: #f8fafc; border-radius: 3px; cursor: pointer; }
        .ivr-presets button:hover { background: #e2e8f0; }
        .ivr-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem 0.75rem; }
        .ivr-cat-list { max-height: 11rem; overflow-y: auto; border: 1px solid #cbd5e1; border-radius: 3px; padding: 0.25rem 0.4rem; background: #fff; columns: 2; column-gap: 1rem; }
        .ivr-cat-item { display: flex; align-items: center; gap: 0.35rem; font-size: 12.5px; padding: 0.12rem 0; break-inside: avoid; cursor: pointer; }
        .ivr-mini-btn { font-size: 11px; padding: 0.1rem 0.45rem; border: 1px solid #94a3b8; background: #f8fafc; border-radius: 3px; cursor: pointer; }
        .ivr-mini-btn:hover { background: #e2e8f0; }
        .ivr-check { display: flex; align-items: center; gap: 0.4rem; margin-top: 0.55rem; font-size: 12.5px; }
        @media print {
            .ivr-kpi { background: #fff !important; }
            .ivr-table tbody tr:nth-child(even) td { background: #fff !important; }
            .ivr-chip { cursor: default; }
            .ivr-scroll { overflow: visible; }
            .sbr-table.ivr-table { min-width: 0; font-size: 10px; }
            .ivr-table thead th { background: #fff !important; color: #000 !important; border-bottom: 1px solid #000 !important; position: static; }
        }
    </style>

    <div class="sbr-page">
        <x-action-bar title="Item Velocity Report">
            <x-slot:trailing>
                <button type="button" class="desk-btn" wire:click="openCriteria">Report Criteria…</button>
                @if ($reportReady)
                    <button type="button" class="desk-btn" onclick="window.print()">Print</button>
                    @foreach (['downloadCsv' => 'CSV', 'downloadExcel' => 'Excel'] as $action => $label)
                        <button type="button"
                            class="desk-btn {{ $action === 'downloadExcel' ? 'desk-btn-primary' : '' }}"
                            wire:click="{{ $action }}"
                            wire:loading.attr="disabled"
                            wire:target="downloadCsv,downloadExcel"
                            wire:loading.class="ivr-btn-busy"
                        >{{ $label }}</button>
                    @endforeach
                    @foreach (['downloadCsv' => 'CSV', 'downloadExcel' => 'Excel'] as $action => $label)
                        <span class="ivr-busy" wire:loading.flex wire:target="{{ $action }}" role="status" aria-live="polite">
                            <span class="ivr-spin" aria-hidden="true"></span>
                            {{ $label }} processing…
                        </span>
                    @endforeach
                @endif
            </x-slot:trailing>
        </x-action-bar>

        <div class="sbr-body">
            @if ($reportReady)
                <div class="sbr-toolbar no-print">
                    <span>Period: <strong>{{ $periodLabel }}</strong> ({{ $days }} days)</span>
                    <span>{{ $filtersLabel }}</span>
                    <span>{{ number_format($summary['items']) }} items · {{ $money($summary['sales']) }}</span>
                </div>

                <div class="sbr-report sbr-report-wide" style="max-width:1400px">
                    <div class="ivr-head">
                        <div>
                            <div class="ivr-title">Item Velocity Report</div>
                            <div class="ivr-sub">{{ auth()->user()->company?->name }} · {{ $periodLabel }} ({{ $days }} days)</div>
                        </div>
                        <div class="ivr-sub" style="text-align:right">{{ $filtersLabel }}</div>
                    </div>

                    <div class="ivr-kpis">
                        <div class="ivr-kpi"><span class="ivr-kpi-lbl">Items</span><span class="ivr-kpi-val">{{ number_format($summary['items']) }}</span></div>
                        <div class="ivr-kpi"><span class="ivr-kpi-lbl">Invoice Qty</span><span class="ivr-kpi-val">{{ $qty($summary['qty']) }}</span></div>
                        <div class="ivr-kpi"><span class="ivr-kpi-lbl">Invoice $</span><span class="ivr-kpi-val">{{ $money($summary['sales']) }}</span></div>
                        <div class="ivr-kpi"><span class="ivr-kpi-lbl">Invoices</span><span class="ivr-kpi-val">{{ number_format($summary['orders']) }}</span></div>
                        <div class="ivr-kpi" title="Sales orders in this period with no invoice yet"><span class="ivr-kpi-lbl">Sales Orders (not invoiced)</span><span class="ivr-kpi-val">{{ number_format($summary['open_orders'] ?? 0) }} SO · {{ $qty($summary['open_qty'] ?? 0) }} · {{ $money($summary['open_sales'] ?? 0) }}</span></div>
                        <div class="ivr-kpi"><span class="ivr-kpi-lbl">Avg Qty / Day</span><span class="ivr-kpi-val">{{ $qty($summary['avg_day']) }}</span></div>
                        <div class="ivr-kpi"><span class="ivr-kpi-lbl">Low Supply (&lt;14d)</span><span class="ivr-kpi-val" style="color:#b91c1c">{{ number_format($summary['low_supply']) }}</span></div>
                    </div>

                    <div class="ivr-classes">
                        @foreach ($summary['by_class'] as $cls => $c)
                            <button type="button"
                                class="ivr-chip ivr-cls-{{ $cls }} {{ $velocityClass === $cls ? 'is-on' : '' }}"
                                wire:click="$set('velocityClass', '{{ $velocityClass === $cls ? '' : $cls }}')"
                                title="Click to filter">
                                {{ $cls }} · {{ $c['label'] }}
                                <span style="font-weight:400">{{ number_format($c['items']) }} items · {{ $money($c['sales']) }}</span>
                            </button>
                        @endforeach
                    </div>

                    @php $maxQty = max(1, (float) $rows->max('qty')); @endphp
                    <div class="ivr-scroll">
                    <table class="sbr-table ivr-table">
                        <colgroup>
                            <col style="width:40px" />   {{-- # --}}
                            <col style="width:84px" />   {{-- Item Code --}}
                            <col />                      {{-- Description (takes remaining) --}}
                            <col style="width:100px" />   {{-- Category --}}
                            <col style="width:56px" />   {{-- Orders --}}
                            <col style="width:44px" />   {{-- Cust --}}
                            <col style="width:76px" />   {{-- Qty --}}
                            <col style="width:92px" />   {{-- Sales --}}
                            <col style="width:50px" />   {{-- SO orders --}}
                            <col style="width:64px" />   {{-- Not invoiced qty --}}
                            <col style="width:84px" />   {{-- Not invoiced $ --}}
                            <col style="width:58px" />   {{-- Avg/Day --}}
                            <col style="width:62px" />   {{-- Avg/Week --}}
                            <col style="width:66px" />   {{-- Avg/Month --}}
                            <col style="width:62px" />   {{-- On Hand --}}
                            <col style="width:58px" />   {{-- Days Supply --}}
                            <col style="width:76px" />   {{-- Last Sold --}}
                            <col style="width:76px" />   {{-- Velocity --}}
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="col-num">#</th>
                                <th>Item Code</th>
                                <th>Description</th>
                                <th>Category</th>
                                <th class="col-num">Invoices</th>
                                <th class="col-num">Cust.</th>
                                <th class="col-num">Invoice Qty</th>
                                <th class="col-num">Invoice $</th>
                                <th class="col-num" title="Sales orders in this period that are not invoiced yet">SO Orders</th>
                                <th class="col-num" title="Qty on sales orders in this period that are not invoiced yet. Not counted in Invoice Qty or velocity.">SO Qty</th>
                                <th class="col-num" title="Value of sales orders in this period that are not invoiced yet">SO Amount</th>
                                <th class="col-num">Avg/Day</th>
                                <th class="col-num">Avg/Week</th>
                                <th class="col-num">Avg/Month</th>
                                <th class="col-num">On Hand</th>
                                <th class="col-num" title="Days of supply = On Hand ÷ Avg/Day">Days Sup.</th>
                                <th>Last Sold</th>
                                <th>Velocity</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $r)
                                <tr wire:key="ivr-{{ $r['item_id'] ?? 'c-'.$r['item_code'] }}">
                                    <td class="col-num">{{ $r['rank'] ?? '—' }}</td>
                                    <td class="ivr-code" title="{{ $r['item_code'] }}">
                                        @if ($r['item_id'] && Route::has('inventory.items.edit'))
                                            <a href="{{ route('inventory.items.edit', $r['item_id']) }}" wire:navigate style="color:inherit">{{ $r['item_code'] }}</a>
                                        @else
                                            {{ $r['item_code'] }}
                                        @endif
                                    </td>
                                    <td class="ivr-desc">
                                        {{ $r['description'] }}
                                        @if ($r['qty'] > 0)
                                            <div class="ivr-bar no-print"><span style="width:{{ round(($r['qty'] / $maxQty) * 100, 1) }}%"></span></div>
                                        @endif
                                    </td>
                                    <td class="ivr-nowrap" title="{{ $r['category'] }}">{{ $r['category'] }}</td>
                                    <td class="col-num">{{ number_format($r['orders']) }}</td>
                                    <td class="col-num">{{ number_format($r['customers']) }}</td>
                                    <td class="col-num"><strong>{{ $qty($r['qty']) }}</strong></td>
                                    <td class="col-num">{{ $money($r['sales']) }}</td>
                                    <td class="col-num">{{ ($r['open_orders'] ?? 0) > 0 ? number_format($r['open_orders']) : '—' }}</td>
                                    <td class="col-num">{{ ($r['open_qty'] ?? 0) > 0 ? $qty($r['open_qty']) : '—' }}</td>
                                    <td class="col-num">{{ ($r['open_sales'] ?? 0) > 0 ? $money($r['open_sales']) : '—' }}</td>
                                    <td class="col-num">{{ $qty($r['avg_day']) }}</td>
                                    <td class="col-num">{{ $qty($r['avg_week']) }}</td>
                                    <td class="col-num">{{ $qty($r['avg_month']) }}</td>
                                    <td class="col-num">{{ $r['on_hand'] === null ? '—' : $qty($r['on_hand']) }}</td>
                                    <td class="col-num">
                                        @if ($r['days_supply'] === null)
                                            <span class="ivr-muted">—</span>
                                        @else
                                            <span class="{{ $r['days_supply'] < 7 ? 'ivr-low' : ($r['days_supply'] < 14 ? 'ivr-warn' : '') }}">{{ number_format($r['days_supply'], 1) }}</span>
                                        @endif
                                    </td>
                                    <td class="ivr-nowrap">{{ $r['last_sold']?->format('n/j/Y') ?? '—' }}</td>
                                    <td class="ivr-nowrap"><span class="ivr-badge ivr-cls-{{ $r['class'] }}">{{ $r['class'] }} · {{ $classLabels[$r['class']] }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="18" class="sbr-empty">No items found for the selected criteria.</td></tr>
                            @endforelse
                            @if ($rows->isNotEmpty())
                                <tr class="sbr-totals-row sbr-grand-row">
                                    <td colspan="4" class="sbr-totals-label">Totals ({{ number_format($summary['items']) }} items)</td>
                                    <td class="col-num">{{ number_format($summary['orders']) }}</td>
                                    <td></td>
                                    <td class="col-num">{{ $qty($summary['qty']) }}</td>
                                    <td class="col-num">{{ $money($summary['sales']) }}</td>
                                    <td class="col-num">{{ number_format($summary['open_orders'] ?? 0) }}</td>
                                    <td class="col-num">{{ $qty($summary['open_qty'] ?? 0) }}</td>
                                    <td class="col-num">{{ $money($summary['open_sales'] ?? 0) }}</td>
                                    <td class="col-num">{{ $qty($summary['avg_day']) }}</td>
                                    <td class="col-num">{{ $qty($summary['avg_day'] * 7) }}</td>
                                    <td class="col-num">{{ $qty($summary['avg_day'] * 30) }}</td>
                                    <td colspan="4"></td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                    </div>
                    <div class="ivr-sub" style="margin-top:0.8rem">
                        Velocity: <strong>A</strong> = top 80% of {{ $summary['basis'] === 'sales' ? 'sales $' : 'qty' }},
                        <strong>B</strong> = next 15%, <strong>C</strong> = last 5%, <strong>No Sale</strong> = nothing sold in the period.
                        Days Supply = On Hand ÷ Avg/Day. Invoice = invoiced sales (used for velocity and MSA). SO = sales orders dated in the period with no invoice yet; not in Invoice Qty or velocity. Void / cancelled orders are excluded.
                    </div>
                </div>
            @else
                <div class="sbr-placeholder no-print">Choose <strong>Report Criteria…</strong></div>
            @endif
        </div>
    </div>

    @include('livewire.pages.reports.partials.report-criteria', [
        'rcTitle' => 'Item Velocity — Report Criteria',
        'rcShowCustomer' => true,
        'rcShowCategory' => false,
        'rcShowManufacturer' => true,
        'rcExtraView' => 'livewire.pages.reports.partials.velocity-criteria-extra',
    ])
</div>
