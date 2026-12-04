<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_payments', 'voided_at')) {
                $table->timestamp('voided_at')->nullable()->after('user_id');
            }
            if (! Schema::hasColumn('invoice_payments', 'voided_by')) {
                $table->foreignId('voided_by')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoice_payments', 'void_note')) {
                $table->string('void_note', 255)->nullable()->after('voided_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            if (Schema::hasColumn('invoice_payments', 'voided_by')) {
                $table->dropConstrainedForeignId('voided_by');
            }
            foreach (['void_note', 'voided_at'] as $col) {
                if (Schema::hasColumn('invoice_payments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
