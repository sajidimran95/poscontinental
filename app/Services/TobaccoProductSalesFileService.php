<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Item;
use App\Support\MsaLegacy;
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

    /** Set true to mark the file as a Test file for MSA (HID column 16 = T). */
    public bool $testFile = false;

    public function build(Company $company, string $periodStart, string $periodEnd, Collection $invoices, string $product = 'all'): string
    {
        $product = $this->normalizeProduct($product);
        [$periodStart, $periodEnd] = $this->msaPeriod($periodStart, $periodEnd);
        $periodYmd = $this->ymd($periodEnd) ?: now()->format('Ymd');
        $fileYmd = now()->format('Ymd');
        $license = $this->licenseDigits($company, $product);
        // Lines are read from the sales order, so an order with two invoices must count once.
        $invoices = $invoices
            ->reject(fn (Invoice $invoice) => $invoice->isVoid())
            ->unique(fn (Invoice $invoice) => $invoice->salesOrder?->id ?? spl_object_id($invoice))
            ->values();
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
        $sidCount = 0;
        $usedSid = [];

        $totalDollars = 0.0;
        $totalQty = 0.0;
        $totalReturns = 0.0;

        foreach ($this->sidOrder($customers) as $bucket) {
            $sidCount++;
            [$custNo, $shipNo] = $this->uniqueSidKeys($bucket['customer'], $sidCount, $usedSid);
            $sidLine = $this->sid($custNo, $shipNo, '', $bucket['customer'], $company);
            $customerPurLines = [];

            // As the old approved files: one PUR per store + SKU + invoice. A return is its own
            // line with negative quantity / dollars, and the returned qty again in measure 004.
            $grouped = [];
            foreach ($bucket['lines'] as $sale) {
                $code14 = $this->skuCode14($sale['item']);
                $sign = $sale['qty'] < 0 ? '-' : '+';
                $key = $code14.'|'.$sale['date'].'|'.$sale['invoice'].'|'.$sign;
                if (! isset($grouped[$key])) {
                    $grouped[$key] = ['code' => $code14, 'date' => $sale['date'], 'invoice' => $sale['invoice'], 'qty' => 0.0, 'amount' => 0.0];
                }
                $grouped[$key]['qty'] += (float) $sale['qty'];
                $grouped[$key]['amount'] += (float) $sale['amount'];
            }
            uasort($grouped, fn ($x, $y) => [$x['invoice'], $x['code']] <=> [$y['invoice'], $y['code']]);

            foreach ($grouped as $sale) {
                $qty = round($sale['qty'], 2);
                if (abs($qty) < 0.005) {
                    continue;
                }
                $amount = round($sale['amount'], 2);
                $returnQty = $qty < 0 ? $qty : 0.0;
                $customerPurLines[] = $this->pur($custNo, $shipNo, $sale['invoice'], $sale['code'], $sale['date'], $qty, $amount, $returnQty);
                $usedCodes[$sale['code']] = true;
                $purCount++;
                $totalQty += $qty;
                $totalDollars += $amount;
                $totalReturns += $returnQty;
            }

            if ($customerPurLines === []) {
                $sidCount--;
                continue;
            }
            $sidPurLines[] = $sidLine;
            array_push($sidPurLines, ...$customerPurLines);
        }

        // BID: one record per SKU on a PUR (S2013, F2007) ...
        ksort($usedCodes, SORT_STRING);
        $bidCount = 0;
        $totalOnHand = 0.0;
        foreach (array_keys($usedCodes) as $code14) {
            $code14 = (string) $code14;
            $meta = $bidMap[$code14] ?? null;
            if (! $meta) {
                continue;
            }
            $lines[] = $this->bid($this->itemCode14($meta['item']), $meta['item'], $companyState, $meta['onHand'], $code14);
            $totalOnHand += max(0.0, round((float) $meta['onHand'], 2));
            $bidCount++;
        }

        // ... plus, as the old approved files did, every active MSA item even with no sale
        // this week (stock shown, 0 when none), so MSA keeps every brand on file.
        $others = [];
        foreach ($this->msaItemsWithStock($company, $product) as $item) {
            if ($item->is_inactive) {
                continue;
            }
            $sku = $this->skuCode14($item);
            if (isset($usedCodes[$sku])) {
                continue;
            }
            if (! isset($others[$sku])) {
                $others[$sku] = ['item' => $item, 'onHand' => 0];
            }
            $others[$sku]['onHand'] += max(0.0, $this->onHandAtWeekEnd($item));
        }
        ksort($others, SORT_STRING);
        foreach ($others as $sku => $meta) {
            $lines[] = $this->bid($this->itemCode14($meta['item']), $meta['item'], $companyState, $meta['onHand'], (string) $sku);
            $totalOnHand += max(0.0, round((float) $meta['onHand'], 2));
            $bidCount++;
        }

        array_push($lines, ...$sidPurLines);

        $lines[] = $this->tot($license, $periodYmd, $bidCount, $sidCount, $purCount, $totalQty, $totalDollars, $totalReturns, $totalOnHand);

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
                    'invoice' => $this->invoiceNo($invoice),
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
    protected function onHandAtWeekEnd(Item $item): float
    {
        $current = (float) ($item->quantity_in_stock ?? 0);
        if (! $this->weekEnd || $this->weekEnd->isToday() || $this->weekEnd->isFuture()) {
            return max(0.0, round($current, 2));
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

        // Real number (1.5 cartons stays 1.5), as the MSA spec asks for inventory.
        return max(0.0, round($current - $after, 2));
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
        $legacyOwner = [];
        $rows = DB::table('items')->where('company_id', $companyId)->orderBy('id')->get(['id', 'item_code', 'description']);
        foreach ($rows as $row) {
            $key = $this->skuKey((string) $row->item_code);
            if ($key === null) {
                continue;
            }
            if (! isset($claims[$key])) {
                $claims[$key] = (int) $row->id;
            }
            // Two items on one SKU: the one that is the old approved product for that SKU keeps it
            // (MSA / manufacturers already have it mapped), not simply the oldest item.
            $legacy = MsaLegacy::item(str_pad($key, 14, '0', STR_PAD_LEFT));
            if ($legacy && ! isset($legacyOwner[$key]) && MsaLegacy::sameProduct($legacy['desc'], (string) $row->description)) {
                $legacyOwner[$key] = (int) $row->id;
            }
        }
        foreach ($legacyOwner as $key => $id) {
            $claims[$key] = $id;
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

    protected function uniqueSidKeys(?Customer $customer, int $fallbackSeq, array &$used): array
    {
        // Same store number the old (approved) software sent — MSA / Altria / ITG mapped the stores on it.
        $legacy = MsaLegacy::customer($customer);
        if ($legacy) {
            $custNo = $legacy[0];
        } else {
            $digits = preg_replace('/\D+/', '', (string) ($customer?->customer_id ?? '')) ?: '';
            $custNo = $digits !== '' ? ltrim($digits, '0') ?: '0' : '';
            // A new store must never take an old store's number.
            if ($custNo === '' || MsaLegacy::isLegacyNumber($custNo) || strlen($custNo) > 8) {
                $custNo = (string) (90000 + (int) ($customer?->id ?: $fallbackSeq));
            }
        }

        $base = $custNo;
        $n = 1;
        while (isset($used[$custNo])) {
            $custNo = substr($base, 0, 6).str_pad((string) $n++, 2, '0', STR_PAD_LEFT);
        }
        $used[$custNo] = true;

        return [$custNo, '01', ''];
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

    protected function hid(Company $company, string $license, string $periodYmd, string $fileYmd): string
    {
        $loc = $this->companyLocation($company);
        $contact = trim(preg_replace('/\s+/', ' ', $this->ascii((string) ($company->contact_name ?: ''))) ?? '');
        $parts = $contact !== '' ? explode(' ', $contact, 2) : ['Office', ''];
        $phone = $this->phone10($loc['phone']);
        $fax = $this->phone10($loc['fax']);

        return $this->fields([
            ['HID', 3],
            [$license, 8, '0', STR_PAD_LEFT],
            ['CIGS', 4],
            [$this->isTestFile() ? 'T' : ' ', 1], // MSA: T = test file, blank = live
            ['W', 1],
            [$periodYmd, 8],
            [$this->ascii($loc['name']), self::NAME_LEN],
            [$this->ascii($loc['address']), self::ADDR_LEN],
            [$this->ascii($loc['city']), 25],
            [$this->upperAscii($loc['state']), 2],
            [$this->zipSp($loc['zip']), 9],
            ['USA', 3],
            [$parts[0], 20],
            [$parts[1] ?? '', 25],
            [$phone, 10],
            ['', 5],
            [$fax, 10],
            [strtolower($this->ascii($loc['email'])), 60],
            ['0002', 4],
            [self::HID_FORMAT_ID, 8],
            [$fileYmd, 8],
            ['0', 1],
        ], self::HID_LEN);
    }

    protected function bid(string $code14, Item $item, string $companyState, float $onHand = 0, ?string $sku14 = null): string
    {
        $sku14 = $sku14 ?? $code14;
        $legacy = MsaLegacy::item(str_pad($sku14, 14, '0', STR_PAD_LEFT));
        if ($legacy && ! MsaLegacy::sameProduct($legacy['desc'], (string) $item->description)) {
            $legacy = null; // item code was reused for a different product
        }

        $rawDesc = trim(preg_replace('/\s+/', ' ', $this->upperAscii((string) ($item->description ?: $item->item_code))) ?? '');
        $desc = $rawDesc !== '' ? $rawDesc : 'PRODUCT '.$item->item_code;
        $promo = $this->promoDetails($item);
        $promoDesc = $promo['flag'] ? $promo['description'] : '';

        // Items per selling unit, in this order:
        // 1) Stick Count typed on the item, 2) Base Count (the old system's stick count, migrated),
        // 3) what the old approved file sent, 4) worked out from the name.
        $stickCount = (int) round((float) ($item->tobacco_stick_count ?: 0));
        $baseCount = (int) round((float) ($item->manu_base_count ?: 0));
        $customUnit = $stickCount > 0 ? $stickCount : $baseCount;
        if ($stickCount > 0) {
            $unitSize = $stickCount;
        } elseif ($baseCount > 0) {
            $unitSize = $baseCount;
        } elseif ($legacy) {
            $unitSize = (int) $legacy['unit'];
        } else {
            $unitSize = $this->itemsPerSellingUnit($item);
        }

        if ($legacy) {
            // Exactly what MSA / the manufacturers already have on file for this SKU.
            $upc = $legacy['upc'];
            $cat = $this->specCategory($legacy['cat'], $item);
            $nacs = $cat === trim($legacy['cat']) || ($cat === '003293' && trim($legacy['cat']) === '3293')
                ? $legacy['nacs']
                : (self::NACS4[$cat] ?? '');
            $uom = $legacy['uom'];
            $mfg = $legacy['mfg'];
            $alt = $legacy['alt'];
        } else {
            $cat = $this->legacyStyleCategory($item);
            $nacs = self::NACS4[trim($cat)] ?? '';
            $uom = $this->uomCode($item, trim($cat));
            $upc = $this->upcCore($code14);
            $mfg = '';
            $alt = '';
            // MSA spec: wraps/cones = consumer packs per box (25/2PK -> 25), not wraps per pack.
            if ($customUnit <= 0 && trim($cat) === '003261') {
                $packs = $this->wrapPackCount((string) $item->description);
                if ($packs !== null) {
                    $unitSize = $packs;
                }
            }
        }

        return $this->fields([
            ['BID', 3],
            [$upc, 14],
            [$sku14, 14, '0', STR_PAD_LEFT],
            [$desc, self::BID_DESC_LEN],
            [$promoDesc, self::BID_PROMO_DESC_LEN],
            [$this->num($unitSize, 6), 6],
            [$promo['flag'] ? 'Y' : 'N', 1],
            [$nacs, 6],
            [$cat, 6],
            ['', 10],
            ['000001', 6],
            [$uom, 2],
            ['', 9],
            [$mfg, 6],
            ['', 2],
            [$alt, 62],
            ['003', 3],
            [$this->dec(max(0, $onHand), 11), 11],
            ['006', 3],
            [$this->dec(0, 11), 11],
        ], self::BID_LEN);
    }

    /** NACS sub-code the old approved files sent next to each MSA category. */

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

    protected function sid(string $custNo, string $shipNo, string $extNo, ?Customer $customer, Company $company): string
    {
        $co = $this->companyLocation($company);
        $ship = $this->customerShipTo($customer);

        $name = $this->ascii((string) ($customer?->company_name ?: $customer?->contact ?: $ship['name'] ?: $co['name']));
        $addr = $this->ascii(trim((string) ($customer?->address ?: $ship['address'] ?: $customer?->owner_address ?: $co['address'])));
        $city = $this->ascii(trim((string) ($customer?->city ?: $ship['city'] ?: $customer?->owner_city ?: $co['city'])));
        $state = $this->upperAscii(substr(trim((string) ($customer?->state ?: $ship['state'] ?: $customer?->owner_state ?: $co['state'])), 0, 2));
        $zip = $this->zipSp((string) ($customer?->zip_code ?: $ship['zip'] ?: $customer?->owner_zip ?: $co['zip']));
        $phone = $this->phone10($customer?->telephone, $customer?->mobile, $customer?->telephone2, $ship['phone'], $customer?->owner_telephone);

        // Class of trade: the customer's own Category when set (Customer form), else what the old file sent.
        $legacy = MsaLegacy::customer($customer);
        $cat = trim((string) ($customer?->customer_category ?? ''));
        $cat = match (strtolower($cat)) {
            '1', 'retail' => 'Retail',
            '2', 'wholesale' => 'Wholesale',
            '3', 'other' => 'OTHER',
            '', '0' => '',
            default => $this->ascii($cat),
        };
        $type = $cat !== '' ? $cat : ($legacy[1] ?? 'Retail');

        return $this->fields([
            ['SID', 3],
            [$custNo, 8],
            [$shipNo, 16],
            [$name, self::NAME_LEN],
            ['', 8],
            [$addr, self::ADDR_LEN],
            [$city, 25],
            [$state, 2],
            [$zip, 9],
            ['USA', 3],
            [$state, 2],
            ['', 3],
            [$phone, 10],
            [$type, 20],
            ['', 7],
            ['N', 1],
            ['', 19],
            [$custNo, 8],
            ['', 40],
            [$name, self::NAME_LEN],
            [$addr, self::ADDR_LEN],
            [$city, 25],
            [$state, 2],
            [$zip, 9],
            ['USA', 3],
            ['', 5],
            [$phone, 10],
            ['', 15],
            ['Y', 1],
            ['', 53],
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

    protected function pur(
        string $custNo,
        string $shipNo,
        string $invoiceNo,
        string $productKey,
        string $saleDateYmd,
        float $qty,
        float $amount,
        float $returnQty = 0.0
    ): string {
        return $this->fields([
            ['PUR', 3],
            [$custNo, 8],
            [$shipNo, 16],
            [$productKey, 14, '0', STR_PAD_LEFT],
            ['', 3],
            [$invoiceNo, 30],
            [$saleDateYmd, 8],
            ['', 20],
            ['001', 3],
            [$this->dec($qty, 11), 11],
            ['002', 3],
            [$this->dec($amount, 11), 11],
            ['004', 3],
            [$this->dec($returnQty, 11), 11],
            ['005', 3],
            [$this->dec(0, 11), 11],
        ], self::PUR_LEN);
    }

    protected function tot(
        string $license,
        string $periodYmd,
        int $bidCount,
        int $sidCount,
        int $purCount,
        float $totalQty,
        float $totalDollars,
        float $totalReturns,
        float $totalOnHand = 0.0
    ): string {
        return $this->fields([
            ['TOT', 3],
            [$license, 8, '0', STR_PAD_LEFT],
            [$periodYmd, 8],
            [$this->num($bidCount, 9), 9],
            [$this->num($sidCount, 9), 9],
            [$this->num($purCount, 9), 9],
            ['', 40],
            ['001', 3],
            [$this->dec($totalQty, 15), 15],
            ['002', 3],
            [$this->dec($totalDollars, 15), 15],
            ['003', 3],
            [$this->dec($totalOnHand, 15), 15], // spec: sum of BID inventory
            ['004', 3],
            [$this->dec(0, 15), 15],
            ['005', 3],
            [$this->dec($totalReturns, 15), 15],
            ['006', 3],
            [$this->dec(0, 15), 15],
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
        if (preg_match('/\b(cigs?|cigars?|cigarillos?|swisher|dutch|backwoods?|woods|leaf|black\s*(&|and)\s*mild|game|white\s*owl|phillies|garcia|optimo|good\s*times)\b/', $name)) {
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

    public const NACS4 = [
        '003231' => '6133', '003251' => '119', '003252' => '119', '003227' => '119',
        '003293' => '6155', '003212' => '113', '003217' => '112', '003211' => '112', '003213' => '113', '003261' => '6126',
        '003241' => '116', '003221' => '115', '003292' => '6130', '003291' => '6125',
    ];

    /** MSA category, written the way the old approved files wrote it for this account. */

    protected function legacyStyleCategory(Item $item): string
    {
        $name = strtolower((string) $item->description);
        if (preg_match('/\b(zyn|velo|on!|rogue|nicotine\s+pouch(es)?|nic\.?\s+pouch(es)?|lucy)\b/', $name)
            && ! preg_match('/\b(cigar|cigarillo|snuff|tobacco)\b/', $name)) {
            return '003293';
        }
        $spec = $this->specCategory('', $item);
        if ($spec !== '') {
            return $spec;
        }
        if (preg_match('/\bblack\s*(&|and)\s*mild\b/', $name)) {
            return '003251'; // all Black & Mild are cigars (as the approved files sent them)
        }
        $code = $this->nacsCode($item);
        if ($code === '003263') {
            return '003291'; // lighters, as the approved files sent them
        }

        return $code;
    }

    protected function uomCode(Item $item, string $cat): string
    {
        $name = strtoupper((string) $item->description);
        if ($cat === '003231') {
            return 'CT';
        }
        if (preg_match('/\bBOX\b/', $name)) {
            return 'BX';
        }
        if (preg_match('/\b(CAN|TUB|CANISTER)\b/', $name)) {
            return 'CN';
        }
        if (preg_match('/\b(POUCH|PCH)\b/', $name) && in_array($cat, ['003221', '003241'], true)) {
            return 'PO';
        }
        if (preg_match('/\bBAG\b/', $name)) {
            return 'BG';
        }
        if (preg_match('/\d\s*PK\b|\bPACK\b/', $name)) {
            return 'PK';
        }

        return match ($cat) {
            '003293', '003211', '003217' => 'RL',
            '003213' => 'CN',
            '003212' => 'PO',
            '003241' => 'BG',
            '003221' => 'PO',
            '003261' => 'BX',
            '003292' => 'EA',
            default => 'DS',
        };
    }

    /** Old files sent the 10-digit UPC core (no number-system digit, no check digit). */

    protected function upcCore(string $code14): string
    {
        $digits = preg_replace('/\D+/', '', $code14) ?: '';
        if ($digits === '' || (strlen($digits) === 14 && $digits[0] === '2')) {
            return $digits; // no real UPC (synthetic code)
        }
        $upc12 = substr(str_pad($digits, 14, '0', STR_PAD_LEFT), -12);

        return substr($upc12, 1, 10);
    }

    /** Signed decimal as the approved files write it: 00000034.49 / -0000003.00 */

    protected function dec(float $value, int $len): string
    {
        $neg = $value < 0 && round(abs($value), 2) > 0;
        $s = number_format(abs($value), 2, '.', '');
        $w = $len - ($neg ? 1 : 0);
        $s = str_pad($s, $w, '0', STR_PAD_LEFT);
        if (strlen($s) > $w) {
            $s = substr($s, -$w);
        }

        return ($neg ? '-' : '').$s;
    }

    protected function zipSp(string $zip): string
    {
        $digits = preg_replace('/\D+/', '', $zip) ?: '';

        return substr($digits, 0, strlen($digits) >= 9 ? 9 : 5);
    }

    protected function invoiceNo($invoice): string
    {
        $no = \App\Support\DesktopDocumentNumber::display((string) ($invoice->invoice_number ?? '')); // PC10-100088 -> 100088
        $no = preg_replace('/[^A-Za-z0-9\-]/', '', $no) ?? '';

        return $no !== '' ? $no : (string) ($invoice->id ?? '');
    }

    /**
     * MSA category codes as the current MULTICAT spec (Feb 2026) lists them:
     * 003212 loose leaf chew, 003213 dry snuff, 003241 pipe, 003293 nicotine pouches (TDP).
     */
    protected function specCategory(string $cat, Item $item): string
    {
        $name = strtolower((string) $item->description);
        $cat = trim($cat);
        if ($cat === '3293') {
            return '003293';
        }
        if (preg_match('/\bsnus\b/', $name)) {
            return '003217';
        }
        if (preg_match('/\b(hookah|shisha|starbuzz|al\s*fakher|fumari)\b/', $name) && ! preg_match('/\b(e-?cig|vape|disposable|puffs?)\b/', $name)) {
            return '003241';
        }
        if ($cat === '003211' && preg_match('/\b(cigs?|cigars?|cigarillos?|show\s+bk)\b/', $name)) {
            return '003251';
        }
        if (preg_match('/\bpipe\b/', $name) && ! preg_match('/\b(cigar|cigarillo)s?\b/', $name)) {
            return '003241';
        }
        if (preg_match('/\b(beech\s*nut|red\s*man|days\s+work|chewing|levi\s+garrett|big\s+red|stoker.?s\s+chew|chew)\b/', $name)) {
            return '003212';
        }
        if (preg_match('/\b(garrett|bruton|c\.c\.|dry\s+snuff|scotch\s+snuff|sweet\s+snuff|railroad\s+mills)\b/', $name)) {
            return '003213';
        }

        return $cat;
    }

    /** Packs per box for a wrap / cone item, read from its name; null when not a wrap/cone or unclear. */
    protected function wrapPackCount(string $name): ?int
    {
        $n = strtoupper($name);
        if (! preg_match('/\b(WRAPS?|CONES?|PACKWRAP)\b/', $n)) {
            return null;
        }
        // drop prices: 2/.99, 4/$2.99, 2/$1.89, 4/99, $2.99, .99
        $n = preg_replace('/\b\d+\s*\/\s*\$?\d*\.\d+|\b\d+\s*\/\s*\$\d+|\b\d+\s*\/\s*99\b|\$\s*\d*\.?\d+|\(\d+\/\$?[\d.]+\)/', ' ', $n) ?? $n;
        // drop paper sizes like 1 1/4, 1 1/2
        $n = preg_replace('/\b1\s+1\/[24]\b/', ' ', $n) ?? $n;
        if (preg_match('/\b(\d{1,3})\s*\/\s*(\d{1,3})\s*\/\s*(\d{1,3})\s*(PK|P|CT)?\b/', $n, $m)) {
            return max(1, (int) $m[2]); // 50/25/2PK -> 25 packs per box
        }
        if (preg_match('/\b(\d{1,3})\s*\/\s*(\d{1,3})\s*(PK|P|CT|PACK)?\b/', $n, $m)) {
            return max(1, (int) $m[1]); // 25/2PK -> 25, 32/6PK -> 32
        }
        if (preg_match('/\b(\d{1,3})\s*(CT|PK)\b/', $n, $m) && (int) $m[1] >= 5) {
            return (int) $m[1]; // 25CT, 15CT
        }

        return null;
    }
    /** Test file when set in code, or when the download link has ?test=1. */
    protected function isTestFile(): bool
    {
        if ($this->testFile) {
            return true;
        }
        try {
            return function_exists('request') && request()->boolean('test');
        } catch (\Throwable) {
            return false;
        }
    }
}
