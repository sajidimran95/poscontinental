<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\Category;
use App\Models\EcomProductSetting;
use App\Models\Item;
use App\Support\Store\StoreCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Store products. Products come from the POS item list (price, stock, images stay in the POS).
 * This screen only stores online settings in ecom_product_settings: show/hide on the store,
 * featured on the home page, a small badge. POS items are never edited here.
 */
class EcomAdminProductController extends EcomAdminController
{
    public const TABS = [
        'store' => 'On the store',
        'featured' => 'Featured',
        'hidden' => 'Hidden from store',
        'pos' => 'All products',
    ];

    public function index(Request $request)
    {
        $tab = (string) $request->query('tab', 'store');
        $tab = array_key_exists($tab, self::TABS) ? $tab : 'store';
        $q = trim((string) $request->query('q', ''));
        $categoryId = (int) $request->query('category', 0);
        $stock = (string) $request->query('stock', 'all');
        $stock = in_array($stock, ['all', 'in', 'out'], true) ? $stock : 'all';

        $items = $this->tabQuery($tab)
            ->when($categoryId > 0, fn ($w) => $w->where('items.category_id', $categoryId))
            ->when($stock === 'in', fn ($w) => $w->whereRaw('(items.quantity_in_stock - items.allocated_qty) > 0'))
            ->when($stock === 'out', fn ($w) => $w->whereRaw('(items.quantity_in_stock - items.allocated_qty) <= 0'))
            ->when($q !== '', function ($w) use ($q) {
                $like = $this->like($q);
                $w->where(fn ($x) => $x
                    ->where('items.item_code', 'like', $like)
                    ->orWhere('items.description', 'like', $like)
                    ->orWhere('items.manufacturer', 'like', $like)
                    ->orWhere('items.primary_upc', 'like', $like));
            })
            ->with('category:id,name')
            ->orderByRaw('COALESCE(eps.is_featured, 0) DESC')
            ->orderByRaw('COALESCE(eps.sort_order, 0) ASC')
            ->orderBy('items.description')
            ->paginate(24)
            ->withQueryString();

        $counts = [];
        foreach (array_keys(self::TABS) as $key) {
            $counts[$key] = $this->tabQuery($key)->count();
        }

        return view('ecom-admin.products.index', [
            'items' => $items,
            'tab' => $tab,
            'tabs' => self::TABS,
            'counts' => $counts,
            'filters' => ['q' => $q, 'category' => $categoryId, 'stock' => $stock],
            'categories' => Category::query()->where('company_id', $this->companyId())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, int $item)
    {
        $model = Item::query()->where('company_id', $this->companyId())->findOrFail($item);
        $data = $request->validate([
            'is_hidden' => 'nullable|boolean',
            'is_featured' => 'nullable|boolean',
            'badge' => 'nullable|string|max:30',
            'sort_order' => 'nullable|integer|min:-9999|max:9999',
        ]);

        $setting = EcomProductSetting::query()->firstOrNew(['item_id' => $model->id], ['company_id' => $this->companyId()]);
        $setting->company_id = $this->companyId();
        foreach (['is_hidden', 'is_featured', 'sort_order'] as $field) {
            if ($request->has($field)) {
                $setting->{$field} = $field === 'sort_order' ? (int) ($data[$field] ?? 0) : (bool) ($data[$field] ?? false);
            }
        }
        if ($request->has('badge')) {
            $setting->badge = trim((string) ($data['badge'] ?? '')) ?: null;
        }
        $setting->save();
        $this->afterChange();

        $name = trim((string) ($model->description ?: $model->item_code));

        return back()->with('status', $name.' updated for the online store.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'action' => 'required|in:feature,unfeature,hide,show,clear_badge',
        ]);

        $ids = Item::query()->where('company_id', $this->companyId())->whereIn('id', $data['ids'])->pluck('id');
        $patch = match ($data['action']) {
            'feature' => ['is_featured' => true],
            'unfeature' => ['is_featured' => false],
            'hide' => ['is_hidden' => true],
            'show' => ['is_hidden' => false],
            'clear_badge' => ['badge' => null],
        };

        DB::transaction(function () use ($ids, $patch) {
            foreach ($ids as $id) {
                $setting = EcomProductSetting::query()->firstOrNew(['item_id' => $id]);
                $setting->company_id = $this->companyId();
                $setting->fill($patch)->save();
            }
        });
        $this->afterChange();

        return back()->with('status', $ids->count().' product(s) updated for the online store.');
    }

    /** Items of one tab, with their online settings and the store price joined. */
    private function tabQuery(string $tab): Builder
    {
        $query = Item::query()
            ->leftJoin('ecom_product_settings as eps', 'eps.item_id', '=', 'items.id')
            ->where('items.company_id', $this->companyId())
            ->select('items.*')
            ->addSelect([
                'eps.is_hidden as eps_hidden',
                'eps.is_featured as eps_featured',
                'eps.badge as eps_badge',
                'eps.sort_order as eps_sort',
                DB::raw(StoreCatalog::listPriceSql().' as store_price'),
            ]);

        $sellable = fn (Builder $w) => $w->where('items.is_inactive', false)
            ->where('items.can_sell', true)
            ->whereRaw(StoreCatalog::listPriceSql().' > 0');
        $notHidden = fn (Builder $w) => $w->where(fn ($x) => $x->whereNull('eps.is_hidden')->orWhere('eps.is_hidden', false));

        return match ($tab) {
            'store' => $query->tap($sellable)->tap($notHidden),
            'featured' => $query->where('eps.is_featured', true),
            'hidden' => $query->where('eps.is_hidden', true),
            default => $query,
        };
    }

    private function afterChange(): void
    {
        EcomProductSetting::flushCache();
        StoreCatalog::forgetCache($this->companyId());
    }
}
