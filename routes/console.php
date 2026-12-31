<?php

use App\Services\VaultReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('vault:send-expiry-reminders {--force : Re-send even if reminded in the last 24 hours}', function (VaultReminderService $service) {
    $stats = $service->dispatchDueReminders(force: (bool) $this->option('force'));
    $this->info("Vault reminders checked: {$stats['checked']}, notified: {$stats['notified_documents']}, recipients: {$stats['recipients']}");
})->purpose('Send document expiry and renewal reminder alerts to Admin and Vault Hub users');

Schedule::command('vault:send-expiry-reminders')->dailyAt('09:00')->timezone('Asia/Kolkata');
