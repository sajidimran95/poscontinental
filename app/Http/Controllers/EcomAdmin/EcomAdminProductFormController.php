<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\Category;
use App\Models\Department;
use App\Models\EcomProductSetting;
use App\Models\InventoryJournalEntry;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\ItemPriceHistory;
use App\Models\ItemType;
use App\Models\ItemUpc;
use App\Models\PriceLevel;
use App\Models\Subcategory;
use App\Models\TaxSchedule;
use App\Services\InventoryService;
use App\Services\ItemPriceHistoryService;
use App\Support\ItemMedia;
use App\Support\Store\StoreCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Add / edit a product from the ecom admin, with the same fields as the POS item form
 * (general, barcodes, pricing + price rows, inventory, tobacco reporting, notes, photo).
 *
 * Online orders become POS sales orders by item, so a product is an items row. This writes the
 * same data the POS item form writes (item, item_prices, item_upcs, price history, image in
 * items/images). No POS code is changed. Stock is not edited here: it moves only through
 * POS receiving / adjustments.
 */
class EcomAdminProductFormController extends EcomAdminController
{
    /**
     * Where a product is sold: "pos" hides it from the online store.
     * "off" is only offered for items that already have "Can sell" off.
     * (No "online only": store orders are created by the POS order service, which needs "Can sell" on.)
     */
    public const SELL_IN = [
        'both' => 'Online store + POS',
        'pos' => 'POS only',
        'off' => 'Not for sale',
    ];

    public const TOBACCO_TYPES = [
        'cigarettes' => 'Cigarettes',
        'otp' => 'OTP',
        'pc1' => 'Premium Cigar (PC1)',
        'little_cigar' => 'Little Cigar',
        'filtered_cigar' => 'Filtered Cigar',
        'ryo' => 'RYO',
    ];

    private const DEFAULT_ITEM_TYPES = ['Standard Item', 'Kit', 'Non-Inventory', 'Service'];

    private const MONEY_FIELDS = ['msrp', 'standard_cost', 'current_cost', 'reorder_point', 'restock_level', 'shipping_weight', 'tare_weight'];

    public static function sellInOf(Item $item, ?EcomProductSetting $setting): string
    {
        return match (true) {
            ! $item->can_sell => 'off',
            (bool) $setting?->is_hidden => 'pos',
            default => 'both',
        };
    }

    public function create()
    {
        return view('ecom-admin.products.form', $this->formData(null) + [
            'values' => [
                'item_code' => $this->suggestCode(),
                'item_type' => $this->defaultItemType(),
                'unit_of_measure' => 'EA',
                'sell_in' => 'both',
                'can_order' => true,
                'allow_back_order' => true,
                'msa_reporting' => false,
                'state_reporting' => false,
            ],
            'priceRows' => [],
            'upcRows' => [],
        ]);
    }

    public function edit(int $item)
    {
        $model = $this->findItem($item);
        $setting = EcomProductSetting::query()->where('item_id', $model->id)->first();
        $uom = $this->itemUom($model);
        $prices = ItemPrice::query()->where('item_id', $model->id)->orderBy('sort_order')->orderBy('id')->get();
        $base = $this->baseRow($prices, $uom);

        $num = fn ($v) => (float) $v != 0.0 ? rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.') : null;

        return view('ecom-admin.products.form', $this->formData($model) + [
            'values' => [
                'item_code' => $model->item_code,
                'item_type' => $model->item_type ?: 'Standard Item',
                'class' => $model->class,
                'description' => $model->description,
                'department_id' => $model->department_id,
                'category_id' => $model->category_id,
                'subcategory_id' => $model->subcategory_id,
                'manufacturer' => $model->manufacturer,
                'unit_of_measure' => $uom,
                'price' => $base ? round((float) $base->price, 2) : round((float) $model->list_price, 2),
                'msrp' => $num($model->msrp),
                'standard_cost' => $num($model->standard_cost),
                'current_cost' => $num($model->current_cost),
                'tax_schedule_id' => $model->tax_schedule_id,
                'reorder_point' => $num($model->reorder_point),
                'restock_level' => $num($model->restock_level),
                'lead_time_days' => (int) $model->lead_time_days ?: null,
                'shipping_weight' => $num($model->shipping_weight),
                'tare_weight' => $num($model->tare_weight),
                'can_order' => (bool) $model->can_order,
                'allow_back_order' => (bool) $model->allow_back_order,
                'msa_reporting' => (bool) $model->msa_reporting,
                'state_reporting' => (bool) $model->state_reporting,
                'tobacco_product_type' => $model->tobacco_product_type,
                'tobacco_brand_code' => $model->tobacco_brand_code,
                'cigarette_pack_size' => $model->cigarette_pack_size,
                'tobacco_total_oz' => $num($model->tobacco_total_oz),
                'tobacco_stick_count' => $model->tobacco_stick_count,
                'item_line_message' => $model->item_line_message,
                'comments' => $model->comments,
                'product_highlights' => $model->product_highlights,
                'extended_description' => $model->extended_description,
                'sell_in' => self::sellInOf($model, $setting),
                'is_featured' => (bool) $setting?->is_featured,
                'badge' => $setting?->badge,
            ],
            'priceRows' => $prices->reject(fn ($p) => $base && $p->id === $base->id)->map(fn ($p) => [
                'uom' => $p->uom,
                'price_level_id' => $p->price_level_id,
                'price' => rtrim(rtrim(number_format((float) $p->price, 4, '.', ''), '0'), '.'),
                'alias_code' => $p->alias_code,
            ])->values()->all(),
            'upcRows' => ItemUpc::query()->where('item_id', $model->id)->orderByDesc('is_primary')->orderBy('sort_order')->pluck('upc')
                ->whenEmpty(fn ($c) => filled($model->primary_upc) ? collect([$model->primary_upc]) : $c)->values()->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);

        $item = DB::transaction(function () use ($data, $request) {
            $cost = $data['current_cost'];
            $item = Item::query()->create($this->itemAttributes($data) + [
                'company_id' => $this->companyId(),
                'last_cost' => $cost,
                'average_cost' => $cost,
                'quantity_in_stock' => 0,
                'is_inactive' => false,
                'can_sell' => true,
                'available_on_website' => true,
                'item_tracking' => 'None',
                'barcode_format' => 'UPC-A',
            ]);

            $this->syncPrices($item, $data, null);
            $this->syncUpcs($item, $data['upcs']);
            if ($request->file('image')) {
                $this->saveImage($item, $request->file('image'));
            }
            $this->saveStoreSettings($item, $data);

            return $item;
        });

        $this->afterChange();

        return redirect()->route('ecom.admin.products.edit', $item->id)
            ->with('status', 'Product "'.$item->description.'" added. It is also in the POS item list. Add opening stock with Stock adjustment below.');
    }

    public function update(Request $request, int $item)
    {
        $model = $this->findItem($item);
        $data = $this->validated($request, $model);

        DB::transaction(function () use ($model, $data, $request) {
            $oldUom = $this->itemUom($model);
            $oldPrices = ItemPrice::query()->where('item_id', $model->id)->get();
            $oldBase = $this->baseRow($oldPrices, $oldUom);
            $oldList = $oldBase ? (float) $oldBase->price : (float) $model->list_price;
            $oldCost = (float) $model->current_cost;

            $model->fill($this->itemAttributes($data));
            if ($data['sell_in'] !== 'off') {
                $model->can_sell = true;
            }
            $model->save();

            $this->syncPrices($model, $data, $oldBase);
            if ($data['upcs_sent']) {
                $this->syncUpcs($model, $data['upcs']);
            }

            app(ItemPriceHistoryService::class)->record(
                $model, ItemPriceHistory::TYPE_BOTH, ItemPriceHistory::SOURCE_ITEM_EDIT,
                $oldCost, (float) $data['current_cost'], $oldList, (float) $data['price'],
                (int) $model->id, $model->item_code, 'Store admin product edit',
            );

            if ($request->file('image')) {
                $this->saveImage($model, $request->file('image'));
            } elseif ($request->boolean('remove_image')) {
                $model->forceFill(['image_path' => null, 'thumbnail_path' => null])->save();
            }
            $this->saveStoreSettings($model, $data);
        });

        $this->afterChange();

        return redirect()->route('ecom.admin.products.edit', $model->id)->with('status', 'Product "'.$model->description.'" saved.');
    }

    /**
     * Stock adjustment with the POS's own InventoryService (same journal entry as a POS manual
     * adjustment: source_type stock_adjustment, reference ADJ-…, user and note).
     */
    public function adjust(Request $request, int $item)
    {
        $model = $this->findItem($item);
        $data = $request->validate([
            'adjust_mode' => ['required', 'in:change,set'],
            'adjust_qty' => ['required', 'numeric', 'min:-9999999', 'max:9999999'],
            'adjust_note' => ['nullable', 'string', 'max:255'],
        ], [
            'adjust_qty.required' => 'Enter the quantity.',
        ], ['adjust_qty' => 'quantity']);

        $value = (float) $data['adjust_qty'];
        $current = (float) $model->quantity_in_stock;
        $newQty = $data['adjust_mode'] === 'set' ? $value : $current + $value;
        $allowNegative = (bool) ($this->company()?->allowsNegativeStock() ?? false);
        if ($newQty < 0 && ! $allowNegative) {
            throw ValidationException::withMessages(['adjust_qty' => 'Stock cannot go below 0 (on hand now: '.$this->qty($current).').']);
        }

        try {
            app(InventoryService::class)->applyManualAdjustment($model, $data['adjust_mode'], $value, (string) ($data['adjust_note'] ?? ''), $this->user()->site_id ? (int) $this->user()->site_id : null);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['adjust_qty' => collect($e->errors())->flatten()->first() ?: 'No stock change.']);
        }

        $this->afterChange();
        $after = (float) $model->fresh()->quantity_in_stock;

        return redirect()->to(route('ecom.admin.products.edit', $model->id).'#sec-inventory')
            ->with('status', 'Stock adjusted: '.$this->qty($current).' → '.$this->qty($after).' on hand.');
    }

    private function qty(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2), '0'), '.') ?: '0';
    }

    /** Store products for pickers (promotions): sellable items matching a code / name / brand / UPC. */
    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = $this->like($q);
        $rows = StoreCatalog::query($this->companyId())
            ->where(fn ($w) => $w->where('items.item_code', 'like', $like)
                ->orWhere('items.description', 'like', $like)
                ->orWhere('items.manufacturer', 'like', $like)
                ->orWhere('items.primary_upc', 'like', $like))
            ->select('items.id', 'items.item_code', 'items.description')
            ->addSelect(DB::raw(StoreCatalog::listPriceSql().' as store_price'))
            ->orderBy('items.description')
            ->limit(15)
            ->get();

        return response()->json($rows->map(fn ($i) => [
            'id' => (int) $i->id,
            'code' => (string) $i->item_code,
            'name' => (string) ($i->description ?: $i->item_code),
            'price' => round((float) $i->store_price, 2),
        ])->values());
    }

    /** Item columns written on create and edit (same names as the POS item form). */
    private function itemAttributes(array $data): array
    {
        $tobacco = $data['tobacco_product_type'];

        return [
            'item_code' => $data['item_code'],
            'item_type' => $data['item_type'],
            'class' => $data['class'],
            'description' => $data['description'],
            'extended_description' => $data['extended_description'],
            'product_highlights' => $data['product_highlights'],
            'list_price' => $data['price'],
            'msrp' => $data['msrp'],
            'standard_cost' => $data['standard_cost'],
            'current_cost' => $data['current_cost'],
            'department_id' => $data['department_id'],
            'category_id' => $data['category_id'],
            'subcategory_id' => $data['subcategory_id'],
            'tax_schedule_id' => $data['tax_schedule_id'],
            'unit_of_measure' => $data['unit_of_measure'],
            'manufacturer' => $data['manufacturer'],
            'can_order' => $data['can_order'],
            'allow_back_order' => $data['allow_back_order'],
            'reorder_point' => $data['reorder_point'],
            'restock_level' => $data['restock_level'],
            'lead_time_days' => $data['lead_time_days'],
            'shipping_weight' => $data['shipping_weight'],
            'tare_weight' => $data['tare_weight'],
            'msa_reporting' => $data['msa_reporting'],
            'state_reporting' => $data['state_reporting'],
            'tobacco_product_type' => $tobacco,
            'tobacco_brand_code' => $tobacco && $data['tobacco_brand_code'] ? strtoupper($data['tobacco_brand_code']) : null,
            'cigarette_pack_size' => $tobacco === 'cigarettes' ? $data['cigarette_pack_size'] : null,
            'tobacco_total_oz' => in_array($tobacco, ['ryo', 'otp'], true) ? $data['tobacco_total_oz'] : null,
            'tobacco_stick_count' => in_array($tobacco, ['pc1', 'otp'], true) ? $data['tobacco_stick_count'] : null,
            'item_line_message' => $data['item_line_message'],
            'comments' => $data['comments'],
        ] + ($data['upcs_sent'] ? ['primary_upc' => $data['upcs'][0] ?? null] : []);
    }

    /**
     * Base price row (no price level, item U/M) = list price; the other rows come from the
     * "More prices" table and are replaced like the POS item form does.
     */
    private function syncPrices(Item $item, array $data, ?ItemPrice $oldBase): void
    {
        $uom = $data['unit_of_measure'];
        $base = $oldBase ?? ItemPrice::query()->where('item_id', $item->id)->whereNull('price_level_id')->where('uom', $uom)->first();
        if ($base) {
            $base->update(['uom' => $uom, 'price' => $data['price'], 'sort_order' => 0]);
        } else {
            $base = ItemPrice::query()->create(['item_id' => $item->id, 'price_level_id' => null, 'uom' => $uom, 'price' => $data['price'], 'sort_order' => 0]);
        }

        if (! $data['prices_sent']) {
            return;
        }
        ItemPrice::query()->where('item_id', $item->id)->whereKeyNot($base->id)->delete();
        foreach ($data['prices'] as $i => $row) {
            ItemPrice::query()->create([
                'item_id' => $item->id,
                'uom' => $row['uom'],
                'price_level_id' => $row['price_level_id'],
                'price' => $row['price'],
                'alias_code' => $row['alias_code'],
                'sort_order' => $i + 1,
            ]);
        }
    }

    /** @param  list<string>  $upcs  first one is the primary barcode */
    private function syncUpcs(Item $item, array $upcs): void
    {
        ItemUpc::query()->where('item_id', $item->id)->delete();
        foreach ($upcs as $i => $upc) {
            ItemUpc::query()->create(['item_id' => $item->id, 'upc' => $upc, 'is_primary' => $i === 0, 'sort_order' => $i]);
        }
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Item $item): array
    {
        $cid = $this->companyId();

        // Clean the repeatable rows before validation (blank rows are dropped, like the POS form).
        $upcs = collect((array) $request->input('upcs', []))->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '')->values()->all();
        $prices = collect((array) $request->input('prices', []))
            ->filter(fn ($r) => is_array($r))
            ->map(fn ($r) => [
                'uom' => strtoupper(trim((string) ($r['uom'] ?? ''))) ?: null,
                'price_level_id' => filled($r['price_level_id'] ?? null) ? (int) $r['price_level_id'] : null,
                'price' => trim((string) ($r['price'] ?? '')),
                'alias_code' => trim((string) ($r['alias_code'] ?? '')) ?: null,
            ])
            ->reject(fn ($r) => ! $r['uom'] && ! $r['alias_code'] && ! $r['price_level_id'] && ($r['price'] === '' || (float) $r['price'] == 0.0))
            ->values()->all();

        $request->merge([
            'item_code' => trim((string) $request->input('item_code')),
            'unit_of_measure' => strtoupper(trim((string) $request->input('unit_of_measure'))) ?: 'EA',
            'upcs' => $upcs,
            'prices' => $prices,
            'tobacco_product_type' => (string) $request->input('tobacco_product_type', '') ?: null,
            'item_type' => trim((string) $request->input('item_type', '')) ?: ($item?->item_type ?: $this->defaultItemType()),
        ]);

        $itemTypes = $this->itemTypes()->all();
        if ($item?->item_type && ! in_array($item->item_type, $itemTypes, true)) {
            $itemTypes[] = $item->item_type;
        }

        $data = $request->validate([
            'item_code' => ['required', 'string', 'max:64', Rule::unique('items', 'item_code')->where('company_id', $cid)->ignore($item?->id)],
            'item_type' => ['required', 'string', Rule::in($itemTypes)],
            'class' => ['nullable', 'string', 'max:64'],
            'description' => ['required', 'string', 'max:2000'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('company_id', $cid)],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', $cid)],
            'subcategory_id' => ['nullable', 'integer', Rule::exists('subcategories', 'id')->where('category_id', (int) $request->input('category_id'))],
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'unit_of_measure' => ['required', 'string', 'max:16'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'msrp' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'standard_cost' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'current_cost' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'tax_schedule_id' => ['nullable', 'integer', Rule::exists('tax_schedules', 'id')],
            'reorder_point' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'restock_level' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'shipping_weight' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'tare_weight' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'tobacco_product_type' => ['nullable', Rule::in(array_keys(self::TOBACCO_TYPES))],
            'tobacco_brand_code' => ['nullable', 'string', 'max:32'],
            'cigarette_pack_size' => ['nullable', 'integer', 'min:1', 'max:99'],
            'tobacco_total_oz' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'tobacco_stick_count' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'item_line_message' => ['nullable', 'string', 'max:255'],
            'comments' => ['nullable', 'string', 'max:5000'],
            'upcs' => ['array', 'max:20'],
            'upcs.*' => ['string', 'max:64'],
            'prices' => ['array', 'max:30'],
            'prices.*.uom' => ['required', 'string', 'max:16'],
            'prices.*.price_level_id' => ['nullable', 'integer', Rule::exists('price_levels', 'id')->where('company_id', $cid)],
            'prices.*.price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'prices.*.alias_code' => ['nullable', 'string', 'max:64'],
            'product_highlights' => ['nullable', 'string', 'max:5000'],
            'extended_description' => ['nullable', 'string', 'max:20000'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,bmp', 'max:8192'],
            'sell_in' => ['required', Rule::in($item && ! $item->can_sell ? array_keys(self::SELL_IN) : ['both', 'pos'])],
            'is_featured' => ['nullable', 'boolean'],
            'badge' => ['nullable', 'string', 'max:30'],
        ], [
            'item_code.unique' => 'This item code is already used by another product.',
            'description.required' => 'Product name is required.',
            'price.min' => 'Enter a price above $0.',
            'sell_in.required' => 'Choose where this product is sold.',
            'prices.*.uom.required' => 'Each extra price needs a U/M.',
            'prices.*.price.required' => 'Each extra price needs a price.',
        ]);

        // Barcodes: unique on this item and across the company's items (POS rule).
        $seen = [];
        foreach ($upcs as $i => $upc) {
            foreach (Item::scanCodeLookupKeys($upc) as $key) {
                if (isset($seen[$key])) {
                    throw ValidationException::withMessages(['upcs.'.$i => 'Barcode '.$upc.' is listed twice. Each barcode must be unique.']);
                }
                $seen[$key] = true;
            }
            $owner = Item::itemUsingUpc($cid, $upc, $item?->id);
            if ($owner) {
                throw ValidationException::withMessages(['upcs.'.$i => 'Barcode '.$upc.' is already used on item '.$owner->item_code.' — '.$owner->description.'.']);
            }
        }

        foreach (['class', 'manufacturer', 'product_highlights', 'extended_description', 'tobacco_brand_code', 'item_line_message', 'comments'] as $f) {
            $data[$f] = trim((string) ($data[$f] ?? '')) ?: null;
        }
        foreach (self::MONEY_FIELDS as $f) {
            $data[$f] = round((float) ($data[$f] ?? 0), 4);
        }
        foreach (['department_id', 'category_id', 'tax_schedule_id', 'cigarette_pack_size', 'tobacco_stick_count'] as $f) {
            $data[$f] = ($data[$f] ?? null) !== null && $data[$f] !== '' ? (int) $data[$f] : null;
        }
        $data['subcategory_id'] = $data['category_id'] && ($data['subcategory_id'] ?? null) ? (int) $data['subcategory_id'] : null;
        $data['tobacco_total_oz'] = ($data['tobacco_total_oz'] ?? null) !== null ? round((float) $data['tobacco_total_oz'], 4) : null;
        $data['tobacco_product_type'] = $data['tobacco_product_type'] ?? null;
        $data['lead_time_days'] = (int) ($data['lead_time_days'] ?? 0);
        $data['price'] = round((float) $data['price'], 2);
        $data['prices'] = array_map(fn ($r) => ['price' => round((float) $r['price'], 4)] + $r, $prices);
        $data['upcs'] = $upcs;
        $data['prices_sent'] = $item === null || $request->boolean('prices_sent');
        $data['upcs_sent'] = $item === null || $request->boolean('upcs_sent');
        foreach (['can_order', 'allow_back_order', 'msa_reporting', 'state_reporting'] as $f) {
            $data[$f] = $request->has('_flags') ? $request->boolean($f) : ($item ? (bool) $item->{$f} : in_array($f, ['can_order', 'allow_back_order'], true));
        }
        $data['is_featured'] = $request->boolean('is_featured');
        $data['badge'] = trim((string) ($data['badge'] ?? '')) ?: null;

        return $data;
    }

    private function saveStoreSettings(Item $item, array $data): void
    {
        $setting = EcomProductSetting::query()->firstOrNew(['item_id' => $item->id]);
        $hidden = $data['sell_in'] === 'pos';
        if (! $setting->exists && ! $hidden && ! $data['is_featured'] && ! $data['badge']) {
            return; // defaults: nothing to store
        }
        $setting->company_id = $this->companyId();
        $setting->is_hidden = $hidden;
        $setting->online_only = false; // the old "online only" option is retired
        $setting->is_featured = $data['is_featured'];
        $setting->badge = $data['badge'];
        $setting->save();
    }

    /** Same storage as the POS item form: public disk items/images + items/thumbnails, copied to public/uploads. */
    private function saveImage(Item $item, UploadedFile $file): void
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $name = Str::uuid().'.'.$ext;
        $path = $file->storeAs('items/images', $name, 'public');
        $thumb = 'items/thumbnails/'.$name;
        Storage::disk('public')->copy($path, $thumb);
        ItemMedia::publishToPublic($path);
        ItemMedia::publishToPublic($thumb);
        $item->forceFill(['image_path' => $path, 'thumbnail_path' => $thumb])->save();
    }

    private function itemUom(Item $item): string
    {
        return strtoupper(trim((string) $item->unit_of_measure)) ?: 'EA';
    }

    /** The no-price-level row for the item's own U/M (falls back to the first no-level row). */
    private function baseRow($prices, string $uom): ?ItemPrice
    {
        $general = $prices->filter(fn ($p) => $p->price_level_id === null)->sortBy([['sort_order', 'asc'], ['id', 'asc']]);

        return $general->first(fn ($p) => strtoupper((string) $p->uom) === $uom)
            ?? $general->first(fn ($p) => blank($p->uom));
    }

    private function findItem(int $id): Item
    {
        return Item::query()->where('company_id', $this->companyId())->findOrFail($id);
    }

    private function suggestCode(): string
    {
        for ($n = (int) Item::query()->where('company_id', $this->companyId())->where('item_code', 'like', 'WEB%')->count() + 1; ; $n++) {
            $code = 'WEB'.str_pad((string) $n, 5, '0', STR_PAD_LEFT);
            if (! Item::query()->where('company_id', $this->companyId())->where('item_code', $code)->exists()) {
                return $code;
            }
        }
    }

    private function defaultItemType(): string
    {
        $types = $this->itemTypes();

        return $types->contains('Standard Item') ? 'Standard Item' : (string) $types->first();
    }

    /** Item types set up in the POS, or its default list. */
    private function itemTypes()
    {
        try {
            $types = ItemType::query()->where('company_id', $this->companyId())->where('is_active', true)->orderBy('name')->pluck('name');
        } catch (Throwable) {
            $types = collect();
        }

        return $types->isEmpty() ? collect(self::DEFAULT_ITEM_TYPES) : $types->values();
    }

    /** @return array<string, mixed> */
    private function formData(?Item $item): array
    {
        $cid = $this->companyId();
        $types = $this->itemTypes();
        if ($item?->item_type && ! $types->contains($item->item_type)) {
            $types->push($item->item_type);
        }

        return [
            'item' => $item,
            'itemTypes' => $types,
            'departments' => Department::query()->where('company_id', $cid)->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->where('company_id', $cid)->where(fn ($q) => $q->where('is_active', true)->when($item?->category_id, fn ($w) => $w->orWhere('id', $item->category_id)))->orderBy('name')->get(['id', 'name']),
            'subcategories' => Subcategory::query()->whereIn('category_id', Category::query()->where('company_id', $cid)->select('id'))->where('is_active', true)->orderBy('name')->get(['id', 'category_id', 'name']),
            'brands' => StoreCatalog::brands($cid)->pluck('name'),
            'taxSchedules' => TaxSchedule::query()->where(fn ($q) => $q->where('company_id', $cid)->orWhereNull('company_id'))->where(fn ($q) => $q->where('is_active', true)->when($item?->tax_schedule_id, fn ($w) => $w->orWhere('id', $item->tax_schedule_id)))->orderBy('name')->get(),
            'priceLevels' => PriceLevel::query()->where('company_id', $cid)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'tobaccoTypes' => self::TOBACCO_TYPES,
            'imageUrl' => $item && ItemMedia::exists($item->image_path) ? StoreCatalog::imageUrl($item) : null,
            'stock' => $item ? (float) $item->quantity_in_stock - (float) $item->allocated_qty : null,
            'onHand' => $item ? (float) $item->quantity_in_stock : null,
            'allocated' => $item ? (float) $item->allocated_qty : null,
            'journal' => $item ? $this->journal($item) : collect(),
        ];
    }

    /** Last stock movements of the item (inventory journal), newest first. */
    private function journal(Item $item)
    {
        try {
            return InventoryJournalEntry::query()->where('item_id', $item->id)->latest('id')->limit(8)->get();
        } catch (Throwable) {
            return collect();
        }
    }

    private function afterChange(): void
    {
        EcomProductSetting::flushCache();
        StoreCatalog::forgetCache($this->companyId());
    }
}
