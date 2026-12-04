<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\Customer;
use App\Models\EcomCart;
use App\Support\EcomAdmin\EcomOrderStatus;
use Illuminate\Support\Facades\DB;

class EcomAdminDashboardController extends EcomAdminController
{
    public function index()
    {
        $companyId = $this->companyId();

        $today = (clone $this->salesQuery())->where('sales_orders.created_at', '>=', now()->startOfDay());
        $month = (clone $this->salesQuery())->where('sales_orders.created_at', '>=', now()->startOfMonth());
        $last30 = (clone $this->salesQuery())->where('sales_orders.created_at', '>=', now()->subDays(29)->startOfDay());

        $openStatuses = EcomOrderStatus::open();
        $openOrders = $this->ordersQuery()
            ->where(fn ($q) => $q->whereNull('m.ecom_status')->orWhereIn('m.ecom_status', $openStatuses))
            ->count();
        $newOrders = $this->ordersQuery()
            ->where(fn ($q) => $q->whereNull('m.ecom_status')->orWhere('m.ecom_status', 'placed'))
            ->count();

        $cartStats = DB::table('ecom_carts as c')
            ->join('ecom_cart_items as ci', 'ci.ecom_cart_id', '=', 'c.id')
            ->where('c.company_id', $companyId)
            ->whereNotNull('c.customer_id')
            ->selectRaw('COUNT(DISTINCT c.id) as carts, COALESCE(SUM(ci.quantity), 0) as qty')
            ->first();

        $onlineCustomers = Customer::query()
            ->where('company_id', $companyId)
            ->where(fn ($q) => $q->whereNotNull('web_registered_at')->orWhere('portal_active', true))
            ->count();
        $pendingApps = Customer::query()
            ->where('company_id', $companyId)
            ->whereNotNull('web_registered_at')
            ->where('web_status', 'pending')
            ->count();

        // Revenue by day, last 14 days.
        $start = now()->subDays(13)->startOfDay();
        $byDay = (clone $this->salesQuery())
            ->where('sales_orders.created_at', '>=', $start)
            ->reorder()
            ->select(DB::raw('DATE(sales_orders.created_at) as d'), DB::raw('COUNT(*) as n'), DB::raw('COALESCE(SUM(sales_orders.total), 0) as amount'))
            ->groupBy(DB::raw('DATE(sales_orders.created_at)'))
            ->get()
            ->keyBy(fn ($r) => (string) $r->d);
        $chart = collect(range(0, 13))->map(function (int $i) use ($start, $byDay) {
            $day = $start->copy()->addDays($i);
            $row = $byDay->get($day->toDateString());

            return ['label' => $day->format('M j'), 'short' => $day->format('D'), 'amount' => (float) ($row->amount ?? 0), 'orders' => (int) ($row->n ?? 0)];
        });

        $recentOrders = $this->ordersQuery()->with('customer:id,customer_id,company_name,contact')
            ->orderByDesc('sales_orders.id')->limit(8)->get();

        $activeCarts = EcomCart::query()
            ->where('company_id', $companyId)
            ->whereNotNull('customer_id')
            ->whereHas('items')
            ->with('customer:id,customer_id,company_name,contact')
            ->withCount('items')
            ->withSum('items as qty_sum', 'quantity')
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get();

        $topProducts = DB::table('sales_order_lines as l')
            ->join('sales_orders as o', 'o.id', '=', 'l.sales_order_id')
            ->leftJoin('ecom_order_meta as m', 'm.sales_order_id', '=', 'o.id')
            ->where('o.company_id', $companyId)
            ->where('o.order_source', 'ecommerce')
            ->where('o.created_at', '>=', now()->subDays(29)->startOfDay())
            ->where(fn ($q) => $q->whereNull('m.ecom_status')->orWhere('m.ecom_status', '!=', 'cancelled'))
            ->groupBy('l.item_code', 'l.description')
            ->selectRaw('l.item_code, l.description, SUM(l.qty_ordered) as qty, SUM(l.line_total) as amount')
            ->orderByDesc('amount')
            ->limit(5)
            ->get();

        return view('ecom-admin.dashboard', [
            'kpi' => [
                'today' => (float) (clone $today)->reorder()->sum('sales_orders.total'),
                'today_orders' => (clone $today)->count(),
                'month' => (float) (clone $month)->reorder()->sum('sales_orders.total'),
                'month_orders' => (clone $month)->count(),
                'last30' => (float) (clone $last30)->reorder()->sum('sales_orders.total'),
                'last30_orders' => (clone $last30)->count(),
                'open_orders' => $openOrders,
                'new_orders' => $newOrders,
                'carts' => (int) ($cartStats->carts ?? 0),
                'cart_qty' => (float) ($cartStats->qty ?? 0),
                'customers' => $onlineCustomers,
                'pending_apps' => $pendingApps,
            ],
            'chart' => $chart,
            'recentOrders' => $recentOrders,
            'activeCarts' => $activeCarts,
            'topProducts' => $topProducts,
        ]);
    }
}
