<?php

namespace App\Http\Controllers\Api\Rep;

use App\Http\Controllers\Controller;
use App\Http\Resources\Rep\CustomerResource;
use App\Models\Customer;
use App\Models\User;
use App\Services\Rep\SalesRepScope;
use App\Support\ApiResponse;
use App\Support\SalesAppApi\FieldMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /**
     * Assigned customers only (Section 11.9).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $perPage = min(max((int) $request->input('per_page', 25), 1), 100);

        $codeCol = FieldMap::local('customer', 'customer_id');
        $nameCol = FieldMap::local('customer', 'company_name');
        $contactCol = FieldMap::local('customer', 'contact');
        $phoneCol = FieldMap::local('customer', 'telephone');
        $emailCol = FieldMap::local('customer', 'email');
        $inactiveCol = FieldMap::local('customer', 'is_inactive');

        $query = SalesRepScope::customersQuery($user)
            ->with('priceLevel:id,name')
            ->when(! $request->boolean('include_inactive'), fn ($q) => $q->where($inactiveCol, false))
            ->when($request->filled('search'), function ($q) use ($request, $codeCol, $nameCol, $contactCol, $phoneCol, $emailCol) {
                $term = '%'.$request->string('search').'%';
                $q->where(function ($inner) use ($term, $codeCol, $nameCol, $contactCol, $phoneCol, $emailCol) {
                    $inner->where($codeCol, 'like', $term)
                        ->orWhere($nameCol, 'like', $term)
                        ->orWhere($contactCol, 'like', $term)
                        ->orWhere($phoneCol, 'like', $term)
                        ->orWhere($emailCol, 'like', $term);
                });
            })
            ->orderBy($nameCol);

        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated(
            $paginator,
            fn (Customer $c) => (new CustomerResource($c))->resolve($request)
        );
    }

    /**
     * Account card: Balance, Credit Limit, Available Credit, Messages & Alerts.
     */
    public function show(Request $request, Customer $customer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        SalesRepScope::assertCustomerAccess($user, $customer);

        $customer->load('priceLevel:id,name', 'paymentTerm:id,name');

        return ApiResponse::success([
            'customer' => (new CustomerResource($customer))->resolve($request),
        ]);
    }
}
