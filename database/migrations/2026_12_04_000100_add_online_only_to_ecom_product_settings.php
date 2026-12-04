<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Sell in: online store only" for products added from the ecom admin.
 * Such items have "Can sell" off for the POS counter; the online store still sells them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ecom_product_settings', 'online_only')) {
            Schema::table('ecom_product_settings', function (Blueprint $table) {
                $table->boolean('online_only')->default(false)->after('is_featured');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ecom_product_settings', 'online_only')) {
            Schema::table('ecom_product_settings', function (Blueprint $table) {
                $table->dropColumn('online_only');
            });
        }
    }
};
