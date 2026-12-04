@extends('store.layouts.store')
@section('title', $list->name.' | Order lists')
@section('content')
@include('store.partials.page_hero', ['deskOnly' => true, 'eyebrow' => 'Order list', 'title' => $list->name, 'sub' => 'Change quantities, remove items, then send the whole list to your cart.', 'img' => 1, 'crumbs' => [['Account', route('ecommerce.account')], ['Order lists', route('ecommerce.lists')], [$list->name, null]], 'chips' => [$rows->count().' '.\Illuminate\Support\Str::plural('item', $rows->count()), 'Est. $'.number_format($total, 2)]])
<div class="ecom-acc max-w-5xl mx-auto px-4 py-10">
    @include('store.account.partials.mobile_topbar', ['title' => $list->name, 'backUrl' => route('ecommerce.lists')])

    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <a href="{{ route('ecommerce.lists') }}" class="text-sm font-semibold text-brand hover:underline">← All lists</a>
        <div class="flex gap-2">
            <form method="post" action="{{ route('ecommerce.lists.delete', $list) }}" onsubmit="return confirm('Delete this list? This cannot be undone.')">
                @csrf
                <button class="rounded-xl border border-line px-4 py-2.5 text-sm font-bold text-rose-700 hover:bg-rose-50">Delete list</button>
            </form>
            <form method="post" action="{{ route('ecommerce.lists.cart', $list) }}">
                @csrf
                <button class="rounded-xl bg-[#c8102e] text-white px-5 py-2.5 text-sm font-bold hover:bg-[#a50d26] transition" @disabled($rows->isEmpty())>Add all to cart</button>
            </form>
        </div>
    </div>

    <form method="post" action="{{ route('ecommerce.lists.update', $list) }}" class="rounded-2xl border border-line bg-white overflow-hidden">
        @csrf
        <div class="p-4 sm:p-5 border-b border-line flex flex-wrap items-end gap-3">
            <label class="flex-1 min-w-[200px]">
                <span class="block text-[12px] font-bold text-black/50 mb-1">List name</span>
                <input name="name" required maxlength="80" value="{{ old('name', $list->name) }}" class="w-full border border-line rounded-xl px-3.5 py-2.5 text-sm font-semibold outline-none focus:ring-2 focus:ring-[#13294b]/20">
            </label>
            <button class="rounded-xl bg-[#0a1a33] text-white px-5 py-2.5 text-sm font-bold hover:bg-[#13294b]">Save changes</button>
        </div>

        @forelse($rows as $row)
            <div class="gc-list-row {{ $row->product ? '' : 'is-off' }}">
                @if($row->product)
                    <a href="{{ route('ecommerce.product', $row->product->slug) }}" class="gc-list-row__img"><img src="{{ $row->product->image_url }}" alt="" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('img/default.png') }}';"></a>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('ecommerce.product', $row->product->slug) }}" class="font-bold text-[14px] leading-snug line-clamp-2 hover:text-brand">{{ $row->product->name }}</a>
                        <div class="text-[12px] text-black/45 mt-0.5">#{{ $row->product->sku }} · ${{ number_format($row->product->price, 2) }} each
                            @if(! $row->product->can_order)<span class="text-rose-700 font-bold"> · Out of stock</span>@elseif(! $row->product->in_stock)<span class="text-blue-700 font-bold"> · Back-order</span>@endif
                        </div>
                    </div>
                @else
                    <div class="gc-list-row__img grid place-items-center text-black/30 text-xs font-bold">N/A</div>
                    <div class="min-w-0 flex-1">
                        <div class="font-bold text-[14px] text-black/60">{{ $row->fallback ?: 'Item' }}</div>
                        <div class="text-[12px] text-rose-700 font-semibold">No longer available online. It will be skipped.</div>
                    </div>
                @endif
                <div class="flex items-center gap-3 shrink-0">
                    <input type="number" name="qty[{{ $row->id }}]" value="{{ rtrim(rtrim(number_format($row->quantity, 2, '.', ''), '0'), '.') }}" min="0" step="1" class="w-20 border border-line rounded-xl px-2.5 py-2 text-sm font-bold text-center" aria-label="Quantity">
                    <label class="inline-flex items-center gap-1.5 text-[12px] font-semibold text-black/50 cursor-pointer"><input type="checkbox" name="remove[]" value="{{ $row->id }}"> Remove</label>
                </div>
            </div>
        @empty
            <div class="p-10 text-center text-sm text-black/50">This list is empty.</div>
        @endforelse

        @if($rows->count())
            <div class="p-4 sm:p-5 flex flex-wrap items-center justify-between gap-3 bg-[#f7f8fb]">
                <span class="text-sm text-black/55">Estimated total at your current prices</span>
                <span class="text-xl font-extrabold tabular-nums">${{ number_format($total, 2) }}</span>
            </div>
        @endif
    </form>
    <p class="text-[12px] text-black/45 mt-3">Tip: set a quantity to 0 or tick Remove, then press Save changes.</p>
</div>
@endsection
