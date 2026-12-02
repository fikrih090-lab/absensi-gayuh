<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropIndex('attendances_is_flagged_index');
        });

        Schema::table('penalty_rules', function (Blueprint $table): void {
            $table->dropIndex('penalty_rules_code_active_index');
        });

        Schema::table('attendance_penalties', function (Blueprint $table): void {
            $table->index(['penalty_date', 'leave_deduction_days'], 'attendance_penalties_date_leave_index');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_penalties', function (Blueprint $table): void {
            $table->dropIndex('attendance_penalties_date_leave_index');
        });

        Schema::table('penalty_rules', function (Blueprint $table): void {
            $table->index(['code', 'is_active'], 'penalty_rules_code_active_index');
        });

        Schema::table('attendances', function (Blueprint $table): void {
            $table->index('is_flagged', 'attendances_is_flagged_index');
        });
    }
};
