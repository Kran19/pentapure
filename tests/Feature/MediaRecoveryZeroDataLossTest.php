<?php

namespace Tests\Feature;

use App\Http\Controllers\DispatchController;
use App\Models\Company;
use App\Models\DispatchLog;
use App\Models\DispatchLrBackup;
use App\Models\Order;
use App\Models\Transaction;
use App\Models\TransactionBill;
use App\Models\TransactionBillBackup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaRecoveryZeroDataLossTest extends TestCase
{
    use RefreshDatabase;

    protected array $cleanupFiles = [];
    protected array $cleanupLrPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanupFiles as $file) {
            if (@is_file($file)) {
                @unlink($file);
            }
        }
        foreach ($this->cleanupLrPaths as $rp) {
            DispatchController::deletePhysicalLrCopies($rp, true);
        }
        TransactionBill::resetBillResolutionCaches();
        DispatchController::resetLrResolutionCaches();
        parent::tearDown();
    }

    protected function samplePngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    protected function createAdmin(): User
    {
        return User::create([
            'name'     => 'Primary Admin',
            'username' => 'admin_media_test',
            'email'    => 'admin_media_test@example.com',
            'password' => 'password123',
            'role'     => 'ADMIN',
            'status'   => 'ACTIVE',
        ]);
    }

    public function test_auto_recover_bills_heals_missing_disk_bill_from_mysql_backup_with_zero_data_loss(): void
    {
        Storage::fake('public');
        TransactionBill::resetBillResolutionCaches();

        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $tx = Transaction::create([
            'user_id'    => $admin->id,
            'type'       => 'OUT',
            'amount'     => 1450.00,
            'category'   => 'transport',
            'note'       => 'Freight expense with bill',
            'created_at' => now(),
        ]);

        $relPath = "bills/{$tx->id}/lost_bill_mysql_01.png";
        $bill = TransactionBill::create([
            'transaction_id' => $tx->id,
            'file_path'      => $relPath,
            'file_type'      => 'image',
            'original_name'  => 'freight_receipt.png',
            'mime_type'      => 'image/png',
            'file_size'      => strlen($this->samplePngBytes()),
        ]);

        // Only MySQL backup exists — disk file was wiped!
        TransactionBill::storeDbBackup($relPath, $this->samplePngBytes(), $bill->id, $tx->id, 'image/png');
        $this->assertFalse(Storage::disk('public')->exists($relPath));
        $this->assertNull(TransactionBill::findExistingDiskFileOnly($relPath, $tx->id));

        // Clicking Recover Bills on /admin/cashier-overview heals it from MySQL!
        $resp = $this->withSession($session)->postJson('/admin/cashier/auto-recover-bills');
        $resp->assertStatus(200)
            ->assertJson([
                'success'      => true,
                'recovered'    => 1,
                'healedFromDb' => 1,
                'stillMissing' => 0,
            ]);

        $this->assertTrue(Storage::disk('public')->exists($relPath));

        // Viewing bill streams the actual PNG (not the missing SVG)
        $viewResp = $this->withSession($session)->get("/admin/cashier/bill/{$bill->id}/view");
        $viewResp->assertStatus(200);
        $this->assertStringContainsString('image/png', (string) $viewResp->headers->get('Content-Type'));
    }

    public function test_restore_bill_archive_zip_restores_missing_bills_to_disk_and_mysql_and_blocks_view_only(): void
    {
        Storage::fake('public');
        TransactionBill::resetBillResolutionCaches();

        $admin = $this->createAdmin();
        $adminSession = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $viewOnlyMulti = User::create([
            'name'        => 'View Only Auditor',
            'username'    => 'multi_view_bill',
            'email'       => 'multi_view_bill@example.com',
            'password'    => 'password123',
            'role'        => 'MULTI_USER',
            'status'      => 'ACTIVE',
            'permissions' => ['view_admin_cashier_overview'],
        ]);
        $viewOnlySession = [
            'auth_user' => [
                'id'          => $viewOnlyMulti->id,
                'name'        => $viewOnlyMulti->name,
                'role'        => 'MULTI_USER',
                'permissions' => $viewOnlyMulti->permissions,
            ],
        ];

        $tx = Transaction::create([
            'user_id'    => $admin->id,
            'type'       => 'OUT',
            'amount'     => 2900.00,
            'category'   => 'office',
            'note'       => 'Historical bill needing ZIP restore',
            'created_at' => now(),
        ]);

        $fileName = 'uniq_bill_zip_restore_881.png';
        $relPath = "bills/{$tx->id}/{$fileName}";
        $bill = TransactionBill::create([
            'transaction_id' => $tx->id,
            'file_path'      => $relPath,
            'file_type'      => 'image',
            'original_name'  => 'supplier_bill.png',
            'mime_type'      => 'image/png',
            'file_size'      => strlen($this->samplePngBytes()),
        ]);

        // Ensure Cashier Overview keeps header Restore Bill Backup button without showing the missing-files alert banner
        $overviewResp = $this->withSession($adminSession)->get('/admin/cashier-overview');
        $overviewResp->assertStatus(200);
        $overviewResp->assertSee('Restore Bill Backup');
        $overviewResp->assertDontSee('missing from server storage');

        // Build a ZIP mimicking Hostinger File Backup structure + one invalid fake PHP file that must be rejected
        $tmpZip = storage_path('framework/testing/test_bills_backup_' . uniqid() . '.zip');
        $this->cleanupFiles[] = $tmpZip;
        @mkdir(dirname($tmpZip), 0775, true);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString("pentapure/storage/app/public/bills/{$tx->id}/{$fileName}", $this->samplePngBytes());
        $zip->addFromString("pentapure/storage/app/public/bills/{$tx->id}/evil.php", '<?php echo "hacked"; ?>');
        $zip->close();

        // View-Only user MUST be blocked with 403 on JSON/AJAX upload and must not restore anything
        $blockedZip = new UploadedFile($tmpZip, 'hostinger_bills.zip', 'application/zip', null, true);
        $this->withSession($viewOnlySession)
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/multi_user/cashier/restore-bill-archive', ['files' => [$blockedZip]])
            ->assertStatus(403);
        $this->assertFalse(Storage::disk('public')->exists($relPath));

        // Admin restores ZIP successfully
        $uploadedZip = new UploadedFile($tmpZip, 'hostinger_bills.zip', 'application/zip', null, true);
        $restoreResp = $this->withSession($adminSession)
            ->post('/admin/cashier/restore-bill-archive', ['files' => [$uploadedZip]]);

        $restoreResp->assertStatus(200)
            ->assertJson([
                'success'        => true,
                'restored_count' => 1,
            ]);

        $this->assertTrue(Storage::disk('public')->exists($relPath));
        $this->assertFalse(Storage::disk('public')->exists("bills/{$tx->id}/evil.php"));
        $this->assertDatabaseHas('transaction_bill_backups', [
            'transaction_bill_id' => $bill->id,
            'file_path'           => $relPath,
        ]);

        // Cashier Overview banner disappears once all bills are healthy
        $healthyOverview = $this->withSession($adminSession)->get('/admin/cashier-overview');
        $healthyOverview->assertStatus(200);
        $healthyOverview->assertDontSee('missing from server storage');
    }

    public function test_unlinked_lr_mysql_backup_and_media_recover_all_command_restore_both_bills_and_lrs(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        // 1. Setup missing LR with ONLY an unlinked dispatch_lr_backups row (dispatch_log_id = null)
        $company = Company::create(['name' => 'Test Spice Export']);
        $order = Order::create([
            'created_by'      => $admin->id,
            'company_id'      => $company->id,
            'total'           => 50000,
            'status'          => 'APPROVED',
            'dispatch_status' => 'DONE',
        ]);

        $lrName = 'LR_recover_all_test_' . uniqid() . '.png';
        $lrRel = 'lr_images/' . $lrName;
        $this->cleanupLrPaths[] = $lrRel;
        DispatchController::deletePhysicalLrCopies($lrRel, true);

        $log = DispatchLog::create([
            'order_id'      => $order->id,
            'user_id'       => $admin->id,
            'lr_image_path' => $lrRel,
        ]);

        DispatchLrBackup::create([
            'dispatch_log_id' => null,
            'file_name'       => $lrName,
            'file_path'       => $lrRel,
            'mime_type'       => 'image/png',
            'image_base64'    => base64_encode($this->samplePngBytes()),
        ]);

        // 2. Setup missing Cashbook Bill recovered via --from-dir external backup folder
        $tx = Transaction::create([
            'user_id'    => $admin->id,
            'type'       => 'OUT',
            'amount'     => 750.00,
            'category'   => 'fuel',
            'note'       => 'Diesel bill from backup folder',
            'created_at' => now(),
        ]);
        $billName = 'diesel_recover_' . uniqid() . '.png';
        $billRel = "bills/{$tx->id}/{$billName}";
        $bill = TransactionBill::create([
            'transaction_id' => $tx->id,
            'file_path'      => $billRel,
            'file_type'      => 'image',
            'original_name'  => 'diesel.png',
            'mime_type'      => 'image/png',
            'file_size'      => strlen($this->samplePngBytes()),
        ]);

        $externalBackupDir = storage_path('framework/testing/ext_backup_' . uniqid() . '/nested/bills/' . $tx->id);
        @mkdir($externalBackupDir, 0775, true);
        $extFile = $externalBackupDir . DIRECTORY_SEPARATOR . $billName;
        file_put_contents($extFile, $this->samplePngBytes());
        $this->cleanupFiles[] = $extFile;
        $this->cleanupFiles[] = storage_path('app/public/' . $billRel);
        $this->cleanupFiles[] = storage_path('app/bills_vault/' . $billRel);

        // Run unified zero-data-loss recovery command
        $exitCode = Artisan::call('media:recover-all', ['--from-dir' => dirname($externalBackupDir, 2)]);
        $this->assertSame(0, $exitCode);

        // Verify LR was restored to disk + linked + renders on /admin/dispatch-activity
        $this->assertNotNull(DispatchController::findExistingDiskFileOnly($lrRel));
        $actResp = $this->withSession($session)->get('/admin/dispatch-activity');
        $actResp->assertStatus(200);
        $actResp->assertSee('View LR Copy');
        $actResp->assertDontSee('LR MISSING');

        // Verify Bill was restored to storage/app/public + bills_vault + MySQL transaction_bill_backups
        $this->assertFileExists(storage_path('app/public/' . $billRel));
        $this->assertFileExists(storage_path('app/bills_vault/' . $billRel));
        $this->assertDatabaseHas('transaction_bill_backups', [
            'transaction_bill_id' => $bill->id,
            'file_path'           => $billRel,
        ]);
    }
}
