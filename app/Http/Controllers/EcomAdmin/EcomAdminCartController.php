<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\EcomCart;
use App\Models\EcomCartItem;
use App\Support\Store\StoreCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Live store carts: who has products in the cart right now (read-only). */
class EcomAdminCartController extends EcomAdminController
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $age = (string) $request->query('age', 'all');
        $age = in_array($age, ['all', 'today', 'stale'], true) ? $age : 'all';
        $who = (string) $request->query('who', 'customers');
        $who = in_array($who, ['customers', 'guests', 'all'], true) ? $who : 'customers';

        $carts = EcomCart::query()
            ->where('company_id', $this->companyId())
            ->whereHas('items')
            ->when($who === 'customers', fn ($w) => $w->whereNotNull('customer_id'))
            ->when($who === 'guests', fn ($w) => $w->whereNull('customer_id'))
            ->when($age === 'today', fn ($w) => $w->where('updated_at', '>=', now()->startOfDay()))
            ->when($age === 'stale', fn ($w) => $w->where('updated_at', '<', now()->subDay()))
            ->when($q !== '', function ($w) use ($q) {
                $like = $this->like($q);
                $w->whereHas('customer', fn ($c) => $c
                    ->where('company_name', 'like', $like)
                    ->orWhere('contact', 'like', $like)
                    ->orWhere('customer_id', 'like', $like)
                    ->orWhere('portal_email', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->with(['customer', 'items.item' => fn ($i) => $i->with(['prices', 'taxSchedule', 'category'])])
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        $company = $this->company();
        $carts->getCollection()->transform(function (EcomCart $cart) use ($company) {
            $lines = $this->lines($cart, $company);
            $cart->setAttribute('est_lines', $lines);
            $cart->setAttribute('est_total', round((float) $lines->sum('line_total'), 2));
            $cart->setAttribute('est_qty', (float) $lines->sum('quantity'));
            $cart->setAttribute('last_touch', $cart->items->max('updated_at') ?? $cart->updated_at);

            return $cart;
        });

        return view('ecom-admin.carts.index', [
            'carts' => $carts,
            'filters' => ['q' => $q, 'age' => $age, 'who' => $who],
        ]);
    }

    public function show(int $cart)
    {
        $model = EcomCart::query()
            ->where('company_id', $this->companyId())
            ->with(['customer.shippingAddresses', 'items.item' => fn ($i) => $i->with(['prices', 'taxSchedule', 'category'])])
            ->findOrFail($cart);

        $lines = $this->lines($model, $this->company());
        $subtotal = round((float) $lines->sum('line_total'), 2);
        $tax = round((float) $lines->sum(fn ($l) => $l->line_total * ($l->product->tax_rate / 100)), 2);

        return view('ecom-admin.carts.show', [
            'cart' => $model,
            'lines' => $lines,
            'totals' => ['subtotal' => $subtotal, 'tax' => $tax, 'total' => round($subtotal + $tax, 2), 'qty' => (float) $lines->sum('quantity')],
        ]);
    }

    /** Cart lines priced the way the store shows them to this customer. */
    private function lines(EcomCart $cart, $company): Collection
    {
        $customer = $cart->customer;

        return $cart->items
            ->filter(fn (EcomCartItem $line) => $line->item !== null)
            ->map(function (EcomCartItem $line) use ($customer, $company) {
                $product = StoreCatalog::present($line->item, $customer, $company);
                $qty = (float) $line->quantity;

                return (object) [
                    'id' => (int) $line->id,
                    'item' => $line->item,
                    'product' => $product,
                    'quantity' => $qty,
                    'unit_price' => $product->price,
                    'line_total' => round($qty * $product->price, 2),
                    'unavailable' => (bool) $line->item->is_inactive || ! $line->item->can_sell,
                    'added_at' => $line->created_at,
                ];
            })
            ->values();
    }
}
