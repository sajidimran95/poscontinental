<?php

namespace App\Support\Reports;

use App\Models\Item;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Item Velocity Report — how fast each item sells over a date window.
 *
 * Counts **invoiced** sales (sales order with no invoice is not a sale).
 * Orders not invoiced yet are shown separately (open_qty / open_sales / open_orders,
 * by order_date in the window) and never change rank, class or Qty Sold.
 * Date window uses invoice_date; qty prefers qty_shipped when set, else qty_ordered.
 * Same as MSA: returns reduce that customer's in-period sales; orphan returns
 * (no matching sale in period for that customer) are not counted.
 *
 * Per item: invoices, customers, qty sold, sales $, avg/day, avg/week, avg/month,
 * on hand, days of supply, last sold, rank and an ABC velocity class
 * (A = Fast ≈ top 80% of volume, B = Medium next 15%, C = Slow last 5%, N = No Sale).
 */
class ItemVelocityReport
{
    public const CLASS_LABELS = [
        'A' => 'Fast',
        'B' => 'Medium',
        'C' => 'Slow',
        'N' => 'No Sale',
    ];

    /**
     * @param  array{
     *     dateFrom: string, dateTo: string,
     *     customerId?: int|null, categoryIds?: array<int>, manufacturer?: string|null,
     *     basis?: string, sort?: string, includeNoSales?: bool, velocityClass?: string
     * }  $criteria
     * @return array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>, days: int}
     */
    public static function build(int $companyId, array $criteria): array
    {
        $from = (string) $criteria['dateFrom'];
        $to = (string) $criteria['dateTo'];
        $customerId = ! empty($criteria['customerId']) ? (int) $criteria['customerId'] : null;
        $categoryIds = array_values(array_unique(array_filter(array_map('intval', (array) ($criteria['categoryIds'] ?? ($criteria['categoryId'] ?? []))))));
        $manufacturer = trim((string) ($criteria['manufacturer'] ?? ''));
        $basis = ($criteria['basis'] ?? 'qty') === 'sales' ? 'sales' : 'qty';
        $sort = (string) ($criteria['sort'] ?? 'rank');
        $includeNoSales = (bool) ($criteria['includeNoSales'] ?? false);
        $classFilter = (string) ($criteria['velocityClass'] ?? '');

        $days = max(1, (int) Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1);
        $itemFiltered = $categoryIds !== [] || $manufacturer !== '';

        // ---- 1) Aggregate invoiced lines only (uninvoiced SOs do not count as sales) ----
        $base = DB::table('sales_order_lines as sol')
            ->join('sales_orders as so', 'so.id', '=', 'sol.sales_order_id')
            ->join('invoices as inv', 'inv.sales_order_id', '=', 'so.id')
            ->where('so.company_id', $companyId)
            ->where('inv.company_id', $companyId)
            ->whereDate('inv.invoice_date', '>=', $from)
            ->whereDate('inv.invoice_date', '<=', $to)
            ->whereRaw("UPPER(COALESCE(so.status, '')) NOT IN ('VOID', 'VOIDED', 'CANCELLED', 'CANCELED')")
            ->whereRaw("UPPER(COALESCE(inv.status, '')) NOT IN ('VOID', 'VOIDED', 'CANCELLED', 'CANCELED')")
            ->when($customerId, fn ($q) => $q->where('so.customer_id', $customerId));

        if ($itemFiltered) {
            $base->join('items as it', 'it.id', '=', 'sol.item_id')
                ->when($categoryIds !== [], fn ($q) => $q->whereIn('it.category_id', $categoryIds))
                ->when($manufacturer !== '', fn ($q) => $q->where('it.manufacturer', $manufacturer));
        }

        // Prefer shipped qty when present (incl. signed returns); else ordered.
        $lineQty = 'CASE WHEN ABS(COALESCE(sol.qty_shipped, 0)) > 0.00001 THEN sol.qty_shipped ELSE sol.qty_ordered END';

        // Per customer first (MSA-style): orphan returns do not reduce other customers' sales.
        $custAggSelect = [
            DB::raw('MAX(sol.item_code) as item_code'),
            DB::raw('MAX(sol.description) as line_description'),
            DB::raw('MAX(sol.uom) as line_uom'),
            DB::raw('SUM('.$lineQty.') as qty'),
            DB::raw('SUM(sol.qty_shipped) as qty_shipped'),
            DB::raw('SUM(sol.line_total) as sales'),
            DB::raw('COUNT(DISTINCT inv.id) as orders'),
            DB::raw('MIN(inv.invoice_date) as first_sold'),
            DB::raw('MAX(inv.invoice_date) as last_sold'),
        ];

        $byItemCust = (clone $base)
            ->whereNotNull('sol.item_id')
            ->groupBy('sol.item_id', 'so.customer_id')
            ->get(array_merge(['sol.item_id', 'so.customer_id'], $custAggSelect));

        $byItem = $byItemCust
            ->groupBy(fn ($r) => (int) $r->item_id)
            ->map(function (Collection $rows) {
                $positive = $rows->filter(fn ($r) => (float) $r->qty > 0.00001);
                $first = $rows->first();

                return (object) [
                    'item_id' => $first->item_id,
                    'item_code' => $first->item_code,
                    'line_description' => $first->line_description,
                    'line_uom' => $first->line_uom,
                    'qty' => (float) $positive->sum(fn ($r) => (float) $r->qty),
                    'qty_shipped' => (float) $positive->sum(fn ($r) => (float) $r->qty_shipped),
                    'sales' => (float) $positive->sum(fn ($r) => (float) $r->sales),
                    'orders' => (int) $positive->sum(fn ($r) => (int) $r->orders),
                    'customers' => $positive->count(),
                    'first_sold' => $positive->min('first_sold') ?? $first->first_sold,
                    'last_sold' => $positive->max('last_sold') ?? $first->last_sold,
                ];
            })
            ->values();

        // Lines without an item link (free-typed codes) — only when no item filter applies.
        $byCode = collect();
        if (! $itemFiltered) {
            $byCodeCust = (clone $base)
                ->whereNull('sol.item_id')
                ->whereNotNull('sol.item_code')
                ->where('sol.item_code', '!=', '')
                ->groupBy('sol.item_code', 'so.customer_id')
                ->get(array_merge(['sol.item_code', 'so.customer_id'], $custAggSelect));

            $byCode = $byCodeCust
                ->groupBy(fn ($r) => (string) $r->item_code)
                ->map(function (Collection $rows) {
                    $positive = $rows->filter(fn ($r) => (float) $r->qty > 0.00001);
                    $first = $rows->first();

                    return (object) [
                        'item_code' => $first->item_code,
                        'line_description' => $first->line_description,
                        'line_uom' => $first->line_uom,
                        'qty' => (float) $positive->sum(fn ($r) => (float) $r->qty),
                        'qty_shipped' => (float) $positive->sum(fn ($r) => (float) $r->qty_shipped),
                        'sales' => (float) $positive->sum(fn ($r) => (float) $r->sales),
                        'orders' => (int) $positive->sum(fn ($r) => (int) $r->orders),
                        'customers' => $positive->count(),
                        'first_sold' => $positive->min('first_sold') ?? $first->first_sold,
                        'last_sold' => $positive->max('last_sold') ?? $first->last_sold,
                    ];
                })
                ->values();
        }

        // ---- 1b) Ordered but not invoiced yet (open sales orders in the window, by order date) ----
        $openQuery = DB::table('sales_order_lines as sol')
            ->join('sales_orders as so', 'so.id', '=', 'sol.sales_order_id')
            ->where('so.company_id', $companyId)
            ->whereNotNull('sol.item_id')
            ->whereDate('so.order_date', '>=', $from)
            ->whereDate('so.order_date', '<=', $to)
            ->whereRaw("UPPER(COALESCE(so.status, '')) NOT IN ('VOID', 'VOIDED', 'CANCELLED', 'CANCELED')")
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('invoices as inv2')
                    ->whereColumn('inv2.sales_order_id', 'so.id')
                    ->whereRaw("UPPER(COALESCE(inv2.status, '')) NOT IN ('VOID', 'VOIDED', 'CANCELLED', 'CANCELED')");
            })
            ->when($customerId, fn ($q) => $q->where('so.customer_id', $customerId));

        if ($itemFiltered) {
            $openQuery->join('items as it', 'it.id', '=', 'sol.item_id')
                ->when($categoryIds !== [], fn ($q) => $q->whereIn('it.category_id', $categoryIds))
                ->when($manufacturer !== '', fn ($q) => $q->where('it.manufacturer', $manufacturer));
        }

        $openByItem = $openQuery
            ->groupBy('sol.item_id')
            ->get([
                'sol.item_id',
                DB::raw('SUM(sol.qty_ordered) as open_qty'),
                DB::raw('SUM(sol.line_total) as open_sales'),
                DB::raw('COUNT(DISTINCT so.id) as open_orders'),
            ])
            ->filter(fn ($r) => (float) $r->open_qty > 0.00001)
            ->keyBy(fn ($r) => (int) $r->item_id);

        // ---- 2) Item master data ----
        $itemIds = array_values(array_unique(array_merge(
            $byItem->pluck('item_id')->map(fn ($v) => (int) $v)->all(),
            $openByItem->keys()->map(fn ($v) => (int) $v)->all(),
        )));

        $itemQuery = Item::query()
            ->with(['category:id,name'])
            ->where('company_id', $companyId);

        if ($includeNoSales) {
            $itemQuery->where(function ($q) use ($itemIds) {
                $q->where('is_inactive', false);
                if ($itemIds !== []) {
                    $q->orWhereIn('id', $itemIds);
                }
            })
                ->when($categoryIds !== [], fn ($q) => $q->whereIn('category_id', $categoryIds))
                ->when($manufacturer !== '', fn ($q) => $q->where('manufacturer', $manufacturer));
        } else {
            $itemQuery->whereIn('id', $itemIds === [] ? [0] : $itemIds);
        }

        $items = $itemQuery->get([
            'id', 'item_code', 'description', 'manufacturer', 'category_id',
            'quantity_in_stock', 'allocated_qty', 'on_order_qty', 'reorder_point',
        ])->keyBy('id');

        // ---- 3) Shape rows ----
        $rows = collect();
        $agg = $byItem->keyBy(fn ($r) => (int) $r->item_id);

        foreach ($items as $id => $item) {
            $a = $agg->get((int) $id);
            $rows->push(self::row($a, $item, $days, $openByItem->get((int) $id)));
        }
        foreach ($byCode as $a) {
            $rows->push(self::row($a, null, $days));
        }

        // Returns net against sales — qty <= 0 is not a sale. Items with only
        // not-invoiced orders stay visible (hide the rest unless includeNoSales).
        if (! $includeNoSales) {
            $rows = $rows->filter(fn ($r) => (float) ($r['qty'] ?? 0) > 0 || (float) ($r['open_qty'] ?? 0) > 0)->values();
        }

        // ---- 4) Rank + ABC class ----
        $metric = $basis === 'sales' ? 'sales' : 'qty';
        $rows = $rows->sortByDesc(fn ($r) => $r[$metric])->values();
        $grandMetric = (float) $rows->sum(fn ($r) => max(0, $r[$metric]));
        $running = 0.0;
        $rank = 0;
        $rows = $rows->map(function ($r) use (&$running, &$rank, $grandMetric, $metric) {
            $value = (float) $r[$metric];
            if ($value <= 0 || $r['qty'] <= 0) {
                $r['rank'] = null;
                $r['class'] = 'N';
                $r['share'] = 0.0;

                return $r;
            }
            $rank++;
            $prevShare = $grandMetric > 0 ? $running / $grandMetric : 0;
            $running += $value;
            $r['rank'] = $rank;
            $r['share'] = $grandMetric > 0 ? $value / $grandMetric : 0.0;
            $r['class'] = $prevShare < 0.80 ? 'A' : ($prevShare < 0.95 ? 'B' : 'C');

            return $r;
        });

        // Class breakdown is computed before the class filter so every bucket stays visible.
        $byClass = [];
        foreach (array_keys(self::CLASS_LABELS) as $cls) {
            $set = $rows->where('class', $cls);
            $byClass[$cls] = [
                'label' => self::CLASS_LABELS[$cls],
                'items' => $set->count(),
                'qty' => (float) $set->sum('qty'),
                'sales' => (float) $set->sum('sales'),
            ];
        }

        if (isset(self::CLASS_LABELS[$classFilter])) {
            $rows = $rows->filter(fn ($r) => $r['class'] === $classFilter)->values();
        }

        // ---- 5) Sort ----
        $rows = match ($sort) {
            'qty' => $rows->sortByDesc('qty'),
            'sales' => $rows->sortByDesc('sales'),
            'orders' => $rows->sortByDesc('orders'),
            'supply' => $rows->sortBy(fn ($r) => $r['days_supply'] ?? PHP_INT_MAX),
            'code' => $rows->sortBy(fn ($r) => mb_strtoupper((string) $r['item_code'])),
            default => $rows->sortBy(fn ($r) => $r['rank'] ?? PHP_INT_MAX),
        };
        $rows = $rows->values();

        // ---- 6) Summary ----
        $totalQty = (float) $rows->sum('qty');
        $totalSales = (float) $rows->sum('sales');
        return [
            'rows' => $rows,
            'days' => $days,
            'summary' => [
                'items' => $rows->count(),
                'sold_items' => $rows->where('qty', '>', 0)->count(),
                'qty' => $totalQty,
                'sales' => $totalSales,
                'orders' => (int) (clone $base)->distinct()->count('inv.id'),
                'avg_day' => $totalQty / $days,
                'open_qty' => (float) $rows->sum('open_qty'),
                'open_sales' => (float) $rows->sum('open_sales'),
                'open_orders' => (int) $openByItem->sum('open_orders'),
                'low_supply' => $rows->filter(fn ($r) => $r['days_supply'] !== null && $r['days_supply'] < 14)->count(),
                'by_class' => $byClass,
                'basis' => $basis,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function row(?object $a, ?Item $item, int $days, ?object $open = null): array
    {
        $qty = (float) ($a->qty ?? 0);
        $avgDay = $qty / $days;
        $onHand = $item ? (float) $item->quantity_in_stock : null;
        $daysSupply = ($onHand !== null && $avgDay > 0) ? max(0, $onHand) / $avgDay : null;

        return [
            'item_id' => $item?->id,
            'item_code' => (string) ($item?->item_code ?: ($a->item_code ?? '')),
            'description' => (string) ($item?->description ?: ($a->line_description ?? '')),
            'category' => (string) ($item?->category?->name ?? ''),
            'manufacturer' => (string) ($item?->manufacturer ?? ''),
            'uom' => (string) ($a->line_uom ?? ''),
            'orders' => (int) ($a->orders ?? 0),
            'customers' => (int) ($a->customers ?? 0),
            'qty' => $qty,
            'qty_shipped' => (float) ($a->qty_shipped ?? 0),
            'sales' => (float) ($a->sales ?? 0),
            'open_qty' => (float) ($open->open_qty ?? 0),
            'open_sales' => (float) ($open->open_sales ?? 0),
            'open_orders' => (int) ($open->open_orders ?? 0),
            'avg_price' => $qty > 0 ? (float) ($a->sales ?? 0) / $qty : 0.0,
            'avg_day' => $avgDay,
            'avg_week' => $avgDay * 7,
            'avg_month' => $avgDay * 30,
            'on_hand' => $onHand,
            'on_order' => $item ? (float) $item->on_order_qty : null,
            'days_supply' => $daysSupply,
            'first_sold' => ! empty($a->first_sold) ? Carbon::parse($a->first_sold) : null,
            'last_sold' => ! empty($a->last_sold) ? Carbon::parse($a->last_sold) : null,
            'rank' => null,
            'class' => 'N',
            'share' => 0.0,
        ];
    }
}
