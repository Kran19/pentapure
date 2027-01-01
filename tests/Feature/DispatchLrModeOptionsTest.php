<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DispatchLog;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Transporter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class DispatchLrModeOptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $salesUser;
    private User $dispatchUser;
    private User $subAdminReadOnly;
    private Company $company;
    private Transporter $transporter;
    private Product $product;
    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name'     => 'Admin Tester',
            'email'    => 'admin-lrmode@example.com',
            'password' => 'password123',
            'role'     => 'ADMIN',
            'status'   => 'ACTIVE',
        ]);
        $this->salesUser = User::create([
            'name'     => 'Sales Tester',
            'email'    => 'sales-lrmode@example.com',
            'password' => 'password123',
            'role'     => 'SALES',
            'status'   => 'ACTIVE',
        ]);
        $this->dispatchUser = User::create([
            'name'     => 'Dispatch Tester',
            'email'    => 'dispatch-lrmode@example.com',
            'password' => 'password123',
            'role'     => 'DISPATCH',
            'status'   => 'ACTIVE',
        ]);
        $this->subAdminReadOnly = User::create([
            'name'        => 'View SubAdmin',
            'email'       => 'subadmin-lrmode@example.com',
            'password'    => 'password123',
            'role'        => 'SUB_ADMIN',
            'status'      => 'ACTIVE',
            'permissions' => ['view_admin_dispatch_activity', 'view_dispatch_history'],
        ]);

        $this->company = Company::create(['name' => 'Mahadev Spices Pvt Ltd']);
        $this->transporter = Transporter::create(['name' => 'Direct Delivery']);
        $this->product = Product::create([
            'name'      => 'Turmeric Powder',
            'type'      => 'FINISHED',
            'unit'      => 'kg',
            'is_active' => true,
        ]);
        $this->location = Location::create(['name' => 'MAIN FACTORY']);

        Stock::create([
            'product_id'       => $this->product->id,
            'stage'            => 'FINISHED',
            'grade'            => 'GOLD',
            'quantity'         => 1000,
            'transaction_type' => 'IN',
            'location_id'      => $this->location->id,
            'user_id'          => $this->admin->id,
        ]);
    }

    private function createOpenOrder(float $qty = 50): array
    {
        $order = Order::create([
            'created_by'      => $this->salesUser->id,
            'company_id'      => $this->company->id,
            'transporter_id'  => $this->transporter->id,
            'total'           => $qty * 200,
            'status'          => 'OPEN',
            'dispatch_status' => 'PENDING',
        ]);
        $item = OrderItem::create([
            'order_id'       => $order->id,
            'product_id'     => $this->product->id,
            'grade'          => 'GOLD',
            'quantity'       => $qty,
            'dispatched_qty' => 0,
            'price'          => 200,
        ]);

        return [$order, $item];
    }

    public function test_dispatch_action_page_renders_all_four_lr_copy_options(): void
    {
        $session = ['auth_user' => [
            'id'   => $this->dispatchUser->id,
            'name' => $this->dispatchUser->name,
            'role' => 'DISPATCH',
        ]];

        $res = $this->withSession($session)->get('/dispatch/action');
        $res->assertStatus(200);
        $res->assertSee('LR Copy (Optional) — Photo or PDF');
        $res->assertSee('OUR EECO');
        $res->assertSee('OUR BOLERO');
        $res->assertSee('LOCAL TRANSPORT');
        $res->assertSee('PRIVATE VEHICLE');
        $res->assertSee('NO BOOKING');
        $res->assertSee('selectDispatchLrMode');
    }

    public function test_store_dispatch_saves_all_four_lr_modes_and_rejects_invalid_mode(): void
    {
        $session = ['auth_user' => [
            'id'   => $this->dispatchUser->id,
            'name' => $this->dispatchUser->name,
            'role' => 'DISPATCH',
        ]];

        // Invalid lr_type must fail validation with 422 and NOT deduct stock
        [$badOrder, $badItem] = $this->createOpenOrder(20);
        $badRes = $this->withSession($session)->postJson('/dispatch/action', [
            'order_id' => $badOrder->id,
            'lr_type'  => 'INVALID_MODE_XYZ',
            'items'    => [[
                'order_item_id'   => $badItem->id,
                'quantity'        => 20,
                'location_splits' => [[
                    'location_key'          => $this->location->name,
                    'dispatch_location_qty' => 20,
                ]],
            ]],
        ]);
        $badRes->assertStatus(422);
        $this->assertSame(0, DispatchLog::where('order_id', $badOrder->id)->count());

        // All 4 canonical options save cleanly and persist normalized keys
        foreach (DispatchLog::LR_MODES as $modeKey => $modeLabel) {
            [$order, $item] = $this->createOpenOrder(25);
            $res = $this->withSession($session)->postJson('/dispatch/action', [
                'order_id' => $order->id,
                'lr_type'  => $modeKey,
                'items'    => [[
                    'order_item_id'   => $item->id,
                    'quantity'        => 25,
                    'location_splits' => [[
                        'location_key'          => $this->location->name,
                        'dispatch_location_qty' => 25,
                    ]],
                ]],
            ]);
            $res->assertStatus(200)->assertJson(['success' => true]);

            $log = DispatchLog::where('order_id', $order->id)->first();
            $this->assertNotNull($log);
            $this->assertSame($modeKey, $log->lr_type);
            $this->assertSame($modeLabel, $log->lr_type_label);
            $this->assertNull($log->lr_image_path);
        }
    }

    public function test_lr_mode_displays_across_all_views_smart_search_and_all_four_pdfs(): void
    {
        $dispatchSession = ['auth_user' => [
            'id'   => $this->dispatchUser->id,
            'name' => $this->dispatchUser->name,
            'role' => 'DISPATCH',
        ]];
        $salesSession = ['auth_user' => [
            'id'   => $this->salesUser->id,
            'name' => $this->salesUser->name,
            'role' => 'SALES',
        ]];
        $adminSession = ['auth_user' => [
            'id'   => $this->admin->id,
            'name' => $this->admin->name,
            'role' => 'ADMIN',
        ]];
        $subAdminSession = ['auth_user' => $this->subAdminReadOnly->toArray()];

        [$order, $item] = $this->createOpenOrder(40);
        $this->withSession($dispatchSession)->postJson('/dispatch/action', [
            'order_id' => $order->id,
            'lr_type'  => 'OUR_BOLERO',
            'items'    => [[
                'order_item_id'   => $item->id,
                'quantity'        => 40,
                'location_splits' => [[
                    'location_key'          => $this->location->name,
                    'dispatch_location_qty' => 40,
                ]],
            ]],
        ])->assertStatus(200);

        $log = DispatchLog::where('order_id', $order->id)->firstOrFail();

        // 1. Dispatch History shows OUR BOLERO (and NOT LR PENDING) + searchable via Smart Search
        $dispHist = $this->withSession($dispatchSession)->get('/dispatch/history?q=' . urlencode('OUR BOLERO'));
        $dispHist->assertStatus(200);
        $dispHist->assertSee('OUR BOLERO');
        $dispHist->assertDontSee('LR Copy Pending for Order #' . $order->id);

        // 2. Dispatch Home (Completed tab) shows OUR BOLERO
        $dispHome = $this->withSession($dispatchSession)->get('/dispatch/home?tab=completed');
        $dispHome->assertStatus(200);
        $dispHome->assertSee('OUR BOLERO');

        // 3. Dispatch Report shows OUR BOLERO
        $dispRep = $this->withSession($dispatchSession)->get('/dispatch/report');
        $dispRep->assertStatus(200);
        $dispRep->assertSee('OUR BOLERO');

        // 4. Sales History shows OUR BOLERO (and NOT LR Copy Pending) + searchable
        $salesHist = $this->withSession($salesSession)->get('/sales/history?q=' . urlencode('OUR BOLERO'));
        $salesHist->assertStatus(200);
        $salesHist->assertSee('OUR BOLERO');
        $salesHist->assertDontSee('Lorry Receipt (LR) Copy Pending');

        // 5. Admin & Sub-Admin Dispatch Activity show OUR BOLERO + searchable
        foreach ([
            $this->withSession($adminSession)->get('/admin/dispatch-activity?q=' . urlencode('OUR BOLERO')),
            $this->withSession($subAdminSession)->get('/sub_admin/dispatch-activity?q=' . urlencode('OUR BOLERO')),
        ] as $actRes) {
            $actRes->assertStatus(200);
            $actRes->assertSee('OUR BOLERO');
            $actRes->assertSee('ORDER #' . $order->id);
        }

        // 6. Dispatch Note PDF renders OUR BOLERO
        $capturedNoteData = [];
        View::composer('pdf.dispatch-note', function ($view) use (&$capturedNoteData) {
            if (empty($capturedNoteData)) {
                $capturedNoteData = $view->getData();
            }
        });
        $this->withSession($dispatchSession)->get("/dispatch/pdf/{$log->id}")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('OUR BOLERO', $capturedNoteData['lrTypeLabel'] ?? null);
        $dispatchNoteHtml = view('pdf.dispatch-note', $capturedNoteData)->render();
        $this->assertStringContainsString('LR Copy', $dispatchNoteHtml);
        $this->assertStringContainsString('OUR BOLERO', $dispatchNoteHtml);

        // 7. Sales Order PDF renders OUR BOLERO
        $capturedOrderData = [];
        View::composer('pdf.sales-order', function ($view) use (&$capturedOrderData) {
            if (empty($capturedOrderData)) {
                $capturedOrderData = $view->getData();
            }
        });
        $this->withSession($salesSession)->get("/sales/order/pdf/{$order->id}")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('OUR BOLERO', $capturedOrderData['lrTypeLabel'] ?? null);
        $salesOrderHtml = view('pdf.sales-order', $capturedOrderData)->render();
        $this->assertStringContainsString('LR Copy', $salesOrderHtml);
        $this->assertStringContainsString('OUR BOLERO', $salesOrderHtml);

        // 8. Dispatch History Report PDF renders OUR BOLERO
        $capturedReportData = [];
        View::composer('pdf.dispatch-history-report', function ($view) use (&$capturedReportData) {
            if (empty($capturedReportData)) {
                $capturedReportData = $view->getData();
            }
        });
        $this->withSession($dispatchSession)->get('/dispatch/history/pdf?range=all&q=' . urlencode('OUR BOLERO'))
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $reportHtml = view('pdf.dispatch-history-report', $capturedReportData)->render();
        $this->assertStringContainsString('LR: OUR BOLERO', $reportHtml);

        // 9. Admin Dispatch Activity Fallback PDF renders OUR BOLERO
        $actPdfHtml = view('admin.dispatch_activity_pdf', [
            'orders' => Order::with(['company', 'transporter', 'creator', 'items.product', 'dispatchLogs', 'dispatchLog.user'])->where('id', $order->id)->get(),
        ])->render();
        $this->assertStringContainsString('LR Copy: OUR BOLERO', $actPdfHtml);
    }

    public function test_update_lr_switches_between_modes_and_image_without_data_loss(): void
    {
        $dispatchSession = ['auth_user' => [
            'id'   => $this->dispatchUser->id,
            'name' => $this->dispatchUser->name,
            'role' => 'DISPATCH',
        ]];

        [$order, $item] = $this->createOpenOrder(30);
        // Dispatch with no LR initially
        $this->withSession($dispatchSession)->postJson('/dispatch/action', [
            'order_id' => $order->id,
            'items'    => [[
                'order_item_id'   => $item->id,
                'quantity'        => 30,
                'location_splits' => [[
                    'location_key'          => $this->location->name,
                    'dispatch_location_qty' => 30,
                ]],
            ]],
        ])->assertStatus(200);

        $log = DispatchLog::where('order_id', $order->id)->firstOrFail();
        $this->assertNull($log->lr_type);

        // Pending LR row on Dispatch History renders all 5 quick-select LR options including PRIVATE VEHICLE
        $pendingHist = $this->withSession($dispatchSession)->get('/dispatch/history');
        $pendingHist->assertStatus(200);
        foreach (DispatchLog::LR_MODES as $mKey => $mLabel) {
            $pendingHist->assertSee(DispatchLog::lrModeIcon($mKey) . ' ' . $mLabel);
        }

        // Update to LOCAL_TRANSPORT via update-lr
        $this->withSession($dispatchSession)->postJson('/dispatch/update-lr', [
            'log_id'  => $log->id,
            'lr_type' => 'LOCAL_TRANSPORT',
        ])->assertStatus(200)->assertJson([
            'success'       => true,
            'lr_type'       => 'LOCAL_TRANSPORT',
            'lr_type_label' => 'LOCAL TRANSPORT',
        ]);
        $log->refresh();
        $this->assertSame('LOCAL_TRANSPORT', $log->lr_type);
        $this->assertNull($log->lr_image_path);

        // Switch to PRIVATE_VEHICLE (accepts spaced label & key cleanly)
        $this->withSession($dispatchSession)->postJson('/dispatch/update-lr', [
            'log_id'  => $log->id,
            'lr_type' => 'PRIVATE VEHICLE',
        ])->assertStatus(200)->assertJson([
            'success'       => true,
            'lr_type'       => 'PRIVATE_VEHICLE',
            'lr_type_label' => 'PRIVATE VEHICLE',
        ]);
        $log->refresh();
        $this->assertSame('PRIVATE_VEHICLE', $log->lr_type);

        // Dispatch History Smart Search & badges show PRIVATE VEHICLE cleanly
        $privHist = $this->withSession($dispatchSession)->get('/dispatch/history?q=' . urlencode('PRIVATE VEHICLE'));
        $privHist->assertStatus(200);
        $privHist->assertSee('PRIVATE VEHICLE');

        // Switch to NO_BOOKING
        $this->withSession($dispatchSession)->postJson('/dispatch/update-lr', [
            'log_id'  => $log->id,
            'lr_type' => 'NO BOOKING',
        ])->assertStatus(200)->assertJson([
            'success'       => true,
            'lr_type'       => 'NO_BOOKING',
            'lr_type_label' => 'NO BOOKING',
        ]);
        $log->refresh();
        $this->assertSame('NO_BOOKING', $log->lr_type);

        // Switch from mode to uploaded PNG image — lr_type clears cleanly, order & dispatch data intact
        $tinyPng = 'data:image/png;base64,' . base64_encode(base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII='
        ));
        $this->withSession($dispatchSession)->postJson('/dispatch/update-lr', [
            'log_id'   => $log->id,
            'lr_image' => $tinyPng,
        ])->assertStatus(200)->assertJson(['success' => true]);
        $log->refresh();
        $this->assertNull($log->lr_type);
        $this->assertNotEmpty($log->lr_image_path);
        $uploadedTestPath = $log->lr_image_path;

        // Switch back from uploaded image to OUR_EECO — does NOT resurrect backup image or show missing file
        $this->withSession($dispatchSession)->postJson('/dispatch/update-lr', [
            'log_id'  => $log->id,
            'lr_type' => 'OUR_EECO',
        ])->assertStatus(200)->assertJson(['success' => true, 'lr_type' => 'OUR_EECO']);

        // Clean up temporary test image written to disk during test
        \App\Http\Controllers\DispatchController::deletePhysicalLrCopies($uploadedTestPath, true);

        $log->refresh();
        $this->assertSame('OUR_EECO', $log->lr_type);
        $this->assertNull($log->lr_image_path);

        $collected = \App\Http\Controllers\DispatchController::collectOrderLrCopies($order->fresh('dispatchLogs'));
        $this->assertEmpty($collected['lrCopies']);
        $this->assertEmpty($collected['missingLogs']);
        $this->assertSame('OUR EECO', $collected['latestLrTypeLabel']);

        // Order items & dispatched qty remained completely intact throughout
        $this->assertEquals(30.0, (float) $item->fresh()->dispatched_qty);
    }
}
