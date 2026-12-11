<?php

namespace App\Http\Controllers\Api\SaleV1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CreditMemo;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Item;
use App\Models\PaymentTerm;
use App\Models\SalesOrder;
use App\Models\Site;
use App\Models\User;
use App\Services\Rep\CreateSalesOrderFromRep;
use App\Services\Rep\SalesRepScope;
use App\Support\ApiResponse;
use App\Support\ItemPricing;
use App\Support\SalesAppApi\FieldMap;
use App\Support\SalesAppApi\Mappers;
use App\Support\StockPolicy;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * JapsPOS Sales App paths (/api/v1/sale/*) mapped onto Continental models.
 * API JSON names stay JapsPOS-shaped; local DB columns are unchanged.
 */
class PortalController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $site = $this->currentSite($user);
        $locations = $this->locationList($user);

        $ordersQ = SalesRepScope::salesOrdersQuery($user);
        $monthStart = now()->startOfMonth()->toDateString();
        $todayOrders = (clone $ordersQ)->whereDate('order_date', now()->toDateString());
        $monthOrders = (clone $ordersQ)->whereDate('order_date', '>=', $monthStart);

        // Keys must match JapsPOS Sales App dashboard contract
        $stats = [
            'total_orders' => (clone $ordersQ)->count(),
            'today_orders' => (clone $todayOrders)->count(),
            'today_total' => round((float) (clone $todayOrders)->sum('total'), 2),
            'today_cash_total' => round((float) (clone $todayOrders)->sum('total'), 2),
            'today_credit_total' => 0,
            'today_credit_orders' => 0,
            'month_orders' => (clone $monthOrders)->count(),
            'month_total' => round((float) (clone $monthOrders)->sum('total'), 2),
            'paid_orders' => (clone $ordersQ)->whereIn('status', ['Invoiced', 'Paid', 'Completed'])->count(),
            'due_orders' => (clone $ordersQ)->whereNotIn('status', ['Invoiced', 'Paid', 'Completed', 'Cancelled', 'Void'])->count(),
        ];

        $recent = (clone $ordersQ)
            ->with(['customer:id,customer_id,company_name,contact,telephone,mobile'])
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (SalesOrder $o) => $this->orderRow($o))
            ->values();

        $user->loadMissing('company');
        $company = StockPolicy::company($user->company);
        $overselling = StockPolicy::allowsNegativeStock($company);

        // Newest sellable items; stock-out hidden only when overselling is OFF
        $newProductsQ = Item::query()
            ->where('company_id', $user->company_id)
            ->where('is_inactive', false)
            ->where('can_sell', true);
        $this->constrainCatalogStock($newProductsQ, $company);
        $newProducts = $newProductsQ
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (Item $i) => $this->productCard($i, null, $company))
            ->values();

        $topProducts = DB::table('sales_order_lines as l')
            ->join('sales_orders as o', 'o.id', '=', 'l.sales_order_id')
            ->where('o.company_id', $user->company_id)
            ->where(function ($q) use ($user) {
                $q->where('o.sales_rep_id', $user->id)
                    ->orWhereIn('o.customer_id', SalesRepScope::customersQuery($user)->select('id'));
            })
            ->whereDate('o.order_date', '>=', $monthStart)
            ->groupBy('l.item_id', 'l.item_code', 'l.description')
            ->orderByDesc(DB::raw('SUM(l.line_total)'))
            ->limit(8)
            ->get([
                'l.item_id as product_id',
                'l.item_code as sku',
                'l.description as name',
                DB::raw('SUM(l.qty_ordered) as qty_sold'),
                DB::raw('SUM(l.line_total) as sales_amount'),
                DB::raw('AVG(l.price) as price'),
            ])
            ->map(function ($p) use ($overselling) {
                $item = Item::query()->find($p->product_id);
                $qty = $item ? (float) $item->available_quantity : 0;
                if (! $overselling && $qty <= 0) {
                    return null;
                }

                return [
                    'id' => (int) $p->product_id,
                    'variation_id' => (int) $p->product_id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'price' => round((float) $p->price, 2),
                    'qty_sold' => (float) $p->qty_sold,
                    'sales_amount' => round((float) $p->sales_amount, 2),
                    'image' => null,
                    'has_image' => false,
                    'in_stock' => $overselling || $qty > 0,
                ];
            })
            ->filter()
            ->values();

        return ApiResponse::success([
            'user_name' => $user->name,
            'role_name' => $user->role?->label ?: 'Sales Rep',
            'current_location' => $site ? $this->locationPayload($site) : null,
            'current_location_id' => $site?->id,
            'current_location_name' => $site?->name,
            'locations' => $locations,
            'stats' => $stats,
            'recent_orders' => $recent,
            'new_products' => $newProducts,
            'top_products' => $topProducts,
        ]);
    }

    public function account(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $site = $this->currentSite($user);

        return ApiResponse::success([
            'user' => [
                'id' => $user->id,
                'username' => $user->username ?: $user->email,
                'first_name' => $user->name,
                'last_name' => '',
                'email' => $user->email,
                'contact_number' => null,
            ],
            'current_location_id' => $site?->id,
            'locations' => $this->locationList($user),
        ]);
    }

    public function locations(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $site = $this->currentSite($user);

        return ApiResponse::success([
            'current_location_id' => $site?->id,
            'current_location' => $site ? $this->locationPayload($site) : null,
            'locations' => $this->locationList($user),
        ]);
    }

    public function updateLocation(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'location_id' => 'required|integer',
        ]);

        $site = Site::query()
            ->where('company_id', $user->company_id)
            ->where('id', $data['location_id'])
            ->where('is_active', true)
            ->first();

        if (! $site) {
            return ApiResponse::error('Invalid location.', 422);
        }

        Cache::put($this->locationCacheKey($user), (int) $site->id, now()->addDays(30));

        return ApiResponse::success([
            'current_location_id' => $site->id,
            'current_location' => $this->locationPayload($site),
            'locations' => $this->locationList($user),
        ], 'Location updated.');
    }

    public function sync(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'synced_at' => now()->toIso8601String(),
        ], 'Synced.');
    }

    public function customers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(max((int) $request->input('per_page', 25), 1), 100);

        // Sale app lists company customers (same as Continental /sale PWA picker)
        $page = $this->customersBaseQuery($user)
            ->when($request->filled('q') || $request->filled('search'), function ($q) use ($request) {
                $term = '%'.(string) ($request->input('q') ?: $request->input('search')).'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('customer_id', 'like', $term)
                        ->orWhere('company_name', 'like', $term)
                        ->orWhere('contact', 'like', $term)
                        ->orWhere('telephone', 'like', $term)
                        ->orWhere('mobile', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->orderBy('company_name')
            ->paginate($perPage);

        $lastTotals = $this->lastOrderTotalsForCustomers(
            $user,
            collect($page->items())->pluck('id')->all()
        );

        $customers = collect($page->items())->map(function (Customer $c) use ($lastTotals) {
            return $this->customerRow($c, (float) ($lastTotals[$c->id] ?? 0));
        })->values();

        return response()->json([
            'success' => true,
            'message' => null,
            'data' => [
                'can_list' => true,
                'can_create' => false,
                'q' => $request->input('q') ?: $request->input('search'),
                'customers' => $customers,
                'zero_sale_reasons' => [],
            ],
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ]);
    }

    public function searchCustomers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = trim((string) ($request->input('q') ?: $request->input('term') ?: ''));

        $rows = $this->customersBaseQuery($user)
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.$term.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('customer_id', 'like', $like)
                        ->orWhere('company_name', 'like', $like)
                        ->orWhere('contact', 'like', $like)
                        ->orWhere('telephone', 'like', $like)
                        ->orWhere('mobile', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('address', 'like', $like)
                        ->orWhere('city', 'like', $like);
                });
            })
            ->orderBy('company_name')
            ->limit(40)
            ->get();

        // JapsPOS: data is a flat array of picker rows
        $picker = $rows->map(function (Customer $c) {
            $display = trim((string) ($c->company_name ?: $c->contact));
            $address = trim(implode(', ', array_filter([$c->address, $c->city, $c->state, $c->zip_code])));
            $parts = preg_split('/\s+/', preg_replace('/[^A-Za-z0-9\s]/', '', $display) ?: 'C') ?: [];
            $initials = '';
            foreach (array_slice($parts, 0, 2) as $p) {
                $initials .= strtoupper(mb_substr($p, 0, 1));
            }

            $ship = $this->customerShipAddress($c) ?: $address;

            return [
                'id' => $c->id,
                'text' => $display,
                'display_name' => $display,
                'name' => $c->contact ?: $c->company_name,
                'mobile' => $c->mobile ?: $c->telephone,
                'address' => $ship,
                'initials' => $initials !== '' ? $initials : 'C',
                'shipping_address' => $ship,
                'shipping_details' => $ship,
                'delivery_details' => $ship,
                'credit_limit' => $c->credit_limit !== null ? (float) $c->credit_limit : null,
                'acct' => $c->customer_id,
            ];
        })->values();

        return ApiResponse::success($picker);
    }

    public function showCustomer(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::query()->findOrFail($id);
        SalesRepScope::assertCompanyCustomer($user, $customer);
        $customer->load('priceLevel:id,name');

        $bundle = $this->customerFinanceBundle($user, $customer);
        $row = array_merge($this->customerRow($customer), [
            'balance' => (float) $customer->balance,
            'available_credit' => (float) $customer->available_credit,
            'messages_alerts' => $customer->messages_alerts,
            'price_level' => $customer->priceLevel?->name,
            'shipping_details' => $this->customerShipAddress($customer),
            'delivery_details' => $this->customerShipAddress($customer),
            'last_order_total' => $bundle['last_order_total'],
        ]);

        return ApiResponse::success([
            'customer' => $row,
            'address' => $row['shipping_address'],
            'shipping_address' => $row['shipping_address'],
            'shipping_details' => $row['shipping_details'],
            'delivery_details' => $row['shipping_details'],
            'aging' => $bundle['aging'],
            'open_balance' => $bundle['open_balance'],
            'open_invoices' => $bundle['open_invoices'],
            'history' => $bundle['history'],
            'zero_sale_reasons' => [],
        ]);
    }

    public function customerInvoices(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::query()->findOrFail($id);
        SalesRepScope::assertCompanyCustomer($user, $customer);
        $bundle = $this->customerFinanceBundle($user, $customer);

        return ApiResponse::success([
            'customer' => $this->customerRow($customer),
            'q' => $request->input('q'),
            'aging' => $bundle['aging'],
            'open_balance' => $bundle['open_balance'],
            'open_invoices' => $bundle['open_invoices'],
        ]);
    }

    public function customerHistory(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::query()->findOrFail($id);
        SalesRepScope::assertCompanyCustomer($user, $customer);
        $bundle = $this->customerFinanceBundle($user, $customer);

        return ApiResponse::success([
            'customer' => $this->customerRow($customer),
            'q' => $request->input('q'),
            'history' => $bundle['history'],
        ]);
    }

    public function customerPaymentData(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::query()->findOrFail($id);
        SalesRepScope::assertCompanyCustomer($user, $customer);
        $bundle = $this->customerFinanceBundle($user, $customer);

        return ApiResponse::success([
            'customer' => $this->customerRow($customer),
            'payment_methods' => $this->paymentMethods(),
            'preselect_invoice_id' => $request->integer('invoice_id') ?: null,
            'aging' => $bundle['aging'],
            'open_balance' => $bundle['open_balance'],
            'open_invoices' => $bundle['open_invoices'],
        ]);
    }

    public function storeCustomerPayment(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::query()->findOrFail($id);
        SalesRepScope::assertCompanyCustomer($user, $customer);

        $data = $request->validate([
            'amount' => 'required',
            'method' => 'required|string|max:64',
            'paid_on' => 'nullable|string|max:40',
            'note' => 'nullable|string|max:500',
            'pay_mode' => 'nullable|string|in:pay,credit',
            'invoice_id' => 'nullable|integer',
        ]);

        $amount = (float) preg_replace('/[^0-9.\-]/', '', (string) $data['amount']);
        if ($amount <= 0) {
            return ApiResponse::error('Enter a payment amount.', 422);
        }

        $method = $this->mapPaymentMethod((string) $data['method']);
        $allowed = collect($this->paymentMethods())->pluck('key')->all();
        if (! in_array(strtolower((string) $data['method']), $allowed, true) && ! in_array($method, ['Cash', 'Credit Card', 'Check', 'ACH'], true)) {
            return ApiResponse::error('This payment method is not active for your location.', 422);
        }

        $payDate = now()->toDateString();
        if (! empty($data['paid_on'])) {
            try {
                $payDate = \Carbon\Carbon::parse($data['paid_on'])->toDateString();
            } catch (\Throwable) {
            }
        }

        $open = $this->openInvoicesQuery($user, $customer)->get();
        if ($request->filled('invoice_id')) {
            $open = $open->where('id', (int) $request->integer('invoice_id'))->values();
        }
        if ($open->isEmpty()) {
            return ApiResponse::error('No open invoices to pay.', 422);
        }

        $remaining = round($amount, 2);
        DB::transaction(function () use ($open, &$remaining, $method, $payDate, $data, $user) {
            foreach ($open as $invoice) {
                if ($remaining <= 0.0001) {
                    break;
                }
                $due = round((float) $invoice->invoice_balance, 2);
                if ($due <= 0.0001) {
                    continue;
                }
                $apply = round(min($due, $remaining), 2);
                InvoicePayment::query()->create([
                    'invoice_id' => $invoice->id,
                    'payment_date' => $payDate,
                    'payment_method' => $method,
                    'check_number' => null,
                    'amount' => $apply,
                    'comments' => $data['note'] ?? null,
                    'user_id' => $user->id,
                ]);
                $remaining = round($remaining - $apply, 2);

                $invoice->refresh();
                $invoice->load(['payments', 'credits']);
                if ((float) $invoice->invoice_balance <= 0.0001) {
                    $invoice->update(['status' => 'Paid']);
                }
            }
        });

        $bundle = $this->customerFinanceBundle($user, $customer->fresh());

        return ApiResponse::success([
            'open_balance' => $bundle['open_balance'],
            'aging' => $bundle['aging'],
            'open_invoices' => $bundle['open_invoices'],
        ], 'Payment saved.');
    }

    /**
     * Payment + credit transactions for the rep's customers.
     * Date filter required-ish (defaults to current month). Optional contact_id = one customer; omit = all.
     *
     * GET /api/v1/sale/transactions?from=&to=&contact_id=&type=all|payment|credit
     * Also: /payments (type=payment), /credits (type=credit)
     */
    public function transactions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $pathType = match (true) {
            str_ends_with($request->path(), '/credits') => 'credit',
            str_ends_with($request->path(), '/payments') => 'payment',
            default => 'all',
        };
        $type = strtolower((string) $request->input('type', $pathType));
        if (! in_array($type, ['all', 'payment', 'payments', 'credit', 'credits'], true)) {
            $type = 'all';
        }
        if ($type === 'payments') {
            $type = 'payment';
        }
        if ($type === 'credits') {
            $type = 'credit';
        }

        $from = (string) ($request->input('from') ?: $request->input('start_date') ?: '');
        $to = (string) ($request->input('to') ?: $request->input('end_date') ?: '');
        if ($request->filled('day') && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('day'))) {
            $from = $to = (string) $request->input('day');
        } elseif ($request->filled('month') && preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))) {
            try {
                $m = Carbon::createFromFormat('Y-m', (string) $request->input('month'));
                $from = $m->copy()->startOfMonth()->toDateString();
                $to = $m->copy()->endOfMonth()->toDateString();
            } catch (\Throwable) {
            }
        }
        if ($from === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = now()->startOfMonth()->toDateString();
        }
        if ($to === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = now()->toDateString();
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $contactId = (int) ($request->input('contact_id') ?: $request->input('customer_id') ?: 0);
        // All company customers by default (same as Sales App customer list); optional one-customer filter
        $customerIds = $this->customersBaseQuery($user)->pluck('id');
        if ($contactId > 0) {
            $customer = Customer::query()->findOrFail($contactId);
            SalesRepScope::assertCompanyCustomer($user, $customer);
            $customerIds = collect([(int) $customer->id]);
        }

        $rows = collect();

        if ($type === 'all' || $type === 'payment') {
            $payments = InvoicePayment::query()
                ->whereNull('voided_at')
                ->with([
                    'invoice:id,invoice_number,invoice_date,customer_id,invoice_total',
                    'invoice.customer:id,customer_id,company_name,contact,telephone,mobile',
                ])
                ->whereHas('invoice', function ($q) use ($user, $customerIds) {
                    $q->where('company_id', $user->company_id)
                        ->whereIn('customer_id', $customerIds->isEmpty() ? [0] : $customerIds->all());
                })
                ->whereBetween('payment_date', [$from, $to])
                ->orderByDesc('payment_date')
                ->orderByDesc('id')
                ->get()
                ->map(function (InvoicePayment $p) {
                    $inv = $p->invoice;
                    $c = $inv?->customer;
                    $display = $c ? trim((string) ($c->company_name ?: $c->contact)) : '';

                    return [
                        'id' => 'pay-'.$p->id,
                        'txn_id' => $p->id,
                        'type' => 'payment',
                        'type_label' => 'Payment',
                        'date' => optional($p->payment_date)?->format('Y-m-d'),
                        'transaction_date' => optional($p->payment_date)?->format('Y-m-d H:i:s')
                            ?: optional($p->created_at)?->format('Y-m-d H:i:s'),
                        'amount' => round((float) $p->amount, 2),
                        'method' => (string) $p->payment_method,
                        'ref_no' => $inv?->invoice_number,
                        'invoice_no' => $inv?->invoice_number,
                        'invoice_id' => $inv?->id,
                        'note' => $p->comments,
                        'contact_id' => $c?->id,
                        'customer_id' => $c?->id,
                        'customer' => $c ? [
                            'id' => $c->id,
                            'contact_id' => $c->customer_id,
                            'name' => $c->contact,
                            'business_name' => $c->company_name,
                            'display_name' => $display,
                            'mobile' => $c->mobile ?: $c->telephone,
                        ] : null,
                    ];
                });
            $rows = $rows->merge($payments);
        }

        if ($type === 'all' || $type === 'credit') {
            $credits = CreditMemo::query()
                ->with(['customer:id,customer_id,company_name,contact,telephone,mobile'])
                ->where('company_id', $user->company_id)
                ->whereIn('customer_id', $customerIds->isEmpty() ? [0] : $customerIds->all())
                ->whereBetween('memo_date', [$from, $to])
                ->orderByDesc('memo_date')
                ->orderByDesc('id')
                ->get()
                ->map(function (CreditMemo $m) {
                    $c = $m->customer;
                    $display = $c ? trim((string) ($c->company_name ?: $c->contact)) : '';

                    return [
                        'id' => 'crd-'.$m->id,
                        'txn_id' => $m->id,
                        'type' => 'credit',
                        'type_label' => 'Credit',
                        'date' => optional($m->memo_date)?->format('Y-m-d'),
                        'transaction_date' => optional($m->memo_date)?->format('Y-m-d H:i:s')
                            ?: optional($m->created_at)?->format('Y-m-d H:i:s'),
                        'amount' => round((float) $m->amount, 2),
                        'method' => 'Credit',
                        'ref_no' => $m->memo_number,
                        'invoice_no' => $m->memo_number,
                        'invoice_id' => null,
                        'note' => $m->reason ?: $m->comments,
                        'contact_id' => $c?->id,
                        'customer_id' => $c?->id,
                        'customer' => $c ? [
                            'id' => $c->id,
                            'contact_id' => $c->customer_id,
                            'name' => $c->contact,
                            'business_name' => $c->company_name,
                            'display_name' => $display,
                            'mobile' => $c->mobile ?: $c->telephone,
                        ] : null,
                    ];
                });
            $rows = $rows->merge($credits);
        }

        $sorted = $rows->sortByDesc(fn ($r) => ($r['date'] ?? '').'-'.($r['id'] ?? ''))->values();
        $payTotal = round((float) $sorted->where('type', 'payment')->sum('amount'), 2);
        $crdTotal = round((float) $sorted->where('type', 'credit')->sum('amount'), 2);

        $perPage = min(max((int) $request->input('per_page', 50), 1), 200);
        $page = max((int) $request->input('page', 1), 1);
        $total = $sorted->count();
        $slice = $sorted->forPage($page, $perPage)->values();

        return response()->json([
            'success' => true,
            'message' => null,
            'data' => [
                'type' => $type,
                'from' => $from,
                'to' => $to,
                'contact_id' => $contactId ?: null,
                'totals' => [
                    'count' => $total,
                    'payments' => $sorted->where('type', 'payment')->count(),
                    'payments_total' => $payTotal,
                    'credits' => $sorted->where('type', 'credit')->count(),
                    'credits_total' => $crdTotal,
                ],
                'transactions' => $slice,
            ],
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'from' => $total === 0 ? null : (($page - 1) * $perPage + 1),
                'to' => $total === 0 ? null : min($page * $perPage, $total),
            ],
        ]);
    }

    public function delivery(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $site = $this->currentSite($user);
        $start = $request->input('start_date') ?: now()->subDays(30)->toDateString();
        $end = $request->input('end_date') ?: now()->toDateString();
        $q = trim((string) $request->input('q', ''));

        // Invoiced orders for this rep (JapsPOS routes = own delivered/to-deliver docs)
        $orders = SalesRepScope::salesOrdersQuery($user)
            ->with(['customer:id,customer_id,company_name,contact,telephone,mobile,address,city,state,zip_code'])
            ->where(function ($query) {
                $query->whereIn('status', ['Invoiced', 'Paid', 'Shipped', 'Delivered'])
                    ->orWhereHas('invoice');
            })
            ->whereDate('order_date', '>=', $start)
            ->whereDate('order_date', '<=', $end)
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.$q.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('order_number', 'like', $like)
                        ->orWhereHas('customer', function ($c) use ($like) {
                            $c->where('company_name', 'like', $like)
                                ->orWhere('contact', 'like', $like)
                                ->orWhere('city', 'like', $like)
                                ->orWhere('zip_code', 'like', $like);
                        });
                });
            })
            ->orderByDesc('order_date')
            ->limit(200)
            ->get();

        $originCity = null;
        $grouped = $orders->groupBy(function (SalesOrder $o) {
            $city = trim((string) ($o->ship_to_city ?: $o->customer?->city ?: 'Other'));

            return $city !== '' ? $city : 'Other';
        });

        $routes = $grouped->map(function ($list, $label) {
            $sorted = $list->sortBy(fn (SalesOrder $o) => (string) ($o->ship_to_zip ?: $o->customer?->zip_code))->values();

            return [
                'label' => $label,
                'count' => $sorted->count(),
                'total' => round((float) $sorted->sum('total'), 2),
                'orders' => $sorted->values()->map(function (SalesOrder $o, $i) {
                    $addr = trim(implode(', ', array_filter([
                        $o->ship_to_address,
                        $o->ship_to_city,
                        $o->ship_to_state,
                        $o->ship_to_zip,
                    ])));
                    if ($addr === '' && $o->customer) {
                        $addr = $this->customerShipAddress($o->customer);
                    }

                    return [
                        'stop_no' => $i + 1,
                        'id' => $o->id,
                        'invoice_no' => $o->order_number,
                        'transaction_date' => optional($o->order_date)?->format('Y-m-d H:i:s'),
                        'final_total' => (float) $o->total,
                        'shipping_status' => 'ordered',
                        'shipping_address' => $addr,
                        'customer' => $o->customer ? [
                            'id' => $o->customer->id,
                            'name' => $o->customer->contact,
                            'business_name' => $o->customer->company_name,
                            'mobile' => $o->customer->mobile ?: $o->customer->telephone,
                            'address_line_1' => $o->customer->address,
                            'city' => $o->customer->city,
                            'state' => $o->customer->state,
                            'zip_code' => $o->customer->zip_code,
                        ] : null,
                    ];
                })->values(),
            ];
        })->values();

        return ApiResponse::success([
            'start_date' => $start,
            'end_date' => $end,
            'q' => $q !== '' ? $q : null,
            'origin_name' => $site?->name ?? config('app.name'),
            'origin_city' => $originCity,
            'routes' => $routes,
        ]);
    }

    public function customerCreateData(): JsonResponse
    {
        return ApiResponse::success([
            'can_create' => false,
            'fields' => [],
        ], 'Customer create is managed in POS.');
    }

    public function catalog(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $site = $this->currentSite($user);

        $categories = Category::query()
            ->where('company_id', $user->company_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'department_id', 'code', 'name'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'code' => $c->code,
                'department_id' => $c->department_id,
                'sub_categories' => [],
            ])
            ->values();

        return ApiResponse::success([
            'default_location_id' => $site?->id,
            'locations' => $this->locationList($user),
            'categories' => $categories,
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $tree = Category::query()
            ->where('company_id', $user->company_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'department_id', 'code', 'name'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'sub_categories' => [],
            ])
            ->values();

        // JapsPOS: data is the category tree array
        return ApiResponse::success($tree);
    }

    public function products(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $limit = min(max((int) $request->input('limit', $request->input('per_page', 50)), 1), 100);

        $priceLevelId = null;
        if ($request->filled('contact_id') || $request->filled('customer_id')) {
            $cid = (int) ($request->input('contact_id') ?: $request->input('customer_id'));
            $customer = Customer::query()->findOrFail($cid);
            SalesRepScope::assertCompanyCustomer($user, $customer);
            $priceLevelId = $customer->price_level_id ? (int) $customer->price_level_id : null;
        }

        $term = trim((string) ($request->input('q') ?: $request->input('search') ?: ''));
        $user->loadMissing('company');
        $company = StockPolicy::company($user->company);

        // Exact SKU / UPC / short code first (e.g. 886201). Previously only 8–14 digit
        // barcodes took this path, so short item codes fell into stock-filtered search
        // and returned "no product found" when on-hand was 0.
        if ($term !== '') {
            $exact = Item::findByScanCode((int) $user->company_id, $term, 'sell')
                ?: Item::query()
                    ->where('company_id', $user->company_id)
                    ->where('is_inactive', false)
                    ->where('can_sell', true)
                    ->where(function ($q) use ($term) {
                        $q->where('item_code', $term)->orWhere('primary_upc', $term);
                    })
                    ->first();
            if ($exact) {
                $exact->loadMissing(['prices', 'category:id,name']);
                $canShow = StockPolicy::allowsNegativeStock($company)
                    || StockPolicy::allowsOversell($company, $exact)
                    || (float) $exact->available_quantity > 0;
                if ($canShow) {
                    return ApiResponse::success(collect([
                        $this->productSearchRow($exact, $priceLevelId, $company),
                    ])->values());
                }

                // Overselling OFF + no stock → same as not found for the app.
                return ApiResponse::success(collect([])->values());
            }
        }

        $query = Item::query()
            ->with(['prices', 'category:id,name'])
            ->where('company_id', $user->company_id)
            ->where('is_inactive', false)
            ->where('can_sell', true);
        $this->constrainCatalogStock($query, $company);

        $items = $query
            ->when($term !== '', fn ($q) => $q->looseSearch($term))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
            ->orderBy('description')
            ->limit($limit)
            ->get()
            ->map(fn (Item $item) => $this->productSearchRow($item, $priceLevelId, $company))
            ->values();

        // JapsPOS: data is a flat product array
        return ApiResponse::success($items);
    }

    public function orders(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(max((int) $request->input('per_page', 25), 1), 100);

        $section = (string) $request->input('section', '');
        if (! in_array($section, ['orders', 'invoices', 'payments', 'visits', 'day', 'quotes', 'credit'], true)) {
            $section = '';
        }
        $q = trim((string) ($request->input('q') ?: $request->input('search') ?: ''));
        $status = (string) $request->input('status', '');
        $contactFilter = (int) ($request->input('contact_id') ?: $request->input('customer_id') ?: 0);

        $period = (string) $request->input('period', 'monthly');
        if (! in_array($period, ['daily', 'weekly', 'monthly'], true)) {
            $period = 'monthly';
        }
        $monthKey = (string) $request->input('month', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $monthKey)) {
            $monthKey = now()->format('Y-m');
        }
        $dayKey = (string) $request->input('day', now()->format('Y-m-d'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dayKey)) {
            $dayKey = now()->format('Y-m-d');
        }

        [$periodStart, $periodEnd, $period, $monthKey, $dayKey] = $this->resolveReportPeriod($period, $section, $monthKey, $dayKey);

        $cashTermIds = PaymentTerm::query()
            ->where('company_id', $user->company_id)
            ->where(function ($t) {
                $t->where('days_due', 0)->orWhereIn('code', ['COD', 'CASH']);
            })
            ->pluck('id')
            ->all();

        $baseQ = SalesRepScope::salesOrdersQuery($user);
        $periodRows = (clone $baseQ)
            ->with('paymentTerm:id,code,days_due')
            ->whereBetween('order_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->get(['id', 'total', 'customer_id', 'payment_term_id', 'order_date', 'status', 'created_at']);

        $periodIds = $periodRows->pluck('id')->all();
        $invoicedPeriodIds = $periodIds === []
            ? []
            : Invoice::query()
                ->whereIn('sales_order_id', $periodIds)
                ->whereNull('voided_sales_order_id')
                ->pluck('sales_order_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

        $invoiceTotalsBySo = $periodIds === []
            ? collect()
            : Invoice::query()
                ->whereIn('sales_order_id', $periodIds)
                ->get(['sales_order_id', 'invoice_total'])
                ->groupBy('sales_order_id')
                ->map(fn ($rows) => (float) $rows->sum('invoice_total'));

        $isCash = function (SalesOrder $o) use ($cashTermIds): bool {
            if ($o->payment_term_id && in_array((int) $o->payment_term_id, $cashTermIds, true)) {
                return true;
            }
            $days = $o->paymentTerm?->days_due;

            return $days !== null && (int) $days === 0;
        };

        $cashRows = $periodRows->filter($isCash);
        $creditRows = $periodRows->reject($isCash);
        $orderTotal = (float) $periodRows->sum('total');
        $cashTotal = (float) $cashRows->sum('total');
        $creditTotal = (float) $creditRows->sum('total');
        $invoicedTotal = (float) collect($invoicedPeriodIds)->sum(fn ($id) => (float) ($invoiceTotalsBySo[$id] ?? 0));
        $visits = $periodRows->pluck('customer_id')->filter()->unique()->count();

        $tx = [
            'quotes' => 0,
            'quotes_total' => 0.0,
            'orders' => $periodRows->count(),
            'orders_total' => round($orderTotal, 2),
            'invoices' => count($invoicedPeriodIds),
            'invoices_total' => round($invoicedTotal, 2),
            'credit' => $creditRows->count(),
            'credit_total' => round($creditTotal, 2),
            'payments' => $cashRows->count(),
            'payments_total' => round($cashTotal, 2),
        ];

        if ($period === 'daily') {
            $prevStart = $periodStart->copy()->subDay()->startOfDay();
            $prevEnd = $periodStart->copy()->subDay()->endOfDay();
        } elseif ($period === 'weekly') {
            $prevStart = $periodStart->copy()->subWeek()->startOfWeek();
            $prevEnd = $periodStart->copy()->subWeek()->endOfWeek();
        } else {
            $prevStart = $periodStart->copy()->subMonth()->startOfMonth();
            $prevEnd = $periodStart->copy()->subMonth()->endOfMonth();
        }

        $prevRows = (clone $baseQ)
            ->with('paymentTerm:id,code,days_due')
            ->whereBetween('order_date', [$prevStart->toDateString(), $prevEnd->toDateString()])
            ->get(['id', 'total', 'customer_id', 'payment_term_id']);
        $prevCash = (float) $prevRows->filter($isCash)->sum('total');
        $prevOrder = (float) $prevRows->sum('total');
        $prevVisits = $prevRows->pluck('customer_id')->filter()->unique()->count();
        $prevInvIds = $prevRows->isEmpty()
            ? []
            : Invoice::query()->whereIn('sales_order_id', $prevRows->pluck('id'))->pluck('sales_order_id')->unique()->all();
        $prevInvTotal = $prevInvIds === []
            ? 0.0
            : (float) Invoice::query()->whereIn('sales_order_id', $prevInvIds)->sum('invoice_total');

        $goalTarget = static function ($previous, $current, $defaultTarget = 1000) {
            $previous = (float) $previous;
            $current = (float) $current;
            if ($previous > 0) {
                return $previous;
            }
            if ($current > 0) {
                return $current * 1.2;
            }

            return $defaultTarget;
        };

        $goals = [
            'orders_current' => round($orderTotal, 2),
            'invoices_current' => round($invoicedTotal, 2),
            'payments_current' => round($cashTotal, 2),
            'visits_current' => $visits,
            'orders_target' => round($goalTarget($prevOrder, $orderTotal, 1000), 2),
            'invoices_target' => round($goalTarget($prevInvTotal, $invoicedTotal, 1000), 2),
            'payments_target' => round($goalTarget($prevCash, $cashTotal, 1000), 2),
            'visits_target' => (int) max(1, $goalTarget($prevVisits, $visits, 10)),
        ];

        $periodLabel = $period === 'daily'
            ? $periodStart->format('M j, Y')
            : ($period === 'weekly'
                ? $periodStart->format('M j').' – '.$periodEnd->format('M j')
                : $periodStart->format('M Y'));

        $dayTimes = $periodRows->map(fn ($o) => $o->created_at ?: $o->order_date)->filter()->sort()->values();
        $dayReport = [
            'date' => $periodStart->format('l, M j, Y'),
            'start' => $dayTimes->isNotEmpty() ? Carbon::parse($dayTimes->first())->format('g:i A') : '—',
            'end' => $dayTimes->isNotEmpty() ? Carbon::parse($dayTimes->last())->format('g:i A') : '—',
            'orders' => $periodRows->count(),
            'orders_total' => round($orderTotal, 2),
            'cash' => round($cashTotal, 2),
            'credit' => round($creditTotal, 2),
            'invoices' => count($invoicedPeriodIds),
            'invoices_total' => round($invoicedTotal, 2),
            'visits' => $visits,
        ];

        $allConvertedIds = Invoice::query()
            ->where('company_id', $user->company_id)
            ->whereNotNull('sales_order_id')
            ->whereIn('sales_order_id', (clone $baseQ)->select('id'))
            ->pluck('sales_order_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $cashBase = (clone $baseQ)->where(function ($q) use ($cashTermIds) {
            if ($cashTermIds !== []) {
                $q->whereIn('payment_term_id', $cashTermIds);
            } else {
                $q->whereRaw('1 = 0');
            }
        });
        $creditBase = (clone $baseQ)->where(function ($q) use ($cashTermIds) {
            if ($cashTermIds !== []) {
                $q->where(function ($inner) use ($cashTermIds) {
                    $inner->whereNull('payment_term_id')->orWhereNotIn('payment_term_id', $cashTermIds);
                });
            }
        });

        $reportStats = [
            'orders' => (clone $baseQ)->count(),
            'orders_total' => round((float) (clone $baseQ)->sum('total'), 2),
            'quotes' => 0,
            'quotes_total' => 0.0,
            'invoiced' => count($allConvertedIds),
            'credit' => (clone $creditBase)->count(),
            'credit_total' => round((float) (clone $creditBase)->sum('total'), 2),
            'cash' => (clone $cashBase)->count(),
            'cash_total' => round((float) (clone $cashBase)->sum('total'), 2),
        ];

        $listTitle = match ($section) {
            'invoices' => 'Invoices',
            'payments' => 'Payments',
            'visits' => 'Visits',
            'quotes' => 'Quotes',
            'credit' => 'Credit',
            'day' => 'Start / End of day',
            default => 'Orders',
        };

        $visitCustomers = [];
        $orders = [];
        $meta = [
            'current_page' => 1,
            'per_page' => $perPage,
            'total' => 0,
            'last_page' => 1,
            'from' => null,
            'to' => null,
        ];

        if ($section === 'visits') {
            $grouped = $periodRows->groupBy('customer_id');
            $visitIds = $grouped->keys()->filter()->values()->all();
            $page = Customer::query()
                ->where('company_id', $user->company_id)
                ->whereIn('id', $visitIds ?: [0])
                ->orderBy('company_name')
                ->paginate($perPage);
            $visitCustomers = collect($page->items())->map(function (Customer $c) use ($grouped) {
                $rows = $grouped->get($c->id, collect());

                return [
                    'id' => $c->id,
                    'name' => $c->contact,
                    'business_name' => $c->company_name,
                    'display_name' => trim((string) ($c->company_name ?: $c->contact)),
                    'mobile' => $c->mobile ?: $c->telephone,
                    'visit_orders' => $rows->count(),
                    'visit_total' => round((float) $rows->sum('total'), 2),
                ];
            })->values();
            $meta = [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ];
        } elseif ($section !== '' || $status !== '') {
            $listStatus = match ($section) {
                'invoices' => 'invoiced',
                'payments' => 'payments',
                'quotes' => 'estimate',
                'credit' => 'credit',
                'orders', 'day' => 'orders',
                default => $status,
            };

            $query = SalesRepScope::salesOrdersQuery($user)
                ->with([
                    'customer:id,customer_id,company_name,contact,telephone,mobile',
                    'paymentTerm:id,code,name,days_due',
                    'invoice:id,sales_order_id,invoice_number,invoice_total',
                ])
                ->when($section !== '', fn ($qq) => $qq->whereBetween('order_date', [$periodStart->toDateString(), $periodEnd->toDateString()]))
                ->when($q !== '', function ($qq) use ($q) {
                    $term = '%'.$q.'%';
                    $qq->where(function ($inner) use ($term) {
                        $inner->where('order_number', 'like', $term)
                            ->orWhere('customer_po_no', 'like', $term)
                            ->orWhereHas('customer', function ($c) use ($term) {
                                $c->where('company_name', 'like', $term)
                                    ->orWhere('contact', 'like', $term)
                                    ->orWhere('customer_id', 'like', $term);
                            });
                    });
                })
                ->when($listStatus === 'invoiced', function ($qq) use ($section, $invoicedPeriodIds, $allConvertedIds) {
                    $ids = $section === 'invoices' ? $invoicedPeriodIds : $allConvertedIds;
                    if ($ids === []) {
                        $qq->whereRaw('1 = 0');
                    } else {
                        $qq->whereIn('id', $ids);
                    }
                })
                ->when($listStatus === 'payments', function ($qq) use ($cashTermIds) {
                    if ($cashTermIds === []) {
                        $qq->whereRaw('1 = 0');
                    } else {
                        $qq->whereIn('payment_term_id', $cashTermIds);
                    }
                })
                ->when($listStatus === 'credit', function ($qq) use ($cashTermIds) {
                    if ($cashTermIds !== []) {
                        $qq->where(function ($inner) use ($cashTermIds) {
                            $inner->whereNull('payment_term_id')->orWhereNotIn('payment_term_id', $cashTermIds);
                        });
                    }
                })
                ->when($listStatus === 'estimate', fn ($qq) => $qq->whereRaw('1 = 0'))
                ->when($contactFilter > 0, function ($qq) use ($contactFilter, $user) {
                    $customer = Customer::query()->findOrFail($contactFilter);
                    SalesRepScope::assertCompanyCustomer($user, $customer);
                    $qq->where('customer_id', $customer->id);
                })
                ->orderByDesc('id');

            $page = $query->paginate($perPage);
            $orders = collect($page->items())->map(function (SalesOrder $o) use ($section, $isCash) {
                $row = $this->orderRow($o);
                $cash = $isCash($o);
                $row['prefer_payment_method'] = $cash ? null : 'credit_sale';
                $row['is_credit_sale'] = ! $cash;
                $row['terms'] = $cash ? 'Cash' : 'Credit';
                if ($section === 'invoices' && $o->invoice) {
                    $row['display_no'] = $o->invoice->invoice_number ?: $o->order_number;
                    $row['converted_invoice_no'] = $o->invoice->invoice_number;
                }

                return $row;
            })->values();
            $meta = [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ];
        }

        return response()->json([
            'success' => true,
            'message' => null,
            'data' => [
                'section' => $section !== '' ? $section : null,
                'list_title' => $listTitle,
                'period' => $period,
                'period_label' => $periodLabel,
                'month' => $monthKey,
                'day' => $dayKey,
                'q' => $q !== '' ? $q : null,
                'status' => $status !== '' ? $status : null,
                'contact_id' => $contactFilter ?: null,
                'transactions' => $tx,
                'goals' => $goals,
                'report_stats' => $reportStats,
                'day_report' => $dayReport,
                'orders' => $orders,
                'visit_customers' => $visitCustomers,
            ],
            'meta' => $meta,
        ]);
    }

    public function showOrder(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $order = SalesOrder::query()->with(['customer', 'lines', 'salesRep', 'invoice'])->findOrFail($id);
        SalesRepScope::assertOrderAccess($user, $order);

        return ApiResponse::success($this->orderDetail($order));
    }

    public function createData(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'contact_id' => 'required|integer',
            'saved' => 'nullable|string',
        ]);
        $customer = Customer::query()->findOrFail($data['contact_id']);
        SalesRepScope::assertCompanyCustomer($user, $customer);
        $site = $this->currentSite($user);

        $lastTotals = $this->lastOrderTotalsForCustomers($user, [(int) $customer->id]);
        $formCustomer = $this->formCustomer($customer, (float) ($lastTotals[$customer->id] ?? 0));
        $shipAddr = (string) ($formCustomer['shipping_address'] ?? '');
        if ($shipAddr === '') {
            $shipAddr = 'Customer address';
        }

        $savedDraft = $this->findSavedDraft((string) ($data['saved'] ?? ''), (string) $customer->id);
        if ($savedDraft) {
            $shipAddr = trim((string) ($savedDraft['shipping_address'] ?? $shipAddr)) ?: $shipAddr;
        }
        $shipDetails = trim((string) ($savedDraft['shipping_details'] ?? ''));
        if ($shipDetails === '' || in_array(strtolower($shipDetails), ['delivery', 'shipping', 'pickup', 'delivery details'], true)) {
            $shipDetails = $shipAddr;
        }

        return ApiResponse::success([
            'can_edit_price' => true,
            'payment_types' => [
                ['key' => 'cash', 'label' => 'Cash'],
                ['key' => 'due', 'label' => 'Credit (due)'],
            ],
            'order_modes' => [
                ['key' => 'new_order', 'label' => 'New order'],
                ['key' => 'estimate', 'label' => 'Estimate'],
                ['key' => 'back_order', 'label' => 'Back order'],
            ],
            'default_location_id' => $site?->id,
            'locations' => $this->locationList($user),
            'customer' => $formCustomer,
            'saved_draft' => $savedDraft,
            'fulfillment_options' => ['Pickup', 'Delivery', 'Shipping'],
            'shipping_statuses' => ['ordered', 'packed', 'shipped', 'delivered', 'cancelled'],
            // Prefill Delivery / Shipping details = same as shipping address (no re-type)
            'shipping_method' => (string) ($savedDraft['shipping_method'] ?? 'Delivery'),
            'shipping_details' => $shipDetails,
            'shipping_address' => $shipAddr,
            'delivery_details' => $shipDetails,
            'shipping_status' => 'ordered',
        ]);
    }

    public function storeOrder(Request $request, CreateSalesOrderFromRep $creator): JsonResponse
    {
        // Large orders (hundreds of lines) need more than PHP's default 30 s.
        @set_time_limit(150);
        /** @var User $user */
        $user = $request->user();
        // Idempotency: the app sends the same client_ref on every retry of one
        // submission (slow network / timeout), so a retry returns the order that
        // was already created instead of making a duplicate.
        $ref = substr(preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $request->input('client_ref', '')), 0, 80);
        $refKey = $ref !== '' ? 'sale-app-order-ref:'.$user->id.':'.$ref : null;
        if ($refKey && ($existingId = Cache::get($refKey))) {
            $existing = SalesOrder::query()->with(['customer', 'lines', 'salesRep', 'invoice'])->find($existingId);
            if ($existing) {
                return ApiResponse::success($this->orderDetail($existing), 'Sales order already created: '.$existing->order_number);
            }
        }

        $create = function () use ($request, $user, $creator, $refKey) {
            if ($refKey && ($existingId = Cache::get($refKey))) {
                $existing = SalesOrder::query()->with(['customer', 'lines', 'salesRep', 'invoice'])->find($existingId);
                if ($existing) {
                    return ApiResponse::success($this->orderDetail($existing), 'Sales order already created: '.$existing->order_number);
                }
            }

            [$payload, $customer] = $this->orderPayloadFromRequest($request, $user);
            $order = $creator->handle($user, $customer, $payload);
            if ($refKey) {
                Cache::put($refKey, (int) $order->id, now()->addDays(2));
            }
            $this->forgetSavedDraftFor($user, $request);

            return ApiResponse::created($this->orderDetail($order), 'Sales order created: '.$order->order_number);
        };

        if (! $refKey) {
            return $create();
        }

        try {
            // Two copies of the same submission arriving together → only one creates.
            return Cache::lock($refKey.':lock', 180)->block(90, $create);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return ApiResponse::error('This order is still being saved. Please wait a moment and check your orders.', 409);
        } catch (\BadMethodCallException) {
            // Cache store without lock support.
            return $create();
        }
    }

    /**
     * Edit a submitted order (add / remove items, change qty, line messages) and resubmit.
     * Same rules as the web portal: only "New" orders that are not invoiced. The order is
     * rebuilt in place (same id / number — never a duplicate) and allocation is re-synced.
     */
    public function updateOrder(Request $request, int $id, CreateSalesOrderFromRep $creator): JsonResponse
    {
        // Large orders (hundreds of lines) need more than PHP's default 30 s.
        @set_time_limit(150);
        /** @var User $user */
        $user = $request->user();
        $order = SalesOrder::query()->with('invoice')->findOrFail($id);
        SalesRepScope::assertOrderAccess($user, $order);

        if ($order->invoice || (string) $order->status !== 'New') {
            return ApiResponse::error(
                'Order '.$order->order_number.' is '.($order->invoice ? 'already invoiced' : strtolower((string) $order->status)).' and can no longer be edited.',
                409
            );
        }

        [$payload, $customer] = $this->orderPayloadFromRequest($request, $user);
        $payload['revision_source'] = 'sales_app';

        // Keep the existing route / terms / ship via when the app does not send them.
        foreach (['ship_via_id', 'payment_term_id', 'route_id'] as $key) {
            if (! array_key_exists($key, $payload) || $payload[$key] === null) {
                $payload[$key] = $order->{$key};
            }
        }
        if (empty($payload['ship_date']) && $order->ship_date) {
            $payload['ship_date'] = $order->ship_date->toDateString();
        }

        $updated = $creator->rebuild($user, $order, $customer, $payload);

        return ApiResponse::success($this->orderDetail($updated), 'Sales order updated: '.$updated->order_number);
    }

    public function destroyOrder(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $order = SalesOrder::query()->with('invoice')->findOrFail($id);
        SalesRepScope::assertOrderAccess($user, $order);

        if ($order->invoice || (string) $order->status !== 'New') {
            return ApiResponse::error('Only new orders that are not invoiced can be deleted.', 409);
        }

        $no = $order->order_number;
        DB::transaction(function () use ($order) {
            $itemIds = $order->lines()->pluck('item_id')->filter()->map(fn ($v) => (int) $v)->all();
            $order->lines()->delete();
            $order->delete();
            app(\App\Services\InventoryService::class)->syncAllocatedQty($itemIds);
        });

        return ApiResponse::success(null, 'Order '.$no.' deleted.');
    }

    /**
     * Invoice PDF (Letter, same layout as the web portal download).
     * Invoiced orders print the real invoice; open orders print invoice-style.
     */
    public function invoicePdf(Request $request, int $id, \App\Services\DocumentPdfService $pdfs)
    {
        /** @var User $user */
        $user = $request->user();
        $order = SalesOrder::query()->with('invoice')->findOrFail($id);
        SalesRepScope::assertOrderAccess($user, $order);

        $pdf = $order->invoice
            ? $pdfs->invoicePdf($order->invoice, $user)
            : $pdfs->salesOrderInvoiceStylePdf($order, $user);
        $name = ($order->invoice?->invoice_number ?: $order->order_number).'.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
        ]);
    }

    /** Edit history of one order (newest first). */
    public function orderRevisions(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $order = SalesOrder::query()->findOrFail($id);
        SalesRepScope::assertOrderAccess($user, $order);

        if (! \Illuminate\Support\Facades\Schema::hasTable('sales_order_revisions')) {
            return ApiResponse::success(['revisions' => []]);
        }

        $rows = \App\Models\SalesOrderRevision::query()
            ->with('user:id,name')
            ->where('sales_order_id', $order->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'user' => $r->user?->name,
                'source' => $r->source,
                'old_total' => (float) $r->old_total,
                'new_total' => (float) $r->new_total,
                'changes' => $r->changes ?: [],
                'created_at' => optional($r->created_at)?->toIso8601String(),
            ])->values();

        return ApiResponse::success(['revisions' => $rows]);
    }

    /**
     * Shared by create + edit: maps the JapsPOS app body (`products`) onto Continental SO fields.
     *
     * @return array{0: array<string, mixed>, 1: Customer}
     */
    protected function orderPayloadFromRequest(Request $request, User $user): array
    {
        // JapsPOS app sends `products` (not `lines`). Also accept cart/lines.
        $payload = FieldMap::normalizeRequest($request->all());
        if (! isset($payload['customer_id']) && isset($payload['contact_id'])) {
            $payload['customer_id'] = (int) $payload['contact_id'];
        }

        $rawLines = null;
        if (isset($payload['products']) && is_array($payload['products'])) {
            $rawLines = $payload['products'];
        } elseif (isset($payload['cart']) && is_array($payload['cart'])) {
            $rawLines = $payload['cart'];
        } elseif (isset($payload['lines']) && is_array($payload['lines'])) {
            $rawLines = $payload['lines'];
        }

        if ($rawLines !== null) {
            $ids = [];
            foreach ($rawLines as $row) {
                if (! is_array($row)) {
                    continue;
                }
                foreach (['product_id', 'variation_id', 'item_id'] as $k) {
                    if (! empty($row[$k])) {
                        $ids[] = (int) $row[$k];
                    }
                }
            }
            $codeById = $ids === []
                ? collect()
                : Item::query()
                    ->where('company_id', $user->company_id)
                    ->whereIn('id', array_values(array_unique($ids)))
                    ->pluck('item_code', 'id');

            $payload['lines'] = [];
            foreach ($rawLines as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $code = $row['sku'] ?? $row['item_code'] ?? null;
                if (! $code) {
                    $pid = (int) ($row['product_id'] ?? $row['variation_id'] ?? $row['item_id'] ?? 0);
                    $code = $pid ? ($codeById[$pid] ?? null) : null;
                }
                if (! $code) {
                    continue;
                }

                $payload['lines'][] = [
                    'item_code' => (string) $code,
                    'qty_ordered' => $row['quantity'] ?? $row['qty_ordered'] ?? 0,
                    'price' => $row['unit_price'] ?? $row['price'] ?? null,
                    'uom' => $row['unit_name'] ?? $row['uom'] ?? null,
                    'line_message' => $row['line_message'] ?? $row['note'] ?? null,
                    'instructions' => $row['instructions'] ?? null,
                ];
            }
        }

        if (! empty($payload['sale_note']) && empty($payload['comments'])) {
            $payload['comments'] = $payload['sale_note'];
        }

        $customerId = (int) ($payload['customer_id'] ?? 0);
        $customer = Customer::query()->findOrFail($customerId);
        SalesRepScope::assertCompanyCustomer($user, $customer);

        $shipAddress = trim((string) ($payload['shipping_address'] ?? ''));
        $shipMethod = trim((string) ($payload['shipping_method'] ?? 'Delivery'));
        $shipDetails = trim((string) ($payload['shipping_details'] ?? ''));
        if ($shipAddress === '') {
            $shipAddress = $this->customerShipAddress($customer);
        }
        // Delivery / Shipping details = same as shipping address (app may leave field blank)
        if (
            $shipDetails === ''
            || in_array(strtolower($shipDetails), ['delivery', 'shipping', 'pickup', 'delivery details'], true)
        ) {
            $shipDetails = $shipMethod === 'Pickup'
                ? ($shipAddress !== '' ? $shipAddress : 'Customer Pickup')
                : ($shipAddress !== '' ? $shipAddress : $shipMethod);
        }
        if ($shipMethod === 'Pickup' && $shipAddress === '') {
            $shipAddress = 'Customer Pickup';
        }

        $payload['shipping_address'] = $shipAddress;
        $payload['shipping_details'] = $shipDetails;
        $payload['shipping_method'] = $shipMethod !== '' ? $shipMethod : 'Delivery';

        // Map into Continental SO ship-to fields
        $payload['ship_to_address_id'] = 0;
        $payload['ship_to_address'] = $shipAddress;
        $payload['ship_to_name'] = $customer->company_name ?: $customer->contact;
        $payload['ship_to_phone'] = $customer->telephone ?: $customer->mobile;
        $payload['ship_to_city'] = $customer->city;
        $payload['ship_to_state'] = $customer->state;
        $payload['ship_to_zip'] = $customer->zip_code;
        if (! empty($payload['location_id'])) {
            $payload['ship_from_site_id'] = (int) $payload['location_id'];
        }

        $noteParts = array_filter([
            $payload['comments'] ?? null,
            'Fulfillment: '.$payload['shipping_method'],
            'Details: '.$payload['shipping_details'],
        ]);
        $payload['comments'] = implode("\n", $noteParts);
        $payload['order_source'] = SalesOrder::SOURCE_SALES;

        $request->merge($payload);
        $data = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'required_date' => 'nullable|date',
            'customer_po_no' => 'nullable|string|max:64',
            'reference_no' => 'nullable|string|max:64',
            'comments' => 'nullable|string|max:2000',
            'shipping_address' => 'nullable|string|max:1000',
            'shipping_details' => 'nullable|string|max:1000',
            'shipping_method' => 'nullable|string|max:100',
            'location_id' => 'nullable|integer',
            'lines' => 'required|array|min:1',
            'lines.*.item_code' => 'required|string|max:64',
            // Negative qty = returned item (adds back to inventory when invoiced, same as web).
            'lines.*.qty_ordered' => 'required|numeric|not_in:0',
            'lines.*.price' => 'nullable|numeric|min:0',
            'lines.*.uom' => 'nullable|string|max:16',
            'lines.*.line_message' => 'nullable|string|max:255',
            'lines.*.instructions' => 'nullable|string|max:255',
        ]);

        return [array_merge($payload, $data), $customer];

    }

    /** The app sends `saved_id` when a saved cart is submitted; drop it from saved orders. */
    protected function forgetSavedDraftFor(User $user, Request $request): void
    {
        $savedId = (string) $request->input('saved_id', '');
        if ($savedId === '') {
            return;
        }
        try {
            $rows = array_values(array_filter($this->getSavedOrders($user), fn ($r) => (string) ($r['id'] ?? '') !== $savedId));
            $this->putSavedOrders($user, $rows);
        } catch (\Throwable) {
        }
    }

    public function savedOrders(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $saved = $this->getSavedOrders($user);
        usort($saved, function ($a, $b) {
            return strcmp((string) ($b['saved_at'] ?? ''), (string) ($a['saved_at'] ?? ''));
        });

        return ApiResponse::success(['saved_orders' => array_values($saved)]);
    }

    public function saveDraft(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'contact_id' => 'required',
            'contact_name' => 'nullable|string',
            'payment_type' => 'nullable|string',
            'shipping_address' => 'nullable|string',
            'shipping_details' => 'nullable|string',
            'shipping_method' => 'nullable|string',
            'cart' => 'required|array|min:1',
            'products' => 'nullable|array',
        ]);

        if ((! isset($data['cart']) || $data['cart'] === []) && ! empty($data['products'])) {
            $data['cart'] = $data['products'];
        }

        $customer = Customer::query()->find((int) $data['contact_id']);
        if ($customer) {
            SalesRepScope::assertCompanyCustomer($user, $customer);
        }

        $shipAddress = trim((string) ($data['shipping_address'] ?? ''));
        $shipDetails = trim((string) ($data['shipping_details'] ?? ''));
        if ($customer && $shipAddress === '') {
            $shipAddress = $this->customerShipAddress($customer);
        }
        if ($shipDetails === '' || in_array(strtolower($shipDetails), ['delivery', 'shipping', 'pickup', 'delivery details'], true)) {
            $shipDetails = $shipAddress !== '' ? $shipAddress : 'Delivery';
        }
        $data['shipping_address'] = $shipAddress;
        $data['shipping_details'] = $shipDetails;

        $total = 0.0;
        foreach ($data['cart'] as $line) {
            $total += ((float) ($line['quantity'] ?? $line['qty_ordered'] ?? 0))
                * ((float) ($line['unit_price'] ?? $line['price'] ?? 0));
        }

        $contactName = trim((string) ($data['contact_name'] ?? ''));
        if ($contactName === '' && $customer) {
            $contactName = trim((string) ($customer->company_name ?: $customer->contact));
        }

        $rows = $this->getSavedOrders($user);
        $id = null;
        foreach ($rows as $i => $row) {
            if ((string) ($row['contact_id'] ?? '') === (string) $data['contact_id']) {
                $id = $row['id'] ?? (string) Str::uuid();
                $rows[$i] = array_merge($row, $data, [
                    'id' => $id,
                    'contact_name' => $contactName,
                    'total' => round($total, 2),
                    'saved_at' => now()->toDateTimeString(),
                ]);
                break;
            }
        }
        if ($id === null) {
            $id = (string) Str::uuid();
            $rows[] = array_merge($data, [
                'id' => $id,
                'contact_name' => $contactName,
                'total' => round($total, 2),
                'saved_at' => now()->toDateTimeString(),
            ]);
        }
        $this->putSavedOrders($user, $rows);

        return ApiResponse::success(['id' => $id], 'Cart saved.');
    }

    public function destroySavedOrder(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $rows = array_values(array_filter(
            $this->getSavedOrders($user),
            fn ($row) => (string) ($row['id'] ?? '') !== (string) $id
        ));
        $this->putSavedOrders($user, $rows);

        return ApiResponse::success(null, 'Saved order removed.');
    }

    public function clearDraft(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $contactId = $request->input('contact_id', $request->query('contact_id'));
        if (! empty($contactId)) {
            $rows = array_values(array_filter(
                $this->getSavedOrders($user),
                fn ($row) => (string) ($row['contact_id'] ?? '') !== (string) $contactId
            ));
            $this->putSavedOrders($user, $rows);
        }

        return ApiResponse::success(null, 'Cart cleared.');
    }

    public function lastPurchases(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = $this->resolveSaleCustomer($user, $request->input('contact_id') ?: $request->input('customer_id'));
        if (! $customer) {
            // JapsPOS app: data must be a flat product list
            return ApiResponse::success([]);
        }
        $priceLevelId = $customer->price_level_id ? (int) $customer->price_level_id : null;
        $user->loadMissing('company');
        $company = StockPolicy::company($user->company);

        $orderIds = SalesOrder::query()
            ->where('company_id', $user->company_id)
            ->where('customer_id', $customer->id)
            ->where(fn ($q) => $q->whereNull('order_type')->orWhere('order_type', '!=', 'Return'))
            ->orderByDesc('id')
            ->limit(40)
            ->pluck('id');

        if ($orderIds->isEmpty()) {
            return ApiResponse::success([]);
        }

        $lines = DB::table('sales_order_lines as l')
            ->join('sales_orders as o', 'o.id', '=', 'l.sales_order_id')
            ->whereIn('l.sales_order_id', $orderIds)
            ->whereNotNull('l.item_id')
            ->orderByDesc('o.id')
            ->orderBy('l.line_no')
            ->get(['l.item_id', 'l.qty_ordered', 'l.price', 'o.created_at', 'o.order_date']);

        $firstByItem = [];
        foreach ($lines as $l) {
            $iid = (int) $l->item_id;
            if (! isset($firstByItem[$iid])) {
                $firstByItem[$iid] = $l;
            }
        }

        if ($firstByItem === []) {
            return ApiResponse::success([]);
        }

        $items = Item::query()
            ->with(['prices', 'category:id,name'])
            ->where('company_id', $user->company_id)
            ->whereIn('id', array_keys($firstByItem))
            ->where('is_inactive', false)
            ->where('can_sell', true)
            ->get()
            ->keyBy('id');

        $products = [];
        foreach ($firstByItem as $iid => $l) {
            $item = $items->get($iid);
            if (! $item) {
                continue;
            }
            // Overselling OFF: skip OOS items from "order again"
            if (! StockPolicy::allowsOversell($company, $item) && (float) $item->available_quantity <= 0) {
                continue;
            }
            $date = $l->created_at
                ? Carbon::parse($l->created_at)
                : ($l->order_date ? Carbon::parse($l->order_date) : null);
            $products[] = array_merge($this->productSearchRow($item, $priceLevelId, $company), [
                'quantity' => (float) $l->qty_ordered,
                'last_qty' => (float) $l->qty_ordered,
                'last_price' => (float) $l->price,
                'last_date' => $date?->format('m/d/Y'),
                'sub_unit_id' => 0,
            ]);
        }

        return ApiResponse::success($products);
    }

    public function productHistory(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $itemId = (int) ($request->input('variation_id')
            ?: $request->input('product_id')
            ?: $request->input('item_id')
            ?: 0);

        if ($itemId < 1) {
            // JapsPOS app: data must be a flat history list
            return ApiResponse::success([]);
        }

        // App UI shows customer name on each row — return this item's recent
        // orders across customers (not only the cart customer). Filtering by
        // contact_id hid most history (e.g. SKU 205425 showed 2 instead of many).
        $query = DB::table('sales_order_lines as l')
            ->join('sales_orders as o', 'o.id', '=', 'l.sales_order_id')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->where('o.company_id', $user->company_id)
            ->where(fn ($q) => $q->whereNull('o.order_type')->orWhere('o.order_type', '!=', 'Return'))
            ->where('l.item_id', $itemId)
            ->whereIn('o.customer_id', $this->customersBaseQuery($user)->select('id'));

        $rows = $query
            ->orderByDesc('o.id')
            ->orderBy('l.line_no')
            ->limit(50)
            ->get([
                'o.order_number',
                'o.created_at',
                'o.order_date',
                'l.qty_ordered',
                'l.price',
                'l.line_total',
                'l.uom',
                'c.company_name',
                'c.contact',
            ]);

        $history = $rows->map(function ($r) {
            $date = $r->created_at
                ? Carbon::parse($r->created_at)
                : ($r->order_date ? Carbon::parse($r->order_date) : null);
            $qty = (float) $r->qty_ordered;
            $price = (float) $r->price;
            $total = $r->line_total !== null ? (float) $r->line_total : $qty * $price;
            $custName = trim((string) ($r->company_name ?: $r->contact ?: ''));

            return [
                'invoice_no' => $r->order_number,
                'order_number' => $r->order_number,
                // App docs use m/d/Y; also send ISO for parsers that need it.
                'date' => $date?->format('m/d/Y') ?? '',
                'date_iso' => $date?->format('Y-m-d') ?? '',
                'date_short' => $date?->format('M j') ?? '',
                'quantity' => $qty,
                'unit_price' => $price,
                'line_total' => round($total, 2),
                'unit_name' => $r->uom ?: 'Pc',
                'customer' => $custName,
            ];
        })->values()->all();

        return ApiResponse::success($history);
    }

    /**
     * Resolve app contact_id / customer_id (DB id or account #).
     */
    protected function resolveSaleCustomer(User $user, mixed $raw): ?Customer
    {
        $raw = trim((string) ($raw ?? ''));
        if ($raw === '' || strtolower($raw) === 'null') {
            return null;
        }

        $query = Customer::query()->where('company_id', $user->company_id);
        $customer = null;
        if (ctype_digit($raw)) {
            $customer = (clone $query)->where('id', (int) $raw)->first()
                ?: (clone $query)->where('customer_id', $raw)->first();
        } else {
            $customer = (clone $query)->where('customer_id', $raw)->first();
        }

        if (! $customer) {
            return null;
        }

        SalesRepScope::assertCompanyCustomer($user, $customer);

        return $customer;
    }

    public function stubOk(string $message = 'Not available on this POS yet.'): JsonResponse
    {
        return ApiResponse::success([], $message);
    }

    public function stubList(string $key = 'items'): JsonResponse
    {
        return ApiResponse::success([$key => []]);
    }

    // ----------------------------------------------------------------- helpers

    protected function customersBaseQuery(User $user)
    {
        $assigned = SalesRepScope::customersQuery($user)->where('is_inactive', false);
        if ($assigned->exists()) {
            return $assigned;
        }

        return SalesRepScope::companyCustomersQuery($user)->where('is_inactive', false);
    }

    protected function locationCacheKey(User $user): string
    {
        return 'sale_v1_location_'.$user->id;
    }

    protected function currentSite(User $user): ?Site
    {
        $cached = Cache::get($this->locationCacheKey($user));
        if ($cached) {
            $site = Site::query()
                ->where('company_id', $user->company_id)
                ->where('id', $cached)
                ->where('is_active', true)
                ->first();
            if ($site) {
                return $site;
            }
        }

        if ($user->site_id) {
            $site = Site::query()
                ->where('company_id', $user->company_id)
                ->where('id', $user->site_id)
                ->where('is_active', true)
                ->first();
            if ($site) {
                return $site;
            }
        }

        return Site::query()
            ->where('company_id', $user->company_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * @return list<array{id:int,text:string,name:string,code:?string}>
     */
    protected function locationList(User $user): array
    {
        return Site::query()
            ->where('company_id', $user->company_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (Site $s) => [
                'id' => $s->id,
                'name' => trim($s->name.($s->code ? ' ('.$s->code.')' : '')),
                'text' => trim($s->name.($s->code ? ' ('.$s->code.')' : '')),
                'code' => $s->code,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function locationPayload(Site $site): array
    {
        return [
            'id' => $site->id,
            'name' => $site->name,
            'location_id' => $site->code,
            'code' => $site->code,
            'landmark' => null,
            'city' => null,
            'state' => null,
            'zip_code' => null,
            'country' => null,
            'mobile' => null,
            'email' => null,
            'latitude' => null,
            'longitude' => null,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string, 3: string, 4: string}
     */
    protected function resolveReportPeriod(string $period, string $section, string $monthKey, string $dayKey): array
    {
        if ($period === 'daily' || $section === 'day') {
            try {
                $periodStart = Carbon::createFromFormat('Y-m-d', $dayKey)->startOfDay();
                $periodEnd = (clone $periodStart)->endOfDay();
            } catch (\Throwable $e) {
                $periodStart = now()->startOfDay();
                $periodEnd = now()->endOfDay();
                $dayKey = now()->format('Y-m-d');
            }
            $period = $section === 'day' ? 'daily' : $period;
        } elseif ($period === 'weekly') {
            try {
                $anchor = Carbon::createFromFormat('Y-m-d', $dayKey);
            } catch (\Throwable $e) {
                $anchor = now();
            }
            $periodStart = $anchor->copy()->startOfWeek();
            $periodEnd = $anchor->copy()->endOfWeek();
        } else {
            try {
                $periodStart = Carbon::createFromFormat('Y-m', $monthKey)->startOfMonth();
                $periodEnd = (clone $periodStart)->endOfMonth();
            } catch (\Throwable $e) {
                $periodStart = now()->startOfMonth();
                $periodEnd = now()->endOfMonth();
                $monthKey = now()->format('Y-m');
            }
        }

        return [$periodStart, $periodEnd, $period, $monthKey, $dayKey];
    }

    protected function savedOrdersCacheKey(User $user): string
    {
        return 'sale_v1_saved_orders_'.$user->id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function getSavedOrders(User $user): array
    {
        $rows = Cache::get($this->savedOrdersCacheKey($user), []);

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    protected function putSavedOrders(User $user, array $rows): void
    {
        Cache::forever($this->savedOrdersCacheKey($user), array_values($rows));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function findSavedDraft(string $savedId, string $contactId): ?array
    {
        /** @var User|null $user */
        $user = request()->user();
        if (! $user) {
            return null;
        }
        foreach ($this->getSavedOrders($user) as $row) {
            if ($savedId !== '' && (string) ($row['id'] ?? '') === $savedId) {
                return $row;
            }
            if ($savedId === '' && $contactId !== '' && (string) ($row['contact_id'] ?? '') === $contactId) {
                return $row;
            }
        }

        return null;
    }

    protected function customerShipAddress(Customer $c): string
    {
        $c->loadMissing('shippingAddresses');
        $ship = $c->shippingAddresses->firstWhere('is_primary', true)
            ?? $c->shippingAddresses->first();
        if ($ship) {
            return trim(implode(', ', array_filter([
                $ship->address,
                $ship->city,
                $ship->state,
                $ship->zip,
            ])));
        }

        return trim(implode(', ', array_filter([
            $c->address,
            $c->city,
            $c->state,
            $c->zip_code,
        ])));
    }

    /**
     * Prefer invoice total when the last SO was converted (matches /sale PWA).
     */
    protected function orderDisplayTotal(SalesOrder $order): float
    {
        $inv = $order->relationLoaded('invoice') ? $order->invoice : null;

        return $inv && $inv->invoice_total !== null
            ? (float) $inv->invoice_total
            : (float) $order->total;
    }

    /**
     * @param  list<int>  $customerIds
     * @return array<int, float> customer_id => last order display total
     */
    protected function lastOrderTotalsForCustomers(User $user, array $customerIds): array
    {
        $customerIds = array_values(array_filter(array_map('intval', $customerIds)));
        if ($customerIds === []) {
            return [];
        }

        $lastIds = SalesOrder::query()
            ->where('company_id', $user->company_id)
            ->whereIn('customer_id', $customerIds)
            ->groupBy('customer_id')
            ->selectRaw('customer_id, MAX(id) as last_id')
            ->pluck('last_id', 'customer_id');

        if ($lastIds->isEmpty()) {
            return [];
        }

        return SalesOrder::query()
            ->whereIn('id', $lastIds->values()->all())
            ->with(['invoice' => fn ($q) => $q->select('id', 'sales_order_id', 'invoice_total')])
            ->get(['id', 'customer_id', 'total'])
            ->mapWithKeys(fn (SalesOrder $o) => [(int) $o->customer_id => $this->orderDisplayTotal($o)])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function customerRow(Customer $c, float $lastOrderTotal = 0.0): array
    {
        $display = trim((string) ($c->company_name ?: $c->contact));
        $ship = $this->customerShipAddress($c);

        return [
            'id' => $c->id,
            'contact_id' => $c->customer_id,
            'name' => $c->contact ?: $c->company_name,
            'business_name' => $c->company_name,
            'display_name' => $display,
            'mobile' => $c->mobile ?: $c->telephone,
            'email' => $c->email,
            'address_line_1' => $c->address,
            'address' => $ship,
            'city' => $c->city,
            'state' => $c->state,
            'zip_code' => $c->zip_code,
            'shipping_address' => $ship,
            'shipping_details' => $ship,
            'delivery_details' => $ship,
            'credit_limit' => $c->credit_limit !== null ? (float) $c->credit_limit : null,
            'last_order_total' => round($lastOrderTotal, 2),
            'created_at' => optional($c->created_at)?->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formCustomer(Customer $c, float $lastOrderTotal = 0.0): array
    {
        $row = $this->customerRow($c, $lastOrderTotal);

        $ship = (string) ($row['shipping_address'] ?? '');

        return array_merge($row, [
            'text' => trim((string) ($c->company_name ?: $c->contact)),
            'acct' => $c->customer_id,
            'credit_limit' => (float) $c->credit_limit,
            // App shows these for Delivery / Shipping — keep identical (no re-type)
            'address' => $ship,
            'shipping_address' => $ship,
            'shipping_details' => $ship,
            'delivery_details' => $ship,
        ]);
    }

    /**
     * @return list<array{key:string,label:string}>
     */
    protected function paymentMethods(): array
    {
        return [
            ['key' => 'cash', 'label' => 'Cash'],
            ['key' => 'card', 'label' => 'Card'],
            ['key' => 'check', 'label' => 'Check'],
            ['key' => 'ach', 'label' => 'ACH'],
        ];
    }

    protected function mapPaymentMethod(string $key): string
    {
        return match (strtolower(trim($key))) {
            'cash' => 'Cash',
            'card', 'credit_card', 'credit card' => 'Credit Card',
            'check', 'cheque' => 'Check',
            'ach' => 'ACH',
            default => ucfirst(trim($key)) ?: 'Cash',
        };
    }

    protected function openInvoicesQuery(User $user, Customer $customer)
    {
        return Invoice::query()
            ->where('company_id', $user->company_id)
            ->where('customer_id', $customer->id)
            ->whereRaw("UPPER(COALESCE(status, '')) NOT IN ('PAID', 'VOID', 'CANCELLED')")
            ->withSum('payments as payments_sum_amount', 'amount')
            ->withSum('credits as credits_sum_amount', 'amount')
            ->orderBy('invoice_date')
            ->orderBy('id');
    }

    /**
     * @return array{aging: array<string,float>, open_balance: float, open_invoices: list<array<string,mixed>>, history: list<array<string,mixed>>, last_order_total: float}
     */
    protected function customerFinanceBundle(User $user, Customer $customer): array
    {
        $invoices = $this->openInvoicesQuery($user, $customer)->get();
        $aging = ['current' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0];
        $openInvoices = [];
        $openBalance = 0.0;

        foreach ($invoices as $inv) {
            $balance = round(max(0, (float) $inv->invoice_total - (float) ($inv->payments_sum_amount ?? 0) - (float) ($inv->credits_sum_amount ?? 0)), 2);
            if ($balance < 0.005) {
                continue;
            }
            $days = $inv->invoice_date ? $inv->invoice_date->diffInDays(now()) : 0;
            if ($days < 30) {
                $aging['current'] += $balance;
            } elseif ($days < 60) {
                $aging['d30'] += $balance;
            } elseif ($days < 90) {
                $aging['d60'] += $balance;
            } else {
                $aging['d90'] += $balance;
            }
            $openBalance += $balance;
            $openInvoices[] = [
                'id' => $inv->id,
                'kind' => 'Invoice',
                'name' => $customer->company_name ?: $customer->contact,
                'invoice_no' => $inv->invoice_number,
                'date' => optional($inv->invoice_date)?->format('m/d/Y'),
                'due_date' => optional($inv->invoice_date)?->format('m/d/Y'),
                'amount' => (float) $inv->invoice_total,
                'balance' => $balance,
                'status' => $inv->status ?: 'Open',
                'acct' => $customer->customer_id,
            ];
        }

        foreach ($aging as $k => $v) {
            $aging[$k] = round($v, 2);
        }

        $historyOrders = SalesOrder::query()
            ->where('company_id', $user->company_id)
            ->where('customer_id', $customer->id)
            ->with(['invoice' => fn ($q) => $q->select('id', 'sales_order_id', 'invoice_total', 'invoice_number')])
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'order_number', 'order_date', 'total', 'status', 'sales_rep_id']);

        $history = $historyOrders->map(function (SalesOrder $o) use ($customer, $user) {
            $amount = $this->orderDisplayTotal($o);

            return [
                'id' => $o->id,
                'kind' => stripos((string) $o->status, 'invoice') !== false ? 'Invoice' : 'Order',
                'name' => $customer->company_name ?: $customer->contact,
                'invoice_no' => $o->invoice?->invoice_number ?: $o->order_number,
                'date' => optional($o->order_date)?->format('m/d/Y'),
                'amount' => $amount,
                'balance' => null,
                'status' => $o->status,
                'is_own_order' => (int) $o->sales_rep_id === (int) $user->id,
            ];
        })->values()->all();

        $last = $historyOrders->first();
        $lastOrderTotal = $last ? $this->orderDisplayTotal($last) : 0.0;

        return [
            'aging' => $aging,
            'open_balance' => round($openBalance, 2),
            'open_invoices' => $openInvoices,
            'history' => $history,
            'last_order_total' => $lastOrderTotal,
        ];
    }

    /**
     * Hide zero-available items only when company overselling is OFF.
     */
    protected function constrainCatalogStock(Builder $query, $company = null): void
    {
        if (StockPolicy::allowsNegativeStock($company)) {
            return;
        }

        $query->whereRaw('(COALESCE(quantity_in_stock,0) - COALESCE(allocated_qty,0)) > 0');
    }

    /**
     * @return array<string, mixed>
     */
    protected function productCard(Item $item, ?int $priceLevelId = null, $company = null): array
    {
        $row = $this->productSearchRow($item, $priceLevelId, $company);

        return [
            'id' => $item->id,
            'variation_id' => $item->id,
            'name' => $item->description,
            'sku' => $item->item_code,
            'price' => $row['price'],
            'image' => $row['image'],
            'has_image' => $row['has_image'],
            'in_stock' => ((float) $item->available_quantity) > 0
                || StockPolicy::allowsOversell($company, $item),
        ];
    }

    /**
     * JapsPOS catalog row. Overselling ON → enable_stock=0 (app can order at stock 0).
     *
     * @return array<string, mixed>
     */
    protected function productSearchRow(Item $item, ?int $priceLevelId = null, $company = null): array
    {
        $price = (float) ItemPricing::resolve($item, $priceLevelId, $item->unit_of_measure);
        $thumb = filled($item->thumbnail_path)
            ? url('/media/'.$item->thumbnail_path)
            : (filled($item->image_path) ? url('/media/'.$item->image_path) : null);
        $unit = $item->unit_of_measure ?: 'EA';
        $allowsOversell = StockPolicy::allowsOversell($company, $item);

        return [
            'product_id' => $item->id,
            'variation_id' => $item->id,
            'name' => $item->description.($item->item_code ? ' ('.$item->item_code.')' : ''),
            'sku' => $item->item_code,
            'price' => $price,
            'base_price' => $price,
            'stock' => (float) $item->available_quantity,
            'enable_stock' => $allowsOversell ? 0 : 1,
            'product_type' => 'single',
            'unit_id' => 1,
            'unit_name' => $unit,
            'allow_decimal' => 1,
            'units' => [
                ['id' => 1, 'name' => $unit, 'multiplier' => 1, 'allow_decimal' => 1],
            ],
            'tax_id' => null,
            'category_id' => (int) ($item->category_id ?: 0),
            'sub_category_id' => 0,
            'category_name' => $item->relationLoaded('category') ? (string) ($item->category?->name ?: '') : '',
            'image' => $thumb,
            'has_image' => (bool) $thumb,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function orderRow(SalesOrder $o): array
    {
        $customerName = $o->customer
            ? trim((string) ($o->customer->company_name ?: $o->customer->contact))
            : ($o->bill_to_name ?: '');
        $status = (string) $o->status;
        $saleStatus = match (true) {
            stripos($status, 'invoice') !== false, stripos($status, 'paid') !== false => 'invoiced',
            stripos($status, 'cancel') !== false, stripos($status, 'void') !== false => 'sale',
            default => 'sale',
        };
        $hasInvoice = $o->relationLoaded('invoice') ? (bool) $o->invoice : false;
        // Same rule as web edit + CreateSalesOrderFromRep::rebuild(): only New, not invoiced.
        $canEdit = $status === 'New' && ! $hasInvoice;
        $o->loadMissing('paymentTerm');
        $isCash = $o->paymentTerm
            && ((int) $o->paymentTerm->days_due === 0 || in_array(strtoupper((string) $o->paymentTerm->code), ['COD', 'CASH'], true));
        $displayTotal = $this->orderDisplayTotal($o);

        return [
            'id' => $o->id,
            'invoice_no' => $o->order_number,
            'order_number' => $o->order_number,
            'display_no' => $o->order_number,
            'doc_type' => 'sales_order',
            'type' => 'sales_order',
            'status' => $status !== '' ? strtolower($status) : 'ordered',
            'sale_status' => $saleStatus,
            'sale_status_label' => match ($saleStatus) {
                'invoiced' => 'Invoiced',
                'estimate' => 'Estimate',
                'back_order' => 'Back order',
                default => 'Sale',
            },
            'is_back_order' => false,
            'transaction_date' => optional($o->order_date)?->format('Y-m-d H:i:s')
                ?: optional($o->created_at)?->format('Y-m-d H:i:s'),
            'final_total' => $displayTotal,
            'display_total' => $displayTotal,
            'total' => $displayTotal,
            'payment_status' => $saleStatus === 'invoiced' ? 'paid' : 'due',
            'prefer_payment_method' => $isCash ? null : 'credit_sale',
            'is_credit_sale' => ! $isCash,
            'terms' => $isCash ? 'Cash' : ($o->paymentTerm?->name ?: 'Credit'),
            'converted_invoice_no' => $o->relationLoaded('invoice') ? ($o->invoice?->invoice_number) : null,
            'shipping_status' => 'ordered',
            'shipping_method' => 'Delivery',
            'shipping_address' => $o->ship_to_address,
            'shipping_details' => $o->ship_to_address,
            'location_id' => $o->ship_from_site_id ?? null,
            'can_edit' => $canEdit && $saleStatus !== 'invoiced',
            'can_show_edit' => $saleStatus !== 'invoiced',
            'can_delete' => $saleStatus !== 'invoiced',
            'contact_id' => $o->customer_id,
            'customer_id' => $o->customer_id,
            'customer_name' => $customerName,
            'customer' => $o->relationLoaded('customer') && $o->customer ? [
                'id' => $o->customer->id,
                'name' => $o->customer->contact,
                'business_name' => $o->customer->company_name,
                'display_name' => $customerName,
                'mobile' => $o->customer->mobile ?: $o->customer->telephone,
                'contact_id' => $o->customer->customer_id,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function orderDetail(SalesOrder $o): array
    {
        $row = $this->orderRow($o);
        $mapped = Mappers::order($o);
        $row['lines'] = $o->relationLoaded('lines')
            ? $o->lines->map(fn ($line) => [
                'id' => $line->id,
                'product_id' => $line->item_id,
                'variation_id' => $line->item_id,
                'product_name' => $line->description,
                'variation_name' => $line->uom,
                'sku' => $line->item_code,
                'item_code' => $line->item_code,
                'quantity' => (float) $line->qty_ordered,
                'qty_ordered' => (float) $line->qty_ordered,
                'unit_name' => $line->uom,
                'unit_price' => (float) $line->price,
                'price' => (float) $line->price,
                'line_total' => (float) $line->line_total,
                'line_message' => $line->line_message,
                'instructions' => $line->instructions,
                'is_return' => (float) $line->qty_ordered < 0,
            ])->values()
            : ($mapped['lines'] ?? []);
        $row['subtotal'] = (float) $o->subtotal;
        $row['tax'] = (float) $o->tax;
        $row['shipping'] = (float) $o->freight;
        $row['comments'] = $o->comments;
        $row['amounts'] = [
            'subtotal' => (float) $o->subtotal,
            'tax' => (float) $o->tax,
            'shipping' => (float) $o->freight,
            'total' => (float) $o->total,
        ];

        return $row;
    }
}
