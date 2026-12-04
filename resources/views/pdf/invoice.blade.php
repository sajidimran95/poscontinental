<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->displayNumber() }}</title>
    @include('pdf._styles')
</head>
<body>
@php
    $order = $invoice->salesOrder;
    $isPaid = $invoice->status === 'PAID';
    $companyName = $company?->name ?? 'Continental Wholesale Inc';
    $invoiceLines = $order?->lines ?? collect();
    $totalQty = (float) $invoiceLines->sum(fn ($line) => (float) ($line->qty_ordered ?? 0));
@endphp

<div class="brand-bar">
    <table>
        <tr>
            <td>
                @include('pdf._company-brand')
                <div class="brand-sub" style="margin-top:4px">Wholesale Invoice</div>
            </td>
            <td style="text-align:right">
                <div class="doc-title">INVOICE</div>
                <div class="doc-meta">
                    #{{ $invoice->displayNumber() }}
                    &nbsp;·&nbsp;
                    {{ optional($invoice->invoice_date)?->format('M j, Y') }}
                </div>
                <div class="status {{ $isPaid ? 'status-paid' : 'status-open' }}">
                    {{ $invoice->status === 'ORDER' ? 'SALES ORDER' : $invoice->status }}
                </div>
            </td>
        </tr>
    </table>
</div>

<table class="cards section">
    <tr>
        <td class="card" style="width:33%">
            <div class="card-title">Bill To</div>
            <strong>{{ $order?->bill_to_name ?: ($invoice->customer?->company_name ?: $invoice->customer?->contact ?: '—') }}</strong>
            @if ($invoice->customer?->customer_id)
                <div class="line muted mono">ID: {{ $invoice->customer->customer_id }}</div>
            @endif
            <div class="line">{{ $order?->bill_to_address }}</div>
            @if ($order?->bill_to_city || $order?->bill_to_state || $order?->bill_to_zip)
                <div class="line">{{ collect([$order?->bill_to_city, $order?->bill_to_state, $order?->bill_to_zip])->filter()->implode(', ') }}</div>
            @endif
            @if ($order?->bill_to_phone)
                <div class="line">{{ $order->bill_to_phone }}</div>
            @endif
        </td>
        <td class="card" style="width:33%">
            <div class="card-title">Ship To</div>
            <strong>{{ $order?->ship_to_name ?: ($order?->bill_to_name ?: '—') }}</strong>
            <div class="line">{{ $order?->ship_to_address ?: $order?->bill_to_address }}</div>
            @php
                $shipCity = collect([
                    $order?->ship_to_city ?: $order?->bill_to_city,
                    $order?->ship_to_state ?: $order?->bill_to_state,
                    $order?->ship_to_zip ?: $order?->bill_to_zip,
                ])->filter()->implode(', ');
            @endphp
            @if ($shipCity !== '')
                <div class="line">{{ $shipCity }}</div>
            @endif
            @if ($order?->ship_to_phone)
                <div class="line">{{ $order->ship_to_phone }}</div>
            @endif
        </td>
        <td class="card" style="width:34%">
            <div class="card-title">Invoice Details</div>
            <div class="line"><span class="muted">Order No:</span> <strong class="mono">{{ $order?->order_number ?: '—' }}</strong></div>
            <div class="line"><span class="muted">Order Date:</span> {{ optional($order?->order_date)?->format('n/j/Y') ?: '—' }}</div>
            <div class="line"><span class="muted">Terms:</span> {{ $order?->paymentTerm?->name ?: '—' }}</div>
            <div class="line"><span class="muted">Sales Rep:</span> {{ $order?->salesRep?->name ?: '—' }}</div>
            @if (filled($invoice->driver))
                <div class="line"><span class="muted">Driver:</span> {{ $invoice->driver }}</div>
            @endif
            @if (filled($order?->customer_po_no))
                <div class="line"><span class="muted">Customer PO:</span> {{ $order->customer_po_no }}</div>
            @endif
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th style="width:28px">#</th>
            <th style="width:90px">Item</th>
            <th>Description</th>
            <th class="right" style="width:60px">Qty</th>
            <th class="right" style="width:70px">Price</th>
            <th class="right" style="width:70px">Discount</th>
            <th class="right" style="width:80px">Amount</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($invoiceLines as $line)
            <tr>
                <td class="muted">{{ $line->line_no }}</td>
                <td class="mono">{{ $line->item_code }}</td>
                <td>
                    <div>{{ $line->description }}</div>
                </td>
                <td class="right">{{ number_format((float) $line->qty_ordered, 2) }}</td>
                <td class="right">${{ number_format((float) $line->price, 2) }}</td>
                <td class="right">${{ number_format((float) $line->discount, 2) }}</td>
                <td class="right"><strong>${{ number_format((float) $line->line_total, 2) }}</strong></td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="empty">No line items on the linked sales order.</td>
            </tr>
        @endforelse
    </tbody>
    @if ($invoiceLines->isNotEmpty())
        <tfoot>
            <tr>
                <td colspan="3" class="right" style="font-weight:700;padding-top:6px">Total Qty</td>
                <td class="right" style="font-weight:700;padding-top:6px">{{ number_format($totalQty, 2) }}</td>
                <td colspan="3"></td>
            </tr>
        </tfoot>
    @endif
</table>

<table class="footer-grid">
    <tr>
        <td class="notes">
            <div class="card-title">Payment Method</div>
            @php
                $paymentRows = $invoice->payments ?? collect();
                $creditRows = $invoice->credits ?? collect();
            @endphp
            @if ($paymentRows->isEmpty() && $creditRows->isEmpty() && (float) $invoice->total_overpayments <= 0.0001)
                <div class="muted">No payments recorded yet.</div>
            @else
                <table style="width:100%;border-collapse:collapse;margin-top:4px;font-size:12px">
                    <thead>
                        <tr>
                            <th style="text-align:left;padding:2px 4px 4px 0;border-bottom:1px solid #cbd5e1">Method</th>
                            <th style="text-align:left;padding:2px 4px 4px 0;border-bottom:1px solid #cbd5e1">Date / Ref</th>
                            <th style="text-align:right;padding:2px 0 4px 4px;border-bottom:1px solid #cbd5e1">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($paymentRows as $p)
                            <tr>
                                <td style="padding:3px 4px 3px 0;vertical-align:top">
                                    <strong>{{ $p->payment_method ?: 'Payment' }}</strong>
                                </td>
                                <td style="padding:3px 4px 3px 0;vertical-align:top" class="muted">
                                    {{ optional($p->payment_date)?->format('n/j/Y') ?: '—' }}
                                    @if (filled($p->check_number))
                                        · Check #{{ $p->check_number }}
                                    @endif
                                </td>
                                <td style="padding:3px 0 3px 4px;text-align:right;vertical-align:top">
                                    ${{ number_format((float) $p->amount, 2) }}
                                </td>
                            </tr>
                        @endforeach
                        @foreach ($creditRows as $c)
                            <tr>
                                <td style="padding:3px 4px 3px 0;vertical-align:top">
                                    <strong>Credit Memo Applied</strong>
                                </td>
                                <td style="padding:3px 4px 3px 0;vertical-align:top" class="muted">
                                    #{{ $c->creditMemo?->memo_number ?: '—' }}
                                    @if ($c->creditMemo?->memo_date)
                                        · {{ $c->creditMemo->memo_date->format('n/j/Y') }}
                                    @endif
                                </td>
                                <td style="padding:3px 0 3px 4px;text-align:right;vertical-align:top">
                                    ${{ number_format((float) $c->amount, 2) }}
                                </td>
                            </tr>
                        @endforeach
                        @if ((float) $invoice->total_overpayments > 0.0001)
                            <tr>
                                <td style="padding:3px 4px 3px 0;vertical-align:top">
                                    <strong>Overpayment (open)</strong>
                                </td>
                                <td style="padding:3px 4px 3px 0;vertical-align:top" class="muted">
                                    On account · inv {{ $invoice->displayNumber() }}
                                </td>
                                <td style="padding:3px 0 3px 4px;text-align:right;vertical-align:top;color:#166534">
                                    ${{ number_format((float) $invoice->total_overpayments, 2) }}
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            @endif
            <div style="margin-top:10px" class="muted">Thank you for your business.</div>
        </td>
        <td class="totals-wrap">
            <table class="totals">
                <tr>
                    <td class="label">Subtotal</td>
                    <td class="right">${{ number_format((float) $invoice->subtotal, 2) }}</td>
                </tr>
                <tr>
                    <td class="label">Total Qty</td>
                    <td class="right">{{ number_format($totalQty, 2) }}</td>
                </tr>
                <tr>
                    <td class="label">Trade Discount</td>
                    <td class="right">${{ number_format((float) $invoice->trade_discount, 2) }}</td>
                </tr>
                <tr>
                    <td class="label">Freight</td>
                    <td class="right">${{ number_format((float) $invoice->freight, 2) }}</td>
                </tr>
                <tr>
                    <td class="label">Miscellaneous</td>
                    <td class="right">${{ number_format((float) $invoice->miscellaneous, 2) }}</td>
                </tr>
                <tr>
                    <td class="label">Tax</td>
                    <td class="right">${{ number_format((float) $invoice->tax, 2) }}</td>
                </tr>
                <tr class="grand">
                    <td>Invoice Total</td>
                    <td class="right">${{ number_format((float) $invoice->invoice_total, 2) }}</td>
                </tr>
                <tr>
                    <td class="label">Payments</td>
                    <td class="right">${{ number_format((float) $invoice->total_payments, 2) }}</td>
                </tr>
                <tr>
                    <td class="label">Credits</td>
                    <td class="right">${{ number_format((float) $invoice->total_credits, 2) }}</td>
                </tr>
                @if ((float) $invoice->total_overpayments > 0.0001)
                    <tr>
                        <td class="label">Overpayment</td>
                        <td class="right" style="color:#166534">${{ number_format((float) $invoice->total_overpayments, 2) }}</td>
                    </tr>
                @endif
                <tr class="balance">
                    <td>Balance Due</td>
                    <td class="right">${{ number_format((float) $invoice->invoice_balance, 2) }}</td>
                </tr>
                @if ((float) $invoice->total_overpayments > 0.0001 && (float) $invoice->invoice_balance <= 0.0001)
                    <tr>
                        <td class="label" style="color:#166534">Customer credit (overpay)</td>
                        <td class="right" style="color:#166534">${{ number_format((float) $invoice->total_overpayments, 2) }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<div class="foot">
    {{ $companyName }} · Invoice {{ $invoice->displayNumber() }} · Generated {{ now()->format('M j, Y g:i A') }}
</div>
</body>
</html>
