<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'company_id', 'invoice_number', 'invoice_date', 'sales_order_id', 'voided_sales_order_id', 'voided_order_number',
        'customer_id', 'status', 'driver',
        'subtotal', 'total_discount', 'trade_discount', 'freight', 'miscellaneous', 'tax', 'invoice_total',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'subtotal' => 'decimal:4',
            'total_discount' => 'decimal:4',
            'trade_discount' => 'decimal:4',
            'freight' => 'decimal:4',
            'miscellaneous' => 'decimal:4',
            'tax' => 'decimal:4',
            'invoice_total' => 'decimal:4',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** Original SO while invoice is VOID (detached from sales_order_id). */
    public function voidedSalesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'voided_sales_order_id');
    }

    /** Active SO, or the SO this voided invoice came from (for PDF / display). */
    public function orderForDocument(): ?SalesOrder
    {
        if ($this->relationLoaded('salesOrder') && $this->salesOrder) {
            return $this->salesOrder;
        }
        if ($this->sales_order_id) {
            return $this->salesOrder()->first();
        }
        if ($this->relationLoaded('voidedSalesOrder') && $this->voidedSalesOrder) {
            return $this->voidedSalesOrder;
        }
        if ($this->voided_sales_order_id) {
            return $this->voidedSalesOrder()->first();
        }

        return null;
    }

    public function displayOrderNumber(): ?string
    {
        return $this->salesOrder?->order_number
            ?? $this->voided_order_number
            ?? $this->voidedSalesOrder?->order_number;
    }

    /**
     * Customer-facing invoice # (strips desktop PC# prefix; DB value stays prefixed).
     */
    public function displayNumber(): string
    {
        return \App\Support\DesktopDocumentNumber::display($this->invoice_number);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function payments(): HasMany
    {
        // Active (non-voided) payments — used for totals / balance.
        return $this->hasMany(InvoicePayment::class)->whereNull('voided_at');
    }

    /** All payment rows including void history. */
    public function allPayments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function credits(): HasMany
    {
        return $this->hasMany(InvoiceCredit::class);
    }

    public function voidLogs(): HasMany
    {
        return $this->hasMany(InvoiceVoidLog::class);
    }

    public function isVoid(): bool
    {
        return in_array(strtoupper(trim((string) $this->status)), ['VOID', 'VOIDED', 'CANCELLED', 'CANCELED'], true);
    }

    /**
     * Invoices that still count for sales / MSA (excludes void & cancelled).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Invoice>  $query
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\Invoice>
     */
    public function scopeNotVoid($query)
    {
        return $query->whereRaw("UPPER(COALESCE(status, '')) NOT IN ('VOID', 'VOIDED', 'CANCELLED', 'CANCELED')");
    }

    public function getTotalPaymentsAttribute(): float
    {
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return (float) $this->attributes['payments_sum_amount'];
        }

        if ($this->relationLoaded('payments')) {
            return (float) $this->payments->whereNull('voided_at')->sum('amount');
        }

        return (float) $this->payments()->sum('amount');
    }

    public function getTotalCreditsAttribute(): float
    {
        if (array_key_exists('credits_sum_amount', $this->attributes)) {
            return (float) $this->attributes['credits_sum_amount'];
        }

        if ($this->relationLoaded('credits')) {
            return (float) $this->credits->sum('amount');
        }

        return (float) $this->credits()->sum('amount');
    }

    /**
     * Open overpayment credit still on this invoice (memo reference_no = invoice_number).
     * Created when the customer paid more than the due; leftover becomes an Overpayment memo.
     */
    public function getTotalOverpaymentsAttribute(): float
    {
        if (array_key_exists('overpayments_sum_amount', $this->attributes)) {
            return round(max(0, (float) $this->attributes['overpayments_sum_amount']), 2);
        }

        return CreditMemo::openOverpaymentRemainingForInvoice(
            (int) $this->company_id,
            (string) $this->invoice_number,
            $this->customer_id ? (int) $this->customer_id : null,
        );
    }

    public function getInvoiceBalanceAttribute(): float
    {
        // Due after cash + applied credits (incl. applied overpayment credits).
        // Open overpayment leftover is shown separately (total_overpayments), not as negative due.
        return round((float) $this->invoice_total - $this->total_payments - $this->total_credits, 2);
    }

    /**
     * Other unpaid invoices for this customer (invoice no + due amount).
     *
     * @return array{lines: list<array{invoice_number: string, invoice_date: ?string, balance: float}>, total: float}
     */
    public static function previousOpenInvoices(int $companyId, ?int $customerId, ?int $exceptInvoiceId = null): array
    {
        if (! $customerId) {
            return ['lines' => [], 'total' => 0.0];
        }

        $rows = static::query()
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->when($exceptInvoiceId, fn ($q) => $q->where('id', '!=', $exceptInvoiceId))
            ->whereRaw("UPPER(COALESCE(status, '')) NOT IN ('PAID', 'VOID', 'CANCELLED')")
            ->withSum('payments as payments_sum_amount', 'amount')
            ->withSum('credits as credits_sum_amount', 'amount')
            ->orderBy('invoice_date')
            ->orderBy('invoice_number')
            ->get(['id', 'invoice_number', 'invoice_date', 'invoice_total']);

        $lines = [];
        $total = 0.0;
        foreach ($rows as $row) {
            $balance = round(max(0, (float) $row->invoice_total - (float) ($row->payments_sum_amount ?? 0) - (float) ($row->credits_sum_amount ?? 0)), 2);
            if ($balance < 0.005) {
                continue;
            }
            $lines[] = [
                'invoice_number' => (string) $row->invoice_number,
                'invoice_date' => optional($row->invoice_date)?->format('m/d/Y'),
                'balance' => $balance,
            ];
            $total += $balance;
        }

        return ['lines' => $lines, 'total' => round($total, 2)];
    }

    public static function previousOpenBalance(int $companyId, ?int $customerId, ?int $exceptInvoiceId = null): float
    {
        return self::previousOpenInvoices($companyId, $customerId, $exceptInvoiceId)['total'];
    }

    public static function nextNumber(int|string $companyId): string
    {
        return \App\Sync\SyncDocumentNumber::next(static::class, (int) $companyId, 'invoice_number', 100001);
    }
}
