<?php

namespace Tests\Feature;

    use App\Models\Company;
    use App\Models\DispatchLog;
    use App\Models\Grade;
    use App\Models\Order;
    use App\Models\OrderItem;
    use App\Models\Product;
    use App\Models\Transporter;
    use App\Models\User;
    use Illuminate\Foundation\Testing\RefreshDatabase;
    use Tests\TestCase;

    class SalesTest extends TestCase
    {
        use RefreshDatabase;

        protected User $salesUser;
        protected Company $company;
        protected Transporter $transporter;
        protected Product $product;
        protected Grade $gradeA;
        protected Grade $gradeB;

        protected function setUp(): void
        {
            parent::setUp();

            $this->salesUser = User::create([
                'name' => 'Sales Manager',
                'email' => 'sales@example.com',
                'password' => 'password123',
                'role' => 'SALES',
                'status' => 'ACTIVE',
            ]);

            $this->company = Company::create([
                'name' => 'ACME CORP',
                'gst' => '00AAAAA0000A1Z0',
                'contact' => '+91 9876543210',
                'address' => '123 Main St',
            ]);

            $this->transporter = Transporter::create([
                'name' => 'EXPRESS LOGISTICS',
                'gst' => 'N/A',
                'contact' => '+91 9123456789',
                'vehicles' => 'Truck MH-12-1234',
            ]);

            $this->product = Product::create([
                'name' => 'Finished Pipe 50mm',
                'type' => 'FINISHED',
                'unit' => 'm',
                'is_active' => true,
            ]);

            $this->gradeA = Grade::create(['name' => 'GRADE-A', 'is_active' => true]);
            $this->gradeB = Grade::create(['name' => 'GRADE-B', 'is_active' => true]);

            // Attach GRADE-A to $product
            $this->product->grades()->attach($this->gradeA->id);
        }

        public function test_sales_user_can_create_company_and_transporter(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $compResponse = $this->withSession($session)->postJson('/sales/company', [
                'name' => 'BETA LTD',
                'gst' => 'N/A',
                'contact' => '9998887776',
                'address' => 'Industrial Area',
                'pincode' => '380001',
            ]);

            $compResponse->assertJson(['success' => true]);
            $this->assertDatabaseHas('companies', ['name' => 'BETA LTD', 'pincode' => '380001']);

            $transResponse = $this->withSession($session)->postJson('/sales/transport', [
                'name' => 'FAST FREIGHT',
                'gst' => 'N/A',
                'contact' => '8887776665',
            ]);

            $transResponse->assertJson(['success' => true]);
            $this->assertDatabaseHas('transporters', ['name' => 'FAST FREIGHT']);

            // Test creating company with minimal fields (address and contact omitted)
            $minimalComp = $this->withSession($session)->postJson('/sales/company', [
                'name' => 'MINIMAL CO',
                'gst' => '22AAAAA0000A1Z2',
            ]);
            $minimalComp->assertJson(['success' => true]);
            $this->assertDatabaseHas('companies', ['name' => 'MINIMAL CO', 'gst' => '22AAAAA0000A1Z2']);

            // Test creating transporter with minimal fields (contact and vehicles omitted)
            $minimalTrans = $this->withSession($session)->postJson('/sales/transport', [
                'name' => 'MINIMAL TRANS',
                'gst' => '33BBBBB0000B1Z3',
            ]);
            $minimalTrans->assertJson(['success' => true]);
            $this->assertDatabaseHas('transporters', ['name' => 'MINIMAL TRANS', 'gst' => '33BBBBB0000B1Z3']);
        }

        public function test_sales_user_can_create_order_with_valid_product_and_grade(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $response = $this->withSession($session)->postJson('/sales/order', [
                'company_id' => $this->company->id,
                'transporter_id' => $this->transporter->id,
                'due_date' => '2026-10-20',
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'grade' => 'GRADE-A',
                        'quantity' => 100,
                        'price' => 50.50,
                    ]
                ],
                'notes' => 'Test order creation',
            ]);

            $response->assertJson(['success' => true]);

            $this->assertDatabaseHas('orders', [
                'company_id' => $this->company->id,
                'transporter_id' => $this->transporter->id,
                'status' => 'OPEN',
                'dispatch_status' => 'PENDING',
                'total' => 5050.00,
            ]);

            $createdOrder = Order::latest('id')->first();
            $this->assertEquals('2026-10-20', \Carbon\Carbon::parse($createdOrder->due_date)->format('Y-m-d'));
        }

        public function test_sales_order_creation_fails_when_grade_invalid_for_product(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // GRADE-B is not attached to $product
            $response = $this->withSession($session)->postJson('/sales/order', [
                'company_id' => $this->company->id,
                'transporter_id' => $this->transporter->id,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'grade' => 'GRADE-B',
                        'quantity' => 100,
                        'price' => 50.50,
                    ]
                ],
            ]);

            $response->assertStatus(422);
            $response->assertJson(['success' => false]);
        }

        public function test_sales_user_can_cancel_open_order(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $order = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'transporter_id' => $this->transporter->id,
                'total' => 1000,
                'status' => 'OPEN',
                'dispatch_status' => 'PENDING',
            ]);

            $response = $this->withSession($session)->postJson("/sales/order/{$order->id}/cancel");
            $response->assertJson(['success' => true]);

            $this->assertDatabaseHas('orders', [
                'id' => $order->id,
                'status' => 'CANCELLED',
            ]);
        }

        public function test_cannot_cancel_dispatched_order(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $order = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'transporter_id' => $this->transporter->id,
                'total' => 1000,
                'status' => 'OPEN',
                'dispatch_status' => 'PARTIAL',
            ]);

            $response = $this->withSession($session)->postJson("/sales/order/{$order->id}/cancel");
            $response->assertStatus(422);
        }

        public function test_sales_user_can_delete_unused_company_and_transporter(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $tempComp = Company::create(['name' => 'TEMP COMP']);
            $tempTrans = Transporter::create(['name' => 'TEMP TRANS']);

            $delComp = $this->withSession($session)->deleteJson("/sales/company/{$tempComp->id}");
            $delComp->assertJson(['success' => true]);
            $this->assertDatabaseMissing('companies', ['id' => $tempComp->id]);

            $delTrans = $this->withSession($session)->deleteJson("/sales/transport/{$tempTrans->id}");
            $delTrans->assertJson(['success' => true]);
            $this->assertDatabaseMissing('transporters', ['id' => $tempTrans->id]);
        }

        public function test_sales_order_pdf_download_routes(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $order = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'transporter_id' => $this->transporter->id,
                'total' => 1000,
                'status' => 'OPEN',
                'dispatch_status' => 'PENDING',
            ]);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $this->product->id,
                'grade' => 'GRADE-A',
                'quantity' => 10,
                'price' => 100,
            ]);

            $response1 = $this->withSession($session)->get("/sales/order/pdf/{$order->id}");
            $response1->assertStatus(200);

            $response2 = $this->withSession($session)->get("/sales/sales/order/pdf/{$order->id}");
            $response2->assertStatus(200);
        }

        public function test_na_grade_is_valid_for_product_with_assigned_grades(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // Attach specific grades to product
            $this->product->grades()->sync([$this->gradeA->id, $this->gradeB->id]);

            $response = $this->withSession($session)->postJson('/sales/action', [
                'company_id' => $this->company->id,
                'transporter_id' => $this->transporter->id,
                'notes' => 'Test order with NA grade',
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'grade' => 'NA',
                        'quantity' => 10,
                        'price' => 50,
                    ]
                ]
            ]);

            $response->assertStatus(200);
            $response->assertJson(['success' => true]);
        }

        public function test_select_company_and_transport_placeholders_and_transporter_modal_is_blank(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $response = $this->withSession($session)->get('/sales/action');
            $response->assertStatus(200);

            // Verify Select Company has descriptive placeholder instead of "NA"
            $response->assertSee('-- Select Company --');

            // Verify Select Transport shows selectable "NA" when not selected
            $response->assertSee('<option value="" selected>NA</option>', false);

            // Verify app.js openAddTransportModal has blank input defaults
            $appJs = file_get_contents(public_path('js/app.js'));
            $this->assertStringContainsString('id="swal-trans-name" class="swal2-input" style="width:100%; margin:0; padding:0.6rem; font-size:0.9rem; box-sizing:border-box; border-radius:6px;" value="" placeholder="Enter transporter name"', $appJs);
            $this->assertStringContainsString('id="swal-trans-gst" class="swal2-input" style="width:100%; margin:0; padding:0.6rem; font-size:0.9rem; box-sizing:border-box; border-radius:6px;" value="" placeholder="Optional"', $appJs);
            $this->assertStringContainsString('id="swal-trans-code" class="swal2-input" value="" placeholder="+91"', $appJs);
        }

        public function test_sales_user_can_create_order_with_na_transporter(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $response = $this->withSession($session)->postJson('/sales/action', [
                'company_id' => $this->company->id,
                'transporter_id' => 'NA',
                'notes' => 'Test order with NA transport',
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'grade' => 'GRADE-A',
                        'quantity' => 15,
                        'price' => 120,
                    ]
                ]
            ]);

            $response->assertStatus(200);
            $response->assertJson(['success' => true]);

            $order = Order::where('notes', 'Test order with NA transport')->first();
            $this->assertNotNull($order);
            $this->assertNull($order->transporter_id);
        }

        public function test_sales_history_renders_lr_copies_with_single_and_multiple_download_buttons(): void
        {
            $order = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 12000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PARTIAL_DISPATCH',
            ]);

            $log1 = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $this->salesUser->id,
                'transporter_id' => $this->transporter->id,
                'lr_image_path'  => 'uploads/lr/test1.jpg',
                'lr_no'          => 'LR123',
            ]);

            $log2 = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $this->salesUser->id,
                'transporter_id' => $this->transporter->id,
                'lr_image_path'  => 'uploads/lr/test2.jpg',
                'lr_no'          => 'LR456',
            ]);

            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $response = $this->withSession($session)->get('/sales/history');
            $response->assertStatus(200);
            $content = $response->getContent();

            // Verify LR Copies section header and counts
            $this->assertStringContainsString('Dispatched Lorry Receipt (LR) Copies', $content);
            $this->assertStringContainsString('LR UPLOADED', $content);
            $this->assertStringContainsString('Download All (2) LRs (ZIP)', $content);

            // Verify individual LR copies with single download button
            $dsp1 = 'DSP-' . str_pad($log1->id, 4, '0', STR_PAD_LEFT);
            $dsp2 = 'DSP-' . str_pad($log2->id, 4, '0', STR_PAD_LEFT);
            $this->assertStringContainsString($dsp1, $content);
            $this->assertStringContainsString($dsp2, $content);
            $this->assertStringContainsString('/dispatch/download-lr/' . $log1->id, $content);
            $this->assertStringContainsString('/dispatch/download-lr/' . $log2->id, $content);
            $this->assertStringContainsString('Download LR', $content);
        }

        public function test_sales_user_can_download_single_and_multiple_lr_copies(): void
        {
            // Create dummy file for download
            $testDir = public_path('uploads/lr');
            if (!file_exists($testDir)) {
                mkdir($testDir, 0777, true);
            }
            $testFile = $testDir . '/test_download.jpg';
            file_put_contents($testFile, 'dummy image content');

            $order = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 12000,
                'status'          => 'OPEN',
                'dispatch_status' => 'DONE',
            ]);

            $log = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $this->salesUser->id,
                'transporter_id' => $this->transporter->id,
                'lr_image_path'  => 'uploads/lr/test_download.jpg',
                'lr_no'          => 'LR999',
            ]);

            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // 1. Download via /sales/dispatch/download-lr/{id}
            $res1 = $this->withSession($session)->get('/sales/dispatch/download-lr/' . $log->id);
            $res1->assertStatus(200);

            // 2. Download via /sales/download-lr/{id}
            $res2 = $this->withSession($session)->get('/sales/download-lr/' . $log->id);
            $res2->assertStatus(200);

            // 3. Download multiple via /sales/dispatch/download-multiple-lr?order_id={id}
            $res3 = $this->withSession($session)->get('/sales/dispatch/download-multiple-lr?order_id=' . $order->id);
            $res3->assertStatus(200);

            // Cleanup
            @unlink($testFile);
        }

        public function test_sales_history_updates_dispatched_and_pending_quantities_accurately(): void
        {
            $order = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 10000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PENDING',
            ]);

            $orderItem = OrderItem::create([
                'order_id'       => $order->id,
                'product_id'     => $this->product->id,
                'grade'          => 'A',
                'quantity'       => 100,
                'price'          => 100,
                'dispatched_qty' => 0,
            ]);

            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // 1. Initial State: 100 kg ordered, 0 kg dispatched, 100 kg pending in accordion details
            $resp1 = $this->withSession($session)->get('/sales/history');
            $resp1->assertStatus(200);
            $content1 = $resp1->getContent();
            // Quantity badges removed from card header
            $this->assertStringNotContainsString('ORDER: <strong', $content1);
            $this->assertStringContainsString('>100 kg<', $content1);
            $this->assertStringContainsString('>0 kg<', $content1);
            $this->assertStringContainsString('PENDING', $content1);

            // 2. Partial Dispatch: dispatch 40 kg
            $dispatchLog = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $this->salesUser->id,
                'transporter_id' => $this->transporter->id,
            ]);
            \App\Models\DispatchLogItem::create([
                'dispatch_log_id' => $dispatchLog->id,
                'order_item_id'   => $orderItem->id,
                'quantity'        => 40,
            ]);

            $resp2 = $this->withSession($session)->get('/sales/history');
            $resp2->assertStatus(200);
            $content2 = $resp2->getContent();
            $this->assertStringContainsString('>40 kg<', $content2);
            $this->assertStringContainsString('>60 kg<', $content2);
            $this->assertStringContainsString('PARTIAL', $content2);
            $this->assertStringContainsString('DISPATCH DATE:', $content2);

            // 3. Full Dispatch: dispatch remaining 60 kg
            $dispatchLog2 = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $this->salesUser->id,
                'transporter_id' => $this->transporter->id,
            ]);
            \App\Models\DispatchLogItem::create([
                'dispatch_log_id' => $dispatchLog2->id,
                'order_item_id'   => $orderItem->id,
                'quantity'        => 60,
            ]);

            $resp3 = $this->withSession($session)->get('/sales/history');
            $resp3->assertStatus(200);
            $content3 = $resp3->getContent();
            $this->assertStringContainsString('>100 kg<', $content3);
            $this->assertStringContainsString('FULLY DISPATCHED', $content3);
            $this->assertStringContainsString('DISPATCH DATE:', $content3);
            $this->assertStringContainsString('Dispatch Date', $content3);

            // 4. Specifically verify on /sales/history?page=1&status=DONE
            $respDone = $this->withSession($session)->get('/sales/history?page=1&status=DONE');
            $respDone->assertStatus(200);
            $contentDone = $respDone->getContent();
            $this->assertStringContainsString('DISPATCH DATE:', $contentDone);
            $this->assertStringContainsString('Dispatch Date', $contentDone);
            $this->assertStringContainsString(now()->timezone('Asia/Kolkata')->format('d M Y'), $contentDone);
            // Verify Delete Order button is disabled for fully dispatched order
            $this->assertStringContainsString('disabled', $contentDone);
            $this->assertStringContainsString('Cannot delete order: This order has already been fully dispatched.', $contentDone);

            // 5. Verify backend prevents deleting fully dispatched order
            $delResp = $this->withSession($session)->deleteJson("/sales/order/{$order->id}/delete");
            $delResp->assertStatus(422);
            $delResp->assertJson(['success' => false]);
            $this->assertNotNull(Order::find($order->id));
        }

        public function test_sales_home_displays_pending_and_partial_orders_and_stats(): void
        {
            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $today = now()->timezone('Asia/Kolkata')->format('Y-m-d');

            // 1. Create a Pending Order Due Today
            $pendingOrder = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 5000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PENDING',
                'due_date'        => $today,
            ]);
            OrderItem::create([
                'order_id'       => $pendingOrder->id,
                'product_id'     => $this->product->id,
                'grade'          => 'A',
                'quantity'       => 50,
                'dispatched_qty' => 0,
                'rate'           => 100,
                'price'          => 100,
                'amount'         => 5000,
            ]);

            // 2. Create a Partial Order Due Today
            $partialOrder = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 8000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PARTIAL',
                'due_date'        => $today,
            ]);
            $partialItem = OrderItem::create([
                'order_id'       => $partialOrder->id,
                'product_id'     => $this->product->id,
                'grade'          => 'A',
                'quantity'       => 80,
                'dispatched_qty' => 30,
                'rate'           => 100,
                'price'          => 100,
                'amount'         => 8000,
            ]);

            $dispatchLog = DispatchLog::create([
                'order_id'       => $partialOrder->id,
                'user_id'        => $this->salesUser->id,
                'transporter_id' => $this->transporter->id,
            ]);
            \App\Models\DispatchLogItem::create([
                'dispatch_log_id' => $dispatchLog->id,
                'order_item_id'   => $partialItem->id,
                'quantity'        => 30,
            ]);

            // 3. Create a Future Order (NOT due today, must be excluded from sales/home)
            $futureOrder = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 3000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PENDING',
                'due_date'        => now()->timezone('Asia/Kolkata')->addDays(5)->format('Y-m-d'),
            ]);
            OrderItem::create([
                'order_id'       => $futureOrder->id,
                'product_id'     => $this->product->id,
                'grade'          => 'A',
                'quantity'       => 30,
                'dispatched_qty' => 0,
                'rate'           => 100,
                'price'          => 100,
                'amount'         => 3000,
            ]);

            $res = $this->withSession($session)->get('/sales/home?tab=all');
            $res->assertStatus(200);

            // Verify KPI Stat Cards
            $res->assertSee('Pending Orders');
            $res->assertSee('Partial Orders');
            $res->assertSee('Dispatched Orders');
            $res->assertSee('Due Today Orders');

            // Verify Orders Due Today section
            $res->assertSee('Orders Due Today');

            // Verify both pending and partial orders due today are present
            $content = $res->getContent();
            $this->assertStringContainsString('#' . $pendingOrder->id . '</span>', $content);
            $this->assertStringContainsString('#' . $partialOrder->id . '</span>', $content);
            // Verify future order (not due today) is excluded from sales/home
            $this->assertStringNotContainsString('#' . $futureOrder->id . '</span>', $content);
            $this->assertStringContainsString('Disp: 30 kg', $content);
            $this->assertStringContainsString('Rem: 50 kg', $content);

            // Verify the future order is still accessible in sales history
            $histRes = $this->withSession($session)->get('/sales/history');
            $histRes->assertStatus(200);
            $this->assertStringContainsString('#' . $futureOrder->id, $histRes->getContent());
        }

        public function test_sales_history_displays_delete_order_button(): void
        {
            $order = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 4000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PENDING',
                'due_date'        => now()->toDateString(),
            ]);

            OrderItem::create([
                'order_id'       => $order->id,
                'product_id'     => $this->product->id,
                'grade'          => 'A',
                'quantity'       => 40,
                'dispatched_qty' => 0,
                'price'          => 100,
            ]);

            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $res = $this->withSession($session)->get('/sales/history');
            $res->assertStatus(200);
            $res->assertSee('🗑️ Delete Order');
            $res->assertSee('app.deleteSalesOrder(' . $order->id . ')', false);
        }

        public function test_delete_sales_order_removes_order_dispatch_logs_and_stock_records(): void
        {
            // 1. Create order and item
            $order = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 6000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PARTIAL',
                'due_date'        => now()->toDateString(),
            ]);

            $item = OrderItem::create([
                'order_id'       => $order->id,
                'product_id'     => $this->product->id,
                'grade'          => 'A',
                'quantity'       => 60,
                'dispatched_qty' => 20,
                'price'          => 100,
            ]);

            // 2. Create dispatch log & dispatch item
            $dispatchLog = DispatchLog::create([
                'order_id'       => $order->id,
                'user_id'        => $this->salesUser->id,
                'transporter_id' => $this->transporter->id,
            ]);

            $logItem = \App\Models\DispatchLogItem::create([
                'dispatch_log_id' => $dispatchLog->id,
                'order_item_id'   => $item->id,
                'quantity'        => 20,
            ]);

            // 3. Create stock deduction record referencing round #$dispatchLog->id
            $location = \App\Models\Location::firstOrCreate(['name' => 'Main Warehouse']);
            $stock = \App\Models\Stock::create([
                'product_id'       => $this->product->id,
                'user_id'          => $this->salesUser->id,
                'location_id'      => $location->id,
                'stage'            => 'FINISHED',
                'grade'            => 'A',
                'quantity'         => 20,
                'transaction_type' => 'OUT',
                'notes'            => "Dispatched: Order #{$order->id} (Partial round #{$dispatchLog->id})",
            ]);

            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // 4. Delete the order via DELETE route
            $response = $this->withSession($session)
                ->deleteJson("/sales/order/{$order->id}");

            $response->assertStatus(200);
            $response->assertJson(['success' => true]);

            // 5. Verify order is deleted
            $this->assertNull(Order::find($order->id));
            $this->assertEquals(0, OrderItem::where('order_id', $order->id)->count());

            // 6. Verify dispatch log and log items are deleted
            $this->assertNull(DispatchLog::find($dispatchLog->id));
            $this->assertEquals(0, \App\Models\DispatchLogItem::where('dispatch_log_id', $dispatchLog->id)->count());

            // 7. Verify stock deduction record was cleaned up
            $this->assertNull(\App\Models\Stock::find($stock->id));
        }

        public function test_order_can_be_deleted_via_delete_method_on_delete_suffix_route(): void
        {
            $order = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'total'      => 500,
                'status'     => 'APPROVED',
                'date'       => now()->toDateString(),
            ]);

            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // Call /sales/order/{id}/delete with DELETE method
            $response = $this->withSession($session)
                ->deleteJson("/sales/order/{$order->id}/delete");

            $response->assertStatus(200);
            $response->assertJson(['success' => true]);
            $this->assertNull(Order::find($order->id));

            // Also test POST with _method = DELETE on /sales/order/{id}/delete
            $order2 = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'total'      => 600,
                'status'     => 'APPROVED',
                'date'       => now()->toDateString(),
            ]);

            $response2 = $this->withSession($session)
                ->postJson("/sales/order/{$order2->id}/delete", [
                    '_method' => 'DELETE',
                ]);

            $response2->assertStatus(200);
            $response2->assertJson(['success' => true]);
            $this->assertNull(Order::find($order2->id));
        }

        public function test_company_and_transporter_deletion_is_prevented_when_used_in_orders_or_dispatches(): void
        {
            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // 1. Create an order using $this->company and $this->transporter
            $order = Order::create([
                'created_by'     => $this->salesUser->id,
                'company_id'     => $this->company->id,
                'transporter_id' => $this->transporter->id,
                'total'          => 1500,
                'status'         => 'PENDING',
                'date'           => now()->toDateString(),
            ]);

            // Attempt to delete company -> should be rejected with 422
            $respCompany = $this->withSession($session)->deleteJson("/sales/company/{$this->company->id}");
            $respCompany->assertStatus(422);
            $respCompany->assertJson(['success' => false]);
            $this->assertNotNull(Company::find($this->company->id));

            // Attempt to delete transporter -> should be rejected with 422
            $respTrans = $this->withSession($session)->deleteJson("/sales/transport/{$this->transporter->id}");
            $respTrans->assertStatus(422);
            $respTrans->assertJson(['success' => false]);
            $this->assertNotNull(Transporter::find($this->transporter->id));

            // Verify action view marks both as is_used = true and renders disabled delete buttons
            $actionResp = $this->withSession($session)->get("/sales/action");
            $actionResp->assertStatus(200);
            $actionResp->assertSee('IN USE');
            $actionResp->assertSee('disabled', false);

            // 2. Unused company and transporter should be deletable
            $freeCompany = Company::create([
                'name' => 'UNUSED COMPANY PVT LTD',
                'gst' => '00BBBBB0000B1Z0',
                'contact' => '+91 9876543299',
                'address' => '456 Free St',
            ]);

            $freeTrans = Transporter::create([
                'name' => 'UNUSED FREIGHT SERVICES',
                'gst' => 'N/A',
                'contact' => '+91 9123456799',
            ]);

            $delFreeComp = $this->withSession($session)->deleteJson("/sales/company/{$freeCompany->id}");
            $delFreeComp->assertStatus(200);
            $delFreeComp->assertJson(['success' => true]);
            $this->assertNull(Company::find($freeCompany->id));

            $delFreeTrans = $this->withSession($session)->deleteJson("/sales/transport/{$freeTrans->id}");
            $delFreeTrans->assertStatus(200);
            $delFreeTrans->assertJson(['success' => true]);
            $this->assertNull(Transporter::find($freeTrans->id));
        }

        public function test_sales_history_orders_sequence_due_today_overdue_upcoming(): void
        {
            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            $today = now()->timezone('Asia/Kolkata')->startOfDay();

            // Order A: 6 days left (upcoming)
            $order6DaysLeft = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'total'      => 725000,
                'status'     => 'OPEN',
                'dispatch_status' => 'PENDING',
                'due_date'   => $today->copy()->addDays(6)->toDateString(),
            ]);

            // Order B: 2 days left (upcoming)
            $order2DaysLeft = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'total'      => 916400,
                'status'     => 'OPEN',
                'dispatch_status' => 'PENDING',
                'due_date'   => $today->copy()->addDays(2)->toDateString(),
            ]);

            // Order C: Due today
            $orderDueToday = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'total'      => 65750,
                'status'     => 'OPEN',
                'dispatch_status' => 'PENDING',
                'due_date'   => $today->toDateString(),
            ]);

            // Order D: 1 day overdue
            $order1DayOverdue = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $this->company->id,
                'total'      => 23500,
                'status'     => 'OPEN',
                'dispatch_status' => 'PENDING',
                'due_date'   => $today->copy()->subDays(1)->toDateString(),
            ]);

            $res = $this->withSession($session)->get('/sales/history?page=1');
            $res->assertStatus(200);

            $html = $res->getContent();

            // Verify the sequence: Due Today -> 1 Day Overdue -> 2 Days Left -> 6 Days Left
            $posDueToday    = strpos($html, "#{$orderDueToday->id} —");
            $pos1DayOverdue = strpos($html, "#{$order1DayOverdue->id} —");
            $pos2DaysLeft   = strpos($html, "#{$order2DaysLeft->id} —");
            $pos6DaysLeft   = strpos($html, "#{$order6DaysLeft->id} —");

            $this->assertNotFalse($posDueToday);
            $this->assertNotFalse($pos1DayOverdue);
            $this->assertNotFalse($pos2DaysLeft);
            $this->assertNotFalse($pos6DaysLeft);

            $this->assertTrue($posDueToday < $pos1DayOverdue, "Due Today should appear before 1 Day Overdue");
            $this->assertTrue($pos1DayOverdue < $pos2DaysLeft, "1 Day Overdue should appear before 2 Days Left");
            $this->assertTrue($pos2DaysLeft < $pos6DaysLeft, "2 Days Left should appear before 6 Days Left");
        }

        public function test_sales_history_smart_search_supports_multi_token_order_id_lr_no_and_product_search(): void
        {
            $companyA = Company::create(['name' => 'Jalaram Gruh Udyog']);
            $companyB = Company::create(['name' => 'Sagar Masala Mart']);
            $transporterA = Transporter::create(['name' => 'Bhavna Roadways', 'contact' => '+91 9000011111']);
            $prodA = Product::create(['name' => 'Dehydrated Garlic Powder', 'type' => 'FINISHED', 'unit' => 'kg', 'is_active' => true]);
            $prodB = Product::create(['name' => 'Red Onion Flakes', 'type' => 'FINISHED', 'unit' => 'kg', 'is_active' => true]);

            $orderA = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $companyA->id,
                'transporter_id'  => $transporterA->id,
                'total'           => 23500,
                'status'          => 'CLOSED',
                'dispatch_status' => 'DONE',
                'notes'           => 'Urgent Karelbagh booking',
            ]);
            OrderItem::create([
                'order_id'       => $orderA->id,
                'product_id'     => $prodA->id,
                'grade'          => 'PREMIUM',
                'quantity'       => 100,
                'dispatched_qty' => 100,
                'price'          => 235,
            ]);
            DispatchLog::create([
                'order_id'       => $orderA->id,
                'user_id'        => $this->salesUser->id,
                'transporter_id' => $transporterA->id,
                'lr_no'          => 'LRSALES88',
            ]);

            $orderB = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $companyB->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 9200,
                'status'          => 'OPEN',
                'dispatch_status' => 'PENDING',
            ]);
            OrderItem::create([
                'order_id'       => $orderB->id,
                'product_id'     => $prodB->id,
                'grade'          => 'REGULAR',
                'quantity'       => 80,
                'dispatched_qty' => 0,
                'price'          => 115,
            ]);

            $session = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // 1. Page renders normal inline Smart Search bar & Select2 Company dropdown (no floating popup box)
            $page = $this->withSession($session)->get('/sales/history');
            $page->assertStatus(200);
            $page->assertSee('sales-smart-search');
            $page->assertSee('Smart Search');
            $page->assertSee('initSalesHistoryCompanySelect2');
            $page->assertSee('getSalesSmartMatches');
            $page->assertSee('filterSalesCardsInPlace');
            $page->assertDontSee('sales-smart-search-results');
            $page->assertDontSee('onSalesSmartSearchFocus');

            // 2. Smart Search by "Order #<id>" isolates matching order card
            $byOrder = $this->withSession($session)->get('/sales/history?q=' . urlencode("Order #{$orderA->id}"));
            $byOrder->assertStatus(200);
            $byOrder->assertSee("#{$orderA->id} —");
            $byOrder->assertDontSee("#{$orderB->id} —");

            // 3. Multi-token cross-field Smart Search ("jalaram garlic premium")
            $byTokens = $this->withSession($session)->get('/sales/history?q=' . urlencode('jalaram garlic premium'));
            $byTokens->assertStatus(200);
            $byTokens->assertSee("#{$orderA->id} —");
            $byTokens->assertDontSee("#{$orderB->id} —");

            // 4. Smart Search by LR No. and Transporter name
            $byLr = $this->withSession($session)->get('/sales/history?q=LRSALES88');
            $byLr->assertStatus(200);
            $byLr->assertSee("#{$orderA->id} —");
            $byLr->assertDontSee("#{$orderB->id} —");

            $byTransporter = $this->withSession($session)->get('/sales/history?q=' . urlencode('Bhavna Roadways'));
            $byTransporter->assertStatus(200);
            $byTransporter->assertSee("#{$orderA->id} —");
            $byTransporter->assertDontSee("#{$orderB->id} —");

            // 5. Sales History PDF export works cleanly with Smart Search query
            $pdfResp = $this->withSession($session)->get('/sales/history/sales/pdf?range=all&q=' . urlencode('jalaram garlic'));
            $pdfResp->assertStatus(200);
            $pdfResp->assertHeader('Content-Type', 'application/pdf');
        }

        public function test_sales_action_sorts_companies_alphabetically_and_renders_smart_search(): void
        {
            $zebra = Company::create([
                'name' => 'Zebra Foods',
                'gst' => '24ZZZZZ0000Z1Z9',
                'contact' => '+91 9000000003',
                'address' => 'Rajkot Road',
                'pincode' => '360001',
            ]);
            $alpha = Company::create([
                'name' => 'alpha Traders',
                'gst' => '24AAAAA0000A1Z1',
                'contact' => '+91 9000000001',
                'address' => 'Ahmedabad Ring',
                'pincode' => '380001',
            ]);
            $mango = Company::create([
                'name' => 'Mango Spices',
                'gst' => '24MMMMM0000M1Z5',
                'contact' => '+91 9000000002',
                'address' => 'Unjha Highway',
                'pincode' => '384170',
            ]);

            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            foreach (['/sales3/action', '/sales/action'] as $uri) {
                $response = $this->withSession($session)->get($uri);
                $response->assertStatus(200);
                $response->assertSee('-- Select Company --');
                $response->assertSee('🔍 Smart Search (A–Z)', false);
                $response->assertSee('initSalesSmartSelect2', false);
                $response->assertSee('initSalesActionSmartDropdowns', false);

                $html = $response->getContent();

                $this->assertSame(1, preg_match('/<select[^>]*id="order-company"[\s\S]*?<\/select>/i', $html, $selectMatch));
                $selectHtml = $selectMatch[0];
                $posSelectAcme = stripos($selectHtml, 'ACME CORP');
                $posSelectAlpha = stripos($selectHtml, 'alpha Traders');
                $posSelectMango = stripos($selectHtml, 'Mango Spices');
                $posSelectZebra = stripos($selectHtml, 'Zebra Foods');
                $this->assertNotFalse($posSelectAcme);
                $this->assertNotFalse($posSelectAlpha);
                $this->assertNotFalse($posSelectMango);
                $this->assertNotFalse($posSelectZebra);
                $this->assertTrue($posSelectAcme < $posSelectAlpha && $posSelectAlpha < $posSelectMango && $posSelectMango < $posSelectZebra);
                $this->assertStringContainsString('data-search=', $selectHtml);
                $this->assertStringContainsString('380001', $selectHtml);
                $this->assertStringContainsString('24MMMMM0000M1Z5', $selectHtml);

                $this->assertSame(1, preg_match('/<tbody[^>]*id="action-companies-tbody"[\s\S]*?<\/tbody>/i', $html, $tbodyMatch));
                $tbodyHtml = $tbodyMatch[0];
                $posRowAcme = stripos($tbodyHtml, 'ACME CORP');
                $posRowAlpha = stripos($tbodyHtml, 'alpha Traders');
                $posRowMango = stripos($tbodyHtml, 'Mango Spices');
                $posRowZebra = stripos($tbodyHtml, 'Zebra Foods');
                $this->assertNotFalse($posRowAcme);
                $this->assertNotFalse($posRowAlpha);
                $this->assertNotFalse($posRowMango);
                $this->assertNotFalse($posRowZebra);
                $this->assertTrue($posRowAcme < $posRowAlpha && $posRowAlpha < $posRowMango && $posRowMango < $posRowZebra);
            }

            // Sales Home and Sales History also receive companies in A-Z order
            $homeResp = $this->withSession($session)->get('/sales3/home');
            $homeResp->assertStatus(200);

            $histResp = $this->withSession($session)->get('/sales3/history');
            $histResp->assertStatus(200);
            $histHtml = $histResp->getContent();
            $this->assertSame(1, preg_match('/<select[^>]*id="sales-history-company-select"[\s\S]*?<\/select>/i', $histHtml, $histSelectMatch));
            $histSelect = $histSelectMatch[0];
            $this->assertTrue(
                stripos($histSelect, 'ACME CORP') < stripos($histSelect, 'alpha Traders')
                && stripos($histSelect, 'alpha Traders') < stripos($histSelect, 'Mango Spices')
                && stripos($histSelect, 'Mango Spices') < stripos($histSelect, 'Zebra Foods')
            );

            // Edit mode preserves pre-selected company and triggers Select2 sync
            $order = Order::create([
                'created_by' => $this->salesUser->id,
                'company_id' => $mango->id,
                'transporter_id' => $this->transporter->id,
                'total' => 500,
                'status' => 'PENDING',
                'dispatch_status' => 'PENDING',
            ]);
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $this->product->id,
                'grade' => 'GRADE-A',
                'quantity' => 5,
                'dispatched_qty' => 0,
                'price' => 100,
            ]);

            $editResp = $this->withSession($session)->get('/sales3/action?edit=' . $order->id);
            $editResp->assertStatus(200);
            $editResp->assertSee("change.select2", false);
            $editResp->assertSee(strtoupper($mango->name));
            $editResp->assertSee('"company_id":' . $mango->id, false);
        }

        public function test_sales_history_pagination_per_page_numbered_links_and_filter_preservation(): void
        {
            $session = ['auth_user' => [
                'id' => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];

            // Create 22 orders so pagination spans multiple pages at both default 15 and 10 per page
            for ($i = 1; $i <= 22; $i++) {
                $order = Order::create([
                    'created_by'      => $this->salesUser->id,
                    'company_id'      => $this->company->id,
                    'transporter_id'  => $this->transporter->id,
                    'total'           => 1000 + $i,
                    'status'          => 'OPEN',
                    'dispatch_status' => 'PENDING',
                    'notes'           => "Paginated sales note {$i}",
                ]);
                OrderItem::create([
                    'order_id'       => $order->id,
                    'product_id'     => $this->product->id,
                    'grade'          => 'GRADE-A',
                    'quantity'       => 10,
                    'dispatched_qty' => 0,
                    'price'          => 100,
                ]);
            }

            // 1. Default Page 1 (15 per page) shows 15 cards, range summary, per-page dropdown, and page 2 link
            $page1 = $this->withSession($session)->get('/sales/history');
            $page1->assertStatus(200);
            $page1->assertSee('sales_history_per_page_select');
            $page1->assertSee('Showing <strong style="color:var(--text-main, #111827);">1</strong> to <strong style="color:var(--text-main, #111827);">15</strong> of <strong style="color:var(--text-main, #111827);">22</strong> orders', false);
            $page1->assertSee('Next &rsaquo;', false);
            $this->assertSame(15, substr_count($page1->getContent(), 'class="card sales-history-card"'));

            // 2. Page 2 shows remaining 7 cards (16 to 22)
            $page2 = $this->withSession($session)->get('/sales/history?page=2');
            $page2->assertStatus(200);
            $page2->assertSee('Showing <strong style="color:var(--text-main, #111827);">16</strong> to <strong style="color:var(--text-main, #111827);">22</strong> of <strong style="color:var(--text-main, #111827);">22</strong> orders', false);
            $page2->assertSee('&lsaquo; Prev', false);
            $this->assertSame(7, substr_count($page2->getContent(), 'class="card sales-history-card"'));

            // 3. Per-page=10 + filter preservation (status=PENDING) shows 10 cards and 3 pages
            $perPage10 = $this->withSession($session)->get('/sales/history?status=PENDING&per_page=10&page=1');
            $perPage10->assertStatus(200);
            $perPage10->assertSee('Showing <strong style="color:var(--text-main, #111827);">1</strong> to <strong style="color:var(--text-main, #111827);">10</strong> of <strong style="color:var(--text-main, #111827);">22</strong> orders', false);
            $perPage10->assertSee('per_page=10', false);
            $perPage10->assertSee('status=PENDING', false);
            $this->assertSame(10, substr_count($perPage10->getContent(), 'class="card sales-history-card"'));

            // 4. Out-of-bounds page clamps safely to last page (page 3 at per_page=10 -> 2 orders)
            $clamped = $this->withSession($session)->get('/sales/history?per_page=10&page=999');
            $clamped->assertStatus(200);
            $clamped->assertSee('Showing <strong style="color:var(--text-main, #111827);">21</strong> to <strong style="color:var(--text-main, #111827);">22</strong> of <strong style="color:var(--text-main, #111827);">22</strong> orders', false);
            $this->assertSame(2, substr_count($clamped->getContent(), 'class="card sales-history-card"'));
        }

        public function test_multi_user_sales_history_supports_sales_person_filter_pdf_and_isolation(): void
        {
            $multiUser = User::create([
                'name' => 'Multi Sales Lead',
                'username' => 'multi_user_sales_lead',
                'email' => 'multilead@example.com',
                'password' => 'password123',
                'role' => 'MULTI_USER',
                'status' => 'ACTIVE',
                'permissions' => ['view_sales_history', 'edit_sales_history', 'view_sales_action', 'edit_sales_action'],
            ]);

            $salesPersonTwo = User::create([
                'name' => 'Aarav Patel',
                'email' => 'aarav.sales@example.com',
                'password' => 'password123',
                'role' => 'SALES',
                'status' => 'ACTIVE',
            ]);

            User::create([
                'name' => 'Cashier Unrelated',
                'email' => 'cashier.unrelated@example.com',
                'password' => 'password123',
                'role' => 'CASHIER',
                'status' => 'ACTIVE',
            ]);

            $orderBySalesOne = Order::create([
                'created_by'      => $this->salesUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 1000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PENDING',
                'notes'           => 'Order created by Sales Manager',
            ]);
            OrderItem::create([
                'order_id'   => $orderBySalesOne->id,
                'product_id' => $this->product->id,
                'grade'      => 'GRADE-A',
                'quantity'   => 10,
                'price'      => 100,
            ]);

            // Create 12 orders by Aarav Patel to verify pagination + filter preservation
            $aaravOrderIds = [];
            for ($i = 1; $i <= 12; $i++) {
                $ord = Order::create([
                    'created_by'      => $salesPersonTwo->id,
                    'company_id'      => $this->company->id,
                    'transporter_id'  => $this->transporter->id,
                    'total'           => 500 + $i,
                    'status'          => 'OPEN',
                    'dispatch_status' => 'PENDING',
                    'notes'           => "Aarav Patel Order {$i}",
                ]);
                OrderItem::create([
                    'order_id'   => $ord->id,
                    'product_id' => $this->product->id,
                    'grade'      => 'GRADE-A',
                    'quantity'   => 5,
                    'price'      => 100,
                ]);
                $aaravOrderIds[] = $ord->id;
            }

            $orderByMulti = Order::create([
                'created_by'      => $multiUser->id,
                'company_id'      => $this->company->id,
                'transporter_id'  => $this->transporter->id,
                'total'           => 2000,
                'status'          => 'OPEN',
                'dispatch_status' => 'PENDING',
                'notes'           => 'Order created by Multi Sales Lead',
            ]);
            OrderItem::create([
                'order_id'   => $orderByMulti->id,
                'product_id' => $this->product->id,
                'grade'      => 'GRADE-A',
                'quantity'   => 20,
                'price'      => 100,
            ]);

            $multiSession = ['auth_user' => [
                'id'         => $multiUser->id,
                'name'       => $multiUser->name,
                'role'       => 'MULTI_USER',
                'login_slug' => 'multi_user',
            ]];

            // 1. Multi-user sees Sales Person dropdown containing all salespersons (excluding Cashier Unrelated)
            $allResp = $this->withSession($multiSession)->get('/multi_user/sales/history');
            $allResp->assertStatus(200);
            $allHtml = $allResp->getContent();
            $this->assertSame(1, preg_match('/<select[^>]*id="sales-history-person-select"[\s\S]*?<\/select>/i', $allHtml, $personSelectMatch));
            $personSelectHtml = $personSelectMatch[0];
            $this->assertStringContainsString('ALL SALES PERSONS', $personSelectHtml);
            $this->assertStringContainsString('AARAV PATEL', $personSelectHtml);
            $this->assertStringContainsString('MULTI SALES LEAD', $personSelectHtml);
            $this->assertStringContainsString('SALES MANAGER', $personSelectHtml);
            $this->assertStringNotContainsString('CASHIER UNRELATED', $personSelectHtml);

            // Alphabetical order inside dropdown: AARAV PATEL < MULTI SALES LEAD < SALES MANAGER
            $posA = strpos($personSelectHtml, 'AARAV PATEL');
            $posM = strpos($personSelectHtml, 'MULTI SALES LEAD');
            $posS = strpos($personSelectHtml, 'SALES MANAGER');
            $this->assertTrue($posA !== false && $posM !== false && $posS !== false && $posA < $posM && $posM < $posS);

            // 2. Filtering by Aarav Patel shows only his 12 orders, preserves filter in PDF + pagination + Reset
            $filtered = $this->withSession($multiSession)->get('/multi_user/sales/history?sales_person=' . $salesPersonTwo->id . '&per_page=10&page=1');
            $filtered->assertStatus(200);
            $filtered->assertSee("#{$aaravOrderIds[11]} —");
            $filtered->assertDontSee("#{$orderBySalesOne->id} —");
            $filtered->assertDontSee("#{$orderByMulti->id} —");
            $filtered->assertSee('🔄 Reset');
            $filtered->assertSee('sales_person=' . $salesPersonTwo->id, false);
            $this->assertSame(10, substr_count($filtered->getContent(), 'class="card sales-history-card"'));

            $filteredPage2 = $this->withSession($multiSession)->get('/multi_user/sales/history?sales_person=' . $salesPersonTwo->id . '&per_page=10&page=2');
            $filteredPage2->assertStatus(200);
            $this->assertSame(2, substr_count($filteredPage2->getContent(), 'class="card sales-history-card"'));

            // 3. Invalid non-numeric sales_person fails closed with 0 orders
            $invalidFilter = $this->withSession($multiSession)->get('/multi_user/sales/history?sales_person=invalid_xyz');
            $invalidFilter->assertStatus(200);
            $this->assertSame(0, substr_count($invalidFilter->getContent(), 'class="card sales-history-card"'));

            // 4. Multi-user PDF export respects sales_person filter
            $pdfResp = $this->withSession($multiSession)->get('/multi_user/history/sales/pdf?range=all&sales_person=' . $salesPersonTwo->id);
            $pdfResp->assertStatus(200);
            $pdfResp->assertHeader('Content-Type', 'application/pdf');

            $invalidPdfResp = $this->withSession($multiSession)->get('/multi_user/history/sales/pdf?range=all&sales_person=invalid_xyz');
            $invalidPdfResp->assertStatus(200);
            $invalidPdfResp->assertHeader('Content-Type', 'application/pdf');

            // 5. Security: standalone SALES user cannot bypass creator isolation via ?sales_person=
            $salesOneSession = ['auth_user' => [
                'id'   => $this->salesUser->id,
                'name' => $this->salesUser->name,
                'role' => 'SALES',
            ]];
            $spoofedHistory = $this->withSession($salesOneSession)->get('/sales/history?sales_person=' . $salesPersonTwo->id);
            $spoofedHistory->assertStatus(200);
            $this->assertSame(1, preg_match('/<select[^>]*id="sales-history-person-select"[\s\S]*?<\/select>/i', $spoofedHistory->getContent(), $salesOnlySelectMatch));
            $this->assertStringNotContainsString('AARAV PATEL', $salesOnlySelectMatch[0]);
            $spoofedHistory->assertDontSee("#{$aaravOrderIds[0]} —");

            $spoofedPdf = $this->withSession($salesOneSession)->get('/sales/history/sales/pdf?range=all&sales_person=' . $salesPersonTwo->id);
            $spoofedPdf->assertStatus(200);
            $spoofedPdf->assertHeader('Content-Type', 'application/pdf');
        }
    }



