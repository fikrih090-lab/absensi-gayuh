<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_penalties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_id')->constrained('attendances')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('penalty_rule_id')->constrained('penalty_rules')->cascadeOnDelete();
            $table->date('penalty_date');
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['attendance_id', 'penalty_rule_id'], 'attendance_penalties_attendance_rule_unique');
            $table->index(['user_id', 'penalty_date'], 'attendance_penalties_user_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_penalties');
    }
};
