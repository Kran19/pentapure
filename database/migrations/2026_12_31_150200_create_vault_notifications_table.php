<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vault_notifications')) {
            Schema::create('vault_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vault_document_id')->nullable()->constrained('vault_documents')->cascadeOnDelete();
                $table->foreignId('vault_category_id')->nullable()->constrained('vault_categories')->nullOnDelete();
                $table->unsignedInteger('version_number')->default(1);
                $table->string('type', 40)->index(); // EXPIRING_SOON, EXPIRED, NEW_UPLOAD, UPDATED, RENEWED
                $table->string('milestone_key', 40)->nullable(); // 30_DAYS, 15_DAYS, 7_DAYS, 3_DAYS, ON_EXPIRY, AFTER_EXPIRY
                $table->string('priority', 20)->default('MEDIUM')->index(); // CRITICAL, HIGH, MEDIUM, LOW
                $table->string('title', 200);
                $table->string('document_name', 180);
                $table->string('category_name', 100)->nullable();
                $table->text('message');
                $table->date('expiry_date_snapshot')->nullable();
                $table->integer('days_remaining_snapshot')->nullable();
                $table->boolean('is_resolved')->default(false)->index();
                $table->timestamp('resolved_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['vault_document_id', 'version_number', 'milestone_key'], 'vault_notif_milestone_unique');
                $table->index(['type', 'created_at'], 'vault_notif_type_created_idx');
            });
        }

        if (! Schema::hasTable('vault_notification_reads')) {
            Schema::create('vault_notification_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vault_notification_id')->constrained('vault_notifications')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('read_at')->useCurrent();

                $table->unique(['vault_notification_id', 'user_id'], 'vault_notif_user_read_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_notification_reads');
        Schema::dropIfExists('vault_notifications');
    }
};
