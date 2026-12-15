<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockLimit;
use App\Models\StockRateHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class AdminStockRateTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::create([
            'name' => 'Admin User',
            'email' => 'admin@pentapure.com',
            'password' => 'password123',
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);

        $this->product = Product::create([
            'name' => 'TOMATO POWDER SD',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'rate' => 100.00,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_update_rate_for_individual_stage_and_grade(): void
    {
        $location = \App\Models\Location::create(['name' => 'Main Warehouse']);

        // Add stock in RAW and FINISHED (grades: TPS and A)
        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $location->id,
            'product_id' => $this->product->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 50,
            'transaction_type' => 'IN',
        ]);

        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $location->id,
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'TPS',
            'quantity' => 100,
            'transaction_type' => 'IN',
        ]);

        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $location->id,
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'GRADE A',
            'quantity' => 200,
            'transaction_type' => 'IN',
        ]);

        $session = ['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]];

        // 1. Update rate specifically for FINISHED - TPS to 350.00
        $response = $this->withSession($session)->postJson('/admin/stock/rate', [
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'TPS',
            'rate' => 350.00,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Check StockLimit table
        $this->assertDatabaseHas('stock_limits', [
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'TPS',
            'rate' => 350.00,
        ]);

        // 2. Fetch live stock API to ensure only FINISHED - TPS changed to 350, while others remain default product rate 100
        $liveResponse = $this->withSession($session)->get('/admin/stock/live');
        $liveResponse->assertStatus(200);
        $liveData = $liveResponse->json('data');

        $tpsRow = collect($liveData)->first(fn($item) => $item['stage'] === 'FINISHED' && $item['grade'] === 'TPS');
        $gradeARow = collect($liveData)->first(fn($item) => $item['stage'] === 'FINISHED' && $item['grade'] === 'GRADE A');
        $rawRow = collect($liveData)->first(fn($item) => $item['stage'] === 'RAW');

        $this->assertNotNull($tpsRow);
        $this->assertNotNull($gradeARow);
        $this->assertNotNull($rawRow);

        $this->assertEquals(350.00, (float)$tpsRow['rate']);
        $this->assertEquals(100.00, (float)$gradeARow['rate']);
        $this->assertEquals(100.00, (float)$rawRow['rate']);

        // 3. Now update RAW stage rate to 120.00
        $response2 = $this->withSession($session)->postJson('/admin/stock/rate', [
            'product_id' => $this->product->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'rate' => 120.00,
        ]);
        $response2->assertStatus(200);

        // Fetch live stock API again
        $liveResponse2 = $this->withSession($session)->get('/admin/stock/live');
        $liveData2 = $liveResponse2->json('data');

        $tpsRow2 = collect($liveData2)->first(fn($item) => $item['stage'] === 'FINISHED' && $item['grade'] === 'TPS');
        $gradeARow2 = collect($liveData2)->first(fn($item) => $item['stage'] === 'FINISHED' && $item['grade'] === 'GRADE A');
        $rawRow2 = collect($liveData2)->first(fn($item) => $item['stage'] === 'RAW');

        $this->assertEquals(350.00, (float)$tpsRow2['rate']);
        $this->assertEquals(100.00, (float)$gradeARow2['rate']);
        $this->assertEquals(120.00, (float)$rawRow2['rate']);

        // 4. Verify admin stock page renders the updated rates
        $pageResponse = $this->withSession($session)->get('/admin/stock');
        $pageResponse->assertStatus(200);
        $pageResponse->assertSee('₹350.00');
        $pageResponse->assertSee('₹120.00');
    }

    public function test_admin_stock_pdf_and_csv_reflect_individual_rates(): void
    {
        $location = \App\Models\Location::create(['name' => 'Main Warehouse']);

        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $location->id,
            'product_id' => $this->product->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 10,
            'transaction_type' => 'IN',
        ]);

        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $location->id,
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'TPS',
            'quantity' => 20,
            'transaction_type' => 'IN',
        ]);

        $session = ['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]];

        // Set custom rate for FINISHED - TPS = 200, RAW remains default 100
        $this->withSession($session)->postJson('/admin/stock/rate', [
            'product_id' => $this->product->id,
            'stage' => 'FINISHED',
            'grade' => 'TPS',
            'rate' => 200.00,
        ])->assertStatus(200);

        // PDF test
        $pdfResponse = $this->withSession($session)->post('/admin/stock/pdf', [
            'stages' => ['RAW', 'FINISHED'],
        ]);
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('%PDF', $pdfResponse->getContent());

        // CSV test
        $csvResponse = $this->withSession($session)->get('/admin/stock/csv?stages=RAW,FINISHED');
        $csvResponse->assertStatus(200);
        $csvContent = $csvResponse->streamedContent();

        // FINISHED row should have 200 rate, RAW row should have 100 rate
        $this->assertStringContainsString('200', $csvContent);
        $this->assertStringContainsString('100', $csvContent);
    }

    public function test_updating_rate_without_stage_updates_base_product(): void
    {
        $session = ['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]];

        $response = $this->withSession($session)->postJson('/admin/stock/rate', [
            'product_id' => $this->product->id,
            'rate' => 450.00,
        ]);

        $response->assertStatus(200);
        $this->assertEquals(450.00, (float)$this->product->fresh()->rate);
    }

    public function test_previous_date_export_shows_previous_rate_after_today_stage_rate_change(): void
    {
        $location = \App\Models\Location::create(['name' => 'Main Warehouse']);
        $yesterday = now()->subDay();
        $yesterdayDate = $yesterday->toDateString();

        // Product created yesterday with base rate 8.00 and existing stage rate 8.00 + 10 KG stock from yesterday
        $prod = Product::create([
            'name' => 'HISTORICAL RATE POWDER',
            'type' => 'RAW',
            'unit' => 'KG',
            'rate' => 8.00,
            'is_active' => true,
        ]);
        $prod->created_at = $yesterday->copy()->subDay();
        $prod->save();

        $limit = StockLimit::create([
            'product_id' => $prod->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'alert_limit' => 0,
            'rate' => 8.00,
        ]);
        $limit->created_at = $yesterday->copy()->subDay();
        $limit->save();

        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $location->id,
            'product_id' => $prod->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 10,
            'transaction_type' => 'IN',
            'date' => $yesterday,
        ]);

        $session = ['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]];

        // Today, Admin changes rate to 10.00 Rs
        $this->withSession($session)->postJson('/admin/stock/rate', [
            'product_id' => $prod->id,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'rate' => 10.00,
        ])->assertStatus(200);

        // 1. Live / Today CSV must show 10 Rs and valuation 100
        $liveCsv = $this->withSession($session)
            ->get('/admin/stock/csv?stages=RAW')
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString('HISTORICAL RATE POWDER', $liveCsv);
        $this->assertStringContainsString(',10,KG,10,100', $liveCsv);

        // 2. Yesterday CSV must show PREVIOUS rate (8 Rs) and PREVIOUS valuation (80)
        $prevCsv = $this->withSession($session)
            ->get('/admin/stock/csv?stages=RAW&date=' . $yesterdayDate)
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString('HISTORICAL RATE POWDER', $prevCsv);
        $this->assertStringContainsString(',10,KG,8,80', $prevCsv);
        $this->assertStringNotContainsString(',10,KG,10,100', $prevCsv);

        // 3. Yesterday PDF must also show 8.00 rate and Rs. 80.00 valuation (not 10.00 / 100.00)
        $capturedPdfViewData = null;
        View::composer('pdf.live-stock', function ($view) use (&$capturedPdfViewData) {
            $capturedPdfViewData = $view->getData();
        });

        $prevPdf = $this->withSession($session)->post('/admin/stock/pdf', [
            'stages' => ['RAW'],
            'date' => $yesterdayDate,
        ])->assertStatus(200);
        $this->assertStringContainsString('%PDF', $prevPdf->getContent());
        $this->assertNotNull($capturedPdfViewData);
        $this->assertEquals(80.00, round((float) $capturedPdfViewData['totalValuation'], 2));
        $pdfItem = collect($capturedPdfViewData['items'])->firstWhere('productId', $prod->id);
        $this->assertNotNull($pdfItem);
        $this->assertEquals(8.00, (float) $pdfItem['rate']);
        $this->assertEquals(80.00, (float) $pdfItem['amount']);
    }

    public function test_previous_date_export_shows_previous_rate_across_base_product_updates_and_new_stage_overrides(): void
    {
        $location = \App\Models\Location::create(['name' => 'Main Warehouse']);
        $threeDaysAgo = now()->subDays(3);
        $twoDaysAgo = now()->subDays(2);
        $yesterday = now()->subDay();

        $session = ['auth_user' => [
            'id' => $this->adminUser->id,
            'name' => $this->adminUser->name,
            'role' => 'ADMIN',
        ]];

        // Product created 3 days ago via storeProduct with initial rate 8.00
        $createRes = $this->withSession($session)->postJson('/admin/products', [
            'name' => 'BASE HISTORY POWDER',
            'type' => 'RAW',
            'unit' => 'KG',
            'rate' => 8.00,
        ])->assertStatus(200);
        $prodId = (int) $createRes->json('product.id');

        // Backdate initial creation rate snapshot to 3 days ago + add stock 3 days ago
        StockRateHistory::where('product_id', $prodId)->update(['effective_at' => $threeDaysAgo]);
        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $location->id,
            'product_id' => $prodId,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'quantity' => 5,
            'transaction_type' => 'IN',
            'date' => $threeDaysAgo,
        ]);

        // Update base product rate to 12.00 yesterday via product edit form
        $this->withSession($session)->postJson('/admin/products', [
            'product_id' => $prodId,
            'name' => 'BASE HISTORY POWDER',
            'type' => 'RAW',
            'unit' => 'KG',
            'rate' => 12.00,
        ])->assertStatus(200);
        StockRateHistory::where('product_id', $prodId)
            ->where('rate', 12.00)
            ->update(['effective_at' => $yesterday]);

        // Today, create a brand-new stage override rate = 20.00 (no prior stage override existed before today!)
        $this->withSession($session)->postJson('/admin/stock/rate', [
            'product_id' => $prodId,
            'stage' => 'RAW',
            'grade' => 'NONE',
            'rate' => 20.00,
        ])->assertStatus(200);

        // Two days ago -> base rate was 8.00 (qty 5 * 8 = 40)
        $csvTwoDaysAgo = $this->withSession($session)
            ->get('/admin/stock/csv?stages=RAW&date=' . $twoDaysAgo->toDateString())
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString(',5,KG,8,40', $csvTwoDaysAgo);

        // Yesterday -> base rate was 12.00 (qty 5 * 12 = 60), NOT today's new 20.00 override
        $csvYesterday = $this->withSession($session)
            ->get('/admin/stock/csv?stages=RAW&date=' . $yesterday->toDateString())
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString(',5,KG,12,60', $csvYesterday);

        // Live -> shows today's 20.00 override (qty 5 * 20 = 100)
        $csvLive = $this->withSession($session)
            ->get('/admin/stock/csv?stages=RAW')
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString(',5,KG,20,100', $csvLive);
    }
}
