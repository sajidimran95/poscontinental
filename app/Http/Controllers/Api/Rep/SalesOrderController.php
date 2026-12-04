<?php

namespace App\Http\Controllers\Api\Rep;

use App\Http\Controllers\Controller;
use App\Http\Resources\Rep\SalesOrderResource;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Rep\CreateSalesOrderFromRep;
use App\Services\Rep\SalesRepScope;
use App\Support\ApiResponse;
use App\Support\SalesAppApi\FieldMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesOrderController extends Controller
{
    /**
     * Order history for the rep's assigned customers (read-only list).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(max((int) $request->input('per_page', 25), 1), 100);

        $orderNumberCol = FieldMap::local('order', 'order_number');
        $poCol = FieldMap::local('order', 'customer_po_no');
        $refCol = FieldMap::local('order', 'reference_no');
        $customerCodeCol = FieldMap::local('customer', 'customer_id');
        $companyNameCol = FieldMap::local('customer', 'company_name');
        $customerFk = FieldMap::local('order', 'customer_id');
        $statusCol = FieldMap::local('order', 'status');

        $query = SalesRepScope::salesOrdersQuery($user)
            ->with(['customer:id,customer_id,company_name', 'salesRep:id,name'])
            ->when($request->filled('customer_id'), function ($q) use ($request, $user, $customerFk) {
                $customer = Customer::query()->findOrFail($request->integer('customer_id'));
                SalesRepScope::assertCustomerAccess($user, $customer);
                $q->where($customerFk, $customer->id);
            })
            ->when($request->filled('status'), fn ($q) => $q->where($statusCol, $request->string('status')))
            ->when($request->filled('search'), function ($q) use ($request, $orderNumberCol, $poCol, $refCol, $customerCodeCol, $companyNameCol) {
                $term = '%'.$request->string('search').'%';
                $q->where(function ($inner) use ($term, $orderNumberCol, $poCol, $refCol, $customerCodeCol, $companyNameCol) {
                    $inner->where($orderNumberCol, 'like', $term)
                        ->orWhere($poCol, 'like', $term)
                        ->orWhere($refCol, 'like', $term)
                        ->orWhereHas('customer', function ($c) use ($term, $customerCodeCol, $companyNameCol) {
                            $c->where($companyNameCol, 'like', $term)
                                ->orWhere($customerCodeCol, 'like', $term);
                        });
                });
            })
            ->orderByDesc('id');

        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated(
            $paginator,
            fn (SalesOrder $order) => (new SalesOrderResource($order))->resolve($request)
        );
    }

    public function show(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $salesOrder->load(['customer', 'salesRep', 'lines']);
        SalesRepScope::assertOrderAccess($user, $salesOrder);

        return ApiResponse::success([
            'order' => (new SalesOrderResource($salesOrder))->resolve($request),
        ]);
    }

    /**
     * Create Sales Order New status for selected assigned customer (Section 4.1 parity).
     */
    public function store(Request $request, CreateSalesOrderFromRep $creator): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $payload = FieldMap::normalizeRequest($request->all());
        $request->merge($payload);

        $data = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'required_date' => 'nullable|date',
            'customer_po_no' => 'nullable|string|max:64',
            'reference_no' => 'nullable|string|max:64',
            'comments' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.item_code' => 'required|string|max:64',
            'lines.*.qty_ordered' => 'required|numeric|min:0.0001',
            'lines.*.price' => 'nullable|numeric|min:0',
            'lines.*.uom' => 'nullable|string|max:16',
            'lines.*.line_message' => 'nullable|string|max:255',
        ]);

        $customer = Customer::query()->findOrFail($data['customer_id']);
        $order = $creator->handle($user, $customer, $data);

        return ApiResponse::created([
            'order' => (new SalesOrderResource($order))->resolve($request),
        ], 'Sales order created.');
    }
}
