<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penalty_rules', function (Blueprint $table): void {
            $table->string('rule_type', 30)->default('no_clock_out')->after('code');
            $table->unsignedSmallInteger('min_late_minutes')->nullable()->after('description');
            $table->unsignedSmallInteger('max_late_minutes')->nullable()->after('min_late_minutes');
            $table->decimal('max_amount', 12, 2)->nullable()->after('amount');

            $table->index(['rule_type', 'is_active'], 'penalty_rules_type_active_index');
        });
    }

    public function down(): void
    {
        Schema::table('penalty_rules', function (Blueprint $table): void {
            $table->dropIndex('penalty_rules_type_active_index');
            $table->dropColumn(['rule_type', 'min_late_minutes', 'max_late_minutes', 'max_amount']);
        });
    }
};
