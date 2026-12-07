<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attendances', 'clock_in_count')) {
            Schema::table('attendances', function (Blueprint $table): void {
                $table->unsignedSmallInteger('clock_in_count')->default(1)->after('clock_in_at');
            });
        }

        if (! Schema::hasTable('attendance_clock_in_logs')) {
            Schema::create('attendance_clock_in_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('attendance_id')->constrained('attendances')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('office_id')->nullable()->constrained('office_locations')->nullOnDelete();
                $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
                $table->date('work_date');
                $table->unsignedSmallInteger('attempt_number')->default(1);
                $table->dateTime('clock_in_at');
                $table->decimal('lat_in', 10, 8)->nullable();
                $table->decimal('lng_in', 11, 8)->nullable();
                $table->float('accuracy_in')->nullable();
                $table->unsignedInteger('distance_in_meters')->nullable();
                $table->string('photo_in_path')->nullable();
                $table->unsignedInteger('late_minutes')->default(0);
                $table->string('status', 32);
                $table->string('device_info', 512)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->boolean('is_flagged')->default(false);
                $table->string('flag_reason')->nullable();
                $table->boolean('is_latest')->default(true);
                $table->dateTime('superseded_at')->nullable();
                $table->timestamps();

                $table->index(['attendance_id', 'is_latest']);
                $table->index(['user_id', 'work_date', 'attempt_number']);
            });
        }

        $now = now();
        DB::table('attendances')
            ->whereNotNull('clock_in_at')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($now): void {
                $inserts = [];

                foreach ($rows as $row) {
                    $exists = DB::table('attendance_clock_in_logs')
                        ->where('attendance_id', $row->id)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $inserts[] = [
                        'attendance_id' => $row->id,
                        'user_id' => $row->user_id,
                        'office_id' => $row->office_id,
                        'shift_id' => $row->shift_id,
                        'work_date' => $row->work_date,
                        'attempt_number' => 1,
                        'clock_in_at' => $row->clock_in_at,
                        'lat_in' => $row->lat_in,
                        'lng_in' => $row->lng_in,
                        'accuracy_in' => $row->accuracy_in,
                        'distance_in_meters' => $row->distance_in_meters,
                        'photo_in_path' => $row->photo_in_path,
                        'late_minutes' => $row->late_minutes,
                        'status' => $row->status,
                        'device_info' => $row->device_info,
                        'ip_address' => $row->ip_address,
                        'is_flagged' => (bool) $row->is_flagged,
                        'flag_reason' => $row->flag_reason,
                        'is_latest' => true,
                        'superseded_at' => null,
                        'created_at' => $row->created_at ?? $now,
                        'updated_at' => $row->updated_at ?? $now,
                    ];
                }

                if ($inserts !== []) {
                    DB::table('attendance_clock_in_logs')->insert($inserts);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_clock_in_logs');

        if (Schema::hasColumn('attendances', 'clock_in_count')) {
            Schema::table('attendances', function (Blueprint $table): void {
                $table->dropColumn('clock_in_count');
            });
        }
    }
};
