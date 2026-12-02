<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penalty_rules', function (Blueprint $table): void {
            $table->unsignedTinyInteger('leave_deduction_days')->default(0)->after('max_amount');
        });

        Schema::table('attendance_penalties', function (Blueprint $table): void {
            $table->unsignedTinyInteger('leave_deduction_days')->default(0)->after('amount');
            $table->boolean('is_leave_deducted')->default(false)->after('leave_deduction_days');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_penalties', function (Blueprint $table): void {
            $table->dropColumn(['leave_deduction_days', 'is_leave_deducted']);
        });

        Schema::table('penalty_rules', function (Blueprint $table): void {
            $table->dropColumn('leave_deduction_days');
        });
    }
};
