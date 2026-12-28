<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: put the misfiled vape items on the same category path as the
 * other electronic cigarettes, so the MSA file uses 003292.
 *
 * JUUL and Mr Vapor already sit in the right category. Tobacco type OTP was
 * overriding that category and sending them out as 003211. Clearing the type
 * lets the category decide, the same way the other JUUL and Mr Vapor items work.
 *
 * Does not change msa_reporting or state_reporting.
 */
return new class extends Migration
{
    private const PAPER_TUBE = 36;

    private const ELECTRONIC_CIGARETTE = 118;

    private const TUBE = 114;

    private const TOBACCO = 35;

    private const CIGARS = 107;

    /** @var list<string> */
    private const CLEAR_OTP_TYPE = [
        '232382',
        '232456',
        '236178',
        '2882G',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('items')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::CLEAR_OTP_TYPE)
            ->where('tobacco_product_type', 'otp')
            ->update([
                'tobacco_product_type' => null,
            ]);

        DB::table('items')
            ->whereIn('item_code', ['2478', '2478B'])
            ->update([
                'category_id' => self::PAPER_TUBE,
                'subcategory_id' => self::ELECTRONIC_CIGARETTE,
            ]);

        DB::table('items')
            ->where('item_code', '2558D')
            ->update([
                'category_id' => self::PAPER_TUBE,
                'subcategory_id' => self::ELECTRONIC_CIGARETTE,
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('items')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::CLEAR_OTP_TYPE)
            ->update([
                'tobacco_product_type' => 'otp',
            ]);

        DB::table('items')
            ->whereIn('item_code', ['2478', '2478B'])
            ->update([
                'category_id' => self::TOBACCO,
                'subcategory_id' => self::CIGARS,
            ]);

        DB::table('items')
            ->where('item_code', '2558D')
            ->update([
                'category_id' => self::PAPER_TUBE,
                'subcategory_id' => self::TUBE,
            ]);
    }
};
