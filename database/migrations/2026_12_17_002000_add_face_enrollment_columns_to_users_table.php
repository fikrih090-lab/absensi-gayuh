<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('face_descriptors')->nullable()->after('is_active');
            $table->timestamp('face_enrolled_at')->nullable()->after('face_descriptors');
            $table->foreignId('face_enrolled_by')
                ->nullable()
                ->after('face_enrolled_at')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('face_enrolled_by');
            $table->dropColumn(['face_descriptors', 'face_enrolled_at']);
        });
    }
};
