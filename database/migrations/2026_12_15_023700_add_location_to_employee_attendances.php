<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_attendances')) {
            return;
        }

        Schema::table('employee_attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('employee_attendances', 'clock_in_latitude')) {
                $table->decimal('clock_in_latitude', 10, 7)->nullable()->after('notes');
            }
            if (! Schema::hasColumn('employee_attendances', 'clock_in_longitude')) {
                $table->decimal('clock_in_longitude', 10, 7)->nullable()->after('clock_in_latitude');
            }
            if (! Schema::hasColumn('employee_attendances', 'clock_in_address')) {
                $table->string('clock_in_address', 500)->nullable()->after('clock_in_longitude');
            }
            if (! Schema::hasColumn('employee_attendances', 'clock_out_latitude')) {
                $table->decimal('clock_out_latitude', 10, 7)->nullable()->after('clock_in_address');
            }
            if (! Schema::hasColumn('employee_attendances', 'clock_out_longitude')) {
                $table->decimal('clock_out_longitude', 10, 7)->nullable()->after('clock_out_latitude');
            }
            if (! Schema::hasColumn('employee_attendances', 'clock_out_address')) {
                $table->string('clock_out_address', 500)->nullable()->after('clock_out_longitude');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee_attendances')) {
            return;
        }

        Schema::table('employee_attendances', function (Blueprint $table) {
            foreach ([
                'clock_in_latitude',
                'clock_in_longitude',
                'clock_in_address',
                'clock_out_latitude',
                'clock_out_longitude',
                'clock_out_address',
            ] as $col) {
                if (Schema::hasColumn('employee_attendances', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
