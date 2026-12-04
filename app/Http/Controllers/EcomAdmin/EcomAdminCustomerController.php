<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\Customer;
use App\Models\EcomCart;
use App\Models\EcomCustomerLicense;
use App\Models\EcomWishlist;
use App\Models\SalesOrder;
use App\Support\EcomAdmin\EcomOrderStatus;
use App\Support\Store\WholesaleAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Online store customers: registrations, approval status, their online orders and carts. */
class EcomAdminCustomerController extends EcomAdminController
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $status = in_array($status, ['all', 'pending', 'approved', 'rejected', 'buyers'], true) ? $status : 'all';

        $customers = $this->onlineCustomers()
            ->tap(fn ($w) => $this->applyStatus($w, $status))
            ->when($q !== '', function ($w) use ($q) {
                $like = $this->like($q);
                $w->where(fn ($x) => $x
                    ->where('company_name', 'like', $like)
                    ->orWhere('contact', 'like', $like)
                    ->orWhere('customer_id', 'like', $like)
                    ->orWhere('portal_email', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('telephone', 'like', $like)
                    ->orWhere('mobile', 'like', $like));
            })
            ->addSelect([
                'ecom_orders_count' => SalesOrder::query()->selectRaw('COUNT(*)')
                    ->whereColumn('sales_orders.customer_id', 'customers.id')
                    ->where('order_source', SalesOrder::SOURCE_ECOMMERCE),
                'ecom_orders_total' => SalesOrder::query()->selectRaw('COALESCE(SUM(total), 0)')
                    ->whereColumn('sales_orders.customer_id', 'customers.id')
                    ->where('order_source', SalesOrder::SOURCE_ECOMMERCE),
                'ecom_last_order_at' => SalesOrder::query()->selectRaw('MAX(created_at)')
                    ->whereColumn('sales_orders.customer_id', 'customers.id')
                    ->where('order_source', SalesOrder::SOURCE_ECOMMERCE),
                'cart_qty' => DB::table('ecom_cart_items as ci')
                    ->join('ecom_carts as c', 'c.id', '=', 'ci.ecom_cart_id')
                    ->selectRaw('COALESCE(SUM(ci.quantity), 0)')
                    ->whereColumn('c.customer_id', 'customers.id'),
            ])
            ->orderByRaw('CASE WHEN web_registered_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('web_registered_at')
            ->orderBy('company_name')
            ->paginate(20)
            ->withQueryString();

        $counts = [];
        foreach (['all', 'pending', 'approved', 'rejected', 'buyers'] as $key) {
            $counts[$key] = $this->applyStatus($this->onlineCustomers(), $key)->count();
        }

        return view('ecom-admin.customers.index', [
            'customers' => $customers,
            'filters' => ['q' => $q, 'status' => $status],
            'counts' => $counts,
        ]);
    }

    public function show(int $customer)
    {
        $model = Customer::query()
            ->where('company_id', $this->companyId())
            ->with(['shippingAddresses', 'paymentTerm:id,name', 'priceLevel', 'salesRep:id,name'])
            ->findOrFail($customer);

        $orders = SalesOrder::query()
            ->leftJoin('ecom_order_meta as m', 'm.sales_order_id', '=', 'sales_orders.id')
            ->where('sales_orders.company_id', $this->companyId())
            ->where('sales_orders.customer_id', $model->id)
            ->where('sales_orders.order_source', SalesOrder::SOURCE_ECOMMERCE)
            ->select('sales_orders.*', 'm.ecom_status')
            ->withCount('lines')
            ->orderByDesc('sales_orders.id')
            ->limit(50)
            ->get();

        $cart = EcomCart::query()->where('company_id', $this->companyId())->where('customer_id', $model->id)
            ->whereHas('items')->withCount('items')->withSum('items as qty_sum', 'quantity')->latest('updated_at')->first();

        return view('ecom-admin.customers.show', [
            'customer' => $model,
            'status' => $this->statusOf($model),
            'orders' => $orders,
            'stats' => [
                'orders' => $orders->count(),
                'total' => (float) $orders->filter(fn ($o) => $o->ecom_status !== 'cancelled')->sum('total'),
                'avg' => $orders->count() ? (float) $orders->avg('total') : 0.0,
                'last' => $orders->first()?->created_at,
            ],
            'cart' => $cart,
            'licenses' => EcomCustomerLicense::query()->where('customer_id', $model->id)->orderBy('id')->get(),
            'wishlistCount' => EcomWishlist::query()->where('customer_id', $model->id)->count(),
            'statusLabels' => EcomOrderStatus::ALL,
        ]);
    }

    public function setStatus(Request $request, int $customer)
    {
        $model = Customer::query()->where('company_id', $this->companyId())->findOrFail($customer);
        $data = $request->validate(['status' => 'required|in:'.implode(',', [WholesaleAccount::APPROVED, WholesaleAccount::PENDING, WholesaleAccount::REJECTED])]);

        // Same field the POS "Wholesale Applications" screen sets (online store approval only).
        $model->forceFill(['web_status' => $data['status']])->save();

        return back()->with('status', $model->displayName().' — '.WholesaleAccount::label($data['status']).'.');
    }

    public function licenseFile(int $customer, int $license)
    {
        $model = Customer::query()->where('company_id', $this->companyId())->findOrFail($customer);
        $file = EcomCustomerLicense::query()->where('customer_id', $model->id)->findOrFail($license);
        abort_unless($file->file_path && Storage::disk('local')->exists($file->file_path), 404);

        return Storage::disk('local')->response($file->file_path, $file->original_name ?: basename($file->file_path));
    }

    /** Store approval without the group-login session rule (staff view). */
    public static function statusOf(Customer $customer): string
    {
        $status = (string) $customer->web_status;
        if (in_array($status, [WholesaleAccount::PENDING, WholesaleAccount::APPROVED, WholesaleAccount::REJECTED], true)) {
            return $status;
        }

        return $customer->portal_active ? WholesaleAccount::APPROVED : WholesaleAccount::PENDING;
    }

    private function applyStatus(Builder $query, string $status): Builder
    {
        $unset = fn ($z) => $z->whereNull('web_status')->orWhereNotIn('web_status', ['pending', 'approved', 'rejected']);

        return match ($status) {
            'buyers' => $query->whereExists($this->ecomOrdersSub()),
            'approved' => $query->where(fn ($x) => $x->where('web_status', 'approved')
                ->orWhere(fn ($y) => $y->where($unset)->where('portal_active', true))),
            'pending' => $query->where(fn ($x) => $x->where('web_status', 'pending')
                ->orWhere(fn ($y) => $y->where($unset)->where(fn ($p) => $p->whereNull('portal_active')->orWhere('portal_active', false)))),
            'rejected' => $query->where('web_status', 'rejected'),
            default => $query,
        };
    }

    /** Customers who use the online store: registered there, have store login, or ordered online. */
    private function onlineCustomers(): Builder
    {
        return Customer::query()
            ->select('customers.*')
            ->where('customers.company_id', $this->companyId())
            ->where(fn ($w) => $w->whereNotNull('web_registered_at')
                ->orWhere('portal_active', true)
                ->orWhereExists($this->ecomOrdersSub()));
    }

    private function ecomOrdersSub(): \Closure
    {
        return fn ($q) => $q->select(DB::raw(1))
            ->from('sales_orders as eo')
            ->whereColumn('eo.customer_id', 'customers.id')
            ->where('eo.order_source', SalesOrder::SOURCE_ECOMMERCE);
    }
}
