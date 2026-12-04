<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditMemo;
use App\Models\DocumentEmailLog;
use App\Models\InventoryReceiving;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\ReturnToVendor;
use App\Models\SalesOrder;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentPdfService
{
    /**
     * Stream a DomPDF download so Livewire can base64 it (plain Response binaries break JSON).
     */
    public function streamDownload(object $pdf, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function invoicePdf(Invoice $invoice, ?User $user = null)
    {
        // Category/subcategory required for cigarette vs tobacco product summary (TobaccoItem::kind).
        $invoice->loadMissing([
            'customer',
            'salesOrder.lines' => fn ($q) => $q->orderBy('line_no')->orderBy('id'),
            'salesOrder.lines.item.category',
            'salesOrder.lines.item.subcategory',
            'salesOrder.lines.item.prices',
            'salesOrder.lines.item.upcs',
            'salesOrder.customer',
            'salesOrder.salesRep',
            'salesOrder.paymentTerm',
            'salesOrder.route',
            'voidedSalesOrder.lines' => fn ($q) => $q->orderBy('line_no')->orderBy('id'),
            'voidedSalesOrder.lines.item.category',
            'voidedSalesOrder.lines.item.subcategory',
            'voidedSalesOrder.lines.item.prices',
            'voidedSalesOrder.lines.item.upcs',
            'voidedSalesOrder.customer',
            'voidedSalesOrder.salesRep',
            'voidedSalesOrder.paymentTerm',
            'voidedSalesOrder.route',
            'payments',
            'credits.creditMemo',
        ]);

        $order = $invoice->salesOrder ?? $invoice->voidedSalesOrder;
        if ($order && ! $invoice->salesOrder) {
            $invoice->setRelation('salesOrder', $order);
        }
        if (! $order) {
            return Pdf::loadView('pdf.invoice', [
                'invoice' => $invoice,
                'company' => $user?->company ?? $invoice->customer?->company ?? auth()->user()?->company,
                ...$this->letterhead($user?->company ?? $invoice->customer?->company ?? auth()->user()?->company),
            ])->setPaper('letter');
        }

        // Ensure Bill To / Ship To footer can read this invoice's driver.
        $order->setRelation('invoice', $invoice);

        $company = $user?->company ?? $invoice->customer?->company ?? auth()->user()?->company;

        $logoCandidates = [
            public_path('images/continental_palm_logo.png'),
            public_path('images/logo.png'),
            public_path('images/logo.jpg'),
            public_path('logo.png'),
            storage_path('app/public/logo.png'),
        ];
        $logoPath = null;
        foreach ($logoCandidates as $candidate) {
            if (is_file($candidate)) {
                $logoPath = $candidate;
                break;
            }
        }

        $includeSecondaryBarcodeCopy = $company?->printsSecondaryInvoiceWithItemBarcodes() ?? false;

        return $this->documentPdfWithPageCount('pdf.invoice-continental', [
            'invoice' => $invoice,
            'order' => $order,
            'company' => $company,
            'logoPath' => $logoPath,
            ...$this->letterhead($company),
            'barcodeValue' => $invoice->displayNumber(),
            'includeSecondaryBarcodeCopy' => $includeSecondaryBarcodeCopy,
        ]);
    }

    /**
     * Summary boxes stamped at the bottom of every page except the last of a multi-page invoice.
     *
     * @return array<string, string>
     */
    protected function invoicePageStrip(SalesOrder $order, Invoice $invoice): array
    {
        $previous = Invoice::previousOpenInvoices(
            (int) $order->company_id,
            $order->customer_id ? (int) $order->customer_id : null,
            $invoice->id
        )['total'];
        $buckets = \App\Support\DocumentMerchandiseTotals::fromLines($order->lines);
        $qty = static fn (float $v): string => rtrim(rtrim(number_format($v, 2), '0'), '.') ?: '0';
        $openCredit = CreditMemo::openCreditTotal(
            (int) $order->company_id,
            $order->customer_id ? (int) $order->customer_id : null
        );
        // Same figure as TOTAL DUE in the last-page totals (after pay/credit/overpay on this invoice).
        $totalDue = round(max(0, (float) $invoice->invoice_balance + (float) $previous - $openCredit), 2);

        return [
            'PREVIOUS BALANCE' => '$'.number_format((float) $previous, 2),
            '# ITEMS' => $qty((float) $order->lines->sum('qty_ordered')),
            '# CIG' => $qty((float) $buckets['cigarette_qty']),
            'TOTAL DUE' => '$'.number_format($totalDue, 2),
        ];
    }

    public function creditMemoPdf(CreditMemo $memo, ?User $user = null)
    {
        $memo->loadMissing([
            'customer.paymentTerm',
            'salesOrder.paymentTerm',
            'salesOrder.route',
            'salesOrder.salesRep',
            'salesOrder.invoice',
            'salesOrder.lines' => fn ($q) => $q->orderBy('line_no')->orderBy('id'),
            'lines',
        ]);

        $company = $user?->company ?? auth()->user()?->company;

        $logoCandidates = [
            public_path('images/logo.png'),
            public_path('images/logo.jpg'),
            public_path('logo.png'),
            storage_path('app/public/logo.png'),
        ];
        $logoPath = null;
        foreach ($logoCandidates as $candidate) {
            if (is_file($candidate)) {
                $logoPath = $candidate;
                break;
            }
        }

        return $this->documentPdfWithPageCount('pdf.credit-memo', [
            'memo' => $memo,
            'company' => $company,
            'logoPath' => $logoPath,
            ...$this->letterhead($company),
        ]);
    }

    public function priceListPdf(iterable $items, ?User $user = null, ?string $title = null, ?int $priceLevelId = null, array $priceLevelIds = [])
    {
        $levelIds = $priceLevelIds !== []
            ? array_values(array_unique(array_map('intval', $priceLevelIds)))
            : ($priceLevelId ? [(int) $priceLevelId] : []);

        $levels = $levelIds === []
            ? collect()
            : \App\Models\PriceLevel::query()
                ->whereIn('id', $levelIds)
                ->orderBy('name')
                ->get(['id', 'name']);

        $rows = collect($items)->map(function (Item $item) use ($levelIds, $levels) {
            if ($levelIds === []) {
                $list = round((float) $item->list_price, 2);
                $item->setAttribute(
                    'display_price',
                    $list > 0
                        ? $list
                        : \App\Support\ItemPricing::resolve($item, null, $item->unit_of_measure ?: null)
                );
                $item->setAttribute('level_prices', []);
            } else {
                $levelPrices = [];
                foreach ($levels as $level) {
                    $levelPrices[$level->id] = \App\Support\ItemPricing::resolve(
                        $item,
                        (int) $level->id,
                        $item->unit_of_measure ?: null
                    );
                }
                $item->setAttribute('level_prices', $levelPrices);
                $item->setAttribute('display_price', reset($levelPrices) ?: (float) $item->list_price);
            }

            return $item;
        });

        return Pdf::loadView('pdf.price-list', [
            'items' => $rows,
            'title' => $title ?? 'Price List',
            'company' => $user?->company ?? auth()->user()?->company,
            'priceLevelId' => $priceLevelId,
            'priceLevels' => $levels,
        ])->setPaper('letter', $levels->count() > 2 ? 'landscape' : 'portrait');
    }

    public function itemsListPdf(iterable $items, ?User $user = null, ?string $title = null)
    {
        return Pdf::loadView('pdf.items-list', [
            'items' => collect($items),
            'title' => $title ?? 'Items List',
            'company' => $user?->company ?? auth()->user()?->company,
        ])->setPaper('letter', 'landscape');
    }

    public function customersListPdf(iterable $customers, ?User $user = null, ?string $title = null)
    {
        return Pdf::loadView('pdf.customers-list', [
            'customers' => collect($customers),
            'title' => $title ?? 'Customers List',
            'company' => $user?->company ?? auth()->user()?->company,
        ])->setPaper('letter');
    }

    public function salesReportPdf(array $payload, ?User $user = null)
    {
        return Pdf::loadView('pdf.sales-report', [
            ...$payload,
            'company' => $user?->company ?? auth()->user()?->company,
        ]);
    }

    public function salesReportByCustomerPdf(array $payload, ?User $user = null)
    {
        return Pdf::loadView('pdf.sales-report-by-customer', [
            ...$payload,
            'company' => $user?->company ?? auth()->user()?->company,
        ])->setPaper('letter', 'landscape');
    }

    /**
     * Generic multi-section POS report PDF (tables + group headers).
     *
     * @param  array{title: string, period?: string, sections: list<array<string, mixed>>}  $payload
     */
    public function posReportPdf(array $payload, ?User $user = null, string $orientation = 'landscape')
    {
        return Pdf::loadView('pdf.pos-report', [
            'title' => $payload['title'] ?? 'Report',
            'period' => $payload['period'] ?? '',
            'sections' => $payload['sections'] ?? [],
            'company' => $user?->company ?? auth()->user()?->company,
        ])->setPaper('letter', $orientation);
    }

    public function downloadInvoice(Invoice $invoice): Response
    {
        return $this->invoicePdf($invoice)->download('invoice-'.$invoice->displayNumber().'.pdf');
    }

    public function downloadCreditMemo(CreditMemo $memo): Response
    {
        return $this->creditMemoPdf($memo)->download('credit-memo-'.$memo->memo_number.'.pdf');
    }

    public function streamInvoice(Invoice $invoice): Response
    {
        $filename = 'invoice-'.$invoice->displayNumber().'.pdf';

        return response($this->invoicePdf($invoice)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * Chief-style Sales Order print (logo/company left, barcode + meta right,
     * Bill To / Ship To, account row, lines grouped by U/M with group borders).
     */
    public function salesOrderPdf(SalesOrder $order, ?User $user = null)
    {
        $order->loadMissing([
            'lines.item.category',
            'lines.item.subcategory',
            'lines.item.prices',
            'customer',
            'salesRep',
            'paymentTerm',
            'route',
            'invoice.payments',
            'invoice.credits',
        ]);

        $company = $user?->company ?? $order->customer?->company ?? auth()->user()?->company;

        $logoCandidates = [
            public_path('images/logo.png'),
            public_path('images/logo.jpg'),
            public_path('logo.png'),
            storage_path('app/public/logo.png'),
        ];
        $logoPath = null;
        foreach ($logoCandidates as $candidate) {
            if (is_file($candidate)) {
                $logoPath = $candidate;
                break;
            }
        }

        return $this->documentPdfWithPageCount('pdf.sales-order-doc', [
            'order' => $order,
            'company' => $company,
            'logoPath' => $logoPath,
            ...$this->letterhead($company),
            'showLineMessage' => true,
        ]);
    }

    public function streamSalesOrder(SalesOrder $order, ?User $user = null): Response
    {
        $pdf = $this->salesOrderPdf($order, $user);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="sales-order-'.$order->order_number.'.pdf"',
        ]);
    }

    /**
     * Legacy: print sales order using the invoice PDF layout.
     * If the order is already invoiced, print that invoice; otherwise print an invoice-style preview.
     */
    public function salesOrderInvoiceStylePdf(SalesOrder $order, ?User $user = null)
    {
        $order->loadMissing([
            'lines.item.category',
            'lines.item.subcategory',
            'lines.item.prices',
            'customer',
            'salesRep',
            'paymentTerm',
            'invoice.payments',
            'invoice.credits',
            'invoice.customer',
            'invoice.salesOrder.lines.item.category',
            'invoice.salesOrder.lines.item.subcategory',
            'invoice.salesOrder.lines.item.prices',
            'invoice.salesOrder.salesRep',
            'invoice.salesOrder.paymentTerm',
        ]);

        if ($order->invoice) {
            return $this->invoicePdf($order->invoice, $user);
        }

        $lineDiscount = (float) $order->lines->sum('discount');

        $invoice = new Invoice([
            'company_id' => $order->company_id,
            'invoice_number' => 'SO-'.$order->order_number,
            'invoice_date' => $order->order_date,
            'sales_order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'status' => 'ORDER',
            'subtotal' => $order->subtotal,
            'total_discount' => $lineDiscount,
            'trade_discount' => $order->trade_discount,
            'freight' => $order->freight,
            'miscellaneous' => $order->miscellaneous,
            'tax' => $order->tax,
            'invoice_total' => $order->total,
            'driver' => null,
        ]);

        $invoice->setRelation('salesOrder', $order);
        $invoice->setRelation('customer', $order->customer);
        $invoice->setRelation('payments', new Collection);
        $invoice->setRelation('credits', new Collection);

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'company' => $user?->company ?? $order->customer?->company ?? auth()->user()?->company,
            ...$this->letterhead($user?->company ?? $order->customer?->company ?? auth()->user()?->company),
        ])->setPaper('letter');
    }

    public function streamSalesOrderInvoiceStyle(SalesOrder $order, ?User $user = null): Response
    {
        $pdf = $this->salesOrderInvoiceStylePdf($order, $user);
        $name = $order->invoice
            ? 'invoice-'.$order->invoice->displayNumber().'.pdf'
            : 'sales-order-'.$order->order_number.'.pdf';

        return $pdf->stream($name);
    }

    public function salesOrderPickListPdf(SalesOrder $order, ?User $user = null)
    {
        $order->loadMissing([
            'lines.item.category',
            'lines.item.subcategory',
            'lines.item.prices',
            'lines.item.department',
            'customer',
            'salesRep',
            'route',
            'invoice',
        ]);

        return $this->stampPageLabels(Pdf::loadView('pdf.pick-list', [
            'order' => $order,
            'company' => $user?->company ?? $order->customer?->company ?? auth()->user()?->company,
            'barcodeValue' => (string) $order->order_number,
        ])
            ->setPaper('letter')
            ->setOption('defaultFont', 'Helvetica'), continued: true);
    }

    public function streamSalesOrderPickList(SalesOrder $order, ?User $user = null): Response
    {
        $pdf = $this->salesOrderPickListPdf($order, $user);
        $filename = 'pick-list-'.$order->order_number.'.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function purchaseOrderPdf(PurchaseOrder $order, ?User $user = null)
    {
        $order->loadMissing([
            'lines',
            'supplier',
            'buyer',
            'shipToSite',
            'paymentTerm',
            'shipVia',
        ]);

        return Pdf::loadView('pdf.purchase-order', [
            'order' => $order,
            'company' => $user?->company ?? auth()->user()?->company,
        ])->setPaper('letter');
    }

    public function streamPurchaseOrder(PurchaseOrder $order, ?User $user = null): Response
    {
        return $this->purchaseOrderPdf($order, $user)->stream('purchase-order-'.$order->po_number.'.pdf');
    }

    public function receivingPdf(InventoryReceiving $receiving, ?User $user = null)
    {
        $receiving->loadMissing([
            'lines',
            'supplier',
            'buyer',
            'site',
            'purchaseOrder',
        ]);

        return Pdf::loadView('pdf.receiving', [
            'receiving' => $receiving,
            'company' => $user?->company ?? auth()->user()?->company,
        ])->setPaper('letter');
    }

    public function streamReceiving(InventoryReceiving $receiving, ?User $user = null): Response
    {
        return $this->receivingPdf($receiving, $user)->stream('receiving-'.$receiving->receipt_number.'.pdf');
    }

    public function rtvPdf(ReturnToVendor $rtv, ?User $user = null)
    {
        $rtv->loadMissing([
            'lines',
            'supplier',
            'requestedBy',
            'site',
        ]);

        return Pdf::loadView('pdf.rtv', [
            'rtv' => $rtv,
            'company' => $user?->company ?? auth()->user()?->company,
        ])->setPaper('letter');
    }

    public function streamRtv(ReturnToVendor $rtv, ?User $user = null): Response
    {
        return $this->rtvPdf($rtv, $user)->stream('rtv-'.$rtv->rtv_number.'.pdf');
    }

    public function streamCreditMemo(CreditMemo $memo, ?User $user = null): Response
    {
        return $this->creditMemoPdf($memo, $user)
            ->stream('credit-memo-'.$memo->memo_number.'.pdf');
    }

    public function emailInvoice(Invoice $invoice, string $recipient, User $user, ?string $subject = null): void
    {
        CompanyMailConfig::apply($user->company);
        $invoiceLabel = $invoice->displayNumber();
        $subject = $subject ?: 'Invoice '.$invoiceLabel;
        $pdf = $this->invoicePdf($invoice, $user);

        Mail::html(
            '<p>Please find attached invoice <strong>'.$invoiceLabel.'</strong>.</p>',
            function ($message) use ($recipient, $subject, $pdf, $invoiceLabel) {
                $message->to($recipient)
                    ->subject($subject)
                    ->attachData($pdf->output(), 'invoice-'.$invoiceLabel.'.pdf', [
                        'mime' => 'application/pdf',
                    ]);
            }
        );

        DocumentEmailLog::query()->create([
            'company_id' => $user->company_id,
            'document_type' => 'invoice',
            'document_id' => $invoice->id,
            'recipient' => $recipient,
            'subject' => $subject,
            'user_id' => $user->id,
        ]);
    }

    public function emailSalesOrderInvoiceStyle(SalesOrder $order, string $recipient, User $user, ?string $subject = null): void
    {
        CompanyMailConfig::apply($user->company);
        $order->loadMissing(['invoice', 'customer']);
        $label = $order->invoice?->displayNumber() ?: ('SO-'.$order->order_number);
        $subject = $subject ?: 'Invoice '.$label;
        $pdf = $this->salesOrderPdf($order, $user);
        $filename = $order->invoice
            ? 'invoice-'.$order->invoice->displayNumber().'.pdf'
            : 'invoice-so-'.$order->order_number.'.pdf';

        Mail::html(
            '<p>Please find attached invoice <strong>'.$label.'</strong>.</p>',
            function ($message) use ($recipient, $subject, $pdf, $filename) {
                $message->to($recipient)
                    ->subject($subject)
                    ->attachData($pdf->output(), $filename, [
                        'mime' => 'application/pdf',
                    ]);
            }
        );

        DocumentEmailLog::query()->create([
            'company_id' => $user->company_id,
            'document_type' => $order->invoice ? 'invoice' : 'sales_order',
            'document_id' => $order->invoice instanceof \App\Models\Invoice ? $order->invoice->id : $order->id,
            'recipient' => $recipient,
            'subject' => $subject,
            'user_id' => $user->id,
        ]);
    }

    public function emailCreditMemo(CreditMemo $memo, string $recipient, User $user, ?string $subject = null): void
    {
        CompanyMailConfig::apply($user->company);
        $subject = $subject ?: 'Credit Memo '.$memo->memo_number;
        $pdf = $this->creditMemoPdf($memo, $user);

        Mail::html(
            '<p>Please find attached credit memo <strong>'.$memo->memo_number.'</strong>.</p>',
            function ($message) use ($recipient, $subject, $pdf, $memo) {
                $message->to($recipient)
                    ->subject($subject)
                    ->attachData($pdf->output(), 'credit-memo-'.$memo->memo_number.'.pdf', [
                        'mime' => 'application/pdf',
                    ]);
            }
        );

        DocumentEmailLog::query()->create([
            'company_id' => $user->company_id,
            'document_type' => 'credit_memo',
            'document_id' => $memo->id,
            'recipient' => $recipient,
            'subject' => $subject,
            'user_id' => $user->id,
        ]);
    }

    public function emailPriceList(
        iterable $items,
        string $recipient,
        User $user,
        ?string $subject = null,
        ?string $title = null,
        ?int $priceLevelId = null,
        array $priceLevelIds = [],
    ): void {
        CompanyMailConfig::apply($user->company);
        $title = $title ?: 'Price List';
        $subject = $subject ?: $title;
        $pdf = $this->priceListPdf($items, $user, $title, $priceLevelId, $priceLevelIds);

        Mail::html(
            '<p>Please find attached <strong>'.e($title).'</strong>.</p>',
            function ($message) use ($recipient, $subject, $pdf) {
                $message->to($recipient)
                    ->subject($subject)
                    ->attachData($pdf->output(), 'price-list.pdf', [
                        'mime' => 'application/pdf',
                    ]);
            }
        );

        DocumentEmailLog::query()->create([
            'company_id' => $user->company_id,
            'document_type' => 'price_list',
            'document_id' => null,
            'recipient' => $recipient,
            'subject' => $subject,
            'user_id' => $user->id,
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, Item> */
    public function queryPriceListItems(
        int $companyId,
        ?int $departmentId = null,
        ?int $categoryId = null,
        string $search = '',
        bool $includeInactive = false,
        array $departmentIds = [],
        array $categoryIds = [],
        array $itemIds = [],
    ) {
        $deptIds = array_values(array_filter(array_map('intval', $departmentIds)));
        $catIds = array_values(array_filter(array_map('intval', $categoryIds)));
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));

        return Item::query()
            ->with(['department', 'category', 'prices'])
            ->where('company_id', $companyId)
            ->when($itemIds !== [], fn ($q) => $q->whereIn('id', $itemIds))
            ->when(! $includeInactive, fn ($q) => $q->where('is_inactive', false))
            ->when($deptIds !== [], fn ($q) => $q->whereIn('department_id', $deptIds))
            ->when($deptIds === [] && $departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($catIds !== [], fn ($q) => $q->whereIn('category_id', $catIds))
            ->when($catIds === [] && $categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->when($search !== '', fn ($q) => $q->looseSearch($search))
            ->orderBy('item_code')
            ->limit(2000)
            ->get();
    }

    /**
     * Put the total page count in the PAGE cell / "Page 1 of N" label.
     */
    /**
     * @param  array<string, string>  $pageStrip  label => value boxes for the bottom of every page but the last
     */
    protected function documentPdfWithPageCount(string $view, array $data, array $pageStrip = [])
    {
        $data['pageLabel'] = '1';

        // Short continental invoices almost always fit on 1 page — skip the full DomPDF probe render.
        $skipProbe = false;
        if ($view === 'pdf.invoice-continental') {
            $lineCount = (int) ($data['order']?->lines?->count() ?? 0);
            $secondary = ! empty($data['includeSecondaryBarcodeCopy']);
            // Conservative thresholds so "1 of 1" stays correct; taller barcode rows use a lower cap.
            $onePageMax = $secondary ? 16 : 22;
            if ($lineCount <= $onePageMax) {
                $skipProbe = true;
            }
        }

        $count = $skipProbe ? 1 : $this->probePageCount($view, $data);
        $data['pageLabel'] = (string) $count;

        $pdf = Pdf::loadView($view, $data)
            ->setPaper('letter')
            ->setOption('defaultFont', 'Helvetica');

        if ($count >= 2 && $pageStrip !== []) {
            $this->stampPageStrip($pdf, $pageStrip);
        }

        // Header (incl. invoice barcode) repeats itself on every page.
        if ($count < 2 || in_array($view, ['pdf.sales-order', 'pdf.credit-memo', 'pdf.invoice-continental'], true)) {
            return $pdf;
        }

        // Page 1 shows "1 of N" in its header box; later pages get "Page X of N" top-right.
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $bold = $dompdf->getFontMetrics()->getFont('Helvetica', 'bold');
        $width = $canvas->get_width();
        $canvas->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($bold, $width) {
            if ($pageNumber < 2) {
                return;
            }
            $text = 'Page '.$pageNumber.' of '.$pageCount;
            $size = 10.0;
            $textWidth = $fontMetrics->getTextWidth($text, $bold, $size);
            $canvas->text($width - $textWidth - 32, 12, $text, $bold, $size);
        });

        return $pdf;
    }

    /**
     * Later pages: stamp the same invoice-number barcode PNG used on page 1.
     */
    protected function stampRepeatingInvoiceHeaderBarcode(object $pdf, string $invoiceNumber): void
    {
        $invoiceNumber = trim($invoiceNumber);
        if ($invoiceNumber === '') {
            return;
        }

        $asset = \App\Support\Code128Barcode::invoiceHeaderAsset($invoiceNumber);
        $path = (string) ($asset['path'] ?? '');
        if ($path === '' || ! is_file($path)) {
            return;
        }

        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        // Same size as page-1 CSS px (96dpi → PDF points). Do not stamp native px as pt.
        $imgW = (float) ($asset['pt_width'] ?? 86.25);
        $imgH = (float) ($asset['pt_height'] ?? 27.0);
        $x = $canvas->get_width() - 32.4 - $imgW;
        $y = 20.0;

        $canvas->page_script(function (int $pageNumber, int $pageCount, $canvas) use ($path, $x, $y, $imgW, $imgH) {
            if ($pageNumber < 2) {
                return;
            }
            $canvas->image($path, $x, $y, $imgW, $imgH);
        });
    }

    protected function probePageCount(string $view, array $data): int
    {
        // Skip barcode PNG/GD work during layout probe (header + line barcodes).
        $usePlaceholders = in_array($view, ['pdf.invoice-continental', 'pdf.sales-order'], true);
        if ($usePlaceholders) {
            \App\Support\Code128Barcode::$probePlaceholders = true;
        }

        try {
            $probe = Pdf::loadView($view, $data)
                ->setPaper('letter')
                ->setOption('defaultFont', 'Helvetica');
            $probe->render();

            return max(1, (int) $probe->getDomPDF()->getCanvas()->get_page_count());
        } finally {
            if ($usePlaceholders) {
                \App\Support\Code128Barcode::$probePlaceholders = false;
            }
        }
    }

    /**
     * @param  array<string, string>  $boxes
     */
    protected function stampPageStrip(object $pdf, array $boxes): void
    {
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $bold = $dompdf->getFontMetrics()->getFont('Helvetica', 'bold');
        $width = $canvas->get_width();
        $height = $canvas->get_height();

        $canvas->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($boxes, $bold, $width, $height) {
            if ($pageNumber >= $pageCount) {
                return;
            }
            $margin = 32.4;
            $boxH = 28.0;
            $top = $height - 34.0 - $boxH;
            $boxW = ($width - 2 * $margin) / count($boxes);
            $x = $margin;
            foreach ($boxes as $label => $value) {
                $canvas->rectangle($x, $top, $boxW, $boxH, [0.13, 0.13, 0.13], 0.8);
                $lw = $fontMetrics->getTextWidth($label, $bold, 7.0);
                $canvas->text($x + ($boxW - $lw) / 2, $top + 4, $label, $bold, 7.0);
                $vw = $fontMetrics->getTextWidth($value, $bold, 11.0);
                $canvas->text($x + ($boxW - $vw) / 2, $top + 13, $value, $bold, 11.0);
                $x += $boxW;
            }
        });
    }

    /** @deprecated Use documentPdfWithPageCount() */
    protected function salesOrderPdfWithPageCount(array $data)
    {
        return $this->documentPdfWithPageCount('pdf.sales-order', $data);
    }

    /**
     * Stamp "Page X of Y" on pick-list pages only (after render).
     */
    protected function stampPageLabels(object $pdf, bool $continued = false): object
    {
        // Render first — otherwise page_text only sees 1 blank page → "Page 1 of 1".
        if (method_exists($pdf, 'render')) {
            $pdf->render();
        } else {
            $pdf->getDomPDF()->render();
        }

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $bold = $metrics->getFont('Helvetica', 'bold');
        $regular = $metrics->getFont('Helvetica', 'normal');
        $width = $canvas->get_width();
        $height = $canvas->get_height();

        $canvas->page_text(
            $width - 118,
            32,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $bold,
            10,
            [0, 0, 0]
        );

        if ($continued) {
            $canvas->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($regular, $width, $height) {
                if ($pageNumber >= $pageCount) {
                    return;
                }
                $note = 'Continued on the next page';
                $size = 9.0;
                $noteWidth = $fontMetrics->getTextWidth($note, $regular, $size);
                $canvas->text(($width - $noteWidth) / 2, $height - 26, $note, $regular, $size);
            });
        }

        return $pdf;
    }

    /**
     * Company letterhead for invoices, sales orders, credit memos, and other PDFs.
     *
     * @return array{companyAddress: string, companyCityLine: string, companyTel: string, companyFax: string, companyEmail: string, companyContact: string}
     */
    protected function letterhead(?Company $company): array
    {
        if ($company) {
            return $company->letterhead();
        }

        return [
            'companyAddress' => (string) config('company.address', '3802 TRADE CENTER DR'),
            'companyCityLine' => (string) config('company.city_line', 'ANN ARBOR, MI 48108'),
            'companyTel' => (string) config('company.tel', 'Tel:7346773510'),
            'companyFax' => (string) config('company.fax', 'Fax:7346773567'),
            'companyEmail' => '',
            'companyContact' => '',
        ];
    }
}
