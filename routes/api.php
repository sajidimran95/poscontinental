<?php

use App\Http\Controllers\Api\TeamChatController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\TeamChatAttachmentController;
use App\Http\Controllers\Api\Rep\AuthController;
use App\Http\Controllers\Api\Rep\CatalogController;
use App\Http\Controllers\Api\Rep\CustomerController;
use App\Http\Controllers\Api\Rep\HandshakeController;
use App\Http\Controllers\Api\Rep\SalesOrderController;
use App\Http\Controllers\Api\SaleV1\AuthController as SaleV1AuthController;
use App\Http\Controllers\Api\SaleV1\ChatController as SaleV1ChatController;
use App\Http\Controllers\Api\SaleV1\NotificationController as SaleV1NotificationController;
use App\Http\Controllers\Api\SaleV1\PortalController as SaleV1PortalController;
use App\Http\Middleware\EnsureSalesRepApi;
use App\Support\ApiResponse;
use App\Models\Customer;
use App\Models\Item;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/*
|--------------------------------------------------------------------------
| Offline desktop sync (server side) — docs/offline-desktop/README.md
| Auth: "Authorization: Bearer {device token}" from sync:device / Desktop devices
|--------------------------------------------------------------------------
*/
Route::prefix('sync')->middleware(\App\Http\Middleware\SyncGzip::class)->group(function () {
    Route::get('/handshake', [SyncController::class, 'handshake'])->middleware('sync.node');
    Route::get('/schema', [SyncController::class, 'schema'])->middleware('sync.node');
    Route::get('/snapshot/tables', [SyncController::class, 'snapshotTables'])->middleware('sync.node:schema');
    Route::get('/snapshot', [SyncController::class, 'snapshot'])->middleware('sync.node:schema');
    Route::post('/push', [SyncController::class, 'push'])->middleware('sync.node:schema');
    Route::get('/pull', [SyncController::class, 'pull'])->middleware('sync.node:schema');
    Route::get('/files', [SyncController::class, 'filesManifest'])->middleware('sync.node');
    Route::get('/files/download', [SyncController::class, 'fileDownload'])->middleware('sync.node');
    Route::post('/files/upload', [SyncController::class, 'fileUpload'])->middleware('sync.node');
});

/*
|--------------------------------------------------------------------------
| Sales App domain probe (JapsPOS app: GET {domain}/api/v1/ping)
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {
    Route::get('/ping', [HandshakeController::class, 'ping']);

    // JapsPOS Sales App paths → Continental sales_rep API (compat)
    Route::prefix('sale')->group(function () {
        Route::post('/auth/login', [SaleV1AuthController::class, 'login']);

        Route::middleware(['auth:sanctum', EnsureSalesRepApi::class])->group(function () {
            Route::get('/auth/me', [SaleV1AuthController::class, 'me']);
            Route::post('/auth/logout', [SaleV1AuthController::class, 'logout']);
            Route::post('/auth/logout-all', [SaleV1AuthController::class, 'logoutAll']);

            Route::get('/dashboard', [SaleV1PortalController::class, 'dashboard']);
            Route::get('/account', [SaleV1PortalController::class, 'account']);
            Route::get('/locations', [SaleV1PortalController::class, 'locations']);
            Route::post('/locations/current', [SaleV1PortalController::class, 'updateLocation']);
            Route::post('/sync', [SaleV1PortalController::class, 'sync']);

            Route::get('/orders', [SaleV1PortalController::class, 'orders']);
            Route::get('/orders/create', [SaleV1PortalController::class, 'createData']);
            Route::post('/orders', [SaleV1PortalController::class, 'storeOrder']);
            Route::get('/orders/{id}', [SaleV1PortalController::class, 'showOrder'])->whereNumber('id');
            Route::get('/orders/{id}/edit', [SaleV1PortalController::class, 'showOrder'])->whereNumber('id');
            // Edit after submission (New + not invoiced), delete, invoice PDF, edit history
            Route::put('/orders/{id}', [SaleV1PortalController::class, 'updateOrder'])->whereNumber('id');
            Route::delete('/orders/{id}', [SaleV1PortalController::class, 'destroyOrder'])->whereNumber('id');
            Route::get('/orders/{id}/invoice', [SaleV1PortalController::class, 'invoicePdf'])->whereNumber('id');
            Route::get('/orders/{id}/revisions', [SaleV1PortalController::class, 'orderRevisions'])->whereNumber('id');

            Route::get('/saved-orders', [SaleV1PortalController::class, 'savedOrders']);
            Route::delete('/saved-orders/{id}', [SaleV1PortalController::class, 'destroySavedOrder']);
            Route::post('/order-draft', [SaleV1PortalController::class, 'saveDraft']);
            Route::delete('/order-draft', [SaleV1PortalController::class, 'clearDraft']);

            Route::get('/catalog', [SaleV1PortalController::class, 'catalog']);
            Route::get('/products', [SaleV1PortalController::class, 'products']);
            Route::get('/categories', [SaleV1PortalController::class, 'categories']);
            Route::get('/last-purchases', [SaleV1PortalController::class, 'lastPurchases']);
            Route::get('/product-history', [SaleV1PortalController::class, 'productHistory']);

            Route::get('/customers', [SaleV1PortalController::class, 'customers']);
            Route::get('/customers/search', [SaleV1PortalController::class, 'searchCustomers']);
            Route::get('/customers/create', [SaleV1PortalController::class, 'customerCreateData']);
            Route::post('/customers', fn () => ApiResponse::error('Create customer in POS admin.', 403));
            Route::get('/customers/{id}', [SaleV1PortalController::class, 'showCustomer'])->whereNumber('id');
            Route::get('/customers/{id}/invoices', [SaleV1PortalController::class, 'customerInvoices'])->whereNumber('id');
            Route::get('/customers/{id}/invoices/{invoiceId}/print', fn () => ApiResponse::error('Not available.', 501))->whereNumber(['id', 'invoiceId']);
            Route::get('/customers/{id}/history', [SaleV1PortalController::class, 'customerHistory'])->whereNumber('id');
            Route::get('/customers/{id}/payment', [SaleV1PortalController::class, 'customerPaymentData'])->whereNumber('id');
            Route::post('/customers/{id}/payment', [SaleV1PortalController::class, 'storeCustomerPayment'])->whereNumber('id');
            Route::post('/customers/{id}/zero-sale', fn () => ApiResponse::error('Not available.', 501))->whereNumber('id');
            Route::get('/zero-sale-reasons', fn () => ApiResponse::success([]));

            // Payment + credit ledger (all customers; optional date + customer filter)
            Route::get('/transactions', [SaleV1PortalController::class, 'transactions']);
            Route::get('/payments', [SaleV1PortalController::class, 'transactions']);
            Route::get('/credits', [SaleV1PortalController::class, 'transactions']);

            Route::get('/expenses', fn () => ApiResponse::success(['expenses' => []]));
            Route::get('/expenses/create', fn () => ApiResponse::success([]));
            Route::post('/expenses', fn () => ApiResponse::error('Expenses not enabled on this POS.', 403));

            Route::get('/delivery', [SaleV1PortalController::class, 'delivery']);

            Route::get('/timesheet', fn () => ApiResponse::success(['entries' => []]));
            Route::get('/timesheet/status', fn () => ApiResponse::success(['clocked_in' => false]));
            Route::post('/timesheet/clock-in', fn () => ApiResponse::error('Timesheet not enabled.', 403));
            Route::post('/timesheet/start-break', fn () => ApiResponse::error('Timesheet not enabled.', 403));
            Route::post('/timesheet/end-break', fn () => ApiResponse::error('Timesheet not enabled.', 403));
            Route::post('/timesheet/clock-out', fn () => ApiResponse::error('Timesheet not enabled.', 403));

            Route::get('/transfers', fn () => ApiResponse::success(['transfers' => []]));
            Route::get('/transfers/create', fn () => ApiResponse::success([]));
            Route::get('/transfers/products', [SaleV1PortalController::class, 'products']);
            Route::post('/transfers', fn () => ApiResponse::error('Transfers not enabled.', 403));
            Route::get('/transfers/{id}', fn () => ApiResponse::error('Not found.', 404))->whereNumber('id');

            // Team Chat (same channels / DMs as web Team Chat)
            Route::get('/chat', [SaleV1ChatController::class, 'index']);
            Route::get('/chat/unread', [SaleV1ChatController::class, 'unread']);
            Route::post('/chat/dm', [SaleV1ChatController::class, 'dm']);
            Route::post('/chat/groups', [SaleV1ChatController::class, 'createGroup']);
            Route::get('/chat/{id}/messages', [SaleV1ChatController::class, 'messages'])->whereNumber('id');
            Route::post('/chat/{id}/messages', [SaleV1ChatController::class, 'send'])->whereNumber('id');
            Route::post('/chat/{id}/read', [SaleV1ChatController::class, 'read'])->whereNumber('id');

            // Push + in-app notifications (sound)
            Route::post('/device-token', [SaleV1NotificationController::class, 'registerToken']);
            Route::delete('/device-token', [SaleV1NotificationController::class, 'removeToken']);
            Route::get('/notifications', [SaleV1NotificationController::class, 'index']);
            Route::post('/notifications/read', [SaleV1NotificationController::class, 'markRead']);
        });
    });
});

/*
|--------------------------------------------------------------------------
| Sales Rep Mobile API (Section 11.9) — Flutter backend
| Base: /api/rep
| Auth: Bearer Sanctum token
|--------------------------------------------------------------------------
*/
Route::prefix('rep')->group(function () {
    // Public: app sets domain → GET /api/rep/handshake to confirm API is live
    Route::get('/handshake', HandshakeController::class);
    Route::get('/ping', HandshakeController::class);

    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', EnsureSalesRepApi::class])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);

        // Assigned customers only
        Route::get('/customers', [CustomerController::class, 'index']);
        Route::get('/customers/{customer}', [CustomerController::class, 'show']);

        // Catalog (Items module data)
        Route::get('/catalog/items', [CatalogController::class, 'items']);
        Route::get('/catalog/items/{item}', [CatalogController::class, 'showItem']);
        Route::get('/catalog/departments', [CatalogController::class, 'departments']);
        Route::get('/catalog/categories', [CatalogController::class, 'categories']);
        Route::get('/catalog/subcategories', [CatalogController::class, 'subcategories']);
        Route::get('/catalog/brands', [CatalogController::class, 'brands']);

        // Sales orders — create New + history
        Route::get('/sales-orders', [SalesOrderController::class, 'index']);
        Route::post('/sales-orders', [SalesOrderController::class, 'store']);
        Route::get('/sales-orders/{salesOrder}', [SalesOrderController::class, 'show']);
    });
});

/*
|--------------------------------------------------------------------------
| Legacy staff API (kept for compatibility)
|--------------------------------------------------------------------------
*/
Route::post('/login', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'password' => 'required',
        'device_name' => 'nullable|string',
    ]);

    $user = User::query()->where('email', $request->email)->first();
    if (! $user || ! Hash::check($request->password, $user->password)) {
        throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
    }

    if (isset($user->is_active) && ! $user->is_active) {
        return response()->json(['message' => 'User account is inactive.'], 403);
    }

    $token = $user->createToken($request->string('device_name', 'mobile'))->plainTextToken;

    return ['token' => $token, 'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'company_id' => $user->company_id]];
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', fn (Request $request) => $request->user());

    Route::get('/items', function (Request $request) {
        $q = Item::query()
            ->where('company_id', $request->user()->company_id)
            ->where('is_inactive', false)
            ->where('can_sell', true)
            ->when($request->filled('search'), fn ($query) => $query->looseSearch((string) $request->string('search')))
            ->when($request->boolean('new_only'), fn ($query) => $query->newItems())
            ->orderBy('item_code');

        return $q->paginate(50, ['id', 'item_code', 'description', 'unit_of_measure', 'list_price', 'created_at']);
    });

    Route::get('/customers', function (Request $request) {
        $user = $request->user();
        abort_unless($user instanceof User, 403, 'Staff token required.');

        $q = Customer::query()
            ->where('company_id', $user->company_id)
            ->where('is_inactive', false)
            ->when($request->boolean('assigned_only'), fn ($query) => $query->where('sales_rep_id', $user->id))
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.$request->string('search').'%';
                $query->where(fn ($c) => $c->where('customer_id', 'like', $term)
                    ->orWhere('company_name', 'like', $term)
                    ->orWhere('contact', 'like', $term));
            })
            ->orderBy('company_name');

        return $q->paginate(50, ['id', 'customer_id', 'company_name', 'contact', 'telephone', 'balance', 'credit_limit', 'messages_alerts', 'price_level_id']);
    });

    Route::get('/customers/{customer}', function (Request $request, Customer $customer) {
        abort_unless($request->user() instanceof User, 403, 'Staff token required.');
        abort_unless($customer->company_id === $request->user()->company_id, 403);

        return [
            'customer' => $customer,
            'available_credit' => $customer->available_credit,
        ];
    });

    Route::post('/sales-orders', function (Request $request) {
        abort_unless($request->user() instanceof User, 403, 'Staff token required.');

        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'lines' => 'required|array|min:1',
            'lines.*.item_code' => 'required|string',
            'lines.*.qty_ordered' => 'required|numeric|min:0.0001',
            'lines.*.price' => 'nullable|numeric',
        ]);

        $user = $request->user();
        $customer = Customer::query()->findOrFail($data['customer_id']);
        abort_unless($customer->company_id === $user->company_id, 403);

        $order = DB::transaction(function () use ($user, $customer, $data) {
            $order = SalesOrder::query()->create([
                'company_id' => $user->company_id,
                'order_number' => SalesOrder::nextNumber($user->company_id),
                'order_type' => 'Sales Order',
                'order_source' => SalesOrder::SOURCE_SALES,
                'status' => 'New',
                'priority' => 'Normal',
                'customer_id' => $customer->id,
                'bill_to_name' => $customer->company_name ?: $customer->contact,
                'bill_to_phone' => $customer->telephone,
                'bill_to_address' => $customer->address,
                'bill_to_city' => $customer->city,
                'bill_to_state' => $customer->state,
                'bill_to_zip' => $customer->zip_code,
                'order_date' => now()->toDateString(),
                'required_date' => now()->toDateString(),
                'sales_rep_id' => $customer->sales_rep_id ?: $user->id,
                'created_by' => $user->id,
                'subtotal' => 0,
                'total' => 0,
            ]);

            $subtotal = 0;
            $neededByItem = [];
            $resolved = [];

            foreach (array_values($data['lines']) as $i => $line) {
                $item = Item::query()
                    ->where('company_id', $user->company_id)
                    ->where('item_code', $line['item_code'])
                    ->where('is_inactive', false)
                    ->where('can_sell', true)
                    ->first();

                if (! $item) {
                    throw ValidationException::withMessages([
                        'lines' => ["Item code {$line['item_code']} was not found or cannot be sold."],
                    ]);
                }

                $qty = (float) $line['qty_ordered'];
                $neededByItem[$item->id] = ($neededByItem[$item->id] ?? 0) + $qty;
                $resolved[] = ['item' => $item, 'qty' => $qty, 'line' => $line, 'i' => $i];
            }

            foreach ($neededByItem as $itemId => $needed) {
                $item = Item::query()->lockForUpdate()->find($itemId);
                $available = (float) $item->available_quantity;
                $err = \App\Support\StockPolicy::orderQtyError(
                    $item,
                    $needed,
                    $available,
                    $user->company
                );
                if ($err) {
                    throw ValidationException::withMessages([
                        'lines' => [$err],
                    ]);
                }
            }

            foreach ($resolved as $row) {
                $item = $row['item'];
                $qty = $row['qty'];
                $line = $row['line'];
                $price = (float) ($line['price'] ?? $item->list_price);
                $lineTotal = $qty * $price;
                $subtotal += $lineTotal;
                $order->lines()->create([
                    'item_id' => $item->id,
                    'item_code' => $item->item_code,
                    'description' => $item->description,
                    'uom' => $item->unit_of_measure,
                    'qty_ordered' => $qty,
                    'price' => $price,
                    'discount' => 0,
                    'line_total' => $lineTotal,
                    'line_no' => $row['i'] + 1,
                ]);
            }

            $order->update(['subtotal' => $subtotal, 'total' => $subtotal]);

            $itemIds = collect($resolved)->pluck('item.id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
            app(\App\Services\InventoryService::class)->syncAllocatedQty($itemIds);

            return $order->load('lines');
        });

        return response()->json($order, 201);
    });

    Route::get('/sales-orders/{salesOrder}', function (Request $request, SalesOrder $salesOrder) {
        abort_unless($request->user() instanceof User, 403, 'Staff token required.');
        abort_unless($salesOrder->company_id === $request->user()->company_id, 403);

        return $salesOrder->load(['customer:id,customer_id,company_name', 'lines']);
    });

    Route::get('/invoices', function (Request $request) {
        abort_unless($request->user() instanceof User, 403, 'Staff token required.');

        $rows = \App\Models\Invoice::query()
            ->with(['customer:id,customer_id,company_name', 'payments', 'credits'])
            ->where('company_id', $request->user()->company_id)
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->orderByDesc('id')
            ->paginate(50);

        $rows->getCollection()->transform(function ($inv) {
            return [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'invoice_date' => optional($inv->invoice_date)?->toDateString(),
                'customer_id' => $inv->customer_id,
                'customer' => $inv->customer,
                'status' => $inv->status,
                'invoice_total' => $inv->invoice_total,
                'balance' => $inv->invoice_balance,
            ];
        });

        return $rows;
    });

    Route::get('/channels', [TeamChatController::class, 'index']);
    Route::post('/channels', [TeamChatController::class, 'store']);
    Route::get('/channels/{channel}/messages', [TeamChatController::class, 'messages']);
    Route::post('/channels/{channel}/messages', [TeamChatController::class, 'send']);
    Route::get('/chat/attachments/{attachment}', [TeamChatAttachmentController::class, 'show'])
        ->whereNumber('attachment');
    Route::patch('/messages/{message}', [TeamChatController::class, 'updateMessage']);
    Route::delete('/messages/{message}', [TeamChatController::class, 'destroyMessage']);
    Route::post('/channels/{channel}/members', [TeamChatController::class, 'addMember']);
    Route::delete('/channels/{channel}/members/{userId}', [TeamChatController::class, 'removeMember']);
    Route::post('/channels/dm', [TeamChatController::class, 'dm']);
    Route::post('/channels/{channel}/read', [TeamChatController::class, 'read']);
});
