<?php

namespace App\Console\Commands;

use App\Models\TransactionBill;
use Illuminate\Console\Command;

class SyncBillBackups extends Command
{
    protected $signature = 'bills:sync-backups';
    protected $description = 'Synchronize cashier bill files bidirectionally between disk and MySQL transaction_bill_backups table.';

    public function handle(): int
    {
        $backedUp = 0;
        $healed = 0;
        $missing = 0;

        $bills = TransactionBill::orderBy('id')->get();
        foreach ($bills as $bill) {
            if (empty($bill->file_path)) {
                continue;
            }

            $hadDiskDirect = TransactionBill::findExistingDiskFileOnly($bill->file_path);
            $resolved = TransactionBill::resolveDiskPath($bill->file_path, $bill->id);

            if ($resolved && file_exists($resolved)) {
                if (!$hadDiskDirect) {
                    $healed++;
                }
                $rawBytes = @file_get_contents($resolved);
                if ($rawBytes !== false && strlen($rawBytes) >= 10) {
                    if (TransactionBill::storeDbBackup($bill->file_path, $rawBytes, $bill->id, $bill->transaction_id, $bill->mime_type)) {
                        $backedUp++;
                    }
                }
            } else {
                $missing++;
            }
        }

        $this->info("Bill Backup Sync Complete: {$backedUp} synced to DB/disk, {$healed} self-healed from DB, {$missing} historical files missing on disk.");
        return self::SUCCESS;
    }
}
