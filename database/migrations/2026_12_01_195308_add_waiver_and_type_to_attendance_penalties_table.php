<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_penalties', function (Blueprint $table): void {
            $table->string('penalty_type', 30)->default('no_clock_out')->after('penalty_rule_id');
            $table->unsignedInteger('late_minutes')->default(0)->after('penalty_date');
            $table->boolean('is_waived')->default(false)->after('notes');
            $table->foreignId('waived_by')->nullable()->after('is_waived')->constrained('users')->nullOnDelete();
            $table->timestamp('waived_at')->nullable()->after('waived_by');
            $table->string('waived_reason', 255)->nullable()->after('waived_at');

            $table->index(['is_waived', 'penalty_date'], 'attendance_penalties_waived_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_penalties', function (Blueprint $table): void {
            $table->dropIndex('attendance_penalties_waived_date_index');
            $table->dropConstrainedForeignId('waived_by');
            $table->dropColumn(['penalty_type', 'late_minutes', 'is_waived', 'waived_at', 'waived_reason']);
        });
    }
};
