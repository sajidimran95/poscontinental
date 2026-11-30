<?php

namespace App\Services\Edi;

use App\Models\Company;
use App\Models\Invoice;
use App\Support\SalesOrderLinePresentation;

/**
 * Fixed-width EDI invoice for customers' store back-office systems
 * (same layout as japspos / sample Edi-Invoice-8435). One "A" header record,
 * then one "B" record per item; LF line endings.
 *
 * A record (59 chars)
 *   1      'A'
 *   2-31   vendor name, left aligned (30)
 *   32-41  invoice number, right aligned (10)
 *   42-49  invoice date MM/DD/YY
 *   50-59  invoice total, cents, zero padded (10)
 *
 * B record (67 chars)
 *   1      'B'
 *   2-12   UPC, 11 digits without check digit (or item text when no barcode)
 *   13-37  description (25)
 *   38-43  item code (6)
 *   44-49  unit price charged, cents (6)
 *   50-51  blank
 *   52-57  pack (6)
 *   58-62  quantity (5)
 *   63-67  retail price, cents (5)
 */
class EdiInvoiceExporter
{
    public function vendorName(Company $company): string
    {
        $name = trim((string) ($company->edi_vendor_name ?? ''));

        return $name !== '' ? $name : strtoupper((string) $company->name);
    }

    public function fileName(Invoice $invoice): string
    {
        return 'Edi-Invoice-'.preg_replace('/[^A-Za-z0-9_-]+/', '', (string) $invoice->invoice_number).'.txt';
    }

    public function build(Invoice $invoice): string
    {
        $company = $invoice->relationLoaded('company') && $invoice->company
            ? $invoice->company
            : Company::query()->findOrFail($invoice->company_id);

        $invoice->loadMissing([
            'salesOrder.lines.item.upcs',
            'voidedSalesOrder.lines.item.upcs',
        ]);

        $order = $invoice->orderForDocument();

        $invoiceDate = $invoice->invoice_date
            ? \Carbon\Carbon::parse($invoice->invoice_date)->format('m/d/y')
            : now()->format('m/d/y');

        $out = 'A'
            .$this->text($this->vendorName($company), 30)
            .$this->rtext((string) $invoice->invoice_number, 10)
            .$invoiceDate
            .$this->cents($invoice->invoice_total, 10)
            ."\n";

        if (! $order) {
            return $out;
        }

        $order->loadMissing(['lines.item.upcs']);

        foreach ($order->lines as $line) {
            $qty = (float) $line->qty_shipped;
            if ($qty <= 0) {
                $qty = (float) $line->qty_ordered;
            }
            if ($qty <= 0) {
                continue;
            }

            $item = $line->item;
            $name = (string) ($line->description ?: ($item->description ?? ''));
            $barcode = SalesOrderLinePresentation::itemBarcode($line);
            $itemCode = (string) ($line->item_code ?: ($item->item_code ?? ''));
            $retail = (float) ($item?->list_price ?: $item?->msrp ?: $line->price);

            $out .= 'B'
                .$this->upc($barcode, $name)
                .$this->text($name, 25)
                .$this->text($itemCode, 6)
                .$this->cents($line->price, 6)
                .'  '
                .$this->num(1, 6)
                .$this->num((int) round($qty), 5)
                .$this->cents($retail, 5)
                ."\n";
        }

        return $out;
    }

    /** 11-digit UPC without check digit; non-numeric codes are sent as text, like the sample. */
    protected function upc(string $code, string $name): string
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return str_repeat('0', 11);
        }
        if (ctype_digit($code)) {
            if (strlen($code) >= 12) {
                $code = substr(substr($code, 0, -1), -11);
            }

            return str_pad($code, 11, '0', STR_PAD_LEFT);
        }

        return $this->text($code, 11);
    }

    protected function ascii(string $s): string
    {
        $s = strtr($s, ['’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '×' => 'X']);
        $s = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: '';

        return preg_replace('/[^\x20-\x7E]/', '', str_replace(["\r", "\n", "\t"], ' ', $s));
    }

    protected function text(string $s, int $len): string
    {
        return str_pad(substr($this->ascii($s), 0, $len), $len, ' ', STR_PAD_RIGHT);
    }

    protected function rtext(string $s, int $len): string
    {
        $s = $this->ascii($s);

        return str_pad(substr($s, -$len), $len, ' ', STR_PAD_LEFT);
    }

    protected function num(int $n, int $len): string
    {
        $max = (int) str_repeat('9', $len);

        return str_pad((string) min(max(0, $n), $max), $len, '0', STR_PAD_LEFT);
    }

    protected function cents($amount, int $len): string
    {
        return $this->num((int) round(((float) $amount) * 100), $len);
    }
}
