<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: little and filtered cigars get the tobacco type the MSA file
 * already maps to 003252, and the Seneca / Cuban Rounds items leave the
 * Pipe Tobacco and Moist Snuff subcategories.
 *
 * Premium cigars are not stamped pc1. The Michigan state file writes a
 * stick count for pc1, and these items have no stick count stored.
 * MSA premium code 003227 comes from the item name.
 *
 * Does not change msa_reporting or state_reporting.
 * Does not rename 120345. Cigarette cartons are always 200 sticks in the file builder.
 */
return new class extends Migration
{
    private const TOBACCO = 35;

    private const CIGARS = 107;

    private const PIPE_TOBACCO = 104;

    private const MOIST_SNUFF = 100;

    /** @var list<string> */
    private const LITTLE_CIGARS = [
        '00944',
        '00946',
        '208601',
        '208613',
        '208625',
        '208637',
        '208654',
        '2125A',
        '2201',
        '2202',
        '2203',
        '2203A',
        '2205A',
        '2205B',
        '2206',
        '2206B',
        '2206C',
        '2208A',
        '2562A',
    ];

    /** @var list<string> */
    private const FILTERED_CIGARS = [
        '2208C',
        '2294A',
        '2294B',
        '2294C',
        '2443',
        '2447',
        '2449',
        '2450',
        '2733',
        '2734',
        '2735',
        '2737',
        '2764',
        '2764A',
        '2764B',
        '2764C',
        '2764D',
        '2764E',
    ];

    /** @var list<string> */
    private const PIPE_TO_CIGARS = [
        '00946',
        '208637',
        '208654',
    ];

    /** @var list<string> */
    private const SNUFF_TO_CIGARS = [
        '2574',
        '2574A',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'tobacco_product_type')) {
            return;
        }

        $this->setType(self::LITTLE_CIGARS, 'little_cigar');
        $this->setType(self::FILTERED_CIGARS, 'filtered_cigar');

        DB::table('items')
            ->whereIn('item_code', self::PIPE_TO_CIGARS)
            ->where('category_id', self::TOBACCO)
            ->where('subcategory_id', self::PIPE_TOBACCO)
            ->update([
                'subcategory_id' => self::CIGARS,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::SNUFF_TO_CIGARS)
            ->where('category_id', self::TOBACCO)
            ->where('subcategory_id', self::MOIST_SNUFF)
            ->update([
                'subcategory_id' => self::CIGARS,
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'tobacco_product_type')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::LITTLE_CIGARS)
            ->where('tobacco_product_type', 'little_cigar')
            ->update([
                'tobacco_product_type' => null,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::FILTERED_CIGARS)
            ->where('tobacco_product_type', 'filtered_cigar')
            ->update([
                'tobacco_product_type' => null,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::PIPE_TO_CIGARS)
            ->where('category_id', self::TOBACCO)
            ->where('subcategory_id', self::CIGARS)
            ->update([
                'subcategory_id' => self::PIPE_TOBACCO,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::SNUFF_TO_CIGARS)
            ->where('category_id', self::TOBACCO)
            ->where('subcategory_id', self::CIGARS)
            ->update([
                'subcategory_id' => self::MOIST_SNUFF,
            ]);
    }

    /** @param  list<string>  $codes */
    private function setType(array $codes, string $type): void
    {
        DB::table('items')
            ->whereIn('item_code', $codes)
            ->where(function ($query) {
                $query->whereNull('tobacco_product_type')
                    ->orWhere('tobacco_product_type', '');
            })
            ->update([
                'tobacco_product_type' => $type,
            ]);
    }
};
