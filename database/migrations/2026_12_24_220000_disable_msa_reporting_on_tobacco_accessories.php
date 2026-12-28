<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: turn off items.msa_reporting for rolling machines, injectors,
 * vape batteries, and hookah hardware. These are not MSA tobacco products.
 * Does not change state_reporting or item active status.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const ITEM_CODES = [
        '0808',
        '0808A',
        '0808B',
        '0814',
        '0814A',
        '0814B',
        '201164',
        '201176',
        '201353',
        '201392',
        '2071K',
        '2071KS',
        '2135',
        '235127',
        '235149',
        '2352A',
        '2352B',
        '2357',
        '2357A',
        '2357B',
        '2357C',
        '2357D',
        '2357e',
        '2373A',
        '2926',
        '2926A',
        '2926B',
        '2926D',
        '8782',
        '8782C',
        '8785',
        '98568',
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
