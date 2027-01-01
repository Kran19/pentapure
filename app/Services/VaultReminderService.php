<?php

namespace App\Services;

use App\Models\User;
use App\Models\VaultDocument;
use App\Notifications\GeneralNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

class VaultReminderService
{
    public function __construct(
        protected VaultNotificationService $notificationService,
    ) {
    }

    /**
     * Sync deduplicated Company Vault milestone notifications (30/15/7/3/0/expired)
     * and optionally notify active Admin/Vault Hub users via database notifications.
     *
     * @return array{checked:int,notified_documents:int,recipients:int,vault_notifications_created:int}
     */
    public function dispatchDueReminders(bool $force = false, ?int $triggeredBy = null): array
    {
        $sync = $this->notificationService->syncExpiryMilestones();

        $cutoff = Carbon::now()->subHours(24);
        $query = VaultDocument::with('category')
            ->needsAttention(VaultDocument::EXPIRING_SOON_DAYS)
            ->orderBy('expiry_date');

        if (! $force) {
            $query->where(function ($q) use ($cutoff) {
                $q->whereNull('last_reminded_at')
                    ->orWhere('last_reminded_at', '<', $cutoff);
            });
        }

        $dueDocuments = $query->get();
        $recipients = User::where('status', 'ACTIVE')
            ->whereIn('role', ['ADMIN', 'VAULT_HUB'])
            ->get();

        $notifiedDocs = 0;
        $now = Carbon::now();

        foreach ($dueDocuments as $doc) {
            $isExpired = $doc->computed_status === 'EXPIRED';
            $title = $isExpired
                ? "Document Expired: {$doc->title}"
                : "Renewal Due Soon: {$doc->title}";

            $expiryFormatted = $doc->expiry_date ? $doc->expiry_date->format('d M Y') : 'N/A';
            $catName = $doc->category?->name ?? 'Company Vault';
            $message = "{$doc->title} [{$catName}] — {$doc->days_remaining_label}. Expiry Date: {$expiryFormatted}.";

            if ($recipients->isNotEmpty()) {
                Notification::send(
                    $recipients,
                    new GeneralNotification($title, $message, $isExpired ? 'danger' : 'warning')
                );
            }

            $doc->last_reminded_at = $now;
            $doc->save();
            $notifiedDocs++;
        }

        return [
            'checked' => $sync['checked'],
            'notified_documents' => $notifiedDocs,
            'recipients' => $recipients->count(),
            'vault_notifications_created' => $sync['created'],
        ];
    }
}
