<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attendances', 'notes')) {
            Schema::table('attendances', function (Blueprint $table): void {
                $table->string('notes', 500)->nullable()->after('flag_reason');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('attendances', 'notes')) {
            Schema::table('attendances', function (Blueprint $table): void {
                $table->dropColumn('notes');
            });
        }
    }
};
