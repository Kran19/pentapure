<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockLimit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SubAdminStockManagerStockAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createSubAdmin(array $permissions): User
    {
        return User::create([
            'name' => 'Sub Admin Tester',
            'username' => 'subadmin_' . uniqid(),
            'phone' => '+91 9898' . random_int(100000, 999999),
            'password' => Hash::make('password123'),
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => $permissions,
        ]);
    }

    public function test_sub_admin_stock_manager_stock_tabs_stay_on_stock_manager_route_and_safe_onclick_attributes(): void
    {
        $subAdmin = $this->createSubAdmin(['view_stock_manager_stock', 'edit_stock_manager_stock']);
        $location = Location::firstOrCreate(['name' => 'Main Warehouse']);

        $product = Product::create([
            'name' => "Jain's \"Special\" Powder",
            'type' => 'RAW',
            'unit' => 'KG',
            'threshold' => 20,
            'is_active' => true,
        ]);

        Stock::create([
            'product_id' => $product->id,
            'user_id' => $subAdmin->id,
            'location_id' => $location->id,
            'stage' => 'RAW',
            'grade' => 'A GRADE',
            'quantity' => 10, // Low stock (<= 20)
            'transaction_type' => 'IN',
        ]);

        $response = $this->withSession(['auth_user' => $subAdmin->toArray()])
            ->get('/sub_admin/stock-manager/stock');

        $response->assertStatus(200);
        $html = $response->getContent();

        $this->assertStringContainsString('window.isReadOnly = false;', $html);

        // Stage tabs must stay on /sub_admin/stock-manager/stock, NOT jump to /sub_admin/stock
        $this->assertStringContainsString('/sub_admin/stock-manager/stock?type=raw', $html);
        $this->assertStringContainsString('/sub_admin/stock-manager/stock?type=semi', $html);
        $this->assertStringContainsString('/sub_admin/stock-manager/stock?type=finished', $html);
        $this->assertStringContainsString('/sub_admin/stock-manager/stock?type=packaging', $html);

        // Low-stock location cells must include numeric data-qty so warning glyph never breaks quantity lookup
        $this->assertStringContainsString('data-qty="10"', $html);

        // Must preserve adminSetLimit('<id>' and adminAdjustStock('<id>' while safely storing name/grade in data-* attributes
        $this->assertStringContainsString("adminSetLimit('{$product->id}', 'RAW', this.getAttribute('data-grade'), '20', this.getAttribute('data-name'))", $html);
        $this->assertStringContainsString("adminAdjustStock('{$product->id}', 'RAW', this.getAttribute('data-grade'), this.getAttribute('data-name'), parseFloat(this.getAttribute('data-qty') || 0))", $html);
        $this->assertStringNotContainsString('Rate (Ref)', $html);

        // Must not contain a duplicated/orphaned onBsProductChange fragment
        $this->assertSame(1, substr_count($html, 'window.onBsProductChange = function'));
        $this->assertSame(1, substr_count($html, 'let duplicateCount = 0;'));
    }

    public function test_sub_admin_can_edit_min_qty_including_zero_and_consolidate_aliases_without_losing_rate(): void
    {
        $subAdmin = $this->createSubAdmin(['view_stock_manager_stock', 'edit_stock_manager_stock']);
        $location = Location::firstOrCreate(['name' => 'Main Warehouse']);

        $product = Product::create([
            'name' => 'TOMATO POWDER',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'threshold' => 50,
            'rate' => 120,
            'is_active' => true,
        ]);

        Stock::create([
            'product_id' => $product->id,
            'user_id' => $subAdmin->id,
            'location_id' => $location->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'quantity' => 30,
            'transaction_type' => 'IN',
        ]);

        // Pre-existing legacy alias row with a custom rate that must not be lost
        StockLimit::create([
            'product_id' => $product->id,
            'stage' => 'FG',
            'grade' => 'N/A',
            'alert_limit' => 80,
            'rate' => 275.50,
        ]);

        // 1. Update min_qty to 15 via /sub_admin/stock/limit
        $res1 = $this->withSession(['auth_user' => $subAdmin->toArray()])
            ->postJson('/sub_admin/stock/limit', [
                'product_id' => $product->id,
                'stage' => 'FG',
                'grade' => 'N/A',
                'alert_limit' => 15,
            ]);

        $res1->assertStatus(200)->assertJson(['success' => true]);

        // Alias consolidated cleanly into FINISHED / NONE while preserving custom rate 275.50
        $this->assertEquals(1, StockLimit::where('product_id', $product->id)->count());
        $limitRow = StockLimit::where('product_id', $product->id)->first();
        $this->assertSame('FINISHED', $limitRow->stage);
        $this->assertSame('NONE', $limitRow->grade);
        $this->assertEquals(15.0, (float) $limitRow->alert_limit);
        $this->assertEquals(275.50, (float) $limitRow->rate);

        // 2. Setting min_qty to 0 on an item without custom rate overrides threshold=50 cleanly
        $limitRow->rate = null;
        $limitRow->save();

        $res2 = $this->withSession(['auth_user' => $subAdmin->toArray()])
            ->postJson('/sub_admin/stock/limit', [
                'product_id' => $product->id,
                'stage' => 'FINISHED',
                'grade' => 'NONE',
                'alert_limit' => 0,
            ]);

        $res2->assertStatus(200)->assertJson(['success' => true]);

        $liveRes = $this->withSession(['auth_user' => $subAdmin->toArray()])
            ->getJson('/sub_admin/stock/live');
        $liveRes->assertStatus(200);
        $item = collect($liveRes->json('data'))->firstWhere('productId', $product->id);
        $this->assertNotNull($item);
        $this->assertEquals(0.0, (float) $item['alert_limit']);

        // Stock ledger untouched (zero data loss)
        $netStock = DB::table('stocks')->where('product_id', $product->id)
            ->selectRaw("SUM(CASE WHEN transaction_type='IN' THEN quantity ELSE -quantity END) as net")
            ->value('net');
        $this->assertEquals(30.0, (float) $netStock);
    }

    public function test_view_only_sub_admin_cannot_edit_min_qty_or_transfer_stock(): void
    {
        $viewOnlySubAdmin = $this->createSubAdmin(['view_stock_manager_stock']);
        $locA = Location::firstOrCreate(['name' => 'Main Warehouse']);
        $locB = Location::firstOrCreate(['name' => 'Warehouse B']);

        $product = Product::create([
            'name' => 'ONION FLAKES',
            'type' => 'RAW',
            'unit' => 'KG',
            'threshold' => 10,
            'is_active' => true,
        ]);

        Stock::create([
            'product_id' => $product->id,
            'user_id' => $viewOnlySubAdmin->id,
            'location_id' => $locA->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 100,
            'transaction_type' => 'IN',
        ]);

        $pageRes = $this->withSession(['auth_user' => $viewOnlySubAdmin->toArray()])
            ->get('/sub_admin/stock-manager/stock');
        $pageRes->assertStatus(200);
        $this->assertStringContainsString('window.isReadOnly = true;', $pageRes->getContent());
        $this->assertStringNotContainsString("adminSetLimit('{$product->id}'", $pageRes->getContent());
        $this->assertStringNotContainsString("adminAdjustStock('{$product->id}'", $pageRes->getContent());

        // Min qty and stock adjustment mutations forbidden
        $this->withSession(['auth_user' => $viewOnlySubAdmin->toArray()])
            ->postJson('/sub_admin/stock/limit', [
                'product_id' => $product->id,
                'stage' => 'RAW',
                'grade' => 'NONE',
                'alert_limit' => 25,
            ])->assertStatus(403);

        $this->withSession(['auth_user' => $viewOnlySubAdmin->toArray()])
            ->postJson('/sub_admin/stock/adjust', [
                'product_id' => $product->id,
                'stage' => 'RAW',
                'grade' => 'NONE',
                'quantity' => 5,
                'adjust_type' => 'add',
                'location' => $locA->name,
            ])->assertStatus(403);

        // Location transfer mutation forbidden
        $this->withSession(['auth_user' => $viewOnlySubAdmin->toArray()])
            ->postJson('/sub_admin/api/stock/locations/transfer', [
                'product_id' => $product->id,
                'stage' => 'RAW',
                'grade' => 'NONE',
                'from_location' => $locA->name,
                'to_location' => $locB->name,
                'quantity' => 10,
            ])->assertStatus(403);
    }

    public function test_sub_admin_location_transfer_preserves_total_stock_with_zero_data_loss(): void
    {
        $subAdmin = $this->createSubAdmin(['view_stock_manager_stock', 'edit_stock_manager_stock']);
        $locA = Location::firstOrCreate(['name' => 'Main Warehouse']);
        $locB = Location::firstOrCreate(['name' => 'Warehouse B']);

        $product = Product::create([
            'name' => 'GARLIC GRANULES',
            'type' => 'SEMI',
            'unit' => 'KG',
            'threshold' => 5,
            'is_active' => true,
        ]);

        Stock::create([
            'product_id' => $product->id,
            'user_id' => $subAdmin->id,
            'location_id' => $locA->id,
            'stage' => 'SEMI',
            'grade' => 'NONE',
            'quantity' => 50,
            'transaction_type' => 'IN',
        ]);

        // Over-transfer must fail with 422 and leave stock untouched
        $overRes = $this->withSession(['auth_user' => $subAdmin->toArray()])
            ->postJson('/sub_admin/api/stock/locations/transfer', [
                'product_id' => $product->id,
                'stage' => 'SEMI',
                'grade' => 'NONE',
                'from_location' => $locA->name,
                'to_location' => $locB->name,
                'quantity' => 60,
            ]);
        $overRes->assertStatus(422);

        // Valid fractional transfer (12.345 kg) succeeds
        $okRes = $this->withSession(['auth_user' => $subAdmin->toArray()])
            ->postJson('/sub_admin/api/stock/locations/transfer', [
                'product_id' => $product->id,
                'stage' => 'SEMI',
                'grade' => 'NONE',
                'from_location' => $locA->name,
                'to_location' => $locB->name,
                'quantity' => 12.345,
            ]);
        $okRes->assertStatus(200)->assertJson(['success' => true]);

        // Verify per-location and total stock invariant (zero data loss)
        $breakdown = $this->withSession(['auth_user' => $subAdmin->toArray()])
            ->getJson("/sub_admin/api/stock/locations?product_id={$product->id}&stage=SEMI&grade=NONE")
            ->assertStatus(200)
            ->json('breakdown');

        $locAQty = collect($breakdown)->firstWhere('name', $locA->name)['quantity'] ?? 0;
        $locBQty = collect($breakdown)->firstWhere('name', $locB->name)['quantity'] ?? 0;

        $this->assertEquals(37.655, round((float) $locAQty, 3));
        $this->assertEquals(12.345, round((float) $locBQty, 3));
        $this->assertEquals(50.0, round((float) $locAQty + (float) $locBQty, 3));
    }

    public function test_stock_manager_action_sorts_storage_locations_by_highest_quantity_first(): void
    {
        $stockManager = User::create([
            'name' => 'Stock Manager Sorter',
            'username' => 'sm_sort_' . uniqid(),
            'phone' => '+91 9898' . random_int(100000, 999999),
            'password' => Hash::make('password123'),
            'role' => 'STOCK_MANAGER',
            'status' => 'ACTIVE',
            'permissions' => ['view_stock_manager_action', 'edit_stock_manager_action'],
        ]);

        $acRoom = Location::firstOrCreate(['name' => 'AC ROOM']);
        $coldStorage = Location::firstOrCreate(['name' => 'COLD STORAGE']);
        $dispatchRack = Location::firstOrCreate(['name' => 'DISPATCH RACK']);

        $product = Product::create([
            'name' => 'AMLA POWDER',
            'type' => 'RAW',
            'unit' => 'KG',
            'threshold' => 5,
            'is_active' => true,
        ]);

        // Put 5 kg in DISPATCH RACK, 10 kg in COLD STORAGE, 0 kg in AC ROOM
        Stock::create([
            'product_id' => $product->id,
            'user_id' => $stockManager->id,
            'location_id' => $dispatchRack->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 5,
            'transaction_type' => 'IN',
        ]);
        Stock::create([
            'product_id' => $product->id,
            'user_id' => $stockManager->id,
            'location_id' => $coldStorage->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 10,
            'transaction_type' => 'IN',
        ]);

        // API breakdown must return highest quantity first: 10 (COLD STORAGE), 5 (DISPATCH RACK), then 0s alphabetically (AC ROOM)
        $apiRes = $this->withSession(['auth_user' => $stockManager->toArray()])
            ->getJson("/stock_manager/api/stock/locations?product_id={$product->id}&stage=RAW&grade=NONE")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $breakdown = collect($apiRes->json('breakdown'))
            ->filter(fn ($row) => in_array($row['name'], ['AC ROOM', 'COLD STORAGE', 'DISPATCH RACK'], true))
            ->values();

        $this->assertSame(['COLD STORAGE', 'DISPATCH RACK', 'AC ROOM'], $breakdown->pluck('name')->all());
        $this->assertEquals([10.0, 5.0, 0.0], $breakdown->map(fn ($r) => (float) $r['quantity'])->all());

        // Action view must include the descending-quantity dropdown sorter
        $pageRes = $this->withSession(['auth_user' => $stockManager->toArray()])
            ->get('/stock_manager/action')
            ->assertStatus(200);
        $this->assertStringContainsString('Sort locations by available quantity descending', $pageRes->getContent());
    }

    public function test_stock_manager_min_qty_highlights_quantity_in_admin_stock_including_zero_qty(): void
    {
        $admin = User::create([
            'name' => 'Admin Tester',
            'username' => 'admin_hl_' . uniqid(),
            'phone' => '+91 9898' . random_int(100000, 999999),
            'password' => Hash::make('password123'),
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);
        $stockManager = User::create([
            'name' => 'Stock Manager Setter',
            'username' => 'sm_hl_' . uniqid(),
            'phone' => '+91 9898' . random_int(100000, 999999),
            'password' => Hash::make('password123'),
            'role' => 'STOCK_MANAGER',
            'status' => 'ACTIVE',
            'permissions' => ['view_stock_manager_home', 'view_stock_manager_stock', 'edit_stock_manager_stock'],
        ]);

        $loc = Location::firstOrCreate(['name' => 'Main Warehouse']);

        // 1. Positive stock (15 kg), threshold initially 0
        $prodPos = Product::create([
            'name' => 'ALOE VERA POWDER',
            'type' => 'RAW',
            'unit' => 'KG',
            'threshold' => 0,
            'is_active' => true,
        ]);
        Stock::create([
            'product_id' => $prodPos->id,
            'user_id' => $stockManager->id,
            'location_id' => $loc->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 15,
            'transaction_type' => 'IN',
        ]);

        // 2. Zero-net stock (IN 5 then OUT 5 = 0 kg), threshold initially 0
        $prodZero = Product::create([
            'name' => 'BASIL POWDER',
            'type' => 'RAW',
            'unit' => 'KG',
            'threshold' => 0,
            'is_active' => true,
        ]);
        Stock::create([
            'product_id' => $prodZero->id,
            'user_id' => $stockManager->id,
            'location_id' => $loc->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 5,
            'transaction_type' => 'IN',
        ]);
        Stock::create([
            'product_id' => $prodZero->id,
            'user_id' => $stockManager->id,
            'location_id' => $loc->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 5,
            'transaction_type' => 'OUT',
        ]);

        // 3. Adequate stock (100 kg > min_qty 10) must NOT be highlighted
        $prodOk = Product::create([
            'name' => 'CARDAMOM POWDER',
            'type' => 'RAW',
            'unit' => 'KG',
            'threshold' => 10,
            'is_active' => true,
        ]);
        Stock::create([
            'product_id' => $prodOk->id,
            'user_id' => $stockManager->id,
            'location_id' => $loc->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 100,
            'transaction_type' => 'IN',
        ]);

        // Stock Manager sets min_qty on both low items via /stock_manager/stock/limit
        $this->withSession(['auth_user' => $stockManager->toArray()])
            ->postJson('/stock_manager/stock/limit', [
                'product_id' => $prodPos->id,
                'stage' => 'RAW',
                'grade' => 'NONE',
                'alert_limit' => 25,
            ])->assertStatus(200);

        $this->withSession(['auth_user' => $stockManager->toArray()])
            ->postJson('/stock_manager/stock/limit', [
                'product_id' => $prodZero->id,
                'stage' => 'RAW',
                'grade' => 'NONE',
                'alert_limit' => 10,
            ])->assertStatus(200);

        // Verify /admin/stock highlights BOTH low rows and quantities (including 0.00 kg), but not adequate stock
        $adminRes = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/stock')
            ->assertStatus(200);
        $html = $adminRes->getContent();

        $tbodyStart = strpos($html, '<tbody id="raw-stock-tbody">');
        $tbodyEnd = strpos($html, '</tbody>', $tbodyStart);
        $tbodyHtml = substr($html, $tbodyStart, $tbodyEnd - $tbodyStart);

        $this->assertSame(2, substr_count($tbodyHtml, 'class="low-stock-row"'));
        $this->assertSame(2, substr_count($tbodyHtml, 'class="low-qty-badge"'));
        $this->assertStringContainsString('<span>⚠</span> 15.00', $tbodyHtml);
        $this->assertStringContainsString('<span>⚠</span> 0.00', $tbodyHtml);
        $this->assertStringNotContainsString('<span>⚠</span> 100.00', $tbodyHtml);
        $this->assertStringContainsString('id="stock-low-badge-count" style="">2</span>', $html);
        $this->assertStringContainsString('id="raw-low-count-text">2</strong>', $html);

        // Reverse direction: Admin updates CARDAMOM POWDER min_qty -> 150 via /admin/stock/limit
        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/stock/limit', [
                'product_id' => $prodOk->id,
                'stage' => 'RAW',
                'grade' => 'NONE',
                'alert_limit' => 150,
            ])->assertStatus(200);

        // BOTH /stock_manager/stock and /admin/stock must highlight all 3 items cleanly
        $smHtml = $this->withSession(['auth_user' => $stockManager->toArray()])
            ->get('/stock_manager/stock')
            ->assertStatus(200)
            ->getContent();
        $smStart = strpos($smHtml, '<tbody id="raw-stock-tbody">');
        $smEnd = strpos($smHtml, '</tbody>', $smStart);
        $smTbody = substr($smHtml, $smStart, $smEnd - $smStart);
        $this->assertSame(3, substr_count($smTbody, 'class="low-stock-row"'));
        $this->assertSame(3, substr_count($smTbody, 'class="low-qty-badge"'));
        $this->assertStringContainsString('<span>⚠</span> 100.00', $smTbody);

        $adminHtml2 = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/stock')
            ->assertStatus(200)
            ->getContent();
        $adStart = strpos($adminHtml2, '<tbody id="raw-stock-tbody">');
        $adEnd = strpos($adminHtml2, '</tbody>', $adStart);
        $adTbody = substr($adminHtml2, $adStart, $adEnd - $adStart);
        $this->assertSame(3, substr_count($adTbody, 'class="low-stock-row"'));
        $this->assertSame(3, substr_count($adTbody, 'class="low-qty-badge"'));
        $this->assertStringContainsString('<span>⚠</span> 100.00', $adTbody);

        // Live API endpoints return matching alert_limit & quantity for both roles
        $adminLive = collect($this->withSession(['auth_user' => $admin->toArray()])->getJson('/admin/stock/live')->assertStatus(200)->json('data'));
        $smLive = collect($this->withSession(['auth_user' => $stockManager->toArray()])->getJson('/stock_manager/stock/live')->assertStatus(200)->json('data'));
        foreach ([$prodPos->id => 25.0, $prodZero->id => 10.0, $prodOk->id => 150.0] as $pid => $expectedLimit) {
            $aRow = $adminLive->firstWhere('productId', $pid);
            $sRow = $smLive->firstWhere('productId', $pid);
            $this->assertEquals($expectedLimit, (float) $aRow['alert_limit']);
            $this->assertEquals($expectedLimit, (float) $sRow['alert_limit']);
            $this->assertEquals((float) $aRow['quantity'], (float) $sRow['quantity']);
        }

        // /admin/home and /stock_manager/home must show the exact matching low-stock product count (all 3 RAW items including 0.00 kg)
        $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/home')
            ->assertStatus(200)
            ->assertSee('Raw Material Low Stock: 3')
            ->assertSee('type=raw&low_stock=1');

        $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/stock?type=raw&low_stock=1')
            ->assertStatus(200)
            ->assertSee('ALOE VERA POWDER')
            ->assertSee('BASIL POWDER')
            ->assertSee('CARDAMOM POWDER');

        $this->withSession(['auth_user' => $stockManager->toArray()])
            ->get('/stock_manager/home')
            ->assertStatus(200)
            ->assertSee('Raw Material Low Stock: 3');
    }
}
