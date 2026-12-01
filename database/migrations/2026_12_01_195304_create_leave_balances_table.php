<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('total_quota')->default(12);
            $table->unsignedSmallInteger('used_days')->default(0);
            $table->unsignedSmallInteger('remaining_days')->default(12);
            $table->timestamps();

            $table->unique(['user_id', 'year'], 'leave_balances_user_year_unique');
            $table->index(['year', 'remaining_days'], 'leave_balances_year_remaining_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_balances');
    }
};
