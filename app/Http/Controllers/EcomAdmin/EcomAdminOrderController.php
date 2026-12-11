<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\EcomOrderMeta;
use App\Models\SalesOrder;
use App\Support\EcomAdmin\EcomOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EcomAdminOrderController extends EcomAdminController
{
    public function index(Request $request)
    {
        [$query, $filters] = $this->filtered($request);

        $orders = $query->with(['customer:id,customer_id,company_name,contact', 'invoice:id,sales_order_id,invoice_number,status'])
            ->withCount('lines')
            ->orderByDesc('sales_orders.id')
            ->paginate(20)
            ->withQueryString();

        // Fresh aggregate query — do not reuse ordersQuery() select (sales_orders.*)
        // or ONLY_FULL_GROUP_BY rejects the GROUP BY on production MySQL.
        $counts = DB::table('sales_orders as o')
            ->leftJoin('ecom_order_meta as m', 'm.sales_order_id', '=', 'o.id')
            ->where('o.company_id', $this->companyId())
            ->where('o.order_source', SalesOrder::SOURCE_ECOMMERCE)
            ->groupBy('m.ecom_status')
            ->selectRaw('m.ecom_status as st, COUNT(*) as n')
            ->get()
            ->reduce(function ($carry, object $row) {
                $key = ($row->st !== null && $row->st !== '') ? (string) $row->st : 'placed';
                $carry[$key] = (int) ($carry[$key] ?? 0) + (int) $row->n;

                return $carry;
            }, collect());

        return view('ecom-admin.orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'counts' => $counts,
            'statuses' => EcomOrderStatus::ALL,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$query] = $this->filtered($request);
        $rows = $query->with('customer:id,customer_id,company_name,contact')->orderByDesc('sales_orders.id')->limit(5000)->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Order #', 'Date', 'Customer #', 'Customer', 'Email', 'Phone', 'Online status', 'POS status', 'Subtotal', 'Tax', 'Total']);
            foreach ($rows as $o) {
                fputcsv($out, [
                    $o->order_number,
                    optional($o->created_at)->format('Y-m-d H:i'),
                    $o->customer?->customer_id,
                    $o->customer?->company_name ?: $o->customer?->contact,
                    $o->meta_email,
                    $o->meta_phone,
                    EcomOrderStatus::label($o->ecom_status),
                    $o->status,
                    number_format((float) $o->subtotal, 2, '.', ''),
                    number_format((float) $o->tax, 2, '.', ''),
                    number_format((float) $o->total, 2, '.', ''),
                ]);
            }
            fclose($out);
        }, 'ecommerce-orders-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function show(int $order)
    {
        $salesOrder = $this->findOrder($order);
        $salesOrder->load(['lines.item:id,item_code,image_path', 'customer.shippingAddresses', 'invoice', 'paymentTerm:id,name', 'salesRep:id,name']);
        $meta = EcomOrderMeta::query()->where('sales_order_id', $salesOrder->id)->first();

        return view('ecom-admin.orders.show', [
            'order' => $salesOrder,
            'meta' => $meta,
            'status' => EcomOrderStatus::normalize($meta?->ecom_status),
            'statuses' => EcomOrderStatus::ALL,
            'trackUrl' => $meta && Route::has('ecommerce.track') ? route('ecommerce.track', ['token' => $meta->tracking_token]) : null,
        ]);
    }

    public function updateStatus(Request $request, int $order)
    {
        $salesOrder = $this->findOrder($order);
        $data = $request->validate([
            'status' => 'required|string|in:'.implode(',', array_keys(EcomOrderStatus::ALL)),
            'message' => 'nullable|string|max:500',
        ]);

        $meta = $this->metaFor($salesOrder);
        $status = $data['status'];
        $message = trim((string) ($data['message'] ?? ''));

        if ($status === EcomOrderStatus::normalize($meta->ecom_status) && $message === '') {
            return back()->with('status', 'No change.');
        }

        $timeline = is_array($meta->timeline) ? $meta->timeline : [];
        $timeline[] = [
            'status' => $status,
            'label' => EcomOrderStatus::CUSTOMER_TEXT[$status].($message !== '' ? ' — '.$message : ''),
            'at' => now()->format('M j, Y g:i A'),
            'by' => 'admin',
        ];

        $meta->forceFill([
            'ecom_status' => $status,
            'status_updated_at' => now(),
            'timeline' => $timeline,
        ])->save();

        $msg = 'Order #'.$salesOrder->order_number.' is now "'.EcomOrderStatus::label($status).'".';
        if ($status === 'cancelled') {
            $msg .= ' The POS sales order is not changed — cancel or void it in the POS if needed.';
        }

        return back()->with('status', $msg);
    }

    public function updateNote(Request $request, int $order)
    {
        $salesOrder = $this->findOrder($order);
        $data = $request->validate(['admin_note' => 'nullable|string|max:2000']);

        $this->metaFor($salesOrder)->forceFill(['admin_note' => trim((string) ($data['admin_note'] ?? '')) ?: null])->save();

        return back()->with('status', 'Internal note saved.');
    }

    private function findOrder(int $id): SalesOrder
    {
        return SalesOrder::query()
            ->where('company_id', $this->companyId())
            ->where('order_source', SalesOrder::SOURCE_ECOMMERCE)
            ->findOrFail($id);
    }

    /** Older online orders may have no meta row yet: create one (ecom table only). */
    private function metaFor(SalesOrder $order): EcomOrderMeta
    {
        return EcomOrderMeta::query()->firstOrCreate(
            ['sales_order_id' => $order->id],
            [
                'company_id' => $order->company_id,
                'customer_id' => $order->customer_id,
                'tracking_token' => Str::lower(Str::random(24)),
                'payment_method' => 'cod',
                'timeline' => [['status' => 'placed', 'label' => 'Order placed online', 'at' => optional($order->created_at)->format('M j, Y g:i A')]],
            ]
        );
    }

    /** @return array{0: Builder, 1: array<string, mixed>} */
    private function filtered(Request $request): array
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $status = $status === 'open' || $status === 'all' || array_key_exists($status, EcomOrderStatus::ALL) ? $status : 'all';
        $hasDates = filled($request->query('from')) || filled($request->query('to')) || filled($request->query('range'));
        [$start, $end, $range] = $this->dateRange($request->query('from'), $request->query('to'), $request->query('range'), 'all');

        $query = $this->ordersQuery()
            ->when($hasDates && $range !== 'all', fn ($w) => $w->whereBetween('sales_orders.created_at', [$start, $end]))
            ->when($status === 'open', fn ($w) => $w->where(fn ($x) => $x->whereNull('m.ecom_status')->orWhereIn('m.ecom_status', EcomOrderStatus::open())))
            ->when($status === 'placed', fn ($w) => $w->where(fn ($x) => $x->whereNull('m.ecom_status')->orWhere('m.ecom_status', 'placed')))
            ->when(! in_array($status, ['all', 'open', 'placed'], true), fn ($w) => $w->where('m.ecom_status', $status))
            ->when($q !== '', function ($w) use ($q) {
                $like = $this->like($q);
                $w->where(fn ($x) => $x
                    ->where('sales_orders.order_number', 'like', $like)
                    ->orWhere('m.email', 'like', $like)
                    ->orWhere('m.phone', 'like', $like)
                    ->orWhere('sales_orders.ship_to_name', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c
                        ->where('company_name', 'like', $like)
                        ->orWhere('contact', 'like', $like)
                        ->orWhere('customer_id', 'like', $like)));
            });

        return [$query, [
            'q' => $q,
            'status' => $status,
            'range' => $hasDates ? $range : 'all',
            'from' => $hasDates && $range !== 'all' ? $start->toDateString() : '',
            'to' => $hasDates && $range !== 'all' ? $end->toDateString() : '',
        ]];
    }
}
