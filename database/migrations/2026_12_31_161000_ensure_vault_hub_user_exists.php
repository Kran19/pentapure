<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        // Only provision the initial VAULT_HUB account if none exists (never overwrite existing users or passwords)
        $exists = DB::table('users')
            ->where('role', 'VAULT_HUB')
            ->orWhere('username', 'vaulthub')
            ->orWhere('email', 'vaulthub@pentapure.com')
            ->exists();

        if ($exists) {
            return;
        }

        $adminId = DB::table('users')->where('role', 'ADMIN')->value('id');
        $now = now();

        $payload = [
            'name' => 'Vault Manager',
            'email' => 'vaulthub@pentapure.com',
            'password' => Hash::make((string) env('VAULT_DEFAULT_PASSWORD', 'vault@123')),
            'role' => 'VAULT_HUB',
            'status' => 'ACTIVE',
            'parent_id' => $adminId,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (Schema::hasColumn('users', 'username')) {
            $payload['username'] = 'vaulthub';
        }

        DB::table('users')->insert($payload);
    }

    public function down(): void
    {
        // Intentionally left empty to guarantee zero data loss on rollback.
    }
};
