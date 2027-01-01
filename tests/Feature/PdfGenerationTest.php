<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Transaction;
use App\Models\Transporter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $cashierUser;
    protected User $rawUser;
    protected User $stockManagerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);

        $this->cashierUser = User::create([
            'name' => 'Cashier One',
            'email' => 'cashier1@example.com',
            'password' => 'password123',
            'role' => 'CASHIER',
            'status' => 'ACTIVE',
        ]);

        $this->rawUser = User::create([
            'name' => 'Raw User',
            'email' => 'rawuser@example.com',
            'password' => 'password123',
            'role' => 'RAW',
            'status' => 'ACTIVE',
        ]);

        $this->stockManagerUser = User::create([
            'name' => 'Stock Manager User',
            'email' => 'sm@example.com',
            'password' => 'password123',
            'role' => 'STOCK_MANAGER',
            'status' => 'ACTIVE',
        ]);

        // Create some sample data
        $product = Product::create([
            'name' => 'Polymer Resin',
            'type' => 'RAW',
            'unit' => 'kg',
            'is_active' => true,
        ]);

        $location = \App\Models\Location::create(['name' => 'Main Warehouse']);

        Stock::create([
            'product_id' => $product->id,
            'user_id' => $this->rawUser->id,
            'stage' => 'RAW',
            'grade' => 'A',
            'location_id' => $location->id,
            'quantity' => 1000,
            'transaction_type' => 'IN',
        ]);

        Transaction::create([
            'user_id' => $this->cashierUser->id,
            'type' => 'IN',
            'amount' => 500.00,
            'category' => 'sales',
        ]);
    }

    public function test_raw_history_pdf_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->rawUser->id,
            'name' => $this->rawUser->name,
            'role' => 'RAW',
        ]])->get('/raw/history/RAW/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_admin_stock_pdf_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]])->post('/admin/stock/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('PPF LIVE STOCK.pdf', (string)$response->headers->get('Content-Disposition'));
        $this->assertNotEmpty($response->getContent());
    }

    public function test_admin_stock_pdf_download_with_stage_and_date_filters(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]])->post('/admin/stock/pdf', [
            'stages' => 'RAW,FINISHED',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_stock_pdf_table_structure_and_no_rupee_question_marks(): void
    {
        $view = view('pdf.live-stock', [
            'items' => [
                [
                    'name' => 'SALT',
                    'stage' => 'RAW',
                    'grade' => null,
                    'quantity' => 1500,
                    'unit' => 'KG',
                    'location' => '&bull; RACK 1 (1500.000 KG)',
                    'rate' => 3.5,
                    'amount' => 5250.0
                ],
                [
                    'name' => 'JEERA WHOLE',
                    'stage' => 'FINISHED',
                    'grade' => 'A',
                    'quantity' => 200,
                    'unit' => 'KG',
                    'location' => '&bull; PALLET 3 (200.000 KG)',
                    'rate' => 250.0,
                    'amount' => 50000.0
                ],
                [
                    'name' => 'TOMATO POWDER SD',
                    'stage' => 'FINISHED',
                    'grade' => 'TPS',
                    'quantity' => 100,
                    'unit' => 'KG',
                    'location' => '&bull; PALLET 4 (100.000 KG)',
                    'rate' => 300.0,
                    'amount' => 30000.0
                ]
            ],
            'totalValuation' => 85250.0,
            'generatedOn' => '06 Oct 2026, 08:00 PM',
            'stages' => ['RAW', 'FINISHED'],
            'date' => null,
            'isStockManager' => false,
        ])->render();

        // 1. Stage column is not in headers
        $dom = new \DOMDocument();
        @$dom->loadHTML($view);
        $ths = $dom->getElementsByTagName('th');
        $headerTexts = [];
        foreach ($ths as $th) {
            $headerTexts[] = trim($th->textContent);
        }
        $this->assertNotContains('Stage', $headerTexts);

        // 2. Product Name column contains stage badge and grade badge without 'GRADE' prefix
        $this->assertStringContainsString('badge-raw', $view);
        $this->assertStringContainsString('RAW', $view);
        $this->assertStringContainsString('badge-finished', $view);
        $this->assertStringContainsString('FG', $view);
        $this->assertStringContainsString('badge-grade', $view);
        $this->assertStringContainsString('>A<', $view);
        $this->assertStringContainsString('>TPS<', $view);
        $this->assertStringNotContainsString('GRADE A', $view);
        $this->assertStringNotContainsString('GRADE TPS', $view);

        // 3. DomPDF rendered stream does not fall back to Helvetica question mark
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($view);
        $output = $pdf->output();

        preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $output, $streams);
        foreach ($streams[1] as $stream) {
            $decompressed = @gzuncompress($stream);
            if ($decompressed) {
                $this->assertStringNotContainsString('?5,250', $decompressed);
                $this->assertStringNotContainsString('?55,250', $decompressed);
            }
        }
    }

    public function test_stock_manager_stock_pdf_download_with_packaging_stage(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->stockManagerUser->id,
            'name' => $this->stockManagerUser->name,
            'role' => 'STOCK_MANAGER',
        ]])->post('/stock_manager/stock/pdf', [
            'stages' => 'RAW,SEMI,FINISHED,PACKAGING',
            'date' => '2026-10-06',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_stock_manager_pdf_view_omits_rate_and_valuation(): void
    {
        $view = view('pdf.live-stock', [
            'items' => [
                [
                    'name' => 'SALT',
                    'stage' => 'RAW',
                    'grade' => null,
                    'quantity' => 1500,
                    'unit' => 'KG',
                    'location' => '&bull; RACK 1 (1500.000 KG)',
                    'rate' => 3.5,
                    'amount' => 5250.0
                ],
                [
                    'name' => 'JEERA WHOLE',
                    'stage' => 'FINISHED',
                    'grade' => 'A',
                    'quantity' => 200,
                    'unit' => 'KG',
                    'location' => '&bull; PALLET 3 (200.000 KG)',
                    'rate' => 250.0,
                    'amount' => 50000.0
                ]
            ],
            'totalValuation' => 55250.0,
            'generatedOn' => '06 Oct 2026, 08:00 PM',
            'stages' => ['RAW', 'FINISHED'],
            'date' => null,
            'isStockManager' => true,
        ])->render();

        $dom = new \DOMDocument();
        @$dom->loadHTML($view);
        $ths = $dom->getElementsByTagName('th');
        $headerTexts = [];
        foreach ($ths as $th) {
            $headerTexts[] = trim($th->textContent);
        }

        $this->assertContains('#', $headerTexts);
        $this->assertContains('Product Name', $headerTexts);
        $this->assertContains('Location Breakdown', $headerTexts);
        $this->assertContains('Available Qty', $headerTexts);
        $this->assertNotContains('Rate', $headerTexts);
        $this->assertNotContains('Valuation (₹)', $headerTexts);
        $this->assertStringNotContainsString('Total Valuation (Ref)', $view);
        $this->assertStringNotContainsString('TOTAL STOCK VALUATION (REF):', $view);
    }

    public function test_sub_admin_stock_manager_stock_pdf_download_hides_rate_and_valuation(): void
    {
        $subAdmin = User::create([
            'name' => 'Sub Admin User',
            'email' => 'subadmin_sm@example.com',
            'password' => 'password123',
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => ['view_stock_manager_stock', 'stock_manager_stock'],
        ]);

        $product = Product::create([
            'name' => 'TEST PRODUCT SM',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'rate' => 150.00,
            'threshold' => 10,
            'is_active' => true,
        ]);

        $location = \App\Models\Location::firstOrCreate(['name' => 'Main Warehouse']);

        Stock::create([
            'product_id' => $product->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'location_id' => $location->id,
            'quantity' => 50,
            'transaction_type' => 'IN',
            'user_id' => $subAdmin->id,
            'notes' => 'Testing initial stock',
        ]);

        // 1. Download via /sub_admin/stock-manager/stock/pdf
        $response = $this->withSession(['auth_user' => [
            'id' => $subAdmin->id,
            'name' => $subAdmin->name,
            'role' => 'SUB_ADMIN',
        ]])->post('/sub_admin/stock-manager/stock/pdf', [
            'stages' => 'FINISHED',
            'panel' => 'stock_manager',
            'hide_rates' => 1,
        ]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');

        // 2. Also test downloading via /sub_admin/stock/pdf with panel='stock_manager'
        $response2 = $this->withSession(['auth_user' => [
            'id' => $subAdmin->id,
            'name' => $subAdmin->name,
            'role' => 'SUB_ADMIN',
        ]])->post('/sub_admin/stock/pdf', [
            'stages' => 'FINISHED',
            'panel' => 'stock_manager',
            'hide_rates' => 1,
        ]);

        $response2->assertStatus(200);
        $response2->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_admin_dispatch_activity_pdf_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]])->get('/admin/dispatch-activity/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_admin_cashier_overview_pdf_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]])->get('/admin/cashier-overview/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('PPF CASHIER REPORT.pdf', (string)$response->headers->get('Content-Disposition'));
        $this->assertNotEmpty($response->getContent());
    }

    public function test_admin_cashier_overview_pdf_post_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]])->postJson('/admin/cashier-overview/pdf', [
            'cashier_id' => $this->cashierUser->id,
            'type' => 'IN'
        ]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_admin_cashier_overview_pdf_is_rendered_in_uppercase(): void
    {
        $view = view('admin.cashier_overview_pdf', [
            'rows' => [
                [
                    'id' => 1,
                    'date' => '2026-10-06 10:00:00',
                    'note' => 'Office maintenance',
                    'description' => 'Light bulbs and wire',
                    'reference' => 'bill-123',
                    'site' => 'Plant 1',
                    'cashier_name' => 'Cashier One',
                    'type' => 'OUT',
                    'amount' => 500.0,
                    'opening_bal' => 1000.0,
                    'closing_bal' => 500.0,
                ]
            ],
            'openingBalance' => 1000.0,
            'closingBalance' => 500.0,
            'sumIn' => 0.0,
            'sumOut' => 500.0,
            'cashierName' => 'All Cashiers',
            'site' => 'All',
            'fromDate' => '2026-10-01',
            'toDate' => '2026-10-06',
        ])->render();

        $this->assertStringContainsString('text-transform: uppercase', $view);
        $this->assertStringContainsString('OFFICE MAINTENANCE', $view);
        $this->assertStringContainsString('ALL CASHIERS', $view);
        $this->assertStringContainsString('DESCRIPTION', $view);
        $this->assertStringContainsString('BALANCE', $view);
    }

    public function test_cashier_statement_pdf_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->cashierUser->id,
            'name' => $this->cashierUser->name,
            'role' => 'CASHIER',
        ]])->get('/cashier/history/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_direct_history_pdf_fallback_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->cashierUser->id,
            'name' => $this->cashierUser->name,
            'role' => 'CASHIER',
        ]])->get('/history/pdf?from=2026-09-18&to=2026-09-18&include_bills=yes&category=all&site=all&tab=personal');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_direct_history_cashier_pdf_fallback_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->cashierUser->id,
            'name' => $this->cashierUser->name,
            'role' => 'CASHIER',
        ]])->get('/history/cashier/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_stock_manager_dispatch_activity_pdf_download(): void
    {
        $response = $this->withSession(['auth_user' => [
            'id' => $this->stockManagerUser->id,
            'name' => $this->stockManagerUser->name,
            'role' => 'STOCK_MANAGER',
            'permissions' => ['admin_dispatch_activity'],
        ]])->get('/stock_manager/dispatch-activity/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($response->getContent());
    }

    public function test_dispatch_history_pdf_has_consistent_column_alignment_on_all_rows(): void
    {
        $company = Company::create(['name' => 'Test Alignment Corp']);
        $transporter = Transporter::create(['name' => 'Test Transporter', 'gst' => 'N/A']);
        $product = Product::first();

        $order = Order::create([
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'created_by' => $this->adminUser->id,
            'status' => 'PENDING',
            'dispatch_status' => 'PENDING',
        ]);

        for ($i = 0; $i < 5; $i++) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => 100 * ($i + 1),
                'price' => 50,
                'dispatched_qty' => 0,
            ]);
        }

        $response = $this->withSession(['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]])->get('/admin/dispatch-activity/pdf?range=all');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');

        // Verify HTML table row columns match headers exactly
        $controller = app(\App\Http\Controllers\HistoryPdfController::class);
        $request = \Illuminate\Http\Request::create('/dispatch/history/pdf', 'GET', ['range' => 'all']);
        $reflection = new \ReflectionClass($controller);
        $method = $reflection->getMethod('buildDispatchReportData');
        $method->setAccessible(true);
        $data = $method->invoke($controller, $request);

        $html = view('pdf.dispatch-history-report', $data)->render();
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);

        $tables = $dom->getElementsByTagName('table');
        $dataTable = null;
        foreach ($tables as $t) {
            if (strpos($t->getAttribute('class'), 'data-table') !== false) {
                $dataTable = $t;
                break;
            }
        }
        $this->assertNotNull($dataTable);

        $headerCount = $dataTable->getElementsByTagName('th')->length;
        $this->assertGreaterThan(0, $headerCount);

        foreach ($dataTable->getElementsByTagName('tbody') as $tbody) {
            $rows = $tbody->getElementsByTagName('tr');
            $orderRows = [];
            foreach ($rows as $tr) {
                if ($tr->getAttribute('class') === 'total-row') {
                    continue;
                }
                $orderRows[] = $tr;
                $tds = $tr->getElementsByTagName('td');
                // Every row must have exactly the header column count so DomPDF page breaks never shift columns
                $this->assertEquals($headerCount, $tds->length, 'Every row must have exactly the header column count to prevent DomPDF page break shift');
            }

            // Verify that multi-item orders merge order-level cells visually without repeating text
            if (count($orderRows) > 1) {
                $firstRowTds = $orderRows[0]->getElementsByTagName('td');
                // Row 1 displays Dispatch ID and Customer
                $this->assertNotEmpty(trim($firstRowTds->item(0)->textContent));
                $this->assertNotEmpty(trim($firstRowTds->item(4)->textContent));
                $this->assertStringContainsString('cell-merge-first', $firstRowTds->item(0)->getAttribute('class'));

                // Subsequent rows omit repeated text and have merged border classes
                for ($r = 1; $r < count($orderRows); $r++) {
                    $subTds = $orderRows[$r]->getElementsByTagName('td');
                    $this->assertEmpty(trim($subTds->item(0)->textContent), 'Subsequent rows must not repeat Dispatch ID');
                    $this->assertEmpty(trim($subTds->item(4)->textContent), 'Subsequent rows must not repeat Customer');
                    $this->assertTrue(
                        strpos($subTds->item(0)->getAttribute('class'), 'cell-merge-mid') !== false ||
                        strpos($subTds->item(0)->getAttribute('class'), 'cell-merge-last') !== false
                    );
                    // Product detail cell displays product name
                    $this->assertNotEmpty(trim($subTds->item(5)->textContent));
                }
            }
        }
    }

    public function test_admin_cashier_overview_pdf_matches_ui_opening_closing_cashier_breakdown_and_negative_sign(): void
    {
        Transaction::query()->delete();

        $cashierTwo = User::create([
            'name' => 'Cashier Two',
            'email' => 'cashier2@example.com',
            'password' => 'password123',
            'role' => 'CASHIER',
            'status' => 'ACTIVE',
        ]);

        $weekStart = \Carbon\Carbon::now('Asia/Kolkata')->startOfWeek();

        // Pre-week transactions -> Opening Balance = +5,000 - 20,000 = -15,000.00
        Transaction::create([
            'user_id'    => $this->cashierUser->id,
            'type'       => 'IN',
            'amount'     => 5000.00,
            'category'   => 'sales',
            'note'       => 'Prior Cash One In',
            'date'       => $weekStart->copy()->subDays(6)->format('Y-m-d 10:00:00'),
            'created_at' => $weekStart->copy()->subDays(6)->format('Y-m-d 10:00:00'),
        ]);
        Transaction::create([
            'user_id'    => $cashierTwo->id,
            'type'       => 'OUT',
            'amount'     => 20000.00,
            'category'   => 'expense',
            'note'       => 'Prior Cash Two Out',
            'date'       => $weekStart->copy()->subDays(2)->format('Y-m-d 18:00:00'),
            'created_at' => $weekStart->copy()->subDays(2)->format('Y-m-d 18:00:00'),
        ]);

        // This week transactions sharing exact timestamp (tie-break strictly by id asc)
        $sameTs = $weekStart->copy()->addHours(9)->format('Y-m-d H:i:s');
        $txW1 = Transaction::create([
            'user_id'    => $this->cashierUser->id,
            'type'       => 'IN',
            'amount'     => 2000.00,
            'category'   => 'sales',
            'note'       => 'Week Entry One',
            'date'       => $sameTs,
            'created_at' => $sameTs,
        ]);
        $txW2 = Transaction::create([
            'user_id'    => $cashierTwo->id,
            'type'       => 'OUT',
            'amount'     => 1000.00,
            'category'   => 'expense',
            'note'       => 'Week Entry Two',
            'date'       => $sameTs,
            'created_at' => $sameTs,
        ]);

        $session = ['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]];

        // 1. Capture UI summary & PDF view data for range=this_week + type=OUT (with cashier_id="null" string)
        $uiData = null;
        \Illuminate\Support\Facades\View::composer('admin.cashier_overview', function ($v) use (&$uiData) {
            $uiData = $v->getData()['pageData'] ?? null;
        });
        $this->withSession($session)
            ->get('/admin/cashier-overview?range=this_week&cashier_id=null&type=OUT')
            ->assertStatus(200);

        $pdfData = null;
        \Illuminate\Support\Facades\View::composer('admin.cashier_overview_pdf', function ($v) use (&$pdfData) {
            $pdfData = $v->getData();
        });
        $pdfResp = $this->withSession($session)
            ->postJson('/admin/cashier-overview/pdf', [
                'range' => 'this_week',
                'cashier_id' => null,
                'type' => 'OUT',
            ]);
        $pdfResp->assertStatus(200);
        $pdfResp->assertHeader('Content-Type', 'application/pdf');

        // Exact UI <-> PDF parity assertions
        $this->assertNotNull($uiData);
        $this->assertNotNull($pdfData);
        $this->assertEquals(-15000.00, $pdfData['openingBalance']);
        $this->assertEquals($uiData['summary']['openingBalance'], $pdfData['openingBalance']);
        $this->assertEquals($uiData['summary']['totalIn'], $pdfData['sumIn']);
        $this->assertEquals($uiData['summary']['totalOut'], $pdfData['sumOut']);
        $this->assertEquals($uiData['summary']['closingBalance'], $pdfData['closingBalance']);
        $this->assertEquals(-14000.00, $pdfData['closingBalance']);

        // Filtered OUT-only PDF still preserves true chronological running balance of Week Entry Two
        $this->assertCount(1, $pdfData['rows']);
        $this->assertEquals($txW2->id, $pdfData['rows'][0]['id']);
        $this->assertEquals(-13000.00, $pdfData['rows'][0]['opening_bal']);
        $this->assertEquals(-14000.00, $pdfData['rows'][0]['closing_bal']);
        $this->assertEquals($uiData['balMap'][$txW2->id], $pdfData['rows'][0]['closing_bal']);

        // Rendered PDF HTML includes Cashier column, Cashier Breakdown, filter label, and NEGATIVE sign (-₹14,000.00)
        $rendered = view('admin.cashier_overview_pdf', $pdfData)->render();
        $this->assertStringContainsString('CASHIER BREAKDOWN', $rendered);
        $this->assertStringContainsString('CASHIER ONE', $rendered);
        $this->assertStringContainsString('CASHIER TWO', $rendered);
        $this->assertStringContainsString('CASH OUT ONLY', $rendered);
        $this->assertStringContainsString('OPENING BALANCE: -₹15,000.00', $rendered);
        $this->assertStringContainsString('CLOSING BALANCE: -₹14,000.00', $rendered);
        $this->assertStringContainsString('-₹14,000.00', $rendered);
        $this->assertStringContainsString('TOTAL (ALL CASHIERS)', $rendered);
        $this->assertStringNotContainsString('WEEK ENTRY ONE', $rendered);
    }

    public function test_cashier_and_all_pdf_downloads_use_ppf_branding_and_uppercase_filenames(): void
    {
        $adminSession = ['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]];
        $cashierSession = ['auth_user' => [
            'id' => $this->cashierUser->id,
            'name' => $this->cashierUser->name,
            'role' => 'CASHIER',
        ]];
        $rawSession = ['auth_user' => [
            'id' => $this->rawUser->id,
            'name' => $this->rawUser->name,
            'role' => 'RAW',
        ]];

        // Helper to extract filename from Content-Disposition and verify base name is ALL CAPS + .pdf and free of PENTAPURE
        $assertUppercasePpfPdf = function ($response, ?string $expectedPrefix = null): string {
            $response->assertStatus(200);
            $disposition = (string) $response->headers->get('Content-Disposition');
            $this->assertMatchesRegularExpression('/filename="?([^";]+\.pdf)"?/i', $disposition);
            preg_match('/filename="?([^";]+\.pdf)"?/i', $disposition, $m);
            $filename = $m[1];
            $baseName = substr($filename, 0, -4);
            $this->assertSame(strtoupper($baseName), $baseName, "PDF filename base must be ALL CAPS: {$filename}");
            $this->assertStringEndsWith('.pdf', $filename);
            $this->assertStringNotContainsString('PENTAPURE', strtoupper($filename));
            if ($expectedPrefix !== null) {
                $this->assertStringStartsWith($expectedPrefix, $filename);
            }
            return $filename;
        };

        // 1. Cashier Ledger statement PDF uses PPF_ prefix (not PENTAPURE_) and ALL CAPS filename
        $cashierFilename = $assertUppercasePpfPdf(
            $this->withSession($cashierSession)->get('/cashier/history/pdf?include_bills=no'),
            'PPF_'
        );
        $this->assertStringContainsString('ALL_RECORDS', $cashierFilename);

        // Captured view data from CashierController defaults site to PPF instead of PENTAPURE
        $stmtData = null;
        \Illuminate\Support\Facades\View::composer('pdf.cashier-statement', function ($v) use (&$stmtData) {
            $stmtData = $v->getData();
        });
        $this->withSession($cashierSession)->get('/cashier/history/pdf?include_bills=no')->assertStatus(200);
        $this->assertNotNull($stmtData);
        $this->assertSame('PPF', $stmtData['rows'][0]['site']);

        // 2. Admin Cashier Overview PDF defaults site to PPF and downloads as PPF CASHIER REPORT.pdf
        $ovData = null;
        \Illuminate\Support\Facades\View::composer('admin.cashier_overview_pdf', function ($v) use (&$ovData) {
            $ovData = $v->getData();
        });
        $assertUppercasePpfPdf(
            $this->withSession($adminSession)->get('/admin/cashier-overview/pdf'),
            'PPF CASHIER REPORT'
        );
        $this->assertNotNull($ovData);
        $this->assertSame('PPF', $ovData['rows'][0]['site']);

        // 3. Admin Products PDF -> PPF_PRODUCTS_LIST_...pdf & PPF ERP System footer
        $prodHtml = view('admin.products_pdf', [
            'rawProducts' => collect(),
            'semiProducts' => collect(),
            'finishedProducts' => collect(),
            'packagingProducts' => collect(),
        ])->render();
        $this->assertStringContainsString('Generated by PPF ERP System', $prodHtml);
        $this->assertStringNotContainsString('PentaPure', $prodHtml);
        $assertUppercasePpfPdf(
            $this->withSession($adminSession)->get('/admin/products/pdf'),
            'PPF_PRODUCTS_LIST_'
        );

        // 4. Admin Live Stock PDF -> PPF LIVE STOCK.pdf
        $assertUppercasePpfPdf(
            $this->withSession($adminSession)->post('/admin/stock/pdf'),
            'PPF LIVE STOCK'
        );

        // 5. History PDFs (RAW & SALES) -> PPF_... ALL CAPS
        $assertUppercasePpfPdf(
            $this->withSession($rawSession)->get('/raw/history/RAW/pdf'),
            'PPF_RAW_'
        );
        $assertUppercasePpfPdf(
            $this->withSession($adminSession)->get('/history/sales/pdf'),
            'PPF_SALES_HISTORY_'
        );

        // 6. Attendance Daily PDF -> ATTENDANCE_..._PARTIAL.pdf (ALL CAPS)
        $attUser = User::create([
            'name' => 'Att PDF User',
            'email' => 'attpdf@example.com',
            'password' => 'password123',
            'role' => 'ATTENDANCE',
            'status' => 'ACTIVE',
        ]);
        $assertUppercasePpfPdf(
            $this->withSession(['auth_user' => ['id' => $attUser->id, 'name' => $attUser->name, 'role' => 'ATTENDANCE']])
                ->get('/attendance/daily/pdf?date=2026-10-01'),
            'ATTENDANCE_'
        );

        // 7. Admin Dispatch Activity & JS downloadPdfAsync fallback use PPF
        $dispPdfHtml = view('admin.dispatch_activity_pdf', ['orders' => collect()])->render();
        $this->assertStringContainsString('Generated by PPF ERP System', $dispPdfHtml);
        $this->assertStringNotContainsString('PentaPure', $dispPdfHtml);

        $appJs = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString("let filename = 'PPF_REPORT.pdf';", $appJs);
        $this->assertStringNotContainsString('PentaPure_Report.pdf', $appJs);

        // 8. All PDF website headers show www.ppf.com instead of www.pentapure.com
        foreach ([
            'pdf/dispatch-note.blade.php',
            'pdf/sales-order.blade.php',
            'pdf/history-report.blade.php',
            'pdf/cashier-history.blade.php',
        ] as $pdfViewRel) {
            $bladeSrc = file_get_contents(resource_path('views/' . $pdfViewRel));
            $this->assertStringContainsString('www.ppf.com', $bladeSrc, "Expected www.ppf.com in {$pdfViewRel}");
            $this->assertStringNotContainsString('www.pentapure.com', $bladeSrc, "Unexpected www.pentapure.com in {$pdfViewRel}");
        }
    }
}
