<?php

namespace App\Console\Commands;

use App\Http\Controllers\DispatchController;
use App\Models\DispatchLog;
use Illuminate\Console\Command;

class SyncLrBackups extends Command
{
    protected $signature = 'lr:sync-backups';
    protected $description = 'Synchronize LR images bidirectionally between disk folders and MySQL dispatch_lr_backups table.';

    public function handle(): int
    {
        DispatchController::resetLrResolutionCaches();

        $backedUp = 0;
        $healed = 0;
        $missing = 0;

        $logQuery = DispatchLog::orderBy('id');
        if (\Illuminate\Support\Facades\Schema::hasTable('dispatch_lr_backups')) {
            $backedLogIds = \App\Models\DispatchLrBackup::whereNotNull('dispatch_log_id')
                ->pluck('dispatch_log_id')
                ->filter()
                ->unique()
                ->all();
            $logQuery->where(function ($q) use ($backedLogIds) {
                $q->whereNotNull('lr_image_path');
                if (!empty($backedLogIds)) {
                    $q->orWhereIn('id', $backedLogIds);
                }
            });
        } else {
            $logQuery->whereNotNull('lr_image_path');
        }

        $logs = $logQuery->get();
        foreach ($logs as $log) {
            $paths = DispatchController::getLrImagePaths($log);
            if (empty($paths) && empty($log->lr_type) && \Illuminate\Support\Facades\Schema::hasTable('dispatch_lr_backups')) {
                $dbBkp = \App\Models\DispatchLrBackup::where('dispatch_log_id', $log->id)->first();
                if ($dbBkp) {
                    $rel = $dbBkp->file_path ?: ('lr_images/' . $dbBkp->file_name);
                    $paths = [$rel];
                    $log->lr_image_path = $rel;
                    $log->saveQuietly();
                }
            }

            foreach ($paths as $rp) {
                // resolveLocalFilePath automatically self-heals from DB if missing on disk!
                $hadDiskDirect = DispatchController::findExistingDiskFileOnly($rp);
                $resolved = DispatchController::resolveLocalFilePath($rp, (int) $log->id);

                if ($resolved && @file_exists($resolved)) {
                    if (!$hadDiskDirect) {
                        $healed++;
                    }
                    $rawBytes = @file_get_contents($resolved);
                    if ($rawBytes && strlen($rawBytes) >= 20) {
                        DispatchController::writeBinaryToLrDirectories(basename($rp) ?: basename($resolved), $rawBytes);
                        if (DispatchController::storeLrDbBackup($rp, $rawBytes, $log->id)) {
                            $backedUp++;
                        }
                    }
                } else {
                    $missing++;
                }
            }
        }

        $this->info("LR Backup Sync Complete: {$backedUp} synced to DB/disk/vault, {$healed} self-healed from DB, {$missing} historical files missing.");
        return self::SUCCESS;
    }
}
