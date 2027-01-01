<?php

namespace App\Console\Commands;

use App\Http\Controllers\DispatchController;
use App\Models\DispatchLog;
use App\Models\DispatchLrBackup;
use App\Models\TransactionBill;
use App\Models\TransactionBillBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class RecoverAllMediaCommand extends Command
{
    protected $signature = 'media:recover-all {--from-dir= : Optional extra backup directory to scan (e.g. extracted Hostinger backup folder)}';
    protected $description = 'Zero-data-loss recovery & permanent sync of ALL Cashbook Bill images and Dispatch LR images across disk, vault, web roots, and MySQL backups.';

    public function handle(): int
    {
        $this->info('==========================================================');
        $this->info('  PENTAPURE ZERO-DATA-LOSS MEDIA RECOVERY (BILLS + LRs)  ');
        $this->info('==========================================================');

        $extraDir = trim((string) $this->option('from-dir'));
        $extraRoots = [];
        if ($extraDir !== '' && @is_dir($extraDir)) {
            $extraRoots[] = $extraDir;
            $this->line("Scanning additional backup directory: <comment>{$extraDir}</comment>");
        }

        TransactionBill::resetBillResolutionCaches();
        DispatchController::resetLrResolutionCaches();

        // ── 1. CASHBOOK BILLS RECOVERY ─────────────────────────────────────
        $this->newLine();
        $this->info('[1/3] Recovering & Syncing Cashbook Bill Images...');

        $billTotal = 0;
        $billAlreadyOk = 0;
        $billFromDb = 0;
        $billFromDisk = 0;
        $billMissing = [];

        $billDbCount = Schema::hasTable('transaction_bill_backups') ? TransactionBillBackup::count() : 0;
        $bills = TransactionBill::orderBy('id')->get();
        $billTotal = $bills->count();
        $this->line("  DB records: {$billTotal} transaction_bills | {$billDbCount} transaction_bill_backups");

        foreach ($bills as $bill) {
            $rel = TransactionBill::normalizeRelativePath($bill->file_path);
            if ($rel === '') {
                continue;
            }

            $primaryDest = storage_path('app/public/' . $rel);
            if (@is_file($primaryDest) && @filesize($primaryDest) >= 10) {
                $rawBytes = @file_get_contents($primaryDest);
                if ($rawBytes !== false && strlen($rawBytes) >= 10) {
                    TransactionBill::writeBinaryToBillDirectories($rel, $rawBytes);
                    TransactionBill::storeDbBackup($rel, $rawBytes, $bill->id, $bill->transaction_id, $bill->mime_type);
                }
                $billAlreadyOk++;
                continue;
            }

            // Try MySQL backup first
            $healed = TransactionBill::selfHealFromDb($rel, $bill->id, $bill->transaction_id);
            if ($healed && @is_file($healed) && @filesize($healed) >= 10) {
                $billFromDb++;
                continue;
            }

            // Try server roots + extraDir
            $found = TransactionBill::findExistingDiskFileOnly($rel, $bill->transaction_id);
            if (!$found && !empty($extraRoots)) {
                $found = TransactionBill::lookupBasenameInBillDirectories($rel, $bill->transaction_id, $extraRoots);
            }
            if ($found && @is_file($found) && @filesize($found) >= 10) {
                $rawBytes = @file_get_contents($found);
                if ($rawBytes !== false && strlen($rawBytes) >= 10 && TransactionBill::writeBinaryToBillDirectories($rel, $rawBytes) > 0) {
                    TransactionBill::storeDbBackup($rel, $rawBytes, $bill->id, $bill->transaction_id, $bill->mime_type);
                    $billFromDisk++;
                    continue;
                }
            }

            $billMissing[] = "Bill #{$bill->id} (Tx #{$bill->transaction_id}): {$rel}";
        }

        $this->line("  Bills OK: <info>{$billAlreadyOk}</info> | Restored from MySQL: <info>{$billFromDb}</info> | Recovered from Disk: <info>{$billFromDisk}</info> | Missing: <comment>" . count($billMissing) . "</comment>");

        // ── 2. DISPATCH LR IMAGES RECOVERY ─────────────────────────────────
        $this->newLine();
        $this->info('[2/3] Recovering & Syncing Dispatch LR Images...');

        $lrDbCount = Schema::hasTable('dispatch_lr_backups') ? DispatchLrBackup::count() : 0;
        $lrTotal = 0;
        $lrAlreadyOk = 0;
        $lrFromDb = 0;
        $lrFromDisk = 0;
        $lrMissing = [];

        $extraLrMap = [];
        if (!empty($extraRoots)) {
            $queue = [[$extraDir, 0]];
            $visited = [];
            while (!empty($queue)) {
                [$dir, $depth] = array_shift($queue);
                $real = @realpath($dir) ?: $dir;
                if (isset($visited[$real])) {
                    continue;
                }
                $visited[$real] = true;
                foreach (@scandir($dir) ?: [] as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $full = $dir . DIRECTORY_SEPARATOR . $entry;
                    if (@is_dir($full) && $depth < 6) {
                        $queue[] = [$full, $depth + 1];
                    } elseif (@is_file($full) && @filesize($full) >= 20) {
                        $extraLrMap[strtolower($entry)] = $full;
                    }
                }
            }
        }

        $logQuery = DispatchLog::orderBy('id');
        if (Schema::hasTable('dispatch_lr_backups')) {
            $backedIds = DispatchLrBackup::whereNotNull('dispatch_log_id')
                ->pluck('dispatch_log_id')
                ->filter()
                ->unique()
                ->all();
            $logQuery->where(function ($q) use ($backedIds) {
                $q->whereNotNull('lr_image_path');
                if (!empty($backedIds)) {
                    $q->orWhereIn('id', $backedIds);
                }
            });
        } else {
            $logQuery->whereNotNull('lr_image_path');
        }

        $logs = $logQuery->get();
        $this->line("  DB records: {$logs->count()} dispatch_logs with LR | {$lrDbCount} dispatch_lr_backups");

        foreach ($logs as $log) {
            $paths = DispatchController::getLrImagePaths($log);
            if (empty($paths) && empty($log->lr_type) && Schema::hasTable('dispatch_lr_backups')) {
                $dbBkp = DispatchLrBackup::where('dispatch_log_id', $log->id)->first();
                if ($dbBkp) {
                    $rel = $dbBkp->file_path ?: ('lr_images/' . $dbBkp->file_name);
                    $paths = [$rel];
                    $log->lr_image_path = $rel;
                    $log->saveQuietly();
                }
            }

            foreach ($paths as $rp) {
                $lrTotal++;
                $hadDirect = DispatchController::findExistingDiskFileOnly($rp);
                $resolved = DispatchController::resolveLocalFilePath($rp, (int) $log->id);

                if (!$resolved && !empty($extraLrMap)) {
                    $base = basename(str_replace('\\', '/', preg_replace('/[?#].*$/', '', $rp) ?? $rp));
                    $foundExtra = $extraLrMap[strtolower($base)] ?? null;
                    if ($foundExtra && @is_file($foundExtra)) {
                        $rawExtra = @file_get_contents($foundExtra);
                        if ($rawExtra !== false && strlen($rawExtra) >= 20 && DispatchController::writeBinaryToLrDirectories($base, $rawExtra) > 0) {
                            DispatchController::storeLrDbBackup($rp, $rawExtra, (int) $log->id);
                            DispatchController::resetLrResolutionCaches();
                            $resolved = DispatchController::findExistingDiskFileOnly($rp);
                        }
                    }
                }

                if ($resolved && @file_exists($resolved)) {
                    $raw = @file_get_contents($resolved);
                    if ($raw !== false && strlen($raw) >= 20) {
                        $base = basename(str_replace('\\', '/', preg_replace('/[?#].*$/', '', $rp) ?? $rp)) ?: basename($resolved);
                        DispatchController::writeBinaryToLrDirectories($base, $raw);
                        DispatchController::storeLrDbBackup($rp, $raw, (int) $log->id);
                    }
                    if (!$hadDirect) {
                        if (!empty($extraLrMap)) {
                            $lrFromDisk++;
                        } else {
                            $lrFromDb++;
                        }
                    } else {
                        $lrAlreadyOk++;
                    }
                } else {
                    $lrMissing[] = "DispatchLog #{$log->id} (Order #{$log->order_id}): {$rp}";
                }
            }
        }

        $this->line("  LRs OK: <info>{$lrAlreadyOk}</info> | Restored from MySQL/Vault: <info>{$lrFromDb}</info> | Recovered from Extra Dir: <info>{$lrFromDisk}</info> | Missing: <comment>" . count($lrMissing) . "</comment>");

        // ── 3. STORAGE SYMLINK SAFETY CHECK ────────────────────────────────
        $this->newLine();
        $this->info('[3/3] Verifying Web-Root Storage Symlinks (Non-Destructive)...');
        foreach ([public_path(), base_path('../public_html'), base_path('../domains/pentapureadmin.in/public_html')] as $webRoot) {
            if (!@is_dir($webRoot)) {
                continue;
            }
            $linkPath = rtrim($webRoot, '/\\') . DIRECTORY_SEPARATOR . 'storage';
            if (@is_link($linkPath)) {
                $this->line("  [OK] Symlink exists: {$linkPath}");
            } elseif (!@file_exists($linkPath)) {
                if (@symlink(storage_path('app/public'), $linkPath)) {
                    $this->info("  [CREATED] Symlink: {$linkPath} -> " . storage_path('app/public'));
                }
            } else {
                $this->warn("  [SKIPPED] Real directory exists at {$linkPath} (not deleted to prevent data loss).");
            }
        }

        if (!empty($billMissing)) {
            $this->newLine();
            $this->warn('Still Missing Bill Files (' . count($billMissing) . '):');
            foreach (array_slice($billMissing, 0, 20) as $m) {
                $this->line('  - ' . $m);
            }
        }
        if (!empty($lrMissing)) {
            $this->newLine();
            $this->warn('Still Missing LR Files (' . count($lrMissing) . '):');
            foreach (array_slice($lrMissing, 0, 20) as $m) {
                $this->line('  - ' . $m);
            }
        }

        $this->newLine();
        $this->info('Zero-data-loss media recovery finished.');
        return self::SUCCESS;
    }
}
