<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: turn off items.msa_reporting for items that are not MSA tobacco
 * products. Candy, drinks, a lighter, vape chargers, and vape batteries.
 * Does not change state_reporting or item active status.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const ITEM_CODES = [
        '0800A',
        '10248cl',
        '10248G',
        '1087H',
        '140614',
        '140643',
        '201013',
        '201067',
        '201071',
        '201251',
        '201304',
        '201316',
        '2694G',
        '2886',
        '2953',
        '2953B',
        '2953C',
        '2953D',
        '2953E',
        '2953G',
        '2953H',
        '2953J',
        '2953K',
        '2953M',
        '2953P',
        '2964A',
        '2964C',
        '2964D',
        '2964E',
        '2964F',
        '2964G',
        '2964H',
        '2964J',
        '2964K',
        '2964L',
        '2964M',
        '2964N',
        '2964P',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'msa_reporting')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::ITEM_CODES)
            ->update([
                'msa_reporting' => false,
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'msa_reporting')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::ITEM_CODES)
            ->update([
                'msa_reporting' => true,
            ]);
    }
};
