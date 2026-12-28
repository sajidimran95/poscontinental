<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Item;
use App\Support\TobaccoItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * JAPS POS fixed-width tobacco product MSA sales file.
 * Layout locked to the approved sample:
 * requirment/NASHVILLE_GOODS_DISTRIBUTION_TOB_17033752_20260808.txt
 *
 * HID 337 · BID 275 · SID 551 · PUR 158 · TOT 194
 * Tobacco items only (type / brand / sticks / oz). No all-category fallback.
 */
class TobaccoProductSalesFileService
{
    public const HID_LEN = 337;

    public const BID_LEN = 275;

    public const SID_LEN = 551;

    public const PUR_LEN = 158;

    public const TOT_LEN = 194;

    /** Company / customer name width (approved sample uses 32). */
    public const NAME_LEN = 32;

    /** Street / location address width (approved sample uses 90). */
    public const ADDR_LEN = 90;

    /** Approved HID field after version 0002 — always 00000004. */
    public const HID_FORMAT_ID = '00000004';

    /** BID product description starts after BID(3)+UPC14+SKU14 (columns 32–81). */
    public const BID_DESC_AT = 31;

    public const BID_DESC_LEN = 50;

    /** Promotion Description columns 82–131 (MULTICAT BID). */
    public const BID_PROMO_DESC_AT = 81;

    public const BID_PROMO_DESC_LEN = 50;

    public const BID_SIZE_AT = 131;

    public const BID_NACS_AT = 144;

    /** @deprecated Promo text belongs in BID_PROMO_DESC_AT, not this later slot. */
    public const BID_PROMO_AT = 81;

    public const BID_STATE_AT = 207;

    public const BID_PRICE_TAG_AT = 247;

    public function build(Company $company, string $periodStart, string $periodEnd, Collection $invoices, string $product = 'all'): string
    {
        $product = $this->normalizeProduct($product);
        [$periodStart, $periodEnd] = $this->msaPeriod($periodStart, $periodEnd);
        $periodYmd = $this->ymd($periodEnd) ?: now()->format('Ymd');
        $fileYmd = now()->format('Ymd');
        $license = $this->licenseDigits($company, $product);
        $customers = $this->collectCustomerSalesFromInvoices($invoices, $product);
        $this->weekEnd = $this->parseDay($periodEnd) ?? Carbon::today();
        $this->changeAfterWeekEnd = null;
        $bidMap = $this->collectBidMap($invoices, $product);

        $lines = [];
        $lines[] = $this->hid($company, $license, $periodYmd, $fileYmd);

        $companyState = $this->companyLocation($company)['state'];

        // SID/PUR are built first; BID is written afterwards only for the product
        // codes actually used on a PUR (MSA S2013), one BID per code (MSA F2007).
        $sidPurLines = [];
        $usedCodes = [];

        $purCount = 0;
        $totalQty = 0;
        $totalReturns = 0;
        $sidCount = 0;
        $usedSid = [];

        foreach ($this->sidOrder($customers) as $bucket) {
            $sidCount++;
            [$custNo, $shipNo, $extNo] = $this->uniqueSidKeys($bucket['customer'], $sidCount, $usedSid);
            $sidLine = $this->sid($custNo, $shipNo, $extNo, $bucket['customer'], $company);
            $customerPurLines = [];

            // One PUR per customer + product code + date (MSA rejects duplicate keys).
            // MSA is sales-only: returns reduce that customer's in-period sales (FIFO);
            // leftover / return-only qty is omitted (never written as sale or return).
            $grouped = [];
            foreach ($bucket['lines'] as $sale) {
                /** @var Item $item */
                $item = $sale['item'];
                // MSA keys a brand on the distributor SKU (our item code), as the old system and Nashville send it.
                $code14 = $this->skuCode14($item);
                $key = $code14.'|'.$sale['date'];
                if (! isset($grouped[$key])) {
                    $grouped[$key] = ['code' => $code14, 'date' => $sale['date'], 'qty' => 0.0, 'amount' => 0.0];
                }
                $grouped[$key]['qty'] += (float) $sale['qty'];
                $grouped[$key]['amount'] += (float) $sale['amount'];
            }

            // Apply returns against that customer's in-period sales of the same product (FIFO).
            // MSA is sales-only: leftover returns (no matching sale in period) are dropped —
            // they are not written to PUR sales or returns fields.
            $byCode = [];
            foreach ($grouped as $row) {
                $byCode[$row['code']][] = $row;
            }
            $grouped = [];
            foreach ($byCode as $code14 => $rows) {
                usort($rows, fn ($a, $b) => strcmp($a['date'], $b['date']));
                $returnPool = 0.0;
                foreach ($rows as $row) {
                    if ($row['qty'] < 0) {
                        $returnPool += abs($row['qty']);
                    }
                }
                foreach ($rows as $row) {
                    if ($row['qty'] <= 0) {
                        continue;
                    }
                    $take = min($row['qty'], $returnPool);
                    $row['qty'] -= $take;
                    $returnPool -= $take;
                    if ($row['amount'] > 0 && ($row['qty'] + $take) > 0) {
                        $row['amount'] *= $row['qty'] / ($row['qty'] + $take);
                    } else {
                        $row['amount'] = max(0.0, $row['amount']);
                    }
                    if ($row['qty'] > 0.00001) {
                        $grouped[$code14.'|'.$row['date']] = $row;
                    }
                }
                // $returnPool leftover intentionally ignored — not a sale for this period.
            }
            ksort($grouped);

            foreach ($grouped as $sale) {
                $qtyInt = (int) round($sale['qty']);
                if ($qtyInt <= 0) {
                    continue;
                }
                $cents = max(0, (int) round($sale['amount'] * 100));
                $customerPurLines[] = $this->pur($custNo, $shipNo, $extNo, $sale['code'], $sale['date'], $qtyInt, $cents, 0);
                $usedCodes[$sale['code']] = true;
                $purCount++;
                $totalQty += $qtyInt;
            }

            // A store with no remaining sales (returns only) gets no SID either.
            if ($customerPurLines === []) {
                $sidCount--;
                continue;
            }
            $sidPurLines[] = $sidLine;
            array_push($sidPurLines, ...$customerPurLines);
        }

        // BID: exactly one record per product code that appears on a PUR.
        ksort($usedCodes, SORT_STRING);
        $bidCount = 0;
        $totalOnHand = 0;
        foreach (array_keys($usedCodes) as $code14) {
            $code14 = (string) $code14;
            $meta = $bidMap[$code14] ?? null;
            if (! $meta) {
                continue;
            }
            $totalOnHand += $meta['onHand'];
            $lines[] = $this->bid($this->itemCode14($meta['item']), $meta['item'], $companyState, $meta['onHand'], $code14);
            $bidCount++;
        }

        // As Nashville: every item with MSA Reporting on that has stock at the week end is a
        // Brand record too, even with no sale this week (MSA tracks inventory for all brands).
        // An item with 0 stock is only reported when a sale explains it (handled above).
        $stocked = [];
        foreach ($this->msaItemsWithStock($company, $product) as $item) {
            $sku = $this->skuCode14($item);
            if (isset($usedCodes[$sku])) {
                continue;
            }
            $onHand = $this->onHandAtWeekEnd($item);
            if ($onHand <= 0) {
                continue;
            }
            if (! isset($stocked[$sku])) {
                $stocked[$sku] = ['item' => $item, 'onHand' => 0];
            }
            $stocked[$sku]['onHand'] += $onHand;
        }
        ksort($stocked, SORT_STRING);
        foreach ($stocked as $sku => $meta) {
            $totalOnHand += $meta['onHand'];
            $lines[] = $this->bid($this->itemCode14($meta['item']), $meta['item'], $companyState, $meta['onHand'], (string) $sku);
            $bidCount++;
        }

        array_push($lines, ...$sidPurLines);

        $lines[] = $this->tot(
            $license,
            $periodYmd,
            $bidCount,
            $sidCount,
            $purCount,
            $totalQty,
            $totalReturns,
            $totalOnHand
        );

        // One record = one line. Never allow CR/LF inside a field (address, name, desc).
        $lines = array_map(fn (string $line) => str_replace(["\r", "\n"], '', $line), $lines);

        return implode("\r\n", $lines).($lines === [] ? '' : "\r\n");
    }

    public function filename(Company $company, string $periodEnd, string $product = 'all'): string
    {
        $product = $this->normalizeProduct($product);
        $name = (string) ($company->name ?: $company->code ?: 'COMPANY');
        $slug = Str::upper(preg_replace('/[^A-Za-z0-9]+/', '_', trim($name)) ?: 'COMPANY');
        $slug = trim($slug, '_');
        $tag = $product === 'cigarettes' ? 'CIG' : 'TOB';
        $license = $this->licenseDigits($company, $product);
        $date = $this->ymd($periodEnd) ?: now()->format('Ymd');

        return $slug.'_'.$tag.'_'.$license.'_'.$date.'.txt';
    }

    /**
     * Period exactly as selected (week buttons pick Sunday–Saturday; manual dates are kept).
     * Only fixes swapped dates and caps the end at today.
     *
     * @return array{0: string, 1: string}
     */
    public function msaPeriod(string $periodStart, string $periodEnd): array
    {
        $today = Carbon::today();
        $end = $this->parseDay($periodEnd) ?? $this->parseDay($periodStart) ?? $today->copy();
        $start = $this->parseDay($periodStart) ?? $end->copy();

        if ($end->gt($today)) {
            $end = $today->copy();
        }
        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    /**
     * One MSA TOB file = Sunday through Saturday. End date is always Saturday.
     *
     * @return array{0: string, 1: string}
     */
    public function msaSundayToSaturday(string $periodStart, string $periodEnd): array
    {
        $end = $this->parseDay($periodEnd) ?? $this->parseDay($periodStart) ?? Carbon::today();
        $lastSaturday = Carbon::today()->dayOfWeek === Carbon::SATURDAY
            ? Carbon::today()->startOfDay()
            : Carbon::today()->previous(Carbon::SATURDAY)->startOfDay();

        $weekEnd = $end->copy()->endOfWeek(Carbon::SATURDAY)->startOfDay();
        if ($weekEnd->gt($lastSaturday)) {
            $weekEnd = $lastSaturday->copy();
        }

        $weekStart = $weekEnd->copy()->subDays(6);

        return [$weekStart->toDateString(), $weekEnd->toDateString()];
    }

    protected function parseDay(string $date): ?Carbon
    {
        $ymd = $this->ymd($date);
        if (strlen($ymd) !== 8) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Ymd', $ymd)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function ymd(string $date): string
    {
        $digits = preg_replace('/\D+/', '', $date) ?? '';
        if (strlen($digits) >= 8) {
            return substr($digits, 0, 8);
        }

        return '';
    }

    protected function normalizeProduct(string $product): string
    {
        return match ($product) {
            'cigarettes' => 'cigarettes',
            'otp' => 'otp',
            default => 'all',
        };
    }

    /**
     * MULTICAT HID/TOT columns 4–11: MSAi Distributor ID (DID) only — never Secondary Tob/Cig license.
     */
    protected function licenseDigits(Company $company, string $product = 'all'): string
    {
        $raw = $company->msaDistributorId();
        $digits = preg_replace('/\D+/', '', (string) ($raw ?: '')) ?: '';

        if ($digits === '') {
            throw new \InvalidArgumentException(
                'Company MSA ID (distributor DID) is required for the MSA sales file HID/TOT records.'
            );
        }

        return $this->numDigits($digits, 8);
    }

    /**
     * Every reportable item in the period keyed by its 14-digit product code.
     * Items that normalise to the same code share one BID (on-hand summed).
     *
     * @return array<string, array{item: Item, onHand: int}>
     */
    protected function collectBidMap(Collection $invoices, string $product): array
    {
        $map = [];
        $seen = [];

        foreach ($invoices as $invoice) {
            foreach ($this->invoiceLines($invoice) as $line) {
                $item = $line->item ?? null;
                if (! $item || ! $this->itemMatchesFileProduct($item, $product)) {
                    continue;
                }
                $id = (int) $item->id;
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;

                $sku14 = $this->skuCode14($item);
                if (! isset($map[$sku14])) {
                    $map[$sku14] = ['item' => $item, 'onHand' => 0];
                }
                $map[$sku14]['onHand'] += $this->onHandAtWeekEnd($item);
            }
        }

        return $map;
    }

    /**
     * @return Collection<int, array{item: Item, qty: float, amount: float}>
     */
    protected function collectTobaccoItems(Collection $invoices): Collection
    {
        return $this->collectItemsFromInvoices($invoices, 'all');
    }

    /**
     * @return Collection<int, array{item: Item, qty: float, amount: float}>
     */
    protected function collectItemsFromInvoices(Collection $invoices, string $product): Collection
    {
        $map = [];

        foreach ($invoices as $invoice) {
            foreach ($this->invoiceLines($invoice) as $line) {
                $item = $line->item ?? null;
                if (! $item) {
                    continue;
                }
                if (! $this->itemMatchesFileProduct($item, $product)) {
                    continue;
                }
                $id = (int) $item->id;
                $qty = $this->lineQty($line);
                if ($qty == 0.0) {
                    continue;
                }
                // Signed amount so customer returns (negative qty) reduce MSA totals.
                $amount = $qty * (float) $line->price - (float) ($line->discount ?? 0);
                if (! isset($map[$id])) {
                    $map[$id] = ['item' => $item, 'qty' => 0.0, 'amount' => 0.0];
                }
                $map[$id]['qty'] += $qty;
                $map[$id]['amount'] += $amount;
            }
        }

        ksort($map);

        // BID only for items with net positive sales (returns are not MSA sales).
        return collect($map)
            ->filter(fn ($row) => (float) $row['qty'] > 0.00001)
            ->sortBy(fn ($row) => $this->itemCode14($row['item']))
            ->values()
            ->mapWithKeys(function ($row) {
                return [(int) $row['item']->id => $row];
            });
    }

    /**
     * @return array<int, array{customer: ?Customer, lines: list<array{item: Item, qty: float, amount: float, date: string}>}>
     */
    protected function collectCustomerSales(Collection $invoices): array
    {
        return $this->collectCustomerSalesFromInvoices($invoices, 'all');
    }

    /**
     * @return array<int, array{customer: ?Customer, lines: list<array{item: Item, qty: float, amount: float, date: string}>}>
     */
    protected function collectCustomerSalesFromInvoices(Collection $invoices, string $product): array
    {
        $out = [];

        foreach ($invoices as $invoice) {
            $customer = $invoice->customer ?? $invoice->salesOrder?->customer;
            $cid = (int) ($customer?->id ?: 0);
            if (! isset($out[$cid])) {
                $out[$cid] = ['customer' => $customer, 'lines' => []];
            }

            foreach ($this->invoiceLines($invoice) as $line) {
                $item = $line->item ?? null;
                if (! $item) {
                    continue;
                }
                if (! $this->itemMatchesFileProduct($item, $product)) {
                    continue;
                }
                $qty = $this->lineQty($line);
                if ($qty == 0.0) {
                    continue;
                }
                $discount = (float) ($line->discount ?? 0);
                $amount = $qty * (float) $line->price - ($qty < 0 ? -abs($discount) : abs($discount));
                $out[$cid]['lines'][] = [
                    'item' => $item,
                    'qty' => $qty,
                    'amount' => $amount,
                    'date' => optional($invoice->invoice_date)?->format('Ymd') ?: now()->format('Ymd'),
                ];
            }

            if ($out[$cid]['lines'] === []) {
                unset($out[$cid]);
            }
        }

        ksort($out);

        return $out;
    }

    protected function lineQty(object $line): float
    {
        $shipped = (float) ($line->qty_shipped ?? 0);
        $ordered = (float) ($line->qty_ordered ?? 0);

        // Prefer shipped when it has magnitude (sale or return); otherwise ordered.
        // Return lines are negative qty_ordered — must not be forced to 0 here.
        if (abs($shipped) > 0.00001) {
            return $shipped;
        }

        return $ordered;
    }

    protected function invoiceLines(Invoice $invoice): Collection
    {
        // Void / cancelled invoices must not appear on MSA (same idea as Velocity).
        if ($invoice->isVoid()) {
            return collect();
        }

        $order = $invoice->salesOrder;
        if (! $order) {
            return collect();
        }

        $soStatus = strtoupper(trim((string) ($order->status ?? '')));
        if (in_array($soStatus, ['VOID', 'VOIDED', 'CANCELLED', 'CANCELED'], true)) {
            return collect();
        }

        if (! $order->relationLoaded('lines')) {
            $order->load(['lines.item.category', 'lines.item.subcategory']);
        }

        return collect($order->lines ?? []);
    }

    protected function isTobaccoItem(?Item $item): bool
    {
        return TobaccoItem::reportsMsa($item);
    }

    protected function itemMatchesFileProduct(?Item $item, string $product): bool
    {
        if (! $item || ! TobaccoItem::reportsMsa($item) || $this->isExcludedFromTobFile($item)) {
            return false;
        }

        // Safety: MSA ticked by mistake on candy, drinks or other non-tobacco (e.g. CANDY BAG).
        // The item must be tobacco by its category / Tobacco Type, or a paper, tube or wrap.
        if (! TobaccoItem::isTobacco($item) && ! TobaccoItem::isPaperTubeWrap($item)) {
            return false;
        }

        if ($product === 'all') {
            return true;
        }

        $isCig = TobaccoItem::kind($item) === 'cigarettes';

        return $product === 'cigarettes' ? $isCig : ! $isCig;
    }

    protected function isExcludedFromTobFile(Item $item): bool
    {
        $hay = strtolower(trim(
            (string) ($item->description ?? '').' '
            .(string) ($item->item_code ?? '').' '
            .(string) ($item->category?->name ?? '').' '
            .(string) ($item->subcategory?->name ?? '')
        ));

        // Same rule as the Nashville exporter: THC / kratom / CBD / mushroom products and
        // batteries / chargers stay out. Hemp stays in only as a wrap, paper, tube or cone (003261).
        if (preg_match('/\b(thc|thca|thcp|hhc|delta[\s-]?(8|9|10)|cannabis|kratom|kanna|mushroom|psilly|cbd\s*(gumm|flower|oil|vape))/', $hay)) {
            return true;
        }
        if (preg_match('/\bhemp\b/', $hay) && ! TobaccoItem::isPaperTubeWrap($item)) {
            return true;
        }

        return (bool) preg_match('/\b(batter(y|ies)|chargers?)\b/', strtolower((string) ($item->description ?? '')));
    }

    /**
     * Items per selling unit, ported from the Nashville exporter:
     * cigarettes 200 (carton), wraps in pouches ("30/4CT POUCH" → 30), cigars in sticks
     * ("60PC", "5 CIGARS 8 PK" → 40), otherwise the pack count in the name or the item's
     * stick / pack field, with Nashville's defaults (nicotine pouch roll 5, cigarillo 20 …).
     */
    protected function itemsPerSellingUnit(Item $item): int
    {
        if (TobaccoItem::kind($item) === 'cigarettes') {
            // Read this before any "CT" in the name: ".5 ct" is not 5 sticks.
            return 200;
        }

        $desc = strtoupper((string) ($item->description ?: $item->item_code));
        $msaCategory = $this->nacsCode($item);

        if (preg_match('/\b(\d{1,3})\s*\/\s*\d{1,2}\s*ct\s+pouch/i', $desc, $m)) {
            return (int) $m[1];
        }

        $custom = (int) ($item->tobacco_stick_count ?: 0) ?: (int) ($item->cigarette_pack_size ?: 0);

        if ($this->isCigarItem($desc, $msaCategory)) {
            $sticks = $this->cigarSticksInText($desc);
            if ($sticks === null && $custom >= 2 && $custom <= 30
                && preg_match('/\b([2-5])\s*(?:(?:mini|premium)\s+)*(?:cigars?\s+|cigarillos?\s+)?for\s*\$?\s*\d/i', $desc, $p)
                && $custom * (int) $p[1] <= 100) {
                $sticks = $custom * (int) $p[1];
            }
            if ($sticks !== null) {
                return $sticks;
            }
        }

        $inferred = $this->inferItemsPerSellingUnit($item, $desc);

        if ($custom >= 1 && $custom <= 250) {
            if ($custom === 1 && $inferred > 1) {
                return $inferred;
            }
            if ($inferred >= 10 && $custom !== $inferred && preg_match('/\b(box\s+of|ct|count|pack|pk|pcs?)\b/i', $desc)) {
                return $inferred;
            }

            return $custom;
        }

        return $inferred;
    }

    protected function isCigarItem(string $description, string $msaCategory): bool
    {
        if (in_array($msaCategory, ['003251', '003252'], true)) {
            return true;
        }

        return ! in_array($msaCategory, ['003261', '003292'], true)
            && (bool) preg_match('/\b(cigars?|cigarillos?)\b/i', $description);
    }

    protected function cigarSticksInText(string $text): ?int
    {
        $text = strtolower($text);
        if (preg_match('/\b(\d{2,3})\s*(?:pc|pcs|ct|count)\b/', $text, $m)
            || preg_match('/\b(\d{2,3})[\s.]+(?:(?:mini|premium|handmade|pipe|tobacco|natural|leaf)[\s.]+)*(?:cigarillos?|cigars)\b/', $text, $m)) {
            $n = (int) $m[1];
            if ($n >= 2 && $n <= 250) {
                return $n;
            }
        }
        if (preg_match('/\b([1-9])\s+(?:(?:mini|premium)\s+)*(?:cigars?|cigarillos?)\b(?:\s+per\s+(?:pack|pouch))?(.*)$/', $text, $per)
            && preg_match('/\b(\d{1,2})\s*(?:pk|pac|pack|packs)\b/', $per[2], $packs)) {
            $n = (int) $per[1] * (int) $packs[1];
            if ($n >= 2 && $n <= 250 && (int) $packs[1] > 1 && (int) $packs[1] <= 30) {
                return $n;
            }
        }
        if (preg_match('/\b([2-9])\s+(?:premium\s+)?cigars\b(?!\s+for\b)(?:\s+fresh)?\s+pack\b/', $text, $m)) {
            return (int) $m[1];
        }
        // Box of pouches written as packs / cigars per pack: "30/2/1.29" → 60, "5/3/99" → 15,
        // "15/5FOR3/99" → 75, "10/5P" → 50. Only 2–5 per pack, so "25/24CT" papers never match.
        // "40/8CT" (Backwoods box): 40 cigars in 8 packs.
        if (preg_match('/\b(\d{2,3})\s*\/\s*(\d{1,2})\s*ct\b/', $text, $m) && (int) $m[1] > (int) $m[2] && (int) $m[1] <= 250) {
            return (int) $m[1];
        }
        if (preg_match('/\b(\d{1,2})\s*\/\s*([2-5])(?=\s*(?:\/|for|p\b|pk|pack|\$|\s|$))/', $text, $m)) {
            $n = (int) $m[1] * (int) $m[2];
            if ((int) $m[1] >= 2 && $n >= 2 && $n <= 250) {
                return $n;
            }
        }

        return null;
    }

    protected function inferItemsPerSellingUnit(Item $item, string $description): int
    {
        $text = $description !== '' ? $description : (string) $item->description;
        // Counts are read from the item name only. With the category name appended, a price
        // such as "30/2/1.29" next to category "Cigars" was read as 29 cigars.
        $name = strtolower($text);
        $haystack = strtolower(trim($text.' '.($item->subcategory?->name ?? '').' '.($item->category?->name ?? '')));

        if (preg_match('/\bbox\s+of\s+(\d{1,3})\b/', $name, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 250) {
            return (int) $m[1];
        }
        if (preg_match('/\b(\d{1,3})\s*(?:[a-z]+\s*)?(?:per\s*|\/\s*)(box|bx|tray|jar|case|display|carton)\b/', $name, $m)
            || preg_match('/\b(\d{1,3})\s*(box|bx)\b/', $name, $m)) {
            $n = (int) $m[1];
            if ($n >= 1 && $n <= 999) {
                return $n;
            }
        }
        if (preg_match_all('/\b(\d{1,3})\s*(pc|pcs|pk|pack|packs|ct|count|pouch|pouches|pouchs)\b/', $name, $all)) {
            $counts = array_filter(array_map('intval', $all[1]), fn ($n) => $n >= 1 && $n <= 250);
            if (! empty($counts)) {
                return max($counts);
            }
        }
        if (preg_match('/\b(\d{2,3})\s*(?:premium\s+)?(cigarillos?|cigars|cones|wraps|leaves|filters|tips|booklets|books)\b/', $name, $m)
            && (int) $m[1] >= 2 && (int) $m[1] <= 250) {
            return (int) $m[1];
        }
        if (preg_match('/\b(\d{1,3})\s*(?:[a-z]+\s*)?(?:per\s*|\/\s*)(pack|pk|bag|tin|tube|tupe)\b/', $name, $m)
            || preg_match('/\bpack\s+(\d{1,3})\b/', $name, $m)) {
            $n = (int) $m[1];
            if ($n >= 2 && $n <= 250) {
                return $n;
            }
        }
        if (preg_match('/\b(zyn|velo|rogue)\b|\bon!|\bnicotine\s+pouch/', $haystack)) {
            return 5;
        }

        $isAccessory = (bool) preg_match('/\b(holder|filler|shooter|pillow|wallet|bag|costume|pipe|glass|tray|machine|roller|cutter|case)\b/', $name);
        if (preg_match('/\bblazy\s+su[sz]an\b/', $name) && ! $isAccessory) {
            if (preg_match('/\bcones?\s+jarr?\b/', $name)) {
                return 50;
            }
            if (preg_match('/\bcones?\b/', $name)) {
                return 21;
            }
            if (preg_match('/\b(papers?|tips|filters)\b/', $name)) {
                return 50;
            }
        }
        if (preg_match('/\braw\b/', $name) && ! $isAccessory) {
            if (preg_match('/\bcones\b|\bcone\s+(classic|organic|black|king|1|natural|ethereal|single)\b/', $name)) {
                return 32;
            }
            if (preg_match('/\b(papers?|connoisseu?rs?|rolls?|ro)\b/', $name)) {
                return 24;
            }
            if (preg_match('/\btips\b/', $name)) {
                return 50;
            }
        }
        if (preg_match('/\b(lighter|zippo|torch|bic\b|clipper)\b/', $haystack)) {
            return 1;
        }
        $isVapor = (bool) preg_match('/\be-?cig|\b(vape|disposable|puffs?|pods?|juul|vuse|elf\s*bar|geek|device)\b/', $haystack);
        if (! $isVapor && (preg_match('/\bcarton\b/', $name) || preg_match('/\bcigarettes?\b/', $name))
            && ! preg_match('/\bcigarettes?\s+(holder|rolling|roller|machine|tubes?|case|tobacco)\b/', $name)) {
            return 200;
        }
        if (preg_match('/\b(can|roll|cans)\b/', $haystack) && preg_match('/\b(moist|snuff|cope|skoal|copenhagen)\b/', $haystack)) {
            return 5;
        }
        if (preg_match('/\b(cigarillo|little\s+cigar|filtered\s+cigar)\b/', $haystack)) {
            return 20;
        }
        if (preg_match('/\b(pod|pods|refill)\b/', $haystack)) {
            return 4;
        }
        if (preg_match('/\b(e-?cig|vape|disposable|puff|juul|elf\s*bar|geek)\b/', $haystack)) {
            return 1;
        }
        if (preg_match('/\bcigar\b/', $haystack)) {
            return 20;
        }

        return 1;
    }

    protected ?Carbon $weekEnd = null;

    /** @var array<int, float>|null item id => stock change after the week end */
    protected ?array $changeAfterWeekEnd = null;

    /**
     * Stock at the end of the reported week, as Nashville sends it:
     * today's on hand minus every inventory journal change dated after the week end.
     */
    protected function onHandAtWeekEnd(Item $item): int
    {
        $current = (float) ($item->quantity_in_stock ?? 0);
        if (! $this->weekEnd || $this->weekEnd->isToday() || $this->weekEnd->isFuture()) {
            return max(0, (int) round($current));
        }

        if ($this->changeAfterWeekEnd === null) {
            $this->changeAfterWeekEnd = [];
            if (Schema::hasTable('inventory_journal_entries')) {
                $this->changeAfterWeekEnd = DB::table('inventory_journal_entries')
                    ->where('company_id', (int) $item->company_id)
                    ->where('created_at', '>', $this->weekEnd->copy()->endOfDay())
                    ->groupBy('item_id')
                    ->selectRaw('item_id, SUM(qty_change) as qty')
                    ->pluck('qty', 'item_id')
                    ->map(fn ($v) => (float) $v)
                    ->all();
            }
        }

        $after = (float) ($this->changeAfterWeekEnd[(int) $item->id] ?? 0);

        return max(0, (int) round($current - $after));
    }

    protected function onHandQty(Item $item): int
    {
        return max(0, (int) round((float) ($item->quantity_in_stock ?? 0)));
    }

    /** 10-digit phone only. Short values like "2" are left blank — never 0000000002. */
    protected function phone10(?string ...$raws): string
    {
        foreach ($raws as $raw) {
            $digits = preg_replace('/\D+/', '', (string) $raw) ?: '';
            if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
                $digits = substr($digits, 1);
            }
            if (strlen($digits) === 10) {
                return $digits;
            }
        }

        return str_repeat(' ', 10);
    }

    /**
     * 14-digit numeric product code from Primary UPC, else item code, else id.
     * Approved BID/PUR product identity is this UPC — not a sequential 1,2,3 key.
     */
    /**
     * Items with MSA Reporting on for this company and file type (cigarettes / other).
     *
     * @return Collection<int, Item>
     */
    protected function msaItemsWithStock(Company $company, string $product): Collection
    {
        return Item::query()
            ->with(['category', 'subcategory'])
            ->where('company_id', (int) $company->id)
            ->where('msa_reporting', true)
            ->orderBy('id')
            ->get()
            ->filter(fn (Item $item) => $this->itemMatchesFileProduct($item, $product))
            ->values();
    }

    /** @var array<int, string> item id => 14-char SKU */
    protected array $sku14Cache = [];

    /**
     * Distributor SKU for BID/PUR: the item code, left-padded with 0 to 14 (letters kept),
     * e.g. 2079D → 0000000002079D. This is the key MSA has on file from the old system,
     * and what the Nashville exporter sends. No item code → the UPC code.
     */
    protected function skuCode14(Item $item): string
    {
        $id = (int) $item->id;
        if (isset($this->sku14Cache[$id])) {
            return $this->sku14Cache[$id];
        }

        $key = $this->skuKey((string) ($item->item_code ?? ''));
        if ($key === null) {
            return $this->sku14Cache[$id] = $this->itemCode14($item);
        }

        // As Nashville: MSA ties one SKU to one product in every weekly file, so when two items
        // pad to the same SKU (2154 / 02154) the oldest item keeps it and the other gets a
        // private code built from its id. This never depends on which items sold this week.
        $claims = $this->skuClaims((int) $item->company_id);
        $owner = $claims[$key] ?? $id;
        if ($owner !== $id) {
            return $this->sku14Cache[$id] = $this->syntheticGtin14($item);
        }

        return $this->sku14Cache[$id] = $key;
    }

    /** Item code → 14-char SKU (letters kept), or null when it has nothing usable. */
    protected function skuKey(string $itemCode): ?string
    {
        $raw = preg_replace('/[^A-Za-z0-9]+/', '', $itemCode) ?: '';
        if ($raw === '' || preg_match('/^0+$/', $raw)) {
            return null;
        }
        if (strlen($raw) > 14) {
            $raw = substr($raw, -14);
        }

        return str_pad($raw, 14, '0', STR_PAD_LEFT);
    }

    /** @var array<int, array<string, int>> company id => SKU => owning (lowest) item id */
    protected array $skuClaimsCache = [];

    /** @return array<string, int> */
    protected function skuClaims(int $companyId): array
    {
        if (isset($this->skuClaimsCache[$companyId])) {
            return $this->skuClaimsCache[$companyId];
        }

        $claims = [];
        $rows = DB::table('items')->where('company_id', $companyId)->orderBy('id')->get(['id', 'item_code']);
        foreach ($rows as $row) {
            $key = $this->skuKey((string) $row->item_code);
            if ($key !== null && ! isset($claims[$key])) {
                $claims[$key] = (int) $row->id;
            }
        }

        return $this->skuClaimsCache[$companyId] = $claims;
    }

    /** Private GTIN-style code (indicator 2 + item id), as Nashville's syntheticGtin14. */
    protected function syntheticGtin14(Item $item): string
    {
        return '2'.str_pad((string) max(1, (int) $item->id % 10000000000000), 13, '0', STR_PAD_LEFT);
    }

    /** @var array<int, string> item id => 14-digit code */
    protected array $code14Cache = [];

    protected function itemCode14(Item $item): string
    {
        $id = (int) $item->id;
        if (isset($this->code14Cache[$id])) {
            return $this->code14Cache[$id];
        }

        // 1) Primary UPC, if it is a real barcode (UPC-A, UPC-E or GTIN).
        $upc = $this->validUpc((string) ($item->primary_upc ?? ''));

        // 2) Primary missing/short → first real 12-digit barcode among the item's aliases.
        if ($upc === null) {
            $aliases = $item->relationLoaded('upcs')
                ? $item->upcs
                : $item->upcs()->get(['upc', 'is_primary', 'sort_order']);
            foreach ($aliases as $alias) {
                $upc = $this->validUpc((string) $alias->upc);
                if ($upc !== null) {
                    break;
                }
            }
        }

        // 3) No real barcode: as Nashville, keep Primary UPC digits of retail length (8–14),
        //    otherwise a stable private code 2 + item id (never all zeros, never the item code).
        if ($upc === null) {
            $digits = preg_replace('/\D+/', '', (string) ($item->primary_upc ?: '')) ?: '';
            $upc = (strlen($digits) >= 8 && strlen($digits) <= 14 && ! preg_match('/^0+$/', $digits))
                ? $digits
                : $this->syntheticGtin14($item);
        }

        return $this->code14Cache[$id] = $this->numDigits($upc, 14);
    }

    /**
     * A usable product barcode, normalised: 12-digit UPC-A with a correct check digit
     * (11 digits = UPC-A missing its leading 0), 8-digit UPC-E expanded to UPC-A,
     * or a 13/14-digit EAN/GTIN. Anything else (vendor codes, short numbers) → null.
     */
    protected function validUpc(string $value): ?string
    {
        $d = preg_replace('/\D+/', '', $value) ?: '';

        return match (strlen($d)) {
            8 => $this->upcEToUpcA($d),
            11 => $this->upcCheckOk('0'.$d) ? '0'.$d : null,
            12 => $this->upcCheckOk($d) ? $d : null,
            13, 14 => $d,
            default => null,
        };
    }

    protected function upcCheckOk(string $upc12): bool
    {
        $sum = 0;
        for ($i = 0; $i < 11; $i++) {
            $sum += (int) $upc12[$i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - ($sum % 10)) % 10 === (int) $upc12[11];
    }

    /**
     * Expand an 8-digit UPC-E (number system 0/1 + 6 digits + check) to 12-digit UPC-A.
     * Returns null when the value is not a valid UPC-E, so other codes stay unchanged.
     */
    protected function upcEToUpcA(string $digits): ?string
    {
        if (! preg_match('/^[01]\d{7}$/', $digits)) {
            return null;
        }

        $ns = $digits[0];
        $d = substr($digits, 1, 6);
        $check = $digits[7];
        $last = (int) $d[5];

        $body = match (true) {
            $last <= 2 => $d[0].$d[1].$d[5].'0000'.$d[2].$d[3].$d[4],
            $last === 3 => $d[0].$d[1].$d[2].'00000'.$d[3].$d[4],
            $last === 4 => $d[0].$d[1].$d[2].$d[3].'00000'.$d[4],
            default => $d[0].$d[1].$d[2].$d[3].$d[4].'0000'.$d[5],
        };
        $upcA11 = $ns.$body;

        $sum = 0;
        for ($i = 0; $i < 11; $i++) {
            $sum += (int) $upcA11[$i] * ($i % 2 === 0 ? 3 : 1);
        }
        $calc = (10 - ($sum % 10)) % 10;

        return (string) $calc === $check ? $upcA11.$check : null;
    }

    /**
     * Real account numbers are written first so a walk-in cannot claim account 68
     * just because it is the 68th store in the file (MSA error 6032).
     *
     * @param  array<int, array{customer: ?Customer, lines: list<array{item: Item, qty: float, amount: float, date: string}>}>  $customers
     * @return list<array{customer: ?Customer, lines: list<array{item: Item, qty: float, amount: float, date: string}>}>
     */
    protected function sidOrder(array $customers): array
    {
        $buckets = array_values($customers);
        usort($buckets, function (array $a, array $b): int {
            $aAccount = preg_replace('/\D+/', '', (string) ($a['customer']?->customer_id ?? '')) !== '';
            $bAccount = preg_replace('/\D+/', '', (string) ($b['customer']?->customer_id ?? '')) !== '';
            if ($aAccount !== $bAccount) {
                return $aAccount ? -1 : 1;
            }

            return ((int) ($a['customer']?->id ?? 0)) <=> ((int) ($b['customer']?->id ?? 0));
        });

        return $buckets;
    }

    /**
     * Customer # + Shipping # + Extension must be unique on every SID (MSA 6032).
     * One account keeps that number in all three fields. A later store that would
     * repeat it gets a different extension. Walk-in has no account digits, so it
     * uses its customer id instead of the file sequence.
     *
     * @param  array<string, true>  $used
     * @return array{0: string, 1: string, 2: string}
     */
    protected function uniqueSidKeys(?Customer $customer, int $fallbackSeq, array &$used): array
    {
        $accountDigits = preg_replace('/\D+/', '', (string) ($customer?->customer_id ?? '')) ?: '';
        $idDigits = (string) ($customer?->id ?: $fallbackSeq);
        $hasAccount = $accountDigits !== '';

        $custNo = $this->numDigits($hasAccount ? $accountDigits : $idDigits, 8);
        $shipNo = $custNo;
        $extNo = $custNo;

        $combo = $custNo.$shipNo.$extNo;
        if (isset($used[$combo])) {
            $n = max(1, (int) $idDigits);
            do {
                $extNo = $this->numDigits((string) $n, 8);
                $combo = $custNo.$shipNo.$extNo;
                $n++;
            } while (isset($used[$combo]));
        }

        $used[$combo] = true;

        return [$custNo, $shipNo, $extNo];
    }

    /**
     * HID contact: last name (20) then first name (20), same as approved HOSSAIN / EMRAN.
     *
     * @return array{last: string, first: string}
     */
    protected function contactNames(Company $company): array
    {
        $raw = strtoupper(trim((string) ($company->contact_name ?: '')));
        if ($raw === '') {
            $raw = strtoupper(trim((string) ($company->name ?: 'OFFICE STAFF')));
            $raw = preg_replace('/\b(INC|LLC|LTD|CO|CORP|COMPANY)\b\.?/', '', $raw) ?? $raw;
            $raw = trim(preg_replace('/\s+/', ' ', $raw) ?? '') ?: 'OFFICE STAFF';
        }

        $parts = preg_split('/\s+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: ['OFFICE'];
        if (count($parts) === 1) {
            return ['last' => $parts[0], 'first' => 'OFFICE'];
        }
        $last = (string) array_pop($parts);

        return ['last' => $last, 'first' => implode(' ', $parts)];
    }

    protected function isPromoItem(Item $item): bool
    {
        return $this->promoDetails($item)['flag'];
    }

    /**
     * MSA BID promo: Y/N at column 138, description at columns 82–131.
     * Do not put "PROMO" in NACS (the 6-char field after the indicator).
     *
     * @return array{flag: bool, description: string}
     */
    protected function promoDetails(Item $item): array
    {
        $desc = $this->upperAscii(trim((string) ($item->manu_promotion_description ?? '')));
        $promoItem = strtolower(trim((string) ($item->manu_promotion_item ?? '')));
        $promoItemOn = $promoItem !== ''
            && ! in_array($promoItem, ['false', 'n', 'no', '0', 'off'], true);
        $flag = $promoItemOn
            || filled($item->promotion_schedule_id)
            || filled($item->manu_promotion_code)
            || $desc !== '';

        $fromName = $this->promoTextFromDescription((string) ($item->description ?? ''));
        if ($fromName !== '') {
            $flag = true;
            if ($desc === '') {
                $desc = $fromName;
            }
        }

        if (strlen($desc) > self::BID_PROMO_DESC_LEN) {
            $desc = substr($desc, 0, self::BID_PROMO_DESC_LEN);
        }

        return [
            'flag' => $flag,
            'description' => $desc,
        ];
    }

    /**
     * Pull visible deal text from an item description (Swisher / Havana style).
     */
    protected function promoTextFromDescription(string $description): string
    {
        $text = $this->upperAscii($description);
        if ($text === '') {
            return '';
        }

        $patterns = [
            '/\d+(?:\s*\/\s*\d+)?\s+FOR\s+\$?\d+(?:\.\d{1,2})/',
            '/\d+\s*\/\s*\$\s*\d+(?:\.\d{1,2})/',
            '/\d+(?:\s*\/\s*\d+){1,2}\s*\/\s*\$?\d+(?:\.\d{1,2})\$?/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                return trim(preg_replace('/\s+/', ' ', $m[0]) ?? $m[0]);
            }
        }

        return '';
    }

    /**
     * HID — 337 chars (name32 + location/address90 + city/state/zip).
     * After version 0002 the approved file always writes 00000004 (not BID count).
     */
    protected function hid(Company $company, string $license, string $periodYmd, string $fileYmd): string
    {
        $loc = $this->companyLocation($company);
        $names = $this->contactNames($company);
        $phone = $this->numDigits(preg_replace('/\D+/', '', $loc['phone']) ?: '0', 10);
        $fax = $this->numDigits(preg_replace('/\D+/', '', $loc['fax']) ?: '0', 10);

        return $this->fields([
            ['HID', 3],
            [$license, 8, '0', STR_PAD_LEFT],
            ['TOB  W', 6],
            [$periodYmd, 8],
            [$this->upperAscii($loc['name']), self::NAME_LEN],
            [$this->upperAscii($loc['address']), self::ADDR_LEN],
            [$this->upperAscii($loc['city']), 25],
            [$this->upperAscii($loc['state']), 2],
            [$this->zip9($loc['zip']), 9, '0', STR_PAD_RIGHT],
            ['USA', 3],
            [$this->upperAscii($names['last']), 20],
            [$this->upperAscii($names['first']), 20],
            ['00000', 5, '0', STR_PAD_LEFT],
            [$phone, 10, '0', STR_PAD_LEFT],
            ['00000', 5, '0', STR_PAD_LEFT],
            [$fax, 10, '0', STR_PAD_LEFT],
            [strtolower($this->ascii($loc['email'])), 60],
            ['0002', 4],
            [self::HID_FORMAT_ID, 8],
            [$fileYmd, 8],
            ['0', 1],
        ], self::HID_LEN);
    }

    /**
     * BID — 275 chars.
     * MULTICAT: desc 32–81, promo desc 82–131, items/unit 132–137, promo Y/N 138.
     * Never write PROMO into NACS. Promo wording stays in columns 82–131 only.
     */
    protected function bid(string $code14, Item $item, string $companyState, int $onHand = 0, ?string $sku14 = null): string
    {
        $sku14 = $sku14 ?? $code14;
        // Full item name, as the old system and Nashville send it (MSA matched brands on this text).
        $rawDesc = trim(preg_replace('/\s+/', ' ', $this->upperAscii((string) ($item->description ?: $item->item_code))) ?? '');
        $promo = $this->promoDetails($item);
        $desc = $rawDesc !== '' ? $rawDesc : 'PRODUCT '.$item->item_code;
        if (strlen($desc) > self::BID_DESC_LEN) {
            $desc = substr($desc, 0, self::BID_DESC_LEN);
        }
        $promoDesc = $promo['flag'] ? $promo['description'] : '';
        $unitSize = $this->itemsPerSellingUnit($item);
        $state = $this->upperAscii(substr($companyState ?: 'MI', 0, 2));

        return $this->fields([
            ['BID', 3],
            [$code14, 14, '0', STR_PAD_LEFT], // UPC (GTIN-14)
            [$sku14, 14, '0', STR_PAD_LEFT],  // distributor SKU = item code
            [$desc, self::BID_DESC_LEN],
            [$promoDesc, self::BID_PROMO_DESC_LEN],
            [$this->num($unitSize, 6), 6, '0', STR_PAD_LEFT],
            [$promo['flag'] ? 'Y' : 'N', 1],
            ['', 6],
            [$this->nacsCode($item), 6],
            ['', 10],
            ['0', 6, '0', STR_PAD_LEFT],
            ['', 41],
            [$state, 2],
            ['', 32],
            ['', 6],
            ['003', 3],
            [$this->num($onHand, 11), 11, '0', STR_PAD_LEFT],
            ['006', 3],
            ['0', 11, '0', STR_PAD_LEFT],
        ], self::BID_LEN);
    }

    /** Keep product description free of deal text so it cannot shift into promo / size columns. */
    protected function productDescriptionWithoutPromo(string $description, string $promoText): string
    {
        $text = $this->upperAscii($description);
        if ($promoText !== '') {
            $text = str_replace($promoText, ' ', $text);
        }
        $fromName = $this->promoTextFromDescription($description);
        if ($fromName !== '') {
            $text = str_replace($fromName, ' ', $text);
        }

        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    /**
     * SID — 551 chars (customer + location bill-to / ship-to).
     */
    protected function sid(string $custNo, string $shipNo, string $extNo, ?Customer $customer, Company $company): string
    {
        $co = $this->companyLocation($company);
        $ship = $this->customerShipTo($customer);

        $isWalkIn = ! $customer
            || strtoupper((string) ($customer->customer_id ?? '')) === 'WALKIN'
            || preg_match('/^\s*walk[\s-]?in\s+customer\s*$/i', (string) ($customer->company_name ?? '')) === 1;

        $name = $this->upperAscii((string) (
            $customer?->company_name
            ?: $customer?->contact
            ?: $ship['name']
            ?: 'WALK-IN CUSTOMER'
        ));

        $addr = $this->upperAscii(trim((string) (
            $customer?->address
            ?: $ship['address']
            ?: $customer?->owner_address
            ?: ''
        )));
        $city = $this->upperAscii(trim((string) (
            $customer?->city
            ?: $ship['city']
            ?: $customer?->owner_city
            ?: ''
        )));
        $state = $this->upperAscii(substr(trim((string) (
            $customer?->state
            ?: $ship['state']
            ?: $customer?->owner_state
            ?: ''
        )), 0, 2));
        $zip = $this->zip9((string) (
            $customer?->zip_code
            ?: $ship['zip']
            ?: $customer?->owner_zip
            ?: ''
        ));
        $phone = $this->phone10(
            $customer?->telephone,
            $customer?->mobile,
            $customer?->telephone2,
            $ship['phone'],
            $customer?->owner_telephone
        );

        if ($isWalkIn) {
            $name = $this->upperAscii($name !== '' && $name !== 'WALK-IN CUSTOMER' ? $name : $co['name']);
            $addr = $this->upperAscii($addr !== '' ? $addr : $co['address']);
            $city = $this->upperAscii($city !== '' ? $city : $co['city']);
            $state = $this->upperAscii($state !== '' ? $state : $co['state']);
            $zip = $zip !== $this->zip9('') ? $zip : $this->zip9($co['zip']);
            $phone = $phone !== str_repeat(' ', 10)
                ? $phone
                : $this->phone10($co['phone']);
            $name2 = $this->upperAscii($co['name']);
            $addr2 = $this->upperAscii($co['address']);
            $city2 = $this->upperAscii($co['city']);
            $state2 = $this->upperAscii($co['state']);
            $zip2 = $this->zip9($co['zip']);
            $phone2 = $this->phone10($co['phone']);
            $accountYn = 'YN';
            $shipFlag = ' N';
        } else {
            $name2 = $name;
            $addr2 = $addr;
            $city2 = $city;
            $state2 = $state;
            $zip2 = $zip;
            $phone2 = $phone;
            $accountYn = 'NN';
            $shipFlag = ' Y';
        }

        $typeLabel = 'RETAIL';
        $acctType = $this->upperAscii((string) ($customer?->account_type ?? ''));
        if (str_contains($acctType, 'DISTRIB') || str_contains($acctType, 'WHOLE') || str_contains($name, 'DISTRIBUTOR')) {
            $typeLabel = 'DISTRIBUTOR';
        }
        if ($isWalkIn) {
            $typeLabel = 'RETAIL';
        }

        return $this->fields([
            ['SID', 3],
            [$custNo, 8, '0', STR_PAD_LEFT],
            [$shipNo, 8, '0', STR_PAD_LEFT],
            [$extNo, 8, '0', STR_PAD_LEFT],
            [$name, self::NAME_LEN],
            [$shipNo, 8, '0', STR_PAD_LEFT],
            [$addr, self::ADDR_LEN],
            [$city, 25],
            [$state, 2],
            [$zip, 9, '0', STR_PAD_RIGHT],
            ['USA', 3],
            [$state, 2],
            ['', 3],
            [$phone, 10],
            [$typeLabel, 20],
            ['0', 7, '0', STR_PAD_LEFT],
            [$accountYn, 2],
            ['', 66],
            [$name2, self::NAME_LEN],
            [$addr2, self::ADDR_LEN],
            [$city2, 25],
            [$state2, 2],
            [$zip2, 9, '0', STR_PAD_RIGHT],
            ['USA', 3],
            ['', 5],
            [$phone2, 10],
            ['0', 14, '0', STR_PAD_LEFT],
            [$shipFlag, 2],
            ['', 41],
            ['0', 11, '0', STR_PAD_LEFT],
        ], self::SID_LEN);
    }

    /**
     * @return array{name: string, address: string, city: string, state: string, zip: string, phone: string}
     */
    protected function customerShipTo(?Customer $customer): array
    {
        $empty = ['name' => '', 'address' => '', 'city' => '', 'state' => '', 'zip' => '', 'phone' => ''];
        if (! $customer) {
            return $empty;
        }

        $rows = $customer->relationLoaded('shippingAddresses')
            ? $customer->shippingAddresses
            : collect();
        $row = $rows->firstWhere('is_primary', true) ?: $rows->first();
        if (! $row) {
            return $empty;
        }

        return [
            'name' => trim((string) ($row->name ?? '')),
            'address' => trim((string) ($row->address ?? '')),
            'city' => trim((string) ($row->city ?? '')),
            'state' => trim((string) ($row->state ?? '')),
            'zip' => trim((string) ($row->zip ?? '')),
            'phone' => trim((string) ($row->telephone ?? '')),
        ];
    }

    /**
     * @return array{name: string, address: string, city: string, state: string, zip: string, contact: string, email: string, phone: string, fax: string, fein: string}
     */
    protected function companyLocation(Company $company): array
    {
        $address = trim((string) ($company->address ?: ''));
        if ($address === '') {
            $address = (string) config('company.address', '');
        }

        $city = trim((string) ($company->city ?: ''));
        $state = strtoupper(substr(trim((string) ($company->state ?: '')), 0, 2));
        $zip = trim((string) ($company->zip_code ?: ''));

        if ($city === '' && $state === '' && $zip === '') {
            $cityLine = (string) config('company.city_line', 'ANN ARBOR, MI 48108');
            if (preg_match('/^(.+?),\s*([A-Z]{2})\s*(\d{5})/i', $cityLine, $m)) {
                $city = trim($m[1]);
                $state = strtoupper($m[2]);
                $zip = $m[3];
            }
        }

        if ($state === '') {
            $state = 'MI';
        }
        if ($zip === '') {
            $zip = '00000';
        }

        return [
            'name' => trim((string) ($company->name ?: $company->code ?: 'COMPANY')),
            'address' => $address,
            'city' => $city,
            'state' => $state,
            'zip' => $zip,
            'contact' => trim((string) ($company->contact_name ?: 'OFFICE')),
            'email' => trim((string) ($company->email ?: '')),
            'phone' => trim((string) ($company->phone ?: '')),
            'fax' => trim((string) ($company->fax ?: '')),
            'fein' => (string) ($company->fein_no ?: '0'),
        ];
    }

    /**
     * PUR — 158 chars. 001 qty, 002 dollars, 004 saleable returns, 005 filler.
     */
    protected function pur(
        string $custNo,
        string $shipNo,
        string $extNo,
        string $productKey,
        string $saleDateYmd,
        int $qty,
        int $cents,
        int $returns = 0
    ): string {
        return $this->fields([
            ['PUR', 3],
            [$custNo, 8, '0', STR_PAD_LEFT],
            [$shipNo, 8, '0', STR_PAD_LEFT],
            [$extNo, 8, '0', STR_PAD_LEFT],
            [$productKey, 14, '0', STR_PAD_LEFT],
            ['', 33],
            [$saleDateYmd, 8],
            ['', 20],
            ['001', 3],
            [$this->num($qty, 11), 11, '0', STR_PAD_LEFT],
            ['002', 3],
            [$this->num($cents, 11), 11, '0', STR_PAD_LEFT],
            ['004', 3],
            ['0', 11, '0', STR_PAD_LEFT],
            ['005', 3],
            [$returns > 0 ? '-'.$this->num($returns, 10) : $this->num(0, 11), 11],
        ], self::PUR_LEN);
    }

    /**
     * TOT — 194 chars. 001 qty, 002 dollars, 003 on-hand, then 006/004/005.
     */
    protected function tot(
        string $license,
        string $periodYmd,
        int $bidCount,
        int $sidCount,
        int $purCount,
        int $totalQty,
        int $totalReturns,
        int $totalOnHand
    ): string {
        return $this->fields([
            ['TOT', 3],
            [$license, 8, '0', STR_PAD_LEFT],
            [$periodYmd, 8],
            [$this->num($bidCount, 9), 9, '0', STR_PAD_LEFT],
            [$this->num($sidCount, 9), 9, '0', STR_PAD_LEFT],
            [$this->num($purCount, 9), 9, '0', STR_PAD_LEFT],
            ['', 40],
            ['001', 3],
            [$this->num($totalQty, 15), 15, '0', STR_PAD_LEFT],
            ['', 18], // dollars blank, as in the approved Nashville file
            ['003', 3],
            [$this->num($totalOnHand, 15), 15, '0', STR_PAD_LEFT],
            ['006', 3],
            ['0', 15, '0', STR_PAD_LEFT],
            ['004', 3],
            ['0', 15, '0', STR_PAD_LEFT],
            ['005', 3],
            [$totalReturns > 0 ? '-'.$this->num($totalReturns, 14) : $this->num(0, 15), 15],
        ], self::TOT_LEN);
    }

    protected function nacsCode(Item $item): string
    {
        $type = TobaccoItem::kind($item);

        // Order follows the Nashville exporter: vapor first, then papers / tubes / wraps.
        $name = strtolower((string) ($item->description ?? ''));
        // Lighters / torches are an MSA accessory (003263), never vapor — as in the Nashville exporter.
        if (preg_match('/\b(lighters?|zippo|bic|clipper\s*lighter)\b/', $name) || preg_match('/\btorch\b.*\blighter\b|\blighter\b.*\btorch\b/', $name)) {
            return '003263';
        }
        // As Nashville's category description code: a subcategory, then category, whose Code is a
        // 6-digit MSA code (e.g. 003211) decides for every item in it.
        foreach ([$item->subcategory?->code, $item->category?->code] as $catCode) {
            $catCode = preg_replace('/\D+/', '', (string) $catCode) ?: '';
            if (strlen($catCode) === 6 && str_starts_with($catCode, '003')) {
                return $catCode;
            }
        }
        if (in_array($type, ['vape', 'ecig'], true)
            || ($type !== 'cigarettes' && preg_match('/\be-?cig(?:arettes?|ars?|s)?\b|\b(vape|disposable|puffs?|pods?|juul|elf\s*bar|geek\s*bar|mr\s*fog)\b/', $name))) {
            return '003292';
        }
        // Papers, tubes, wraps and hemp wraps → 003261, even when Tobacco Type is ryo.
        if ($type !== 'cigarettes' && TobaccoItem::isPaperTubeWrap($item)) {
            return '003261';
        }

        return match (true) {
            in_array($type, ['cigarettes', 'cigarette', 'cig'], true) => '003231',
            in_array($type, ['ryo'], true) => '003221',
            in_array($type, ['pipe'], true) => '003241',
            in_array($type, ['cigarillo'], true) => '003251',
            in_array($type, ['little_cigar', 'filtered_cigar'], true) => '003252',
            in_array($type, ['vape', 'ecig'], true) => '003292',
            in_array($type, ['pc1', 'premium_cigar'], true) => '003227',
            default => $this->msaCodeFromName($name) ?? '003211',
        };
    }

    /**
     * Item on a generic tobacco / snuff category whose name says cigar or pipe
     * ("SWISHER BLK WINE CIG", "DUTCH ... CIG", "DA LEAF 2/99", "GAMBLER PIPE GOLD 6OZ").
     */
    protected function msaCodeFromName(string $name): ?string
    {
        if (preg_match('/\b(snuff|snus|chew|pouch(es)?|zyn|velo|long\s*cut|fine\s*cut|moist)\b/', $name)) {
            return null;
        }
        if (preg_match('/\b(little|filtered)\s+cigars?\b|\bfiltered\b|\bl\/c\b/', $name)) {
            return '003252';
        }
        if (preg_match('/\b(cigs?|cigars?|cigarillos?|swisher|dutch|backwoods?|woods|leaf)\b/', $name)) {
            return '003251';
        }
        if (preg_match('/\bpipe\b/', $name)) {
            return '003241';
        }

        return null;
    }

    protected function zip9(string $zip): string
    {
        $digits = preg_replace('/\D+/', '', $zip) ?: '00000';
        if (strlen($digits) < 9) {
            $digits = str_pad(substr($digits, 0, 5), 9, '0', STR_PAD_RIGHT);
        }

        return $this->pad(substr($digits, 0, 9), 9, '0', STR_PAD_RIGHT);
    }

    /**
     * Concatenate exact-width ASCII fields so every column starts on the same
     * character for every record of that type (Nashville BID desc @ 31, NACS @ 144, …).
     *
     * @param  list<array{0:string,1:int,2?:string,3?:int}>  $parts
     */
    protected function fields(array $parts, int $len): string
    {
        $out = '';
        foreach ($parts as $part) {
            $out .= $this->pad(
                (string) ($part[0] ?? ''),
                (int) $part[1],
                (string) ($part[2] ?? ' '),
                (int) ($part[3] ?? STR_PAD_RIGHT)
            );
        }

        return $this->fixed($out, $len);
    }

    protected function upperAscii(string $value): string
    {
        return strtoupper($this->ascii($value));
    }

    /** Single-byte printable ASCII only — 1 char = 1 column. */
    protected function ascii(string $value): string
    {
        $value = str_replace(["\r", "\n", "\t"], ' ', $value);

        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted === false) {
            $converted = @iconv('UTF-8', 'ASCII//IGNORE', $value);
        }
        if (! is_string($converted)) {
            $converted = $value;
        }

        return preg_replace('/[^\x20-\x7E]/', ' ', $converted) ?? '';
    }

    protected function pad(string $value, int $len, string $pad = ' ', int $style = STR_PAD_RIGHT): string
    {
        if ($len <= 0) {
            return '';
        }

        $padChar = $pad === '' ? ' ' : substr($pad, 0, 1);
        $value = $this->ascii($value);
        if (strlen($value) > $len) {
            $value = substr($value, 0, $len);
        }

        return str_pad($value, $len, $padChar, $style);
    }

    protected function num(int $value, int $len): string
    {
        $value = max(0, $value);
        $s = (string) $value;
        if (strlen($s) > $len) {
            $s = substr($s, -$len);
        }

        return str_pad($s, $len, '0', STR_PAD_LEFT);
    }

    protected function numDigits(string $digits, int $len): string
    {
        $digits = preg_replace('/\D+/', '', $digits) ?: '0';
        if (strlen($digits) > $len) {
            $digits = substr($digits, -$len);
        }

        return str_pad($digits, $len, '0', STR_PAD_LEFT);
    }

    protected function fixed(string $value, int $len): string
    {
        if (strlen($value) > $len) {
            return substr($value, 0, $len);
        }

        return str_pad($value, $len, ' ', STR_PAD_RIGHT);
    }
}
