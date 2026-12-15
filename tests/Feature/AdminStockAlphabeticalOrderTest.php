<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStockAlphabeticalOrderTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::create([
            'name' => 'Admin User',
            'email' => 'admin_alpha_test@pentapure.com',
            'password' => 'password123',
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);

        $this->location = Location::firstOrCreate(['name' => 'Main Warehouse']);
    }

    public function test_admin_stock_page_and_new_products_are_sorted_alphabetically_a_to_z(): void
    {
        // Create 3 products out of alphabetical order
        // Zucchini has low stock (qty 5 <= threshold 50)
        $prodZ = Product::create([
            'name' => 'ZUCCHINI POWDER',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'rate' => 200.0,
            'threshold' => 50.0,
            'is_active' => true,
        ]);
        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $this->location->id,
            'product_id' => $prodZ->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'quantity' => 5,
            'transaction_type' => 'IN',
        ]);

        // Mango has normal stock
        $prodM = Product::create([
            'name' => 'MANGO POWDER',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'rate' => 150.0,
            'threshold' => 10.0,
            'is_active' => true,
        ]);
        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $this->location->id,
            'product_id' => $prodM->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'quantity' => 40,
            'transaction_type' => 'IN',
        ]);

        // Almond has normal stock
        $prodA = Product::create([
            'name' => 'ALMOND POWDER',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'rate' => 300.0,
            'threshold' => 10.0,
            'is_active' => true,
        ]);
        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $this->location->id,
            'product_id' => $prodA->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'quantity' => 25,
            'transaction_type' => 'IN',
        ]);

        $response = $this->withSession([
            'auth_user' => $this->adminUser->toArray(),
        ])->get('/admin/stock');

        $response->assertStatus(200);
        $content = $response->getContent();

        $tbodyStart = strpos($content, '<tbody id="finished-stock-tbody">');
        $tbodyEnd = strpos($content, '</tbody>', $tbodyStart);
        $tbody = substr($content, $tbodyStart, $tbodyEnd - $tbodyStart);

        // On /admin/stock, low-stock products (ZUCCHINI POWDER) must appear on top,
        // followed by normal-stock products in alphabetical A to Z order:
        // ZUCCHINI POWDER (low) -> ALMOND POWDER -> MANGO POWDER
        $posZ = strpos($tbody, 'ZUCCHINI POWDER');
        $posA = strpos($tbody, 'ALMOND POWDER');
        $posM = strpos($tbody, 'MANGO POWDER');

        $this->assertNotFalse($posZ, 'ZUCCHINI POWDER not found in finished stock table');
        $this->assertNotFalse($posA, 'ALMOND POWDER not found in finished stock table');
        $this->assertNotFalse($posM, 'MANGO POWDER not found in finished stock table');
        $this->assertTrue($posZ < $posA, 'Low-stock ZUCCHINI POWDER must appear on top before ALMOND POWDER');
        $this->assertTrue($posA < $posM, 'Normal-stock ALMOND POWDER must appear before MANGO POWDER');

        // Also ensure live auto-refresh JS sorts low-stock items to the top
        // and preserves active header sort, row filters, and pagination across refreshes
        $this->assertStringContainsString('const prioA = isStockLowItem(a) ? 0 : 1;', $content);
        $this->assertStringContainsString('<th data-sortable="false">Action</th>', $content);
        $this->assertStringContainsString('window.TableSorterManager.reapply(document);', $content);
        $this->assertStringContainsString('window.TableFilterManager.refresh(document, false);', $content);
        $this->assertStringContainsString('applyStockRowFilters(false, true);', $content);
        $this->assertStringContainsString('buildLiveStockRenderSignature', $content);
        $this->assertStringContainsString('lastLiveStockSignature', $content);

        // Now add a new product via storeProduct (e.g. BANANA POWDER)
        $newProdResponse = $this->withSession([
            'auth_user' => $this->adminUser->toArray(),
        ])->postJson('/admin/products', [
            'name' => 'BANANA POWDER',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'rate' => 120.0,
        ]);
        $newProdResponse->assertStatus(200);
        $bananaId = $newProdResponse->json('product.id');

        // Add stock for the new product
        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $this->location->id,
            'product_id' => $bananaId,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'quantity' => 15,
            'transaction_type' => 'IN',
        ]);

        // Re-check /admin/stock
        $responseAfterNew = $this->withSession([
            'auth_user' => $this->adminUser->toArray(),
        ])->get('/admin/stock');

        $responseAfterNew->assertStatus(200);
        $contentAfterNew = $responseAfterNew->getContent();
        $tbodyStart2 = strpos($contentAfterNew, '<tbody id="finished-stock-tbody">');
        $tbodyEnd2 = strpos($contentAfterNew, '</tbody>', $tbodyStart2);
        $tbody2 = substr($contentAfterNew, $tbodyStart2, $tbodyEnd2 - $tbodyStart2);

        $posZ2 = strpos($tbody2, 'ZUCCHINI POWDER');
        $posA2 = strpos($tbody2, 'ALMOND POWDER');
        $posB2 = strpos($tbody2, 'BANANA POWDER');
        $posM2 = strpos($tbody2, 'MANGO POWDER');

        $this->assertTrue($posZ2 < $posA2, 'Low-stock ZUCCHINI POWDER must remain on top before ALMOND POWDER');
        $this->assertTrue($posA2 < $posB2, 'ALMOND POWDER must appear before BANANA POWDER');
        $this->assertTrue($posB2 < $posM2, 'BANANA POWDER must appear before MANGO POWDER');

        // Add a second low-stock item (e.g. WATERMELON POWDER at 0 qty with min_qty 10)
        // Both low-stock items must sit on top sorted A-Z among themselves: WATERMELON -> ZUCCHINI -> ALMOND -> BANANA -> MANGO
        $prodW = Product::create([
            'name' => 'WATERMELON POWDER',
            'type' => 'FINISHED',
            'unit' => 'KG',
            'rate' => 140.0,
            'threshold' => 10.0,
            'is_active' => true,
        ]);
        Stock::create([
            'user_id' => $this->adminUser->id,
            'location_id' => $this->location->id,
            'product_id' => $prodW->id,
            'stage' => 'FINISHED',
            'grade' => 'NONE',
            'quantity' => 0,
            'transaction_type' => 'IN',
        ]);

        $responseWithZeroLow = $this->withSession([
            'auth_user' => $this->adminUser->toArray(),
        ])->get('/admin/stock');
        $responseWithZeroLow->assertStatus(200);
        $content3 = $responseWithZeroLow->getContent();
        $tbodyStart3 = strpos($content3, '<tbody id="finished-stock-tbody">');
        $tbodyEnd3 = strpos($content3, '</tbody>', $tbodyStart3);
        $tbody3 = substr($content3, $tbodyStart3, $tbodyEnd3 - $tbodyStart3);

        $posW3 = strpos($tbody3, 'WATERMELON POWDER');
        $posZ3 = strpos($tbody3, 'ZUCCHINI POWDER');
        $posA3 = strpos($tbody3, 'ALMOND POWDER');
        $this->assertNotFalse($posW3, 'WATERMELON POWDER not found');
        $this->assertTrue($posW3 < $posZ3, 'Low-stock WATERMELON POWDER must sort A-Z before low-stock ZUCCHINI POWDER');
        $this->assertTrue($posZ3 < $posA3, 'All low-stock items must appear before normal-stock ALMOND POWDER');

        // Verify live stock API keeps alphabetical A to Z data ordering
        $liveResponse = $this->withSession([
            'auth_user' => $this->adminUser->toArray(),
        ])->get('/admin/stock/live');
        $liveResponse->assertStatus(200);

        $liveNames = collect($liveResponse->json('data'))
            ->where('stage', 'FINISHED')
            ->pluck('name')
            ->values()
            ->toArray();

        $this->assertEquals(['ALMOND POWDER', 'BANANA POWDER', 'MANGO POWDER', 'WATERMELON POWDER', 'ZUCCHINI POWDER'], $liveNames);
    }
}
