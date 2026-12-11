<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Support\EcomAdmin\EcomOrderStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ecommerce sales reports (online orders only). */
class EcomAdminReportController extends EcomAdminController
{
    public function index(Request $request)
    {
        [$start, $end, $range] = $this->dateRange($request->query('from'), $request->query('to'), $request->query('range'));
        $data = $this->build($start, $end);

        return view('ecom-admin.reports.index', $data + [
            'filters' => ['range' => $range, 'from' => $start->toDateString(), 'to' => $end->toDateString()],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$start, $end] = $this->dateRange($request->query('from'), $request->query('to'), $request->query('range'));
        $data = $this->build($start, $end);

        $name = 'ecommerce-sales-'.$start->format('Ymd').'-'.$end->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($data, $start, $end) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Ecommerce sales report', $start->toDateString().' to '.$end->toDateString()]);
            fputcsv($out, []);
            fputcsv($out, ['Revenue', number_format($data['summary']['revenue'], 2, '.', '')]);
            fputcsv($out, ['Orders', $data['summary']['orders']]);
            fputcsv($out, ['Average order', number_format($data['summary']['aov'], 2, '.', '')]);
            fputcsv($out, ['Units', $data['summary']['units']]);
            fputcsv($out, ['Customers', $data['summary']['customers']]);
            fputcsv($out, ['Cancelled orders', $data['summary']['cancelled']]);
            fputcsv($out, []);
            fputcsv($out, ['Date', 'Orders', 'Revenue']);
            foreach ($data['daily'] as $d) {
                fputcsv($out, [$d['date'], $d['orders'], number_format($d['amount'], 2, '.', '')]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Item code', 'Product', 'Qty', 'Revenue', 'Orders']);
            foreach ($data['products'] as $p) {
                fputcsv($out, [$p->item_code, $p->description, (float) $p->qty, number_format((float) $p->amount, 2, '.', ''), (int) $p->orders]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Customer #', 'Customer', 'Orders', 'Revenue']);
            foreach ($data['customers'] as $c) {
                fputcsv($out, [$c->code, $c->name, (int) $c->orders, number_format((float) $c->amount, 2, '.', '')]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    /** @return array<string, mixed> */
    private function build(Carbon $start, Carbon $end): array
    {
        $companyId = $this->companyId();
        $orders = fn () => DB::table('sales_orders as o')
            ->leftJoin('ecom_order_meta as m', 'm.sales_order_id', '=', 'o.id')
            ->where('o.company_id', $companyId)
            ->where('o.order_source', 'ecommerce')
            ->whereBetween('o.created_at', [$start, $end]);
        $valid = fn ($q) => $q->where(fn ($w) => $w->whereNull('m.ecom_status')->orWhere('m.ecom_status', '!=', 'cancelled'));

        $sum = $orders()->tap($valid)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(o.total), 0) as amount, COALESCE(SUM(o.tax), 0) as tax, COUNT(DISTINCT o.customer_id) as customers')
            ->first();
        $units = (float) DB::table('sales_order_lines as l')
            ->joinSub($orders()->tap($valid)->select('o.id'), 'vo', 'vo.id', '=', 'l.sales_order_id')
            ->sum('l.qty_ordered');
        $cancelled = $orders()->where('m.ecom_status', 'cancelled')->count();

        // Previous period of the same length, for the change %.
        $days = max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $prevStart = $start->copy()->subDays($days);
        $prevEnd = $start->copy()->subSecond();
        $prev = DB::table('sales_orders as o')
            ->leftJoin('ecom_order_meta as m', 'm.sales_order_id', '=', 'o.id')
            ->where('o.company_id', $companyId)
            ->where('o.order_source', 'ecommerce')
            ->whereBetween('o.created_at', [$prevStart, $prevEnd])
            ->tap($valid)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(o.total), 0) as amount')
            ->first();

        $byDay = $orders()->tap($valid)
            ->selectRaw('DATE(o.created_at) as d, COUNT(*) as n, COALESCE(SUM(o.total), 0) as amount')
            ->groupBy(DB::raw('DATE(o.created_at)'))
            ->get()
            ->keyBy(fn ($r) => (string) $r->d);

        // Long ranges are grouped by month so the chart stays readable.
        $monthly = $days > 92;
        $daily = collect();
        if ($monthly) {
            $cursor = $start->copy()->startOfMonth();
            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m');
                $rows = $byDay->filter(fn ($r, $d) => str_starts_with($d, $key));
                $daily->push(['date' => $key, 'label' => $cursor->format('M Y'), 'short' => $cursor->format('M'), 'orders' => (int) $rows->sum('n'), 'amount' => (float) $rows->sum('amount')]);
                $cursor->addMonth();
            }
        } else {
            for ($i = 0; $i < $days; $i++) {
                $day = $start->copy()->startOfDay()->addDays($i);
                $row = $byDay->get($day->toDateString());
                $daily->push(['date' => $day->toDateString(), 'label' => $day->format('M j'), 'short' => $day->format('j'), 'orders' => (int) ($row->n ?? 0), 'amount' => (float) ($row->amount ?? 0)]);
            }
        }

        $products = DB::table('sales_order_lines as l')
            ->joinSub($orders()->tap($valid)->select('o.id'), 'vo', 'vo.id', '=', 'l.sales_order_id')
            ->groupBy('l.item_code', 'l.description')
            ->selectRaw('l.item_code, l.description, SUM(l.qty_ordered) as qty, SUM(l.line_total) as amount, COUNT(DISTINCT l.sales_order_id) as orders')
            ->orderByDesc('amount')
            ->limit(20)
            ->get();

        $customers = $orders()->tap($valid)
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->groupBy('o.customer_id', 'c.customer_id', 'c.company_name', 'c.contact')
            ->selectRaw('o.customer_id as id, c.customer_id as code, COALESCE(c.company_name, c.contact) as name, COUNT(*) as orders, SUM(o.total) as amount')
            ->orderByDesc('amount')
            ->limit(10)
            ->get();

        // ONLY_FULL_GROUP_BY: group by column; map null → placed in PHP.
        $statusRows = $orders()
            ->selectRaw('m.ecom_status as st, COUNT(*) as n, COALESCE(SUM(o.total), 0) as amount')
            ->groupBy('m.ecom_status')
            ->get()
            ->reduce(function (array $carry, object $row) {
                $key = ($row->st !== null && $row->st !== '') ? (string) $row->st : 'placed';
                if (! isset($carry[$key])) {
                    $carry[$key] = (object) ['n' => 0, 'amount' => 0.0];
                }
                $carry[$key]->n += (int) $row->n;
                $carry[$key]->amount += (float) $row->amount;

                return $carry;
            }, []);
        $statuses = collect(EcomOrderStatus::ALL)->map(fn ($label, $key) => [
            'key' => $key,
            'label' => $label,
            'tone' => EcomOrderStatus::tone($key),
            'orders' => (int) ($statusRows[$key]->n ?? 0),
            'amount' => (float) ($statusRows[$key]->amount ?? 0),
        ])->values();

        $revenue = (float) ($sum->amount ?? 0);
        $n = (int) ($sum->n ?? 0);
        $prevRevenue = (float) ($prev->amount ?? 0);

        return [
            'summary' => [
                'revenue' => $revenue,
                'orders' => $n,
                'aov' => $n ? $revenue / $n : 0.0,
                'tax' => (float) ($sum->tax ?? 0),
                'units' => $units,
                'customers' => (int) ($sum->customers ?? 0),
                'cancelled' => $cancelled,
                'prev_revenue' => $prevRevenue,
                'prev_orders' => (int) ($prev->n ?? 0),
                'change' => $prevRevenue > 0 ? (($revenue - $prevRevenue) / $prevRevenue) * 100 : null,
            ],
            'daily' => $daily,
            'monthly' => $monthly,
            'products' => $products,
            'customers' => $customers,
            'statuses' => $statuses,
        ];
    }
}
