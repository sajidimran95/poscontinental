<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_attendances')) {
            Schema::create('employee_attendances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->dateTime('clock_in_at');
                $table->dateTime('clock_out_at')->nullable();
                $table->string('status', 20)->default('clocked_in'); // clocked_in | on_break | clocked_out
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'user_id']);
                $table->index(['company_id', 'clock_in_at']);
                $table->index(['user_id', 'status']);
            });
        }

        if (! Schema::hasTable('employee_attendance_breaks')) {
            Schema::create('employee_attendance_breaks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('attendance_id')->constrained('employee_attendances')->cascadeOnDelete();
                $table->dateTime('break_start_at');
                $table->dateTime('break_end_at')->nullable();
                $table->string('reason')->nullable();
                $table->timestamps();

                $table->index('attendance_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_attendance_breaks');
        Schema::dropIfExists('employee_attendances');
    }
};
