@extends('store.layouts.store')
@section('title', 'Orders')
@section('content')
@include('store.partials.page_hero', ['deskOnly' => true, 'eyebrow' => 'Account', 'title' => 'Order history', 'img' => 2, 'crumbs' => [['Account', route('ecommerce.account')], ['Orders', null]], 'sub' => 'Every wholesale order, invoice and status in one place.'])
<div class="ecom-acc max-w-4xl mx-auto px-4 py-10">
    @include('store.account.partials.mobile_topbar', ['title' => 'Orders'])

    
    <div class="ecom-acc-list ecom-acc-mobile-only">
        @forelse($orders as $order)
            @php
                $meta = $metas[$order->id] ?? null;
                $invoice = $order->invoice;
            @endphp
            <div class="ecom-acc-order">
                <div class="ecom-acc-order__row">
                    <span class="font-bold">{{ $order->order_number }}</span>
                    <span class="font-bold tabular-nums">${{ number_format($order->total, 2) }}</span>
                </div>
                <div class="ecom-acc-order__row text-[12px] text-black/45">
                    <span>{{ optional($order->order_date)->format('M j, Y') }} · {{ $order->status }}@if($meta && \App\Support\EcomAdmin\EcomOrderStatus::normalize($meta->getAttribute('ecom_status')) !== 'placed') · <b class="text-[#c8102e]">{{ \App\Support\EcomAdmin\EcomOrderStatus::label($meta->getAttribute('ecom_status')) }}</b>@endif</span>
                </div>
                <div class="ecom-acc-order__row mt-2 gap-3 text-[12px] font-bold">
                    <a class="text-brand" href="{{ route('ecommerce.account.orders.show', $order) }}">View</a>
                    <form method="post" action="{{ route('ecommerce.account.orders.reorder', $order) }}" class="inline">@csrf<button type="submit" class="text-brand font-bold">↻ Reorder</button></form>
                    @php $editable = strtoupper(trim((string) $order->status)) === 'NEW' && (! $invoice || $invoice->isVoid()) && \App\Support\EcomAdmin\EcomOrderStatus::customerCanEdit($meta?->getAttribute('ecom_status')); @endphp
                    @if($editable)
                        <a class="text-brand" href="{{ route('ecommerce.account.orders.edit', $order) }}">Edit</a>
                    @endif
                    @if($meta)
                        <a class="text-brand" href="{{ route('ecommerce.track', ['token' => $meta->tracking_token]) }}">Track</a>
                    @endif
                    @if($invoice)
                        <a class="text-ink" href="{{ route('ecommerce.account.orders.invoice', $order) }}" target="_blank" rel="noopener">Invoice</a>
                        <a class="text-brand" href="{{ route('ecommerce.account.orders.invoice.download', $order) }}">Invoice PDF</a>
                    @else
                        <a class="text-ink" href="{{ route('ecommerce.account.orders.print', $order) }}" target="_blank" rel="noopener">Print</a>
                        <a class="text-ink" href="{{ route('ecommerce.account.orders.download', $order) }}">PDF</a>
                    @endif
                </div>
            </div>
        @empty
            <div class="px-4 py-8 text-sm text-center text-black/45">No orders yet.</div>
        @endforelse
    </div>

    <div class="space-y-3 ecom-acc-desktop-only">
        @forelse($orders as $order)
            @php
                $meta = $metas[$order->id] ?? null;
                $invoice = $order->invoice;
            @endphp
            <div class="rounded-2xl border bg-white p-4 text-sm flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="font-medium">{{ $order->order_number }}</div>
                    <div class="text-slate-500">
                        {{ optional($order->order_date)->format('M j, Y') }} · {{ $order->status }}
                        @if($meta && \App\Support\EcomAdmin\EcomOrderStatus::normalize($meta->getAttribute('ecom_status')) !== 'placed')
                            · <b class="text-[#c8102e]">{{ \App\Support\EcomAdmin\EcomOrderStatus::label($meta->getAttribute('ecom_status')) }}</b>
                        @endif
                        @if($invoice)
                            · Inv #{{ $invoice->displayNumber() }}
                        @endif
                    </div>
                </div>
                <div class="font-semibold tabular-nums">${{ number_format($order->total, 2) }}</div>
                <div class="flex flex-wrap items-center gap-2">
                    <form method="post" action="{{ route('ecommerce.account.orders.reorder', $order) }}" class="inline">@csrf<button type="submit" class="rounded-lg bg-[#0a1a33] text-white px-3 py-1.5 text-xs font-bold hover:bg-[#c8102e] transition">↻ Reorder</button></form>
                    <a href="{{ route('ecommerce.account.orders.show', $order) }}" class="rounded-lg border px-3 py-1.5 text-xs font-bold text-brand">View</a>
                    @php $editable = strtoupper(trim((string) $order->status)) === 'NEW' && (! $invoice || $invoice->isVoid()) && \App\Support\EcomAdmin\EcomOrderStatus::customerCanEdit($meta?->getAttribute('ecom_status')); @endphp
                    @if($editable)
                        <a href="{{ route('ecommerce.account.orders.edit', $order) }}" class="rounded-lg border px-3 py-1.5 text-xs font-bold text-brand">Edit</a>
                    @endif
                    @if($meta)
                        <a href="{{ route('ecommerce.track', ['token' => $meta->tracking_token]) }}" class="rounded-lg border px-3 py-1.5 text-xs font-bold">Track</a>
                    @endif
                    @if($invoice)
                        <a href="{{ route('ecommerce.account.orders.invoice', $order) }}" target="_blank" rel="noopener" class="rounded-lg border px-3 py-1.5 text-xs font-bold">Print invoice</a>
                        <a href="{{ route('ecommerce.account.orders.invoice.download', $order) }}" class="rounded-lg bg-brand text-white px-3 py-1.5 text-xs font-bold">Invoice PDF</a>
                    @else
                        <a href="{{ route('ecommerce.account.orders.print', $order) }}" target="_blank" rel="noopener" class="rounded-lg border px-3 py-1.5 text-xs font-bold">Print</a>
                        <a href="{{ route('ecommerce.account.orders.download', $order) }}" class="rounded-lg border px-3 py-1.5 text-xs font-bold">Download PDF</a>
                    @endif
                </div>
            </div>
        @empty
            <div class="rounded-2xl border bg-white p-8 text-sm text-center text-slate-500">No orders yet.</div>
        @endforelse
    </div>
    <div class="mt-6 px-3 lg:px-0">{{ $orders->links() }}</div>
</div>
@endsection
