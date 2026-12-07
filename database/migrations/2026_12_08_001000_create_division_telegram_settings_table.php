<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('division_telegram_settings', function (Blueprint $table) {
            $table->id();
            $table->string('division', 100)->unique();
            $table->string('telegram_chat_id', 64)->nullable();
            $table->string('telegram_message_thread_id', 32)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('division_telegram_settings');
    }
};
