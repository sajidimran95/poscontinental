<?php

namespace App\Support;

use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tobacco detection for MSA / Michigan returns.
 * Most imported items have empty tobacco_* fields; category/subcategory is the source of truth.
 */
class TobaccoItem
{
    /**
     * @var list<string>
     */
    private const NAME_NEEDLES = [
        'tobacco',
        'cigaret',
        'cigar',
        'snuff',
        'pipe',
        'nic pou',
        'nicotine',
        'vape',
        'disposable',
        'e-cig',
        'electronic',
        'ryo',
        'tube',
    ];

    public static function isTobacco(?Item $item): bool
    {
        if (! $item) {
            return false;
        }

        if (self::hasExplicitTobaccoFields($item)) {
            return true;
        }

        return self::inferredKind($item) !== null;
    }

    /**
     * Walk-in sales block: strict check, separate from isTobacco() (which the MSA /
     * state reports use and is deliberately loose).
     *
     * Returns why the item is restricted, or null when it may be sold to WALKIN.
     * Only real tobacco/nicotine signals count:
     *  - item flagged for MSA or state tobacco reporting
     *  - an explicit tobacco product type on the item
     *  - a category / subcategory whose NAME is a tobacco word (whole words only)
     * Generic words such as "Electronics", "Disposable", "Tube", "Pipe" and smoking
     * accessories (lighters, papers, ashtrays, grinders…) no longer trigger the block.
     */
    public static function walkInRestrictionReason(?Item $item): ?string
    {
        if (! $item) {
            return null;
        }

        if ($item->msa_reporting) {
            return 'item is flagged for MSA reporting';
        }
        if ($item->state_reporting) {
            return 'item is flagged for state tobacco reporting';
        }

        $type = strtolower(trim((string) ($item->tobacco_product_type ?? '')));
        if ($type !== '' && in_array($type, self::WALK_IN_TOBACCO_TYPES, true)) {
            return 'tobacco type "'.$item->tobacco_product_type.'"';
        }

        foreach (['category' => $item->category?->name, 'subcategory' => $item->subcategory?->name] as $label => $name) {
            $name = strtolower(trim((string) $name));
            if ($name === '') {
                continue;
            }
            if (preg_match(self::WALK_IN_ACCESSORY_PATTERN, $name)) {
                continue;
            }
            if (preg_match(self::WALK_IN_TOBACCO_PATTERN, $name)) {
                return $label.' "'.($label === 'category' ? $item->category->name : $item->subcategory->name).'"';
            }
        }

        return null;
    }

    public static function isWalkInRestricted(?Item $item): bool
    {
        return self::walkInRestrictionReason($item) !== null;
    }

    /** @var list<string> */
    private const WALK_IN_TOBACCO_TYPES = [
        'cigarettes', 'cigarette', 'cig', 'otp', 'ryo', 'pc1', 'premium_cigar',
        'little_cigar', 'filtered_cigar',
        'cigar', 'cigars', 'cigarillo', 'pipe', 'snuff', 'chew', 'smokeless',
        'vape', 'ecig', 'e-cig', 'nicotine',
    ];

    private const WALK_IN_TOBACCO_PATTERN = '/\b(tobacco|cigarettes?|cigars?|cigarillos?|snuff|snus|smokeless|nicotine|nic[\s-]?pouch(es)?|vapes?|vaping|e-?cigs?|e-?cigarettes?|hookah|shisha|roll[\s-]your[\s-]own|ryo)\b/';

    private const WALK_IN_ACCESSORY_PATTERN = '/\b(lighters?|papers?|ashtrays?|grinders?|cleaners?|accessor(y|ies)|holders?|filters?|tips)\b/';

    /**
     * Papers, tubes, wraps, cones and hemp wraps/papers (MSA category 003261).
     * Category PAPER & TUBE / TUBE decides first, even when Tobacco Type says ryo.
     * Otherwise the item name decides, but never for cigarettes or premium cigars.
     */
    public static function isPaperTubeWrap(?Item $item): bool
    {
        if (! $item) {
            return false;
        }

        $cat = strtolower(trim(
            (string) ($item->category?->name ?? '').' '.(string) ($item->subcategory?->name ?? '')
        ));
        if ($cat !== '' && preg_match('/\b(papers?|tubes?|wraps?|cones?)\b/', $cat)) {
            return true;
        }
        if (str_contains($cat, 'cigaret')) {
            return false;
        }

        $name = strtolower(trim((string) ($item->description ?? '')));
        if ($name === '' || preg_match('/\b(toro|robusto|churchill|corona|torpedo|gordo|gordito|belicoso|rothschild|premium cig)/', $name)) {
            return false;
        }

        return (bool) preg_match('/\b(papers?|tubes?|wraps?|cones?|hemp)\b/', $name);
    }

    public static function reportsMsa(?Item $item): bool
    {
        return (bool) ($item?->msa_reporting);
    }

    public static function reportsState(?Item $item): bool
    {
        return (bool) ($item?->state_reporting);
    }

    public static function isReportable(?Item $item, string $report = 'state'): bool
    {
        return $report === 'msa'
            ? self::reportsMsa($item)
            : self::reportsState($item);
    }

    public static function matchesProduct(?Item $item, string $product, string $report = 'state'): bool
    {
        if (! self::isReportable($item, $report)) {
            return false;
        }

        $kind = self::kind($item);

        if ($product === 'cigarettes') {
            return $kind === 'cigarettes';
        }

        return ! in_array($kind, ['cigarettes', 'vape', 'ecig'], true);
    }

    public static function kind(?Item $item): string
    {
        if (! $item) {
            return 'otp';
        }

        $type = strtolower(trim((string) ($item->tobacco_product_type ?? '')));
        if ($type !== '') {
            if (in_array($type, ['cigarettes', 'cigarette', 'cig'], true)) {
                return 'cigarettes';
            }

            return $type;
        }

        $inferred = self::inferredKind($item);
        if ($inferred === null) {
            return 'otp';
        }

        if (in_array($inferred, ['cigarillo', 'pipe', 'otp'], true)) {
            return self::kindFromDescription($item) ?? $inferred;
        }

        return $inferred;
    }

    /**
     * Item form tobacco type inferred from category and, for cigars, the item name.
     */
    public static function suggestedFormType(?Item $item): ?string
    {
        if (! self::isTobacco($item)) {
            return null;
        }

        return match (self::kind($item)) {
            'cigarettes', 'cigarette', 'cig' => 'cigarettes',
            'ryo' => 'ryo',
            'pc1', 'premium_cigar' => 'pc1',
            'cigarillo' => 'cigarillo',
            'little_cigar' => 'little_cigar',
            'filtered_cigar' => 'filtered_cigar',
            default => 'otp',
        };
    }

    public static function constrainCigarettesQuery(Builder $query, string $report = 'state'): void
    {
        self::constrainItemQuery($query, $report);
        $query->where(function (Builder $q) {
            $q->whereIn('tobacco_product_type', ['cigarettes', 'cigarette', 'cig'])
                ->orWhereHas('category', function (Builder $c) {
                    $c->whereRaw("LOWER(name) LIKE '%cigaret%'")
                        ->whereRaw("LOWER(name) NOT LIKE '%electronic%'");
                })
                ->orWhereHas('subcategory', function (Builder $s) {
                    $s->whereRaw("LOWER(name) LIKE '%cigaret%'")
                        ->whereRaw("LOWER(name) NOT LIKE '%electronic%'");
                });
        });
    }

    public static function constrainItemQuery(Builder $query, string $report = 'state'): void
    {
        $query->where($report === 'msa' ? 'msa_reporting' : 'state_reporting', true);
    }

    private static function hasExplicitTobaccoFields(Item $item): bool
    {
        $type = strtolower(trim((string) ($item->tobacco_product_type ?? '')));
        if ($type !== '') {
            return true;
        }

        return filled($item->tobacco_brand_code)
            || (int) ($item->tobacco_stick_count ?? 0) > 0
            || (float) ($item->tobacco_total_oz ?? 0) > 0;
    }

    private static function inferredKind(Item $item): ?string
    {
        $haystack = strtolower(trim(
            (string) ($item->category?->name ?? '').' '.(string) ($item->subcategory?->name ?? '')
        ));

        if ($haystack === '') {
            return null;
        }

        if (
            str_contains($haystack, 'electronic')
            || str_contains($haystack, 'vape')
            || str_contains($haystack, 'disposable')
            || str_contains($haystack, 'e-cig')
        ) {
            return 'vape';
        }

        if (str_contains($haystack, 'cigaret')) {
            return 'cigarettes';
        }

        if (str_contains($haystack, 'cigar')) {
            return 'cigarillo';
        }

        if (str_contains($haystack, 'pipe')) {
            return 'pipe';
        }

        if (str_contains($haystack, 'ryo') || str_contains($haystack, 'tube')) {
            return 'ryo';
        }

        if (
            str_contains($haystack, 'tobacco')
            || str_contains($haystack, 'snuff')
            || str_contains($haystack, 'nic pou')
            || str_contains($haystack, 'nicotine')
        ) {
            return 'otp';
        }

        return null;
    }

    /**
     * Cigar subcategory currently means cigarillo. The item name separates
     * little/filtered cigars and premium cigars so the MSA category can follow.
     */
    private static function kindFromDescription(Item $item): ?string
    {
        $name = strtolower(trim((string) ($item->description ?? '').' '.(string) ($item->item_code ?? '')));
        if ($name === '') {
            return null;
        }

        if (preg_match('/\b(tube|paper|wrap|ocb)\b/', $name) && ! preg_match('/\b(toro|robusto|churchill|corona|torpedo|gordo|gordito|belicoso|rothschild|premium cig)/', $name)) {
            return null;
        }

        if (preg_match('/\blittle\s*(?:&|and)\s*wild\b/', $name)) {
            return null;
        }

        if (preg_match('/\b(filtered cigars?|filtered cig|filter cigars?|filter cig|filter ed cig|little cigars?|little cig|swisher little|ohm filter|blackstone filter|prime time little|show filtered)\b/', $name)) {
            return preg_match('/\b(filtered|filter)\b/', $name) ? 'filtered_cigar' : 'little_cigar';
        }

        if (preg_match('/\bdutch master\b/', $name)) {
            return null;
        }

        if (preg_match('/\b(toro|robusto|churchill|corona|torpedo|gordo|gordito|belicoso|rothschild|premium cigars?|premium cig)\b/', $name)) {
            return 'pc1';
        }

        return null;
    }

    /**
     * Tobacco item IDs for a company (cached per request).
     * Uses joins instead of orWhereHas so MSA page counts stay fast.
     *
     * @return list<int>
     */
    public static function itemIds(int $companyId, string $mode = 'all', string $report = 'msa'): array
    {
        $key = $companyId.'|'.$mode.'|'.$report;
        static $memo = [];
        if (isset($memo[$key])) {
            return $memo[$key];
        }

        $flag = $report === 'state' ? 'state_reporting' : 'msa_reporting';

        $q = DB::table('items')
            ->leftJoin('categories', 'categories.id', '=', 'items.category_id')
            ->leftJoin('subcategories', 'subcategories.id', '=', 'items.subcategory_id')
            ->where('items.company_id', $companyId)
            ->where('items.'.$flag, true);

        if ($mode === 'cigarettes') {
            $q->where(function ($w) {
                $w->whereIn('items.tobacco_product_type', ['cigarettes', 'cigarette', 'cig'])
                    ->orWhere(function ($x) {
                        $x->whereRaw("LOWER(categories.name) LIKE '%cigaret%'")
                            ->whereRaw("LOWER(categories.name) NOT LIKE '%electronic%'");
                    })
                    ->orWhere(function ($x) {
                        $x->whereRaw("LOWER(subcategories.name) LIKE '%cigaret%'")
                            ->whereRaw("LOWER(subcategories.name) NOT LIKE '%electronic%'");
                    });
            });
        }

        $ids = array_values(array_unique(array_map('intval', $q->pluck('items.id')->all())));
        $memo[$key] = $ids;

        return $ids;
    }
}
