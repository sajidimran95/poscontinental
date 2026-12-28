<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: turn off items.state_reporting for the two lighters that were
 * still marked for the Michigan State tobacco return. Lighters are not
 * tobacco products. Does not change msa_reporting or item active status.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const ITEM_CODES = [
        '0795A',
        '0800A',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'state_reporting')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::ITEM_CODES)
            ->update([
                'state_reporting' => false,
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', 'state_reporting')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::ITEM_CODES)
            ->update([
                'state_reporting' => true,
            ]);
    }
};
