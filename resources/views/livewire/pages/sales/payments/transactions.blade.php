<?php

use App\Livewire\Concerns\PaginatesDeskLists;
use App\Models\Customer;
use App\Models\InvoicePayment;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app'), Title('Transactions')] class extends Component
{
    use PaginatesDeskLists;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** '' | payment | credit | returned */
    #[Url(as: 'type', except: '')]
    public string $type = '';

    #[Url(as: 'from', except: '')]
    public string $from = '';

    #[Url(as: 'to', except: '')]
    public string $to = '';

    #[Url(as: 'customer_id', except: null)]
    public ?int $customer_id = null;

    public function mount(): void
    {
        if ($this->from === '') {
            $this->from = now()->startOfMonth()->toDateString();
        }
        if ($this->to === '') {
            $this->to = now()->toDateString();
        }
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->type = '';
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
        $this->customer_id = null;
        $this->resetDeskList();
    }

    public function updated($name): void
    {
        if (in_array($name, ['search', 'type', 'from', 'to', 'customer_id'], true)) {
            $this->resetDeskList();
        }
    }

    protected function txnQuery(int $companyId)
    {
        $customerId = $this->customer_id;
        $from = $this->from;
        $to = $this->to;

        $payments = DB::table('invoice_payments as ip')
            ->join('invoices as i', 'i.id', '=', 'ip.invoice_id')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.company_id', $companyId)
            ->when($customerId, fn ($q) => $q->where('i.customer_id', $customerId))
            ->when($from !== '', fn ($q) => $q->where('ip.payment_date', '>=', $from))
            ->when($to !== '', fn ($q) => $q->where('ip.payment_date', '<=', $to))
            ->when($this->type === 'returned', fn ($q) => $q->where('ip.payment_method', InvoicePayment::RETURNED_CHECK_METHOD))
            ->selectRaw("'payment' as kind, ip.id as row_id, ip.invoice_id, ip.payment_date as row_date,
                ip.payment_method as method, ip.check_number as ref, ip.amount, ip.comments,
                i.invoice_number, i.customer_id, c.customer_id as customer_code, c.company_name as customer_name,
                ip.created_at");

        $credits = DB::table('invoice_credits as ic')
            ->join('invoices as i', 'i.id', '=', 'ic.invoice_id')
            ->leftJoin('credit_memos as cm', 'cm.id', '=', 'ic.credit_memo_id')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.company_id', $companyId)
            ->when($customerId, fn ($q) => $q->where('i.customer_id', $customerId))
            ->when($from !== '', fn ($q) => $q->whereDate('ic.created_at', '>=', $from))
            ->when($to !== '', fn ($q) => $q->whereDate('ic.created_at', '<=', $to))
            ->selectRaw("'credit' as kind, ic.id as row_id, ic.invoice_id, DATE(ic.created_at) as row_date,
                'Credit Memo' as method, cm.memo_number as ref, ic.amount,
                COALESCE(NULLIF(TRIM(cm.reason), ''), CONCAT('Memo date ', DATE_FORMAT(cm.memo_date, '%c/%e/%Y'))) as comments,
                i.invoice_number, i.customer_id, c.customer_id as customer_code, c.company_name as customer_name,
                ic.created_at");

        $applied = DB::table('invoice_credits')
            ->selectRaw('credit_memo_id, SUM(amount) as applied')
            ->groupBy('credit_memo_id');

        $openCredits = DB::table('credit_memos as cm')
            ->leftJoinSub($applied, 'ap', 'ap.credit_memo_id', '=', 'cm.id')
            ->leftJoin('customers as c', 'c.id', '=', 'cm.customer_id')
            ->where('cm.company_id', $companyId)
            ->where('cm.status', 'Open')
            ->whereRaw('GREATEST(cm.amount - COALESCE(ap.applied, 0), 0) > 0.005')
            ->when($customerId, fn ($q) => $q->where('cm.customer_id', $customerId))
            ->when($from !== '', fn ($q) => $q->whereDate('cm.memo_date', '>=', $from))
            ->when($to !== '', fn ($q) => $q->whereDate('cm.memo_date', '<=', $to))
            ->selectRaw("'open_credit' as kind, cm.id as row_id, NULL as invoice_id, cm.memo_date as row_date,
                CASE WHEN LOWER(TRIM(COALESCE(cm.reason, ''))) = 'overpayment' THEN 'Overpayment' ELSE 'Open Credit' END as method,
                cm.memo_number as ref,
                GREATEST(cm.amount - COALESCE(ap.applied, 0), 0) as amount,
                COALESCE(NULLIF(TRIM(cm.comments), ''), NULLIF(TRIM(cm.reason), ''), 'Open credit on customer') as comments,
                NULL as invoice_number, cm.customer_id, c.customer_id as customer_code, c.company_name as customer_name,
                cm.created_at");

        $source = match ($this->type) {
            'payment', 'returned' => $payments,
            'credit' => $credits->unionAll($openCredits),
            default => $payments->unionAll($credits)->unionAll($openCredits),
        };

        $query = DB::query()->fromSub($source, 'txn');

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(function ($q) use ($like, $term) {
                $q->where('customer_name', 'like', $like)
                    ->orWhere('customer_code', 'like', $like)
                    ->orWhere('ref', 'like', $like)
                    ->orWhere('method', 'like', $like)
                    ->orWhere('comments', 'like', $like)
                    ->orWhere(function ($iq) use ($term) {
                        \App\Support\DesktopDocumentNumber::constrainSearch($iq, 'invoice_number', $term);
                    });
                $num = str_replace([',', '$'], '', $term);
                if (is_numeric($num)) {
                    $q->orWhereRaw('ABS(amount - ?) < 0.005', [(float) $num]);
                }
            });
        }

        return $query->orderByDesc('row_date')->orderByDesc('created_at')->orderByDesc('row_id');
    }

    public function with(): array
    {
        $companyId = (int) auth()->user()->company_id;
        $canView = auth()->user()?->canAccessFeature('sales.payments', 'view')
            || auth()->user()?->canAccessFeature('sales.payments', 'edit')
            || auth()->user()?->canAccessFeature('sales.invoices', 'view');

        abort_unless($canView, 403);

        $base = $this->txnQuery($companyId);
        $scroll = $this->scrollDeskList(clone $base);

        $totals = DB::query()
            ->fromSub(clone $base, 't')
            ->selectRaw("
                COUNT(*) as row_count,
                SUM(CASE WHEN kind = 'payment' THEN 1 ELSE 0 END) as pay_count,
                SUM(CASE WHEN kind = 'payment' THEN amount ELSE 0 END) as pay_total,
                SUM(CASE WHEN kind IN ('credit','open_credit') THEN 1 ELSE 0 END) as crd_count,
                SUM(CASE WHEN kind IN ('credit','open_credit') THEN amount ELSE 0 END) as crd_total
            ")
            ->first();

        $customers = Customer::query()
            ->where('company_id', $companyId)
            ->where('is_inactive', false)
            ->orderBy('company_name')
            ->limit(3000)
            ->get(['id', 'customer_id', 'company_name', 'contact']);

        $payTotal = round((float) ($totals->pay_total ?? 0), 2);
        $crdTotal = round((float) ($totals->crd_total ?? 0), 2);

        return [
            'rows' => $scroll['rows'],
            'listHasMore' => $scroll['hasMore'],
            'listShown' => $scroll['shown'],
            'listTotal' => (int) ($totals->row_count ?? 0),
            'customers' => $customers,
            'periodPayTotal' => $payTotal,
            'periodCrdTotal' => $crdTotal,
            'periodNetTotal' => round($payTotal - $crdTotal, 2),
            'periodPayCount' => (int) ($totals->pay_count ?? 0),
            'periodCrdCount' => (int) ($totals->crd_count ?? 0),
            'filtersActive' => $this->search !== ''
                || $this->type !== ''
                || $this->customer_id !== null
                || $this->from !== now()->startOfMonth()->toDateString()
                || $this->to !== now()->toDateString(),
        ];
    }
}; ?>

<div>
<div class="desk-main-body txn-page">
    <x-action-bar title="Transactions">
        <x-slot:trailing>
            <a href="{{ route('sales.payments.index') }}" class="desk-btn desk-btn-sm">Payments &amp; Credits</a>
            <a href="{{ route('sales.credit-memos.index') }}" class="desk-btn desk-btn-sm">Credit Memos</a>
        </x-slot:trailing>
    </x-action-bar>

    <div class="desk-toolbar orders-toolbar txn-toolbar">
        <label class="desk-toolbar-label" for="txn-search">Search</label>
        <input
            id="txn-search"
            type="search"
            wire:model.live.debounce.300ms="search"
            class="desk-search orders-search-input"
            placeholder="Customer, invoice #, check #, memo #, amount…"
            aria-label="Search transactions"
        />

        <div class="orders-toolbar-right">
            <select wire:model.live="type" class="desk-select orders-status-select" aria-label="Type">
                <option value="">All types</option>
                <option value="payment">Payments</option>
                <option value="credit">Credits</option>
                <option value="returned">Returned checks</option>
            </select>

            <label class="desk-toolbar-label" for="txn-from">From</label>
            <input id="txn-from" type="date" wire:model.live="from" class="desk-input" aria-label="From date" />

            <label class="desk-toolbar-label" for="txn-to">To</label>
            <input id="txn-to" type="date" wire:model.live="to" class="desk-input" aria-label="To date" />

            <select wire:model.live="customer_id" class="desk-select orders-party-select txn-customer-select" aria-label="Customer">
                <option value="">All customers</option>
                @foreach ($customers as $c)
                    <option value="{{ $c->id }}">
                        {{ $c->company_name ?: $c->contact }}@if($c->customer_id) ({{ $c->customer_id }})@endif
                    </option>
                @endforeach
            </select>

            @if ($filtersActive)
                <button type="button" class="desk-btn desk-btn-sm" wire:click="clearFilters">Reset</button>
            @endif
        </div>
    </div>

    <div class="txn-summary" aria-label="Period summary">
        <div class="txn-card txn-card-pay">
            <span class="txn-card-lbl">Payments</span>
            <span class="txn-card-val">{{ number_format($periodPayCount) }}</span>
            <span class="txn-card-amt">${{ number_format($periodPayTotal, 2) }}</span>
        </div>
        <div class="txn-card txn-card-crd">
            <span class="txn-card-lbl">Credits</span>
            <span class="txn-card-val">{{ number_format($periodCrdCount) }}</span>
            <span class="txn-card-amt">${{ number_format($periodCrdTotal, 2) }}</span>
        </div>
        <div class="txn-card txn-card-net {{ $periodNetTotal < 0 ? 'is-neg' : '' }}">
            <span class="txn-card-lbl">Net</span>
            <span class="txn-card-amt">${{ number_format($periodNetTotal, 2) }}</span>
        </div>
        <div class="txn-card txn-card-shown">
            <span class="txn-card-lbl">Showing</span>
            <span class="txn-card-val">{{ number_format($listShown) }}{{ $listHasMore ? '+' : '' }} / {{ number_format($listTotal) }}</span>
        </div>
    </div>

    <div class="desk-titlebar">
        <h2 class="desk-title">Payment &amp; Credit ledger</h2>
        <span class="desk-title-meta">{{ number_format($listTotal) }} records</span>
    </div>

    <x-desk-scroll-grid :has-more="$listHasMore" class="txn-grid">
        <table class="desk-table txn-table">
            <colgroup>
                <col style="width:6.25rem" />
                <col style="width:5.5rem" />
                <col />
                <col style="width:7rem" />
                <col style="width:7.25rem" />
                <col style="width:7.5rem" />
                <col style="width:6.75rem" />
                <col />
            </colgroup>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Customer</th>
                    <th>Invoice</th>
                    <th>Method</th>
                    <th>Check / Memo #</th>
                    <th class="text-right">Amount</th>
                    <th>Comments</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                    @php
                        $isCredit = in_array($r->kind, ['credit', 'open_credit'], true);
                        $isReturn = $r->kind === 'payment' && \App\Models\InvoicePayment::isReturnedCheckMethod($r->method);
                        $isOverpay = $r->kind === 'open_credit' && strcasecmp((string) $r->method, 'Overpayment') === 0;
                    @endphp
                    <tr wire:key="txn-{{ $r->kind }}-{{ $r->row_id }}" @class(['txn-row-credit' => $isCredit, 'txn-row-return' => $isReturn])>
                        <td class="desk-num">{{ $r->row_date ? \Illuminate\Support\Carbon::parse($r->row_date)->format('n/j/Y') : '—' }}</td>
                        <td>
                            @if ($isCredit)
                                <span class="pl-tag pl-tag-credit">{{ $isOverpay ? 'Overpay' : ($r->kind === 'open_credit' ? 'Open' : 'Credit') }}</span>
                            @elseif ($isReturn)
                                <span class="pc-returned-tag">Returned</span>
                            @else
                                <span class="pc-saved-tag">Payment</span>
                            @endif
                        </td>
                        <td class="txn-customer-cell">
                            @if ($r->customer_code)
                                <span class="desk-num">{{ $r->customer_code }}</span>
                                <span class="txn-customer-sep">—</span>
                            @endif
                            <span class="txn-customer-name">{{ $r->customer_name ?: '—' }}</span>
                        </td>
                        <td class="desk-num">{{ $r->invoice_number ?: '—' }}</td>
                        <td>{{ $r->method ?: '—' }}</td>
                        <td class="desk-num">{{ $r->ref ?: '—' }}</td>
                        <td class="desk-money">
                            @if ($isCredit)<span class="pc-credit-minus">−</span>@endif${{ number_format((float) $r->amount, 2) }}
                        </td>
                        <td class="pl-comments" title="{{ $r->comments }}">{{ $r->comments ?: '' }}</td>
                    </tr>
                @empty
                    <tr class="is-empty">
                        <td colspan="8">No transactions for this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </x-desk-scroll-grid>
    <x-desk-load-more :has-more="$listHasMore" />
</div>

<style>
    .txn-page { padding: 0 0.85rem 0.75rem; box-sizing: border-box; }
    .txn-page > .chief-action-bar { margin-left: -0.85rem; margin-right: -0.85rem; }
    .txn-page .txn-toolbar {
        margin: 0.55rem 0 0.45rem;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
    }
    .txn-page .txn-customer-select { min-width: 12rem; max-width: 18rem; }
    .txn-page .txn-summary {
        display: flex;
        flex-wrap: nowrap;
        align-items: stretch;
        gap: 0.45rem;
        margin: 0 0 0.55rem;
        overflow-x: auto;
    }
    .txn-page .txn-card {
        display: inline-flex;
        align-items: baseline;
        gap: 0.4rem;
        flex: 0 0 auto;
        min-width: 0;
        padding: 0.35rem 0.65rem;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        background: #fff;
        white-space: nowrap;
        line-height: 1.2;
    }
    .txn-page .txn-card-lbl {
        font-size: 11px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.02em;
    }
    .txn-page .txn-card-val {
        font-size: 12px;
        font-weight: 700;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
    }
    .txn-page .txn-card-amt {
        font-size: 12.5px;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        color: #0f172a;
    }
    .txn-page .txn-card-pay { border-color: #bbf7d0; background: #f0fdf4; }
    .txn-page .txn-card-pay .txn-card-amt { color: #166534; }
    .txn-page .txn-card-crd { border-color: #bfdbfe; background: #eff6ff; }
    .txn-page .txn-card-crd .txn-card-amt { color: #1d4ed8; }
    .txn-page .txn-card-net { border-color: #cbd5e1; background: #f8fafc; }
    .txn-page .txn-card-net.is-neg .txn-card-amt { color: #b91c1c; }
    .txn-page .txn-card-shown { border-color: #e2e8f0; background: #fff; margin-left: auto; }
    .txn-page .txn-grid {
        max-height: calc(100vh - 14.5rem);
        border: 1px solid #e2e8f0;
        border-radius: 6px;
    }
    .txn-page .txn-table {
        table-layout: fixed !important;
        width: 100% !important;
        min-width: 100% !important;
        max-width: none !important;
    }
    .txn-page .txn-table thead th,
    .txn-page .txn-table tbody td {
        min-width: 0 !important;
        padding: 0.42rem 0.65rem !important;
        text-align: left;
        vertical-align: middle;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        box-sizing: border-box;
    }
    .txn-page .txn-table thead th.text-right,
    .txn-page .txn-table tbody td.desk-money {
        text-align: right !important;
    }
    .txn-page .txn-customer-cell {
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .txn-page .txn-customer-sep {
        margin: 0 0.25rem;
        color: #94a3b8;
    }
    .txn-page .txn-customer-name { font-weight: 650; color: #0f172a; }
    .txn-page tr.txn-row-credit td { background: #f8fbff; }
    .txn-page tr.txn-row-return td { background: #fff7ed; }
    .txn-page .desk-money { white-space: nowrap; }
    @media (max-width: 1100px) {
        .txn-page .txn-toolbar { flex-wrap: wrap; }
        .txn-page .orders-toolbar-right { flex-wrap: wrap; width: 100%; }
        .txn-page .txn-customer-select { max-width: none; flex: 1 1 12rem; }
        .txn-page .txn-card-shown { margin-left: 0; }
    }
</style>
</div>
