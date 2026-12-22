<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: turn on items.state_reporting for tobacco items that belong on the
 * Michigan State cigarette or OTP return. Vape / e-cig items stay off, because
 * the State return excludes those kinds. Does not change item active status.
 */
return new class extends Migration
{
    /** @var list<string> */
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

    public function up(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'state_reporting')) {
            return;
        }

        $ids = $this->stateReportItemIdsStillOff();
        if ($ids === []) {
            return;
        }

        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('items')->whereIn('id', $chunk)->update([
                'state_reporting' => true,
            ]);
        }
    }

    public function down(): void
    {
        // Intentionally empty: do not turn State off again (would wipe manual flags too).
    }

    /**
     * @return list<int>
     */
    private function stateReportItemIdsStillOff(): array
    {
        $rows = DB::table('items')
            ->leftJoin('categories', 'categories.id', '=', 'items.category_id')
            ->leftJoin('subcategories', 'subcategories.id', '=', 'items.subcategory_id')
            ->where(function ($w) {
                $w->where('items.state_reporting', false)->orWhereNull('items.state_reporting');
            })
            ->where(function ($w) {
                $w->where(function ($x) {
                    $x->whereNotNull('items.tobacco_product_type')
                        ->where('items.tobacco_product_type', '!=', '');
                })
                    ->orWhere(function ($x) {
                        $x->whereNotNull('items.tobacco_brand_code')
                            ->where('items.tobacco_brand_code', '!=', '');
                    })
                    ->orWhere('items.tobacco_stick_count', '>', 0)
                    ->orWhere('items.tobacco_total_oz', '>', 0);

                foreach (self::NAME_NEEDLES as $needle) {
                    $like = '%'.$needle.'%';
                    $w->orWhereRaw('LOWER(categories.name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(subcategories.name) LIKE ?', [$like]);
                }
            })
            ->get([
                'items.id',
                'items.tobacco_product_type',
                'categories.name as category_name',
                'subcategories.name as subcategory_name',
            ]);

        $ids = [];
        foreach ($rows as $row) {
            if ($this->belongsOnStateReturn($row)) {
                $ids[] = (int) $row->id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function belongsOnStateReturn(object $row): bool
    {
        $kind = $this->kind($row);

        return ! in_array($kind, ['vape', 'ecig'], true);
    }

    private function kind(object $row): string
    {
        $type = strtolower(trim((string) ($row->tobacco_product_type ?? '')));
        if ($type !== '') {
            if (in_array($type, ['cigarettes', 'cigarette', 'cig'], true)) {
                return 'cigarettes';
            }

            return $type;
        }

        $haystack = strtolower(trim(
            (string) ($row->category_name ?? '').' '.(string) ($row->subcategory_name ?? '')
        ));

        if ($haystack === '') {
            return 'otp';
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

        return 'otp';
    }
};
