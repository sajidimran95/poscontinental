<?php

use App\Livewire\Concerns\CustomizesDeskListColumns;
use App\Livewire\Concerns\InteractsWithDeskQuery;
use App\Livewire\Concerns\PaginatesDeskLists;
use App\Livewire\Concerns\PersistsDeskTabSearch;
use App\Livewire\Concerns\SelectsDeskRows;
use App\Livewire\Concerns\SortsDeskList;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ParkedSaleService;
use App\Support\ExcelCsv;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithoutUrlPagination;

new #[Layout('layouts.app'), Title('Orders')] class extends Component
{
    use WithoutUrlPagination;
    use InteractsWithDeskQuery;
    use SortsDeskList;
    use PaginatesDeskLists;
    use PersistsDeskTabSearch;
    use CustomizesDeskListColumns;
    use SelectsDeskRows;

    public string $search = '';

    #[Url(history: false)]
    public string $favorite = 'not_invoiced';

    /** '' | not_invoiced | Invoiced */
    public string $statusFilter = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $customerId = '';

    /** User who created the order (created_by / sales_rep fallback). */
    public string $createdByUserId = '';

    public ?int $selectedId = null;

    public string $permissionNotice = '';

    public int $permissionNoticeTick = 0;

    public bool $compactView = false;

    public bool $showParkedSalesModal = false;

    /** @var array<int, array{id:int,customer_label:?string,line_count:int,total:float,updated_at:?string}> */
    public array $parkedSalesList = [];

    public bool $showRepriceModal = false;

    /** '' = all items, else a category id (e.g. MI Cigarettes). */
    public string $repriceCategoryId = '';

    /** @var list<array<string, mixed>> */
    public array $repriceRows = [];

    /** @var array<int, bool> order id => checked */
    public array $repricePicked = [];

    public ?int $repriceOpenId = null;

    public function mount(): void
    {
        $today = now()->toDateString();
        // New Orders / Credits = full list (no date window by default).
        if (! in_array($this->favorite, ['new', 'credits'], true)) {
            if ($this->dateFrom === '') {
                $this->dateFrom = $this->favorite === 'today' ? now()->subDay()->toDateString() : $today;
            }
            if ($this->dateTo === '') {
                $this->dateTo = $today;
            }
        }
        $this->restoreDeskDates();
        $this->bootDeskListColumns();
        $this->hydrateDeskTabSearchFromStore();
    }

    protected function deskDatesKey(): string
    {
        return 'desk_tab_dates.sales.orders.index.'.(int) auth()->id();
    }

    protected function rememberDeskDates(): void
    {
        $bag = Cache::get($this->deskDatesKey(), []);
        $bag = is_array($bag) ? $bag : [];
        $bag[$this->favorite] = [
            'from' => $this->dateFrom,
            'to' => $this->dateTo,
            'day' => now()->toDateString(),
        ];
        Cache::forever($this->deskDatesKey(), $bag);
    }

    /** Dates picked today for this favorite list survive reloads; a new day starts from the defaults. */
    protected function restoreDeskDates(): void
    {
        $row = (Cache::get($this->deskDatesKey(), []) ?: [])[$this->favorite] ?? null;
        if (! is_array($row) || ($row['day'] ?? '') !== now()->toDateString()) {
            return;
        }
        $this->dateFrom = (string) ($row['from'] ?? '');
        $this->dateTo = (string) ($row['to'] ?? '');
    }

    public function updatedSearch(): void
    {
        $this->rememberDeskTabSearch();
        $this->resetDeskList();
    }

    public function updatedFavorite(): void
    {
        if ($this->favorite === 'invoiced') {
            $this->redirect(route('sales.invoices.index'), navigate: true);

            return;
        }

        $this->restoreDeskTabSearch();
        $this->selectedId = null;
        $today = now()->toDateString();
        if ($this->favorite === 'not_invoiced') {
            $this->statusFilter = '';
            $this->dateFrom = $today;
            $this->dateTo = $today;
        } elseif ($this->favorite === 'today') {
            $this->dateFrom = now()->subDay()->toDateString();
            $this->dateTo = $today;
        } elseif ($this->favorite === 'month') {
            $this->dateFrom = now()->startOfMonth()->toDateString();
            $this->dateTo = $today;
        } elseif ($this->favorite === 'new') {
            // New Orders: all orders that are not invoiced yet (any date).
            $this->statusFilter = '';
            $this->dateFrom = '';
            $this->dateTo = '';
            $this->rememberDeskDates();
            $this->resetDeskList();

            return;
        } elseif ($this->favorite === 'credits') {
            // Credits: credit-memo SOs only (separate from Sales Orders).
            $this->statusFilter = '';
            $this->dateFrom = '';
            $this->dateTo = '';
            $this->rememberDeskDates();
            $this->resetDeskList();

            return;
        } elseif ($this->favorite === 'all') {
            // All open orders still defaults to this month; clear dates manually for full history.
            $this->dateFrom = now()->startOfMonth()->toDateString();
            $this->dateTo = $today;
        }
        $this->restoreDeskDates();
        $this->resetDeskList();
    }

    public function updatedStatusFilter(): void
    {
        if ($this->statusFilter === 'Invoiced') {
            $this->redirect(route('sales.invoices.index'), navigate: true);

            return;
        }

        $this->resetDeskList();
        $this->selectedId = null;
    }

    public function updatedDateFrom(): void
    {
        $this->rememberDeskDates();
        $this->resetDeskList();
    }

    public function updatedDateTo(): void
    {
        $this->rememberDeskDates();
        $this->resetDeskList();
    }

    public function updatedCustomerId(): void
    {
        $this->resetDeskList();
        $this->selectedId = null;
    }

    public function updatedCreatedByUserId(): void
    {
        $this->resetDeskList();
        $this->selectedId = null;
    }

    public function openParkedSalesModal(): void
    {
        $this->parkedSalesList = app(ParkedSaleService::class)
            ->listFor(auth()->user())
            ->map(function ($p) {
                $updated = data_get($p, 'updated_at');

                return [
                    'id' => (int) data_get($p, 'id'),
                    'customer_label' => data_get($p, 'customer_label'),
                    'line_count' => (int) data_get($p, 'line_count'),
                    'total' => (float) data_get($p, 'total'),
                    'is_auto' => (bool) data_get($p, 'is_auto'),
                    'updated_at' => is_object($updated) && method_exists($updated, 'format')
                        ? $updated->format('n/j/Y g:i A')
                        : (is_string($updated) ? $updated : null),
                ];
            })
            ->all();
        $this->showParkedSalesModal = true;
    }

    public function closeParkedSalesModal(): void
    {
        $this->showParkedSalesModal = false;
    }

    public function recallParkedSale(int $id): void
    {
        $this->redirect(route('sales.orders.create', ['parked' => $id]), navigate: true);
    }

    public function discardParkedSale(int $id): void
    {
        app(ParkedSaleService::class)->discard(auth()->user(), $id);
        $this->openParkedSalesModal();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetDeskList();
    }

    public function newSearch(): void
    {
        $this->search = '';
        $this->statusFilter = '';
        $today = now()->toDateString();
        $this->dateFrom = $today;
        $this->dateTo = $today;
        $this->rememberDeskDates();
        $this->customerId = '';
        $this->createdByUserId = '';
        $this->selectedId = null;
        $this->clearQueryCriteria();
        $this->resetDeskList();
    }

    public function openDeskQuery(): void
    {
        $this->showQueryModal = true;
        $this->queryStatus = '';
        $fields = $this->deskQueryFields();
        if ($this->queryField === '' || ! isset($fields[$this->queryField])) {
            $this->queryField = (string) (array_key_first($fields) ?? '');
            if ($this->queryField !== '') {
                $this->syncQueryOperatorForField($this->queryField);
            }
        }
    }

    public function toggleCompactView(): void
    {
        $this->compactView = ! $this->compactView;
    }

    public function refreshList(): void
    {
        $this->resetDeskList();
    }

    public function viewSelected(): mixed
    {
        if (! $this->selectedId) {
            return $this->denyOrderOpen('Select an order first.');
        }

        if (! (auth()->user()?->canAccessFeature('sales.orders', 'view') ?? false)) {
            return $this->denyOrderOpen('Your role cannot view sales orders.');
        }

        $order = SalesOrder::query()
            ->where('company_id', auth()->user()->company_id)
            ->find($this->selectedId);

        if (! $order) {
            return $this->denyOrderOpen('Order not found.');
        }

        return $this->redirect(route('sales.orders.show', $order), navigate: true);
    }

    public function editSelected(): mixed
    {
        if (! $this->selectedId) {
            return $this->denyOrderOpen('Select an order first.');
        }

        $order = SalesOrder::query()
            ->with('invoice')
            ->where('company_id', auth()->user()->company_id)
            ->find($this->selectedId);

        if (! $order) {
            return $this->denyOrderOpen('Order not found.');
        }

        return $this->redirectToOrder($order);
    }

    public function openOrder(int $id): mixed
    {
        $order = SalesOrder::query()
            ->where('company_id', auth()->user()->company_id)
            ->find($id);

        if (! $order) {
            session()->flash('status', 'Order not found.');

            return null;
        }

        $this->selectedId = $id;

        return $this->redirectToOrder($order);
    }

    public function deleteSelected(): void
    {
        if (! auth()->user()?->canAccessFeature('sales.orders', 'delete')) {
            session()->flash('status', 'Your role cannot delete sales orders.');

            return;
        }

        if (! $this->selectedId) {
            session()->flash('status', 'Select an order first.');

            return;
        }

        $order = SalesOrder::query()
            ->with('invoice')
            ->where('company_id', auth()->user()->company_id)
            ->find($this->selectedId);

        if (! $order) {
            session()->flash('status', 'Order not found.');

            return;
        }

        if ($order->status === 'Invoiced' || $order->invoice) {
            session()->flash('status', 'Invoiced orders cannot be deleted.');

            return;
        }

        if (Invoice::query()->where('voided_sales_order_id', $order->id)->exists()) {
            session()->flash('status', 'A voided invoice still points to this order. Unvoid or keep it in VOID — do not delete the order.');

            return;
        }

        $order->loadMissing('lines');
        $itemIds = $order->lines->pluck('item_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $order->lines()->delete();
        $order->delete();

        if ($itemIds !== []) {
            app(\App\Services\InventoryService::class)->syncAllocatedQty($itemIds);
        }

        $this->selectedId = null;
        session()->flash('status', 'Order deleted. Allocated qty released.');
    }

    public function printSelected(): void
    {
        if (! $this->selectedId) {
            session()->flash('status', 'Select an order first.');

            return;
        }

        $order = SalesOrder::query()
            ->where('company_id', auth()->user()->company_id)
            ->find($this->selectedId);

        if (! $order) {
            session()->flash('status', 'Order not found.');

            return;
        }

        $this->dispatch('open-order-invoice-pdf', url: route('sales.orders.print', $order));
    }

    public function printPickListSelected(): void
    {
        if (! $this->selectedId) {
            session()->flash('status', 'Select an order first.');

            return;
        }

        $order = SalesOrder::query()
            ->where('company_id', auth()->user()->company_id)
            ->find($this->selectedId);

        if (! $order) {
            session()->flash('status', 'Order not found.');

            return;
        }

        $this->dispatch('open-order-invoice-pdf', url: route('sales.orders.pick-list', $order).'?v='.time());
    }

    public function with(): array
    {
        $this->hydrateDeskTabSearchFromStore();
        $companyId = auth()->user()->company_id;

        $query = SalesOrder::query()
            ->select([
                'id', 'company_id', 'order_number', 'order_type', 'order_source', 'status',
                'order_date', 'ship_date', 'customer_id', 'total', 'created_by', 'sales_rep_id',
            ])
            ->with([
                'customer:id,customer_id,company_name,contact,telephone,address,portal_email',
                'invoice:id,sales_order_id,invoice_number,status',
                'createdBy:id,name',
            ])
            ->where('company_id', $companyId)
            ->whereNotIn('status', ['Cancelled', 'Void', 'Closed'])
            // Voided invoices are invoice-only — keep their SO out of Sales Orders.
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('invoices')
                    ->whereColumn('invoices.voided_sales_order_id', 'sales_orders.id')
                    ->whereRaw("UPPER(COALESCE(invoices.status, '')) = 'VOID'");
            });

        // Credits side = credit docs only. Every other Sales Orders side hides them.
        if ($this->favorite === 'credits') {
            $query->where(function ($q) {
                $q->where('order_type', 'Credit Memo')
                    ->orWhere('status', 'Credit');
            });
        } else {
            $query->where('order_type', '!=', 'Credit Memo')
                ->where('status', '!=', 'Credit');
        }

        // Today & Yesterday also lists processed orders (paid / not paid invoices).
        // Numeric order/invoice search also includes Invoiced rows (default list hides them).
        // Credits list keeps status=Credit rows (they are not invoices).
        $searchRaw = trim($this->search);
        $searchingDocNumber = $searchRaw !== '' && preg_match('/^[0-9]{3,}$/', $searchRaw);
        $includeInvoiced = ($this->favorite === 'today' && $this->statusFilter !== 'not_invoiced')
            || $searchingDocNumber
            || $this->favorite === 'credits';
        if (! $includeInvoiced) {
            $query->where('status', '!=', 'Invoiced')
                ->whereNotExists(function ($q) {
                    $q->selectRaw('1')
                        ->from('invoices')
                        ->whereColumn('invoices.sales_order_id', 'sales_orders.id')
                        ->whereRaw("UPPER(COALESCE(invoices.status, '')) NOT IN ('VOID', 'CANCELLED', 'CANCELED')");
                });
        }

        $query
            ->when($searchRaw !== '', function ($q) use ($searchRaw) {
                $raw = $searchRaw;
                $q->where(function ($inner) use ($raw) {
                    if (preg_match('/^[0-9]{3,}$/', $raw)) {
                        $prefix = $raw.'%';
                        $inner->where('order_number', 'like', $prefix)
                            ->orWhere('order_number', 'like', '%-'.$raw)
                            ->orWhereHas('invoice', function ($inv) use ($raw) {
                                \App\Support\DesktopDocumentNumber::constrainSearch($inv, 'invoice_number', $raw);
                            });

                        return;
                    }
                    $term = '%'.$raw.'%';
                    $inner->where('order_number', 'like', $term)
                        ->orWhereHas('invoice', function ($inv) use ($raw) {
                            \App\Support\DesktopDocumentNumber::constrainSearch($inv, 'invoice_number', $raw);
                        })
                        ->orWhereHas('customer', fn ($c) => $c->where('customer_id', 'like', $term)
                            ->orWhere('company_name', 'like', $term)
                            ->orWhere('contact', 'like', $term)
                            ->orWhere('telephone', 'like', $term));
                });
            });
        // "New Orders" favorite = all non-invoiced (base query already excludes invoices).
        // Doc-number search ignores the date window so older Invoiced/Received refs are findable.
        if (! $searchingDocNumber) {
            $this->constrainDeskDateColumn($query, 'order_date', $this->dateFrom, $this->dateTo);
        }
        $query
            ->when($this->customerId !== '' && ctype_digit((string) $this->customerId), fn ($q) => $q->where('customer_id', (int) $this->customerId))
            ->when($this->createdByUserId !== '' && ctype_digit((string) $this->createdByUserId), function ($q) {
                $uid = (int) $this->createdByUserId;
                $q->where(function ($inner) use ($uid) {
                    $inner->where('created_by', $uid)
                        ->orWhere(function ($o) use ($uid) {
                            $o->whereNull('created_by')->where('sales_rep_id', $uid);
                        });
                });
            })
            ->when($this->queryCriteria !== [], fn ($q) => $this->applyQueryCriteria($q));
        $this->applyDeskSort($query, 'order_date', 'desc');

        $listTitle = match ($this->favorite) {
            'new' => 'Orders List (Not Invoiced)',
            'not_invoiced' => 'Orders List (Not Invoiced)',
            'credits' => 'Credits List',
            'invoiced' => 'Invoice List',
            'month' => 'Orders List (This Month)',
            'today' => 'Orders List (Today & Yesterday)',
            default => 'Orders List',
        };

        if ($this->statusFilter === 'not_invoiced') {
            $listTitle = 'Orders List (Not Invoiced)';
        } elseif ($this->statusFilter === 'Invoiced') {
            $listTitle = 'Orders List (Invoiced)';
        }

        if ($this->queryCriteria !== []) {
            $listTitle = $this->queryLoadedName !== ''
                ? 'Query: '.$this->queryLoadedName
                : 'Query Results ('.count($this->queryCriteria).' criteria)';
        }

        $scroll = $this->scrollDeskList($query);

        return [
            'orders' => $scroll['rows'],
            'listHasMore' => $scroll['hasMore'],
            'listShown' => $scroll['shown'],
            'favorites' => [
                'not_invoiced' => 'Not Invoiced',
                'all' => 'All Open Orders',
                'new' => 'New Orders',
                'credits' => 'Credits',
                'invoiced' => 'Invoices',
                'month' => 'This Month',
                'today' => 'Today & Yesterday',
            ],
            'listTitle' => $listTitle,
            'queryFields' => $this->deskQueryFieldOptions(),
            'queryFieldTypes' => $this->deskQueryFieldTypes(),
            'queryOperators' => $this->deskQueryOperatorOptions(),
            'savedDeskQueries' => $this->loadSavedDeskQueries(),
            'deskQueryTitle' => 'Sales Order Query',
            'filterCustomers' => Cache::remember('orders.filter_customers.v2.'.$companyId, 180, fn () => Customer::query()
                ->where('company_id', $companyId)
                ->where('is_inactive', false)
                ->orderBy('company_name')
                ->limit(500)
                ->get(['id', 'customer_id', 'company_name'])
                ->map(fn ($c) => [
                    'id' => (int) data_get($c, 'id'),
                    'customer_id' => (string) data_get($c, 'customer_id'),
                    'company_name' => (string) data_get($c, 'company_name'),
                ])
                ->values()
                ->all()),
            'filterUsers' => Cache::remember('orders.filter_users.v1.'.$companyId, 180, fn () => User::assignableSalesRepsQuery($companyId)
                ->get(['id', 'name'])
                ->map(fn ($u) => [
                    'id' => (int) $u->id,
                    'name' => (string) $u->name,
                ])
                ->values()
                ->all()),
            'selectedOrder' => $this->selectedId
                ? SalesOrder::query()->where('company_id', $companyId)->find($this->selectedId)
                : null,
            'parkedCount' => Cache::remember(
                'parked.count.'.(int) auth()->id(),
                20,
                fn () => \App\Models\ParkedSale::query()
                    ->where('company_id', $companyId)
                    ->where('user_id', auth()->id())
                    ->count()
            ),
        ] + $this->deskListColumnViewData(1);
    }

    /** @return array<string, array{label: string, column: string, has?: string}> */
    protected function deskQueryFields(): array
    {
        return [
            'order_number' => ['label' => 'Order Number', 'column' => 'order_number'],
            'status' => ['label' => 'Status', 'column' => 'status'],
            'order_type' => ['label' => 'Order Type', 'column' => 'order_type'],
            'order_source' => ['label' => 'Source', 'column' => 'order_source'],
            'priority' => ['label' => 'Priority', 'column' => 'priority'],
            'order_date' => ['label' => 'Order Date', 'column' => 'order_date', 'type' => 'date'],
            'required_date' => ['label' => 'Required Date', 'column' => 'required_date', 'type' => 'date'],
            'customer_po_no' => ['label' => 'Customer PO #', 'column' => 'customer_po_no'],
            'reference_no' => ['label' => 'Reference #', 'column' => 'reference_no'],
            'bill_to_name' => ['label' => 'Bill-to Name', 'column' => 'bill_to_name'],
            'ship_to_name' => ['label' => 'Ship-to Name', 'column' => 'ship_to_name'],
            'total' => ['label' => 'Order Total', 'column' => 'total', 'type' => 'number'],
            'customer_code' => ['label' => 'Customer ID', 'has' => 'customer', 'column' => 'customer_id'],
            'customer_name' => ['label' => 'Customer Name', 'has' => 'customer', 'column' => 'company_name'],
            'customer_contact' => ['label' => 'Customer Contact', 'has' => 'customer', 'column' => 'contact'],
            'customer_phone' => ['label' => 'Customer Phone', 'has' => 'customer', 'column' => 'telephone'],
            'invoice_number' => ['label' => 'Invoice Number', 'has' => 'invoice', 'column' => 'invoice_number'],
            'item_code' => ['label' => 'Item Code', 'has' => 'lines', 'column' => 'item_code'],
            'item_description' => ['label' => 'Item Description', 'has' => 'lines', 'column' => 'description'],
            'ship_date' => ['label' => 'Ship Date', 'column' => 'ship_date', 'type' => 'date'],
            'created_by_name' => ['label' => 'User Name', 'has' => 'createdBy', 'column' => 'name'],
            'customer_city' => ['label' => 'Customer City', 'has' => 'customer', 'column' => 'city'],
            'customer_state' => ['label' => 'Customer State', 'has' => 'customer', 'column' => 'state'],
        ];
    }

    protected function deskListColumnCatalog(): array
    {
        return [
            'order_number' => ['label' => 'Order #', 'type' => 'text'],
            'invoice_number' => ['label' => 'Invoice #', 'type' => 'text'],
            'order_type' => ['label' => 'Type', 'type' => 'text'],
            'order_source' => ['label' => 'Source', 'type' => 'text'],
            'created_by' => ['label' => 'Created By', 'type' => 'text'],
            'order_date' => ['label' => 'Order Date', 'type' => 'date'],
            'ship_date' => ['label' => 'Ship Date', 'type' => 'date'],
            'status' => ['label' => 'Status', 'type' => 'text'],
            'customer_code' => ['label' => 'Customer ID', 'type' => 'text'],
            'customer_contact' => ['label' => 'Name', 'type' => 'text'],
            'customer_company' => ['label' => 'Company', 'type' => 'text'],
            'customer_address' => ['label' => 'Address', 'type' => 'text'],
            'customer_phone' => ['label' => 'Telephone', 'type' => 'text'],
            'total' => ['label' => 'Total', 'type' => 'money'],
            'invoice_action' => ['label' => 'Invoice', 'type' => 'action'],
        ];
    }

    protected function defaultVisibleColumns(): array
    {
        return ['order_number', 'invoice_number', 'order_type', 'order_source', 'created_by', 'order_date', 'ship_date', 'status', 'customer_code', 'customer_contact', 'customer_company', 'customer_address', 'customer_phone', 'total', 'invoice_action'];
    }

    protected function visibleColumnsSessionKey(): string
    {
        return 'orders_list_columns_'.(int) auth()->id().'_'.(int) auth()->user()->company_id;
    }

    protected function denyOrderOpen(string $message): null
    {
        $this->permissionNotice = $message;
        $this->permissionNoticeTick++;
        $this->js(
            'window.showPermissionToast && window.showPermissionToast('.json_encode($message).');'
            .'window.playPosAlert && window.playPosAlert("warning")'
        );

        return null;
    }

    protected function redirectToOrder(SalesOrder $order): mixed
    {
        $user = auth()->user();
        if (! $order->canBeEditedBy($user)) {
            return $this->denyOrderOpen('Only the user who created this order can edit it.');
        }

        $held = $order->editLockHolder();
        if ($held && (int) $held['user_id'] !== (int) $user->id && ! $user->isAdmin()) {
            return $this->denyOrderOpen(($held['name'] ?? 'Another user').' has this order open.');
        }

        return $this->redirect(route('sales.orders.edit', $order), navigate: true);
    }

    protected function deskSortMap(): array
    {
        return [
            'order_number' => 'order_number',
            'invoice_number' => ['relation' => 'invoice', 'column' => 'invoice_number'],
            'order_type' => 'order_type',
            'order_source' => 'order_source',
            'order_date' => 'order_date',
            'ship_date' => 'ship_date',
            'status' => 'status',
            'customer_code' => ['relation' => 'customer', 'column' => 'customer_id'],
            'customer_contact' => ['relation' => 'customer', 'column' => 'contact'],
            'customer_company' => ['relation' => 'customer', 'column' => 'company_name'],
            'customer_address' => ['relation' => 'customer', 'column' => 'address'],
            'customer_phone' => ['relation' => 'customer', 'column' => 'telephone'],
            'total' => 'total',
        ];
    }

    protected function deskQuerySessionKey(): string
    {
        return 'sales_orders_query_'.(int) auth()->id().'_'.(int) auth()->user()->company_id;
    }

    public function invoiceOrder(int $id): void
    {
        $repriced = [];
        try {
            DB::transaction(function () use ($id, &$repriced) {
                $order = SalesOrder::query()->with(['lines', 'customer', 'invoice'])->lockForUpdate()->findOrFail($id);
                abort_unless((int) $order->company_id === (int) auth()->user()->company_id, 403);
                // Credits are not sales — never push them to Invoices.
                if ($order->order_type === 'Credit Memo' || strcasecmp((string) $order->status, 'Credit') === 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'order' => 'Credits cannot be invoiced. Use Credit Memos to apply customer credit.',
                    ]);
                }
                $existingInvoice = $order->relationLoaded('invoice')
                    ? $order->getRelation('invoice')
                    : $order->invoice()->first();
                if ($order->status === 'Invoiced' || $existingInvoice instanceof Invoice) {
                    return;
                }

                $repriced = app(\App\Services\OpenOrderRepriceService::class)->refreshForInvoice($order);

                $lineDiscount = (float) $order->lines->sum('discount');
                $invoice = Invoice::query()->create([
                    'company_id' => (int) $order->company_id,
                    'invoice_number' => Invoice::nextNumber((int) $order->company_id),
                    'invoice_date' => now()->toDateString(),
                    'sales_order_id' => (int) $order->getKey(),
                    'customer_id' => $order->customer_id ? (int) $order->customer_id : null,
                    'status' => 'NOT PAID',
                    'subtotal' => $order->subtotal,
                    'total_discount' => $lineDiscount,
                    'trade_discount' => $order->trade_discount,
                    'freight' => $order->freight,
                    'miscellaneous' => $order->miscellaneous,
                    'tax' => $order->tax,
                    'invoice_total' => $order->total,
                    'driver' => null,
                ]);

                app(InventoryService::class)->applyInvoiceStock($order, $invoice);

                $order->update(['status' => 'Invoiced']);

                $customer = $order->customer()->first();
                if ($customer instanceof Customer) {
                    $updates = [
                        'last_order_on' => $order->order_date ?? now()->toDateString(),
                        'number_of_orders' => (int) $customer->number_of_orders + 1,
                        'total_sales' => (float) $customer->total_sales + (float) $order->total,
                        'balance' => (float) $customer->balance + (float) $order->total,
                    ];
                    if (blank($customer->customer_since)) {
                        $updates['customer_since'] = $order->order_date ?? now()->toDateString();
                    }
                    $customer->update($updates);
                }
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            session()->flash('status', collect($e->errors())->flatten()->first() ?: 'Unable to invoice order.');

            return;
        } catch (\Throwable $e) {
            report($e);
            session()->flash('status', 'Unable to invoice order. '.$e->getMessage());

            return;
        }

        session()->flash('status', trim('Invoice created. Stock quantities updated. '
            .\App\Services\OpenOrderRepriceService::changesMessage($repriced)));
    }

    public function createNewOrder(): mixed
    {
        return $this->redirect(route('sales.orders.create'), navigate: true);
    }

    public function invoiceSelected(): void
    {
        if (! $this->selectedId) {
            session()->flash('status', 'Select an order first.');

            return;
        }

        $this->invoiceOrder($this->selectedId);
    }

    public function exportOrders(): mixed
    {
        if (! $this->selectedId) {
            session()->flash('status', 'Select an order first.');

            return null;
        }

        $order = SalesOrder::query()
            ->with('lines')
            ->where('company_id', auth()->user()->company_id)
            ->find($this->selectedId);

        if (! $order) {
            session()->flash('status', 'Order not found.');

            return null;
        }

        $export = [];
        foreach ($order->lines as $line) {
            $qty = (float) $line->qty_ordered;
            $price = (float) $line->price;
            $disc = (float) ($line->discount ?? ($qty * (float) $line->unit_discount));
            $export[] = [
                $line->item_code,
                $line->description,
                $line->uom,
                $qty,
                $price,
                $disc,
                round(($qty * $price) - $disc, 2),
            ];
        }

        $filename = 'order-'.preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $order->order_number).'-lines.csv';

        return ExcelCsv::download($filename, ['Item Code', 'Description', 'UOM', 'Qty Ordered', 'Price', 'Discount', 'Line Total'], $export);
    }

    public function openRepriceModal(): void
    {
        if (! auth()->user()?->canAccessFeature('sales.orders', 'edit')) {
            session()->flash('status', 'Your role cannot edit sales orders.');

            return;
        }
        $this->showRepriceModal = true;
        $this->repriceOpenId = null;
        $this->loadRepricePreview();
    }

    public function updatedRepriceCategoryId(): void
    {
        $this->repriceOpenId = null;
        $this->loadRepricePreview();
    }

    /** @return list<int> */
    protected function repriceItemIds(): array
    {
        if ($this->repriceCategoryId === '') {
            return [];
        }
        $ids = \App\Models\Item::query()
            ->where('company_id', auth()->user()->company_id)
            ->where('category_id', (int) $this->repriceCategoryId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $ids === [] ? [0] : $ids;
    }

    protected function loadRepricePreview(): void
    {
        $this->repriceRows = app(\App\Services\OpenOrderRepriceService::class)
            ->preview((int) auth()->user()->company_id, $this->repriceItemIds());
        $this->repricePicked = [];
        foreach ($this->repriceRows as $row) {
            $this->repricePicked[(int) $row['id']] = $row['locked_by'] === null;
        }
    }

    public function toggleRepriceDetails(int $orderId): void
    {
        $this->repriceOpenId = $this->repriceOpenId === $orderId ? null : $orderId;
    }

    public function setRepriceAll(bool $on): void
    {
        foreach ($this->repriceRows as $row) {
            $this->repricePicked[(int) $row['id']] = $on && $row['locked_by'] === null;
        }
    }

    public function applyReprice(): void
    {
        if (! auth()->user()?->canAccessFeature('sales.orders', 'edit')) {
            session()->flash('status', 'Your role cannot edit sales orders.');

            return;
        }
        $ids = collect($this->repricePicked)->filter()->keys()->map(fn ($id) => (int) $id)->values()->all();
        if ($ids === []) {
            session()->flash('status', 'Tick at least one order to update.');

            return;
        }

        $result = app(\App\Services\OpenOrderRepriceService::class)
            ->apply((int) auth()->user()->company_id, $ids, $this->repriceItemIds());

        $msg = 'Updated '.$result['orders'].' order'.($result['orders'] === 1 ? '' : 's')
            .' ('.$result['lines'].' line'.($result['lines'] === 1 ? '' : 's').') to the current prices.';
        if ($result['skipped'] !== []) {
            $msg .= ' Skipped (someone has it open): '.implode(', ', $result['skipped']).'.';
        }
        session()->flash('status', $msg);
        $this->closeRepriceModal();
    }

    public function closeRepriceModal(): void
    {
        $this->showRepriceModal = false;
        $this->repriceRows = [];
        $this->repricePicked = [];
        $this->repriceOpenId = null;
    }

    public function closeDesk(): mixed
    {
        return $this->redirect(route('home'), navigate: true);
    }
}; ?>

<div class="desk-page">
    <x-favorite-list :favorites="$favorites" :active="$favorite" />

    <div class="desk-main desk-main-rail-layout">
        <x-action-bar title="Action">
            <x-slot:menu>
                <x-action-item label="Add New Order" kbd="Ctrl+N" wire:click="createNewOrder" />
                <x-action-item label="View Selected Order" kbd="Ctrl+O" sep wire:click="viewSelected" />
                <x-action-item label="Edit Selected Order" kbd="Ctrl+E" sep wire:click="editSelected" />
                @if ($favorite !== 'credits')
                    <x-action-item label="Create/Edit Invoice & Payment" kbd="Ctrl+I" sep wire:click="invoiceSelected" />
                @endif
                <x-action-item label="Delete Selected Order" sep wire:click="deleteSelected" />
                <x-action-item label="Export Orders" sep wire:click="exportOrders" />
                @if ($favorite !== 'credits')
                    <x-action-item label="Update Not-Invoiced Orders to New Prices" sep wire:click="openRepriceModal" />
                @endif
                <x-action-item label="Print" kbd="Ctrl+P" sep wire:click="printSelected" />
                <x-action-item label="Close" kbd="Ctrl+Q" sep wire:click="closeDesk" />
            </x-slot:menu>
        </x-action-bar>

        <div class="desk-main-split">
            <div class="desk-main-body">
                @if (filled($permissionNotice))
                    <div
                        class="desk-flash"
                        role="status"
                        data-flash-repeat="1"
                        wire:key="perm-notice-{{ $permissionNoticeTick }}"
                    >{{ $permissionNotice }}</div>
                @endif
                @if (session('status') && trim((string) session('status')) !== trim((string) $permissionNotice))
                    <div class="desk-flash" role="status">{{ session('status') }}</div>
                @endif

                <div class="desk-toolbar orders-toolbar" wire:ignore>
                    <label class="desk-toolbar-label" for="orders-search">Search Orders:</label>
                    <input
                        id="orders-search" data-pos-search
                        type="search"
                        wire:model.live.debounce.400ms="search"
                        placeholder="Order #, invoice #, customer…"
                        class="desk-search orders-search-input"
                        aria-label="Search Orders"
                    />
                    <button type="button" wire:click="openDeskQuery" class="desk-btn items-query-btn" title="Query by field">Query</button>
                    @if ($queryCriteria !== [])
                        <button type="button" wire:click="clearQueryCriteria" class="desk-btn desk-btn-sm" title="Clear query">Clear Query</button>
                    @endif

                    <div class="orders-toolbar-right">
                        <label class="desk-toolbar-label" for="orders-date-from">From</label>
                        <input id="orders-date-from" type="date" wire:model.live="dateFrom" class="desk-input" aria-label="Order date from" />
                        <label class="desk-toolbar-label" for="orders-date-to">To</label>
                        <input id="orders-date-to" type="date" wire:model.live="dateTo" class="desk-input" aria-label="Order date to" />
                        <select wire:model.live="customerId" class="desk-select orders-party-select" aria-label="Customer">
                            <option value="">All customers</option>
                            @foreach ($filterCustomers as $cust)
                                @php
                                    $filterCustId = is_array($cust) ? ($cust['id'] ?? '') : (is_object($cust) ? ($cust->id ?? '') : '');
                                    $filterCustCode = is_array($cust) ? ($cust['customer_id'] ?? '') : (is_object($cust) ? ($cust->customer_id ?? '') : '');
                                    $filterCustName = is_array($cust) ? ($cust['company_name'] ?? '') : (is_object($cust) ? ($cust->company_name ?? '') : '');
                                @endphp
                                @if ($filterCustId !== '')
                                    <option value="{{ $filterCustId }}">{{ $filterCustCode }} — {{ $filterCustName }}</option>
                                @endif
                            @endforeach
                        </select>
                        <select wire:model.live="createdByUserId" class="desk-select orders-party-select" aria-label="Created by user" title="User who created the order">
                            <option value="">All users</option>
                            @foreach ($filterUsers as $user)
                                @php
                                    $filterUserId = is_array($user) ? ($user['id'] ?? '') : (is_object($user) ? ($user->id ?? '') : '');
                                    $filterUserName = is_array($user) ? ($user['name'] ?? '') : (is_object($user) ? ($user->name ?? '') : '');
                                @endphp
                                @if ($filterUserId !== '')
                                    <option value="{{ $filterUserId }}">{{ $filterUserName }}</option>
                                @endif
                            @endforeach
                        </select>
                        <select
                            id="orders-status-filter"
                            wire:model.live="statusFilter"
                            class="desk-select orders-status-select"
                            aria-label="Invoiced filter"
                            title="Invoiced / Not Invoiced"
                        >
                            <option value="">All</option>
                            <option value="not_invoiced">Not Invoiced</option>
                            <option value="Invoiced">Invoiced</option>
                        </select>
                    </div>
                </div>

                <div class="desk-titlebar">
                    <h2 class="desk-title">{{ $listTitle }}</h2>
                    <span class="desk-title-meta">{{ number_format($listShown) }}{{ $listHasMore ? '+' : '' }} records</span>
                </div>

                <x-desk-scroll-grid :has-more="$listHasMore" class="desk-grid-responsive {{ $compactView ? 'is-compact' : '' }}">
                    <table class="desk-table desk-table-fit desk-list-table desk-table-resizable" data-col-resize="orders-list" data-excel-grid data-excel-copy-all>
                        <colgroup></colgroup>
                        <thead>
                            <tr>
                                <th class="text-center" data-excel-skip></th>
                                @foreach ($visibleColumnKeys as $colKey)
                                    @php $col = $listColumnCatalog[$colKey]; @endphp
                                    <x-desk-sort-th
                                        :field="$colKey"
                                        :label="$col['label']"
                                        resize
                                        :align="($col['type'] ?? '') === 'money' ? 'money' : 'left'"
                                    />
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($orders as $order)
                                @continue(! $order instanceof \App\Models\SalesOrder)
                                @php $orderId = (int) $order->getKey(); @endphp
                                <tr
                                    wire:key="so-row-{{ $orderId }}"
                                    x-on:click="$wire.selectRow({{ $orderId }})"
                                    wire:dblclick="openOrder({{ $orderId }})"
                                    class="cursor-pointer"
                                    :class="{ 'is-selected': Number($wire.selectedId) === {{ $orderId }} }"
                                >
                                    <td class="text-center" data-excel-skip x-on:click.stop="$wire.selectRow({{ $orderId }})">
                                        <input
                                            type="radio"
                                            name="order_select"
                                            value="{{ $orderId }}"
                                            :checked="Number($wire.selectedId) === {{ $orderId }}"
                                            aria-label="Select order {{ $order->order_number }}"
                                        />
                                    </td>
                                    @foreach ($visibleColumnKeys as $colKey)
                                        @include('livewire.pages.sales.orders.partials.list-cell', ['order' => $order, 'colKey' => $colKey])
                                    @endforeach
                                </tr>
                            @empty
                                <tr class="is-empty">
                                    <td colspan="{{ $columnColspan }}">No orders found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div class="desk-list-cards" aria-label="Orders">
                        @forelse ($orders as $order)
                            @continue(! $order instanceof \App\Models\SalesOrder)
                            @php
                                $orderId = (int) $order->getKey();
                                $src = (string) ($order->order_source ?? 'pos');
                                $oc = ($order->relationLoaded('customer') && $order->getRelation('customer') instanceof \App\Models\Customer)
                                    ? $order->getRelation('customer')
                                    : null;
                                $cardInvoice = ($order->relationLoaded('invoice') && $order->getRelation('invoice') instanceof \App\Models\Invoice)
                                    ? $order->getRelation('invoice')
                                    : null;
                            @endphp
                            <article
                                wire:key="so-card-{{ $orderId }}"
                                class="desk-list-card"
                                :class="{ 'is-selected': Number($wire.selectedId) === {{ $orderId }} }"
                                x-on:click="$wire.selectRow({{ $orderId }})"
                                wire:dblclick="openOrder({{ $orderId }})"
                            >
                                <div class="desk-list-card__top">
                                    @if ($order->canBeEditedBy(auth()->user()))
                                        <a href="{{ route('sales.orders.edit', $orderId) }}" wire:navigate wire:click.stop class="desk-list-card__id">{{ $order->order_number }}</a>
                                    @else
                                        <button type="button" class="desk-list-card__id desk-link-btn" wire:click.stop="openOrder({{ $orderId }})">{{ $order->order_number }}</button>
                                    @endif
                                    <span @class([
                                        'desk-pill',
                                        'desk-pill-new' => $order->status === 'New',
                                        'desk-pill-invoiced' => $order->status === 'Invoiced',
                                        'desk-pill-muted' => ! in_array($order->status, ['New', 'Invoiced'], true),
                                    ])>{{ $order->status }}</span>
                                    @if ($cardInvoice && filled($cardInvoice->status))
                                        <span @class(['desk-pill', 'desk-pill-invoiced' => $cardInvoice->status === 'PAID', 'desk-pill-new' => $cardInvoice->status !== 'PAID'])>{{ $cardInvoice->status }}</span>
                                    @endif
                                </div>
                                <div class="desk-list-card__meta">
                                    <span @class([
                                        'desk-pill',
                                        'desk-pill-muted' => $src === 'pos',
                                        'desk-pill-new' => $src === 'sales',
                                        'desk-pill-invoiced' => $src === 'customer',
                                    ]) @if ($src === \App\Models\SalesOrder::SOURCE_ECOMMERCE) style="{{ \App\Models\SalesOrder::ECOMMERCE_PILL_STYLE }}" @endif>{{ $order->sourceLabel() }}</span>
                                    <span>{{ $order->order_type }}</span>
                                    <span>{{ optional($order->order_date)?->format('n/j/Y') }}</span>
                                </div>
                                <div class="desk-list-card__name">{{ $oc?->company_name ?: $oc?->contact ?: '—' }}</div>
                                <div class="desk-list-card__sub">
                                    {{ $oc?->customer_id }}{{ $oc?->telephone ? ' · '.$oc->telephone : '' }}
                                    @if ($order->isCustomerPlaced())
                                        @php
                                            $creatorName = $oc?->company_name ?: $oc?->contact;
                                        @endphp
                                        @if ($creatorName)
                                            · By: {{ $creatorName }}
                                            @if ($oc?->portal_email)
                                                ({{ $oc->portal_email }})
                                            @endif
                                        @endif
                                    @elseif ($order->createdBy?->name)
                                        · By: {{ $order->createdBy->name }}
                                    @endif
                                </div>
                                <div class="desk-list-card__foot">
                                    <strong class="tabular-nums">${{ number_format($order->total, 2) }}</strong>
                                    @if ($cardInvoice)
                                        <a href="{{ route('sales.invoices.pdf', $cardInvoice->getKey()) }}" target="_blank" rel="noopener" wire:click.stop>Inv {{ $cardInvoice->invoice_number }}</a>
                                    @endif
                                    @if ($order->status !== 'Invoiced' && $order->order_type !== 'Credit Memo' && strcasecmp((string) $order->status, 'Credit') !== 0)
                                        <button type="button" wire:click.stop="invoiceOrder({{ $orderId }})" class="desk-btn desk-btn-sm">Invoice</button>
                                    @endif
                                </div>
                            </article>
                        @empty
                            <div class="desk-list-card is-empty">No orders found.</div>
                        @endforelse
                    </div>
                </x-desk-scroll-grid>

                <x-record-count :count="$listShown" class="is-inline" note="">
                    <button type="button" wire:click="openParkedSalesModal" class="desk-btn">
                        Parked Sales{{ $parkedCount ? ' ('.$parkedCount.')' : '' }}
                    </button>
                    <a href="{{ route('sales.orders.create') }}" wire:navigate class="desk-btn desk-btn-primary">New Sales Order</a>
                    <x-desk-load-more :has-more="$listHasMore" />
                </x-record-count>
            </div>

            {{-- Right icon rail: grid, view, edit, delete, print, refresh, + --}}
            <aside class="desk-rail" aria-label="Order actions">
                <x-desk-fields-rail-btn />
                <button type="button" wire:click="toggleCompactView" class="desk-rail-btn" title="{{ $compactView ? 'Normal view' : 'Compact view' }}" aria-label="Toggle list view">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                        <rect x="2" y="2" width="5" height="5" rx="0.5"/>
                        <rect x="9" y="2" width="5" height="5" rx="0.5"/>
                        <rect x="2" y="9" width="5" height="5" rx="0.5"/>
                        <rect x="9" y="9" width="5" height="5" rx="0.5"/>
                    </svg>
                </button>
                <button type="button" wire:click="openDeskQuery" class="desk-rail-btn" title="Query orders by field" aria-label="Query orders">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.45" aria-hidden="true">
                        <circle cx="7" cy="7" r="4.5"/>
                        <path d="M10.5 10.5L14 14"/>
                        <path d="M5.2 7h3.6M7 5.2v3.6" stroke-width="1.3"/>
                    </svg>
                </button>
                <button type="button" wire:click="viewSelected" class="desk-rail-btn" title="View order (read only)" aria-label="View order" :disabled="! $wire.selectedId">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                        <path d="M1.5 8s2.5-4.5 6.5-4.5S14.5 8 14.5 8s-2.5 4.5-6.5 4.5S1.5 8 1.5 8z"/>
                        <circle cx="8" cy="8" r="2"/>
                    </svg>
                </button>
                <button type="button" wire:click="editSelected" class="desk-rail-btn" title="Edit order" aria-label="Edit order" :disabled="! $wire.selectedId">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path d="M11.5 2.5l2 2L6 12H4v-2l7.5-7.5z"/>
                    </svg>
                </button>
                <button
                    type="button"
                    wire:click="deleteSelected"
                    wire:confirm="Delete the selected order? This cannot be undone."
                    class="desk-rail-btn desk-rail-btn-danger"
                    title="Delete selected"
                    aria-label="Delete selected"
                    :disabled="! $wire.selectedId"
                >
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <rect x="3.5" y="3.5" width="9" height="9" rx="1"/>
                        <path d="M5.5 5.5l5 5M10.5 5.5l-5 5" stroke-width="1.6"/>
                    </svg>
                </button>
                <button type="button" wire:click="printSelected" class="desk-rail-btn" title="Print invoice / order" aria-label="Print selected" :disabled="! $wire.selectedId">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                        <path d="M4 6V3h8v3M4 12h8v-3H4v3z"/>
                        <rect x="3" y="6" width="10" height="4" rx="0.5"/>
                    </svg>
                </button>
                <button type="button" wire:click="printPickListSelected" class="desk-rail-btn" title="Print pick list" aria-label="Print pick list" :disabled="! $wire.selectedId">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                        <rect x="3" y="2" width="10" height="12" rx="1"/>
                        <path d="M5.5 5h5M5.5 7.5h5M5.5 10h3"/>
                    </svg>
                </button>
                <button type="button" wire:click="refreshList" class="desk-rail-btn" title="Refresh" aria-label="Refresh list">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path d="M13 8a5 5 0 11-1.2-3.3"/>
                        <path d="M13 3v3h-3"/>
                    </svg>
                </button>
                <a href="{{ route('sales.orders.create') }}" wire:navigate class="desk-rail-btn desk-rail-btn-primary" title="New Sales Order" aria-label="New Sales Order">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M8 3v10M3 8h10"/>
                    </svg>
                </a>
            </aside>
        </div>
    </div>
    @if ($showParkedSalesModal)
        <div
            class="desk-modal-backdrop desk-modal-top"
            wire:click.self="closeParkedSalesModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="parked-sales-list-title"
        >
            <div class="desk-modal" style="max-width:32rem;" wire:keydown.escape.window="closeParkedSalesModal">
                <div class="desk-modal-head">
                    <span id="parked-sales-list-title">Parked sales</span>
                    <button type="button" wire:click="closeParkedSalesModal" class="desk-modal-close" aria-label="Close">×</button>
                </div>
                <div class="desk-modal-body" style="padding:0; max-height:22rem; overflow:auto;">
                    @forelse ($parkedSalesList as $parked)
                        <div class="so-parked-row">
                            <button
                                type="button"
                                wire:click="recallParkedSale({{ $parked['id'] }})"
                                class="so-parked-main"
                            >
                                <div style="font-weight:700;">
                                    {{ $parked['customer_label'] ?: 'Customer' }}
                                    @if (! empty($parked['is_auto']))
                                        <span style="font-size:.7rem; font-weight:600; color:#1d4ed8; background:#dbeafe; border-radius:4px; padding:1px 6px; margin-left:4px;">Auto-saved</span>
                                    @endif
                                </div>
                                <div style="font-size:.8rem; color:#64748b;">{{ $parked['line_count'] }} item(s) · ${{ number_format($parked['total'], 2) }}@if($parked['updated_at']) · {{ $parked['updated_at'] }}@endif</div>
                            </button>
                            <button
                                type="button"
                                wire:click="discardParkedSale({{ $parked['id'] }})"
                                wire:confirm="Remove this parked sale?"
                                class="so-parked-remove"
                                title="Remove parked sale"
                                aria-label="Remove parked sale"
                            >&times;</button>
                        </div>
                    @empty
                        <p style="padding:1rem; color:#64748b; margin:0;">No parked sales.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
    @if ($showRepriceModal)
        @php
            $repriceCats = \App\Models\Category::query()
                ->where('company_id', auth()->user()->company_id)
                ->orderBy('name')
                ->get(['id', 'name']);
            $repricePickedCount = collect($repricePicked)->filter()->count();
        @endphp
        <div class="desk-modal-backdrop desk-modal-top" wire:click.self="closeRepriceModal" role="dialog" aria-modal="true" aria-labelledby="reprice-title">
            <div class="desk-modal" style="max-width:52rem;" wire:keydown.escape.window="closeRepriceModal">
                <div class="desk-modal-head">
                    <span id="reprice-title">Update not-invoiced orders to new prices</span>
                    <button type="button" wire:click="closeRepriceModal" class="desk-modal-close" aria-label="Close">×</button>
                </div>
                <div class="desk-modal-body" style="display:flex;flex-direction:column;gap:.6rem">
                    <p style="margin:0;color:#475569;font-size:.85rem">
                        Lines get the same price a new order would get today (customer memorized price, then price level, then list price).
                        Invoiced orders, credits and returns are not changed.
                    </p>
                    <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                        <label for="reprice-cat" style="font-weight:600">Items:</label>
                        <select id="reprice-cat" class="so-input" style="max-width:18rem" wire:model.live="repriceCategoryId">
                            <option value="">All items</option>
                            @foreach ($repriceCats as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                        <span style="margin-left:auto;display:flex;gap:.35rem">
                            <button type="button" class="desk-btn" wire:click="setRepriceAll(true)">Check all</button>
                            <button type="button" class="desk-btn" wire:click="setRepriceAll(false)">Uncheck all</button>
                        </span>
                    </div>
                    <div style="max-height:24rem;overflow:auto;border:1px solid #e2e8f0">
                        <table class="desk-table" style="width:100%">
                            <thead>
                                <tr>
                                    <th style="width:2rem"></th>
                                    <th>Order No.</th>
                                    <th>Date</th>
                                    <th>Customer</th>
                                    <th class="text-right">Lines</th>
                                    <th class="text-right">Old Total</th>
                                    <th class="text-right">New Total</th>
                                    <th class="text-right">Change</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($repriceRows as $row)
                                    @php $diff = round($row['new_total'] - $row['old_total'], 2); @endphp
                                    <tr wire:key="rp-{{ $row['id'] }}" style="cursor:pointer" wire:click="toggleRepriceDetails({{ $row['id'] }})">
                                        <td wire:click.stop>
                                            <input type="checkbox" wire:model.live="repricePicked.{{ $row['id'] }}" @disabled($row['locked_by'] !== null) />
                                        </td>
                                        <td class="desk-num">{{ $row['order_number'] }}</td>
                                        <td>{{ $row['order_date'] }}</td>
                                        <td>
                                            {{ $row['customer'] }}
                                            @if ($row['locked_by'])
                                                <span style="color:#b45309;font-size:.75rem"> · open by {{ $row['locked_by'] }}</span>
                                            @endif
                                        </td>
                                        <td class="text-right">{{ $row['lines_changed'] }}</td>
                                        <td class="text-right">${{ number_format($row['old_total'], 2) }}</td>
                                        <td class="text-right">${{ number_format($row['new_total'], 2) }}</td>
                                        <td class="text-right" style="color:{{ $diff >= 0 ? '#15803d' : '#b91c1c' }}">{{ $diff >= 0 ? '+' : '−' }}${{ number_format(abs($diff), 2) }}</td>
                                    </tr>
                                    @if ($repriceOpenId === $row['id'])
                                        <tr wire:key="rp-d-{{ $row['id'] }}">
                                            <td></td>
                                            <td colspan="7" style="background:#f8fafc">
                                                @foreach ($row['changes'] as $c)
                                                    <div style="display:flex;gap:.75rem;font-size:.8rem">
                                                        <span class="desk-num" style="min-width:6rem">{{ $c['item_code'] }}</span>
                                                        <span style="flex:1">{{ $c['description'] }}</span>
                                                        <span>${{ number_format($c['old_price'], 2) }} → <strong>${{ number_format($c['new_price'], 2) }}</strong></span>
                                                    </div>
                                                @endforeach
                                            </td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr><td colspan="8" style="padding:1rem;color:#64748b">All not-invoiced orders already have the current prices.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:.5rem">
                        <button type="button" class="desk-btn" wire:click="closeRepriceModal">Cancel</button>
                        <button
                            type="button"
                            class="desk-btn desk-btn-primary"
                            wire:click="applyReprice"
                            wire:confirm="Update {{ $repricePickedCount }} order(s) to the current prices?"
                            @disabled($repricePickedCount === 0)
                        >Update {{ $repricePickedCount }} order{{ $repricePickedCount === 1 ? '' : 's' }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
    @include('livewire.partials.desk-query-modal')
    <x-desk-column-picker :catalog="$listColumnCatalog" :visible-keys="$visibleColumnKeys" locked="order_number" />
</div>
@script
<script>
    $wire.on('open-order-invoice-pdf', (payload) => {
        const url = payload?.url ?? payload?.[0]?.url;
        if (!url) return;
        window.open(url, '_blank');
    });
</script>
@endscript
