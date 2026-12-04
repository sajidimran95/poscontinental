<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer groups: one login for an owner who has several stores (customers).
 * The group signs in to the online store once and switches between its stores;
 * the POS sales order can pick a group and then one of its stores.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_groups')) {
            Schema::create('customer_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('name', 120);
                // Online store login, stored lower-case.
                $table->string('login_id', 120);
                $table->string('password');
                $table->boolean('is_active')->default(true);
                $table->string('notes', 500)->nullable();
                // Store the group ordered for last in the online store (opened again at next login).
                $table->unsignedBigInteger('last_customer_id')->nullable();
                $table->timestamp('last_login_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'login_id']);
                $table->index(['company_id', 'name']);
            });
        }

        if (! Schema::hasColumn('customers', 'customer_group_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->foreignId('customer_group_id')->nullable()->after('company_id')
                    ->constrained('customer_groups')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'customer_group_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropConstrainedForeignId('customer_group_id');
            });
        }

        Schema::dropIfExists('customer_groups');
    }
};
