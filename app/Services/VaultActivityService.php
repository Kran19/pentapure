<?php

namespace App\Services;

use App\Models\VaultActivityLog;
use App\Models\VaultDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class VaultActivityService
{
    public function log(
        string $activityType,
        string $description,
        ?VaultDocument $document = null,
        ?int $versionNumber = null,
        ?array $actor = null,
        ?Request $request = null
    ): VaultActivityLog {
        $actor = $actor ?? (session('auth_user') ?? []);
        $req = $request ?? request();

        $catName = $document?->relationLoaded('category')
            ? $document->category?->name
            : $document?->category()->value('name');

        return VaultActivityLog::create([
            'user_id' => isset($actor['id']) && is_numeric($actor['id']) ? (int) $actor['id'] : null,
            'user_name' => (string) ($actor['name'] ?? 'System'),
            'user_role' => isset($actor['role']) ? strtoupper((string) $actor['role']) : null,
            'activity_type' => $activityType,
            'vault_document_id' => $document?->id,
            'document_name' => $document?->title,
            'vault_category_id' => $document?->vault_category_id,
            'category_name' => $catName,
            'version_number' => $versionNumber ?? $document?->current_version,
            'description' => $description,
            'ip_address' => $req ? $req->ip() : null,
            'user_agent' => $req ? Str::limit((string) $req->userAgent(), 250, '') : null,
            'created_at' => now(),
        ]);
    }
}
