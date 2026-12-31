<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vault_document_renewals')) {
            Schema::create('vault_document_renewals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vault_document_id')->constrained('vault_documents')->cascadeOnDelete();
                $table->string('action_type', 30);
                $table->date('previous_expiry_date')->nullable();
                $table->date('new_expiry_date')->nullable();
                $table->decimal('renewal_cost', 12, 2)->nullable();
                $table->string('previous_file_path', 255)->nullable();
                $table->string('previous_file_name', 255)->nullable();
                $table->string('previous_file_mime', 100)->nullable();
                $table->text('remarks')->nullable();
                $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['vault_document_id', 'created_at'], 'vault_renewals_doc_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_document_renewals');
    }
};
