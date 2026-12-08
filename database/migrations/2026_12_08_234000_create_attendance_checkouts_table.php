<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_checkouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_id')->nullable()->unique()->constrained('attendances')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('office_id')->nullable()->constrained('office_locations')->nullOnDelete();
            $table->date('work_date')->index();
            $table->timestamp('checked_out_at')->index();
            $table->decimal('lat_out', 10, 8)->nullable();
            $table->decimal('lng_out', 11, 8)->nullable();
            $table->float('accuracy_out')->nullable();
            $table->unsignedInteger('distance_out_meters')->nullable();
            $table->string('photo_out_path')->nullable();
            $table->boolean('is_late')->default(false);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'work_date']);
        });

        // Backfill existing check-out data from attendances without modifying users or passwords.
        if (Schema::hasTable('attendances')) {
            DB::table('attendances')
                ->whereNotNull('clock_out_at')
                ->orderBy('id')
                ->chunkById(200, function ($rows): void {
                    $records = [];

                    foreach ($rows as $row) {
                        $records[] = [
                            'user_id' => $row->user_id,
                            'attendance_id' => $row->id,
                            'shift_id' => $row->shift_id,
                            'office_id' => $row->clock_out_office_id ?? $row->office_id,
                            'work_date' => $row->work_date,
                            'checked_out_at' => $row->clock_out_at,
                            'lat_out' => $row->lat_out,
                            'lng_out' => $row->lng_out,
                            'accuracy_out' => null,
                            'distance_out_meters' => $row->distance_out_meters,
                            'photo_out_path' => $row->photo_out_path,
                            'is_late' => false,
                            'late_minutes' => 0,
                            'notes' => 'Migrasi otomatis data absen pulang.',
                            'created_at' => $row->updated_at ?? now(),
                            'updated_at' => $row->updated_at ?? now(),
                        ];
                    }

                    if ($records !== []) {
                        DB::table('attendance_checkouts')->insertOrIgnore($records);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_checkouts');
    }
};
