@php
    $products = $products ?? collect();
    $gridClass = $gridClass ?? 'gc-pgrid';
@endphp
<div class="{{ $gridClass }}" @if(! empty($gridId)) id="{{ $gridId }}" @endif>
    @forelse($products as $product)
        @php
            $onSale = $product->compare && $product->compare > $product->price;
            // Stock state: out of stock (can't order), back-order, or low stock (10 or fewer left).
            $canOrder = $product->can_order ?? true;
            $inStock = $product->in_stock ?? true;
            $stockQty = $product->stock ?? null;
            $stockBadge = ! $canOrder ? ['Out of stock', 'pc-stock--out']
                : (! $inStock ? ['Back-order', 'pc-stock--back']
                : ($stockQty !== null && $stockQty > 0 && $stockQty <= 10 ? ['Low stock', 'pc-stock--low'] : null));
        @endphp
        <article class="gc-card product-card pc-big flex flex-col bg-white">
            <a href="{{ route('ecommerce.product', $product->slug) }}" class="block relative m-2 mb-0 rounded-[14px] aspect-square bg-[#f3f5f9] overflow-hidden group">
                <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy"
                     class="w-full h-full object-contain p-3 transition duration-300 group-hover:scale-105"
                     onerror="this.onerror=null;this.src='{{ asset('img/default.png') }}';">
                @if($product->promo_badge)
                    <span class="absolute top-2.5 left-2.5 rounded-md bg-[#c8102e] text-white text-[10px] font-extrabold uppercase tracking-wide px-2 py-1 shadow">{{ $product->promo_badge }}</span>
                @elseif($product->is_new)
                    <span class="absolute top-2.5 left-2.5 rounded-md bg-[#0f766e] text-white text-[10px] font-extrabold uppercase tracking-wide px-2 py-1">New</span>
                @elseif($onSale)
                    <span class="absolute top-2.5 left-2.5 rounded-md bg-[#c8102e] text-white text-[10px] font-extrabold uppercase tracking-wide px-2 py-1">Sale</span>
                @endif
                @if($stockBadge)
                    <span class="pc-stock {{ $stockBadge[1] }}"><i></i>{{ $stockBadge[0] }}</span>
                @endif
            </a>
            <div class="p-3 md:p-4 pt-3 flex flex-col flex-1">
                <div class="flex items-center justify-between gap-2 text-[10.5px] font-bold uppercase tracking-wider">
                    @if($product->brand)
                        <a href="{{ route('ecommerce.shop', ['brand' => $product->brand]) }}" class="text-[#13294b] truncate hover:text-[#c8102e]">{{ $product->brand }}</a>
                    @else
                        <span></span>
                    @endif
                    <span class="text-black/35 shrink-0">#{{ $product->sku }}</span>
                </div>
                <a href="{{ route('ecommerce.product', $product->slug) }}" class="pc-name font-bold leading-snug line-clamp-2 mt-1 hover:text-brand">
                    {{ $product->name }}
                </a>
                @if($product->pack)
                    <div class="mt-1 text-[12px] text-black/45">{{ $product->pack }}</div>
                @endif
                <div class="mt-2 flex items-baseline gap-2">
                    <span class="pc-price font-extrabold tabular-nums text-[#0a1a33] tracking-tight">${{ number_format($product->price, 2) }}</span>
                    @if($onSale)
                        <span class="text-xs text-black/35 line-through tabular-nums">${{ number_format($product->compare, 2) }}</span>
                    @endif
                </div>
                <form action="{{ route('ecommerce.cart.add', absolute: false) }}" method="post" class="mt-auto pt-3 product-card-form flex gap-2">
                    @csrf
                    <input type="hidden" name="item_id" value="{{ $product->id }}">
                    <div class="flex items-center rounded-[10px] border border-line overflow-hidden shrink-0">
                        <button type="button" class="pc-qty-minus w-7 h-10 text-black/50 font-bold hover:bg-mist" aria-label="Decrease quantity">−</button>
                        <input type="number" name="quantity" value="1" min="1" class="pc-qty-input w-8 text-center text-[13px] font-bold outline-none border-0 bg-transparent" aria-label="Quantity">
                        <button type="button" class="pc-qty-plus w-7 h-10 text-black/50 font-bold hover:bg-mist" aria-label="Increase quantity">+</button>
                    </div>
                    <button type="submit" @disabled(! $canOrder) @if(! $canOrder) title="Out of stock" @endif class="pc-add gc-shine flex-1 min-w-[44px] inline-flex items-center justify-center gap-1.5 rounded-[10px] bg-gradient-to-b from-[#e0213f] to-[#c8102e] text-white text-[13px] font-bold h-10 hover:brightness-105 shadow-md shadow-red-900/20"
                            aria-label="Add {{ $product->name }} to cart">
                        <svg class="pc-add__ic" width="18" height="18" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 2h2l1.6 8h7.4l1.5-6H4.4"/><circle cx="6.5" cy="13" r="1"/><circle cx="12" cy="13" r="1"/></svg>
                        <span class="pc-add__txt">Add</span>
                    </button>
                </form>
            </div>
        </article>
    @empty
        <div class="col-span-full rounded-xl bg-white border border-dashed border-line p-10 text-center text-sm text-black/50">
            No products found in this catalog.
        </div>
    @endforelse
</div>
