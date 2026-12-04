<?php

namespace App\Http\Controllers\Store;

use App\Models\Customer;
use App\Models\CustomerShippingAddress;
use App\Models\EcomCustomerLicense;
use App\Models\EcomOrderMeta;
use App\Models\EcomWishlist;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Services\Rep\CreateSalesOrderFromRep;
use App\Support\EcomAdmin\EcomOrderStatus;
use App\Support\Store\StoreCart;
use App\Support\Store\StoreCatalog;
use App\Support\Store\StoreGroupSession;
use App\Support\Store\WholesaleAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class StoreAccountController extends StoreController
{
    public function index()
    {
        $customer = $this->requireCustomer();

        return view('store.account.index', [
            'contact' => $customer,
            'first_name' => explode(' ', trim((string) ($customer->contact ?: $customer->company_name ?: 'there')))[0],
            'approval' => WholesaleAccount::status($customer),
            'orders' => SalesOrder::query()->where('customer_id', $customer->id)->orderByDesc('id')->limit(5)->get(['id', 'order_number', 'total', 'order_date', 'status']),
        ]);
    }

    public function orders()
    {
        $customer = $this->requireCustomer();
        $orders = SalesOrder::query()
            ->where('customer_id', $customer->id)
            ->with(['invoice' => fn ($q) => $q->whereRaw("UPPER(COALESCE(status, '')) NOT IN ('VOID', 'CANCELLED', 'CANCELED')")])
            ->orderByDesc('id')
            ->paginate(15);
        $metas = EcomOrderMeta::query()->whereIn('sales_order_id', $orders->pluck('id'))->get()->keyBy('sales_order_id');

        return view('store.account.orders', compact('orders', 'metas'));
    }

    public function showOrder(SalesOrder $salesOrder)
    {
        $customer = $this->requireCustomer();
        $this->assertOwnedOrder($customer->id, $salesOrder);

        $salesOrder->load([
            'lines' => fn ($q) => $q->orderBy('line_no'),
            'invoice' => fn ($q) => $q->whereRaw("UPPER(COALESCE(status, '')) NOT IN ('VOID', 'CANCELLED', 'CANCELED')"),
        ]);
        $meta = EcomOrderMeta::query()->where('sales_order_id', $salesOrder->id)->first();

        return view('store.account.order-show', [
            'order' => $salesOrder,
            'meta' => $meta,
            'invoice' => $salesOrder->invoice,
            'canEdit' => $this->orderIsEditable($salesOrder),
        ]);
    }

    public function editOrder(SalesOrder $salesOrder)
    {
        $customer = $this->requireCustomer();
        $this->assertOwnedOrder($customer->id, $salesOrder);
        abort_unless($this->orderIsEditable($salesOrder), 403, 'This order can no longer be edited.');

        $salesOrder->load(['lines' => fn ($q) => $q->orderBy('line_no')]);

        return view('store.account.order-edit', [
            'order' => $salesOrder,
        ]);
    }

    public function updateOrder(Request $request, SalesOrder $salesOrder, CreateSalesOrderFromRep $creator)
    {
        $customer = $this->requireCustomer();
        $this->assertOwnedOrder($customer->id, $salesOrder);
        abort_unless($this->orderIsEditable($salesOrder), 403, 'This order can no longer be edited because it has been invoiced.');

        $data = $request->validate([
            'lines' => 'required|array|min:1',
            'lines.*.item_code' => 'required|string|max:64',
            'lines.*.qty' => 'required|numeric|min:0.01',
            'note' => 'nullable|string|max:2000',
        ]);

        $salesOrder->loadMissing('lines');
        $priceByCode = $salesOrder->lines->keyBy(fn ($l) => (string) $l->item_code);

        $payloadLines = [];
        foreach ($data['lines'] as $row) {
            $code = (string) $row['item_code'];
            $existing = $priceByCode->get($code);
            $payloadLines[] = [
                'item_code' => $code,
                'qty_ordered' => (float) $row['qty'],
                'price' => $existing ? (float) $existing->price : null,
                'uom' => $existing?->uom,
            ];
        }

        $groupName = StoreGroupSession::group()?->name;
        $note = trim((string) ($data['note'] ?? ''));
        $comments = trim(
            'Ecommerce order'
            .($groupName ? ' (group login: '.$groupName.')' : '')
            ."\n"
            .($note !== '' ? $note : '')
        );

        try {
            $creator->rebuild($this->actingRep($customer), $salesOrder, $customer, [
                'lines' => $payloadLines,
                'order_source' => $salesOrder->order_source ?: SalesOrder::SOURCE_ECOMMERCE,
                'reference_no' => $salesOrder->reference_no,
                'comments' => $comments !== 'Ecommerce order' ? $comments : ($salesOrder->comments ?: $comments),
                'ship_to_address_id' => $salesOrder->ship_to_address_id ?: 0,
                'ship_to_name' => $salesOrder->ship_to_name,
                'ship_to_phone' => $salesOrder->ship_to_phone,
                'ship_to_address' => $salesOrder->ship_to_address,
                'ship_to_city' => $salesOrder->ship_to_city,
                'ship_to_state' => $salesOrder->ship_to_state,
                'ship_to_zip' => $salesOrder->ship_to_zip,
            ]);
        } catch (ValidationException $e) {
            return back()
                ->withInput()
                ->withErrors($e->errors())
                ->with('error', collect($e->errors())->flatten()->first() ?: 'Could not update the order.');
        }

        $meta = EcomOrderMeta::query()->where('sales_order_id', $salesOrder->id)->first();
        if ($meta) {
            $timeline = collect($meta->timeline ?? [])->values()->all();
            $timeline[] = [
                'status' => 'edited',
                'label' => 'Order updated online',
                'at' => now()->format('M j, Y g:i A'),
            ];
            $meta->update(['timeline' => $timeline]);
        }

        return redirect()
            ->route('ecommerce.account.orders.show', $salesOrder)
            ->with('success', 'Order updated.');
    }

    public function printOrder(SalesOrder $salesOrder, DocumentPdfService $pdfs): Response
    {
        $customer = $this->requireCustomer();
        $this->assertOwnedOrder($customer->id, $salesOrder);

        return $pdfs->streamSalesOrder($salesOrder);
    }

    public function downloadOrder(SalesOrder $salesOrder, DocumentPdfService $pdfs): Response
    {
        $customer = $this->requireCustomer();
        $this->assertOwnedOrder($customer->id, $salesOrder);
        $pdf = $pdfs->salesOrderPdf($salesOrder);
        $filename = 'sales-order-'.$salesOrder->order_number.'.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function printInvoice(SalesOrder $salesOrder, DocumentPdfService $pdfs): Response
    {
        $invoice = $this->ownedInvoice($salesOrder);

        return $pdfs->streamInvoice($invoice);
    }

    public function downloadInvoice(SalesOrder $salesOrder, DocumentPdfService $pdfs): Response
    {
        $invoice = $this->ownedInvoice($salesOrder);

        return $pdfs->downloadInvoice($invoice);
    }

    /**
     * Put every line of a past order back in the cart (storefront only: the
     * order itself is not touched). Items no longer sold online are skipped.
     */
    public function reorder(SalesOrder $salesOrder, StoreCart $cart)
    {
        $customer = $this->requireCustomer();
        $this->assertOwnedOrder($customer->id, $salesOrder);

        $added = 0;
        $skipped = [];
        foreach ($salesOrder->lines()->get() as $line) {
            $qty = (float) $line->qty_ordered;
            if (! $line->item_id || $qty <= 0) {
                continue;
            }
            try {
                $cart->add((int) $line->item_id, $qty);
                $added++;
            } catch (ValidationException) {
                $skipped[] = (string) ($line->item_code ?: $line->description);
            }
        }

        if ($added === 0) {
            return back()->with('error', 'None of the items in order '.$salesOrder->order_number.' are available online right now.');
        }

        $redirect = redirect()->route('ecommerce.cart')
            ->with('success', $added.' '.($added === 1 ? 'item' : 'items').' from order '.$salesOrder->order_number.' added to your cart.');
        if ($skipped) {
            $redirect->with('error', 'Not available right now: '.implode(', ', array_slice($skipped, 0, 8)).(count($skipped) > 8 ? ' and '.(count($skipped) - 8).' more' : '').'.');
        }

        return $redirect;
    }

    protected function assertOwnedOrder(int $customerId, SalesOrder $salesOrder): void
    {
        abort_unless((int) $salesOrder->customer_id === $customerId, 404);
        abort_unless((int) $salesOrder->company_id === $this->companyId(), 404);
    }

    protected function orderIsEditable(SalesOrder $salesOrder): bool
    {
        if (strtoupper(trim((string) $salesOrder->status)) !== 'NEW') {
            return false;
        }

        // Locked once the ecom admin cancelled, packed or shipped it.
        $meta = EcomOrderMeta::query()->where('sales_order_id', $salesOrder->id)->first();
        if (! EcomOrderStatus::customerCanEdit($meta?->getAttribute('ecom_status'))) {
            return false;
        }

        $salesOrder->loadMissing('invoice');
        $invoice = $salesOrder->invoice;

        return ! $invoice || $invoice->isVoid();
    }

    protected function ownedInvoice(SalesOrder $salesOrder): Invoice
    {
        $customer = $this->requireCustomer();
        $this->assertOwnedOrder($customer->id, $salesOrder);
        $salesOrder->loadMissing('invoice');
        $invoice = $salesOrder->invoice;
        abort_unless($invoice && ! $invoice->isVoid(), 404);
        abort_unless((int) $invoice->customer_id === (int) $customer->id, 404);

        return $invoice;
    }

    protected function actingRep(Customer $customer): User
    {
        if ($customer->sales_rep_id) {
            $rep = User::query()->find($customer->sales_rep_id);
            if ($rep && (int) $rep->company_id === (int) $customer->company_id) {
                return $rep;
            }
        }

        $rep = User::query()
            ->where('company_id', $customer->company_id)
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->first();

        abort_unless($rep, 422, 'No staff user is available to own this order. Please contact us.');

        return $rep;
    }

    public function licenses(Request $request)
    {
        $customer = $this->requireCustomer();

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'license_type' => ['required', Rule::in(array_keys(EcomCustomerLicense::TYPES))],
                'label' => 'nullable|string|max:191',
                'certificate_number' => 'nullable|string|max:100',
                'expires_at' => 'nullable|date',
                'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:8192',
            ]);
            $file = $request->file('file');
            if (! $file && ! filled($data['certificate_number'] ?? null)) {
                return back()->withErrors(['file' => 'Add a certificate number or upload a file.']);
            }

            EcomCustomerLicense::query()->create([
                'customer_id' => $customer->id,
                'license_type' => $data['license_type'],
                'label' => $data['label'] ?? null,
                'certificate_number' => $data['certificate_number'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
                'file_path' => $file?->store('ecom-licenses/'.$customer->id, 'local'),
                'original_name' => $file ? mb_substr($file->getClientOriginalName(), 0, 191) : null,
            ]);

            if (WholesaleAccount::status($customer) === WholesaleAccount::REJECTED) {
                $customer->update(['web_status' => WholesaleAccount::PENDING]);
            }

            return redirect()->route('ecommerce.account.licenses')->with('success', 'License submitted for review.');
        }

        return view('store.account.licenses', [
            'approval' => WholesaleAccount::status($customer),
            'licenses' => EcomCustomerLicense::query()->where('customer_id', $customer->id)->orderByDesc('id')->get(),
        ]);
    }

    public function licenseFile(EcomCustomerLicense $license)
    {
        $customer = $this->requireCustomer();
        abort_unless((int) $license->customer_id === (int) $customer->id && $license->file_path, 404);
        abort_unless(Storage::disk('local')->exists($license->file_path), 404);

        return Storage::disk('local')->response($license->file_path, $license->original_name ?: basename($license->file_path));
    }

    public function profile(Request $request)
    {
        $customer = $this->requireCustomer();

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'first_name' => 'required|string|max:100',
                'last_name' => 'required|string|max:100',
                'email' => 'required|email|max:191',
                'mobile' => 'required|string|max:32',
            ]);
            $email = mb_strtolower(trim($data['email']));
            $taken = $customer->newQuery()
                ->where('company_id', $customer->company_id)
                ->whereKeyNot($customer->id)
                ->where(fn ($q) => $q->whereRaw('LOWER(portal_email) = ?', [$email])->orWhereRaw('LOWER(email) = ?', [$email]))
                ->exists();
            if ($taken) {
                return back()->withErrors(['email' => 'That email is used by another account.'])->withInput();
            }

            $customer->update([
                'contact' => trim($data['first_name'].' '.$data['last_name']),
                'portal_email' => $email,
                'mobile' => $data['mobile'],
            ]);

            return back()->with('success', 'Profile saved.');
        }

        $parts = explode(' ', trim((string) $customer->contact), 2) + ['', ''];

        return view('store.account.profile', ['profile' => [
            'first_name' => $parts[0],
            'last_name' => $parts[1],
            'email' => $customer->loginEmail(),
            'mobile' => $customer->mobile ?: $customer->telephone,
        ]]);
    }

    public function password(Request $request)
    {
        $customer = $this->requireCustomer();
        // Signed in with a customer group login: this page changes the group's password.
        $group = StoreGroupSession::group();

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'current_password' => 'required|string',
                'password' => ['required', 'string', 'min:7', 'max:72', 'confirmed'],
            ]);

            if ($group) {
                if (! Hash::check($data['current_password'], (string) $group->password)) {
                    return back()->withErrors(['current_password' => 'Current password is incorrect.']);
                }
                $group->password = Hash::make($data['password']);
                $group->save();
                StoreGroupSession::start($group, StoreGroupSession::remembers());

                return back()->with('success', 'Group login password updated.');
            }

            if (! Hash::check($data['current_password'], (string) $customer->portal_password)) {
                return back()->withErrors(['current_password' => 'Current password is incorrect.']);
            }
            $customer->portal_password = Hash::make($data['password']);
            $customer->save();

            return back()->with('success', 'Password updated.');
        }

        return view('store.account.password', ['group_name' => $group?->name]);
    }

    public function addresses(Request $request)
    {
        $customer = $this->requireCustomer();

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'first_name' => 'required|string|max:100',
                'last_name' => 'required|string|max:100',
                'company' => 'nullable|string|max:191',
                'address_line_1' => 'required|string|max:255',
                'address_line_2' => 'nullable|string|max:255',
                'city' => 'required|string|max:100',
                'state' => 'required|string|max:40',
                'zip_code' => 'required|string|max:20',
                'is_default' => 'nullable|boolean',
            ]);
            $isDefault = $request->boolean('is_default');
            if ($isDefault) {
                $customer->shippingAddresses()->update(['is_primary' => false]);
            }
            $customer->shippingAddresses()->create([
                'name' => ($data['company'] ?? null) ?: trim($data['first_name'].' '.$data['last_name']),
                'address' => trim($data['address_line_1'].' '.($data['address_line_2'] ?? '')),
                'city' => $data['city'],
                'state' => $data['state'],
                'zip' => $data['zip_code'],
                'telephone' => $customer->mobile ?: $customer->telephone,
                'is_primary' => $isDefault,
                'sort_order' => (int) $customer->shippingAddresses()->max('sort_order') + 1,
            ]);

            return back()->with('success', 'Address saved.');
        }

        $addresses = $customer->shippingAddresses()->get()->map(fn (CustomerShippingAddress $a) => (object) [
            'first_name' => $a->name ?: 'Location',
            'last_name' => '',
            'is_default' => (bool) $a->is_primary,
            'formatted' => implode(', ', array_filter([$a->address, $a->city, trim($a->state.' '.$a->zip)])),
        ]);

        return view('store.account.addresses', compact('addresses'));
    }

    public function wishlist()
    {
        $customer = $this->requireCustomer();
        $itemIds = EcomWishlist::query()->where('customer_id', $customer->id)->orderByDesc('id')->pluck('item_id')->all();
        $items = StoreCatalog::query($this->companyId())->with(['prices', 'category'])->whereIn('items.id', $itemIds ?: [0])->get();

        return view('store.account.wishlist', [
            'items' => StoreCatalog::presentMany($items, $customer, $this->company())->map(fn ($p) => (object) ['product' => $p]),
        ]);
    }

    public function toggleWishlist(Request $request)
    {
        $customer = $this->requireCustomer();
        $itemId = (int) $request->input('item_id');
        abort_unless(StoreCatalog::query($this->companyId())->whereKey($itemId)->exists(), 404);

        $row = EcomWishlist::query()->where('customer_id', $customer->id)->where('item_id', $itemId)->first();
        if ($row) {
            $row->delete();

            return back()->with('success', 'Removed from wishlist.');
        }
        EcomWishlist::query()->create(['customer_id' => $customer->id, 'item_id' => $itemId]);

        return back()->with('success', 'Added to wishlist.');
    }
}
