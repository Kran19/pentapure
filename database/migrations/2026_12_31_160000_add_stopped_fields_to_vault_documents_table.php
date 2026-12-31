<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vault_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('vault_documents', 'stopped_at')) {
                $table->timestamp('stopped_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('vault_documents', 'stopped_reason')) {
                $table->string('stopped_reason', 500)->nullable()->after('stopped_at');
            }
            if (! Schema::hasColumn('vault_documents', 'stopped_by')) {
                $table->foreignId('stopped_by')->nullable()->after('stopped_reason')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('vault_documents', function (Blueprint $table) {
            if (Schema::hasColumn('vault_documents', 'stopped_by')) {
                $table->dropConstrainedForeignId('stopped_by');
            }
            if (Schema::hasColumn('vault_documents', 'stopped_reason')) {
                $table->dropColumn('stopped_reason');
            }
            if (Schema::hasColumn('vault_documents', 'stopped_at')) {
                $table->dropColumn('stopped_at');
            }
        });
    }
};
