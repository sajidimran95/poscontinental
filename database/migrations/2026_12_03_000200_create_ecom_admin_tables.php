<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ecommerce admin (/ecom/admin): store-only product settings and an online fulfilment status.
 * New ecom_* table/columns only. POS tables (items, sales_orders, ...) are not changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ecom_product_settings')) {
            Schema::create('ecom_product_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('item_id')->constrained()->cascadeOnDelete();
                $table->boolean('is_hidden')->default(false);
                $table->boolean('is_featured')->default(false);
                $table->string('badge', 30)->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamps();
                $table->unique('item_id');
                $table->index(['company_id', 'is_hidden']);
                $table->index(['company_id', 'is_featured']);
            });
        }

        Schema::table('ecom_order_meta', function (Blueprint $table) {
            if (! Schema::hasColumn('ecom_order_meta', 'ecom_status')) {
                $table->string('ecom_status', 30)->default('placed')->index();
            }
            if (! Schema::hasColumn('ecom_order_meta', 'admin_note')) {
                $table->text('admin_note')->nullable();
            }
            if (! Schema::hasColumn('ecom_order_meta', 'status_updated_at')) {
                $table->timestamp('status_updated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ecom_order_meta', function (Blueprint $table) {
            foreach (['ecom_status', 'admin_note', 'status_updated_at'] as $col) {
                if (Schema::hasColumn('ecom_order_meta', $col)) {
                    if ($col === 'ecom_status') {
                        $table->dropIndex(['ecom_status']);
                    }
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('ecom_product_settings');
    }
};
