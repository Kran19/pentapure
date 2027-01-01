<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DispatchLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\Transporter;
use App\Models\User;
use App\Models\VaultCategory;
use App\Models\VaultDocument;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DateFormatStandardizationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role, array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => "DateTest {$role}",
            'username' => strtolower($role) . '_' . uniqid(),
            'email' => strtolower($role) . '_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'ACTIVE',
            'permissions' => [],
        ], $overrides));
    }

    public function test_sales_dispatch_cashier_and_admin_pages_display_day_month_name_year(): void
    {
        $admin = $this->createUser('ADMIN');
        $sales = $this->createUser('SALES');
        $dispatch = $this->createUser('DISPATCH');
        $cashier = $this->createUser('CASHIER');

        $company = Company::create(['name' => 'DateFormat Corp']);
        $transporter = Transporter::create(['name' => 'DateFormat Logistics']);
        $product = Product::create([
            'name' => 'Garlic Powder',
            'type' => 'FINISHED',
            'unit' => 'kg',
            'is_active' => true,
        ]);

        $orderDateIst = Carbon::create(2025, 11, 30, 14, 15, 0, 'Asia/Kolkata');

        $order = Order::create([
            'created_by' => $sales->id,
            'company_id' => $company->id,
            'transporter_id' => $transporter->id,
            'total' => 5000,
            'status' => 'CLOSED',
            'dispatch_status' => 'DONE',
            'due_date' => '2025-12-05',
            'notes' => 'Check date formatting',
        ]);
        $order->created_at = $orderDateIst->copy()->utc();
        $order->updated_at = $orderDateIst->copy()->utc();
        $order->save();

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'grade' => 'A',
            'quantity' => 50,
            'dispatched_qty' => 50,
            'price' => 100,
        ]);

        $log = DispatchLog::create([
            'order_id' => $order->id,
            'user_id' => $dispatch->id,
            'transporter_id' => $transporter->id,
            'lr_no' => 'LR-DATE-30',
        ]);
        $log->created_at = $orderDateIst->copy()->utc();
        $log->updated_at = $orderDateIst->copy()->utc();
        $log->save();

        Transaction::create([
            'user_id' => $cashier->id,
            'type' => 'IN',
            'amount' => 1250.00,
            'category' => 'sales',
            'note' => 'Date format test receipt',
            'date' => '2025-11-30 14:15:00',
        ]);

        // 1. Sales History displays 30 Nov 2025 (order/dispatch) & 05 Dec 2025 (due date)
        $salesHtml = $this->withSession(['auth_user' => $sales->toArray()])
            ->get('/sales/history')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('30 Nov 2025', $salesHtml);
        $this->assertStringContainsString('05 Dec 2025', $salesHtml);
        $this->assertStringNotContainsString('30-11-2025', $salesHtml);

        // 2. Dispatch History displays 30 Nov 2025
        $dispatchHtml = $this->withSession(['auth_user' => $dispatch->toArray()])
            ->get('/dispatch/history')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('30 Nov 2025', $dispatchHtml);
        $this->assertStringNotContainsString('30-11-2025', $dispatchHtml);

        // 3. Admin Dispatch Activity displays 30 Nov 2025 and 05 Dec 2025
        $adminDispHtml = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/dispatch-activity?status=ALL&range=all')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('30 Nov 2025', $adminDispHtml);
        $this->assertStringContainsString('05 Dec 2025', $adminDispHtml);
        $this->assertStringNotContainsString('30-11-2025', $adminDispHtml);

        // 4. Admin Cashier Overview & Cashier Ledger display 30 Nov 2025 (not 30/11/2025 or 30-11-2025)
        $overviewHtml = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/cashier-overview?range=custom&start=2025-11-30&end=2025-11-30')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('30 Nov 2025', $overviewHtml);
        $this->assertStringNotContainsString('30/11/2025', $overviewHtml);

        $ledgerHtml = $this->withSession(['auth_user' => $cashier->toArray()])
            ->get('/cashier/ledger?range=custom&start=2025-11-30&end=2025-11-30')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('30 Nov 2025', $ledgerHtml);
        $this->assertStringNotContainsString('30-11-2025', $ledgerHtml);
    }

    public function test_pdf_views_render_day_month_name_year_format(): void
    {
        $cashierPdfHtml = view('pdf.cashier-statement', [
            'rows' => [[
                'id' => 1,
                'date' => '2025-11-30 14:15:00',
                'category' => 'SALES',
                'note' => 'Sample receipt',
                'description' => '',
                'reference' => '',
                'site' => 'PENTAPURE',
                'cashier_name' => 'CASHIER ONE',
                'type' => 'IN',
                'amount' => 500.0,
                'opening_bal' => 0.0,
                'closing_bal' => 500.0,
                'bills' => [],
            ]],
            'reportId' => 101,
            'generatedOn' => '30 Nov 2025, 02:15:00 PM',
            'from' => Carbon::parse('2025-11-30'),
            'to' => Carbon::parse('2025-11-30'),
            'fromDate' => '2025-11-30',
            'toDate' => '2025-11-30',
            'site' => 'PENTAPURE',
            'cashierName' => 'CASHIER ONE',
            'openingBalance' => 0.0,
            'closingBalance' => 500.0,
            'sumIn' => 500.0,
            'sumOut' => 0.0,
            'includeBills' => false,
            'showBalance' => true,
            'billPages' => [],
            'user' => (object) ['name' => 'Cashier One'],
        ])->render();

        $this->assertStringContainsString('30 Nov 2025', $cashierPdfHtml);
        $this->assertStringNotContainsString('30-11-2025', $cashierPdfHtml);

        $stockPdfHtml = view('pdf.live-stock', [
            'date' => '2025-11-30',
            'items' => [],
            'stages' => ['RAW'],
            'totalValuation' => 0,
            'generatedOn' => '30 Nov 2025, 02:15 PM',
        ])->render();

        $this->assertStringContainsString('PPF LIVE STOCK AS ON DATE 30 Nov 2025', $stockPdfHtml);
        $this->assertStringNotContainsString('30-11-2025', $stockPdfHtml);
    }

    public function test_vault_hub_json_and_renewal_logs_format_dates_as_day_month_name_year(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Vault User']);
        $session = ['auth_user' => $vaultUser->toArray()];
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();

        $pdf = UploadedFile::fake()->createWithContent('policy.pdf', "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n");

        $uploadRes = $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'Factory Policy',
            'purchase_from' => 'New India Assurance',
            'transaction_date' => '2025-11-30',
            'issue_date' => '2025-11-30',
            'expiry_date' => '2026-11-30',
            'payment_mode' => 'Bank',
            'remarks' => 'Annual policy',
            'document_file' => $pdf,
        ])->assertStatus(201);

        $docId = VaultDocument::latest('id')->value('id');
        $this->assertNotNull($docId);

        $jsonRes = $this->withSession($session)
            ->getJson("/vault_hub/document/{$docId}")
            ->assertStatus(200);

        $this->assertSame('30 Nov 2025', $jsonRes->json('document.transaction_date'));
        $this->assertSame('30 Nov 2025', $jsonRes->json('document.issue_date'));
        $this->assertSame('30 Nov 2026', $jsonRes->json('document.expiry_date'));
        $this->assertMatchesRegularExpression('/^\d{2} [A-Z][a-z]{2} \d{4}, \d{2}:\d{2} (AM|PM)$/', $jsonRes->json('document.versions.0.created_at'));

        $renewPdf = UploadedFile::fake()->createWithContent('policy-v2.pdf', "%PDF-1.4\n%v2\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n");
        $renewRes = $this->withSession($session)->postJson("/vault_hub/document/{$docId}/renew", [
            'document_name' => 'Factory Policy',
            'purchase_from' => 'New India Assurance',
            'transaction_date' => '2026-11-29',
            'issue_date' => '2026-11-29',
            'expiry_date' => '2027-11-29',
            'payment_mode' => 'Bank',
            'document_file' => $renewPdf,
        ])->assertStatus(200);

        $this->assertStringContainsString('29 Nov 2027', (string) $renewRes->json('message'));
    }

    public function test_javascript_and_php_codebase_have_no_legacy_numeric_display_date_formats(): void
    {
        $appJs = file_get_contents(public_path('js/app.js'));
        $this->assertSame(0, preg_match('/new Date\([^\)]*\)\.toLocaleString\s*\(/', $appJs));
        $this->assertStringContainsString('this.formatDateIST(', $appJs);

        $ledgerBlade = file_get_contents(resource_path('views/cashier/ledger.blade.php'));
        $this->assertStringContainsString("['Jan', 'Feb', 'Mar'", $ledgerBlade);
        $this->assertStringContainsString('const dateFormatted = formatDate(t.date);', $ledgerBlade);

        $smActionBlade = file_get_contents(resource_path('views/stock_manager/action.blade.php'));
        $this->assertStringContainsString("['Jan', 'Feb', 'Mar'", $smActionBlade);

        $allowedFilenameLines = [
            str_replace('\\', '/', app_path('Http/Controllers/AttendanceController.php')) => [
                "Carbon::parse(\$date)->format('d-m-Y')",
            ],
            str_replace('\\', '/', app_path('Http/Controllers/HistoryPdfController.php')) => [
                '$formattedFromDate = $from ? $from->format(\'d-m-Y\') : now()->format(\'d-m-Y\');',
                '$formattedToDate   = $to   ? $to->format(\'d-m-Y\')   : now()->format(\'d-m-Y\');',
                '$createdDateStr = $orderCreatedAt->format(\'d-m-Y\');',
                '$dispatchDateStr = $logCreatedAt->format(\'d-m-Y\');',
            ],
        ];

        $scanDirs = [app_path(), resource_path('views')];
        foreach ($scanDirs as $dir) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', $file->getPathname());
                $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES);
                foreach ($lines as $idx => $line) {
                    if (!preg_match('/(->format\(|date\()[^\n]*(d-m-Y|d\/m\/Y|d-M-Y)/', $line)) {
                        continue;
                    }
                    $allowedSnippets = $allowedFilenameLines[$path] ?? [];
                    $isAllowed = false;
                    foreach ($allowedSnippets as $snippet) {
                        if (str_contains($line, $snippet)) {
                            $isAllowed = true;
                            break;
                        }
                    }
                    $this->assertTrue(
                        $isAllowed,
                        "Unexpected numeric date format in {$path}:" . ($idx + 1) . " -> " . trim($line)
                    );
                }
            }
        }
    }
}
