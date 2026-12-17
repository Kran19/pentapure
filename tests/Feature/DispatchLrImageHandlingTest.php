<?php

namespace Tests\Feature;

use App\Http\Controllers\DispatchController;
use App\Models\Company;
use App\Models\DispatchLog;
use App\Models\DispatchLogItem;
use App\Models\DispatchLrBackup;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Transporter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DispatchLrImageHandlingTest extends TestCase
{
    use RefreshDatabase;

    protected User $subAdmin;
    protected Order $order;
    protected OrderItem $orderItem;
    protected array $createdLrPaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->subAdmin = User::create([
            'name' => 'STOCK & LR 920',
            'email' => 'stocklr920@example.com',
            'password' => 'password123',
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => ['dispatch_history', 'dispatch_action', 'edit_dispatch_action', 'edit_dispatch_history'],
        ]);

        $company = Company::create([
            'name' => 'KWALITY THAI FOODS PRIVATE LIMITED',
            'contact' => '+91 9988776655',
            'address' => 'Gujarat',
        ]);

        $transporter = Transporter::create([
            'name' => 'SHREE RAJESHWARI TRANSPORT',
            'contact' => '+91 8877665544',
        ]);

        $product = Product::create([
            'name' => 'DEHYDRATED PINK ONION POWDER',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'is_active' => true,
        ]);

        Location::create(['name' => 'AC ROOM']);

        $this->order = Order::create([
            'created_by' => $this->subAdmin->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 80000,
            'status' => 'CLOSED',
            'dispatch_status' => 'DONE',
        ]);

        $this->orderItem = OrderItem::create([
            'order_id' => $this->order->id,
            'product_id' => $product->id,
            'grade' => 'NONE',
            'quantity' => 800,
            'price' => 100,
            'dispatched_qty' => 800,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdLrPaths as $rp) {
            DispatchController::deletePhysicalLrCopies($rp, true);
        }
        parent::tearDown();
    }

    protected function samplePngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    protected function samplePngDataUrl(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    }

    protected function subAdminSession(): array
    {
        return [
            'auth_user' => $this->subAdmin->toArray(),
        ];
    }

    public function test_missing_legacy_lr_shows_clean_ui_recovers_on_upload_and_self_heals_from_mysql_backup(): void
    {
        $log = DispatchLog::create([
            'order_id' => $this->order->id,
            'user_id' => $this->subAdmin->id,
            'lr_image_path' => 'lr_images/LR_nonexistent_legacy_test_file.jpg',
        ]);

        DispatchLogItem::create([
            'dispatch_log_id' => $log->id,
            'order_item_id' => $this->orderItem->id,
            'quantity' => 800,
        ]);

        // 1. History page renders clean upload prompt + Restore Old LRs button without broken <img>
        $historyResp = $this->withSession($this->subAdminSession())
            ->get('/sub_admin/dispatch/history');

        $historyResp->assertStatus(200);
        $historyResp->assertSee('LR FILE MISSING');
        $historyResp->assertSee('Restore Old LRs (1)');
        $historyResp->assertDontSee('/dispatch/view-lr/' . $log->id);

        // 2. Upload LR via Sub Admin saves to disk AND dispatch_lr_backups in MySQL
        $uploadResp = $this->withSession($this->subAdminSession())
            ->postJson('/sub_admin/dispatch/update-lr', [
                'log_id' => $log->id,
                'lr_image' => $this->samplePngDataUrl(),
            ]);

        $uploadResp->assertStatus(200)->assertJson(['success' => true]);

        $log->refresh();
        $this->createdLrPaths[] = $log->lr_image_path;
        $basename = basename($log->lr_image_path);

        $this->assertDatabaseHas('dispatch_lr_backups', [
            'file_name' => $basename,
            'dispatch_log_id' => $log->id,
        ]);

        // 3. Simulate a complete server disk wipe (delete all physical copies, keep MySQL backup)
        DispatchController::deletePhysicalLrCopies($log->lr_image_path, false);
        $this->assertNull(DispatchController::findExistingDiskFileOnly($log->lr_image_path));

        // 4. Visiting Dispatch History automatically self-heals the physical .jpg file from MySQL!
        $healedHistory = $this->withSession($this->subAdminSession())
            ->get('/sub_admin/dispatch/history');

        $healedHistory->assertStatus(200);
        $healedHistory->assertSee('LR UPLOADED');
        $healedHistory->assertDontSee('LR FILE MISSING');
        $this->assertNotNull(DispatchController::findExistingDiskFileOnly($log->lr_image_path));

        // 5. Streaming and downloading both return 200 OK
        $this->withSession($this->subAdminSession())
            ->get('/sub_admin/dispatch/view-lr/' . $log->id)
            ->assertStatus(200);

        $this->withSession($this->subAdminSession())
            ->get('/sub_admin/dispatch/download-lr/' . $log->id)
            ->assertStatus(200);
    }

    public function test_bulk_zip_restore_and_clear_missing_lr_work_properly(): void
    {
        $targetFilename = 'LR_test_zip_restore_order3.jpg';
        $targetRelPath = 'lr_images/' . $targetFilename;
        $this->createdLrPaths[] = $targetRelPath;
        DispatchController::deletePhysicalLrCopies($targetRelPath, true);

        $log = DispatchLog::create([
            'order_id' => $this->order->id,
            'user_id' => $this->subAdmin->id,
            'lr_image_path' => $targetRelPath,
        ]);

        DispatchLogItem::create([
            'dispatch_log_id' => $log->id,
            'order_item_id' => $this->orderItem->id,
            'quantity' => 800,
        ]);

        // Build an in-memory ZIP mimicking hPanel backup structure (public_html/lr_images/LR_...)
        $tmpZipPath = storage_path('app/test_lr_backup_' . uniqid() . '.zip');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmpZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('public_html/lr_images/' . $targetFilename, $this->samplePngBytes());
        $zip->close();

        $uploadedZip = new UploadedFile($tmpZipPath, 'lr_images_backup.zip', 'application/zip', null, true);

        $restoreResp = $this->withSession($this->subAdminSession())
            ->post('/sub_admin/dispatch/restore-lr-archive', [
                'files' => [$uploadedZip],
            ], ['Accept' => 'application/json']);

        @unlink($tmpZipPath);

        $restoreResp->assertStatus(200)->assertJson([
            'success' => true,
            'restored_count' => 1,
        ]);

        $this->assertNotNull(DispatchController::findExistingDiskFileOnly($targetRelPath));
        $this->assertTrue(DispatchLrBackup::where('file_name', $targetFilename)->exists());

        // Also test clearMissingLR on a genuinely unrecoverable record
        $log2 = DispatchLog::create([
            'order_id' => $this->order->id,
            'user_id' => $this->subAdmin->id,
            'lr_image_path' => 'lr_images/LR_unrecoverable_old.jpg',
        ]);

        $clearResp = $this->withSession($this->subAdminSession())
            ->postJson('/sub_admin/dispatch/clear-missing-lr/' . $log2->id);

        $clearResp->assertStatus(200)->assertJson(['success' => true]);
        $this->assertNull($log2->fresh()->lr_image_path);
    }

    public function test_auto_recover_and_dispatch_log_id_backup_restore_even_when_path_was_cleared(): void
    {
        $targetFilename = 'LR_log_id_heal_' . uniqid() . '.jpg';
        $targetRelPath = 'lr_images/' . $targetFilename;
        $this->createdLrPaths[] = $targetRelPath;

        $log = DispatchLog::create([
            'order_id'      => $this->order->id,
            'user_id'       => $this->subAdmin->id,
            'lr_image_path' => null,
        ]);

        DispatchLrBackup::create([
            'dispatch_log_id' => $log->id,
            'file_name'       => $targetFilename,
            'file_path'       => $targetRelPath,
            'mime_type'       => 'image/png',
            'image_base64'    => base64_encode($this->samplePngBytes()),
        ]);

        // 1. Visiting dispatch history heals log->lr_image_path from dispatch_log_id backup automatically
        $resp = $this->withSession($this->subAdminSession())->get('/sub_admin/dispatch/history');
        $resp->assertStatus(200);
        $resp->assertSee('LR UPLOADED');
        $this->assertEquals($targetRelPath, $log->fresh()->lr_image_path);
        $this->assertNotNull(DispatchController::findExistingDiskFileOnly($targetRelPath));

        // 2. Streaming and downloading work
        $this->withSession($this->subAdminSession())->get('/sub_admin/dispatch/view-lr/' . $log->id)->assertStatus(200);
        $this->withSession($this->subAdminSession())->get('/sub_admin/dispatch/download-lr/' . $log->id)->assertStatus(200);

        // 3. Inline data URI inside lr_image_path is never split on commas and resolves cleanly
        $logInline = DispatchLog::create([
            'order_id'      => $this->order->id,
            'user_id'       => $this->subAdmin->id,
            'lr_image_path' => $this->samplePngDataUrl(),
        ]);
        $paths = DispatchController::getLrImagePaths($logInline);
        $this->assertCount(1, $paths);
        $resolved = DispatchController::resolveLocalFilePath($paths[0], (int) $logInline->id);
        $this->assertNotNull($resolved);
        $logInline->refresh();
        if ($logInline->lr_image_path) {
            $this->createdLrPaths[] = $logInline->lr_image_path;
        }
    }

    protected function samplePdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    }

    protected function samplePdfDataUrl(): string
    {
        return 'data:application/pdf;base64,' . base64_encode($this->samplePdfBytes());
    }

    public function test_dispatch_action_supports_pdf_lr_upload_preview_and_all_downloads(): void
    {
        $dispatchUser = User::create([
            'name' => 'Dispatch PDF Tester',
            'email' => 'dispatchpdf@example.com',
            'password' => 'password123',
            'role' => 'DISPATCH',
            'status' => 'ACTIVE',
        ]);
        $admin = User::create([
            'name' => 'Admin PDF Tester',
            'email' => 'adminpdf@example.com',
            'password' => 'password123',
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);
        $salesUser = User::create([
            'name' => 'Sales PDF Tester',
            'email' => 'salespdf@example.com',
            'password' => 'password123',
            'role' => 'SALES',
            'status' => 'ACTIVE',
        ]);

        $company = Company::create(['name' => 'PDF Foods Pvt Ltd']);
        $transporter = Transporter::create(['name' => 'PDF Express']);
        $product = Product::create([
            'name' => 'Garlick Powder Fine',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'is_active' => true,
        ]);
        $loc = Location::create(['name' => 'PDF BAY']);
        \App\Models\Stock::create([
            'product_id' => $product->id,
            'user_id' => $dispatchUser->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'location_id' => $loc->id,
            'quantity' => 500,
            'transaction_type' => 'IN',
        ]);

        $order = Order::create([
            'created_by' => $salesUser->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 25000,
            'status' => 'OPEN',
            'dispatch_status' => 'PENDING',
        ]);
        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'grade' => 'NONE',
            'quantity' => 200,
            'price' => 125,
            'dispatched_qty' => 0,
        ]);

        $dispatchSession = ['auth_user' => $dispatchUser->toArray()];
        $adminSession = ['auth_user' => $admin->toArray()];
        $salesSession = ['auth_user' => $salesUser->toArray()];

        // 1. /dispatch/action page exposes PDF upload, preview controls, and inline PDF runtime fallback
        $actionPage = $this->withSession($dispatchSession)->get('/dispatch/action');
        $actionPage->assertStatus(200);
        $actionPage->assertSee('Choose Photo / PDF');
        $actionPage->assertSee('application/pdf');
        $actionPage->assertSee('lr-pdf-badge');
        $actionPage->assertSee('previewSelectedDispatchLR');
        $actionPage->assertSee('_lrPdfReady');
        $this->assertStringNotContainsString(
            'Only JPG, JPEG, PNG, and WEBP images are allowed.',
            (string) file_get_contents(public_path('js/app.js'))
        );

        // 2. Spoofed non-image/non-PDF payload is rejected cleanly
        $badResp = $this->withSession($dispatchSession)->postJson('/dispatch/action', [
            'order_id' => $order->id,
            'items' => [['order_item_id' => $orderItem->id, 'quantity' => 50]],
            'lr_image' => 'data:application/pdf;base64,' . base64_encode('<script>alert(1)</script>notapdf'),
        ]);
        $badResp->assertStatus(422);

        // 3. Round 1 dispatch via /dispatch/action with PDF LR
        $respPdf = $this->withSession($dispatchSession)->postJson('/dispatch/action', [
            'order_id' => $order->id,
            'transporter_id' => $transporter->id,
            'lr_no' => 'LRPDF01',
            'items' => [[
                'order_item_id' => $orderItem->id,
                'quantity' => 100,
                'location_splits' => [[
                    'location_key' => 'PDF BAY',
                    'dispatch_location_qty' => 100,
                ]],
            ]],
            'lr_image' => $this->samplePdfDataUrl(),
        ]);
        $respPdf->assertStatus(200)->assertJson(['success' => true]);

        $log1 = DispatchLog::where('order_id', $order->id)->latest('id')->first();
        $this->assertNotNull($log1);
        $this->assertStringEndsWith('.pdf', strtolower((string) $log1->lr_image_path));
        $this->createdLrPaths[] = $log1->lr_image_path;

        $this->assertDatabaseHas('dispatch_lr_backups', [
            'dispatch_log_id' => $log1->id,
            'mime_type' => 'application/pdf',
        ]);

        // 4. Streaming & downloading the PDF LR return exact PDF Content-Type and .pdf filename
        $viewResp = $this->withSession($dispatchSession)->get('/dispatch/view-lr/' . $log1->id);
        $viewResp->assertStatus(200);
        $this->assertStringContainsString('application/pdf', strtolower((string) $viewResp->headers->get('content-type')));

        $dlResp = $this->withSession($dispatchSession)->get('/dispatch/download-lr/' . $log1->id);
        $dlResp->assertStatus(200);
        $this->assertStringContainsString('.pdf', strtolower((string) $dlResp->headers->get('content-disposition')));

        // 5. Round 2 partial dispatch with PNG image, plus multipart PDF test via update-lr
        $respImg = $this->withSession($dispatchSession)->postJson('/dispatch/action', [
            'order_id' => $order->id,
            'transporter_id' => $transporter->id,
            'lr_no' => 'LRIMG02',
            'items' => [[
                'order_item_id' => $orderItem->id,
                'quantity' => 100,
                'location_splits' => [[
                    'location_key' => 'PDF BAY',
                    'dispatch_location_qty' => 100,
                ]],
            ]],
            'lr_image' => $this->samplePngDataUrl(),
        ]);
        $respImg->assertStatus(200)->assertJson(['success' => true]);
        $log2 = DispatchLog::where('order_id', $order->id)->where('id', '!=', $log1->id)->latest('id')->first();
        $this->assertNotNull($log2);
        $this->createdLrPaths[] = $log2->lr_image_path;

        // 6. Dispatch History, Admin Dispatch Activity, and Sales History all render PDF LR cleanly with viewLrCopy + download links
        $dispHist = $this->withSession($dispatchSession)->get('/dispatch/history');
        $dispHist->assertStatus(200);
        $dispHist->assertSee('PDF LR Document');
        $dispHist->assertSee('app.viewLrCopy');
        $dispHist->assertSee('/dispatch/download-multiple-lr?order_id=' . $order->id);

        $adminAct = $this->withSession($adminSession)->get('/admin/dispatch-activity');
        $adminAct->assertStatus(200);
        $adminAct->assertSee('PDF LR Document');
        $adminAct->assertSee('View PDF');
        $adminAct->assertSee('/admin/dispatch/download-lr/' . $log1->id);
        $adminAct->assertSee('/admin/dispatch/download-multiple-lr?order_id=' . $order->id);

        $salesHist = $this->withSession($salesSession)->get('/sales/history');
        $salesHist->assertStatus(200);
        $salesHist->assertSee('PDF LR Document');
        $salesHist->assertSee('/sales/dispatch/download-lr/' . $log1->id);

        // 7. Multi-LR ZIP download bundles both PDF and image files cleanly
        $zipResp = $this->withSession($dispatchSession)->get('/dispatch/download-multiple-lr?order_id=' . $order->id);
        $zipResp->assertStatus(200);
        $zipPath = $zipResp->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);
        $entryNames = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryNames[] = strtolower((string) $zip->getNameIndex($i));
        }
        $zip->close();
        $this->assertCount(2, $entryNames);
        $this->assertTrue(collect($entryNames)->contains(fn($n) => str_ends_with($n, '.pdf')));
        $this->assertTrue(collect($entryNames)->contains(fn($n) => str_ends_with($n, '.png') || str_ends_with($n, '.jpg')));

        // 8. Also test disk wipe self-heal + streaming/download for PDF from MySQL dispatch_lr_backups
        DispatchController::deletePhysicalLrCopies($log1->lr_image_path, false);
        $this->assertNull(DispatchController::findExistingDiskFileOnly($log1->lr_image_path));
        $healedView = $this->withSession($adminSession)->get('/admin/dispatch/view-lr/' . $log1->id);
        $healedView->assertStatus(200);
        $this->assertStringContainsString('application/pdf', strtolower((string) $healedView->headers->get('content-type')));

        // 9. Multipart file upload via update-lr (lr_file PDF) & .pdf restore inside .zip archive
        $pdfUpload = UploadedFile::fake()->createWithContent('waybill_lr.pdf', $this->samplePdfBytes());
        $multipartResp = $this->withSession($dispatchSession)->post('/dispatch/update-lr', [
            'log_id' => $log2->id,
            'lr_file' => $pdfUpload,
        ], ['Accept' => 'application/json']);
        $multipartResp->assertStatus(200)->assertJson(['success' => true]);
        $log2->refresh();
        $this->createdLrPaths[] = $log2->lr_image_path;
        $this->assertStringEndsWith('.pdf', strtolower((string) $log2->lr_image_path));

        // 10. ZIP restore accepts LR_*.pdf files too
        $restorePdfName = 'LR_restore_pdf_' . uniqid() . '.pdf';
        $restorePdfRel = 'lr_images/' . $restorePdfName;
        $this->createdLrPaths[] = $restorePdfRel;
        $logMissingPdf = DispatchLog::create([
            'order_id' => $order->id,
            'user_id' => $dispatchUser->id,
            'lr_image_path' => $restorePdfRel,
        ]);
        $tmpPdfZip = storage_path('app/test_lr_pdf_backup_' . uniqid() . '.zip');
        $pdfZip = new \ZipArchive();
        $this->assertTrue($pdfZip->open($tmpPdfZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $pdfZip->addFromString('public_html/lr_images/' . $restorePdfName, $this->samplePdfBytes());
        $pdfZip->close();
        $uploadedPdfZip = new UploadedFile($tmpPdfZip, 'lr_pdf_backup.zip', 'application/zip', null, true);
        $restorePdfResp = $this->withSession($adminSession)->post('/admin/dispatch/restore-lr-archive', [
            'files' => [$uploadedPdfZip],
        ], ['Accept' => 'application/json']);
        @unlink($tmpPdfZip);
        $restorePdfResp->assertStatus(200)->assertJson(['success' => true, 'restored_count' => 1]);
        $this->assertNotNull(DispatchController::findExistingDiskFileOnly($restorePdfRel));
        $this->assertDatabaseHas('dispatch_lr_backups', [
            'dispatch_log_id' => $logMissingPdf->id,
            'file_name' => $restorePdfName,
            'mime_type' => 'application/pdf',
        ]);
    }
}
