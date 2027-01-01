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
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class SalesNoteHighlightTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_notes_render_with_white_background_and_bold_red_font_across_web_and_pdfs(): void
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin-sn@example.com',
            'password' => 'password123',
            'role' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);
        $sales = User::create([
            'name' => 'Sales User',
            'email' => 'sales-sn@example.com',
            'password' => 'password123',
            'role' => 'SALES',
            'status' => 'ACTIVE',
        ]);
        $dispatch = User::create([
            'name' => 'Dispatch User',
            'email' => 'dispatch-sn@example.com',
            'password' => 'password123',
            'role' => 'DISPATCH',
            'status' => 'ACTIVE',
        ]);
        $subAdmin = User::create([
            'name' => 'Sub Admin User',
            'email' => 'subadmin-sn@example.com',
            'password' => 'password123',
            'role' => 'SUB_ADMIN',
            'status' => 'ACTIVE',
            'permissions' => ['view_admin_dispatch_activity'],
        ]);

        $company = Company::create(['name' => 'Red Banner Foods']);
        $transporter = Transporter::create(['name' => 'Swift Freight']);
        $product = Product::create([
            'name' => 'Garlic Powder',
            'type' => 'FINISHED',
            'unit' => 'kg',
            'is_active' => true,
        ]);

        $noteText = 'Urgent 25KG red label packing before 4 PM';
        $todayIst = now()->timezone('Asia/Kolkata')->format('Y-m-d');

        $pendingOrder = Order::create([
            'created_by' => $sales->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 5000,
            'status' => 'OPEN',
            'dispatch_status' => 'PENDING',
            'due_date' => $todayIst,
            'notes' => $noteText,
        ]);
        OrderItem::create([
            'order_id' => $pendingOrder->id,
            'product_id' => $product->id,
            'grade' => 'GOLD',
            'quantity' => 50,
            'dispatched_qty' => 0,
            'price' => 100,
        ]);

        $closedOrder = Order::create([
            'created_by' => $sales->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 3000,
            'status' => 'CLOSED',
            'dispatch_status' => 'DONE',
            'due_date' => $todayIst,
            'notes' => $noteText,
        ]);
        $closedItem = OrderItem::create([
            'order_id' => $closedOrder->id,
            'product_id' => $product->id,
            'grade' => 'GOLD',
            'quantity' => 30,
            'dispatched_qty' => 30,
            'price' => 100,
        ]);
        $log = DispatchLog::create([
            'order_id' => $closedOrder->id,
            'user_id' => $dispatch->id,
            'transporter_id' => $transporter->id,
            'lr_no' => 'LR-RED-99',
            'notes' => 'Dispatched by truck GJ01',
        ]);

        $salesSession = ['auth_user' => ['id' => $sales->id, 'name' => $sales->name, 'role' => 'SALES']];
        $dispatchSession = ['auth_user' => ['id' => $dispatch->id, 'name' => $dispatch->name, 'role' => 'DISPATCH']];
        $adminSession = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];
        $subAdminSession = ['auth_user' => $subAdmin->toArray()];

        $assertWhiteRedBanner = function (string $html) use ($noteText): void {
            $this->assertStringContainsString($noteText, $html);
            $this->assertStringContainsString('sales-note-banner', $html);
            $this->assertStringContainsString('background:#ffffff !important; background-color:#ffffff !important;', $html);
            $this->assertStringContainsString('class="sales-note-banner-label" style="color:#000000 !important;', $html);
            $this->assertStringContainsString('#fecaca', $html);
            $this->assertStringContainsString('#dc2626', $html);
            $this->assertStringContainsString('font-weight:800', str_replace(' ', '', $html));
        };

        // 1. Sales Home (/sales/home)
        $rSalesHome = $this->withSession($salesSession)->get('/sales/home')->assertStatus(200);
        $assertWhiteRedBanner($rSalesHome->getContent());

        // 2. Sales History (/sales/history)
        $rSalesHist = $this->withSession($salesSession)->get('/sales/history')->assertStatus(200);
        $assertWhiteRedBanner($rSalesHist->getContent());

        // 3. Dispatch Home - Pending & Completed tabs
        $rDispPending = $this->withSession($dispatchSession)->get('/dispatch/home?tab=pending')->assertStatus(200);
        $assertWhiteRedBanner($rDispPending->getContent());

        $rDispCompleted = $this->withSession($dispatchSession)->get('/dispatch/home?tab=completed')->assertStatus(200);
        $assertWhiteRedBanner($rDispCompleted->getContent());

        // 4. Dispatch History (/dispatch/history)
        $rDispHist = $this->withSession($dispatchSession)->get('/dispatch/history')->assertStatus(200);
        $assertWhiteRedBanner($rDispHist->getContent());

        // 5. Dispatch Report (/dispatch/report)
        $rDispReport = $this->withSession($dispatchSession)->get('/dispatch/report')->assertStatus(200);
        $assertWhiteRedBanner($rDispReport->getContent());

        // 6. Dispatch Action (/dispatch/action) loads order preview via app.renderSalesNoteHtml
        $rDispAction = $this->withSession($dispatchSession)->get('/dispatch/action')->assertStatus(200);
        $dispActionHtml = $rDispAction->getContent();
        $this->assertStringContainsString('action-order-search', $dispActionHtml);
        $this->assertStringNotContainsString('action-order-search-results', $dispActionHtml);

        // 7. Admin & Sub-Admin Dispatch Activity
        foreach ([$this->withSession($adminSession)->get('/admin/dispatch-activity?status=ALL'), $this->withSession($subAdminSession)->get('/sub_admin/dispatch-activity?status=ALL')] as $rAct) {
            $rAct->assertStatus(200);
            $assertWhiteRedBanner($rAct->getContent());
        }

        // 8. JS shared helper & CSS utility check
        $appJs = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString('renderSalesNoteHtml(', $appJs);
        $this->assertStringContainsString('background:#ffffff !important; background-color:#ffffff !important;', $appJs);
        $this->assertStringContainsString('color:#000000 !important;', $appJs);
        $this->assertStringContainsString('#fecaca', $appJs);
        $this->assertStringContainsString('#dc2626', $appJs);
        $this->assertStringContainsString('this.renderSalesNoteHtml(orderData.notes', $appJs);
        $this->assertStringContainsString('this.renderSalesNoteHtml(o.notes', $appJs);

        $styleCss = file_get_contents(public_path('css/style.css'));
        $this->assertStringContainsString('.sales-note-banner', $styleCss);
        $this->assertStringContainsString("body.admin-mode .sales-note-banner {\n  background: #ffffff !important;", str_replace("\r\n", "\n", $styleCss));
        $this->assertStringContainsString('.sales-note-banner .sales-note-banner-label', $styleCss);
        $this->assertStringContainsString('color: #000000 !important;', $styleCss);

        // 9. Sales Order PDF (pdf.sales-order)
        $salesOrderData = [
            'order' => $closedOrder,
            'company' => $company,
            'transporter' => $transporter,
            'transporterName' => $transporter->name,
            'driverContact' => 'N/A',
            'vehicleNumber' => 'N/A',
            'items' => collect([$closedItem]),
            'dispatchHistory' => collect(),
            'orderNo' => 'ORD-0002',
            'orderDate' => '23 Dec 2026',
            'dueDate' => '23 Dec 2026',
            'dispatchDate' => '23 Dec 2026',
            'generatedOn' => '23 Dec 2026, 06:00 PM',
            'generatedBy' => 'Admin User',
            'orderBy' => 'Sales User',
            'status' => 'CLOSED',
            'statusTitle' => 'FULLY DISPATCHED',
            'remarks' => $noteText,
            'totalOrderedQty' => 30,
            'totalDispatchedQty' => 30,
            'totalPendingQty' => 0,
            'totalAmount' => 3000,
            'totalItems' => 1,
        ];
        $salesOrderHtml = view('pdf.sales-order', $salesOrderData)->render();
        $this->assertStringContainsString($noteText, $salesOrderHtml);
        $this->assertStringContainsString('color: #000000', $salesOrderHtml);
        $this->assertStringContainsString('background: #ffffff', $salesOrderHtml);
        $this->assertStringContainsString('color: #dc2626; font-weight: bold', $salesOrderHtml);
        $this->assertStringNotContainsString('💬', $salesOrderHtml);
        $this->withSession($salesSession)->get("/sales/order/pdf/{$closedOrder->id}")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');

        // 10. Dispatch Note PDF (pdf.dispatch-note) retains red Sales Note even when Dispatch Note exists
        $capturedDispatchNoteVars = [];
        View::composer('pdf.dispatch-note', function ($view) use (&$capturedDispatchNoteVars) {
            if (empty($capturedDispatchNoteVars)) {
                $capturedDispatchNoteVars = $view->getData();
            }
        });
        $this->withSession($dispatchSession)->get("/dispatch/pdf/{$log->id}")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($noteText, $capturedDispatchNoteVars['salesRemarks'] ?? null);
        $this->assertSame('Dispatched by truck GJ01', $capturedDispatchNoteVars['dispatchRemarks'] ?? null);

        $dispatchNoteHtml = view('pdf.dispatch-note', $capturedDispatchNoteVars)->render();
        $this->assertStringContainsString($noteText, $dispatchNoteHtml);
        $this->assertStringContainsString('Dispatched by truck GJ01', $dispatchNoteHtml);
        $this->assertStringContainsString('background: #ffffff', $dispatchNoteHtml);
        $this->assertStringNotContainsString('background: #fef2f2', $dispatchNoteHtml);
        $this->assertStringNotContainsString('background: #fee2e2', $dispatchNoteHtml);
        $this->assertStringContainsString('color: #000000', $dispatchNoteHtml);
        $this->assertStringContainsString('color: #dc2626', $dispatchNoteHtml);
        $this->assertStringContainsString('font-weight: bold', $dispatchNoteHtml);
        // Ordered Qty is black; Current Disp. Qty. is green (both item rows and TOTAL row)
        $this->assertStringContainsString('<td class="text-right" style="color: #000000; font-weight: bold;">30 KG</td>', $dispatchNoteHtml);
        $this->assertStringContainsString('<td class="text-right text-green"><strong>30 KG</strong></td>', $dispatchNoteHtml);
        $this->assertStringContainsString('<td class="text-right" style="text-align: right; color: #000000; font-weight: bold;">30&nbsp;KG</td>', $dispatchNoteHtml);
        $this->assertStringContainsString('<td class="text-right text-green" style="text-align: right;"><strong>30&nbsp;KG</strong></td>', $dispatchNoteHtml);

        // 11. Admin Dispatch Activity PDF (admin.dispatch_activity_pdf)
        $actPdfHtml = view('admin.dispatch_activity_pdf', [
            'orders' => Order::with(['company', 'transporter', 'creator', 'items.product', 'dispatchLogs'])->where('id', $closedOrder->id)->get(),
        ])->render();
        $this->assertStringContainsString($noteText, $actPdfHtml);
        $this->assertStringContainsString('background-color:#ffffff', $actPdfHtml);
        $this->assertStringNotContainsString('background-color:#fef2f2', $actPdfHtml);
        $this->assertStringContainsString('color:#000000', $actPdfHtml);
        $this->assertStringContainsString('color:#dc2626', $actPdfHtml);
        $this->assertStringContainsString('font-weight:bold', $actPdfHtml);

        $this->withSession($adminSession)->get('/admin/dispatch-activity/pdf')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
