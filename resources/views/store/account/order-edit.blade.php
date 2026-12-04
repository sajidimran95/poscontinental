@extends('store.layouts.store')
@section('title', 'Edit order '.$order->order_number)
@section('content')
@include('store.partials.page_hero', ['deskOnly' => true, 'eyebrow' => 'Account', 'title' => 'Edit '.$order->order_number, 'img' => 2, 'crumbs' => [['Account', route('ecommerce.account')], ['Orders', route('ecommerce.account.orders')], [$order->order_number, null]]])
<div class="ecom-acc max-w-4xl mx-auto px-4 py-10">
    @include('store.account.partials.mobile_topbar', ['title' => 'Edit order'])

    <div class="mb-6 ecom-acc-desktop-only">
        <a href="{{ route('ecommerce.account.orders.show', $order) }}" class="text-sm font-semibold text-brand hover:underline">← Back to order</a>
        <p class="text-sm text-black/50 mt-1">You can change quantities or remove lines. Editing locks after the order is invoiced.</p>
    </div>

    @if(session('error'))
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="post" action="{{ route('ecommerce.account.orders.update', $order) }}" class="rounded-2xl border bg-white p-4 sm:p-6 space-y-4" id="ecom-order-edit">
        @csrf
        <div class="space-y-3" id="ecom-edit-lines">
            @foreach($order->lines as $i => $line)
                <div class="ecom-edit-line flex flex-wrap items-center gap-3 border border-line rounded-xl p-3" data-line>
                    <input type="hidden" name="lines[{{ $i }}][item_code]" value="{{ $line->item_code }}">
                    <div class="flex-1 min-w-[12rem]">
                        <div class="font-semibold text-sm">{{ $line->item_code }}</div>
                        <div class="text-xs text-black/50">{{ $line->description }}</div>
                        <div class="text-xs text-black/40 mt-0.5">${{ number_format((float) $line->price, 2) }} each</div>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="text-xs font-bold text-black/45" for="qty-{{ $i }}">Qty</label>
                        <input id="qty-{{ $i }}" type="number" name="lines[{{ $i }}][qty]" value="{{ old('lines.'.$i.'.qty', rtrim(rtrim(number_format((float) $line->qty_ordered, 2), '0'), '.')) }}" min="0.01" step="any" required class="w-24 border rounded-lg px-2 py-1.5 text-sm tabular-nums">
                    </div>
                    <button type="button" class="text-xs font-bold text-rose-600 ecom-remove-line">Remove</button>
                </div>
            @endforeach
        </div>

        <div>
            <label class="text-sm font-semibold mb-1.5 block" for="note">Note (optional)</label>
            <textarea id="note" name="note" rows="2" class="w-full border rounded-xl px-3 py-2 text-sm" placeholder="Delivery note or special instructions">{{ old('note') }}</textarea>
        </div>

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn-brand">Save changes</button>
            <a href="{{ route('ecommerce.account.orders.show', $order) }}" class="rounded-lg border px-4 py-2 text-sm font-bold">Cancel</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('ecom-order-edit');
    if (!form) return;
    form.addEventListener('click', function (e) {
        var btn = e.target.closest('.ecom-remove-line');
        if (!btn) return;
        var line = btn.closest('[data-line]');
        if (!line) return;
        var remaining = form.querySelectorAll('[data-line]').length;
        if (remaining <= 1) {
            alert('Keep at least one item on the order.');
            return;
        }
        line.remove();
        form.querySelectorAll('[data-line]').forEach(function (row, idx) {
            row.querySelectorAll('input, textarea').forEach(function (input) {
                if (!input.name) return;
                input.name = input.name.replace(/lines\[\d+]/, 'lines[' + idx + ']');
            });
        });
    });
})();
</script>
@endpush
