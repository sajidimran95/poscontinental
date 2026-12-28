<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: turn off items.msa_reporting for Gatorlyte drinks. They are not
 * tobacco and were being sent in the MSA file (week ending 12/26/2026).
 * Only items whose name contains GATORLYTE are changed, so a different item
 * that happens to share one of these codes is left alone.
 * Does not change state_reporting or item active status.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const ITEM_CODES = [
        '10248',    // GATORLYTE ZERO LEMON LIME
        '10248cl',  // GATORLYTE CHERRY LIME
        '10249',    // GATORLYTE GLACIER FREEZE
        '10250',    // GATORLYTE MIXED BERRY
    ];

    public function up(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'msa_reporting')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::ITEM_CODES)
            ->where('description', 'like', '%GATORLYTE%')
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
            ->where('description', 'like', '%GATORLYTE%')
            ->update([
                'msa_reporting' => true,
            ]);
    }
};
