@extends('store.layouts.store')
@section('title', 'Order lists')
@section('content')
@include('store.partials.page_hero', ['deskOnly' => true, 'eyebrow' => 'Account', 'title' => 'Order lists', 'sub' => 'Keep lists of what you order every week and send a whole list to the cart in one click.', 'img' => 2, 'crumbs' => [['Account', route('ecommerce.account')], ['Order lists', null]], 'chips' => [$lists->count().' '.\Illuminate\Support\Str::plural('list', $lists->count()), 'One-click reorder']])
<div class="ecom-acc max-w-5xl mx-auto px-4 py-10">
    @include('store.account.partials.mobile_topbar', ['title' => 'Order lists'])

    <div class="gc-lists-new">
        <div class="min-w-0">
            <div class="font-extrabold text-[15px]">Save your current cart as a list</div>
            <p class="text-[13px] text-black/55 mt-0.5">
                @if(($cart_totals['count'] ?? 0) > 0)
                    Your cart has {{ $cart_totals['count'] }} {{ \Illuminate\Support\Str::plural('case', $cart_totals['count']) }}. Give the list a name you'll recognise.
                @else
                    Add products to your cart first, or open a past order and choose <b>Save as list</b>.
                @endif
            </p>
        </div>
        @if(($cart_totals['count'] ?? 0) > 0)
            <form method="post" action="{{ route('ecommerce.lists.from_cart') }}" class="flex gap-2 w-full sm:w-auto">
                @csrf
                <input name="name" required maxlength="80" value="{{ old('name') }}" placeholder="e.g. Weekly tobacco" class="flex-1 sm:w-56 border border-line rounded-xl px-3.5 py-2.5 text-sm outline-none focus:ring-2 focus:ring-[#13294b]/20">
                <button class="rounded-xl bg-[#c8102e] text-white px-4 py-2.5 text-sm font-bold hover:bg-[#a50d26] transition whitespace-nowrap">Save list</button>
            </form>
        @else
            <a href="{{ route('ecommerce.account.orders') }}" class="rounded-xl border border-line px-4 py-2.5 text-sm font-bold text-[#13294b] hover:bg-mist whitespace-nowrap">My orders →</a>
        @endif
    </div>

    @if($lists->isEmpty())
        <div class="rounded-2xl border border-dashed border-line bg-white p-10 text-center mt-6">
            <div class="mx-auto w-14 h-14 rounded-2xl grid place-items-center bg-[#0a1a33] text-[#e8c46a] mb-4">
                <svg width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/></svg>
            </div>
            <div class="font-extrabold text-lg">No order lists yet</div>
            <p class="text-sm text-black/55 mt-1 max-w-md mx-auto">Lists make repeat ordering fast: one list for cigarettes, one for snacks, one for drinks. Restock any of them in one click.</p>
        </div>
    @else
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 mt-6">
            @foreach($lists as $list)
                <div class="gc-list-card">
                    <a href="{{ route('ecommerce.lists.show', $list) }}" class="block">
                        <div class="flex items-start justify-between gap-3">
                            <span class="gc-list-card__ic" aria-hidden="true">{{ mb_strtoupper(mb_substr($list->name, 0, 1)) }}</span>
                            <span class="text-[11px] font-bold text-black/40">{{ $list->updated_at?->diffForHumans() }}</span>
                        </div>
                        <div class="font-extrabold text-[16px] mt-3 truncate">{{ $list->name }}</div>
                        <div class="text-[13px] text-black/50">{{ $list->items_count }} {{ \Illuminate\Support\Str::plural('item', $list->items_count) }}</div>
                    </a>
                    <div class="flex gap-2 mt-4">
                        <form method="post" action="{{ route('ecommerce.lists.cart', $list) }}" class="flex-1">
                            @csrf
                            <button class="w-full rounded-xl bg-[#c8102e] text-white py-2.5 text-[13px] font-bold hover:bg-[#a50d26] transition" @disabled($list->items_count < 1)>Add all to cart</button>
                        </form>
                        <a href="{{ route('ecommerce.lists.show', $list) }}" class="rounded-xl border border-line px-3.5 py-2.5 text-[13px] font-bold text-[#13294b] hover:bg-mist">Edit</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
