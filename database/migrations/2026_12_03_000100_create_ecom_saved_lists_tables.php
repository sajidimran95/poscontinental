<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storefront "order lists": named, reusable lists of items a customer orders often.
 * Storefront-only tables; nothing in the POS reads or writes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecom_saved_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();
            $table->index(['company_id', 'customer_id']);
        });

        Schema::create('ecom_saved_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ecom_saved_list_id')->constrained('ecom_saved_lists')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 4)->default(1);
            $table->timestamps();
            $table->unique(['ecom_saved_list_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecom_saved_list_items');
        Schema::dropIfExists('ecom_saved_lists');
    }
};
