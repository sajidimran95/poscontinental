<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: turn on items.msa_reporting for tobacco-like items so they appear
 * on the MSA report. Does not add/drop columns or touch other tables.
 *
 * Matches the same tobacco signals as the original reporting-flags backfill:
 * tobacco_* fields, or category/subcategory name needles.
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
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'msa_reporting')) {
            return;
        }

        $ids = $this->tobaccoItemIdsStillOff();
        if ($ids === []) {
            return;
        }

        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('items')->whereIn('id', $chunk)->update([
                'msa_reporting' => true,
            ]);
        }
    }

    public function down(): void
    {
        // Intentionally empty: do not turn MSA off again (would wipe manual flags too).
    }

    /**
     * @return list<int>
     */
    private function tobaccoItemIdsStillOff(): array
    {
        $q = DB::table('items')
            ->leftJoin('categories', 'categories.id', '=', 'items.category_id')
            ->leftJoin('subcategories', 'subcategories.id', '=', 'items.subcategory_id')
            ->where(function ($w) {
                $w->where('items.msa_reporting', false)->orWhereNull('items.msa_reporting');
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
            });

        return array_values(array_unique(array_map('intval', $q->pluck('items.id')->all())));
    }
};
