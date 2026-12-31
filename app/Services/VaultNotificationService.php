<?php

namespace App\Services;

use App\Models\VaultDocument;
use App\Models\VaultNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VaultNotificationService
{
    /**
     * Evaluate all non-permanent active documents and generate deduplicated milestone notifications:
     * 30 days, 15 days, 7 days, 3 days, on expiry (0 days), and after expiry (< 0 days).
     *
     * @return array{checked:int,created:int}
     */
    public function syncExpiryMilestones(): array
    {
        $docs = VaultDocument::with('category')
            ->activeOperational()
            ->where('is_lifetime', false)
            ->whereNotNull('expiry_date')
            ->get();

        $created = 0;

        foreach ($docs as $doc) {
            if ($this->syncMilestoneForActiveDoc($doc)) {
                $created++;
            }
        }

        return [
            'checked' => $docs->count(),
            'created' => $created,
        ];
    }

    public function syncForDocument(VaultDocument $doc): void
    {
        if ($doc->is_stopped || $doc->is_lifetime || ! $doc->expiry_date) {
            $this->resolveStaleExpiryNotifications($doc);
            return;
        }

        $days = $doc->days_remaining;
        if ($days === null || $days > 30) {
            $this->resolveStaleExpiryNotifications($doc);
            return;
        }

        $this->syncMilestoneForActiveDoc($doc);
    }

    /**
     * Upsert the exact current expiry milestone for a single active document.
     * - Resolves superseded earlier milestones (e.g., 15_DAYS when now EXPIRED) so alerts never pile up.
     * - Re-opens a previously resolved milestone if a stopped document is resumed.
     * Returns true if a brand-new notification row was inserted.
     */
    protected function syncMilestoneForActiveDoc(VaultDocument $doc): bool
    {
        $days = $doc->days_remaining;
        if ($days === null || $days > 30) {
            return false;
        }

        $milestone = $this->resolveMilestone($days);
        if ($milestone === null) {
            return false;
        }

        [$milestoneKey, $type, $priority, $headline] = $milestone;
        $version = max(1, (int) ($doc->current_version ?: 1));
        $expiryStr = $doc->expiry_date->format('d M Y');
        $catName = $doc->category?->name ?? 'Company Vault';
        $safeTitle = Str::limit("{$headline}: {$doc->title}", 195, '...');
        $safeDocName = Str::limit($doc->title, 180, '');
        $message = "{$doc->title} ({$catName}, v{$version}) — {$doc->days_remaining_label}. Expiry date: {$expiryStr}.";

        // Resolve superseded expiry milestones for this document so only the active milestone remains open
        VaultNotification::where('vault_document_id', $doc->id)
            ->whereIn('type', [VaultNotification::TYPE_EXPIRING_SOON, VaultNotification::TYPE_EXPIRED])
            ->where('is_resolved', false)
            ->where(function ($q) use ($version, $milestoneKey) {
                $q->where('version_number', '!=', $version)
                    ->orWhere('milestone_key', '!=', $milestoneKey);
            })
            ->update([
                'is_resolved' => true,
                'resolved_at' => now(),
            ]);

        $existing = VaultNotification::where('vault_document_id', $doc->id)
            ->where('version_number', $version)
            ->where('milestone_key', $milestoneKey)
            ->first();

        if ($existing) {
            $dirty = false;
            if ($existing->is_resolved) {
                $existing->is_resolved = false;
                $existing->resolved_at = null;
                $dirty = true;
            }
            if ($existing->days_remaining_snapshot !== $days) {
                $existing->days_remaining_snapshot = $days;
                $existing->message = $message;
                $dirty = true;
            }
            if ($existing->title !== $safeTitle) {
                $existing->title = $safeTitle;
                $dirty = true;
            }
            if ($dirty) {
                $existing->save();
            }

            return false;
        }

        try {
            VaultNotification::create([
                'vault_document_id' => $doc->id,
                'vault_category_id' => $doc->vault_category_id,
                'version_number' => $version,
                'type' => $type,
                'milestone_key' => $milestoneKey,
                'priority' => $priority,
                'title' => $safeTitle,
                'document_name' => $safeDocName,
                'category_name' => Str::limit($catName, 100, ''),
                'message' => $message,
                'expiry_date_snapshot' => $doc->expiry_date,
                'days_remaining_snapshot' => $days,
                'is_resolved' => false,
            ]);

            return true;
        } catch (QueryException $e) {
            // Concurrent milestone check hit unique constraint — safely ignore duplicate
            return false;
        }
    }

    public function resolveStaleExpiryNotifications(VaultDocument $doc): void
    {
        VaultNotification::where('vault_document_id', $doc->id)
            ->whereIn('type', [VaultNotification::TYPE_EXPIRING_SOON, VaultNotification::TYPE_EXPIRED])
            ->where('is_resolved', false)
            ->update([
                'is_resolved' => true,
                'resolved_at' => now(),
            ]);
    }

    public function recordUploadNotification(VaultDocument $doc, ?int $actorId = null): VaultNotification
    {
        $catName = $doc->category?->name ?? 'Company Vault';

        return VaultNotification::create([
            'vault_document_id' => $doc->id,
            'vault_category_id' => $doc->vault_category_id,
            'version_number' => max(1, (int) ($doc->current_version ?: 1)),
            'type' => VaultNotification::TYPE_NEW_UPLOAD,
            'milestone_key' => null,
            'priority' => 'LOW',
            'title' => Str::limit("New Document Uploaded: {$doc->title}", 195, '...'),
            'document_name' => Str::limit($doc->title, 180, ''),
            'category_name' => Str::limit($catName, 100, ''),
            'message' => "{$doc->title} (v{$doc->current_version}) was uploaded to {$catName}.",
            'expiry_date_snapshot' => $doc->expiry_date,
            'days_remaining_snapshot' => $doc->days_remaining,
            'is_resolved' => false,
            'created_by' => $actorId,
        ]);
    }

    public function recordUpdateNotification(VaultDocument $doc, int $versionNumber, ?int $actorId = null): VaultNotification
    {
        $catName = $doc->category?->name ?? 'Company Vault';

        return VaultNotification::create([
            'vault_document_id' => $doc->id,
            'vault_category_id' => $doc->vault_category_id,
            'version_number' => $versionNumber,
            'type' => VaultNotification::TYPE_UPDATED,
            'milestone_key' => null,
            'priority' => 'MEDIUM',
            'title' => Str::limit("Document Updated to v{$versionNumber}: {$doc->title}", 195, '...'),
            'document_name' => Str::limit($doc->title, 180, ''),
            'category_name' => Str::limit($catName, 100, ''),
            'message' => "{$doc->title} in {$catName} was updated to version v{$versionNumber}. Previous version archived.",
            'expiry_date_snapshot' => $doc->expiry_date,
            'days_remaining_snapshot' => $doc->days_remaining,
            'is_resolved' => false,
            'created_by' => $actorId,
        ]);
    }

    public function recordRenewalNotification(VaultDocument $doc, int $versionNumber, ?int $actorId = null): VaultNotification
    {
        $catName = $doc->category?->name ?? 'Insurance';
        $expStr = $doc->expiry_date ? $doc->expiry_date->format('d M Y') : 'Permanent';

        return VaultNotification::create([
            'vault_document_id' => $doc->id,
            'vault_category_id' => $doc->vault_category_id,
            'version_number' => $versionNumber,
            'type' => VaultNotification::TYPE_RENEWED,
            'milestone_key' => null,
            'priority' => 'MEDIUM',
            'title' => Str::limit("Policy Renewed (v{$versionNumber}): {$doc->title}", 195, '...'),
            'document_name' => Str::limit($doc->title, 180, ''),
            'category_name' => Str::limit($catName, 100, ''),
            'message' => "{$doc->title} ({$catName}) renewed to v{$versionNumber}. New expiry date: {$expStr}.",
            'expiry_date_snapshot' => $doc->expiry_date,
            'days_remaining_snapshot' => $doc->days_remaining,
            'is_resolved' => false,
            'created_by' => $actorId,
        ]);
    }

    public function recordStoppedNotification(VaultDocument $doc, ?string $reason = null, ?int $actorId = null): VaultNotification
    {
        $catName = $doc->category?->name ?? 'Company Vault';
        $kind = $doc->is_insurance ? 'Policy' : 'Document';
        $suffix = $reason ? " Reason: {$reason}." : '';

        return VaultNotification::create([
            'vault_document_id' => $doc->id,
            'vault_category_id' => $doc->vault_category_id,
            'version_number' => max(1, (int) ($doc->current_version ?: 1)),
            'type' => VaultNotification::TYPE_UPDATED,
            'milestone_key' => null,
            'priority' => 'LOW',
            'title' => Str::limit("{$kind} Stopped: {$doc->title}", 195, '...'),
            'document_name' => Str::limit($doc->title, 180, ''),
            'category_name' => Str::limit($catName, 100, ''),
            'message' => "{$doc->title} ({$catName}) was marked as stopped. Future expiry reminders are disabled while history remains preserved.{$suffix}",
            'expiry_date_snapshot' => $doc->expiry_date,
            'days_remaining_snapshot' => null,
            'is_resolved' => false,
            'created_by' => $actorId,
        ]);
    }

    public function unreadCountForUser(?int $userId): int
    {
        if (! $userId) {
            return VaultNotification::where('is_resolved', false)->count();
        }

        return VaultNotification::where('is_resolved', false)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $userId))
            ->count();
    }

    public function markAsRead(int $notificationId, int $userId): bool
    {
        $exists = VaultNotification::where('id', $notificationId)->exists();
        if (! $exists) {
            return false;
        }

        DB::table('vault_notification_reads')->insertOrIgnore([
            'vault_notification_id' => $notificationId,
            'user_id' => $userId,
            'read_at' => now(),
        ]);

        return true;
    }

    public function markAllAsRead(int $userId): int
    {
        $unreadIds = VaultNotification::where('is_resolved', false)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $userId))
            ->pluck('id');

        if ($unreadIds->isEmpty()) {
            return 0;
        }

        $now = now();
        $rows = $unreadIds->map(fn ($id) => [
            'vault_notification_id' => $id,
            'user_id' => $userId,
            'read_at' => $now,
        ])->all();

        DB::table('vault_notification_reads')->insertOrIgnore($rows);

        return count($rows);
    }

    /**
     * @return array{0:string,1:string,2:string,3:string}|null
     */
    protected function resolveMilestone(int $days): ?array
    {
        if ($days < 0) {
            return ['AFTER_EXPIRY', VaultNotification::TYPE_EXPIRED, 'CRITICAL', 'Document Expired'];
        }
        if ($days === 0) {
            return ['ON_EXPIRY', VaultNotification::TYPE_EXPIRED, 'CRITICAL', 'Expires Today'];
        }
        if ($days <= 3) {
            return ['3_DAYS', VaultNotification::TYPE_EXPIRING_SOON, 'CRITICAL', 'Expiring in 3 Days'];
        }
        if ($days <= 7) {
            return ['7_DAYS', VaultNotification::TYPE_EXPIRING_SOON, 'HIGH', 'Expiring in 7 Days'];
        }
        if ($days <= 15) {
            return ['15_DAYS', VaultNotification::TYPE_EXPIRING_SOON, 'HIGH', 'Expiring in 15 Days'];
        }
        if ($days <= 30) {
            return ['30_DAYS', VaultNotification::TYPE_EXPIRING_SOON, 'MEDIUM', 'Expiring in 30 Days'];
        }

        return null;
    }
}
