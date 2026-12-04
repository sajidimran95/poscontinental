<?php

namespace App\Services\JapsAi;

use App\Models\Customer;
use App\Models\InventoryReceiving;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Item;
use App\Models\SalesOrder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Live POS snapshot for JapsAI Insights + Chat tools.
 */
class BusinessInsightsService
{
    public function __construct(public int $companyId) {}

    public static function forCompany(int $companyId): self
    {
        return new self($companyId);
    }

    public function timezone(): string
    {
        return (string) (config('app.timezone') ?: 'UTC');
    }

    public function asOf(): string
    {
        return now()->timezone($this->timezone())->format('Y-m-d H:i:s').' ('.$this->timezone().')';
    }

    /**
     * Overview shared by Insights polls and AI chat for a short window (34+ queries per build).
     *
     * @return array<string, mixed>
     */
    public function cachedOverview(bool $fresh = false, int $seconds = 45): array
    {
        $key = 'pos-ai-overview:'.$this->companyId;
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addSeconds($seconds), fn () => $this->overview());
    }

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $sales = $this->salesSummary();
        $inventory = $this->inventorySummary();
        $invoices = $this->invoiceSummary();
        $purchases = $this->purchasesSummary(30);
        $pipeline = $this->pipeline();
        $openPos = $this->openPurchaseOrders();
        $payments = $this->paymentsToday();
        $credits = $this->creditMemosSummary(30);
        $customers = $this->customersSummary();

        return [
            'as_of' => $this->asOf(),
            'company_id' => $this->companyId,
            'sales' => $sales,
            'inventory' => $inventory,
            'invoices' => $invoices,
            'purchases_receiving_30d' => $purchases,
            'sales_pipeline' => [
                'open_orders' => $pipeline['open_orders'],
                'open_value' => $pipeline['open_value'],
            ],
            'purchase_orders_open' => [
                'count' => $openPos['count'],
                'value' => $openPos['value'],
            ],
            'payments_today' => [
                'count' => $payments['count'],
                'total' => $payments['total'],
                'by_method' => $payments['by_method'],
            ],
            'credit_memos_30d' => [
                'count' => $credits['count'],
                'total' => $credits['total'],
            ],
            'customers' => $customers,
            'actions' => $this->suggestedActions($sales, $inventory, $invoices),
            'product_map' => ProjectKnowledge::systemMapArray(),
        ];
    }

    /** @return array<string, mixed> */
    public function salesSummary(): array
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $from30 = now()->subDays(30)->toDateString();

        // Billed sales from invoices (live totals — not a capped sample).
        $sumInvoices = function (string $from, string $to): array {
            $q = Invoice::query()
                ->where('company_id', $this->companyId)
                ->whereDate('invoice_date', '>=', $from)
                ->whereDate('invoice_date', '<=', $to)
                ->whereRaw("UPPER(status) NOT IN ('VOID', 'CANCELLED')");
            $count = (clone $q)->count();
            $total = (float) (clone $q)->sum('invoice_total');

            return [
                'orders' => $count,
                'invoices' => $count,
                'total' => $total,
                'avg' => $count > 0 ? round($total / $count, 2) : 0.0,
            ];
        };

        $t = $sumInvoices($today, $today);
        $y = $sumInvoices($yesterday, $yesterday);
        $m = $sumInvoices($from30, $today);

        $allQ = Invoice::query()
            ->where('company_id', $this->companyId)
            ->whereRaw("UPPER(status) NOT IN ('VOID', 'CANCELLED')");
        $allCount = (clone $allQ)->count();
        $allTotal = (float) (clone $allQ)->sum('invoice_total');

        return [
            'today' => $t,
            'yesterday' => $y,
            'last_30_days' => $m,
            'all_time' => [
                'orders' => $allCount,
                'invoices' => $allCount,
                'total' => $allTotal,
                'avg' => $allCount > 0 ? round($allTotal / $allCount, 2) : 0.0,
            ],
            'customers_on_file' => Customer::query()
                ->where('company_id', $this->companyId)
                ->where('is_inactive', false)
                ->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function inventorySummary(): array
    {
        $items = Item::query()
            ->where('company_id', $this->companyId)
            ->where('is_inactive', false);

        $total = (clone $items)->count();
        $out = (clone $items)->where('quantity_in_stock', '<=', 0)->count();
        $low = (clone $items)->lowStock()->count();

        $needAttention = (clone $items)
            ->where(function ($q) {
                $q->where('quantity_in_stock', '<=', 0)
                    ->orWhere(function ($q2) {
                        $q2->whereColumn('quantity_in_stock', '<=', 'reorder_point')
                            ->where('reorder_point', '>', 0);
                    });
            })
            ->count();

        $samples = (clone $items)
            ->where(function ($q) {
                $q->where('quantity_in_stock', '<=', 0)
                    ->orWhere(function ($q2) {
                        $q2->whereColumn('quantity_in_stock', '<=', 'reorder_point')
                            ->where('reorder_point', '>', 0);
                    });
            })
            ->orderBy('quantity_in_stock')
            ->limit(8)
            ->get(['item_code', 'description', 'quantity_in_stock', 'reorder_point'])
            ->map(fn (Item $i) => [
                'code' => $i->item_code,
                'name' => $i->description,
                'qty' => (float) $i->quantity_in_stock,
                'reorder' => (float) $i->reorder_point,
            ])
            ->all();

        return [
            'products' => $total,
            'out_of_stock' => $out,
            'below_reorder' => $low,
            'need_attention' => $needAttention,
            'samples' => $samples,
        ];
    }

    /** @return array<string, mixed> */
    public function invoiceSummary(): array
    {
        $cutoff = now()->subDays(30)->toDateString();
        $row = DB::selectOne(
            "
            SELECT
                COUNT(*) AS open_count,
                COALESCE(SUM(b.bal), 0) AS outstanding,
                SUM(CASE WHEN b.invoice_date < ? THEN 1 ELSE 0 END) AS overdue_count,
                COALESCE(SUM(CASE WHEN b.invoice_date < ? THEN b.bal ELSE 0 END), 0) AS overdue_amount
            FROM (
                SELECT
                    i.invoice_date,
                    (i.invoice_total
                        - COALESCE(p.paid, 0)
                        - COALESCE(c.cred, 0)
                    ) AS bal
                FROM invoices i
                LEFT JOIN (
                    SELECT invoice_id, SUM(amount) AS paid
                    FROM invoice_payments
                    GROUP BY invoice_id
                ) p ON p.invoice_id = i.id
                LEFT JOIN (
                    SELECT invoice_id, SUM(amount) AS cred
                    FROM invoice_credits
                    GROUP BY invoice_id
                ) c ON c.invoice_id = i.id
                WHERE i.company_id = ?
                  AND i.status = 'NOT PAID'
            ) b
            ",
            [$cutoff, $cutoff, $this->companyId]
        );

        return [
            'open' => (int) ($row->open_count ?? 0),
            'overdue' => (int) ($row->overdue_count ?? 0),
            'outstanding' => round((float) ($row->outstanding ?? 0), 2),
            'overdue_amount' => round((float) ($row->overdue_amount ?? 0), 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $sales
     * @param  array<string, mixed>  $inventory
     * @param  array<string, mixed>  $invoices
     * @return list<array{priority: string, title: string, detail: string}>
     */
    public function suggestedActions(array $sales, array $inventory, array $invoices): array
    {
        $actions = [];

        if (($inventory['need_attention'] ?? 0) > 0) {
            $actions[] = [
                'priority' => 'High',
                'key' => 'demand',
                'title' => 'Restock attention items',
                'detail' => ($inventory['need_attention'] ?? 0).' of '.($inventory['products'] ?? 0)
                    .' products need attention (out of stock or at/below reorder).',
            ];
        }

        if (($invoices['overdue'] ?? 0) > 0) {
            $actions[] = [
                'priority' => 'High',
                'key' => 'collections',
                'title' => 'Collections follow-up',
                'detail' => 'Follow up on '.($invoices['overdue'] ?? 0)
                    .' older open invoices (~$'.number_format((float) ($invoices['overdue_amount'] ?? 0), 2).').',
            ];
        }

        if (($sales['today']['orders'] ?? 0) === 0) {
            $actions[] = [
                'priority' => 'Medium',
                'title' => 'No sales yet today',
                'detail' => 'Yesterday was $'.number_format((float) ($sales['yesterday']['total'] ?? 0), 2)
                    .'. Check open quotes/pipeline and route activity.',
            ];
        }

        try {
            foreach (PosAiIntelligenceService::forCompany($this->companyId)->actionTiles() as $tile) {
                $actions[] = $tile;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return array_slice($actions, 0, 8);
    }

    /** @return list<array{code: string, description: string, qty: float, revenue: float}> */
    public function topSellingProducts(int $days = 30, int $limit = 10): array
    {
        $from = now()->subDays($days)->toDateString();

        $rows = \App\Models\SalesOrderLine::query()
            ->selectRaw('item_code, MAX(description) as description, SUM(qty_ordered) as qty, SUM(line_total) as revenue')
            ->whereHas('salesOrder', function ($q) use ($from) {
                $q->where('company_id', $this->companyId)
                    ->whereHas('invoice', function ($inv) use ($from) {
                        $inv->whereDate('invoice_date', '>=', $from)
                            ->whereRaw("UPPER(status) NOT IN ('VOID', 'CANCELLED')");
                    });
            })
            ->groupBy('item_code')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get();

        return $rows->map(fn ($r) => [
            'code' => $r->item_code,
            'description' => $r->description,
            'qty' => (float) $r->qty,
            'revenue' => (float) $r->revenue,
        ])->all();
    }

    /** @return array<string, mixed> */
    public function purchasesSummary(int $days = 30): array
    {
        $from = now()->subDays($days)->toDateString();
        $q = InventoryReceiving::query()
            ->where('company_id', $this->companyId)
            ->whereDate('receipt_date', '>=', $from);

        $count = (clone $q)->count();
        $value = (float) \App\Models\InventoryReceivingLine::query()
            ->whereHas('receiving', function ($q) use ($from) {
                $q->where('company_id', $this->companyId)
                    ->whereDate('receipt_date', '>=', $from);
            })
            ->selectRaw('COALESCE(SUM(qty_received * unit_cost), 0) as v')
            ->value('v');

        return [
            'days' => $days,
            'receipts' => $count,
            'line_value' => round((float) $value, 2),
        ];
    }

    /** @return array<string, mixed> */
    public function paymentsToday(): array
    {
        $today = now()->toDateString();
        $base = InvoicePayment::query()
            ->whereNull('voided_at')
            ->whereHas('invoice', fn ($q) => $q->where('company_id', $this->companyId))
            ->whereDate('payment_date', $today);

        $byMethod = [];
        foreach (
            (clone $base)
                ->select('payment_method', DB::raw('SUM(amount) as total'))
                ->groupBy('payment_method')
                ->get() as $row
        ) {
            $key = trim((string) ($row->payment_method ?? '')) !== ''
                ? (string) $row->payment_method
                : 'Other';
            $byMethod[$key] = round(($byMethod[$key] ?? 0) + (float) $row->total, 2);
        }

        return [
            'date' => $today,
            'count' => (clone $base)->count(),
            'total' => round((float) (clone $base)->sum('amount'), 2),
            'by_method' => $byMethod,
        ];
    }

    /**
     * ACH (and optional method filter) payment summary for a period + sample rows.
     *
     * @return array<string, mixed>
     */
    public function paymentsByMethod(string $method = 'ACH', int $days = 30): array
    {
        $method = trim($method) !== '' ? $method : 'ACH';
        $from = now()->subDays($days)->toDateString();
        $today = now()->toDateString();

        $base = InvoicePayment::query()
            ->whereNull('voided_at')
            ->whereHas('invoice', fn ($q) => $q->where('company_id', $this->companyId))
            ->whereRaw('LOWER(payment_method) = ?', [Str::lower($method)]);

        $period = (clone $base)->whereDate('payment_date', '>=', $from);
        $todayRows = (clone $base)->whereDate('payment_date', $today);

        $sample = (clone $period)
            ->with(['invoice.customer'])
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(fn (InvoicePayment $p) => [
                'date' => optional($p->payment_date)?->format('Y-m-d'),
                'invoice' => $p->invoice?->invoice_number ?? '—',
                'customer' => $p->invoice?->customer?->company_name ?? '—',
                'amount' => (float) $p->amount,
                'method' => $p->payment_method,
            ])
            ->all();

        return [
            'method' => $method,
            'days' => $days,
            'today_count' => (clone $todayRows)->count(),
            'today_total' => round((float) (clone $todayRows)->sum('amount'), 2),
            'period_count' => (clone $period)->count(),
            'period_total' => round((float) (clone $period)->sum('amount'), 2),
            'sample' => $sample,
        ];
    }

    /** Purchase order status rollup + recent list (not only "open"). */
    public function purchaseOrderSummary(int $days = 30): array
    {
        $from = now()->subDays($days)->toDateString();

        $recent = \App\Models\PurchaseOrder::query()
            ->where('company_id', $this->companyId)
            ->whereDate('requisition_date', '>=', $from);

        $byStatus = [];
        foreach (
            (clone $recent)
                ->select('status', DB::raw('COUNT(*) as cnt'), DB::raw('SUM(total) as value'))
                ->groupBy('status')
                ->get() as $r
        ) {
            $key = trim((string) ($r->status ?? '')) !== '' ? (string) $r->status : 'unknown';
            $byStatus[$key] = [
                'count' => (int) $r->cnt,
                'value' => round((float) $r->value, 2),
            ];
        }

        $open = $this->openPurchaseOrders();

        $sample = (clone $recent)
            ->with('supplier')
            ->orderByDesc('requisition_date')
            ->limit(10)
            ->get()
            ->map(fn ($po) => [
                'po' => $po->po_number,
                'supplier' => $po->supplier?->name ?? '—',
                'status' => $po->status,
                'total' => (float) ($po->total ?? 0),
                'date' => optional($po->requisition_date)?->format('Y-m-d'),
            ])
            ->all();

        return [
            'days' => $days,
            'recent_count' => (clone $recent)->count(),
            'recent_value' => round((float) (clone $recent)->sum('total'), 2),
            'by_status' => $byStatus,
            'open' => $open,
            'sample' => $sample,
        ];
    }

    /**
     * Same set as Sales → Invoices list filter status = NOT PAID.
     *
     * @return list<array{invoice: string, customer: string, balance: float, date: string|null}>
     */
    public function unpaidInvoices(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        $rows = DB::select(
            "
            SELECT i.invoice_number, i.invoice_date, cu.company_name,
                   (i.invoice_total - COALESCE(p.paid, 0) - COALESCE(c.cred, 0)) AS bal
            FROM invoices i
            LEFT JOIN customers cu ON cu.id = i.customer_id
            LEFT JOIN (
                SELECT invoice_id, SUM(amount) AS paid FROM invoice_payments GROUP BY invoice_id
            ) p ON p.invoice_id = i.id
            LEFT JOIN (
                SELECT invoice_id, SUM(amount) AS cred FROM invoice_credits GROUP BY invoice_id
            ) c ON c.invoice_id = i.id
            WHERE i.company_id = ?
              AND i.status = 'NOT PAID'
            ORDER BY i.id DESC
            LIMIT {$limit}
            ",
            [$this->companyId]
        );

        return collect($rows)->map(fn ($r) => [
            'invoice' => (string) $r->invoice_number,
            'customer' => $r->company_name ?: '—',
            'balance' => round((float) $r->bal, 2),
            'date' => $r->invoice_date ? substr((string) $r->invoice_date, 0, 10) : null,
        ])->all();
    }

    /** Open sales orders not fully invoiced / open status. */
    public function pipeline(): array
    {
        $base = SalesOrder::query()
            ->where('company_id', $this->companyId)
            ->whereNotIn('status', ['Invoiced', 'Cancelled', 'Void', 'Closed', 'Credit']);

        $sample = (clone $base)
            ->with('customer')
            ->orderByDesc('order_date')
            ->limit(8)
            ->get();

        return [
            'open_orders' => (clone $base)->count(),
            'open_value' => round((float) (clone $base)->sum('total'), 2),
            'sample' => $sample->map(fn (SalesOrder $o) => [
                'order' => $o->order_number,
                'customer' => $o->customer?->company_name,
                'status' => $o->status,
                'total' => (float) $o->total,
                'date' => optional($o->order_date)?->format('Y-m-d'),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function invoicesToday(): array
    {
        $today = now()->toDateString();
        $q = Invoice::query()
            ->where('company_id', $this->companyId)
            ->whereDate('invoice_date', $today)
            ->whereRaw("UPPER(status) NOT IN ('VOID', 'CANCELLED')");

        $count = (clone $q)->count();
        $total = (float) (clone $q)->sum('invoice_total');

        $rows = (clone $q)
            ->with('customer')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (Invoice $i) => [
                'invoice' => $i->invoice_number,
                'customer' => $i->customer?->company_name ?? '—',
                'total' => (float) $i->invoice_total,
                'status' => $i->status,
            ])
            ->all();

        return [
            'date' => $today,
            'count' => $count,
            'total' => round($total, 2),
            'sample' => $rows,
        ];
    }

    /** Open purchase orders (not received / closed). */
    public function openPurchaseOrders(): array
    {
        $base = \App\Models\PurchaseOrder::query()
            ->where('company_id', $this->companyId)
            ->whereNotIn('status', ['Received', 'Closed', 'Cancelled', 'Void', 'Complete', 'Completed']);

        $sample = (clone $base)
            ->with('supplier')
            ->orderByDesc('requisition_date')
            ->limit(10)
            ->get();

        return [
            'count' => (clone $base)->count(),
            'value' => round((float) (clone $base)->sum('total'), 2),
            'sample' => $sample->map(fn ($po) => [
                'po' => $po->po_number,
                'supplier' => $po->supplier?->name ?? '—',
                'status' => $po->status,
                'total' => (float) ($po->total ?? 0),
                'date' => optional($po->requisition_date)?->format('Y-m-d'),
            ])->all(),
        ];
    }

    /** @return list<array{name: string, orders: int, revenue: float}> */
    public function topCustomers(int $days = 30, int $limit = 10): array
    {
        $from = now()->subDays($days)->toDateString();

        $rows = Invoice::query()
            ->selectRaw('customer_id, COUNT(*) as orders, SUM(invoice_total) as revenue')
            ->where('company_id', $this->companyId)
            ->whereDate('invoice_date', '>=', $from)
            ->whereRaw("UPPER(status) NOT IN ('VOID', 'CANCELLED')")
            ->whereNotNull('customer_id')
            ->groupBy('customer_id')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get();

        $names = Customer::query()
            ->whereIn('id', $rows->pluck('customer_id'))
            ->pluck('company_name', 'id');

        return $rows->map(fn ($r) => [
            'name' => $names[$r->customer_id] ?? 'Customer #'.$r->customer_id,
            'orders' => (int) $r->orders,
            'revenue' => (float) $r->revenue,
        ])->all();
    }

    /** @return array<string, mixed> */
    public function creditMemosSummary(int $days = 30): array
    {
        $from = now()->subDays($days)->toDateString();
        $q = \App\Models\CreditMemo::query()
            ->where('company_id', $this->companyId)
            ->whereDate('memo_date', '>=', $from)
            ->whereRaw("UPPER(status) NOT IN ('VOID', 'CANCELLED')");

        $count = (clone $q)->count();
        $total = (float) (clone $q)->sum('amount');

        $sample = (clone $q)
            ->with('customer')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn ($m) => [
                'memo' => $m->memo_number ?: ('#'.$m->id),
                'customer' => $m->customer?->company_name ?? '—',
                'amount' => (float) $m->amount,
                'status' => $m->status,
            ])
            ->all();

        return [
            'days' => $days,
            'count' => $count,
            'total' => round($total, 2),
            'sample' => $sample,
        ];
    }

    /** Active customers on file. */
    public function customersSummary(): array
    {
        $active = Customer::query()
            ->where('company_id', $this->companyId)
            ->where('is_inactive', false)
            ->count();
        $inactive = Customer::query()
            ->where('company_id', $this->companyId)
            ->where('is_inactive', true)
            ->count();

        return [
            'active' => $active,
            'inactive' => $inactive,
            'total' => $active + $inactive,
        ];
    }

    /**
     * Distinct manufacturers from items (free-text on item master).
     *
     * @return list<array{name: string, items: int, active: int}>
     */
    public function manufacturersList(): array
    {
        $rows = Item::query()
            ->where('company_id', $this->companyId)
            ->whereNotNull('manufacturer')
            ->where('manufacturer', '!=', '')
            ->selectRaw('manufacturer, COUNT(*) as items, SUM(CASE WHEN is_inactive = 0 THEN 1 ELSE 0 END) as active')
            ->groupBy('manufacturer')
            ->orderBy('manufacturer')
            ->get();

        return $rows->map(fn ($r) => [
            'name' => trim((string) $r->manufacturer),
            'items' => (int) $r->items,
            'active' => (int) $r->active,
        ])->filter(fn ($r) => $r['name'] !== '')->values()->all();
    }

    public function money(float $n): string
    {
        return '$'.number_format($n, 2);
    }

    /**
     * Speak invoice / PO / SKU codes digit-by-digit (not "one million" / "lakh").
     * Example: 1068471 → "1 0 6 8 4 7 1"
     */
    public function speakCode(string $code): string
    {
        $code = trim($code);
        if ($code === '' || $code === '—') {
            return '';
        }

        $out = [];
        $len = mb_strlen($code);
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($code, $i, 1);
            if (ctype_digit($ch)) {
                $out[] = $ch;
            } elseif (ctype_alpha($ch)) {
                $out[] = mb_strtoupper($ch);
            } elseif ($ch === '-' || $ch === '_') {
                $out[] = 'dash';
            }
        }

        return implode(' ', $out);
    }

    /**
     * Rewrite long numeric IDs in free text so TTS does not say millions/lakhs.
     * Money like $17,130.91 is left alone.
     */
    public function speakableIdsInText(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        return preg_replace_callback(
            '/(?<![\d.$])(\d{5,})(?![\d.])/',
            fn (array $m): string => $this->speakCode($m[1]),
            $text
        ) ?? $text;
    }

    /**
     * Money for speech without lakh/million style: "17 130 dollars and 91 cents".
     */
    public function speakMoney(float $n): string
    {
        $n = round($n, 2);
        $negative = $n < 0;
        $n = abs($n);
        $dollars = (int) floor($n);
        $cents = (int) round(($n - $dollars) * 100);
        // Group as thousands with spaces so TTS says "seventeen one thirty" style groups, not "lakh"
        $grouped = str_replace(',', ' ', number_format($dollars));
        $out = ($negative ? 'minus ' : '').$grouped.' dollar'.($dollars === 1 ? '' : 's');
        if ($cents > 0) {
            $out .= ' and '.$cents.' cent'.($cents === 1 ? '' : 's');
        }

        return $out;
    }

    /**
     * Plain-language script for screen readers / Read aloud on Insights.
     *
     * @param  array<string, mixed>  $overview
     * @param  list<array{at?: string, po_number?: string, text?: string}>  $adminAlerts
     */
    public function speakScript(array $overview, array $adminAlerts = []): string
    {
        $parts = [];
        $parts[] = 'POS AI Insights. As of '.trim((string) ($overview['as_of'] ?? 'now')).'.';

        if ($adminAlerts !== []) {
            $parts[] = 'Admin alerts: '.count($adminAlerts).'.';
            foreach (array_slice($adminAlerts, 0, 8) as $i => $alert) {
                $po = trim((string) ($alert['po_number'] ?? ''));
                $text = $this->speakableIdsInText(trim((string) ($alert['text'] ?? '')));
                $line = ($i + 1).'.';
                if ($po !== '' && $po !== '—') {
                    $line .= ' Purchase order '.$this->speakCode($po).'.';
                }
                if ($text !== '') {
                    $line .= ' '.$text;
                }
                $parts[] = $line;
            }
        } else {
            $parts[] = 'No admin alerts.';
        }

        $salesToday = (float) data_get($overview, 'sales.today.total', 0);
        $salesInv = (int) data_get($overview, 'sales.today.invoices', data_get($overview, 'sales.today.orders', 0));
        $sales30 = (float) data_get($overview, 'sales.last_30_days.total', 0);
        $parts[] = 'Sales today '.$this->speakMoney($salesToday).' across '.$salesInv.' invoices. Last 30 days '.$this->speakMoney($sales30).'.';

        $need = (int) data_get($overview, 'inventory.need_attention', 0);
        $products = (int) data_get($overview, 'inventory.products', 0);
        $oos = (int) data_get($overview, 'inventory.out_of_stock', 0);
        $below = (int) data_get($overview, 'inventory.below_reorder', 0);
        $parts[] = 'Inventory: '.$need.' of '.$products.' products need attention. '.$oos.' out of stock, '.$below.' below reorder.';

        $ar = (float) data_get($overview, 'invoices.outstanding', 0);
        $open = (int) data_get($overview, 'invoices.open', 0);
        $overdue = (int) data_get($overview, 'invoices.overdue', 0);
        $overdueAmt = (float) data_get($overview, 'invoices.overdue_amount', 0);
        $parts[] = 'Invoices: '.$this->speakMoney($ar).' outstanding on '.$open.' not paid invoices. '.$overdue.' older open totaling '.$this->speakMoney($overdueAmt).'.';

        $pipelineOpen = (int) data_get($overview, 'sales_pipeline.open_orders', 0);
        $pipelineVal = (float) data_get($overview, 'sales_pipeline.open_value', 0);
        $poOpen = (int) data_get($overview, 'purchase_orders_open.count', 0);
        $poVal = (float) data_get($overview, 'purchase_orders_open.value', 0);
        $payCount = (int) data_get($overview, 'payments_today.count', 0);
        $payTotal = (float) data_get($overview, 'payments_today.total', 0);
        $parts[] = 'Open sales orders '.$pipelineOpen.' totaling '.$this->speakMoney($pipelineVal)
            .'. Open purchase orders '.$poOpen.' totaling '.$this->speakMoney($poVal)
            .'. Payments today '.$payCount.' totaling '.$this->speakMoney($payTotal).'.';

        $actions = (array) ($overview['actions'] ?? []);
        if ($actions === []) {
            $parts[] = 'Suggested actions: none urgent.';
        } else {
            $parts[] = 'Suggested actions: '.count($actions).'.';
            foreach (array_slice($actions, 0, 8) as $i => $a) {
                $title = trim((string) ($a['title'] ?? 'Action'));
                $detail = $this->speakableIdsInText(trim((string) ($a['detail'] ?? '')));
                $priority = trim((string) ($a['priority'] ?? ''));
                $line = ($i + 1).'. '.($priority !== '' ? $priority.'. ' : '').$title;
                if ($detail !== '') {
                    $line .= '. '.$detail;
                }
                $parts[] = $line;
            }
        }

        return preg_replace('/\s+/', ' ', implode(' ', $parts)) ?: 'POS AI Insights. No data.';
    }

    /**
     * Short script for a newly arrived admin alert (auto voice).
     *
     * @param  list<array{at?: string, po_number?: string, text?: string}>  $alerts
     */
    public function speakNewAdminAlerts(array $alerts, int $limit = 3): string
    {
        if ($alerts === []) {
            return '';
        }
        $parts = ['New POS AI admin alert.'];
        foreach (array_slice($alerts, 0, max(1, $limit)) as $alert) {
            $po = trim((string) ($alert['po_number'] ?? ''));
            $text = $this->speakableIdsInText(trim((string) ($alert['text'] ?? '')));
            if ($po !== '' && $po !== '—') {
                $parts[] = 'Purchase order '.$this->speakCode($po).'.';
            }
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return preg_replace('/\s+/', ' ', implode(' ', $parts)) ?: '';
    }
}
