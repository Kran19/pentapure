<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockManagerActionTest extends TestCase
{
    use RefreshDatabase;

    protected User $stockManager;
    protected Product $product;
    protected Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stockManager = User::create([
            'name' => 'Stock Manager Test',
            'email' => 'sm_action_test@pentapure.com',
            'username' => 'sm_action_test',
            'password' => 'stock@123',
            'role' => 'STOCK_MANAGER',
            'status' => 'ACTIVE',
        ]);

        $this->location = Location::firstOrCreate(['name' => 'Main Warehouse']);
        Location::firstOrCreate(['name' => 'Cold Room']);

        $this->product = Product::firstOrCreate([
            'name' => 'DEHYDRATED AMCHUR FLAKES (FG)',
        ], [
            'type' => 'FINISHED',
            'unit' => 'kg',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_stock_manager_action_page_loads_with_locations_and_action_type(): void
    {
        $response = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->get('/stock_manager/action');

        $response->assertStatus(200);
        $response->assertSee('Action Type *');
        $response->assertSee('Stock Inward');
        $response->assertSee('Stock Outward');
        $response->assertSee('SELECT LOCATIONS & QUANTITIES', false);
        $response->assertSee('sm-action-total-qty');
        $response->assertSee('Select Storage Location');
        $response->assertSee('sm-total-qty-input');
    }

    public function test_stock_locations_api_accessible_with_and_without_prefix(): void
    {
        Stock::create([
            'product_id' => $this->product->id,
            'user_id' => $this->stockManager->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'location_id' => $this->location->id,
            'quantity' => 25.0,
            'transaction_type' => 'IN',
        ]);

        // With prefix
        $responsePrefixed = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->getJson("/stock_manager/api/stock/locations?product_id={$this->product->id}&stage=ALL&grade=ALL");

        $responsePrefixed->assertStatus(200);
        $responsePrefixed->assertJson(['success' => true]);
        $this->assertEquals(25.0, $responsePrefixed->json('breakdown.0.quantity'));

        // Without prefix (global route)
        $responseGlobal = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->getJson("/api/stock/locations?product_id={$this->product->id}&stage=ALL&grade=ALL");

        $responseGlobal->assertStatus(200);
        $responseGlobal->assertJson(['success' => true]);
        $this->assertEquals(25.0, $responseGlobal->json('breakdown.0.quantity'));
    }

    public function test_stock_manager_can_record_inward_and_calculate_total(): void
    {
        $response = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->postJson('/stock_manager/action', [
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'ALL',
            'location_splits' => [
                ['location' => 'Main Warehouse', 'quantity' => 50.0],
            ],
            'notes' => 'Initial stock arrival',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertEquals(50.0, $this->product->totalAvailableStock());

        $this->assertDatabaseHas('stocks', [
            'product_id' => $this->product->id,
            'transaction_type' => 'IN',
            'quantity' => 50.0,
            'grade' => 'NONE',
        ]);
    }

    public function test_stock_manager_can_record_outward_and_validates_insufficient_stock(): void
    {
        Stock::create([
            'product_id' => $this->product->id,
            'user_id' => $this->stockManager->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'location_id' => $this->location->id,
            'quantity' => 20.0,
            'transaction_type' => 'IN',
        ]);

        // Attempt outward of 30 kg when only 20 kg available -> should fail with 400
        $failResponse = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->postJson('/stock_manager/outward', [
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'ALL',
            'location_splits' => [
                ['location' => 'Main Warehouse', 'quantity' => 30.0],
            ],
            'notes' => 'Attempting outward beyond stock',
        ]);

        $failResponse->assertStatus(400);
        $failResponse->assertJson(['success' => false]);

        // Attempt outward of 15 kg when 20 kg available -> should succeed
        $successResponse = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->postJson('/stock_manager/outward', [
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'ALL',
            'location_splits' => [
                ['location' => 'Main Warehouse', 'quantity' => 15.0],
            ],
            'notes' => 'Dispatched 15 kg to customer',
        ]);

        $successResponse->assertStatus(200);
        $successResponse->assertJson(['success' => true]);

        $this->assertEquals(5.0, $this->product->totalAvailableStock());
    }

    public function test_admin_and_stock_manager_can_export_stock_csv(): void
    {
        $admin = User::create([
            'name' => 'Admin Stock User',
            'email' => 'admin_stock_user@pentapure.com',
            'username' => 'admin_stock_user',
            'password' => 'admin@123',
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);

        // Insert some stock
        Stock::create([
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'A',
            'location_id' => $this->location->id,
            'quantity' => 50,
            'transaction_type' => 'IN',
            'user_id' => $admin->id,
        ]);

        // 1. Admin stock page has Export CSV button
        $pageResponse = $this->withSession([
            'auth_user' => $admin->toArray(),
        ])->get('/admin/stock');
        $pageResponse->assertStatus(200);
        $pageResponse->assertSee('Export CSV');
        $pageResponse->assertSee('adminExportStockCsv');

        // 2. Admin export CSV endpoint
        $csvResponse = $this->withSession([
            'auth_user' => $admin->toArray(),
        ])->post('/admin/stock/csv', [
            'stages' => 'FINISHED',
        ]);
        $csvResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', $csvResponse->headers->get('content-type'));

        // Capture streamed response content
        ob_start();
        $csvResponse->sendContent();
        $csvContent = ob_get_clean();

        $this->assertStringContainsString('PENTAPURE LIVE STOCK AS ON DATE', $csvContent);
        $this->assertStringContainsString('Included Stages:', $csvContent);
        $this->assertStringContainsString('Product Name', $csvContent);
        $this->assertStringContainsString('Location Breakdown', $csvContent);
        $this->assertStringContainsString('Available Qty', $csvContent);
        $this->assertStringContainsString('DEHYDRATED AMCHUR FLAKES (FG)', $csvContent);
        $this->assertStringContainsString('Main Warehouse', $csvContent);
        $this->assertStringContainsString('TOTAL STOCK VALUATION (REF):', $csvContent);
    }

    public function test_stock_manager_home_shows_low_stock_alerts_when_stock_is_low(): void
    {
        // Set threshold on product
        $this->product->update(['threshold' => 100.0]);

        // Create stock with 20 kg (low stock)
        Stock::create([
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'A',
            'location_id' => $this->location->id,
            'quantity' => 20,
            'transaction_type' => 'IN',
            'user_id' => $this->stockManager->id,
        ]);

        $response = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->get('/stock_manager/home');

        $response->assertStatus(200);
        $response->assertSee('FG Low Stock: 1');
        $response->assertSee('type=finished&amp;low_stock=1', false);
    }

    public function test_stock_manager_stock_view_shows_low_stock_in_red_and_ranked_on_top(): void
    {
        // Product 1: low stock (threshold 100, stock 20)
        $this->product->update(['threshold' => 100.0, 'name' => 'Low Stock Amchur']);
        Stock::create([
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'A',
            'location_id' => $this->location->id,
            'quantity' => 20,
            'transaction_type' => 'IN',
            'user_id' => $this->stockManager->id,
        ]);

        // Product 2: normal stock (threshold 10, stock 50)
        $normalProduct = Product::create([
            'name' => 'Adequate Stock Garlic',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'threshold' => 10.0,
            'rate' => 150.0,
            'is_active' => true,
        ]);
        Stock::create([
            'product_id' => $normalProduct->id,
            'stage' => 'FINISHED',
            'grade' => 'A',
            'location_id' => $this->location->id,
            'quantity' => 50,
            'transaction_type' => 'IN',
            'user_id' => $this->stockManager->id,
        ]);

        $response = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->get('/stock_manager/stock');

        $response->assertStatus(200);
        $content = $response->getContent();

        // Must show low stock badge & row class
        $this->assertStringContainsString('low-stock-row', $content);
        $this->assertStringContainsString('low-qty-badge', $content);
        $this->assertStringContainsString('Low Stock Ranked on Top', $content);

        // Low stock item must appear before the normal item in HTML
        $posLow = strpos($content, 'Low Stock Amchur');
        $posNormal = strpos($content, 'Adequate Stock Garlic');
        $this->assertTrue($posLow !== false && $posNormal !== false && $posLow < $posNormal, 'Low stock product should be sorted before normal product');
    }

    public function test_stock_manager_stock_csv_export_hides_financial_valuation_columns(): void
    {
        $csvResponse = $this->withSession([
            'auth_user' => $this->stockManager->toArray(),
        ])->post('/stock_manager/stock/csv', [
            'stages' => 'FINISHED',
        ]);
        $csvResponse->assertStatus(200);

        ob_start();
        $csvResponse->sendContent();
        $csvContent = ob_get_clean();

        $this->assertStringContainsString('PENTAPURE LIVE STOCK AS ON DATE', $csvContent);
        $this->assertStringContainsString('Live Stock Report', $csvContent);
        $this->assertStringContainsString('Product Name', $csvContent);
        $this->assertStringContainsString('Location Breakdown', $csvContent);
        $this->assertStringContainsString('TOTAL QUANTITY:', $csvContent);
        $this->assertStringNotContainsString('TOTAL STOCK VALUATION (REF):', $csvContent);
        $this->assertStringNotContainsString('Rate (Ref Rs.)', $csvContent);
    }

    public function test_stock_manager_can_delete_and_clear_history(): void
    {
        $stock = Stock::create([
            'product_id' => $this->product->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'location_id' => $this->location->id,
            'quantity' => 50,
            'transaction_type' => 'IN',
            'user_id' => $this->stockManager->id,
            'notes' => 'Test entry for deletion',
        ]);

        $this->assertDatabaseHas('stocks', ['id' => $stock->id]);

        // 1. Delete single stock history
        $delRes = $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->deleteJson('/stock_manager/history/' . $stock->id);
        $delRes->assertStatus(200);
        $delRes->assertJson(['success' => true]);
        $this->assertDatabaseMissing('stocks', ['id' => $stock->id]);

        // 2. Add more entries and clear all
        Stock::create([
            'product_id' => $this->product->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'location_id' => $this->location->id,
            'quantity' => 10,
            'transaction_type' => 'IN',
            'user_id' => $this->stockManager->id,
        ]);
        $this->assertGreaterThan(0, Stock::count());

        $clearRes = $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->postJson('/stock_manager/history/clear');
        $clearRes->assertStatus(200);
        $clearRes->assertJson(['success' => true]);
        $this->assertEquals(0, Stock::count());
    }

    public function test_stock_manager_action_renders_product_smart_search_with_stage_grades_and_avail(): void
    {
        $gradeA = \App\Models\Grade::firstOrCreate(['name' => '80 MESH']);
        $pmProduct = Product::create([
            'name' => 'CORRUGATED MASTER CARTON',
            'type' => 'PACKAGING',
            'unit' => 'pcs',
            'threshold' => 10,
            'is_active' => true,
        ]);
        $pmProduct->grades()->attach($gradeA->id);

        Stock::create([
            'product_id' => $pmProduct->id,
            'user_id' => $this->stockManager->id,
            'stage' => 'PACKAGING',
            'grade' => '80 MESH',
            'location_id' => $this->location->id,
            'quantity' => 42.5,
            'transaction_type' => 'IN',
        ]);

        $response = $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->get('/stock_manager/action')
            ->assertStatus(200);

        $html = $response->getContent();
        $this->assertStringContainsString('Smart Search', $html);
        $this->assertStringContainsString('initSmProductSelect2', $html);
        $this->assertStringContainsString('sm-product-select2-dropdown', $html);
        $this->assertStringContainsString('select2:open.smFocus', $html);
        $this->assertStringContainsString('data-name="CORRUGATED MASTER CARTON"', $html);
        $this->assertStringContainsString('data-stage="PM"', $html);
        $this->assertStringContainsString('data-avail="42.5"', $html);
        $this->assertStringContainsString('data-grades="80 MESH"', $html);
    }

    public function test_stock_manager_action_requires_mandatory_notes_for_inward_and_outward(): void
    {
        $pageRes = $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->get('/stock_manager/action')
            ->assertStatus(200);

        $html = $pageRes->getContent();
        $this->assertStringContainsString('id="sm-notes" name="notes" required', $html);
        $this->assertStringContainsString('Notes Required', $html);

        // 1. Inward without notes -> 422 validation error, 0 stock created
        $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->postJson('/stock_manager/action', [
                'product_id' => $this->product->id,
                'stage' => 'FINISHED',
                'grade' => 'ALL',
                'location_splits' => [
                    ['location' => $this->location->name, 'quantity' => 10.0],
                ],
                'notes' => '   ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('notes');

        $this->assertEquals(0, Stock::count());

        // Seed 20 kg with valid notes so outward test has available stock
        Stock::create([
            'product_id' => $this->product->id,
            'user_id' => $this->stockManager->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'location_id' => $this->location->id,
            'quantity' => 20.0,
            'transaction_type' => 'IN',
        ]);

        // 2. Outward without notes -> 422 validation error, stock unchanged
        $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->postJson('/stock_manager/outward', [
                'product_id' => $this->product->id,
                'stage' => 'FINISHED',
                'grade' => 'ALL',
                'location_splits' => [
                    ['location' => $this->location->name, 'quantity' => 5.0],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('notes');

        $this->assertEquals(20.0, $this->product->totalAvailableStock());
    }

    public function test_stock_manager_action_shows_only_created_product_grades_or_na_and_never_all_grades(): void
    {
        $gradeDefault = \App\Models\Grade::firstOrCreate(['name' => 'N/A']);
        $grade80 = \App\Models\Grade::firstOrCreate(['name' => '80 MESH']);
        $grade60 = \App\Models\Grade::firstOrCreate(['name' => '60 MESH']);
        $gradeOther = \App\Models\Grade::firstOrCreate(['name' => 'EXTRA UNASSIGNED']);

        // 1. Product with created grades (plus default N/A attached)
        $withGrades = Product::create([
            'name' => 'TOMATO POWDER WITH GRADES',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'is_active' => true,
        ]);
        $withGrades->grades()->attach([$gradeDefault->id, $grade80->id, $grade60->id]);

        // 2. Product without any created grade
        $withoutGrades = Product::create([
            'name' => 'TOMATO POWDER PLAIN',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'is_active' => true,
        ]);

        // 3. Product with only real created grades (no N/A)
        $onlyNamedGrades = Product::create([
            'name' => 'CARROT POWDER ONLY NAMED',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'is_active' => true,
        ]);
        $onlyNamedGrades->grades()->attach([$grade80->id, $grade60->id]);

        // 4. Product with only N/A attached
        $onlyNa = Product::create([
            'name' => 'GINGER POWDER ONLY NA',
            'type' => 'RAW',
            'unit' => 'KG',
            'is_active' => true,
        ]);
        $onlyNa->grades()->attach([$gradeDefault->id]);

        $response = $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->get('/stock_manager/action')
            ->assertStatus(200);

        $html = $response->getContent();
        $this->assertStringNotContainsString('ALL GRADES', $html);
        $this->assertStringContainsString('<option value="NONE">N/A</option>', $html);
        $this->assertStringContainsString("gradeSelect.innerHTML = '<option value=\"NONE\">N/A</option>'", $html);
        $this->assertStringContainsString("select2:select.smProd select2:clear.smProd", $html);
        $this->assertStringContainsString("onProductChange(\$(this).val() || '');", $html);

        // Extract allMasterProducts JSON embedded in the page
        $this->assertSame(1, preg_match('/const allMasterProducts = (\[.*?\]);/s', $html, $matches));
        $masterProducts = collect(json_decode($matches[1], true));

        $prodWithGrades = $masterProducts->firstWhere('id', $withGrades->id);
        $prodOnlyNamed = $masterProducts->firstWhere('id', $onlyNamedGrades->id);
        $prodWithoutGrades = $masterProducts->firstWhere('id', $withoutGrades->id);
        $prodOnlyNa = $masterProducts->firstWhere('id', $onlyNa->id);

        $this->assertNotNull($prodWithGrades);
        $this->assertSame(['N/A', '80 MESH', '60 MESH'], $prodWithGrades['grades']);
        $this->assertNotContains($gradeOther->name, $prodWithGrades['grades']);

        $this->assertNotNull($prodOnlyNamed);
        $this->assertSame(['80 MESH', '60 MESH'], $prodOnlyNamed['grades']);

        $this->assertNotNull($prodWithoutGrades);
        $this->assertSame([], $prodWithoutGrades['grades']);

        $this->assertNotNull($prodOnlyNa);
        $this->assertSame(['N/A'], $prodOnlyNa['grades']);

        // Admin Products page also shows N/A badge when N/A is assigned alongside other grades
        $admin = User::create([
            'name' => 'Admin Grade Viewer',
            'username' => 'admin_gv_' . uniqid(),
            'phone' => '+91 9898' . random_int(100000, 999999),
            'password' => bcrypt('password123'),
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);
        $prodHtml = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/products')
            ->assertStatus(200)
            ->getContent();
        $rowPos = strpos($prodHtml, 'TOMATO POWDER WITH GRADES');
        $this->assertNotFalse($rowPos);
        $rowEnd = strpos($prodHtml, '</tr>', $rowPos);
        $this->assertNotFalse($rowEnd);
        $rowSlice = substr($prodHtml, $rowPos, $rowEnd - $rowPos);
        $this->assertStringContainsString('>N/A</span>', $rowSlice);
        $this->assertStringContainsString('>80 MESH</span>', $rowSlice);
        $this->assertStringContainsString('>60 MESH</span>', $rowSlice);

        // Submitting inward & outward with N/A normalizes cleanly to NONE in stocks
        $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->postJson('/stock_manager/action', [
                'product_id' => $withoutGrades->id,
                'stage' => 'FINISHED',
                'grade' => 'N/A',
                'location_splits' => [['location' => $this->location->name, 'quantity' => 12.0]],
                'notes' => 'N/A inward check',
            ])->assertStatus(200);

        $this->assertDatabaseHas('stocks', [
            'product_id' => $withoutGrades->id,
            'grade' => 'NONE',
            'quantity' => 12.0,
            'transaction_type' => 'IN',
        ]);

        $this->withSession(['auth_user' => $this->stockManager->toArray()])
            ->postJson('/stock_manager/outward', [
                'product_id' => $withoutGrades->id,
                'stage' => 'FINISHED',
                'grade' => 'N/A',
                'location_splits' => [['location' => $this->location->name, 'quantity' => 4.0]],
                'notes' => 'N/A outward check',
            ])->assertStatus(200);

        $this->assertEquals(8.0, $withoutGrades->totalAvailableStock());
    }
}


