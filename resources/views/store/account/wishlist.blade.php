@extends('store.layouts.store')
@section('title', 'Wishlist')
@section('content')
@include('store.partials.page_hero', ['deskOnly' => true, 'eyebrow' => 'Account', 'title' => 'Wishlist', 'img' => 3, 'crumbs' => [['Account', route('ecommerce.account')], ['Wishlist', null]], 'sub' => 'Items you saved for your next order.'])
<div class="ecom-acc max-w-5xl mx-auto px-4 py-10">
    @include('store.account.partials.mobile_topbar', ['title' => 'Wishlist'])
        <div class="px-1 lg:px-0">
        @include('store.partials.product_grid', ['products' => $items->pluck('product')->filter()])
    </div>
</div>
@endsection
