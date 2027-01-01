<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\TransactionBill;

class FindBillsCommand extends Command
{
    protected $signature = 'cashier:find-bills';
    protected $description = 'Search the entire server for old bill image files and restore them';

    public function handle()
    {
        $this->info("=== Searching for Cashbook Bill Images (MySQL Backups + Server Disk) ===");

        TransactionBill::resetBillResolutionCaches();

        $bills = TransactionBill::orderBy('id')->get();
        $total = $bills->count();

        if ($total === 0) {
            $this->warn("No bill records found in database.");
            return self::SUCCESS;
        }

        $this->line("Database has <comment>{$total}</comment> bill records to verify/recover.");

        $recoveredFromDb = 0;
        $recoveredFromDisk = 0;
        $alreadyOk = 0;
        $stillMissing = 0;

        foreach ($bills as $bill) {
            $expectedRel = TransactionBill::normalizeRelativePath($bill->file_path);
            if ($expectedRel === '') {
                continue;
            }

            $primaryDest = storage_path('app/public/' . $expectedRel);
            if (@is_file($primaryDest) && @filesize($primaryDest) >= 10) {
                $rawBytes = @file_get_contents($primaryDest);
                if ($rawBytes !== false && strlen($rawBytes) >= 10) {
                    TransactionBill::writeBinaryToBillDirectories($expectedRel, $rawBytes);
                    TransactionBill::storeDbBackup($expectedRel, $rawBytes, $bill->id, $bill->transaction_id, $bill->mime_type);
                }
                $alreadyOk++;
                $this->line("  [OK] ID #{$bill->id}: {$expectedRel}");
                continue;
            }

            // 1. Try self-healing from MySQL transaction_bill_backups first
            $healed = TransactionBill::selfHealFromDb($expectedRel, $bill->id, $bill->transaction_id);
            if ($healed && @is_file($healed) && @filesize($healed) >= 10) {
                $recoveredFromDb++;
                $this->info("  [RESTORED FROM MYSQL] ID #{$bill->id}: {$expectedRel}");
                continue;
            }

            // 2. Search across dynamic server roots, vaults, web roots, and deep backup folders
            $foundSource = TransactionBill::findExistingDiskFileOnly($expectedRel, $bill->transaction_id);
            if ($foundSource && @is_file($foundSource) && @filesize($foundSource) >= 10) {
                $rawBytes = @file_get_contents($foundSource);
                if ($rawBytes !== false && strlen($rawBytes) >= 10 && TransactionBill::writeBinaryToBillDirectories($expectedRel, $rawBytes) > 0) {
                    TransactionBill::storeDbBackup($expectedRel, $rawBytes, $bill->id, $bill->transaction_id, $bill->mime_type);
                    $recoveredFromDisk++;
                    $this->info("  [RECOVERED FROM DISK] ID #{$bill->id}: {$foundSource} -> {$expectedRel}");
                    continue;
                }
            }

            $stillMissing++;
            $this->error("  [MISSING] ID #{$bill->id} (Tx #{$bill->transaction_id}): {$expectedRel} ({$bill->original_name})");
        }

        $this->newLine();
        $this->info("=== Summary ===");
        $this->line("  Already in place:     <info>{$alreadyOk}</info>");
        $this->line("  Restored from MySQL:  <info>{$recoveredFromDb}</info>");
        $this->line("  Recovered from disk:  <info>{$recoveredFromDisk}</info>");
        $this->line("  Still missing:        <error>{$stillMissing}</error>");

        // Safely ensure storage symlinks without overwriting real directories
        foreach ([base_path('../public_html'), base_path('../domains/pentapureadmin.in/public_html')] as $webRoot) {
            $linkPath = $webRoot . '/storage';
            if (@is_dir($webRoot) && !@file_exists($linkPath) && !@is_link($linkPath)) {
                @symlink(storage_path('app/public'), $linkPath);
                $this->info("Created symlink: {$linkPath} -> " . storage_path('app/public'));
            }
        }

        if ($stillMissing > 0) {
            $this->newLine();
            $this->warn("=== HOW TO RESTORE REMAINING {$stillMissing} MISSING BILL FILE(S) WITH ZERO DATA LOSS ===");
            $this->line("1. Open Hostinger hPanel -> Websites -> pentapureadmin.in -> Files -> Backups -> File Backups (DO NOT restore Database Backup!).");
            $this->line("2. Select the latest date BEFORE the files disappeared.");
            $this->line("3. Download or restore ONLY the `bills` folder (`pentapure/storage/app/public/bills` or `public_html/storage/bills`).");
            $this->line("4. Either run `php artisan media:recover-all` via SSH OR upload the downloaded ZIP directly on /admin/cashier-overview -> 'Restore Bill Backup'.");
        } else {
            $this->info("All bill images are restored and synced permanently to disk, vault, and MySQL!");
        }

        return self::SUCCESS;
    }
}
