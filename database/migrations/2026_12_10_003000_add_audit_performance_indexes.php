<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->index(['is_active', 'role', 'division'], 'users_active_role_division_idx');
        });

        Schema::table('attendances', function (Blueprint $table): void {
            $table->index(['is_missing_clock_out', 'work_date'], 'attendances_missing_out_work_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropIndex('attendances_missing_out_work_date_idx');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_active_role_division_idx');
        });
    }
};
