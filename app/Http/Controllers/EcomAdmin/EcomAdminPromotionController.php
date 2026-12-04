<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\Category;
use App\Models\EcomPromotion;
use App\Models\Item;
use App\Support\Store\StoreCatalog;
use App\Support\Store\StorePromotions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Store promotions (ecom_promotions): same rules as the store's promotion screen. */
class EcomAdminPromotionController extends EcomAdminController
{
    public function index(Request $request)
    {
        $cid = $this->companyId();
        $filter = (string) $request->query('show', 'all');
        $filter = in_array($filter, ['all', 'Running', 'Scheduled', 'Ended', 'Off'], true) ? $filter : 'all';

        $all = EcomPromotion::query()
            ->where('company_id', $cid)
            ->with('category:id,name')
            ->withCount('items')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->each(fn (EcomPromotion $p) => $p->setAttribute('product_count', StorePromotions::productCount(StorePromotions::resolveScope($p, $cid), $cid)));

        $counts = $all->countBy(fn (EcomPromotion $p) => $p->status());

        return view('ecom-admin.promotions.index', [
            'promotions' => $filter === 'all' ? $all : $all->filter(fn ($p) => $p->status() === $filter)->values(),
            'filter' => $filter,
            'counts' => $counts,
            'total' => $all->count(),
        ]);
    }

    public function create()
    {
        $promo = new EcomPromotion([
            'target' => 'category',
            'discount_type' => 'percent',
            'is_active' => true,
            'sort_order' => (int) EcomPromotion::query()->where('company_id', $this->companyId())->max('sort_order') + 1,
        ]);

        return view('ecom-admin.promotions.form', $this->formData($promo, []));
    }

    public function edit(int $promotion)
    {
        $promo = $this->find($promotion);

        return view('ecom-admin.promotions.form', $this->formData($promo, $promo->items()->pluck('items.id')->map(fn ($v) => (int) $v)->all()));
    }

    public function store(Request $request)
    {
        $promo = $this->save($request, null);

        return redirect()->route('ecom.admin.promotions')->with('status', 'Promotion "'.$promo->title.'" created.');
    }

    public function update(Request $request, int $promotion)
    {
        $promo = $this->save($request, $this->find($promotion));

        return redirect()->route('ecom.admin.promotions')->with('status', 'Promotion "'.$promo->title.'" saved.');
    }

    public function toggle(int $promotion)
    {
        $p = $this->find($promotion);
        $p->update(['is_active' => ! $p->is_active]);
        StorePromotions::forget($this->companyId());

        return back()->with('status', '"'.$p->title.'" is now '.($p->is_active ? 'on' : 'off').'.');
    }

    public function destroy(int $promotion)
    {
        $p = $this->find($promotion);
        DB::transaction(function () use ($p) {
            $p->items()->detach();
            $p->delete();
        });
        StorePromotions::forget($this->companyId());

        return redirect()->route('ecom.admin.promotions')->with('status', 'Promotion "'.$p->title.'" deleted.');
    }

    private function save(Request $request, ?EcomPromotion $promo): EcomPromotion
    {
        $cid = $this->companyId();
        $request->merge([
            'is_active' => $request->boolean('is_active'),
            'item_ids' => array_values(array_unique(array_map('intval', (array) $request->input('item_ids', [])))),
            'sort_order' => (int) $request->input('sort_order', 0),
        ]);
        $type = (string) $request->input('discount_type');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:191'],
            'tag' => ['nullable', 'string', 'max:20'],
            'target' => ['required', Rule::in(array_keys(EcomPromotion::TARGETS))],
            'category_id' => ['nullable', 'required_if:target,category', Rule::exists('categories', 'id')->where('company_id', $cid)],
            'brand' => ['nullable', 'required_if:target,brand', 'string', 'max:191'],
            'item_ids' => ['array', 'required_if:target,items', 'max:500'],
            'item_ids.*' => ['integer'],
            'discount_type' => ['required', Rule::in(array_keys(EcomPromotion::DISCOUNT_TYPES))],
            'discount_value' => ['nullable', 'required_unless:discount_type,none', 'numeric', 'min:0.01', $type === 'percent' ? 'max:100' : 'max:100000'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['boolean'],
            'sort_order' => ['integer', 'min:0', 'max:9999'],
        ], [
            'category_id.required_if' => 'Choose the category this promotion covers.',
            'brand.required_if' => 'Choose the brand this promotion covers.',
            'item_ids.required_if' => 'Add at least one product.',
            'discount_value.required_unless' => 'Enter the discount amount.',
            'ends_on.after_or_equal' => 'End date must be on or after the start date.',
        ]);

        $itemIds = $data['target'] === 'items'
            ? Item::query()->where('company_id', $cid)->whereIn('id', $data['item_ids'] ?: [0])->pluck('id')->map(fn ($v) => (int) $v)->all()
            : [];

        $attrs = [
            'company_id' => $cid,
            'title' => trim($data['title']),
            'subtitle' => trim((string) ($data['subtitle'] ?? '')) ?: null,
            'tag' => mb_strtoupper(trim((string) ($data['tag'] ?? ''))) ?: null,
            'target' => $data['target'],
            'category_id' => $data['target'] === 'category' ? (int) $data['category_id'] : null,
            'brand' => $data['target'] === 'brand' ? $data['brand'] : null,
            'discount_type' => $data['discount_type'],
            'discount_value' => $data['discount_type'] === 'none' ? 0 : (float) $data['discount_value'],
            'starts_on' => $data['starts_on'] ?? null ?: null,
            'ends_on' => $data['ends_on'] ?? null ?: null,
            'is_active' => (bool) $data['is_active'],
            'sort_order' => (int) $data['sort_order'],
        ];

        $promo = DB::transaction(function () use ($promo, $attrs, $itemIds) {
            if ($promo) {
                $promo->update($attrs);
            } else {
                $promo = EcomPromotion::query()->create($attrs);
            }
            $promo->items()->sync($itemIds);

            return $promo;
        });
        StorePromotions::forget($cid);

        return $promo;
    }

    private function find(int $id): EcomPromotion
    {
        return EcomPromotion::query()->where('company_id', $this->companyId())->findOrFail($id);
    }

    /** @param  list<int>  $itemIds */
    private function formData(EcomPromotion $promo, array $itemIds): array
    {
        $cid = $this->companyId();
        $ids = old('item_ids', $itemIds);
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        $priceSql = StoreCatalog::listPriceSql();

        return [
            'promo' => $promo,
            'categories' => Category::query()->where('company_id', $cid)->where(fn ($q) => $q->where('is_active', true)->when($promo->category_id, fn ($w) => $w->orWhere('id', $promo->category_id)))->orderBy('name')->get(['id', 'name']),
            'brands' => StoreCatalog::brands($cid),
            'selectedItems' => $ids
                ? Item::query()->where('company_id', $cid)->whereIn('id', $ids)->select('id', 'item_code', 'description')->addSelect(DB::raw($priceSql.' as store_price'))->get()
                    ->sortBy(fn ($i) => array_search((int) $i->id, $ids, true))->values()
                : collect(),
        ];
    }
}
