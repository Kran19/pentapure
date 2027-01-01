<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vault_document_files')) {
            Schema::create('vault_document_files', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vault_document_id')->constrained('vault_documents')->cascadeOnDelete();
                $table->foreignId('vault_document_version_id')->nullable()->constrained('vault_document_versions')->cascadeOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(1);
                $table->string('file_path', 255);
                $table->string('file_original_name', 255);
                $table->string('file_mime', 100)->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->string('file_checksum', 64)->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['vault_document_id', 'vault_document_version_id', 'sort_order'], 'vault_doc_files_ver_order_idx');
            });
        }

        // Safely backfill existing version files without modifying or deleting any existing records
        if (Schema::hasTable('vault_document_versions')) {
            $versions = DB::table('vault_document_versions')
                ->whereNotNull('file_path')
                ->where('file_path', '!=', '')
                ->orderBy('id')
                ->get();

            foreach ($versions as $ver) {
                $alreadyExists = DB::table('vault_document_files')
                    ->where('vault_document_version_id', $ver->id)
                    ->exists();

                if (! $alreadyExists) {
                    DB::table('vault_document_files')->insert([
                        'vault_document_id' => $ver->vault_document_id,
                        'vault_document_version_id' => $ver->id,
                        'sort_order' => 1,
                        'file_path' => $ver->file_path,
                        'file_original_name' => $ver->file_original_name ?: basename((string) $ver->file_path),
                        'file_mime' => $ver->file_mime,
                        'file_size' => $ver->file_size,
                        'file_checksum' => $ver->file_checksum,
                        'uploaded_by' => $ver->uploaded_by,
                        'created_at' => $ver->created_at ?: now(),
                        'updated_at' => $ver->updated_at ?: now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_document_files');
    }
};
