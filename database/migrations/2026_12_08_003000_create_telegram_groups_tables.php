<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('telegram_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('telegram_chat_id', 64);
            $table->string('telegram_message_thread_id', 32)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('telegram_group_divisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_group_id')->constrained('telegram_groups')->cascadeOnDelete();
            $table->string('division', 100);
            $table->string('division_key', 100)->unique();
            $table->timestamps();

            $table->index('telegram_group_id');
        });

        // Migrate any existing per-division rows safely before retiring the legacy table.
        if (Schema::hasTable('division_telegram_settings')) {
            $legacyRows = DB::table('division_telegram_settings')->get();
            $now = now();

            foreach ($legacyRows as $row) {
                $chatId = trim((string) ($row->telegram_chat_id ?? ''));
                $division = trim((string) ($row->division ?? ''));

                if ($chatId === '' || $division === '') {
                    continue;
                }

                $groupId = DB::table('telegram_groups')->insertGetId([
                    'name' => "Grup {$division}",
                    'telegram_chat_id' => $chatId,
                    'telegram_message_thread_id' => trim((string) ($row->telegram_message_thread_id ?? '')) ?: null,
                    'is_active' => (bool) ($row->is_active ?? true),
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at ?? $now,
                ]);

                DB::table('telegram_group_divisions')->insertOrIgnore([
                    'telegram_group_id' => $groupId,
                    'division' => $division,
                    'division_key' => Str::lower($division),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            Schema::dropIfExists('division_telegram_settings');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('telegram_group_divisions');
        Schema::dropIfExists('telegram_groups');

        if (! Schema::hasTable('division_telegram_settings')) {
            Schema::create('division_telegram_settings', function (Blueprint $table) {
                $table->id();
                $table->string('division', 100)->unique();
                $table->string('telegram_chat_id', 64)->nullable();
                $table->string('telegram_message_thread_id', 32)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
    }
};
