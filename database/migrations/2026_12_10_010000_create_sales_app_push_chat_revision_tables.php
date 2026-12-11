<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales App: push tokens, in-app notification feed and sales order edit history.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_app_device_tokens')) {
            Schema::create('sales_app_device_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('token', 512);
                $table->string('platform', 20)->nullable();
                $table->string('app', 30)->default('sale');
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();
                $table->unique(['token'], 'sales_app_device_tokens_token_unique');
            });
        }

        if (! Schema::hasTable('sales_app_notifications')) {
            Schema::create('sales_app_notifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('type', 40);
                $table->string('title', 191);
                $table->string('body', 500)->nullable();
                $table->boolean('important')->default(false);
                $table->json('data')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'read_at']);
            });
        }

        if (! Schema::hasTable('sales_order_revisions')) {
            Schema::create('sales_order_revisions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('sales_order_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('source', 30)->default('sales_app');
                $table->decimal('old_total', 14, 4)->default(0);
                $table->decimal('new_total', 14, 4)->default(0);
                $table->json('old_lines')->nullable();
                $table->json('new_lines')->nullable();
                $table->json('changes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_revisions');
        Schema::dropIfExists('sales_app_notifications');
        Schema::dropIfExists('sales_app_device_tokens');
    }
};
