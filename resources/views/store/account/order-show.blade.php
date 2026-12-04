@extends('store.layouts.store')
@section('title', 'Order '.$order->order_number)
@section('content')
@include('store.partials.page_hero', ['deskOnly' => true, 'eyebrow' => 'Account', 'title' => 'Order '.$order->order_number, 'img' => 2, 'crumbs' => [['Account', route('ecommerce.account')], ['Orders', route('ecommerce.account.orders')], [$order->order_number, null]]])
<div class="ecom-acc max-w-4xl mx-auto px-4 py-10">
    @include('store.account.partials.mobile_topbar', ['title' => 'Order details'])

    <div class="mb-6 ecom-acc-desktop-only">
        <a href="{{ route('ecommerce.account.orders') }}" class="text-sm font-semibold text-brand hover:underline">← Back to orders</a>
    </div>

    <div class="rounded-2xl border bg-white p-4 sm:p-6 space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="text-lg font-bold">{{ $order->order_number }}</div>
                <div class="text-sm text-black/50 mt-1">
                    {{ optional($order->order_date)->format('M j, Y') ?: '—' }}
                    · <span class="font-medium text-ink">{{ $order->status }}</span>
                    @if($meta && \App\Support\EcomAdmin\EcomOrderStatus::normalize($meta->getAttribute('ecom_status')) !== 'placed')
                        · <span class="font-bold text-[#c8102e]">{{ \App\Support\EcomAdmin\EcomOrderStatus::label($meta->getAttribute('ecom_status')) }}</span>
                    @endif
                </div>
                @if($invoice)
                    <div class="mt-2 text-sm text-emerald-700 font-semibold">
                        Invoice #{{ $invoice->displayNumber() }}
                        <span class="font-normal text-emerald-700/70">· {{ optional($invoice->invoice_date)->format('M j, Y') }}</span>
                    </div>
                @endif
            </div>
            <div class="text-right">
                <div class="text-xl font-extrabold tabular-nums">${{ number_format((float) $order->total, 2) }}</div>
                <div class="flex flex-wrap justify-end gap-2 mt-3">
                    <form method="post" action="{{ route('ecommerce.account.orders.reorder', $order) }}" class="inline">@csrf<button type="submit" class="rounded-lg bg-[#c8102e] text-white px-3 py-1.5 text-xs font-bold hover:bg-[#a50d26] transition">↻ Reorder all items</button></form>
                    <form method="post" action="{{ route('ecommerce.lists.from_order', $order) }}" class="inline">@csrf<button type="submit" class="rounded-lg border px-3 py-1.5 text-xs font-bold text-[#13294b]">☰ Save as list</button></form>
                    @if(! empty($canEdit))
                        <a href="{{ route('ecommerce.account.orders.edit', $order) }}" class="rounded-lg border px-3 py-1.5 text-xs font-bold text-brand">Edit</a>
                    @endif
                    @if($meta)
                        <a href="{{ route('ecommerce.track', ['token' => $meta->tracking_token]) }}" class="rounded-lg border px-3 py-1.5 text-xs font-bold text-brand">Track</a>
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
        </div>

        <div class="grid sm:grid-cols-2 gap-4 text-sm border-t pt-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wide text-black/40 mb-1">Ship to</div>
                <div class="font-semibold">{{ $order->ship_to_name ?: $order->bill_to_name }}</div>
                <div class="text-black/60 whitespace-pre-line">{{ collect([
                    $order->ship_to_address ?: $order->bill_to_address,
                    collect([$order->ship_to_city ?: $order->bill_to_city, $order->ship_to_state ?: $order->bill_to_state, $order->ship_to_zip ?: $order->bill_to_zip])->filter()->implode(', '),
                ])->filter()->implode("\n") }}</div>
            </div>
            <div>
                <div class="text-xs font-bold uppercase tracking-wide text-black/40 mb-1">Bill to</div>
                <div class="font-semibold">{{ $order->bill_to_name }}</div>
                <div class="text-black/60">{{ $order->bill_to_phone }}</div>
            </div>
        </div>

        <div class="overflow-x-auto border-t pt-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-black/40 border-b">
                        <th class="py-2 pr-2">Item</th>
                        <th class="py-2 pr-2 text-right">Qty</th>
                        <th class="py-2 pr-2 text-right">Price</th>
                        <th class="py-2 text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($order->lines as $line)
                        <tr class="border-b border-black/5 align-top">
                            <td class="py-2.5 pr-2">
                                <div class="font-semibold">{{ $line->item_code }}</div>
                                <div class="text-black/50 text-xs">{{ $line->description }}</div>
                            </td>
                            <td class="py-2.5 pr-2 text-right tabular-nums whitespace-nowrap">{{ rtrim(rtrim(number_format((float) $line->qty_ordered, 2), '0'), '.') }}</td>
                            <td class="py-2.5 pr-2 text-right tabular-nums whitespace-nowrap">${{ number_format((float) $line->price, 2) }}</td>
                            <td class="py-2.5 text-right tabular-nums font-semibold whitespace-nowrap">${{ number_format((float) $line->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="border-t pt-4 space-y-1 text-sm max-w-xs ml-auto">
            <div class="flex justify-between gap-6"><span class="text-black/50">Subtotal</span><span class="tabular-nums">${{ number_format((float) $order->subtotal, 2) }}</span></div>
            @if((float) $order->trade_discount > 0)
                <div class="flex justify-between gap-6"><span class="text-black/50">Discount</span><span class="tabular-nums">−${{ number_format((float) $order->trade_discount, 2) }}</span></div>
            @endif
            @if((float) $order->freight > 0)
                <div class="flex justify-between gap-6"><span class="text-black/50">Freight</span><span class="tabular-nums">${{ number_format((float) $order->freight, 2) }}</span></div>
            @endif
            @if((float) $order->tax > 0)
                <div class="flex justify-between gap-6"><span class="text-black/50">Tax</span><span class="tabular-nums">${{ number_format((float) $order->tax, 2) }}</span></div>
            @endif
            <div class="flex justify-between gap-6 text-base font-extrabold pt-1 border-t"><span>Total</span><span class="tabular-nums">${{ number_format((float) $order->total, 2) }}</span></div>
        </div>
    </div>

    <div class="mt-4 ecom-acc-mobile-only">
        <a href="{{ route('ecommerce.account.orders') }}" class="block text-center text-sm font-bold text-brand py-2">← Back to orders</a>
    </div>
</div>
@endsection
