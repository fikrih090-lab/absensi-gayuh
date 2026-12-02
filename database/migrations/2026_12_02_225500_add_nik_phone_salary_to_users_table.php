<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('nik', 32)->nullable()->unique()->after('employee_code');
            $table->string('phone', 30)->nullable()->after('email');
            $table->decimal('base_salary', 14, 2)->default(0)->after('division');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['nik']);
            $table->dropColumn(['nik', 'phone', 'base_salary']);
        });
    }
};
