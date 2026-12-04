@extends('ecom-admin.layouts.app')

@section('title', $item ? 'Edit product' : 'Add product')

@section('actions')
    <a href="{{ route('ecom.admin.products') }}" class="ea-btn ea-btn-ghost">@include('ecom-admin.partials.icon', ['name' => 'back']) <span class="ea-hide-sm">Products</span></a>
    @if ($item)
        <a href="{{ route('ecom.admin.products.create') }}" class="ea-btn ea-btn-dark">@include('ecom-admin.partials.icon', ['name' => 'plus']) <span class="ea-hide-sm">Add another</span></a>
    @endif
@endsection

@section('content')
    @php
        $sent = (bool) old('_sent');
        $v = fn (string $key, $default = null) => old($key, $values[$key] ?? $default);
        $chk = fn (string $key) => (bool) ($sent ? old($key) : ($values[$key] ?? false));
        $err = fn (string $key) => $errors->first($key);
        $bad = fn (string $key) => $errors->has($key) ? 'is-bad' : '';
        $upcList = $sent ? array_values(array_filter((array) old('upcs', []), fn ($u) => trim((string) $u) !== '')) : $upcRows;
        $priceList = $sent ? array_values((array) old('prices', [])) : $priceRows;
        $tobacco = (string) $v('tobacco_product_type', '');
        $sellIn = $v('sell_in', 'both');
        $sellHelp = ['both' => 'Sold online and at the POS counter', 'pos' => 'Only at the POS counter. Hidden online', 'off' => '"Can sell" is off. Not sold anywhere'];
        $sellOpts = \App\Http\Controllers\EcomAdmin\EcomAdminProductFormController::SELL_IN;
        if (($values['sell_in'] ?? 'both') !== 'off') { unset($sellOpts['off']); }
        $rowErr = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'prices.') || str_starts_with($k, 'upcs.'));
    @endphp

    <div class="ea-callout">
        @include('ecom-admin.partials.icon', ['name' => 'box'])
        <p>
            @if ($item)
                Same fields as the POS item form. Changes update this product everywhere (online store and POS). <b>Stock</b> is not edited here; it moves with POS receiving and adjustments.
            @else
                Same fields as the POS item form. The product is saved to the item list too, because online orders become sales orders. Add <b>stock</b> with receiving or an adjustment; until then it shows as out of stock but can still be ordered.
            @endif
        </p>
    </div>

    <form method="POST" action="{{ $item ? route('ecom.admin.products.save', $item->id) : route('ecom.admin.products.store') }}" enctype="multipart/form-data" class="ea-grid-side ea-pform" id="eaProduct" novalidate>
        @csrf
        <input type="hidden" name="_sent" value="1">
        <input type="hidden" name="_flags" value="1">
        <input type="hidden" name="prices_sent" value="1">
        <input type="hidden" name="upcs_sent" value="1">

        <div class="ea-stack">
            <nav class="ea-jump" aria-label="Form sections">
                <a href="#sec-general">General</a><a href="#sec-barcodes">Barcodes</a><a href="#sec-pricing">Pricing</a><a href="#sec-inventory">Inventory</a><a href="#sec-tobacco">Tobacco &amp; reporting</a><a href="#sec-desc">Description</a>
            </nav>

            <section class="ea-card ea-reveal" id="sec-general">
                <header class="ea-card-head"><h3>General</h3></header>
                <div class="ea-fgrid">
                    <label class="ea-field ea-span-2"><span>Description (product name) <i class="ea-req">*</i></span>
                        <input type="text" name="description" value="{{ $v('description') }}" maxlength="2000" required class="ea-input {{ $bad('description') }}" placeholder="e.g. Marlboro Red Kings 10 Pack">
                        @if ($err('description'))<em class="ea-ferr">{{ $err('description') }}</em>@endif
                    </label>
                    <label class="ea-field"><span>Item code <i class="ea-req">*</i></span>
                        <input type="text" name="item_code" value="{{ $v('item_code') }}" maxlength="64" required class="ea-input {{ $bad('item_code') }}">
                        @if ($err('item_code'))<em class="ea-ferr">{{ $err('item_code') }}</em>@else<small class="ea-muted ea-fnote">Unique code for this item</small>@endif
                    </label>
                    <label class="ea-field"><span>Item type</span>
                        <select name="item_type" class="ea-input ea-select {{ $bad('item_type') }}">
                            @foreach ($itemTypes as $t)
                                <option value="{{ $t }}" @selected($v('item_type', 'Standard Item') === $t)>{{ $t }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="ea-field"><span>Class</span>
                        <input type="text" name="class" value="{{ $v('class') }}" maxlength="64" class="ea-input" placeholder="Optional">
                    </label>
                    <label class="ea-field"><span>Department</span>
                        <select name="department_id" class="ea-input ea-select">
                            <option value="">None</option>
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" @selected((int) $v('department_id') === (int) $d->id)>{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="ea-field"><span>Category</span>
                        <select name="category_id" class="ea-input ea-select {{ $bad('category_id') }}" id="eaCat">
                            <option value="">No category</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" @selected((int) $v('category_id') === (int) $c->id)>{{ \App\Support\Store\StoreCatalog::displayName((string) $c->name) }}</option>
                            @endforeach
                        </select>
                        @if ($err('category_id'))<em class="ea-ferr">{{ $err('category_id') }}</em>@endif
                    </label>
                    <label class="ea-field"><span>Subcategory</span>
                        <select name="subcategory_id" class="ea-input ea-select" id="eaSub">
                            <option value="">None</option>
                            @foreach ($subcategories as $s)
                                <option value="{{ $s->id }}" data-cat="{{ $s->category_id }}" @selected((int) $v('subcategory_id') === (int) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                        @if ($err('subcategory_id'))<em class="ea-ferr">{{ $err('subcategory_id') }}</em>@endif
                    </label>
                    <label class="ea-field"><span>Manufacturer / brand</span>
                        <input type="text" name="manufacturer" value="{{ $v('manufacturer') }}" maxlength="100" list="eaBrands" class="ea-input" placeholder="Pick or type a brand">
                        <datalist id="eaBrands">@foreach ($brands as $b)<option value="{{ $b }}">@endforeach</datalist>
                    </label>
                </div>
            </section>

            <section class="ea-card ea-reveal" id="sec-barcodes">
                <header class="ea-card-head"><h3>UPC / barcodes</h3><button type="button" class="ea-btn ea-btn-sm ea-btn-ghost" data-add="upc">@include('ecom-admin.partials.icon', ['name' => 'plus']) Add barcode</button></header>
                <p class="ea-muted ea-small">The first barcode is the primary UPC. Each barcode must be unique.</p>
                <ul class="ea-rows" id="eaUpcs">
                    @foreach ($upcList as $i => $u)
                        <li class="ea-row">
                            <span class="ea-row-tag">{{ $i === 0 ? 'Primary' : '#'.($i + 1) }}</span>
                            <input type="text" name="upcs[]" value="{{ $u }}" maxlength="64" inputmode="numeric" class="ea-input {{ $bad('upcs.'.$i) }}" aria-label="Barcode {{ $i + 1 }}">
                            <button type="button" class="ea-iconbtn ea-row-x" aria-label="Remove barcode">&times;</button>
                        </li>
                    @endforeach
                </ul>
                <p class="ea-muted ea-small ea-rows-empty" @if (count($upcList)) hidden @endif>No barcode yet.</p>
                <template id="eaUpcTpl"><li class="ea-row"><span class="ea-row-tag"></span><input type="text" name="upcs[]" maxlength="64" inputmode="numeric" class="ea-input" aria-label="Barcode"><button type="button" class="ea-iconbtn ea-row-x" aria-label="Remove barcode">&times;</button></li></template>
            </section>

            <section class="ea-card ea-reveal" id="sec-pricing">
                <header class="ea-card-head"><h3>Pricing</h3></header>
                <div class="ea-fgrid ea-fgrid-3">
                    <label class="ea-field"><span>List price ($) <i class="ea-req">*</i></span>
                        <input type="number" name="price" value="{{ $v('price') }}" min="0.01" step="0.01" required inputmode="decimal" class="ea-input {{ $bad('price') }}" placeholder="0.00">
                        @if ($err('price'))<em class="ea-ferr">{{ $err('price') }}</em>@else<small class="ea-muted ea-fnote">Base price per U/M, no price level</small>@endif
                    </label>
                    <label class="ea-field"><span>U/M</span>
                        <input type="text" name="unit_of_measure" value="{{ $v('unit_of_measure', 'EA') }}" maxlength="16" list="eaUoms" class="ea-input ea-upper">
                    </label>
                    <label class="ea-field"><span>MSRP ($)</span>
                        <input type="number" name="msrp" value="{{ $v('msrp') }}" min="0" step="0.01" inputmode="decimal" class="ea-input {{ $bad('msrp') }}" placeholder="0.00">
                    </label>
                    <label class="ea-field"><span>Standard cost ($)</span>
                        <input type="number" name="standard_cost" value="{{ $v('standard_cost') }}" min="0" step="0.0001" inputmode="decimal" class="ea-input {{ $bad('standard_cost') }}" placeholder="0.00">
                    </label>
                    <label class="ea-field"><span>Current cost ($)</span>
                        <input type="number" name="current_cost" value="{{ $v('current_cost') }}" min="0" step="0.0001" inputmode="decimal" class="ea-input {{ $bad('current_cost') }}" placeholder="0.00">
                    </label>
                    <label class="ea-field"><span>Tax schedule</span>
                        <select name="tax_schedule_id" class="ea-input ea-select">
                            <option value="">None</option>
                            @foreach ($taxSchedules as $t)
                                <option value="{{ $t->id }}" @selected((int) $v('tax_schedule_id') === (int) $t->id)>{{ $t->name ?: $t->code }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <datalist id="eaUoms"><option value="EA"><option value="PK"><option value="BX"><option value="CS"><option value="CTN"><option value="DZ"></datalist>

                <div class="ea-subhead"><h4>More prices <small class="ea-muted">(other U/M, price levels, alias codes)</small></h4><button type="button" class="ea-btn ea-btn-sm ea-btn-ghost" data-add="price">@include('ecom-admin.partials.icon', ['name' => 'plus']) Add price</button></div>
                <div class="ea-ptable" id="eaPrices">
                    <div class="ea-ptable-head" @if (! count($priceList)) hidden @endif><span>U/M</span><span>Price level</span><span>Price ($)</span><span>Alias code</span><span></span></div>
                    @foreach ($priceList as $i => $p)
                        <div class="ea-ptable-row">
                            <input type="text" name="prices[{{ $i }}][uom]" value="{{ $p['uom'] ?? '' }}" maxlength="16" list="eaUoms" class="ea-input ea-upper {{ $bad('prices.'.$i.'.uom') }}" aria-label="U/M" placeholder="U/M">
                            <select name="prices[{{ $i }}][price_level_id]" class="ea-input ea-select" aria-label="Price level">
                                <option value="">All customers</option>
                                @foreach ($priceLevels as $pl)
                                    <option value="{{ $pl->id }}" @selected((int) ($p['price_level_id'] ?? 0) === (int) $pl->id)>{{ $pl->name }}</option>
                                @endforeach
                            </select>
                            <input type="number" name="prices[{{ $i }}][price]" value="{{ $p['price'] ?? '' }}" min="0" step="0.0001" inputmode="decimal" class="ea-input {{ $bad('prices.'.$i.'.price') }}" aria-label="Price" placeholder="0.00">
                            <input type="text" name="prices[{{ $i }}][alias_code]" value="{{ $p['alias_code'] ?? '' }}" maxlength="64" class="ea-input" aria-label="Alias code" placeholder="Optional">
                            <button type="button" class="ea-iconbtn ea-row-x" aria-label="Remove price">&times;</button>
                        </div>
                    @endforeach
                </div>
                <p class="ea-muted ea-small ea-rows-empty" id="eaPricesEmpty" @if (count($priceList)) hidden @endif>Only the list price. Add a row for a case price, a price level or an alias code.</p>
                @if ($rowErr->isNotEmpty())<em class="ea-ferr">{{ $rowErr->flatten()->first() }}</em>@endif
                <template id="eaPriceTpl">
                    <div class="ea-ptable-row">
                        <input type="text" data-n="uom" maxlength="16" list="eaUoms" class="ea-input ea-upper" aria-label="U/M" placeholder="U/M">
                        <select data-n="price_level_id" class="ea-input ea-select" aria-label="Price level"><option value="">All customers</option>@foreach ($priceLevels as $pl)<option value="{{ $pl->id }}">{{ $pl->name }}</option>@endforeach</select>
                        <input type="number" data-n="price" min="0" step="0.0001" inputmode="decimal" class="ea-input" aria-label="Price" placeholder="0.00">
                        <input type="text" data-n="alias_code" maxlength="64" class="ea-input" aria-label="Alias code" placeholder="Optional">
                        <button type="button" class="ea-iconbtn ea-row-x" aria-label="Remove price">&times;</button>
                    </div>
                </template>
            </section>

            <section class="ea-card ea-reveal" id="sec-inventory">
                <header class="ea-card-head"><h3>Inventory</h3></header>
                @php $fq = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.') ?: '0'; @endphp
                @if ($item)
                    <div class="ea-stockbar">
                        <div><small>On hand</small><b>{{ $fq($onHand) }}</b></div>
                        <div><small>On open orders</small><b>{{ $fq($allocated) }}</b></div>
                        <div @class(['is-out' => $stock <= 0])><small>Available</small><b>{{ $fq($stock) }}</b></div>
                    </div>
                    <div class="ea-adjust" id="eaAdjustBox">
                        <h4>Stock adjustment</h4>
                        <div class="ea-adjust-row">
                            <div class="ea-seg ea-seg-radio ea-adjust-mode">
                                <label><input type="radio" name="adjust_mode" value="change" form="eaAdjust" @checked(old('adjust_mode', 'change') === 'change')><span>Add / remove</span></label>
                                <label><input type="radio" name="adjust_mode" value="set" form="eaAdjust" @checked(old('adjust_mode') === 'set')><span>Set on hand to</span></label>
                            </div>
                            <input type="number" name="adjust_qty" form="eaAdjust" value="{{ old('adjust_qty') }}" step="any" class="ea-input ea-adjust-qty {{ $bad('adjust_qty') }}" placeholder="e.g. 24 or -3" aria-label="Quantity">
                            <input type="text" name="adjust_note" form="eaAdjust" value="{{ old('adjust_note') }}" maxlength="255" class="ea-input ea-grow" placeholder="Reason (optional), e.g. Opening stock, damaged" aria-label="Reason">
                            <button type="submit" form="eaAdjust" class="ea-btn ea-btn-sm ea-btn-red" data-confirm="Apply this stock adjustment? It is saved in the inventory journal.">Apply</button>
                        </div>
                        @if ($err('adjust_qty'))<em class="ea-ferr">{{ $err('adjust_qty') }}</em>@else<small class="ea-muted ea-fnote">Saved in the inventory journal like a POS adjustment. Use a minus number to remove stock.</small>@endif
                    </div>
                    @if ($journal->isNotEmpty())
                        <div class="ea-journal">
                            <h4>Recent stock movements</h4>
                            <table class="ea-table ea-table-stack">
                                <thead><tr><th>Date</th><th>Type</th><th class="ea-r">Change</th><th class="ea-r">After</th><th>Note</th></tr></thead>
                                <tbody>
                                @foreach ($journal as $j)
                                    <tr>
                                        <td data-l="Date">{{ optional($j->created_at)->format('M j, Y g:i A') }}</td>
                                        <td data-l="Type"><span class="ea-tag">{{ method_exists($j, 'entryKindLabel') ? $j->entryKindLabel() : 'Inventory' }}</span></td>
                                        <td data-l="Change" @class(['ea-r', 'ea-strong', 'ea-red' => (float) $j->qty_change < 0, 'ea-green-t' => (float) $j->qty_change > 0])>{{ (float) $j->qty_change > 0 ? '+' : '' }}{{ $fq($j->qty_change) }}</td>
                                        <td data-l="After" class="ea-r">{{ $fq($j->qty_after) }}</td>
                                        <td data-l="Note" class="ea-small">{{ $j->notes }}@if ($j->reference) <span class="ea-muted">· {{ $j->reference }}</span>@endif</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @else
                    <p class="ea-muted ea-small">Stock starts at 0, like in the POS. After saving, use <b>Stock adjustment</b> on this page to add the opening stock.</p>
                @endif
                <div class="ea-fgrid ea-fgrid-3 ea-mt">
                    <label class="ea-field"><span>Reorder point</span><input type="number" name="reorder_point" value="{{ $v('reorder_point') }}" min="0" step="any" class="ea-input {{ $bad('reorder_point') }}" placeholder="0"></label>
                    <label class="ea-field"><span>Restock level</span><input type="number" name="restock_level" value="{{ $v('restock_level') }}" min="0" step="any" class="ea-input {{ $bad('restock_level') }}" placeholder="0"></label>
                    <label class="ea-field"><span>Lead time (days)</span><input type="number" name="lead_time_days" value="{{ $v('lead_time_days') }}" min="0" step="1" class="ea-input {{ $bad('lead_time_days') }}" placeholder="0"></label>
                    <label class="ea-field"><span>Shipping weight</span><input type="number" name="shipping_weight" value="{{ $v('shipping_weight') }}" min="0" step="any" class="ea-input {{ $bad('shipping_weight') }}" placeholder="0"></label>
                    <label class="ea-field"><span>Tare weight</span><input type="number" name="tare_weight" value="{{ $v('tare_weight') }}" min="0" step="any" class="ea-input {{ $bad('tare_weight') }}" placeholder="0"></label>
                </div>
                <div class="ea-checks ea-mt">
                    <label class="ea-check"><input type="checkbox" name="can_order" value="1" @checked($chk('can_order'))> <span>Can order (purchase from suppliers)</span></label>
                    <label class="ea-check"><input type="checkbox" name="allow_back_order" value="1" @checked($chk('allow_back_order'))> <span>Allow back order</span></label>
                </div>
            </section>

            <section class="ea-card ea-reveal" id="sec-tobacco">
                <header class="ea-card-head"><h3>Tobacco &amp; reporting</h3></header>
                <div class="ea-checks">
                    <label class="ea-check"><input type="checkbox" name="msa_reporting" value="1" @checked($chk('msa_reporting'))> <span>MSA reporting</span></label>
                    <label class="ea-check"><input type="checkbox" name="state_reporting" value="1" @checked($chk('state_reporting'))> <span>State reporting</span></label>
                </div>
                <p class="ea-muted ea-small ea-mt">Unchecked items are left out of that filing.</p>
                <div class="ea-fgrid ea-fgrid-3 ea-mt">
                    <label class="ea-field"><span>Tobacco type</span>
                        <select name="tobacco_product_type" class="ea-input ea-select" id="eaTob">
                            <option value="">— Not tobacco —</option>
                            @foreach ($tobaccoTypes as $key => $label)
                                <option value="{{ $key }}" @selected($tobacco === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="ea-field" data-tob="cigarettes otp pc1 ryo"><span>Brand code</span><input type="text" name="tobacco_brand_code" value="{{ $v('tobacco_brand_code') }}" maxlength="32" class="ea-input ea-upper"></label>
                    <label class="ea-field" data-tob="cigarettes"><span>Cig pack size</span><input type="number" name="cigarette_pack_size" value="{{ $v('cigarette_pack_size') }}" min="1" max="99" step="1" class="ea-input {{ $bad('cigarette_pack_size') }}" placeholder="20 / 25"></label>
                    <label class="ea-field" data-tob="ryo otp"><span>Total oz (RYO)</span><input type="number" name="tobacco_total_oz" value="{{ $v('tobacco_total_oz') }}" min="0" step="any" class="ea-input {{ $bad('tobacco_total_oz') }}"></label>
                    <label class="ea-field" data-tob="pc1 otp"><span>Stick count (PC1)</span><input type="number" name="tobacco_stick_count" value="{{ $v('tobacco_stick_count') }}" min="0" step="1" class="ea-input {{ $bad('tobacco_stick_count') }}"></label>
                </div>
            </section>

            <section class="ea-card ea-reveal" id="sec-desc">
                <header class="ea-card-head"><h3>Description &amp; notes</h3></header>
                <div class="ea-fgrid">
                    <label class="ea-field ea-span-2"><span>Highlights <small class="ea-muted">(one per line, shown as bullet points online)</small></span>
                        <textarea name="product_highlights" rows="4" maxlength="5000" class="ea-input ea-textarea">{{ $v('product_highlights') }}</textarea>
                    </label>
                    <label class="ea-field ea-span-2"><span>Full description</span>
                        <textarea name="extended_description" rows="5" maxlength="20000" class="ea-input ea-textarea">{{ $v('extended_description') }}</textarea>
                    </label>
                    <label class="ea-field ea-span-2"><span>Line message <small class="ea-muted">(printed on order lines)</small></span>
                        <input type="text" name="item_line_message" value="{{ $v('item_line_message') }}" maxlength="255" class="ea-input">
                    </label>
                    <label class="ea-field ea-span-2"><span>Comments <small class="ea-muted">(internal)</small></span>
                        <textarea name="comments" rows="3" maxlength="5000" class="ea-input ea-textarea">{{ $v('comments') }}</textarea>
                    </label>
                </div>
            </section>
        </div>

        <div class="ea-stack ea-sticky">
            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Photo</h3></header>
                <label class="ea-drop" id="eaDrop">
                    <img id="eaPreview" src="{{ $imageUrl ?? '' }}" alt="" @if (! $imageUrl) hidden @endif>
                    <span class="ea-drop-txt" id="eaDropTxt" @if ($imageUrl) hidden @endif>@include('ecom-admin.partials.icon', ['name' => 'image'])<b>Choose a photo</b><small>JPG, PNG, WEBP · up to 8 MB</small></span>
                    <input type="file" name="image" accept="image/*" id="eaFile">
                </label>
                @if ($err('image'))<em class="ea-ferr">{{ $err('image') }}</em>@endif
                @if ($imageUrl)
                    <label class="ea-check ea-mt"><input type="checkbox" name="remove_image" value="1"> <span>Remove photo</span></label>
                @endif
            </section>

            <section class="ea-card ea-reveal" style="--d:.05s">
                <header class="ea-card-head"><h3>Where to sell</h3></header>
                <div class="ea-choices" role="radiogroup" aria-label="Sell in">
                    @foreach ($sellOpts as $key => $label)
                        <label class="ea-choice">
                            <input type="radio" name="sell_in" value="{{ $key }}" @checked($sellIn === $key)>
                            <span><b>{{ $label }}</b><small>{{ $sellHelp[$key] }}</small></span>
                        </label>
                    @endforeach
                </div>
                @if ($err('sell_in'))<em class="ea-ferr">{{ $err('sell_in') }}</em>@endif
                <label class="ea-switch ea-mt"><input type="checkbox" name="is_featured" value="1" @checked($chk('is_featured'))><span class="ea-switch-ui"></span><span><b>Featured</b><small>Leads the home page Featured rail</small></span></label>
                <label class="ea-field ea-mt"><span>Badge <small class="ea-muted">(e.g. HOT, NEW, BEST DEAL)</small></span>
                    <input type="text" name="badge" value="{{ $v('badge') }}" maxlength="30" class="ea-input" placeholder="No badge">
                </label>
            </section>

            <div class="ea-savebar">
                <button type="submit" class="ea-btn ea-btn-dark ea-btn-block">@include('ecom-admin.partials.icon', ['name' => 'check']) {{ $item ? 'Save changes' : 'Add product' }}</button>
            </div>
        </div>
    </form>
    @if ($item)
        <form method="POST" action="{{ route('ecom.admin.products.adjust', $item->id) }}" id="eaAdjust" hidden>@csrf</form>
    @endif
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('eaProduct');
    var cat = document.getElementById('eaCat'), sub = document.getElementById('eaSub');
    function syncSubs() {
        var c = cat.value, any = false;
        Array.prototype.forEach.call(sub.options, function (o) {
            if (!o.value) return;
            var ok = c !== '' && o.getAttribute('data-cat') === c;
            o.hidden = !ok; o.disabled = !ok; if (ok) any = true;
            if (!ok && o.selected) sub.value = '';
        });
        sub.disabled = !any;
    }
    cat.addEventListener('change', syncSubs); syncSubs();

    var tob = document.getElementById('eaTob');
    function syncTob() {
        form.querySelectorAll('[data-tob]').forEach(function (el) {
            var on = tob.value !== '' && el.getAttribute('data-tob').split(' ').indexOf(tob.value) !== -1;
            el.hidden = !on;
            el.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
        });
    }
    tob.addEventListener('change', syncTob); syncTob();

    var upcs = document.getElementById('eaUpcs');
    function syncUpcs() {
        Array.prototype.forEach.call(upcs.children, function (li, i) { li.querySelector('.ea-row-tag').textContent = i === 0 ? 'Primary' : '#' + (i + 1); });
        upcs.parentNode.querySelector('.ea-rows-empty').hidden = upcs.children.length > 0;
    }
    // Price rows are renamed in order so the server always gets prices[0..n].
    var prices = document.getElementById('eaPrices');
    function syncPrices() {
        var rows = prices.querySelectorAll('.ea-ptable-row');
        rows.forEach(function (row, i) {
            row.querySelectorAll('[name], [data-n]').forEach(function (el) {
                var n = el.getAttribute('data-n') || el.name.replace(/^prices\[\d+\]\[(\w+)\]$/, '$1');
                el.setAttribute('data-n', n); el.name = 'prices[' + i + '][' + n + ']';
            });
        });
        prices.querySelector('.ea-ptable-head').hidden = rows.length === 0;
        document.getElementById('eaPricesEmpty').hidden = rows.length > 0;
    }
    form.addEventListener('click', function (e) {
        var x = e.target.closest('.ea-row-x');
        if (x) { (x.closest('.ea-row') || x.closest('.ea-ptable-row')).remove(); syncUpcs(); syncPrices(); return; }
        var add = e.target.closest('[data-add]');
        if (!add) return;
        var kind = add.getAttribute('data-add');
        var node = document.getElementById(kind === 'upc' ? 'eaUpcTpl' : 'eaPriceTpl').content.firstElementChild.cloneNode(true);
        (kind === 'upc' ? upcs : prices).appendChild(node);
        if (kind === 'upc') syncUpcs(); else syncPrices();
        node.querySelector('input').focus();
    });
    syncPrices();

    var file = document.getElementById('eaFile'), img = document.getElementById('eaPreview'), txt = document.getElementById('eaDropTxt');
    file.addEventListener('change', function () {
        var f = file.files && file.files[0];
        if (!f) return;
        img.src = URL.createObjectURL(f); img.hidden = false; txt.hidden = true;
    });
})();
</script>
@endpush
