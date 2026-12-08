<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('secondary_office_id')
                ->nullable()
                ->after('default_office_id')
                ->constrained('office_locations')
                ->nullOnDelete();
        });

        Schema::table('attendances', function (Blueprint $table): void {
            $table->foreignId('clock_out_office_id')
                ->nullable()
                ->after('office_id')
                ->constrained('office_locations')
                ->nullOnDelete();
            $table->unsignedInteger('distance_out_meters')
                ->nullable()
                ->after('lng_out');
            $table->foreignId('midnight_check_1_office_id')
                ->nullable()
                ->after('midnight_check_1_distance_meters')
                ->constrained('office_locations')
                ->nullOnDelete();
            $table->foreignId('midnight_check_2_office_id')
                ->nullable()
                ->after('midnight_check_2_distance_meters')
                ->constrained('office_locations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('midnight_check_2_office_id');
            $table->dropConstrainedForeignId('midnight_check_1_office_id');
            $table->dropColumn('distance_out_meters');
            $table->dropConstrainedForeignId('clock_out_office_id');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('secondary_office_id');
        });
    }
};
