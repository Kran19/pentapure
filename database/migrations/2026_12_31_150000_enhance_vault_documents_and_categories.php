<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add missing Company Vault columns to vault_documents (additive, preserves all existing rows)
        Schema::table('vault_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('vault_documents', 'transaction_date')) {
                $table->date('transaction_date')->nullable()->after('holder_or_department');
            }
            if (! Schema::hasColumn('vault_documents', 'purchase_from')) {
                $table->string('purchase_from', 180)->nullable()->after('document_number');
            }
            if (! Schema::hasColumn('vault_documents', 'payment_mode')) {
                $table->string('payment_mode', 60)->nullable()->after('renewal_fee');
            }
            if (! Schema::hasColumn('vault_documents', 'current_version')) {
                $table->unsignedInteger('current_version')->default(1)->after('status');
            }
            if (! Schema::hasColumn('vault_documents', 'file_checksum')) {
                $table->string('file_checksum', 64)->nullable()->after('file_size');
            }
        });

        // 2. Ensure the exact 3 canonical Company Vault categories exist and remap legacy category rows safely
        $now = now();
        $canonical = [
            [
                'name' => 'Certificates & Licenses',
                'slug' => 'certificates-licenses',
                'default_reminder_days' => 15,
                'color' => '#2563EB',
            ],
            [
                'name' => 'Insurance',
                'slug' => 'insurance',
                'default_reminder_days' => 15,
                'color' => '#D97706',
            ],
            [
                'name' => 'Other Documents',
                'slug' => 'other-documents',
                'default_reminder_days' => 15,
                'color' => '#0F766E',
            ],
        ];

        $canonicalIds = [];
        foreach ($canonical as $cat) {
            $existing = DB::table('vault_categories')->where('slug', $cat['slug'])->first();
            if ($existing) {
                DB::table('vault_categories')->where('id', $existing->id)->update([
                    'name' => $cat['name'],
                    'is_active' => true,
                    'updated_at' => $now,
                ]);
                $canonicalIds[$cat['slug']] = $existing->id;
            } else {
                $canonicalIds[$cat['slug']] = DB::table('vault_categories')->insertGetId([
                    'name' => $cat['name'],
                    'slug' => $cat['slug'],
                    'default_reminder_days' => $cat['default_reminder_days'],
                    'color' => $cat['color'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Remap documents from legacy categories into the 3 canonical vaults without deleting anything
        $legacyMap = [
            'licenses-permits' => 'certificates-licenses',
            'certificates' => 'certificates-licenses',
            'gst-tax-compliance' => 'certificates-licenses',
            'insurance-policies' => 'insurance',
            'agreements-contracts' => 'other-documents',
            'vehicle-plant-safety' => 'other-documents',
        ];

        foreach ($legacyMap as $oldSlug => $targetSlug) {
            $oldCat = DB::table('vault_categories')->where('slug', $oldSlug)->first();
            if ($oldCat && isset($canonicalIds[$targetSlug])) {
                DB::table('vault_documents')
                    ->where('vault_category_id', $oldCat->id)
                    ->update(['vault_category_id' => $canonicalIds[$targetSlug]]);

                DB::table('vault_categories')
                    ->where('id', $oldCat->id)
                    ->update(['is_active' => false, 'updated_at' => $now]);
            }
        }

        // Backfill purchase_from and transaction_date on existing vault_documents
        $docs = DB::table('vault_documents')->get();
        foreach ($docs as $doc) {
            $updates = [];
            if (empty($doc->purchase_from) && ! empty($doc->issuing_authority)) {
                $updates['purchase_from'] = $doc->issuing_authority;
            }
            if (empty($doc->transaction_date)) {
                $updates['transaction_date'] = $doc->created_at
                    ? substr((string) $doc->created_at, 0, 10)
                    : now('Asia/Kolkata')->toDateString();
            }
            if (empty($doc->payment_mode)) {
                $updates['payment_mode'] = 'N/A (No Payment)';
            }
            if (! empty($updates)) {
                DB::table('vault_documents')->where('id', $doc->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        Schema::table('vault_documents', function (Blueprint $table) {
            foreach (['file_checksum', 'current_version', 'payment_mode', 'purchase_from', 'transaction_date'] as $col) {
                if (Schema::hasColumn('vault_documents', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
