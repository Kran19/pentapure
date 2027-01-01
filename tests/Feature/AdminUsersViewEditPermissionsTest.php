<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DispatchLog;
use App\Models\Grade;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Stock;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUsersViewEditPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::create([
            'name' => 'Master Admin',
            'username' => 'master_admin',
            'phone' => '+91 9898000100',
            'password' => Hash::make('password123'),
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_admin_users_page_renders_you_badge_and_other_user_toggle_switches(): void
    {
        $admin = $this->createAdmin();
        $otherUser = User::create([
            'name' => 'Stock Worker 1',
            'username' => 'stock_w1',
            'phone' => '+91 9898000101',
            'password' => Hash::make('password123'),
            'role' => 'STOCK_MANAGER',
            'status' => 'ACTIVE',
            'permissions' => ['view_stock_manager_home'],
        ]);

        $res = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/users');

        $res->assertStatus(200);
        $html = $res->getContent();
        $this->assertStringContainsString('>YOU<', $html);
        $this->assertStringContainsString('id="status-toggle-' . $otherUser->id . '"', $html);
        $this->assertStringNotContainsString('id="status-toggle-' . $admin->id . '"', $html);
    }

    public function test_admin_can_configure_view_edit_and_clear_all_on_stock_manager_via_admin_users(): void
    {
        $admin = $this->createAdmin();

        // 1. Create STOCK_MANAGER with View-Only Stock + View-Only Action
        $createRes = $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'name' => 'STOCK VIEWER',
                'username' => 'stock_viewer_sm',
                'phone' => '+91 9512049916',
                'role' => 'STOCK_MANAGER',
                'password' => 'secret123',
                'permissions' => ['view_stock_manager_action', 'view_stock_manager_stock'],
            ]);
        $createRes->assertStatus(200)->assertJson(['success' => true]);

        $sm = User::where('username', 'stock_viewer_sm')->firstOrFail();
        $this->assertSame(['view_stock_manager_action', 'view_stock_manager_stock'], $sm->permissions);

        // Hitting /stock_manager/home without view_stock_manager_home redirects to permitted page
        $homeRes = $this->withSession(['auth_user' => $sm->toArray()])
            ->get('/stock_manager/home');
        $homeRes->assertStatus(302);

        // Shared API location helpers MUST still succeed even without stock_manager_home
        $this->withSession(['auth_user' => $sm->toArray()])
            ->getJson('/stock_manager/api/locations')
            ->assertStatus(200);
        $this->withSession(['auth_user' => $sm->toArray()])
            ->getJson('/stock_manager/api/stock/locations?product_id=0')
            ->assertStatus(422); // validation reached, NOT 403 unauthorized

        // 2. Explicitly Clear All permissions on STOCK_MANAGER -> saves [] and revokes module access
        $clearRes = $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'user_id' => $sm->id,
                'name' => 'STOCK VIEWER',
                'username' => 'stock_viewer_sm',
                'phone' => '+91 9512049916',
                'role' => 'STOCK_MANAGER',
                'permissions' => [],
            ]);
        $clearRes->assertStatus(200)->assertJson(['success' => true]);

        $sm->refresh();
        $this->assertSame([], $sm->permissions);

        $this->withSession(['auth_user' => $sm->toArray()])
            ->getJson('/stock_manager/stock')
            ->assertStatus(403);
    }

    public function test_stock_manager_panel_8_modules_enforce_view_vs_edit_strictly_for_both_roles(): void
    {
        Location::firstOrCreate(['name' => 'Main Warehouse']);
        $grade = Grade::create(['name' => 'PRIME A', 'is_active' => true]);
        $product = Product::create([
            'name' => 'AUDIT POWDER',
            'type' => 'RAW',
            'unit' => 'KG',
            'threshold' => 10,
            'is_active' => true,
        ]);

        // View-Only user across all 8 Stock Manager modules
        $smViewer = User::create([
            'name' => 'SM Pure Viewer',
            'username' => 'sm_pure_viewer',
            'phone' => '+91 9898000102',
            'password' => Hash::make('password123'),
            'role' => 'STOCK_MANAGER',
            'status' => 'ACTIVE',
            'permissions' => [
                'view_stock_manager_home',
                'view_stock_manager_action',
                'view_stock_manager_stock',
                'view_stock_manager_po',
                'view_stock_manager_history',
                'view_stock_manager_products',
                'view_stock_manager_grades',
                'view_stock_manager_locations',
            ],
        ]);

        $stockRow = Stock::create([
            'product_id' => $product->id,
            'user_id' => $smViewer->id,
            'location_id' => Location::first()->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 50,
            'transaction_type' => 'IN',
            'notes' => 'Initial note',
        ]);
        $poRow = PurchaseOrder::create([
            'user_id' => $smViewer->id,
            'product_id' => $product->id,
            'quantity' => 25,
            'status' => 'ORDERED',
        ]);

        // Every GET page renders 200 with View Only context
        foreach (['home', 'action', 'stock', 'po', 'history', 'products', 'grades', 'locations'] as $page) {
            $res = $this->withSession(['auth_user' => $smViewer->toArray()])
                ->get("/stock_manager/{$page}");
            $res->assertStatus(200);
            if ($page !== 'home') {
                $this->assertStringContainsString('window.isReadOnly = true;', $res->getContent());
            }
        }
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->get('/stock_manager/action')
            ->assertSee('View Only');

        // Every write endpoint returns 403 for View-Only STOCK_MANAGER
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson('/stock_manager/action', ['product_id' => $product->id, 'quantity' => 5, 'location' => 'Main Warehouse'])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson('/stock_manager/outward', ['product_id' => $product->id, 'quantity' => 5, 'location' => 'Main Warehouse'])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson('/stock_manager/stock/limit', ['product_id' => $product->id, 'stage' => 'RAW', 'grade' => 'NONE', 'alert_limit' => 5])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson('/stock_manager/po', ['product_id' => $product->id, 'quantity' => 10])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson('/stock_manager/po/receive', ['po_id' => $poRow->id])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->deleteJson("/stock_manager/po/{$poRow->id}")
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson("/stock_manager/stock/note/{$stockRow->id}", ['notes' => 'Hacked'])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->deleteJson("/stock_manager/history/{$stockRow->id}")
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson('/stock_manager/products', ['name' => 'BLOCKED PROD', 'type' => 'RAW', 'unit' => 'KG'])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson('/stock_manager/grades', ['name' => 'BLOCKED GRADE'])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $smViewer->toArray()])
            ->postJson('/stock_manager/locations', ['name' => 'Blocked Shed'])
            ->assertStatus(403);

        // Now test SUB_ADMIN with Edit on all 8 Stock Manager modules using /sub_admin/stock-manager/* paths
        $subEditor = User::create([
            'name' => 'SubAdmin SM Editor',
            'username' => 'sub_sm_editor',
            'phone' => '+91 9898000103',
            'password' => Hash::make('password123'),
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => [
                'view_stock_manager_home', 'edit_stock_manager_home',
                'view_stock_manager_action', 'edit_stock_manager_action',
                'view_stock_manager_stock', 'edit_stock_manager_stock',
                'view_stock_manager_po', 'edit_stock_manager_po',
                'view_stock_manager_history', 'edit_stock_manager_history',
                'view_stock_manager_products', 'edit_stock_manager_products',
                'view_stock_manager_grades', 'edit_stock_manager_grades',
                'view_stock_manager_locations', 'edit_stock_manager_locations',
            ],
        ]);

        // Storage Location CRUD directly via /sub_admin/stock-manager/locations
        $locAdd = $this->withSession(['auth_user' => $subEditor->toArray()])
            ->postJson('/sub_admin/stock-manager/locations', ['name' => 'New Shed Alpha', 'description' => 'Rack B']);
        $locAdd->assertStatus(200)->assertJson(['success' => true]);
        $locId = $locAdd->json('location.id');

        $this->withSession(['auth_user' => $subEditor->toArray()])
            ->deleteJson("/sub_admin/stock-manager/locations/{$locId}")
            ->assertStatus(200)->assertJson(['success' => true]);

        // Grades & Products directly via /sub_admin/stock-manager/*
        $this->withSession(['auth_user' => $subEditor->toArray()])
            ->postJson('/sub_admin/stock-manager/grades', ['name' => 'SUB GRADE X'])
            ->assertStatus(200)->assertJson(['success' => true]);
        $this->withSession(['auth_user' => $subEditor->toArray()])
            ->postJson('/sub_admin/stock-manager/products', ['name' => 'SUB PROD X', 'type' => 'RAW', 'unit' => 'KG'])
            ->assertStatus(200)->assertJson(['success' => true]);

        // History note edit via /sub_admin/stock/note/{id}
        $this->withSession(['auth_user' => $subEditor->toArray()])
            ->postJson("/sub_admin/stock/note/{$stockRow->id}", ['notes' => 'Updated by editor'])
            ->assertStatus(200)->assertJson(['success' => true, 'notes' => 'Updated by editor']);
    }

    public function test_stock_history_note_permission_is_isolated_from_live_stock_edit(): void
    {
        $loc = Location::firstOrCreate(['name' => 'Main Warehouse']);
        $product = Product::create(['name' => 'PEPPER', 'type' => 'RAW', 'unit' => 'KG', 'is_active' => true]);
        // User has EDIT on Live Stock, but ONLY VIEW on History -> MUST be forbidden from editing History notes
        $stockEditorHistoryViewer = User::create([
            'name' => 'Stock Editor History Viewer',
            'username' => 'se_hv',
            'phone' => '+91 9898000104',
            'password' => Hash::make('password123'),
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => ['view_stock_manager_stock', 'edit_stock_manager_stock', 'view_stock_manager_history'],
        ]);

        $stockRow = Stock::create([
            'product_id' => $product->id,
            'user_id' => $stockEditorHistoryViewer->id,
            'location_id' => $loc->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 10,
            'transaction_type' => 'IN',
            'notes' => 'Original note',
        ]);

        $this->withSession(['auth_user' => $stockEditorHistoryViewer->toArray()])
            ->postJson("/sub_admin/stock/note/{$stockRow->id}", ['notes' => 'Unauthorized overwrite'])
            ->assertStatus(403);

        // User has EDIT on History, NO Live Stock access -> MUST be allowed to edit History notes
        $historyEditorOnly = User::create([
            'name' => 'History Editor Only',
            'username' => 'hist_editor_only',
            'phone' => '+91 9898000105',
            'password' => Hash::make('password123'),
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => ['view_stock_manager_history', 'edit_stock_manager_history'],
        ]);

        $this->withSession(['auth_user' => $historyEditorOnly->toArray()])
            ->postJson("/sub_admin/stock/note/{$stockRow->id}", ['notes' => 'Authorized note edit'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'notes' => 'Authorized note edit']);
    }

    public function test_view_only_enforcement_on_cashier_sales_and_dispatch_history_actions(): void
    {
        $company = Company::create(['name' => 'ACME AUDIT']);
        $product = Product::create(['name' => 'PACK PIPE', 'type' => 'FINISHED', 'unit' => 'm', 'is_active' => true]);

        $subViewer = User::create([
            'name' => 'History Multi Viewer',
            'username' => 'multi_viewer',
            'phone' => '+91 9898000106',
            'password' => Hash::make('password123'),
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => ['view_cashier_history', 'view_sales_history', 'view_dispatch_history', 'view_stock_manager_action', 'edit_stock_manager_action'],
        ]);

        $tx = Transaction::create([
            'user_id' => $subViewer->id,
            'type' => 'OUT',
            'amount' => 100,
            'note' => 'Audit tx',
        ]);

        $order = Order::create([
            'created_by' => $subViewer->id,
            'company_id' => $company->id,
            'total' => 500,
            'status' => 'OPEN',
            'dispatch_status' => 'PENDING',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'grade' => 'NONE',
            'quantity' => 5,
            'price' => 100,
        ]);

        $dlog = DispatchLog::create([
            'order_id' => $order->id,
            'user_id' => $subViewer->id,
            'lr_image_path' => 'lr_images/missing.jpg',
        ]);

        // View-Only Cashier History cannot PUT/DELETE /sub_admin/action/{id} or upload bills (even when edit_stock_manager_action is enabled)
        $this->withSession(['auth_user' => $subViewer->toArray()])
            ->putJson("/sub_admin/action/{$tx->id}", ['type' => 'OUT', 'amount' => 200])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $subViewer->toArray()])
            ->postJson('/sub_admin/bill/upload', ['transaction_id' => $tx->id])
            ->assertStatus(403);

        // View-Only Dispatch History cannot restore LR archive or clear missing LR
        $this->withSession(['auth_user' => $subViewer->toArray()])
            ->postJson('/sub_admin/dispatch/restore-lr-archive', [])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $subViewer->toArray()])
            ->postJson("/sub_admin/dispatch/clear-missing-lr/{$dlog->id}", [])
            ->assertStatus(403);

        // View-Only Sales History page hides Edit/Cancel/Delete/Clear buttons and blocks order delete/cancel
        $salesPage = $this->withSession(['auth_user' => $subViewer->toArray()])
            ->get('/sub_admin/sales/history');
        $salesPage->assertStatus(200);
        $salesHtml = $salesPage->getContent();
        $this->assertStringNotContainsString('Clear All Sales History', $salesHtml);
        $this->assertStringNotContainsString('app.deleteSalesOrder(' . $order->id . ')', $salesHtml);
        $this->assertStringNotContainsString('app.cancelSalesOrder(' . $order->id . ')', $salesHtml);
        $this->assertStringNotContainsString('✏️ Edit Order', $salesHtml);

        $this->withSession(['auth_user' => $subViewer->toArray()])
            ->postJson("/sub_admin/sales/order/{$order->id}/cancel")
            ->assertStatus(403);
        $this->withSession(['auth_user' => $subViewer->toArray()])
            ->deleteJson("/sub_admin/sales/order/{$order->id}/delete")
            ->assertStatus(403);
    }

    public function test_separate_multi_user_multiple_departments_and_sub_admin_data_preservation(): void
    {
        $admin = $this->createAdmin();

        // Pre-existing SUB_ADMIN user MUST remain completely untouched with role=SUB_ADMIN
        $existingSubAdmin = User::create([
            'name' => 'Existing Sub Admin',
            'username' => 'orig_subadmin_1',
            'phone' => '+91 9898000199',
            'password' => Hash::make('subpass123'),
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => ['view_admin_dashboard', 'view_sales_history'],
        ]);

        // 1. /admin/users renders BOTH separate SUB ADMIN and MULTI USER roles + Step 1 department checklist
        $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/users')
            ->assertStatus(200)
            ->assertSee('SUB ADMIN')
            ->assertSee('MULTI USER (MULTI MANAGEMENT)')
            ->assertSee('Step 1: Select Departments (Multi User)')
            ->assertSee('Step 2: Selected Department Pages (View / Edit)')
            ->assertSee('multi-dept-checklist-container')
            ->assertSee('Existing Sub Admin');

        // Seed real company data created by OTHER staff users across departments
        $otherCashier = User::create([
            'name' => 'Factory Cashier One',
            'username' => 'cashier_other_1',
            'phone' => '+91 9898000201',
            'password' => Hash::make('password123'),
            'role' => 'CASHIER',
            'branch' => 'Main Factory',
            'status' => 'ACTIVE',
        ]);
        $otherSales = User::create([
            'name' => 'Sales Rep One',
            'username' => 'sales_other_1',
            'phone' => '+91 9898000202',
            'password' => Hash::make('password123'),
            'role' => 'SALES',
            'status' => 'ACTIVE',
        ]);
        $otherStock = User::create([
            'name' => 'Stock Staff One',
            'username' => 'stock_other_1',
            'phone' => '+91 9898000203',
            'password' => Hash::make('password123'),
            'role' => 'STOCK_MANAGER',
            'status' => 'ACTIVE',
        ]);

        $tx = Transaction::create([
            'user_id' => $otherCashier->id,
            'type' => 'IN',
            'amount' => 4500,
            'site' => 'Main Factory',
            'note' => 'Client Advance Receipt #901',
        ]);

        $company = Company::create(['name' => 'DELTA FOODS LLP']);
        $product = Product::create([
            'name' => 'CHILLI POWDER SPECIAL',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'is_active' => true,
            'allowed_roles' => ['SALES', 'ADMIN'],
        ]);
        $order = Order::create([
            'created_by' => $otherSales->id,
            'company_id' => $company->id,
            'total' => 12500,
            'status' => 'OPEN',
            'dispatch_status' => 'PENDING',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'grade' => 'NONE',
            'quantity' => 50,
            'price' => 250,
        ]);

        $po = PurchaseOrder::create([
            'user_id' => $otherStock->id,
            'product_id' => $product->id,
            'quantity' => 120,
            'note' => 'Urgent spice batch PO',
            'status' => 'PENDING',
        ]);

        $packingDept = \App\Models\Department::create(['name' => 'Packing Unit A', 'is_active' => true]);
        $grindingDept = \App\Models\Department::create(['name' => 'Grinding Unit B', 'is_active' => true]);

        // 2. Admin creates 1 SEPARATE MULTI_USER assigned to Sales (View), Dispatch (View), Cashier Ledger (View), Stock PO (View+Edit), Attendance (Packing Dept only)
        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'name' => 'Operations Coordinator',
                'username' => 'multi_ops_1',
                'phone' => '+91 9825099111',
                'role' => 'MULTI_USER',
                'password' => 'multi123',
                'permissions' => [
                    'view_sales_home',
                    'view_sales_history',
                    'view_dispatch_home',
                    'view_dispatch_report',
                    'view_cashier_ledger',
                    'view_stock_manager_po',
                    'edit_stock_manager_po',
                    'view_attendance_dashboard',
                    $packingDept->id,
                ],
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $multiUser = User::where('username', 'multi_ops_1')->firstOrFail();
        $this->assertSame('MULTI_USER', $multiUser->role);

        // Existing SUB_ADMIN record & permissions remain 100% untouched
        $existingSubAdmin->refresh();
        $this->assertSame('SUB_ADMIN', $existingSubAdmin->role);
        $this->assertSame(['view_admin_dashboard', 'view_sales_history'], $existingSubAdmin->permissions);

        // /admin/users lists the new user with MULTI USER badge and department summary, separate from SUB ADMIN
        $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/users?search=multi_ops_1')
            ->assertStatus(200)
            ->assertSee('MULTI USER')
            ->assertSee('Stock, Sales, Dispatch, Cashier, Attendance')
            ->assertSee('Packing Unit A');

        // 3. Login as MULTI_USER -> redirects cleanly under /multi_user/* (NOT /sub_admin/*)
        $loginRes = $this->post('/login', [
            'username' => 'multi_ops_1',
            'password' => 'multi123',
        ]);
        $loginRes->assertStatus(302);
        $this->assertStringContainsString('/multi_user/', (string) $loginRes->headers->get('Location'));

        // Existing SUB_ADMIN still logs in cleanly under /sub_admin/* with SUB ADMIN role badge
        $subSession = ['auth_user' => array_merge($existingSubAdmin->toArray(), ['login_slug' => 'sub_admin'])];
        $this->withSession($subSession)
            ->get('/sub_admin/sales/history')
            ->assertStatus(200)
            ->assertSee('SUB ADMIN')
            ->assertSee('DELTA FOODS LLP');

        $session = ['auth_user' => array_merge($multiUser->toArray(), ['login_slug' => 'multi_user'])];

        // 4. Cashier Ledger shows OTHER cashier's transaction (not empty!) in strict View-Only mode with MULTI USER badge
        $ledgerRes = $this->withSession($session)->get('/multi_user/cashier/ledger');
        $ledgerRes->assertStatus(200)
            ->assertSee('MULTI USER')
            ->assertSee('Client Advance Receipt #901')
            ->assertSee('4,500.00')
            ->assertSee('View Only')
            ->assertDontSee('onclick="confirmClearLedgerData()"', false)
            ->assertDontSee('onclick="recoverOldBillsPrompt()"', false)
            ->assertDontSee('app.deleteTransaction(' . $tx->id . ')');

        // View-Only Cashier Ledger blocks clear & transaction delete (403) and preserves all transactions
        $this->withSession($session)->postJson('/multi_user/cashier/ledger/clear')->assertStatus(403);
        $this->withSession($session)->deleteJson("/multi_user/action/{$tx->id}")->assertStatus(403);
        $this->assertDatabaseHas('transactions', ['id' => $tx->id]);

        // Sidebar shows ONLY selected department pages under /multi_user/*
        $ledgerHtml = $ledgerRes->getContent();
        $this->assertStringContainsString('Sales Dashboard', $ledgerHtml);
        $this->assertStringContainsString('Sales History', $ledgerHtml);
        $this->assertStringContainsString('Dispatch Dashboard', $ledgerHtml);
        $this->assertStringContainsString('Order Report', $ledgerHtml);
        $this->assertStringContainsString('Cashier Ledger', $ledgerHtml);
        $this->assertStringContainsString('Purchase Orders', $ledgerHtml);
        $this->assertStringContainsString('Attendance Dashboard', $ledgerHtml);
        $this->assertStringNotContainsString('Users &amp; Hierarchy', $ledgerHtml);
        $this->assertStringNotContainsString('Sales Action / Orders', $ledgerHtml);
        $this->assertStringNotContainsString('Dispatch Action / Entry', $ledgerHtml);
        $this->assertStringNotContainsString('Cashier Action / Entry', $ledgerHtml);

        // 5. Sales Dashboard & History show OTHER salesperson's order & role-restricted product
        $this->withSession($session)
            ->get('/multi_user/sales/home')
            ->assertStatus(200)
            ->assertSee('CHILLI POWDER SPECIAL');
        $this->withSession($session)
            ->get('/multi_user/sales/history')
            ->assertStatus(200)
            ->assertSee('DELTA FOODS LLP');

        // 6. Dispatch Dashboard & Order Report show pending order data
        $this->withSession($session)
            ->get('/multi_user/dispatch/home')
            ->assertStatus(200)
            ->assertSee('DELTA FOODS LLP');
        $this->withSession($session)
            ->get('/multi_user/dispatch/report')
            ->assertStatus(200);

        // 7. Stock Manager PO shows OTHER staff member's PO AND allows Edit because edit_stock_manager_po is granted
        $this->withSession($session)
            ->get('/multi_user/stock-manager/po')
            ->assertStatus(200)
            ->assertSee('CHILLI POWDER SPECIAL')
            ->assertSee('Urgent spice batch PO');
        $this->withSession($session)
            ->postJson("/multi_user/stock-manager/po/{$po->id}", [
                'quantity' => 150,
                'note' => 'Updated by Multi User',
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $po->id,
            'quantity' => 150,
            'note' => 'Updated by Multi User',
        ]);

        // 8. Attendance Dashboard scopes to Packing Unit A only (not Grinding Unit B)
        $this->withSession($session)
            ->get('/multi_user/attendance/dashboard')
            ->assertStatus(200)
            ->assertSee('Packing Unit A')
            ->assertDontSee('Grinding Unit B');

        // 9. Unselected department pages strictly return 403
        $this->withSession($session)->get('/multi_user/users')->assertStatus(403);
        $this->withSession($session)->get('/multi_user/sales/action')->assertStatus(403);
        $this->withSession($session)->get('/multi_user/dispatch/action')->assertStatus(403);
        $this->withSession($session)->get('/multi_user/cashier/action')->assertStatus(403);
        $this->withSession($session)->get('/multi_user/vault-hub/certificates')->assertStatus(403);
    }

    public function test_multi_user_proper_view_only_and_edit_across_all_seven_departments(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $admin = $this->createAdmin();

        $company = Company::create(['name' => 'APEX SPICES PVT LTD']);
        $product = Product::create([
            'name' => 'CORIANDER POWDER',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'is_active' => true,
        ]);
        $order = Order::create([
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'total' => 2000,
            'status' => 'OPEN',
            'dispatch_status' => 'PENDING',
            'notes' => 'Original order note',
        ]);
        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'grade' => 'NONE',
            'quantity' => 10,
            'price' => 200,
        ]);
        $dispatchLog = DispatchLog::create([
            'order_id' => $order->id,
            'user_id' => $admin->id,
            'lr_image_path' => null,
        ]);
        $tx = Transaction::create([
            'user_id' => $admin->id,
            'type' => 'OUT',
            'amount' => 750,
            'site' => 'Main Factory',
            'note' => 'Original transport expense',
        ]);
        $po = PurchaseOrder::create([
            'user_id' => $admin->id,
            'product_id' => $product->id,
            'quantity' => 50,
            'note' => 'Initial PO',
            'status' => 'PENDING',
        ]);
        $dept = \App\Models\Department::create(['name' => 'Quality Control', 'is_active' => true]);
        $certCat = \App\Models\VaultCategory::where('slug', \App\Models\VaultDocument::VAULT_CERTIFICATES)->firstOrFail();

        // 1. Create a MULTI_USER with STRICT VIEW-ONLY across all 7 departments
        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'name' => 'Multi Audit User',
                'username' => 'multi_matrix_1',
                'phone' => '+91 9825077111',
                'role' => 'MULTI_USER',
                'password' => 'pass1234',
                'permissions' => [
                    'view_stock_manager_home',
                    'view_stock_manager_stock',
                    'view_stock_manager_po',
                    'view_sales_history',
                    'view_dispatch_history',
                    'view_cashier_ledger',
                    'view_attendance_departments',
                    'view_attendance_workers',
                    'view_vault_hub_certificates',
                    $dept->id,
                ],
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $multiUser = User::where('username', 'multi_matrix_1')->firstOrFail();
        $session = ['auth_user' => array_merge($multiUser->toArray(), ['login_slug' => 'multi_user'])];

        // Stock Manager Home links use /multi_user/stock-manager/* and only show permitted cards
        $homeHtml = $this->withSession($session)->get('/multi_user/home')->assertStatus(200)->getContent();
        $this->assertStringContainsString('/multi_user/stock-manager/stock', $homeHtml);
        $this->assertStringContainsString('/multi_user/stock-manager/po', $homeHtml);
        $this->assertStringNotContainsString('Stock Inward / Outward', $homeHtml);
        $this->assertStringNotContainsString('Transaction History', $homeHtml);

        // VIEW-ONLY: GET succeeds (200), ALL write/edit mutations return 403
        $this->withSession($session)->get('/multi_user/sales/history')->assertStatus(200)->assertSee('APEX SPICES PVT LTD');
        $this->withSession($session)->get('/multi_user/dispatch/history')->assertStatus(200);
        $this->withSession($session)->get("/multi_user/dispatch/order-details/{$order->id}")->assertStatus(200);
        $this->withSession($session)->get('/multi_user/cashier/ledger')->assertStatus(200)->assertSee('Original transport expense');
        $this->withSession($session)->get('/multi_user/stock-manager/stock')->assertStatus(200);
        $this->withSession($session)->get('/multi_user/stock-manager/po')->assertStatus(200)->assertSee('Initial PO');
        $this->withSession($session)->get('/multi_user/attendance/departments')->assertStatus(200)->assertSee('Quality Control');
        $this->withSession($session)->get('/multi_user/attendance/workers')->assertStatus(200);
        $this->withSession($session)->get('/multi_user/vault-hub/certificates')->assertStatus(200)->assertDontSee('cvOpenUploadModal(window.vaultActiveCategoryId)');

        $this->withSession($session)->postJson("/multi_user/sales/order/{$order->id}", [
            'company_id' => $company->id,
            'notes' => 'Blocked edit',
            'items' => [['id' => $orderItem->id, 'product_id' => $product->id, 'grade' => 'NONE', 'quantity' => 12, 'price' => 200]],
        ])->assertStatus(403);
        $this->withSession($session)->putJson("/multi_user/cashier/action/{$tx->id}", ['type' => 'OUT', 'amount' => 999])->assertStatus(403);
        $this->withSession($session)->postJson('/multi_user/dispatch/update-lr', ['log_id' => $dispatchLog->id, 'lr_type' => 'OUR_EECO'])->assertStatus(403);
        $this->withSession($session)->postJson('/multi_user/stock/adjust', ['product_id' => $product->id, 'stage' => 'FINISHED', 'grade' => 'NONE', 'quantity' => 10, 'adjust_type' => 'add'])->assertStatus(403);
        $this->withSession($session)->deleteJson("/multi_user/po/{$po->id}")->assertStatus(403);
        $this->withSession($session)->postJson('/multi_user/attendance/departments', ['name' => 'Blocked Dept'])->assertStatus(403);
        $this->withSession($session)->postJson('/multi_user/vault-hub/upload', [
            'vault_category_id' => $certCat->id,
            'document_name' => 'Blocked Cert',
            'issue_date' => now('Asia/Kolkata')->toDateString(),
            'is_lifetime' => '1',
            'document_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('b.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertStatus(403);

        // 2. Admin edits the SAME MULTI_USER to grant EDIT permissions across those departments
        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'user_id' => $multiUser->id,
                'name' => 'Multi Audit User',
                'username' => 'multi_matrix_1',
                'phone' => '+91 9825077111',
                'role' => 'MULTI_USER',
                'permissions' => [
                    'view_stock_manager_home',
                    'view_stock_manager_stock', 'edit_stock_manager_stock',
                    'view_stock_manager_po', 'edit_stock_manager_po',
                    'view_sales_history', 'edit_sales_history',
                    'view_dispatch_history', 'edit_dispatch_history',
                    'view_cashier_ledger', 'edit_cashier_ledger',
                    'view_attendance_departments', 'edit_attendance_departments',
                    'view_attendance_workers', 'edit_attendance_workers',
                    'view_vault_hub_certificates', 'edit_vault_hub_certificates',
                ],
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        // Live permission sync in AuthMiddleware immediately enables EDIT without even re-logging in!
        // a) Edit Sales Order from Sales History
        $this->withSession($session)->postJson("/multi_user/sales/order/{$order->id}", [
            'company_id' => $company->id,
            'notes' => 'Updated by Multi User Edit',
            'items' => [['id' => $orderItem->id, 'product_id' => $product->id, 'grade' => 'NONE', 'quantity' => 15, 'price' => 200]],
        ])->assertStatus(200)->assertJson(['success' => true]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'notes' => 'Updated by Multi User Edit']);

        // b) Edit Cashier Transaction from Cashier Ledger
        $this->withSession($session)->putJson("/multi_user/cashier/action/{$tx->id}", [
            'type' => 'OUT',
            'amount' => 880,
            'note' => 'Edited via Multi User Cashier Ledger',
        ])->assertStatus(200)->assertJson(['success' => true]);
        $this->assertDatabaseHas('transactions', ['id' => $tx->id, 'amount' => 880, 'note' => 'Edited via Multi User Cashier Ledger']);

        // c) Update Dispatch LR mode from Dispatch History
        $this->withSession($session)->postJson('/multi_user/dispatch/update-lr', [
            'log_id' => $dispatchLog->id,
            'lr_type' => 'OUR_EECO',
        ])->assertStatus(200)->assertJson(['success' => true]);

        // d) Adjust Live Stock & Delete PO
        $this->withSession($session)->postJson('/multi_user/stock/adjust', [
            'product_id' => $product->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'quantity' => 25,
            'adjust_type' => 'add',
            'reason' => 'Multi User stock adjustment',
        ])->assertStatus(200)->assertJson(['success' => true]);
        $this->withSession($session)->deleteJson("/multi_user/po/{$po->id}")
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->assertDatabaseMissing('purchase_orders', ['id' => $po->id]);

        // e) Create Attendance Department
        $this->withSession($session)->postJson('/multi_user/attendance/departments', [
            'name' => 'Multi Added Dept',
            'is_active' => true,
        ])->assertStatus(200)->assertJson(['success' => true]);
        $this->assertDatabaseHas('departments', ['name' => 'Multi Added Dept']);

        // f) Upload Vault Certificate (Edit enabled!)
        $this->withSession($session)->get('/multi_user/vault-hub/certificates')
            ->assertStatus(200)
            ->assertSee('cvOpenUploadModal(window.vaultActiveCategoryId)');
        $this->withSession($session)->post('/multi_user/vault-hub/upload', [
            'vault_category_id' => $certCat->id,
            'document_name' => 'Multi User GST Cert',
            'issue_date' => now('Asia/Kolkata')->toDateString(),
            'is_lifetime' => '1',
            'document_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('gst_multi.pdf', "%PDF-1.4\n% multi\n%%EOF"),
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(201)
            ->assertJson(['success' => true]);
        $this->assertDatabaseHas('vault_documents', ['title' => 'Multi User GST Cert']);
    }

    public function test_multi_user_sidebar_renders_panel_wise_dropdowns_with_highlighted_panel_boxes(): void
    {
        $multiUser = User::create([
            'name' => 'Panel Dropdown Multi',
            'username' => 'multi_panel_dropdown',
            'phone' => '+91 9825088222',
            'password' => Hash::make('password123'),
            'role' => 'MULTI_USER',
            'status' => 'ACTIVE',
            'permissions' => [
                'view_stock_manager_home',
                'view_stock_manager_stock',
                'view_admin_dashboard',
                'view_vault_hub_home',
                'view_cashier_ledger',
                'view_sales_home',
                'view_dispatch_history',
                'view_attendance_dashboard',
            ],
        ]);

        $session = ['auth_user' => array_merge($multiUser->toArray(), ['login_slug' => 'multi_user'])];

        $assertActivePanelOnly = function (string $url, string $expectedActivePanel) use ($session): void {
            $html = $this->withSession($session)->get($url)->assertStatus(200)->getContent();

            $this->assertStringContainsString('function toggleSidebarPanel(buttonEl)', $html);

            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
            $xpath = new \DOMXPath($dom);

            $panels = ['stock-manager', 'admin', 'company-vault', 'cashier', 'sales', 'dispatch', 'attendance'];
            foreach ($panels as $panelKey) {
                $group = $xpath->query("//div[contains(@class,'sidebar-panel-group') and @data-panel='{$panelKey}']")->item(0);
                $this->assertNotNull($group, "Expected panel group '{$panelKey}' on {$url}");

                $button = $xpath->query(".//button[contains(@class,'sidebar-panel-header')]", $group)->item(0);
                $this->assertNotNull($button, "Expected boxed panel header button '{$panelKey}' on {$url}");

                $arrowSvg = $xpath->query(".//svg[contains(@class,'sidebar-panel-arrow')]", $button)->item(0);
                $this->assertNotNull($arrowSvg, "Expected arrow SVG '{$panelKey}' on {$url}");
                $this->assertSame('15', (string) $arrowSvg->attributes->getNamedItem('width')?->nodeValue);
                $this->assertSame('15', (string) $arrowSvg->attributes->getNamedItem('height')?->nodeValue);

                $menu = $xpath->query(".//div[contains(@class,'sidebar-panel-menu')]", $group)->item(0);
                $this->assertNotNull($menu, "Expected dropdown menu container '{$panelKey}' on {$url}");

                $btnClasses = (string) $button->attributes->getNamedItem('class')?->nodeValue;
                $expanded = (string) $button->attributes->getNamedItem('aria-expanded')?->nodeValue;
                $menuStyle = strtolower(str_replace(' ', '', (string) $menu->attributes->getNamedItem('style')?->nodeValue));

                if ($panelKey === $expectedActivePanel) {
                    $this->assertSame('true', $expanded, "Active panel '{$panelKey}' should be expanded on {$url}");
                    $this->assertStringContainsString('is-active-panel', $btnClasses, "Active panel '{$panelKey}' header box should be highlighted on {$url}");
                    $this->assertStringContainsString('is-open', $btnClasses);
                    $this->assertStringContainsString('display:block', $menuStyle);
                } else {
                    $this->assertSame('false', $expanded, "Inactive panel '{$panelKey}' should start collapsed on {$url}");
                    $this->assertStringNotContainsString('is-active-panel', $btnClasses);
                    $this->assertStringContainsString('display:none', $menuStyle);
                }
            }

            $activeLinks = $xpath->query("//*[@id='admin-sidebar']//a[contains(concat(' ', normalize-space(@class), ' '), ' nav-item ') and contains(concat(' ', normalize-space(@class), ' '), ' active ')]");
            $this->assertSame(1, $activeLinks->length, "Expected exactly 1 active nav link on {$url}, found {$activeLinks->length}");
            $activeHref = (string) $activeLinks->item(0)?->attributes->getNamedItem('href')?->nodeValue;
            $this->assertStringEndsWith($url, parse_url($activeHref, PHP_URL_PATH) ?: '', "Active nav link href '{$activeHref}' must match {$url}");
        };

        $assertActivePanelOnly('/multi_user/home', 'stock-manager');
        $assertActivePanelOnly('/multi_user/dashboard', 'admin');
        $assertActivePanelOnly('/multi_user/vault-hub/home', 'company-vault');
        $assertActivePanelOnly('/multi_user/cashier/ledger', 'cashier');
        $assertActivePanelOnly('/multi_user/sales/home', 'sales');
        $assertActivePanelOnly('/multi_user/dispatch/history', 'dispatch');
        $assertActivePanelOnly('/multi_user/attendance/dashboard', 'attendance');

        // Single-panel MULTI_USER auto-opens its sole permitted panel box
        $singlePanelUser = User::create([
            'name' => 'Single Panel Multi',
            'username' => 'multi_single_panel',
            'phone' => '+91 9825088333',
            'password' => Hash::make('password123'),
            'role' => 'MULTI_USER',
            'status' => 'ACTIVE',
            'permissions' => ['view_sales_home', 'view_sales_history'],
        ]);
        $singleHtml = $this->withSession(['auth_user' => array_merge($singlePanelUser->toArray(), ['login_slug' => 'multi_user'])])
            ->get('/multi_user/sales/home')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('data-panel="sales"', $singleHtml);
        $this->assertStringContainsString('aria-expanded="true"', $singleHtml);
        $this->assertStringNotContainsString('data-panel="cashier"', $singleHtml);

        // Boxed panel header CSS rules present for light, active, and dark modes
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertIsString($css);
        $this->assertStringContainsString('.admin-sidebar .sidebar-panel-header', $css);
        $this->assertStringContainsString('.admin-sidebar .sidebar-panel-header.is-active-panel', $css);
        $this->assertStringContainsString('html.dark-mode .admin-sidebar .sidebar-panel-header', $css);
        $this->assertStringContainsString('.admin-sidebar .sidebar-panel-menu', $css);
    }

    public function test_multi_user2_exact_department_page_parity_and_anti_url_hijacking_security(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $admin = $this->createAdmin();

        $company = Company::create(['name' => 'PARITY TEST FOODS']);
        $product = Product::create([
            'name' => 'TURMERIC GRADE A',
            'type' => 'RAW',
            'unit' => 'KG',
            'is_active' => true,
        ]);
        $loc = Location::firstOrCreate(['name' => 'Main Godown']);
        $stockRow = Stock::create([
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'location_id' => $loc->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 500,
            'transaction_type' => 'IN',
        ]);
        $tx = Transaction::create([
            'user_id' => $admin->id,
            'type' => 'OUT',
            'amount' => 1200,
            'site' => 'Main Factory',
            'note' => 'Confidential Expense',
        ]);
        $bill = \App\Models\TransactionBill::create([
            'transaction_id' => $tx->id,
            'file_path' => 'bills/secret.pdf',
            'file_type' => 'pdf',
            'original_name' => 'secret.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 512,
            'sort_order' => 0,
        ]);
        $otherNotifId = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('notifications')->insert([
            'id' => $otherNotifId,
            'type' => 'App\\Notifications\\GeneralNotification',
            'notifiable_type' => 'App\\Models\\User',
            'notifiable_id' => $admin->id,
            'data' => json_encode(['title' => 'Admin Only Alert', 'message' => 'Private']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $certCat = \App\Models\VaultCategory::where('slug', \App\Models\VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $insCat = \App\Models\VaultCategory::where('slug', \App\Models\VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $certDoc = \App\Models\VaultDocument::create([
            'vault_category_id' => $certCat->id,
            'title' => 'SECRET GST CERT',
            'issue_date' => now('Asia/Kolkata')->subYear()->toDateString(),
            'is_lifetime' => true,
            'status' => \App\Models\VaultDocument::STATUS_ACTIVE,
            'current_version' => 1,
            'file_path' => 'company_vault/certs/secret_gst.pdf',
            'file_original_name' => 'secret_gst.pdf',
            'file_mime' => 'application/pdf',
        ]);

        // 0. /admin/users renders ONLY fresh module lists per panel (no retired Expense/Cashier Categories, Cashier History, or standalone Vault Monitoring)
        $usersHtml = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/users')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('data-module="admin_company_vault"', $usersHtml);
        $this->assertStringContainsString('data-module="admin_attendance"', $usersHtml);
        $this->assertStringContainsString('/vault-management', $usersHtml);
        $this->assertStringNotContainsString('data-module="admin_categories"', $usersHtml);
        $this->assertStringNotContainsString('data-module="cashier_categories"', $usersHtml);
        $this->assertStringNotContainsString('data-module="cashier_history"', $usersHtml);
        $this->assertStringNotContainsString('data-module="vault_hub_notifications"', $usersHtml);
        $this->assertStringNotContainsString('data-module="vault_hub_activity_log"', $usersHtml);
        $this->assertStringNotContainsString('Expense Categories', $usersHtml);
        $this->assertStringNotContainsString('Cashier Categories', $usersHtml);
        $this->assertStringNotContainsString('Cashier History', $usersHtml);

        // 1. Create MULTI_USER #1 (/multi_user/) and MULTI_USER #2 (/multi_user2/)
        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'name' => 'Multi User First',
                'username' => 'multi_first_user',
                'phone' => '+91 9825010001',
                'role' => 'MULTI_USER',
                'password' => 'pass1234',
                'permissions' => ['view_stock_manager_home'],
            ])
            ->assertStatus(200);

        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'name' => 'Multi User Two',
                'username' => 'multi_second_user',
                'phone' => '+91 9825010002',
                'role' => 'MULTI_USER',
                'password' => 'pass1234',
                'permissions' => [
                    'view_sales_home',
                    'view_sales_action', 'edit_sales_action',
                    'view_sales_history',
                    'view_vault_hub_insurance', 'edit_vault_hub_insurance',
                ],
            ])
            ->assertStatus(200);

        // 2. Real login as MULTI_USER #2 allocates /multi_user2/*
        $loginRes = $this->post('/login', [
            'username' => 'multi_second_user',
            'password' => 'pass1234',
        ]);
        $loginRes->assertRedirect('/multi_user2/sales/home');

        // 3. /multi_user2/sales/home shows ONLY selected departments & EXACT selected pages + fixed sub-links
        $homeRes = $this->get('/multi_user2/sales/home')->assertStatus(200);
        $html = $homeRes->getContent();
        $this->assertStringContainsString('data-panel="sales"', $html);
        $this->assertStringContainsString('data-panel="company-vault"', $html);
        $this->assertStringNotContainsString('data-panel="admin"', $html);
        $this->assertStringNotContainsString('data-panel="stock-manager"', $html);
        $this->assertStringNotContainsString('data-panel="dispatch"', $html);
        $this->assertStringNotContainsString('data-panel="cashier"', $html);
        $this->assertStringNotContainsString('data-panel="attendance"', $html);

        // Exact Vault pages: ONLY Insurance shown (Vault Management, Dashboard, Certificates, Other Docs, Notifications, Activity Log hidden!)
        $this->assertStringContainsString('/multi_user2/vault-hub/insurance', $html);
        $this->assertStringNotContainsString('/multi_user2/vault-management', $html);
        $this->assertStringNotContainsString('/multi_user2/vault-hub/certificates', $html);
        $this->assertStringNotContainsString('/multi_user2/vault-hub/other-documents', $html);
        $this->assertStringNotContainsString('/multi_user2/vault-hub/notifications', $html);
        $this->assertStringNotContainsString('/multi_user2/vault-hub/activity-log', $html);

        // Vault Hub page header for Company Vault-only MULTI_USER hides All-in-One Overview button (no dead 403 link)
        $insHtml = $this->get('/multi_user2/vault-hub/insurance')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('All-in-One Overview', $insHtml);
        $this->assertStringNotContainsString('/multi_user2/vault-management', $insHtml);

        // Internal Sales Dashboard buttons link strictly to /multi_user2/sales/* (never /multi_user2/action or /multi_user2/history)
        $this->assertStringContainsString('/multi_user2/sales/action', $html);
        $this->assertStringContainsString('/multi_user2/sales/history', $html);
        $this->assertStringNotContainsString('href="http://localhost/multi_user2/action"', $html);
        $this->assertStringNotContainsString('href="http://localhost/multi_user2/history"', $html);
        $this->assertStringNotContainsString('id="notif-bell-container"', $html);

        // 4. Anti-URL-Hijacking: multi_user2 CANNOT jump to multi_user, multi_user3, admin, sub_admin, or standalone role slugs
        foreach ([
            '/multi_user/sales/home',
            '/multi_user3/sales/home',
            '/admin/users',
            '/admin/sales/home',
            '/sub_admin/sales/home',
            '/sales/home',
            '/sales2/home',
            '/stock_manager/stock',
            '/dispatch/history',
            '/cashier/ledger',
            '/attendance/daily',
            '/vault_hub/insurance',
        ] as $hijackUrl) {
            $this->get($hijackUrl)->assertStatus(403);
        }

        // 5. Anti-URL-Bypass within /multi_user2/*: home redirects cleanly to permitted /multi_user2/sales/home, while unselected modules/debug/bills/stock APIs ALL return 403
        $this->get('/multi_user2/home')->assertRedirect('/multi_user2/sales/home');

        foreach ([
            '/multi_user2/dashboard',
            '/multi_user2/users',
            '/multi_user2/stock-manager/stock',
            '/multi_user2/cashier/ledger',
            '/multi_user2/cashier/history',
            '/multi_user2/cashier/categories',
            '/multi_user2/categories',
            '/multi_user2/dispatch/history',
            '/multi_user2/attendance/daily',
            '/multi_user2/notifications',
            '/multi_user2/logs',
            '/multi_user2/vault-management',
            '/multi_user2/vault-hub/certificates',
            '/multi_user2/vault-hub/other-documents',
            '/multi_user2/vault-hub/notifications',
            '/multi_user2/vault-hub/activity-log',
            '/multi_user2/debug-notifications',
            '/multi_user2/debug-check-sub',
            '/multi_user2/cashier/bill/' . $bill->id . '/view',
            '/bill/' . $bill->id . '/view',
            '/multi_user2/api/stock/locations?product_id=' . $product->id,
            '/api/stock/locations?product_id=' . $product->id,
        ] as $bypassGet) {
            $this->get($bypassGet)->assertStatus(403);
        }

        // Previously unprotected nested stock clear fails closed (403) and stock remains intact
        $this->postJson('/multi_user2/admin/stock/clear')->assertStatus(403);
        $this->assertDatabaseHas('stocks', ['id' => $stockRow->id, 'quantity' => 500]);

        // 6. Per-category Company Vault IDOR defense: edit_vault_hub_insurance CANNOT read/write/stop Certificate docs
        $this->getJson("/multi_user2/vault-hub/document/{$certDoc->id}")->assertStatus(403);
        $this->get("/multi_user2/vault-hub/document/{$certDoc->id}/file")->assertStatus(403);
        $this->postJson("/multi_user2/vault-hub/document/{$certDoc->id}/stop", ['reason' => 'Hijack'])->assertStatus(403);
        $this->postJson('/multi_user2/vault-hub/upload', [
            'vault_category_id' => $certCat->id,
            'document_name' => 'FORGED CERT UPLOAD',
            'issue_date' => now('Asia/Kolkata')->toDateString(),
            'is_lifetime' => '1',
            'document_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertStatus(403);

        // Authorized Insurance upload on /multi_user2 succeeds (201)
        $this->post('/multi_user2/vault-hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'AUTHORIZED FLEET INSURANCE',
            'issue_date' => now('Asia/Kolkata')->toDateString(),
            'expiry_date' => now('Asia/Kolkata')->addYear()->toDateString(),
            'document_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('ins.pdf', "%PDF-1.4\n%%EOF"),
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(201);

        // 7. Notification IDOR defense: multi_user2 cannot mark admin's notification as read
        $this->postJson("/api/notifications/{$otherNotifId}/read")->assertStatus(403);
        $this->assertNull(\Illuminate\Support\Facades\DB::table('notifications')->where('id', $otherNotifId)->value('read_at'));

        // 8. Privilege escalation defense: non-ADMIN with edit_admin_users cannot create or edit ADMIN accounts
        $userMgr = User::create([
            'name' => 'Multi User Manager',
            'username' => 'multi_user_mgr',
            'phone' => '+91 9825010003',
            'password' => Hash::make('pass1234'),
            'role' => 'MULTI_USER',
            'status' => 'ACTIVE',
            'permissions' => ['view_admin_users', 'edit_admin_users'],
        ]);
        $mgrSession = ['auth_user' => array_merge($userMgr->toArray(), ['login_slug' => 'multi_user3'])];
        $this->withSession($mgrSession)->postJson('/multi_user3/users', [
            'name' => 'Rogue Admin',
            'username' => 'rogue_admin',
            'phone' => '+91 9825010099',
            'role' => 'ADMIN',
            'password' => 'pass1234',
        ])->assertStatus(403);
        $this->withSession($mgrSession)->postJson('/multi_user3/users', [
            'user_id' => $admin->id,
            'name' => 'Tampered Admin',
            'username' => $admin->username,
            'phone' => '+91 9825010099',
            'role' => 'ADMIN',
        ])->assertStatus(403);

        // 9. Admin Panel (10 latest sections including Vault Management + Attendance & HR) + Cashier Panel (Action + Ledger only) fresh-panel & view-only tests
        $fullAdminMulti = User::create([
            'name' => 'Fresh Admin Multi',
            'username' => 'fresh_admin_multi',
            'phone' => '+91 9825010004',
            'password' => Hash::make('pass1234'),
            'role' => 'MULTI_USER',
            'status' => 'ACTIVE',
            'permissions' => [
                'view_admin_dashboard',
                'view_admin_users',
                'view_admin_stock',
                'view_admin_po',
                'view_admin_dispatch_activity',
                'view_admin_cashier_overview',
                'view_admin_company_vault',
                'view_admin_attendance',
                'view_admin_notifications',
                'view_admin_logs',
            ],
        ]);
        $freshAdminSession = ['auth_user' => array_merge($fullAdminMulti->toArray(), ['login_slug' => 'multi_user4'])];
        $dashHtml = $this->withSession($freshAdminSession)->get('/multi_user4/dashboard')->assertStatus(200)->getContent();
        $this->assertStringContainsString('data-panel="admin"', $dashHtml);
        $this->assertStringNotContainsString('data-panel="company-vault"', $dashHtml);
        $this->assertStringNotContainsString('data-panel="attendance"', $dashHtml);
        $this->assertStringNotContainsString('Expense Categories', $dashHtml);
        $this->assertStringContainsString('/multi_user4/vault-management', $dashHtml);
        $this->assertStringContainsString('/multi_user4/vault-hub/notifications', $dashHtml);
        $this->assertStringContainsString('/multi_user4/vault-hub/activity-log', $dashHtml);
        $this->assertStringContainsString('/multi_user4/attendance/dashboard', $dashHtml);
        $this->assertStringContainsString('/multi_user4/notifications', $dashHtml);
        $this->assertStringContainsString('/multi_user4/logs', $dashHtml);

        // View-Only admin_company_vault + admin_attendance can read pages (200) and manage active link & sub-accordion states cleanly
        $vmHtml = $this->withSession($freshAdminSession)->get('/multi_user4/vault-management')->assertStatus(200)->getContent();
        $this->assertStringContainsString('id="sub-vault-mgmt-toggle"', $vmHtml);
        $this->assertStringContainsString('is-sub-active', $vmHtml);
        $this->assertStringContainsString('href="http://localhost/multi_user4/vault-management" class="nav-item active"', $vmHtml);

        $attDailyHtml = $this->withSession($freshAdminSession)->get('/multi_user4/attendance/daily')->assertStatus(200)->getContent();
        $this->assertStringContainsString('id="sub-att-toggle"', $attDailyHtml);
        $this->assertStringContainsString('is-sub-active', $attDailyHtml);
        $this->assertStringContainsString('href="http://localhost/multi_user4/attendance/daily" class="nav-item active"', $attDailyHtml);

        $logsHtml = $this->withSession($freshAdminSession)->get('/multi_user4/cashier-logs')->assertStatus(200)->getContent();
        $this->assertStringContainsString('href="http://localhost/multi_user4/logs" class="nav-item active"', $logsHtml);

        $this->withSession($freshAdminSession)->get('/multi_user4/vault-hub/notifications')->assertStatus(200);
        $this->withSession($freshAdminSession)->get('/multi_user4/attendance/dashboard')->assertStatus(200);
        $this->withSession($freshAdminSession)->postJson('/multi_user4/attendance/workers', ['name' => 'Blocked'])->assertStatus(403);
        $this->withSession($freshAdminSession)->postJson('/multi_user4/vault-hub/upload', [])->assertStatus(403);

        // Cashier Panel MULTI_USER (even if stale legacy perms exist in DB): sidebar shows ONLY Action + Ledger, legacy pages blocked (403), Ledger PDF allowed (200)
        $freshCashierMulti = User::create([
            'name' => 'Fresh Cashier Multi',
            'username' => 'fresh_cashier_multi',
            'phone' => '+91 9825010005',
            'password' => Hash::make('pass1234'),
            'role' => 'MULTI_USER',
            'status' => 'ACTIVE',
            'permissions' => [
                'view_cashier_action', 'edit_cashier_action',
                'view_cashier_ledger',
                // Inject stale legacy DB flags to verify runtime defense ignores them on MULTI_USER
                'view_cashier_history', 'view_cashier_categories', 'view_admin_categories',
            ],
        ]);
        $freshCashierSession = ['auth_user' => array_merge($freshCashierMulti->toArray(), ['login_slug' => 'multi_user5'])];
        $ledgerHtml = $this->withSession($freshCashierSession)->get('/multi_user5/cashier/ledger')->assertStatus(200)->getContent();
        $this->assertStringContainsString('data-panel="cashier"', $ledgerHtml);
        $this->assertStringContainsString('/multi_user5/cashier/action', $ledgerHtml);
        $this->assertStringContainsString('/multi_user5/cashier/ledger', $ledgerHtml);
        $this->assertStringContainsString('href="http://localhost/multi_user5/cashier/ledger" class="nav-item active"', $ledgerHtml);
        $this->assertStringNotContainsString('/multi_user5/cashier/history', $ledgerHtml);
        $this->assertStringNotContainsString('Cashier Categories', $ledgerHtml);
        $this->withSession($freshCashierSession)->get('/multi_user5/categories')->assertStatus(403);
        $this->withSession($freshCashierSession)->get('/multi_user5/cashier/categories')->assertStatus(403);
        $this->withSession($freshCashierSession)->get('/multi_user5/cashier/history')->assertStatus(403);
        $this->withSession($freshCashierSession)->get('/multi_user5/cashier/history/pdf')->assertStatus(200)->assertHeader('Content-Type', 'application/pdf');
    }
}
