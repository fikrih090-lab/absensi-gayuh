<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->boolean('is_missing_clock_out')->default(false)->after('clock_out_at');
            $table->index(['is_missing_clock_out', 'work_date'], 'attendances_missing_clock_out_work_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropIndex('attendances_missing_clock_out_work_date_index');
            $table->dropColumn('is_missing_clock_out');
        });
    }
};
