<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(
                "ALTER TABLE users MODIFY COLUMN role ENUM('ADMIN','RAW','SEMI','FINISHED','CASHIER','SALES','DISPATCH','ATTENDANCE','SUB_ADMIN','STOCK_MANAGER','VAULT_HUB','MULTI_USER') NOT NULL"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $hasMultiUsers = DB::table('users')->where('role', 'MULTI_USER')->exists();
            if (! $hasMultiUsers) {
                DB::statement(
                    "ALTER TABLE users MODIFY COLUMN role ENUM('ADMIN','RAW','SEMI','FINISHED','CASHIER','SALES','DISPATCH','ATTENDANCE','SUB_ADMIN','STOCK_MANAGER','VAULT_HUB') NOT NULL"
                );
            }
        }
    }
};
