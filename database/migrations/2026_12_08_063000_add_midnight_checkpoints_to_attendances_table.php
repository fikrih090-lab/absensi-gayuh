<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            if (! Schema::hasColumn('attendances', 'midnight_check_1_at')) {
                $table->dateTime('midnight_check_1_at')->nullable()->after('photo_in_path');
                $table->decimal('midnight_check_1_lat', 10, 8)->nullable()->after('midnight_check_1_at');
                $table->decimal('midnight_check_1_lng', 11, 8)->nullable()->after('midnight_check_1_lat');
                $table->unsignedInteger('midnight_check_1_distance_meters')->nullable()->after('midnight_check_1_lng');
                $table->string('midnight_check_1_photo_path')->nullable()->after('midnight_check_1_distance_meters');
                $table->unsignedInteger('midnight_check_1_late_minutes')->default(0)->after('midnight_check_1_photo_path');

                $table->dateTime('midnight_check_2_at')->nullable()->after('midnight_check_1_late_minutes');
                $table->decimal('midnight_check_2_lat', 10, 8)->nullable()->after('midnight_check_2_at');
                $table->decimal('midnight_check_2_lng', 11, 8)->nullable()->after('midnight_check_2_lat');
                $table->unsignedInteger('midnight_check_2_distance_meters')->nullable()->after('midnight_check_2_lng');
                $table->string('midnight_check_2_photo_path')->nullable()->after('midnight_check_2_distance_meters');
                $table->unsignedInteger('midnight_check_2_late_minutes')->default(0)->after('midnight_check_2_photo_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $columns = [
                'midnight_check_1_at',
                'midnight_check_1_lat',
                'midnight_check_1_lng',
                'midnight_check_1_distance_meters',
                'midnight_check_1_photo_path',
                'midnight_check_1_late_minutes',
                'midnight_check_2_at',
                'midnight_check_2_lat',
                'midnight_check_2_lng',
                'midnight_check_2_distance_meters',
                'midnight_check_2_photo_path',
                'midnight_check_2_late_minutes',
            ];

            $existing = array_values(array_filter($columns, fn (string $col): bool => Schema::hasColumn('attendances', $col)));

            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }
};
