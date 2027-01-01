<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DispatchLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Transporter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDispatchActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function createAdmin(): User
    {
        return User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => 'ADMIN',
            'branch' => 'Main Branch',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_admin_dispatch_activity_renders_card_layout_and_status_tabs(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $company = Company::create(['name' => 'Earth Expo', 'address' => 'Some address']);
        $transporter = Transporter::create(['name' => 'New Truck', 'phone' => '1234567890']);
        $product = Product::create([
            'name' => 'Dehydrated Garlic Powder',
            'type' => 'FINISHED',
            'unit' => 'kg',
            'is_active' => true,
        ]);

        $order = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 3693202.00,
            'status' => 'APPROVED',
            'dispatch_status' => 'PENDING',
            'date' => now()->toDateTimeString(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'grade' => 'GOLD',
            'quantity' => 450.00,
            'dispatched_qty' => 0.00,
            'price' => 100.00,
        ]);

        $response = $this->withSession($session)->get('/admin/dispatch-activity');

        $response->assertStatus(200);
        $response->assertSee('ORDER #' . $order->id . ' - EARTH EXPO');
        $response->assertSee('NEW TRUCK');
        $response->assertSee('SALES BY:');
        $response->assertSee('₹3,693,202.00');
        $response->assertSee('Order PDF');
        $response->assertSee('/admin/sales/order/pdf/' . $order->id);
        $response->assertSee('Pending');
        $response->assertSee('Partial');
        $response->assertSee('All');
        $response->assertSee('Fully Dispatched');
        $response->assertSee('(FG)');
        $response->assertSee('ORDER:');
        $response->assertSee('450 kg');
        $response->assertSee('border: 1.5px solid #000000 !important;', false);
        $response->assertSee('border:1.5px solid #000000;', false);
    }

    public function test_admin_dispatch_activity_status_filtering(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $company = Company::create(['name' => 'Alpha Corp']);
        $transporter = Transporter::create(['name' => 'Express Cargo']);

        $pendingOrder = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 1000.00,
            'status' => 'APPROVED',
            'dispatch_status' => 'PENDING',
        ]);

        $partialOrder = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 2000.00,
            'status' => 'APPROVED',
            'dispatch_status' => 'PARTIAL',
        ]);

        // Filter Pending
        $resPending = $this->withSession($session)->get('/admin/dispatch-activity?status=PENDING');
        $resPending->assertStatus(200);
        $resPending->assertSee('ORDER #' . $pendingOrder->id . ' - ALPHA CORP');
        $resPending->assertDontSee('ORDER #' . $partialOrder->id . ' - ALPHA CORP');

        // Filter Partial
        $resPartial = $this->withSession($session)->get('/admin/dispatch-activity?status=PARTIAL');
        $resPartial->assertStatus(200);
        $resPartial->assertSee('ORDER #' . $partialOrder->id . ' - ALPHA CORP');
        $resPartial->assertDontSee('ORDER #' . $pendingOrder->id . ' - ALPHA CORP');
    }

    public function test_admin_dispatch_activity_search_filtering(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $companyA = Company::create(['name' => 'Zeta Logistics']);
        $companyB = Company::create(['name' => 'Beta Food']);

        $orderA = Order::create([
            'created_by' => $admin->id,
            'company_id' => $companyA->id,
            'total' => 500.00,
            'status' => 'APPROVED',
            'dispatch_status' => 'PENDING',
        ]);

        $orderB = Order::create([
            'created_by' => $admin->id,
            'company_id' => $companyB->id,
            'total' => 800.00,
            'status' => 'APPROVED',
            'dispatch_status' => 'PENDING',
        ]);

        $res = $this->withSession($session)->get('/admin/dispatch-activity?q=Zeta');
        $res->assertStatus(200);
        $res->assertSee('ORDER #' . $orderA->id . ' - ZETA LOGISTICS');
        $res->assertDontSee('ORDER #' . $orderB->id . ' - BETA FOOD');
    }

    public function test_admin_dispatch_activity_displays_sales_note(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $company = Company::create(['name' => 'Gamma Spices']);
        $order = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'total' => 1500.00,
            'status' => 'APPROVED',
            'dispatch_status' => 'PENDING',
            'notes' => 'Deliver before noon with fragile handling',
        ]);

        $res = $this->withSession($session)->get('/admin/dispatch-activity?status=ALL&q=&date_from=&date_to=');
        $res->assertStatus(200);
        $res->assertSee('Sales Note');
        $res->assertSee('Deliver before noon with fragile handling');
    }

    public function test_admin_dispatch_activity_displays_due_date(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $company = Company::create(['name' => 'Omega Foods']);
        $order = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'total' => 2500.00,
            'status' => 'APPROVED',
            'dispatch_status' => 'PENDING',
            'due_date' => '2026-10-15',
        ]);

        $res = $this->withSession($session)->get('/admin/dispatch-activity');
        $res->assertStatus(200);
        $res->assertSee('EXPECTED DELIVERY DATE:');
        $res->assertSee('15 Oct 2026');
    }

    public function test_admin_dispatch_activity_displays_cancelled_badge_and_filters_cancelled_orders(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $company = Company::create(['name' => 'Delta Exports']);

        $activeOrder = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'total' => 1200.00,
            'status' => 'APPROVED',
            'dispatch_status' => 'PENDING',
        ]);

        $cancelledOrder = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'total' => 3400.00,
            'status' => 'CANCELLED',
            'dispatch_status' => 'PENDING',
        ]);

        // 1. ALL view shows both orders and displays CANCELLED badge on the cancelled order
        $resAll = $this->withSession($session)->get('/admin/dispatch-activity');
        $resAll->assertStatus(200);
        $resAll->assertSee('ORDER #' . $activeOrder->id . ' - DELTA EXPORTS');
        $resAll->assertSee('ORDER #' . $cancelledOrder->id . ' - DELTA EXPORTS');
        $resAll->assertSee('CANCELLED');

        // 2. Filter status=CANCELLED only shows the cancelled order
        $resCancelled = $this->withSession($session)->get('/admin/dispatch-activity?status=CANCELLED');
        $resCancelled->assertStatus(200);
        $resCancelled->assertSee('ORDER #' . $cancelledOrder->id . ' - DELTA EXPORTS');
        $resCancelled->assertDontSee('ORDER #' . $activeOrder->id . ' - DELTA EXPORTS');

        // 3. Filter status=PENDING excludes the cancelled order
        $resPending = $this->withSession($session)->get('/admin/dispatch-activity?status=PENDING');
        $resPending->assertStatus(200);
        $resPending->assertSee('ORDER #' . $activeOrder->id . ' - DELTA EXPORTS');
        $resPending->assertDontSee('ORDER #' . $cancelledOrder->id . ' - DELTA EXPORTS');
    }

    public function test_admin_dispatch_activity_shows_all_lr_images_across_rounds_and_recovers_backups(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];
        $company = Company::create(['name' => 'Jalaram Gruh Udyog']);
        $transporter = Transporter::create(['name' => 'Bhavna Roadways']);
        $product = Product::create(['name' => 'Tomato Powder SD', 'type' => 'FINISHED', 'unit' => 'kg', 'is_active' => true]);

        $order = Order::create([
            'created_by'      => $admin->id,
            'company_id'      => $company->id,
            'transporter_id'  => $transporter->id,
            'total'           => 23500.00,
            'status'          => 'CLOSED',
            'dispatch_status' => 'DONE',
            'date'            => '2026-10-21 10:05:30',
        ]);

        OrderItem::create([
            'order_id'       => $order->id,
            'product_id'     => $product->id,
            'grade'          => 'GOLD',
            'quantity'       => 200,
            'dispatched_qty' => 200,
            'price'          => 117.50,
        ]);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $lrPath1 = 'lr_images/test_act_round1_a.jpg';
        $lrPath2 = 'lr_images/test_act_round1_b.jpg';
        $lrPathVault = 'lr_images/LR_CaseVault_ActTest.jpg';
        $lrPathDb = 'lr_images/LR_ActDbRecoverTest.jpg';
        $cleanupPaths = [$lrPath1, $lrPath2, $lrPathVault, $lrPathDb];

        try {
            \App\Http\Controllers\DispatchController::writeBinaryToLrDirectories(basename($lrPath1), $pngBytes);
            \App\Http\Controllers\DispatchController::writeBinaryToLrDirectories(basename($lrPath2), $pngBytes);

            // Put vault file strictly inside storage/app/lr_vault with lowercase filename on Linux/case-insensitive match
            $vaultDir = storage_path('app/lr_vault');
            if (!file_exists($vaultDir)) {
                @mkdir($vaultDir, 0775, true);
            }
            file_put_contents($vaultDir . DIRECTORY_SEPARATOR . strtolower(basename($lrPathVault)), $pngBytes);

            // Put DB-only backup (no physical file on disk)
            \App\Models\DispatchLrBackup::create([
                'file_name'    => basename($lrPathDb),
                'file_path'    => $lrPathDb,
                'mime_type'    => 'image/png',
                'image_base64' => base64_encode($pngBytes),
            ]);

            // Round 1: JSON array of 2 LR images
            $log1 = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $admin->id,
                'transporter_id' => $transporter->id,
                'lr_image_path'  => json_encode([$lrPath1, $lrPath2]),
                'lr_no'          => 'LR-R1',
                'created_at'     => '2026-10-22 10:00:00',
            ]);

            // Round 2: vault/case-mismatched LR image
            $log2 = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $admin->id,
                'transporter_id' => $transporter->id,
                'lr_image_path'  => $lrPathVault,
                'lr_no'          => 'LR-R2',
                'created_at'     => '2026-10-22 15:00:00',
            ]);

            // Round 3: DB-backed LR image
            $log3 = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $admin->id,
                'transporter_id' => $transporter->id,
                'lr_image_path'  => $lrPathDb,
                'lr_no'          => 'LR-R3',
                'created_at'     => '2026-10-23 11:00:00',
            ]);

            // Round 4 (LATEST): dispatched without uploading a new LR (lr_image_path = null)
            DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $admin->id,
                'transporter_id' => $transporter->id,
                'lr_image_path'  => null,
                'created_at'     => '2026-10-23 12:21:00',
            ]);

            // Round 5 (query-string dirty path + superseded missing legacy path): ?v=999 stripped safely & valid LRs suppress false missing alert
            $lrPathQueryDirty = 'lr_images/test_act_query_dirty.jpg?v=999';
            $cleanupPaths[] = $lrPathQueryDirty;
            \App\Http\Controllers\DispatchController::writeBinaryToLrDirectories('test_act_query_dirty.jpg', $pngBytes);
            DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $admin->id,
                'transporter_id' => $transporter->id,
                'lr_image_path'  => $lrPathQueryDirty,
                'lr_no'          => 'LR-R5',
                'created_at'     => '2026-10-23 13:00:00',
            ]);
            DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $admin->id,
                'transporter_id' => $transporter->id,
                'lr_image_path'  => 'lr_images/LR_superseded_missing.jpg',
                'created_at'     => '2026-10-21 09:00:00',
            ]);

            $response = $this->withSession($session)->get('/admin/dispatch-activity');
            $response->assertStatus(200);
            $html = $response->getContent();

            // Must show ALL 5 valid LR images (never LR File Missing when order has valid LR images)
            $this->assertStringContainsString('5 LRs', $html);
            $this->assertStringContainsString('5 Copies', $html);
            $this->assertStringContainsString('/admin/dispatch/view-lr/' . $log1->id . '?idx=0', $html);
            $this->assertStringContainsString('/admin/dispatch/view-lr/' . $log1->id . '?idx=1', $html);
            $this->assertStringContainsString('/admin/dispatch/view-lr/' . $log2->id . '?idx=0', $html);
            $this->assertStringContainsString('/admin/dispatch/view-lr/' . $log3->id . '?idx=0', $html);
            $this->assertStringContainsString('Download All (5) LRs (ZIP)', $html);
            $this->assertStringNotContainsString('LR File Missing on Disk', $html);

            // Auto-recover endpoint works cleanly
            $recoverResp = $this->withSession($session)->postJson('/admin/dispatch/auto-recover-lr');
            $recoverResp->assertStatus(200)->assertJson(['success' => true]);

            // Streaming second image of Round 1 & downloading single idx=1 both return 200 OK
            $this->withSession($session)->get('/admin/dispatch/view-lr/' . $log1->id . '?idx=1')->assertStatus(200);
            $this->withSession($session)->get('/admin/dispatch/download-lr/' . $log1->id . '?idx=1')->assertStatus(200);
            $this->withSession($session)->get('/admin/dispatch/download-multiple-lr?order_id=' . $order->id)->assertStatus(200);

            // View-only Sub-Admin with view_admin_dispatch_activity can view/download LRs, but cannot run auto-recover
            $subViewer = User::create([
                'name'        => 'Activity Viewer',
                'email'       => 'act_viewer@example.com',
                'password'    => 'password123',
                'role'        => 'SUB_ADMIN',
                'status'      => 'ACTIVE',
                'permissions' => ['view_admin_dispatch_activity'],
            ]);
            $subSession = ['auth_user' => $subViewer->toArray()];
            $this->withSession($subSession)->get('/sub_admin/dispatch-activity')->assertStatus(200);
            $this->withSession($subSession)->get('/sub_admin/dispatch/view-lr/' . $log1->id . '?idx=1')->assertStatus(200);
            $this->withSession($subSession)->get('/sub_admin/dispatch/download-lr/' . $log3->id)->assertStatus(200);
            $this->withSession($subSession)->postJson('/sub_admin/dispatch/auto-recover-lr')->assertStatus(403);
        } finally {
            foreach ($cleanupPaths as $cp) {
                \App\Http\Controllers\DispatchController::deletePhysicalLrCopies($cp, true);
            }
            $lowerVault = storage_path('app/lr_vault/' . strtolower(basename($lrPathVault)));
            if (file_exists($lowerVault)) {
                @unlink($lowerVault);
            }
            \App\Http\Controllers\DispatchController::resetLrResolutionCaches();
        }
    }

    public function test_admin_dispatch_activity_smart_search_supports_multi_token_dsp_id_lr_no_and_vehicle(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $companyA = Company::create(['name' => 'Jalaram Gruh Udyog']);
        $companyB = Company::create(['name' => 'Alpha Spices Co']);
        $transporterA = Transporter::create(['name' => 'Bhavna Roadways']);
        $transporterB = Transporter::create(['name' => 'Blue Dart Surface']);
        $prodA = Product::create(['name' => 'Tomato Powder SD', 'type' => 'FINISHED', 'unit' => 'kg', 'is_active' => true]);
        $prodB = Product::create(['name' => 'Cumin Whole', 'type' => 'FINISHED', 'unit' => 'kg', 'is_active' => true]);

        $orderA = Order::create([
            'created_by'      => $admin->id,
            'company_id'      => $companyA->id,
            'transporter_id'  => $transporterA->id,
            'total'           => 25000.00,
            'status'          => 'CLOSED',
            'dispatch_status' => 'DONE',
            'notes'           => 'Karelibagh delivery urgent',
        ]);
        OrderItem::create([
            'order_id'       => $orderA->id,
            'product_id'     => $prodA->id,
            'grade'          => 'GOLD',
            'quantity'       => 100,
            'dispatched_qty' => 100,
            'price'          => 250,
        ]);
        $logA = DispatchLog::create([
            'order_id'       => $orderA->id,
            'user_id'        => $admin->id,
            'transporter_id' => $transporterA->id,
            'lr_no'          => 'LRSMART77',
            'vehicle_no'     => 'GJ01XY7777',
        ]);

        $orderB = Order::create([
            'created_by'      => $admin->id,
            'company_id'      => $companyB->id,
            'transporter_id'  => $transporterB->id,
            'total'           => 12000.00,
            'status'          => 'OPEN',
            'dispatch_status' => 'PENDING',
        ]);
        OrderItem::create([
            'order_id'       => $orderB->id,
            'product_id'     => $prodB->id,
            'grade'          => 'NONE',
            'quantity'       => 50,
            'dispatched_qty' => 0,
            'price'          => 240,
        ]);

        // 1. Page renders normal inline Smart Search bar & Select2 Company dropdown (no floating popup box)
        $page = $this->withSession($session)->get('/admin/dispatch-activity');
        $page->assertStatus(200);
        $page->assertSee('act-smart-search');
        $page->assertSee('Smart Search');
        $page->assertSee('initActCompanySelect2');
        $page->assertSee('getActSmartMatches');
        $page->assertSee('filterActCardsInPlace');
        $page->assertDontSee('act-smart-search-results');
        $page->assertDontSee('onActSmartSearchFocus');

        // 2. Smart Search by "Order #<id>" and "DSP #<logId>"
        $byOrder = $this->withSession($session)->get('/admin/dispatch-activity?q=' . urlencode("Order #{$orderA->id}"));
        $byOrder->assertStatus(200);
        $byOrder->assertSee('ORDER #' . $orderA->id . ' - JALARAM GRUH UDYOG');
        $byOrder->assertDontSee('ORDER #' . $orderB->id . ' - ALPHA SPICES CO');

        $byDsp = $this->withSession($session)->get('/admin/dispatch-activity?q=' . urlencode("DSP #{$logA->id}"));
        $byDsp->assertStatus(200);
        $byDsp->assertSee('ORDER #' . $orderA->id . ' - JALARAM GRUH UDYOG');
        $byDsp->assertDontSee('ORDER #' . $orderB->id . ' - ALPHA SPICES CO');

        // 3. Multi-token search ("jalaram tomato gold"), LR No, and Vehicle No
        $byTokens = $this->withSession($session)->get('/admin/dispatch-activity?q=' . urlencode('jalaram tomato gold'));
        $byTokens->assertStatus(200);
        $byTokens->assertSee('ORDER #' . $orderA->id . ' - JALARAM GRUH UDYOG');
        $byTokens->assertDontSee('ORDER #' . $orderB->id . ' - ALPHA SPICES CO');

        $byLr = $this->withSession($session)->get('/admin/dispatch-activity?q=LRSMART77');
        $byLr->assertStatus(200);
        $byLr->assertSee('ORDER #' . $orderA->id . ' - JALARAM GRUH UDYOG');
        $byLr->assertDontSee('ORDER #' . $orderB->id . ' - ALPHA SPICES CO');

        $byVeh = $this->withSession($session)->get('/admin/dispatch-activity?q=GJ01XY7777');
        $byVeh->assertStatus(200);
        $byVeh->assertSee('ORDER #' . $orderA->id . ' - JALARAM GRUH UDYOG');
        $byVeh->assertDontSee('ORDER #' . $orderB->id . ' - ALPHA SPICES CO');

        // 4. Filtered PDF export works cleanly with Smart Search query
        $pdfRes = $this->withSession($session)->get('/admin/dispatch-activity/pdf?range=all&q=' . urlencode('jalaram tomato gold'));
        $pdfRes->assertStatus(200);
        $pdfRes->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_admin_dispatch_activity_shows_red_lr_pending_badge_with_white_text_when_lr_not_uploaded(): void
    {
        $admin = $this->createAdmin();
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $company = Company::create(['name' => 'Shristi Food Industry']);
        $transporter = Transporter::create(['name' => 'Fast Track Cargo']);
        $product = Product::create(['name' => 'Tomato Powder', 'type' => 'FINISHED', 'unit' => 'kg']);

        // 1. Dispatched order WITHOUT LR file and WITHOUT LR mode -> must show red LR PENDING badge
        $dispatchedNoLr = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 5000,
            'status' => 'CLOSED',
            'dispatch_status' => 'DONE',
        ]);
        OrderItem::create([
            'order_id' => $dispatchedNoLr->id,
            'product_id' => $product->id,
            'grade' => 'A',
            'quantity' => 50,
            'dispatched_qty' => 50,
            'price' => 100,
        ]);
        DispatchLog::create([
            'order_id' => $dispatchedNoLr->id,
            'user_id' => $admin->id,
            'transporter_id' => $transporter->id,
            'lr_image_path' => null,
            'lr_type' => null,
            'notes' => 'Dispatched awaiting LR copy',
        ]);

        // 2. Dispatched order WITH LR delivery mode -> must show OUR EECO and NOT LR PENDING
        $dispatchedWithMode = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 3000,
            'status' => 'CLOSED',
            'dispatch_status' => 'DONE',
        ]);
        OrderItem::create([
            'order_id' => $dispatchedWithMode->id,
            'product_id' => $product->id,
            'grade' => 'A',
            'quantity' => 30,
            'dispatched_qty' => 30,
            'price' => 100,
        ]);
        DispatchLog::create([
            'order_id' => $dispatchedWithMode->id,
            'user_id' => $admin->id,
            'transporter_id' => $transporter->id,
            'lr_image_path' => null,
            'lr_type' => 'OUR_EECO',
        ]);

        // 3. Undispatched OPEN/PENDING order -> must NOT show LR PENDING yet
        $undispatched = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 2000,
            'status' => 'APPROVED',
            'dispatch_status' => 'PENDING',
        ]);
        OrderItem::create([
            'order_id' => $undispatched->id,
            'product_id' => $product->id,
            'grade' => 'A',
            'quantity' => 20,
            'dispatched_qty' => 0,
            'price' => 100,
        ]);

        $res = $this->withSession($session)->get('/admin/dispatch-activity?status=ALL&range=all');
        $res->assertStatus(200);
        $html = $res->getContent();

        $extractCard = function (int $orderId) use ($html): string {
            $start = strpos($html, "data-order-id=\"{$orderId}\"");
            $this->assertNotFalse($start, "Card for order #{$orderId} not found");
            $next = strpos($html, 'data-order-id="', $start + 20);
            return $next !== false ? substr($html, $start, $next - $start) : substr($html, $start);
        };

        $cardNoLr = $extractCard($dispatchedNoLr->id);
        $this->assertStringContainsString('LR PENDING', $cardNoLr);
        $this->assertStringContainsString('background:#dc2626 !important; color:#ffffff !important;', $cardNoLr);

        $cardWithMode = $extractCard($dispatchedWithMode->id);
        $this->assertStringContainsString('OUR EECO', $cardWithMode);
        $this->assertStringNotContainsString('LR PENDING', $cardWithMode);

        $cardUndispatched = $extractCard($undispatched->id);
        $this->assertStringNotContainsString('LR PENDING', $cardUndispatched);
    }
}

