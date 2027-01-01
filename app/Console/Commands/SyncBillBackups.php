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
        TransactionBill::resetBillResolutionCaches();

        $backedUp = 0;
        $healed = 0;
        $missing = 0;

        $bills = TransactionBill::orderBy('id')->get();
        foreach ($bills as $bill) {
            if (empty($bill->file_path)) {
                continue;
            }

            $rel = TransactionBill::normalizeRelativePath($bill->file_path);
            if ($rel === '') {
                continue;
            }

            $hadDiskDirect = TransactionBill::findExistingDiskFileOnly($rel, $bill->transaction_id);
            $resolved = TransactionBill::resolveDiskPath($rel, $bill->id, $bill->transaction_id);

            if ($resolved && @file_exists($resolved)) {
                if (!$hadDiskDirect) {
                    $healed++;
                }
                $rawBytes = @file_get_contents($resolved);
                if ($rawBytes !== false && strlen($rawBytes) >= 10) {
                    TransactionBill::writeBinaryToBillDirectories($rel, $rawBytes);
                    if (TransactionBill::storeDbBackup($rel, $rawBytes, $bill->id, $bill->transaction_id, $bill->mime_type)) {
                        $backedUp++;
                    }
                }
            } else {
                $missing++;
            }
        }

        $this->info("Bill Backup Sync Complete: {$backedUp} synced to DB/disk/vault, {$healed} self-healed from DB, {$missing} historical files missing on disk.");
        return self::SUCCESS;
    }
}
