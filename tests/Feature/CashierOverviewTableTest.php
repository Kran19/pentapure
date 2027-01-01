<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierOverviewTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_overview_table_structure_and_no_action_column(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN', 'status' => 'ACTIVE']);
        $cashier = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'John Cashier']);

        Transaction::create([
            'user_id' => $cashier->id,
            'type' => 'IN',
            'amount' => 1000.00,
            'category' => 'sales',
            'note' => 'Daily auto entry',
            'created_at' => now()->subHours(2),
        ]);

        Transaction::create([
            'user_id' => $cashier->id,
            'type' => 'OUT',
            'amount' => 200.00,
            'category' => 'edfd',
            'note' => 'Cash OUT',
            'created_at' => now()->subHour(),
        ]);

        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];
        $response = $this->withSession($session)->get('/admin/cashier-overview');

        $response->assertStatus(200);

        // Verify requested columns are present
        $response->assertSee('Date');
        $response->assertSee('Cashier');
        $response->assertSee('Type');
        $response->assertSee('Particulars / Note');
        $response->assertDontSee('<th style="padding:12px; text-align:left;">Category</th>', false);
        $response->assertSee('Amount');
        $response->assertSee('Balance');
        $response->assertSee('Bills');

        // Verify Action header is NOT present in the table
        $response->assertDontSee('<th>Action</th>', false);
        $response->assertDontSee('Action</th>', false);

        // Verify transaction content
        $response->assertSee('Daily auto entry');
        $response->assertSee('Cash OUT');
        $response->assertSee('John Cashier');
        $response->assertSee('No Bills');
        $response->assertSee('+₹1,000.00');
        $response->assertSee('-₹200.00');
        $response->assertSee('₹800.00');

        // Verify In: amount is styled in green (#16a34a)
        $response->assertSee('<span style="color:#16a34a; font-weight:600;">₹1,000.00</span>', false);

        // Verify status filter dropdown is present
        $response->assertSee('STATUS:');
        $response->assertSee('ALL (IN & OUT)', false);
        $response->assertSee('IN (CASH IN)');
        $response->assertSee('OUT (CASH OUT)');

        // Verify crisp black box outlines across Cashier Overview boxes
        $response->assertSee('border: 1.5px solid #000000 !important;', false);
        $response->assertSee('cashier-kpi-card', false);
        $response->assertSee('cashier-breakdown-card', false);
        $response->assertSee('cashier-ledger-card', false);
    }

    public function test_cashier_overview_status_filtering(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN', 'status' => 'ACTIVE']);
        $cashier = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'John Cashier']);

        Transaction::create([
            'user_id' => $cashier->id,
            'type' => 'IN',
            'amount' => 1000.00,
            'category' => 'sales',
            'note' => 'Income Transaction 123',
            'created_at' => now()->subHours(2),
        ]);

        Transaction::create([
            'user_id' => $cashier->id,
            'type' => 'OUT',
            'amount' => 200.00,
            'category' => 'edfd',
            'note' => 'Expense Transaction 456',
            'created_at' => now()->subHour(),
        ]);

        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        // Filter by IN
        $responseIn = $this->withSession($session)->get('/admin/cashier-overview?type=IN');
        $responseIn->assertStatus(200);
        $responseIn->assertSee('Income Transaction 123');
        $responseIn->assertDontSee('Expense Transaction 456');
        $responseIn->assertSee('✕ Clear Filter');

        // Filter by OUT
        $responseOut = $this->withSession($session)->get('/admin/cashier-overview?type=OUT');
        $responseOut->assertStatus(200);
        $responseOut->assertSee('Expense Transaction 456');
        $responseOut->assertDontSee('Income Transaction 123');
        $responseOut->assertSee('✕ Clear Filter');

        // Filter by ALL (or empty)
        $responseAll = $this->withSession($session)->get('/admin/cashier-overview?type=');
        $responseAll->assertStatus(200);
        $responseAll->assertSee('Income Transaction 123');
        $responseAll->assertSee('Expense Transaction 456');

        // Combined filter: cashier_id + type
        $cashier2 = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'Other Cashier']);
        Transaction::create([
            'user_id' => $cashier2->id,
            'type' => 'IN',
            'amount' => 500.00,
            'category' => 'sales',
            'note' => 'Other Cashier Income',
            'created_at' => now()->subMinutes(10),
        ]);

        $responseCombined = $this->withSession($session)->get('/admin/cashier-overview?cashier_id=' . $cashier->id . '&type=IN');
        $responseCombined->assertStatus(200);
        $responseCombined->assertSee('Income Transaction 123');
        $responseCombined->assertDontSee('Expense Transaction 456');
        $responseCombined->assertDontSee('Other Cashier Income');
    }

    public function test_cashier_overview_renders_bill_thumbnails_and_streams_images(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $admin = User::factory()->create(['role' => 'ADMIN', 'status' => 'ACTIVE']);
        $cashier = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'Bill Cashier']);

        $tx = Transaction::create([
            'user_id' => $cashier->id,
            'type' => 'OUT',
            'amount' => 350.00,
            'category' => 'expense',
            'note' => 'Payment for supplies',
            'created_at' => now(),
        ]);

        // Create a 1x1 transparent PNG
        $dummyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAA=');
        \Illuminate\Support\Facades\Storage::disk('public')->put('bills/receipt_001.png', $dummyPng);

        $bill = \App\Models\TransactionBill::create([
            'transaction_id' => $tx->id,
            'file_path'      => 'bills/receipt_001.png',
            'file_type'      => 'image',
            'original_name'  => 'receipt_001.png',
            'mime_type'      => 'image/png',
            'file_size'      => strlen($dummyPng),
        ]);

        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];
        $response = $this->withSession($session)->get('/admin/cashier-overview');

        $response->assertStatus(200);

        // Verify the image thumbnail element is rendered in the table
        $response->assertSee('receipt_001.png');
        $response->assertSee('<img src="', false);
        $response->assertSee('/cashier/bill/' . $bill->id . '/view', false);
        $response->assertSee('onclick="app.viewBill(' . $bill->id . ', \'image\')"', false);
        $response->assertSee('📥');

        // Test view bill route returns the image inline
        $viewResponse = $this->withSession($session)->get('/admin/cashier/bill/' . $bill->id . '/view');
        $viewResponse->assertStatus(200);
        $this->assertEquals('image/png', $viewResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', $viewResponse->headers->get('Content-Disposition'));

        // Test download bill route returns attachment disposition
        $dlResponse = $this->withSession($session)->get('/admin/cashier/bill/' . $bill->id . '/view?download=1');
        $dlResponse->assertStatus(200);
        $this->assertStringContainsString('attachment', $dlResponse->headers->get('Content-Disposition'));

        // Test alias route /admin/bill/{id}/view
        $aliasResponse = $this->withSession($session)->get('/admin/bill/' . $bill->id . '/view');
        $aliasResponse->assertStatus(200);
        $this->assertEquals('image/png', $aliasResponse->headers->get('Content-Type'));
    }

    public function test_cashier_ledger_renders_bill_thumbnail_without_duplicate_segment_and_views_image(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $cashier = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'Ledger Cashier']);

        $tx = Transaction::create([
            'user_id' => $cashier->id,
            'type' => 'OUT',
            'amount' => 500.00,
            'category' => 'expense',
            'note' => 'Ledger bill test',
            'created_at' => now(),
        ]);

        $dummyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAA=');
        \Illuminate\Support\Facades\Storage::disk('public')->put('bills/ledger_bill_001.png', $dummyPng);

        $bill = \App\Models\TransactionBill::create([
            'transaction_id' => $tx->id,
            'file_path'      => 'bills/ledger_bill_001.png',
            'file_type'      => 'image',
            'original_name'  => 'ledger_bill_001.png',
            'mime_type'      => 'image/png',
            'file_size'      => strlen($dummyPng),
        ]);

        $session = ['auth_user' => ['id' => $cashier->id, 'name' => $cashier->name, 'role' => 'CASHIER']];
        $response = $this->withSession($session)->get('/cashier/ledger');

        $response->assertStatus(200);

        // Verify that the thumbnail image src is NOT a duplicate /cashier/cashier/bill
        $response->assertDontSee('/cashier/cashier/bill/' . $bill->id . '/view', false);

        // Verify that the correct single /cashier/bill/{id}/view is rendered
        $response->assertSee('/cashier/bill/' . $bill->id . '/view', false);

        // Test cashier can access the bill view endpoint directly
        $viewResponse = $this->withSession($session)->get('/cashier/bill/' . $bill->id . '/view');
        $viewResponse->assertStatus(200);
        $this->assertEquals('image/png', $viewResponse->headers->get('Content-Type'));
    }

    public function test_cashier_overview_this_week_carries_forward_opening_balance_and_closing_balance(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN', 'status' => 'ACTIVE']);
        $alice = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'Alice Cashier']);
        $bob   = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'Bob Cashier']);

        $nowIst    = \Carbon\Carbon::now('Asia/Kolkata');
        $weekStart = $nowIst->copy()->startOfWeek();

        // Prior week transactions (strictly before this_week start -> Opening Balance)
        // Alice prior: +25,000 - 5,000 = +20,000
        Transaction::create([
            'user_id'    => $alice->id,
            'type'       => 'IN',
            'amount'     => 25000.00,
            'category'   => 'sales',
            'note'       => 'Prior Alice In',
            'date'       => $weekStart->copy()->subDays(5)->format('Y-m-d 10:00:00'),
            'created_at' => $weekStart->copy()->subDays(5)->format('Y-m-d 10:00:00'),
        ]);
        Transaction::create([
            'user_id'    => $alice->id,
            'type'       => 'OUT',
            'amount'     => 5000.00,
            'category'   => 'expense',
            'note'       => 'Prior Alice Out',
            'date'       => $weekStart->copy()->subDays(3)->format('Y-m-d 15:00:00'),
            'created_at' => $weekStart->copy()->subDays(3)->format('Y-m-d 15:00:00'),
        ]);
        // Bob prior: -3,000 (and Bob has NO transactions in this_week)
        Transaction::create([
            'user_id'    => $bob->id,
            'type'       => 'OUT',
            'amount'     => 3000.00,
            'category'   => 'expense',
            'note'       => 'Prior Bob Out',
            'date'       => $weekStart->copy()->subDays(2)->format('Y-m-d 12:00:00'),
            'created_at' => $weekStart->copy()->subDays(2)->format('Y-m-d 12:00:00'),
        ]);

        // This week transactions (Monday 10:00 & 14:00)
        // Opening Balance = 20,000 - 3,000 = 17,000.00
        $txWeek1 = Transaction::create([
            'user_id'    => $alice->id,
            'type'       => 'IN',
            'amount'     => 10000.00,
            'category'   => 'sales',
            'note'       => 'Week Alice In',
            'date'       => $weekStart->copy()->addHours(10)->format('Y-m-d H:i:s'),
            'created_at' => $weekStart->copy()->addHours(10)->format('Y-m-d H:i:s'),
        ]);
        $txWeek2 = Transaction::create([
            'user_id'    => $alice->id,
            'type'       => 'OUT',
            'amount'     => 2500.00,
            'category'   => 'expense',
            'note'       => 'Week Alice Out',
            'date'       => $weekStart->copy()->addHours(14)->format('Y-m-d H:i:s'),
            'created_at' => $weekStart->copy()->addHours(14)->format('Y-m-d H:i:s'),
        ]);

        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $weekPageData = null;
        \Illuminate\Support\Facades\View::composer('admin.cashier_overview', function ($v) use (&$weekPageData) {
            $weekPageData = $v->getData()['pageData'] ?? null;
        });

        $response = $this->withSession($session)->get('/admin/cashier-overview?range=this_week&cashier_id=&type=');
        $response->assertStatus(200);

        // Verify summary cards and period vs closing reconciliation
        $response->assertSee('Opening Balance');
        $response->assertSee('₹17,000.00');
        $response->assertSee('₹10,000.00');
        $response->assertSee('₹2,500.00');
        $response->assertSee('Period Net Balance');
        $response->assertSee('₹7,500.00');
        $response->assertSee('Closing Balance');
        $response->assertSee('₹24,500.00');

        // Verify both Alice (+27,500) and Bob (-3,000 from opening carryover) appear so cashier sum == closing balance
        $response->assertSee('ALICE CASHIER');
        $response->assertSee('BOB CASHIER');
        $response->assertSee('₹27,500.00');
        $response->assertSee('-₹3,000.00');

        // Verify true running balances in ledger carry forward from Opening Balance (17,000 + 10,000 = 27,000; 27,000 - 2,500 = 24,500)
        $this->assertNotNull($weekPageData);
        $this->assertEquals(17000.00, $weekPageData['summary']['openingBalance']);
        $this->assertEquals(10000.00, $weekPageData['summary']['totalIn']);
        $this->assertEquals(2500.00, $weekPageData['summary']['totalOut']);
        $this->assertEquals(7500.00, $weekPageData['summary']['balance']);
        $this->assertEquals(24500.00, $weekPageData['summary']['closingBalance']);
        $this->assertEquals(27000.00, $weekPageData['balMap'][$txWeek1->id]);
        $this->assertEquals(24500.00, $weekPageData['balMap'][$txWeek2->id]);

        // Cross-check: Switching to UP TO DATE (range=all) gives identical running balances on the exact same weekly rows
        $allPageData = null;
        \Illuminate\Support\Facades\View::composer('admin.cashier_overview', function ($v) use (&$allPageData) {
            $allPageData = $v->getData()['pageData'] ?? null;
        });
        $this->withSession($session)->get('/admin/cashier-overview?range=all')->assertStatus(200);
        $this->assertEquals($allPageData['balMap'][$txWeek1->id], $weekPageData['balMap'][$txWeek1->id]);
        $this->assertEquals($allPageData['balMap'][$txWeek2->id], $weekPageData['balMap'][$txWeek2->id]);
    }

    public function test_cashier_overview_tie_breaker_null_param_and_status_filter_accuracy(): void
    {
        $admin   = User::factory()->create(['role' => 'ADMIN', 'status' => 'ACTIVE']);
        $cashier = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'Tie Cashier']);

        $weekStart = \Carbon\Carbon::now('Asia/Kolkata')->startOfWeek();

        // Pre-week opening balance: +1,000.55
        Transaction::create([
            'user_id'    => $cashier->id,
            'type'       => 'IN',
            'amount'     => 1000.55,
            'category'   => 'sales',
            'note'       => 'Opening Float',
            'date'       => $weekStart->copy()->subDays(4)->format('Y-m-d 10:00:00'),
            'created_at' => $weekStart->copy()->subDays(4)->format('Y-m-d 10:00:00'),
        ]);

        // Identical timestamps within this_week (must tie-break by id asc)
        $sameTs = $weekStart->copy()->addHours(12)->format('Y-m-d H:i:s');
        $txA = Transaction::create([
            'user_id'    => $cashier->id,
            'type'       => 'IN',
            'amount'     => 200.45,
            'category'   => 'sales',
            'note'       => 'SameTS In A',
            'date'       => $sameTs,
            'created_at' => $sameTs,
        ]);
        $txB = Transaction::create([
            'user_id'    => $cashier->id,
            'type'       => 'OUT',
            'amount'     => 500.00,
            'category'   => 'expense',
            'note'       => 'SameTS Out B',
            'date'       => $sameTs,
            'created_at' => $sameTs,
        ]);

        $captured = null;
        \Illuminate\Support\Facades\View::composer('admin.cashier_overview', function ($v) use (&$captured) {
            $captured = $v->getData()['pageData'] ?? null;
        });

        $session  = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];
        $response = $this->withSession($session)->get('/admin/cashier-overview?range=this_week&cashier_id=null&type=OUT');
        $response->assertStatus(200);
        $response->assertSee('SameTS Out B');
        $response->assertDontSee('SameTS In A');

        // Running balances: 1000.55 + 200.45 = 1201.00 (txA), 1201.00 - 500.00 = 701.00 (txB)
        $this->assertEquals(1000.55, $captured['summary']['openingBalance']);
        $this->assertEquals(200.45, $captured['summary']['totalIn']);
        $this->assertEquals(500.00, $captured['summary']['totalOut']);
        $this->assertEquals(701.00, $captured['summary']['closingBalance']);
        $this->assertEquals(1201.00, $captured['balMap'][$txA->id]);
        $this->assertEquals(701.00, $captured['balMap'][$txB->id]);
    }

    public function test_stock_manager_and_sub_admin_cashier_overview_pdf_routes_resolve(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN', 'status' => 'ACTIVE']);
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $this->assertStringContainsString('/stock_manager/cashier-overview/pdf', route('stock_manager.cashier_overview.pdf'));
        $this->assertStringContainsString('/sub_admin/cashier-overview/pdf', route('sub_admin.cashier_overview.pdf'));
        $this->assertStringContainsString('/admin/cashier-overview/pdf', route('admin.cashier_overview.pdf'));

        $res = $this->withSession($session)->get(route('stock_manager.cashier_overview.pdf'));
        $res->assertStatus(200);
        $res->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_cash_book_report_wraps_notes_over_50_characters_onto_second_line_for_admin_and_cashier(): void
    {
        // 1. Unit checks on wrapping helper
        $exact50 = 'SAI FOODS MATHI MAAL AAVTA GADI NU BHADU CHUKAVYU.';
        $this->assertEquals(50, mb_strlen($exact50, 'UTF-8'));
        $this->assertSame([$exact50], \App\Http\Controllers\CashierController::wrapCashBookLines($exact50, 50));

        $longNote = 'SAI FOODS MATHI MAAL AAVTA GADI NU BHADU CHUKAVYU. PAID EXTRA TRANSPORT CHARGES TODAY';
        $wrappedLines = \App\Http\Controllers\CashierController::wrapCashBookLines($longNote, 50);
        $this->assertGreaterThan(1, count($wrappedLines));
        foreach ($wrappedLines as $wl) {
            $this->assertLessThanOrEqual(50, mb_strlen($wl, 'UTF-8'));
        }
        $this->assertSame(
            'SAI FOODS MATHI MAAL AAVTA GADI NU BHADU CHUKAVYU.<br>PAID EXTRA TRANSPORT CHARGES TODAY',
            \App\Http\Controllers\CashierController::formatCashBookTextHtml($longNote, 50)
        );

        // Long unbroken word without spaces (> 50 chars) & HTML escaping
        $longContinuous = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890ABCDEFGHIJKLMNOPQRST<script>';
        $contLines = \App\Http\Controllers\CashierController::wrapCashBookLines($longContinuous, 50);
        $this->assertCount(2, $contLines);
        $this->assertEquals(50, mb_strlen($contLines[0], 'UTF-8'));
        $escapedHtml = \App\Http\Controllers\CashierController::formatCashBookTextHtml($longContinuous, 50);
        $this->assertStringContainsString('<br>', $escapedHtml);
        $this->assertStringNotContainsString('<script>', $escapedHtml);
        $this->assertStringContainsString('&lt;script&gt;', $escapedHtml);

        // 2. Integration check across Cashier Ledger + Admin Overview + both PDFs
        $admin = User::factory()->create(['role' => 'ADMIN', 'status' => 'ACTIVE', 'name' => 'Overview Admin']);
        $cashier = User::factory()->create(['role' => 'CASHIER', 'status' => 'ACTIVE', 'name' => 'Cashier Tester', 'branch' => 'FACTORY EXPENSES']);

        Transaction::create([
            'user_id'     => $cashier->id,
            'type'        => 'OUT',
            'amount'      => 2450.00,
            'category'    => 'expense',
            'note'        => $longNote,
            'description' => 'EXTRA LONG DESCRIPTION LINE ONE TWO THREE FOUR FIVE SIX SEVEN EIGHT NINE TEN',
            'site'        => 'FACTORY EXPENSES',
            'date'        => now()->toDateTimeString(),
            'created_at'  => now()->toDateTimeString(),
        ]);

        $cashierSession = ['auth_user' => ['id' => $cashier->id, 'name' => $cashier->name, 'role' => 'CASHIER', 'branch' => 'FACTORY EXPENSES']];
        $adminSession = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        // Cashier Ledger web view wraps note > 50 chars onto second line and embeds JS helper formatCashBookText50
        $ledgerResp = $this->withSession($cashierSession)->get('/cashier/ledger');
        $ledgerResp->assertStatus(200);
        $ledgerResp->assertSee('SAI FOODS MATHI MAAL AAVTA GADI NU BHADU CHUKAVYU.<br>PAID EXTRA TRANSPORT CHARGES TODAY', false);
        $ledgerResp->assertSee('formatCashBookText50');

        // Admin Cashier Overview web view wraps note > 50 chars onto second line
        $adminResp = $this->withSession($adminSession)->get('/admin/cashier-overview');
        $adminResp->assertStatus(200);
        $adminResp->assertSee('SAI FOODS MATHI MAAL AAVTA GADI NU BHADU CHUKAVYU.<br>PAID EXTRA TRANSPORT CHARGES TODAY', false);

        // Admin PDF & Cashier Statement PDF both render wrapped lines and return valid PDF responses
        $adminPdfView = view('admin.cashier_overview_pdf', [
            'reportId' => 111,
            'generatedOn' => '23-DEC-2026 18:30:00',
            'fromDate' => now()->format('Y-m-d'),
            'toDate' => now()->format('Y-m-d'),
            'dateRange' => 'all',
            'cashierName' => 'CASHIER TESTER',
            'cashierId' => $cashier->id,
            'site' => 'FACTORY EXPENSES',
            'category' => 'ALL',
            'statusFilter' => '',
            'searchTerm' => '',
            'hasOpeningBalance' => false,
            'hasDisplayFilter' => false,
            'rows' => [[
                'id' => 1,
                'date' => now()->toDateTimeString(),
                'note' => $longNote,
                'description' => '',
                'reference' => '',
                'site' => 'FACTORY EXPENSES',
                'cashier_name' => 'CASHIER TESTER',
                'type' => 'OUT',
                'amount' => 2450.0,
                'opening_bal' => 0.0,
                'closing_bal' => -2450.0,
            ]],
            'openingBalance' => 0.0,
            'closingBalance' => -2450.0,
            'sumIn' => 0.0,
            'sumOut' => 2450.0,
            'periodNet' => -2450.0,
            'filteredIn' => 0.0,
            'filteredOut' => 2450.0,
            'filteredNet' => -2450.0,
            'byCashier' => [],
            'totalRecords' => 1,
        ])->render();
        $this->assertStringContainsString('SAI FOODS MATHI MAAL AAVTA GADI NU BHADU CHUKAVYU.<br>PAID EXTRA TRANSPORT CHARGES TODAY', $adminPdfView);

        $stmtPdfView = view('pdf.cashier-statement', [
            'reportId' => 112,
            'generatedOn' => '23-DEC-2026 18:30:00',
            'fromDate' => now()->format('Y-m-d'),
            'toDate' => now()->format('Y-m-d'),
            'cashierName' => 'CASHIER TESTER',
            'cashierId' => $cashier->id,
            'site' => 'FACTORY EXPENSES',
            'category' => 'ALL',
            'rows' => [[
                'id' => 1,
                'date' => now()->toDateTimeString(),
                'note' => $longNote,
                'description' => '',
                'reference' => '',
                'site' => 'FACTORY EXPENSES',
                'cashier_name' => 'CASHIER TESTER',
                'type' => 'OUT',
                'amount' => 2450.0,
                'opening_bal' => 0.0,
                'closing_bal' => -2450.0,
                'bills' => [],
            ]],
            'openingBalance' => 0.0,
            'closingBalance' => -2450.0,
            'sumIn' => 0.0,
            'sumOut' => 2450.0,
            'totalRecords' => 1,
            'includeBills' => false,
            'showBalance' => true,
            'billPages' => [],
        ])->render();
        $this->assertStringContainsString('SAI FOODS MATHI MAAL AAVTA GADI NU BHADU CHUKAVYU.<br>PAID EXTRA TRANSPORT CHARGES TODAY', $stmtPdfView);

        $this->withSession($cashierSession)->get('/cashier/history/pdf')->assertStatus(200)->assertHeader('Content-Type', 'application/pdf');
        $this->withSession($adminSession)->get('/admin/cashier-overview/pdf')->assertStatus(200)->assertHeader('Content-Type', 'application/pdf');
    }
}
