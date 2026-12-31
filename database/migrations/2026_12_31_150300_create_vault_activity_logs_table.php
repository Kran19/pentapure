<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vault_activity_logs')) {
            Schema::create('vault_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('user_name', 120)->default('System');
                $table->string('user_role', 40)->nullable();
                $table->string('activity_type', 50)->index();
                $table->foreignId('vault_document_id')->nullable()->constrained('vault_documents')->nullOnDelete();
                $table->string('document_name', 180)->nullable();
                $table->foreignId('vault_category_id')->nullable()->constrained('vault_categories')->nullOnDelete();
                $table->string('category_name', 100)->nullable();
                $table->unsignedInteger('version_number')->nullable();
                $table->text('description');
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();

                $table->index(['activity_type', 'created_at'], 'vault_act_type_created_idx');
                $table->index(['vault_category_id', 'created_at'], 'vault_act_cat_created_idx');
                $table->index(['user_id', 'created_at'], 'vault_act_user_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_activity_logs');
    }
};
