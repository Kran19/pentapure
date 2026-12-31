<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vault_documents')) {
            Schema::create('vault_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vault_category_id')->constrained('vault_categories')->restrictOnDelete();
                $table->string('title', 180);
                $table->string('document_number', 120)->nullable();
                $table->string('issuing_authority', 150)->nullable();
                $table->string('holder_or_department', 120)->nullable();
                $table->date('issue_date')->nullable();
                $table->date('expiry_date')->nullable()->index();
                $table->boolean('is_lifetime')->default(false);
                $table->unsignedSmallInteger('reminder_days_before')->default(30);
                $table->string('status', 30)->default('ACTIVE')->index();
                $table->decimal('renewal_fee', 12, 2)->nullable();
                $table->string('contact_person', 120)->nullable();
                $table->string('contact_phone', 30)->nullable();
                $table->text('notes')->nullable();
                $table->string('file_path', 255)->nullable();
                $table->string('file_original_name', 255)->nullable();
                $table->string('file_mime', 100)->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->timestamp('last_reminded_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->softDeletes();
                $table->timestamps();

                $table->index(['status', 'expiry_date'], 'vault_docs_status_expiry_idx');
                $table->index(['vault_category_id', 'status'], 'vault_docs_cat_status_idx');
                $table->index(['is_lifetime', 'expiry_date'], 'vault_docs_lifetime_expiry_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_documents');
    }
};
