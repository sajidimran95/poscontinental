<?php

namespace App\Http\Controllers\Store;

use App\Models\EcomSavedList;
use App\Models\SalesOrder;
use App\Support\Store\StoreCart;
use App\Support\Store\StoreCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saved order lists: customers keep named lists of items they order often and
 * send a whole list to the cart in one click. Storefront tables only.
 */
class StoreListController extends StoreController
{
    private const MAX_LISTS = 50;

    private const MAX_ITEMS = 300;

    public function index()
    {
        $customer = $this->requireCustomer();
        $lists = EcomSavedList::query()
            ->where('company_id', $this->companyId())
            ->where('customer_id', $customer->id)
            ->withCount('items')
            ->orderByDesc('updated_at')
            ->get();

        return view('store.account.lists', compact('lists'));
    }

    public function fromCart(Request $request, StoreCart $cart)
    {
        $customer = $this->requireCustomer();
        $data = $request->validate(['name' => 'required|string|max:80']);
        $qtys = [];
        foreach ($cart->lines() as $line) {
            $qtys[(int) $line->item->id] = ($qtys[(int) $line->item->id] ?? 0) + (float) $line->quantity;
        }
        if (! $qtys) {
            return back()->with('error', 'Your cart is empty. Add products first, then save them as a list.');
        }

        $list = $this->createList($customer->id, $data['name'], $qtys);

        return redirect()->route('ecommerce.lists.show', $list)->with('success', 'Saved '.count($qtys).' items as "'.$list->name.'".');
    }

    public function fromOrder(Request $request, SalesOrder $salesOrder)
    {
        $customer = $this->requireCustomer();
        abort_unless((int) $salesOrder->customer_id === (int) $customer->id && (int) $salesOrder->company_id === $this->companyId(), 404);
        $data = $request->validate(['name' => 'nullable|string|max:80']);

        $qtys = [];
        foreach ($salesOrder->lines()->get() as $line) {
            $qty = (float) $line->qty_ordered;
            if ($line->item_id && $qty > 0) {
                $qtys[(int) $line->item_id] = ($qtys[(int) $line->item_id] ?? 0) + $qty;
            }
        }
        if (! $qtys) {
            return back()->with('error', 'This order has no items that can be saved.');
        }

        $name = trim((string) ($data['name'] ?? '')) ?: 'Order '.$salesOrder->order_number;
        $list = $this->createList($customer->id, $name, $qtys);

        return redirect()->route('ecommerce.lists.show', $list)->with('success', 'Saved '.count($qtys).' items as "'.$list->name.'".');
    }

    public function show(EcomSavedList $savedList)
    {
        $this->assertOwned($savedList);
        $entries = $savedList->items()->with('item:id,item_code')->orderBy('id')->get();
        $customer = $this->customer();
        $company = $this->company();

        $available = StoreCatalog::query($this->companyId())
            ->whereIn('items.id', $entries->pluck('item_id')->all() ?: [0])
            ->with(['prices', 'category'])
            ->get()
            ->keyBy('id');

        $rows = $entries->map(fn ($entry) => (object) [
            'id' => (int) $entry->id,
            'quantity' => (float) $entry->quantity,
            'product' => ($item = $available->get($entry->item_id)) ? StoreCatalog::present($item, $customer, $company) : null,
            'fallback' => $entry->item?->item_code,
        ]);

        $total = $rows->sum(fn ($r) => $r->product ? $r->product->price * $r->quantity : 0);

        return view('store.account.list-show', ['list' => $savedList, 'rows' => $rows, 'total' => round($total, 2)]);
    }

    public function update(Request $request, EcomSavedList $savedList)
    {
        $this->assertOwned($savedList);
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'qty' => 'nullable|array',
            'qty.*' => 'nullable|numeric|min:0|max:100000',
            'remove' => 'nullable|array',
            'remove.*' => 'integer',
        ]);

        DB::transaction(function () use ($savedList, $data) {
            $savedList->update(['name' => trim($data['name'])]);
            $remove = array_map('intval', $data['remove'] ?? []);
            foreach ($savedList->items()->get() as $entry) {
                $qty = $data['qty'][$entry->id] ?? null;
                if (in_array((int) $entry->id, $remove, true) || ($qty !== null && (float) $qty <= 0)) {
                    $entry->delete();
                } elseif ($qty !== null) {
                    $entry->update(['quantity' => max(1, round((float) $qty))]);
                }
            }
            $savedList->touch();
        });

        return back()->with('success', 'List saved.');
    }

    public function toCart(EcomSavedList $savedList, StoreCart $cart)
    {
        $this->assertOwned($savedList);
        $added = 0;
        $skipped = 0;
        foreach ($savedList->items()->get() as $entry) {
            try {
                $cart->add((int) $entry->item_id, (float) $entry->quantity);
                $added++;
            } catch (ValidationException) {
                $skipped++;
            }
        }
        if ($added === 0) {
            return back()->with('error', 'None of the items in this list are available online right now.');
        }
        $savedList->touch();

        $redirect = redirect()->route('ecommerce.cart')->with('success', $added.' '.($added === 1 ? 'item' : 'items').' from "'.$savedList->name.'" added to your cart.');
        if ($skipped) {
            $redirect->with('error', $skipped.' '.($skipped === 1 ? 'item is' : 'items are').' not available right now and were skipped.');
        }

        return $redirect;
    }

    public function destroy(EcomSavedList $savedList)
    {
        $this->assertOwned($savedList);
        $name = $savedList->name;
        $savedList->delete();

        return redirect()->route('ecommerce.lists')->with('success', 'Deleted "'.$name.'".');
    }

    /** @param  array<int, float>  $qtys  item id => quantity */
    private function createList(int $customerId, string $name, array $qtys): EcomSavedList
    {
        $count = EcomSavedList::query()->where('company_id', $this->companyId())->where('customer_id', $customerId)->count();
        if ($count >= self::MAX_LISTS) {
            throw ValidationException::withMessages(['name' => 'You can keep up to '.self::MAX_LISTS.' lists. Delete an old one first.']);
        }

        return DB::transaction(function () use ($customerId, $name, $qtys) {
            $list = EcomSavedList::query()->create([
                'company_id' => $this->companyId(),
                'customer_id' => $customerId,
                'name' => trim($name),
            ]);
            foreach (array_slice($qtys, 0, self::MAX_ITEMS, true) as $itemId => $qty) {
                $list->items()->create(['item_id' => $itemId, 'quantity' => max(1, round($qty))]);
            }

            return $list;
        });
    }

    private function assertOwned(EcomSavedList $list): void
    {
        $customer = $this->requireCustomer();
        abort_unless((int) $list->customer_id === (int) $customer->id && (int) $list->company_id === $this->companyId(), 404);
    }
}
