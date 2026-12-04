    @if ($modalInvoice)
        <div class="desk-modal-backdrop" role="dialog" aria-modal="true" aria-label="Payments and Credits">
            <div class="desk-modal desk-modal-xl pc-modal">
                <div class="desk-modal-head">
                    <div class="inv-modal-title">
                        <span>Payments &amp; Credits</span>
                        <span @class([
                            'desk-pill',
                            'desk-pill-new' => $modalInvoice->status === 'NOT PAID',
                            'desk-pill-invoiced' => $modalInvoice->status === 'PAID',
                        ])>{{ $modalInvoice->status }}</span>
                    </div>
                    <div class="desk-modal-head-actions">
                        <a href="{{ route('sales.invoices.pdf', $modalInvoice) }}" class="desk-btn desk-btn-sm" target="_blank">Print PDF</a>
                        <a href="{{ route('sales.invoices.edi', $modalInvoice) }}" class="desk-btn desk-btn-sm">EDI Invoice</a>
                        <button type="button" wire:click="$set('showEmailForm', true)" class="desk-btn desk-btn-sm">Email</button>
                        <button type="button" wire:click="closeModal" class="desk-modal-close" aria-label="Close">×</button>
                    </div>
                </div>

                <div class="desk-modal-body pc-modal-body">
                    <style>
                        .pc-modal .pc-val-scroll {
                            display: block;
                            max-height: 3.6rem;
                            overflow: auto;
                            align-items: flex-start;
                            line-height: 1.35;
                            white-space: normal;
                            word-break: break-word;
                        }
                        .pc-modal .pc-val-summary {
                            font-weight: 700;
                            color: #0f172a;
                            margin-bottom: 0.15rem;
                        }
                        .pc-modal .pc-alloc-scroll {
                            max-height: 7.5rem;
                            overflow: auto;
                            margin-top: 0.35rem;
                            padding: 0.35rem 0.45rem;
                            border: 1px solid #e2e8f0;
                            border-radius: 4px;
                            background: #f8fafc;
                        }
                    </style>
                    @php
                        $pcShown = ($isGroupPay ?? false) && $modalInvoices->isNotEmpty() ? $modalInvoices : collect([$modalInvoice]);
                        $pcOrderList = $pcShown->map(fn ($i) => $i->salesOrder?->order_number)->filter()->unique()->values();
                        $pcInvoiceList = $pcShown->pluck('invoice_number')->filter()->values();
                        $pcOrderNos = $pcOrderList->implode(', ');
                        $pcInvoiceNos = $pcInvoiceList->implode(', ');
                        $pcGroup = $pcShown->count() > 1;
                        $pcQty = $pcShown->sum(fn ($i) => (float) ($i->salesOrder?->lines?->sum('qty_ordered') ?? 0));
                    @endphp
                    <div class="pc-top">
                        <div class="pc-top-left">
                            <div class="pc-kv">
                                <label>Order No.</label>
                                <div class="pc-val desk-num {{ $pcGroup && $pcOrderList->count() > 1 ? 'pc-val-scroll' : '' }}" @if ($pcOrderNos !== '') title="{{ $pcOrderNos }}" @endif>
                                    @if ($pcOrderList->isEmpty())
                                        —
                                    @elseif ($pcGroup && $pcOrderList->count() > 1)
                                        <div class="pc-val-summary">{{ $pcOrderList->count() }} orders</div>
                                        {{ $pcOrderNos }}
                                    @else
                                        {{ $pcOrderNos }}
                                    @endif
                                </div>
                            </div>
                            <div class="pc-kv"><label>Order Date</label><div class="pc-val">{{ optional($modalInvoice->salesOrder?->order_date)?->format('n/j/Y') ?: '—' }}</div></div>
                            <div class="pc-kv"><label>Sales Rep.</label><div class="pc-val">{{ $modalInvoice->salesOrder?->salesRep?->name ?: '' }}</div></div>
                            <div class="pc-kv"><label>Status</label><div class="pc-val">{{ $modalInvoice->salesOrder?->status ?: 'Invoiced' }}{{ $modalInvoice->salesOrder?->delivery_status ? ' · '.ucfirst(str_replace('_', ' ', $modalInvoice->salesOrder->delivery_status)) : '' }}</div></div>
                            <div class="pc-kv">
                                <label>Invoice No.</label>
                                <div class="pc-val desk-num {{ $pcGroup ? 'pc-val-scroll' : '' }}" @if ($pcInvoiceNos !== '') title="{{ $pcInvoiceNos }}" @endif>
                                    @if ($pcGroup)
                                        <div class="pc-val-summary">{{ $pcInvoiceList->count() }} invoices</div>
                                        {{ $pcInvoiceNos }}
                                    @else
                                        {{ $pcInvoiceNos }}
                                    @endif
                                </div>
                            </div>
                            <div class="pc-kv"><label>Invoice Date</label><div class="pc-val">{{ optional($modalInvoice->invoice_date)?->format('n/j/Y') }}</div></div>
                        </div>

                        <div class="pc-top-mid">
                            <div class="pc-kv pc-kv-block">
                                <label>Bill to</label>
                                <div class="pc-billto">
                                    <strong>{{ $modalInvoice->salesOrder?->bill_to_name ?: $modalInvoice->customer?->company_name ?: '—' }}</strong>
                                    <div>{{ $modalInvoice->salesOrder?->bill_to_address }}</div>
                                    @if ($modalInvoice->salesOrder?->bill_to_city || $modalInvoice->salesOrder?->bill_to_state || $modalInvoice->salesOrder?->bill_to_zip)
                                        <div>{{ collect([$modalInvoice->salesOrder?->bill_to_city, $modalInvoice->salesOrder?->bill_to_state, $modalInvoice->salesOrder?->bill_to_zip])->filter()->implode(', ') }}</div>
                                    @endif
                                </div>
                            </div>
                            <div class="pc-kv"><label>Terms</label><div class="pc-val">{{ $modalInvoice->salesOrder?->paymentTerm?->name ?: '' }}</div></div>
                            <div class="pc-kv">
                                <label for="invoice-driver">Driver</label>
                                <input id="invoice-driver" wire:model.live.debounce.400ms="driver" wire:blur="saveDriver" class="so-input pc-input" placeholder="Driver name" autocomplete="off" />
                            </div>
                        </div>

                        <div class="pc-top-right">
                            @php
                                // Live preview while editing Trade Discount / Freight / Misc (before Save).
                                $pcLiveTrade = ($isGroupPay ?? false)
                                    ? (float) $pcShown->sum('trade_discount')
                                    : (float) str_replace([',', '$'], '', (string) ($pc_trade_discount !== '' ? $pc_trade_discount : $pcShown->sum('trade_discount')));
                                $pcLiveFreight = ($isGroupPay ?? false)
                                    ? (float) $pcShown->sum('freight')
                                    : (float) str_replace([',', '$'], '', (string) ($pc_freight !== '' ? $pc_freight : $pcShown->sum('freight')));
                                $pcLiveMisc = ($isGroupPay ?? false)
                                    ? (float) $pcShown->sum('miscellaneous')
                                    : (float) str_replace([',', '$'], '', (string) ($pc_miscellaneous !== '' ? $pc_miscellaneous : $pcShown->sum('miscellaneous')));
                                $pcLiveTotal = ($isGroupPay ?? false)
                                    ? (float) $pcShown->sum('invoice_total')
                                    : (float) ($pcNewTotal ?? $pcShown->sum('invoice_total'));
                            @endphp
                            <div class="pc-sum-row"><span>Subtotal</span><strong>${{ number_format((float) $pcShown->sum('subtotal'), 2) }}</strong></div>
                            <div class="pc-sum-row"><span>Total Qty</span><strong>{{ number_format($pcQty, 2) }}</strong></div>
                            <div @class(['pc-sum-row', 'pc-sum-changed' => abs(($pcDelta ?? 0)) >= 0.005])><span>Trade Discount</span><strong>${{ number_format($pcLiveTrade, 2) }}</strong></div>
                            <div @class(['pc-sum-row', 'pc-sum-changed' => abs(($pcDelta ?? 0)) >= 0.005])><span>Freight</span><strong>${{ number_format($pcLiveFreight, 2) }}</strong></div>
                            <div @class(['pc-sum-row', 'pc-sum-changed' => abs(($pcDelta ?? 0)) >= 0.005])><span>Miscellaneous</span><strong>${{ number_format($pcLiveMisc, 2) }}</strong></div>
                            <div @class(['pc-sum-row', 'pc-sum-total', 'pc-sum-changed' => abs(($pcDelta ?? 0)) >= 0.005])><span>Total</span><strong>${{ number_format($pcLiveTotal, 2) }}</strong></div>
                        </div>
                    </div>

                    <div class="pc-section">
                        <div class="pc-section-head">
                            <h3>Collected Payments</h3>
                            <div class="pc-row-tools">
                                <button type="button" class="pc-tool-btn" wire:click="addPaymentRow" title="Add payment">+</button>
                                <button type="button" class="pc-tool-btn" wire:click="removePaymentRow" title="Remove selected">−</button>
                            </div>
                        </div>
                        <div class="pc-pay-meta">
                            <div class="pc-pay-meta-row">
                                <span>Invoice Amount Due</span>
                                <strong>${{ number_format((float) max(0, $savedBalance + $pcDelta), 2) }}</strong>
                            </div>
                            @if ($draftPayTotal > 0.0001 || $draftCreditTotal > 0.0001)
                                <div class="pc-pay-meta-row">
                                    <span>Entered now</span>
                                    <strong>${{ number_format((float) $draftPayTotal + $draftCreditTotal, 2) }}</strong>
                                </div>
                            @endif
                            @if (($overpayAmount ?? 0) > 0.0001)
                                <div class="pc-pay-meta-row pc-pay-over" style="color:#166534;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:4px;padding:0.35rem 0.5rem;margin-top:0.25rem">
                                    <span>Overpayment</span>
                                    <strong style="color:#166534">${{ number_format((float) $overpayAmount, 2) }}</strong>
                                    <span style="flex-basis:100%;font-size:11px;color:#166534">
                                        Extra becomes a new open credit memo for this customer when you Save.
                                    </span>
                                </div>
                            @endif
                        </div>
                        @if ($isGroupPay && $payAllocation !== [])
                            <div class="pc-sum-hint" style="margin:0.35rem 0 0.5rem">
                                Oldest invoice is paid first. A short payment pays that invoice in full and only reduces the next one.
                                <div class="pc-alloc-scroll">
                                    @foreach ($payAllocation as $alloc)
                                        <div>
                                            Invoice {{ $alloc['invoice_number'] }}:
                                            @if ($alloc['applied'] <= 0.0001)
                                                still due ${{ number_format($alloc['due'], 2) }}
                                            @elseif ($alloc['paid'])
                                                <strong>paid in full</strong>
                                            @else
                                                <strong>still due ${{ number_format($alloc['left'], 2) }}</strong>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <div class="pc-grid-wrap">
                            <table class="desk-table pc-table">
                                <thead>
                                    <tr>
                                        <th style="width:8.5rem">Payment Date</th>
                                        <th style="width:9rem">Payment Method</th>
                                        <th style="width:7.5rem">Check #</th>
                                        <th style="width:7rem" class="text-right">Amount</th>
                                        <th>Comments</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php
                                        $pcPayments = $pcShown->flatMap(fn ($i) => $i->relationLoaded('allPayments') ? $i->allPayments : $i->payments)->sortBy('id')->values();
                                        $returnedCheckIds = $pcPayments
                                            ->filter(fn ($rp) => ! $rp->voided_at && \App\Models\InvoicePayment::isReturnedCheckMethod($rp->payment_method))
                                            ->map(fn ($rp) => preg_match('/#(\d+)/', (string) $rp->comments, $m) ? (int) $m[1] : 0)
                                            ->filter()
                                            ->values()
                                            ->all();
                                    @endphp
                                    @foreach ($pcPayments as $p)
                                        @php
                                            $pIsVoided = (bool) $p->voided_at;
                                            $pIsCheck = \App\Models\InvoicePayment::isCheckMethod($p->payment_method);
                                            $pIsReturnLine = \App\Models\InvoicePayment::isReturnedCheckMethod($p->payment_method);
                                            $pWasReturned = ! $pIsVoided && $pIsCheck && in_array((int) $p->id, $returnedCheckIds, true);
                                        @endphp
                                        <tr @class(['pc-row-saved', 'pc-row-voided' => $pIsVoided])>
                                            <td>{{ optional($p->payment_date)?->format('n/j/Y') }}</td>
                                            <td>{{ $p->payment_method }}</td>
                                            <td class="desk-num">{{ $p->check_number ?: '—' }}</td>
                                            <td class="desk-money">@if ($pIsVoided)<s>${{ number_format((float) $p->amount, 2) }}</s>@else${{ number_format((float) $p->amount, 2) }}@endif</td>
                                            <td>
                                                @if ($pIsVoided)
                                                    <span class="pc-voided-tag">VOIDED</span>
                                                    {{ $p->void_note ?: 'Payment voided' }}
                                                    · {{ optional($p->voided_at)?->format('n/j/Y g:i A') }}
                                                    @if ($p->voidedBy)
                                                        · {{ $p->voidedBy->name }}
                                                    @endif
                                                    @if ($p->comments)
                                                        <span class="pc-voided-orig">{{ $p->comments }}</span>
                                                    @endif
                                                @else
                                                    @if ($pIsReturnLine)
                                                        <span class="pc-returned-tag">Returned</span>
                                                    @elseif ($pWasReturned)
                                                        <span class="pc-returned-tag">Bounced</span>
                                                    @else
                                                        <span class="pc-saved-tag">Saved</span>
                                                    @endif
                                                    {{ $p->comments }}
                                                    @if ($pIsCheck && ! $pWasReturned)
                                                        <button
                                                            type="button"
                                                            class="pc-row-return"
                                                            wire:click="returnSavedCheck({{ $p->id }})"
                                                            wire:confirm="Return check #{{ $p->check_number ?: $p->id }} (${{ number_format((float) $p->amount, 2) }})? The invoice will owe this amount again plus a ${{ number_format(\App\Models\InvoicePayment::RETURNED_CHECK_FEE, 2) }} returned-check fee (Miscellaneous)."
                                                            title="Return check (bounced)"
                                                        >Return Check</button>
                                                    @endif
                                                    @php
                                                        $pcVoidMsg = $pIsReturnLine
                                                            ? 'Undo this returned check? The check counts as paid again and the returned-check fee is removed.'
                                                            : 'Void this payment of $'.number_format((float) $p->amount, 2).'? The invoice will owe this amount again.';
                                                    @endphp
                                                    <button
                                                        type="button"
                                                        class="pc-row-remove"
                                                        x-on:click.prevent="if (confirm(@js($pcVoidMsg))) $wire.removeSavedPayment({{ (int) $p->id }})"
                                                        title="{{ $pIsReturnLine ? 'Undo returned check' : 'Void payment' }}"
                                                    >{{ $pIsReturnLine ? 'Undo' : 'Void' }}</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach

                                    @forelse ($draftPayments as $i => $row)
                                        @php $rowIsCheck = \App\Models\InvoicePayment::isCheckMethod($row['payment_method'] ?? ''); @endphp
                                        <tr
                                            wire:key="draft-pay-{{ $row['key'] }}"
                                            wire:click="selectPaymentRow({{ $i }})"
                                            @class(['is-selected' => $selectedPaymentIndex === $i])
                                        >
                                            <td>
                                                <input type="date" class="so-input pc-cell-input" wire:model.blur="draftPayments.{{ $i }}.payment_date" />
                                            </td>
                                            <td>
                                                <select class="so-input pc-cell-input" wire:model.live="draftPayments.{{ $i }}.payment_method">
                                                    <option>Cash</option>
                                                    <option>Credit Card</option>
                                                    <option>Check</option>
                                                    <option>ACH</option>
                                                    <option>Other</option>
                                                </select>
                                            </td>
                                            <td>
                                                <input
                                                    type="text"
                                                    class="so-input pc-cell-input"
                                                    wire:model="draftPayments.{{ $i }}.check_number"
                                                    placeholder="{{ $rowIsCheck ? 'Check number' : 'Select Check' }}"
                                                    autocomplete="off"
                                                    @disabled(! $rowIsCheck)
                                                />
                                            </td>
                                            <td>
                                                <input type="text" inputmode="decimal" class="so-input pc-cell-input text-right" wire:model.live.debounce.200ms="draftPayments.{{ $i }}.amount" placeholder="0" />
                                            </td>
                                            <td>
                                                <input type="text" class="so-input pc-cell-input" wire:model="draftPayments.{{ $i }}.comments" placeholder="Optional" />
                                            </td>
                                        </tr>
                                    @empty
                                        @if ($pcPayments->isEmpty())
                                            <tr class="is-empty"><td colspan="5">Use + or Add Payment to enter amount. Split any amount, then Add 2nd Due for the rest.</td></tr>
                                        @endif
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="pc-bottom">
                        <div class="pc-section pc-credits">
                            <div class="pc-section-head">
                                <h3>Applied Credits</h3>
                                <div class="pc-row-tools">
                                    <button type="button" class="pc-tool-btn" wire:click="addCreditRow" title="{{ $pcOpenCredits->isEmpty() ? 'No credit memo — go create one' : 'Add credit' }}">+</button>
                                    <button type="button" class="pc-tool-btn" wire:click="removeCreditRow" title="Remove selected">−</button>
                                </div>
                            </div>
                            @php
                                $draftMemoIds = collect($draftCredits)->map(fn ($r) => (int) ($r['credit_memo_id'] ?? 0))->filter()->all();
                                $waitingCredits = $pcOpenCredits->filter(fn ($cm) => ! in_array((int) $cm->id, $draftMemoIds, true))->values();
                                $leftOnCustomer = $pcOpenCredits->map(function ($cm) use ($draftCredits) {
                                    $used = collect($draftCredits)
                                        ->filter(fn ($r) => (int) ($r['credit_memo_id'] ?? 0) === (int) $cm->id)
                                        ->sum(fn ($r) => (float) str_replace(',', '', (string) ($r['amount'] ?? 0)));
                                    $left = round((float) $cm->remaining_amount - $used, 2);

                                    return ($used > 0.0001 && $left > 0.009) ? ['memo' => $cm, 'left' => $left] : null;
                                })->filter()->values();
                            @endphp
                            @if ($pcOpenCredits->isEmpty())
                                <div class="pc-credit-empty">
                                    This customer has no open credit memo.
                                    <button type="button" class="pc-link-btn" wire:click="addCreditRow">Go to Credit Memo</button>
                                </div>
                            @endif
                            <div class="pc-grid-wrap">
                                <table class="desk-table pc-table">
                                    <thead>
                                        <tr>
                                            <th>Memo No.</th>
                                            <th style="width:7.5rem">Memo Date</th>
                                            @if ($hasCreditSalesOrder)
                                                <th style="width:6.5rem">Order No.</th>
                                            @endif
                                            <th style="width:7rem" class="text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $pcCredits = $pcShown->flatMap(fn ($i) => $i->credits); @endphp
                                        @foreach ($pcCredits as $c)
                                            <tr class="pc-row-saved">
                                                <td class="desk-num">
                                                    {{ $c->creditMemo?->memo_number }}
                                                    <span class="pc-saved-tag">Applied</span>
                                                </td>
                                                <td>{{ optional($c->creditMemo?->memo_date)?->format('n/j/Y') }}</td>
                                                @if ($hasCreditSalesOrder)
                                                    <td class="desk-num">{{ $c->creditMemo?->salesOrder?->order_number ?: '—' }}</td>
                                                @endif
                                                <td class="desk-money">
                                                    ${{ number_format((float) $c->amount, 2) }}
                                                    <button
                                                        type="button"
                                                        class="pc-row-remove"
                                                        wire:click="removeSavedCredit({{ $c->id }})"
                                                        wire:confirm="Void this applied credit of ${{ number_format((float) $c->amount, 2) }}? The credit memo goes back to open."
                                                        title="Void credit"
                                                    >Void</button>
                                                </td>
                                            </tr>
                                        @endforeach

                                        @foreach ($waitingCredits as $cm)
                                            <tr wire:key="open-cr-{{ $cm->id }}">
                                                <td class="desk-num">
                                                    {{ $cm->memo_number }}
                                                    @if ($cm->isOverpayment())
                                                        <span class="pc-saved-tag" style="background:#dcfce7;color:#166534">Overpay</span>
                                                    @endif
                                                </td>
                                                <td>{{ optional($cm->memo_date)?->format('n/j/Y') ?: '—' }}</td>
                                                @if ($hasCreditSalesOrder)
                                                    <td class="desk-num">{{ $cm->salesOrder?->order_number ?: '—' }}</td>
                                                @endif
                                                <td class="desk-money">
                                                    ${{ number_format($cm->remaining_amount, 2) }}
                                                    <button type="button" class="pc-row-apply" wire:click="applyOpenCredit({{ $cm->id }})">Apply</button>
                                                </td>
                                            </tr>
                                        @endforeach

                                        @forelse ($draftCredits as $i => $row)
                                            @php
                                                $selectedMemo = $pcOpenCredits->firstWhere('id', (int) ($row['credit_memo_id'] ?? 0));
                                            @endphp
                                            <tr
                                                wire:key="draft-cr-{{ $row['key'] }}"
                                                wire:click="selectCreditRow({{ $i }})"
                                                @class(['is-selected' => $selectedCreditIndex === $i])
                                            >
                                                <td>
                                                    <select class="so-input pc-cell-input" wire:model.live="draftCredits.{{ $i }}.credit_memo_id">
                                                        <option value="">— Select credit memo —</option>
                                                        @foreach ($pcOpenCredits as $cm)
                                                            <option value="{{ $cm->id }}">{{ $cm->memo_number }} (${{ number_format($cm->remaining_amount, 2) }} left)</option>
                                                        @endforeach
                                                    </select>
                                                </td>
                                                <td>{{ optional($selectedMemo?->memo_date)?->format('n/j/Y') ?: '—' }}</td>
                                                @if ($hasCreditSalesOrder)
                                                    <td class="desk-num">{{ $selectedMemo?->salesOrder?->order_number ?: '—' }}</td>
                                                @endif
                                                <td>
                                                    <span class="pc-credit-minus" title="Taken off this invoice">−</span>
                                                    <input type="text" inputmode="decimal" class="so-input pc-cell-input text-right" wire:model.live.debounce.200ms="draftCredits.{{ $i }}.amount" placeholder="0" />
                                                </td>
                                            </tr>
                                        @empty
                                            @if ($pcCredits->isEmpty() && $waitingCredits->isEmpty())
                                                <tr class="is-empty"><td colspan="{{ $hasCreditSalesOrder ? 4 : 3 }}">Use + to select from outstanding credit memos.</td></tr>
                                            @endif
                                        @endforelse
                                        @foreach ($leftOnCustomer as $left)
                                            <tr wire:key="left-cr-{{ $left['memo']->id }}">
                                                <td class="desk-num">{{ $left['memo']->memo_number }}</td>
                                                <td>{{ optional($left['memo']->memo_date)?->format('n/j/Y') ?: '—' }}</td>
                                                @if ($hasCreditSalesOrder)
                                                    <td class="desk-num">{{ $left['memo']->salesOrder?->order_number ?: '—' }}</td>
                                                @endif
                                                <td class="desk-money">${{ number_format($left['left'], 2) }} stays on customer</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="pc-totals">
                            <div class="pc-sum-row pc-adj-row" title="Subtracted from the invoice total">
                                <label for="pc_trade_discount">Trade Discount</label>
                                <span class="pc-adj-ctl">$<input id="pc_trade_discount" type="text" inputmode="decimal" wire:model.live="pc_trade_discount" class="so-input pc-adj-input" placeholder="0.00" autocomplete="off" /></span>
                            </div>
                            <div class="pc-sum-row pc-adj-row" title="Added to the invoice total">
                                <label for="pc_freight">Freight</label>
                                <span class="pc-adj-ctl">$<input id="pc_freight" type="text" inputmode="decimal" wire:model.live="pc_freight" class="so-input pc-adj-input" placeholder="0.00" autocomplete="off" /></span>
                            </div>
                            <div class="pc-sum-row pc-adj-row" title="Added to the invoice total">
                                <label for="pc_miscellaneous">Miscellaneous</label>
                                <span class="pc-adj-ctl">$<input id="pc_miscellaneous" type="text" inputmode="decimal" wire:model.live="pc_miscellaneous" class="so-input pc-adj-input" placeholder="0.00" autocomplete="off" /></span>
                            </div>
                            @php
                                $savedPayShown = round((float) $previewPayments - (float) $draftPayTotal, 2);
                                $savedCreditShown = round((float) $previewCredits - (float) $draftCreditTotal, 2);
                                $currentDue = max(0, round((float) $savedBalance + (float) $pcDelta, 2));
                            @endphp
                            <div @class(['pc-sum-row', 'pc-sum-changed' => abs($pcDelta) >= 0.005])><span>New Total</span><strong>${{ number_format((float) $pcNewTotal, 2) }}</strong></div>
                            <div class="pc-sum-row"><span>Total Credits</span><strong>@if ($savedCreditShown > 0.0001)−@endif${{ number_format($savedCreditShown, 2) }}</strong></div>
                            <div class="pc-sum-row"><span>Total Payments</span><strong>${{ number_format($savedPayShown, 2) }}</strong></div>
                            <div class="pc-sum-row pc-sum-balance"><span>Invoice Balance</span><strong>${{ number_format($currentDue, 2) }}</strong></div>
                            @if (abs($pcDelta) >= 0.005)
                                <div class="pc-sum-hint">Total {{ $pcDelta > 0 ? 'goes up' : 'goes down' }} ${{ number_format(abs($pcDelta), 2) }}. Click Save to apply.</div>
                            @endif
                            @if ($draftPayTotal > 0.0001 || $draftCreditTotal > 0.0001)
                                <div class="pc-sum-row"><span>After Save</span><strong>${{ number_format((float) $previewBalance, 2) }}</strong></div>
                                @if (($overpayAmount ?? 0) > 0.0001)
                                    <div class="pc-sum-row" style="color:#166534"><span>New open credit</span><strong>${{ number_format((float) $overpayAmount, 2) }}</strong></div>
                                    <div class="pc-sum-hint" style="color:#166534">Pays this invoice in full. Extra ${{ number_format((float) $overpayAmount, 2) }} is saved as an Overpayment credit for this customer.</div>
                                @else
                                    <div class="pc-sum-hint">Invoice Balance is unpaid now. After Save is what is left when you click Save.</div>
                                @endif
                            @endif
                        </div>
                    </div>

                    <div class="pc-footer">
                        @if (session('status'))
                            <div class="pc-footer-msg" role="status">{{ session('status') }}</div>
                        @endif
                        <div class="pc-footer-actions">
                            <button type="button" wire:click="closeModal" class="desk-btn">Cancel</button>
                            <button type="button" wire:click="saveAndPrint" class="desk-btn desk-btn-primary" wire:loading.attr="disabled">Save &amp; Print</button>
                            <button type="button" wire:click="savePayments" class="desk-btn desk-btn-primary" wire:loading.attr="disabled">Save</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showEmailForm && $modalInvoice)
        <div class="desk-modal-backdrop desk-modal-top" wire:click.self="$set('showEmailForm', false)" role="dialog" aria-modal="true" aria-label="Email invoice">
            <div class="desk-modal desk-modal-sm">
                <div class="desk-modal-head">
                    <span>Email Invoice {{ $modalInvoice->invoice_number }}</span>
                    <button type="button" wire:click="$set('showEmailForm', false)" class="desk-modal-close" aria-label="Close">×</button>
                </div>
                <form method="POST" action="{{ route('sales.invoices.email', $modalInvoice) }}" class="desk-modal-body space-y-3">
                    @csrf
                    <p class="inv-email-note">Sends the invoice PDF to the customer email address.</p>
                    <div class="so-form-row so-form-row-side">
                        <label class="so-form-lbl" for="inv-email">To</label>
                        <input id="inv-email" name="email" type="email" value="{{ $emailTo }}" required class="so-input" placeholder="customer@email.com" />
                    </div>
                    <div class="so-form-row so-form-row-side">
                        <label class="so-form-lbl" for="inv-subject">Subject</label>
                        <input id="inv-subject" name="subject" value="{{ $emailSubject }}" class="so-input" />
                    </div>
                    <div class="entity-footer-actions" style="justify-content:flex-end">
                        <button type="button" wire:click="$set('showEmailForm', false)" class="desk-btn">Cancel</button>
                        <button type="submit" class="desk-btn desk-btn-primary">Send Email</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
