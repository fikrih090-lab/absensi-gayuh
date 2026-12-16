<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'hrd', 'admin_finance', 'employee', 'intern') NOT NULL DEFAULT 'employee'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("UPDATE users SET role = 'employee' WHERE role = 'admin_finance'");
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'hrd', 'employee', 'intern') NOT NULL DEFAULT 'employee'");
        }
    }
};
