@php
    $orderId = (int) $order->getKey();
    $oc = ($order->relationLoaded('customer') && $order->getRelation('customer') instanceof \App\Models\Customer)
        ? $order->getRelation('customer')
        : null;
    $rowInvoice = ($order->relationLoaded('invoice') && $order->getRelation('invoice') instanceof \App\Models\Invoice)
        ? $order->getRelation('invoice')
        : null;
@endphp
@if ($colKey === 'order_number')
    <td class="desk-num" data-excel-value="{{ $order->order_number }}">
        @if ($order->canBeEditedBy(auth()->user()))
            <a href="{{ route('sales.orders.edit', $orderId) }}" wire:navigate wire:click.stop>{{ $order->order_number }}</a>
        @else
            <button type="button" class="desk-link-btn" wire:click.stop="openOrder({{ $orderId }})">{{ $order->order_number }}</button>
        @endif
    </td>
@elseif ($colKey === 'invoice_number')
    <td class="desk-num">
        @if ($rowInvoice)
            <a href="{{ route('sales.invoices.pdf', $rowInvoice->getKey()) }}" target="_blank" rel="noopener" wire:click.stop>{{ $rowInvoice->invoice_number }}</a>
        @else
            —
        @endif
    </td>
@elseif ($colKey === 'order_type')
    <td>{{ $order->order_type }}</td>
@elseif ($colKey === 'order_source')
    <td>
        @php $src = (string) ($order->order_source ?? 'pos'); @endphp
        <span @class(['desk-pill', 'desk-pill-muted' => $src === 'pos', 'desk-pill-new' => $src === 'sales', 'desk-pill-invoiced' => $src === 'customer']) @if ($src === \App\Models\SalesOrder::SOURCE_ECOMMERCE) style="{{ \App\Models\SalesOrder::ECOMMERCE_PILL_STYLE }}" @endif>{{ $order->sourceLabel() }}</span>
    </td>
@elseif ($colKey === 'order_date')
    <td>{{ optional($order->order_date)?->format('n/j/Y') }}</td>
@elseif ($colKey === 'ship_date')
    <td>{{ optional($order->ship_date)?->format('n/j/Y') }}</td>
@elseif ($colKey === 'status')
    <td>
        <span @class(['desk-pill', 'desk-pill-new' => $order->status === 'New', 'desk-pill-invoiced' => $order->status === 'Invoiced', 'desk-pill-muted' => ! in_array($order->status, ['New', 'Invoiced'], true)])>{{ $order->status }}</span>
        @if ($rowInvoice && filled($rowInvoice->status))
            <span @class(['desk-pill', 'desk-pill-invoiced' => $rowInvoice->status === 'PAID', 'desk-pill-new' => $rowInvoice->status !== 'PAID'])>{{ $rowInvoice->status }}</span>
        @endif
    </td>
@elseif ($colKey === 'customer_code')
    <td class="desk-num">{{ $oc?->customer_id }}</td>
@elseif ($colKey === 'customer_contact')
    <td title="{{ $oc?->contact }}">{{ $oc?->contact }}</td>
@elseif ($colKey === 'customer_company')
    <td title="{{ $oc?->company_name }}">{{ $oc?->company_name }}</td>
@elseif ($colKey === 'customer_address')
    <td title="{{ $oc?->address }}">{{ $oc?->address }}</td>
@elseif ($colKey === 'customer_phone')
    <td title="{{ $oc?->telephone }}">{{ $oc?->telephone }}</td>
@elseif ($colKey === 'created_by')
    <td>
        @php
            // Customer App / Ecommerce orders: show the customer instead of the created_by user
            if ($order->isCustomerPlaced()) {
                $displayText = $oc?->company_name ?: $oc?->contact ?: '—';
                if ($oc?->portal_email) {
                    $displayText .= ' (' . $oc->portal_email . ')';
                }
            } else {
                // For other orders, show the user who created it
                $displayText = $order->createdBy?->name ?: '—';
            }
        @endphp
        <span title="{{ $displayText }}">{{ $displayText }}</span>
    </td>
@elseif ($colKey === 'total')
    <td class="desk-money">${{ number_format($order->total, 2) }}</td>
@elseif ($colKey === 'invoice_action')
    <td wire:click.stop>
        @php
            $isCreditDoc = $order->order_type === 'Credit Memo' || strcasecmp((string) $order->status, 'Credit') === 0;
        @endphp
        @if ($order->status !== 'Invoiced' && ! $rowInvoice && ! $isCreditDoc)
            <button type="button" wire:click="invoiceOrder({{ $orderId }})" class="desk-btn desk-btn-sm">Invoice</button>
        @endif
    </td>
@endif
