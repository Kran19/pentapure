<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vault_document_versions')) {
            Schema::create('vault_document_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vault_document_id')->constrained('vault_documents')->cascadeOnDelete();
                $table->unsignedInteger('version_number');
                $table->boolean('is_current')->default(true)->index();
                $table->string('version_status', 30)->default('CURRENT'); // CURRENT, SUPERSEDED, RENEWED
                $table->date('transaction_date')->nullable();
                $table->string('document_name', 180);
                $table->string('purchase_from', 180)->nullable();
                $table->date('issue_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->boolean('is_lifetime')->default(false);
                $table->string('payment_mode', 60)->nullable();
                $table->text('remarks')->nullable();
                $table->string('file_path', 255)->nullable();
                $table->string('file_original_name', 255)->nullable();
                $table->string('file_mime', 100)->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->string('file_checksum', 64)->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['vault_document_id', 'version_number'], 'vault_doc_ver_unique');
                $table->index(['vault_document_id', 'is_current'], 'vault_doc_ver_current_idx');
            });
        }

        // Backfill version 1 for any pre-existing vault_documents so history is 100% intact
        $existingDocs = DB::table('vault_documents')->whereNull('deleted_at')->get();
        foreach ($existingDocs as $doc) {
            DB::table('vault_document_versions')->insertOrIgnore([
                'vault_document_id' => $doc->id,
                'version_number' => max(1, (int) ($doc->current_version ?? 1)),
                'is_current' => true,
                'version_status' => 'CURRENT',
                'transaction_date' => $doc->transaction_date ?: ($doc->created_at ? substr((string) $doc->created_at, 0, 10) : now('Asia/Kolkata')->toDateString()),
                'document_name' => $doc->title,
                'purchase_from' => $doc->purchase_from ?: $doc->issuing_authority,
                'issue_date' => $doc->issue_date,
                'expiry_date' => $doc->expiry_date,
                'is_lifetime' => (bool) $doc->is_lifetime,
                'payment_mode' => $doc->payment_mode ?: 'N/A (No Payment)',
                'remarks' => $doc->notes,
                'file_path' => $doc->file_path,
                'file_original_name' => $doc->file_original_name,
                'file_mime' => $doc->file_mime,
                'file_size' => $doc->file_size,
                'file_checksum' => $doc->file_checksum ?? null,
                'uploaded_by' => $doc->created_by,
                'created_at' => $doc->created_at ?: now(),
                'updated_at' => $doc->updated_at ?: now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_document_versions');
    }
};
