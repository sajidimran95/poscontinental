<?php

namespace App\Http\Controllers\Store;

use App\Models\Item;
use App\Support\Store\StoreCatalog;
use App\Support\Store\StoreContext;
use App\Support\Store\StorePromotions;

class StoreHomeController extends StoreController
{
    /**
     * Site root: POS login while the online store is off. When it is on, signed-in
     * customers get the storefront and everyone else the wholesale login landing.
     */
    public function root()
    {
        if (! StoreContext::enabled()) {
            return redirect('/login');
        }

        return $this->customer() ? $this->index() : view('store.auth.login');
    }

    public function index()
    {
        $companyId = $this->companyId();
        $company = $this->company();
        $customer = $this->customer();
        $base = fn () => StoreCatalog::query($companyId)->with(['prices', 'category']);

        $featuredItems = $base()->whereRaw('(items.quantity_in_stock - items.allocated_qty) > 0')
            ->whereNotNull('last_sold_at')
            ->orderByDesc('last_sold_at')
            ->limit(16)
            ->get();
        if ($featuredItems->isEmpty()) {
            $featuredItems = $base()->orderByDesc('id')->limit(16)->get();
        }

        // Products picked as "Featured" in the ecom admin lead the featured rail.
        $pickedIds = StoreCatalog::featuredIds($companyId);
        if ($pickedIds) {
            $picked = $base()->whereIn('items.id', $pickedIds)->get()
                ->sortBy(fn (Item $i) => array_search((int) $i->id, $pickedIds, true))->values();
            $featuredItems = $picked->concat($featuredItems->whereNotIn('id', $picked->pluck('id')))->take(16)->values();
        }

        $newItems = $base()->newItems()->orderByDesc('created_at')->limit(16)->get();
        if ($newItems->isEmpty()) {
            $newItems = $base()->orderByDesc('id')->limit(16)->get();
        }

        $bestIds = StoreCatalog::bestSellerIds($companyId);
        $bestItems = $bestIds
            ? $base()->whereIn('items.id', $bestIds)->get()->sortBy(fn (Item $i) => array_search((int) $i->id, $bestIds, true))->values()
            : collect();
        if ($bestItems->isEmpty()) {
            $bestItems = $featuredItems;
        }

        $categories = StoreCatalog::navCategories($companyId, 12);
        $promos = StorePromotions::cardsOrAuto($companyId, 5);

        $findCat = fn (string $needle) => optional($categories->first(fn ($c) => stripos($c->name, $needle) !== false))->id;
        $heroLinks = array_filter([
            'tobacco' => ($id = $findCat('tobacco')) ? route('ecommerce.category', $id) : null,
            'candy' => ($id = $findCat('candy') ?? $findCat('snack')) ? route('ecommerce.category', $id) : null,
        ]);

        return view('store.home.index', [
            'featured' => StoreCatalog::presentMany($featuredItems, $customer, $company),
            'new_arrivals' => StoreCatalog::presentMany($newItems, $customer, $company),
            'best_sellers' => StoreCatalog::presentMany($bestItems, $customer, $company),
            'categories' => $categories,
            'promos' => $promos,
            'hero_links' => $heroLinks,
        ]);
    }
}
