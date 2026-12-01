<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->index(['is_flagged', 'work_date'], 'attendances_is_flagged_work_date_index');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->index(['status', 'start_date', 'end_date'], 'leave_requests_status_date_range_index');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex('attendances_is_flagged_work_date_index');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropIndex('leave_requests_status_date_range_index');
        });
    }
};
