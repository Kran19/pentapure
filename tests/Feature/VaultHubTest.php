<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VaultActivityLog;
use App\Models\VaultCategory;
use App\Models\VaultDocument;
use App\Models\VaultDocumentFile;
use App\Models\VaultDocumentVersion;
use App\Models\VaultNotification;
use App\Services\VaultNotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VaultHubTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role, array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => "Test {$role}",
            'username' => strtolower($role) . '_' . uniqid(),
            'email' => strtolower($role) . '_' . uniqid() . '@example.com',
            'phone' => '+91 9898001234',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'ACTIVE',
            'permissions' => [],
        ], $overrides));
    }

    private function fakeValidPdf(string $filename = 'certificate.pdf', string $salt = 'v1'): UploadedFile
    {
        $pdfBytes = "%PDF-1.4\n% {$salt}\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($filename, $pdfBytes);
    }

    private function fakeValidJpg(string $filename = 'policy.jpg', string $salt = 'v1'): UploadedFile
    {
        $jpgBytes = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00" . $salt . "\xFF\xD9";

        return UploadedFile::fake()->createWithContent($filename, $jpgBytes);
    }

    private function fakeValidPng(string $filename = 'receipt.png', string $salt = 'v1'): UploadedFile
    {
        $pngBytes = "\x89PNG\r\n\x1A\n\x00\x00\x00\rIHDR" . $salt . "IEND\xAE\x42\x60\x82";

        return UploadedFile::fake()->createWithContent($filename, $pngBytes);
    }

    private function fakeValidWebp(string $filename = 'extra.webp', string $salt = 'v1'): UploadedFile
    {
        $webpBytes = "RIFF\x18\x00\x00\x00WEBPVP8 " . $salt;

        return UploadedFile::fake()->createWithContent($filename, $webpBytes);
    }

    public function test_login_access_dashboard_and_all_six_sidebar_pages_render_cleanly(): void
    {
        // 1. Default migration-provisioned VAULT_HUB account logs into /vault_hub/home
        $this->post('/login', [
            'username' => 'vaulthub',
            'password' => (string) env('VAULT_DEFAULT_PASSWORD', 'vault@123'),
        ])->assertRedirect('/vault_hub/home');
        $this->post('/logout')->assertRedirect('/login');

        // 2. Admin creates an additional VAULT_HUB user (automatically allocated /vault_hub2)
        $admin = $this->createUser('ADMIN', ['username' => 'admin_vault_creator']);

        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'name' => 'Compliance Officer',
                'username' => 'vault_officer',
                'phone' => '+91 9825011122',
                'role' => 'VAULT_HUB',
                'password' => 'vaultpass123',
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        // Login with credentials logs USER_LOGIN activity and redirects to /vault_hub2/home
        $this->post('/login', [
            'username' => 'vault_officer',
            'password' => 'vaultpass123',
        ])->assertRedirect('/vault_hub2/home');

        $this->assertTrue(
            VaultActivityLog::where('activity_type', VaultActivityLog::TYPE_USER_LOGIN)
                ->where('user_name', 'Compliance Officer')
                ->exists()
        );

        // Verify ALL FOUR main document vault sidebar pages return HTTP 200, show Upload button, and exclude Monitoring
        $fourPages = [
            '/vault_hub2/home',
            '/vault_hub2/certificates',
            '/vault_hub2/insurance',
            '/vault_hub2/other-documents',
        ];

        foreach ($fourPages as $uri) {
            $res = $this->get($uri);
            $res->assertStatus(200);
            $html = $res->getContent();

            // Exactly 4 sidebar nav links (Overview + 3 Document Vaults; Monitoring removed from Vault Hub)
            $this->assertSame(4, substr_count($html, 'class="cv-nav-link'), "Expected exactly 4 sidebar links on {$uri}");
            $this->assertStringContainsString('cvOpenUploadModal', $html);
            $this->assertStringContainsString('Certificates &amp; Licenses', $html);
            $this->assertStringContainsString('Insurance', $html);
            $this->assertStringContainsString('Other Documents', $html);
            $this->assertStringNotContainsString('<div class="cv-nav-group-label">Monitoring</div>', $html);
            $this->assertStringNotContainsString('/vault_hub2/notifications', $html);
            $this->assertStringNotContainsString('/vault_hub2/activity-log', $html);
            $this->assertStringNotContainsString('All Alerts', $html);
        }

        // Direct requests to /vault_hub*/notifications and /activity-log are blocked (403) for VAULT_HUB users
        $this->get('/vault_hub2/notifications')->assertStatus(403);
        $this->get('/vault_hub2/activity-log')->assertStatus(403);

        // Logout logs USER_LOGOUT
        $this->post('/logout')->assertRedirect('/login');
        $this->assertTrue(
            VaultActivityLog::where('activity_type', VaultActivityLog::TYPE_USER_LOGOUT)
                ->where('user_name', 'Compliance Officer')
                ->exists()
        );
    }

    public function test_upload_certificate_insurance_other_view_download_update_version_and_renew_policy(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Vault Lead']);
        $session = ['auth_user' => $vaultUser->toArray()];

        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $otherCat = VaultCategory::where('slug', VaultDocument::VAULT_OTHER)->firstOrFail();

        $today = Carbon::now('Asia/Kolkata');

        // 1. Upload permanent certificate (No Expiry)
        $certPdf = $this->fakeValidPdf('gst-certificate.pdf', 'cert-v1');
        $certRes = $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $certCat->id,
            'document_name' => 'GST Registration Certificate',
            'purchase_from' => 'GST Department',
            'issue_date' => $today->copy()->subYear()->toDateString(),
            'is_lifetime' => '1',
            'payment_mode' => 'N/A (No Payment)',
            'remarks' => 'Primary company GSTIN',
            'document_file' => $certPdf,
        ]);
        $certRes->assertStatus(201)->assertJson(['success' => true]);

        $certDoc = VaultDocument::where('title', 'GST Registration Certificate')->firstOrFail();
        $this->assertTrue($certDoc->is_lifetime);
        $this->assertSame('PERMANENT', $certDoc->computed_status);
        $this->assertNotEmpty($certDoc->file_checksum);
        $this->assertSame(64, strlen($certDoc->file_checksum));
        $this->assertSame(1, $certDoc->current_version);
        $this->assertSame(1, $certDoc->versions()->count());

        // 2. Upload expiring Insurance Policy (5 days remaining -> Expiring Soon)
        $insPdfV1 = $this->fakeValidPdf('fire-policy-2026.pdf', 'ins-v1');
        $insRes = $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'Factory Fire Insurance Policy',
            'purchase_from' => 'HDFC Ergo',
            'issue_date' => $today->copy()->subMonths(11)->toDateString(),
            'expiry_date' => $today->copy()->addDays(5)->toDateString(),
            'payment_mode' => 'Bank',
            'remarks' => 'Main factory block coverage',
            'document_file' => $insPdfV1,
        ]);
        $insRes->assertStatus(201)->assertJson(['success' => true]);

        $insDoc = VaultDocument::where('title', 'Factory Fire Insurance Policy')->firstOrFail();
        $this->assertSame('EXPIRING_SOON', $insDoc->computed_status);
        $insV1Path = $insDoc->file_path;
        $insV1Record = VaultDocumentVersion::where('vault_document_id', $insDoc->id)->where('version_number', 1)->firstOrFail();

        // 3. Upload Other Document (JPG, active > 15 days)
        $otherJpg = $this->fakeValidJpg('office-lease.jpg', 'other-v1');
        $otherRes = $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $otherCat->id,
            'document_name' => 'Office Rent Agreement',
            'purchase_from' => 'Shreeji Estates',
            'issue_date' => $today->copy()->subMonth()->toDateString(),
            'expiry_date' => $today->copy()->addDays(180)->toDateString(),
            'payment_mode' => 'G Pay',
            'remarks' => '11-month agreement',
            'document_file' => $otherJpg,
        ]);
        $otherRes->assertStatus(201)->assertJson(['success' => true]);
        $otherDoc = VaultDocument::where('title', 'Office Rent Agreement')->firstOrFail();
        $this->assertSame('ACTIVE', $otherDoc->computed_status);

        // 4. Preview & Download current document + verify Activity Log entries
        $this->withSession($session)
            ->get("/vault_hub/document/{$certDoc->id}/file?preview=1")
            ->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->withSession($session)
            ->get("/vault_hub/document/{$certDoc->id}/file?download=1")
            ->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertTrue(VaultActivityLog::where('activity_type', VaultActivityLog::TYPE_DOCUMENT_PREVIEWED)->exists());
        $this->assertTrue(VaultActivityLog::where('activity_type', VaultActivityLog::TYPE_DOCUMENT_DOWNLOADED)->exists());

        // 5. Update Document Version on Other Document -> v2 created, v1 preserved
        $otherPdfV2 = $this->fakeValidPdf('office-lease-amended.pdf', 'other-v2');
        $oldOtherPath = $otherDoc->file_path;

        $this->withSession($session)->postJson("/vault_hub/document/{$otherDoc->id}/version", [
            'document_name' => 'Office Rent Agreement (Amended)',
            'purchase_from' => 'Shreeji Estates',
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(330)->toDateString(),
            'payment_mode' => 'Bank',
            'remarks' => 'Updated addendum clause',
            'document_file' => $otherPdfV2,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $otherDoc->refresh();
        $this->assertSame(2, $otherDoc->current_version);
        $this->assertSame(2, $otherDoc->versions()->count());
        Storage::disk('local')->assertExists($oldOtherPath);
        Storage::disk('local')->assertExists($otherDoc->file_path);

        // Verify previous version v1 is still downloadable via /version/{id}/file
        $otherV1 = VaultDocumentVersion::where('vault_document_id', $otherDoc->id)->where('version_number', 1)->firstOrFail();
        $this->assertFalse($otherV1->is_current);
        $this->withSession($session)
            ->get("/vault_hub/version/{$otherV1->id}/file?download=1")
            ->assertStatus(200);

        // 6. Renew Insurance Policy -> creates v2, preserves v1 policy file forever, resolves old expiry notifications
        $insPdfV2 = $this->fakeValidPdf('fire-policy-2027.pdf', 'ins-v2');
        $this->withSession($session)->postJson("/vault_hub/document/{$insDoc->id}/renew", [
            'document_name' => 'Factory Fire Insurance Policy',
            'purchase_from' => 'HDFC Ergo',
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(365)->toDateString(),
            'payment_mode' => 'Bank',
            'remarks' => 'Renewed for 2027-2028',
            'document_file' => $insPdfV2,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $insDoc->refresh();
        $this->assertSame(2, $insDoc->current_version);
        $this->assertSame('ACTIVE', $insDoc->computed_status);
        $this->assertSame(2, $insDoc->versions()->count());
        Storage::disk('local')->assertExists($insV1Path);
        Storage::disk('local')->assertExists($insDoc->file_path);

        // Previous policy version v1 remains viewable & downloadable
        $this->withSession($session)
            ->get("/vault_hub/version/{$insV1Record->id}/file?download=1")
            ->assertStatus(200);

        // Old expiry notifications for insurance policy were resolved after renewal
        $this->assertSame(
            0,
            VaultNotification::where('vault_document_id', $insDoc->id)
                ->whereIn('type', [VaultNotification::TYPE_EXPIRING_SOON, VaultNotification::TYPE_EXPIRED])
                ->where('is_resolved', false)
                ->count()
        );

        // Activity log recorded uploads, version creation, and renewal
        $this->assertTrue(VaultActivityLog::where('activity_type', VaultActivityLog::TYPE_DOCUMENT_UPLOADED)->exists());
        $this->assertTrue(VaultActivityLog::where('activity_type', VaultActivityLog::TYPE_VERSION_CREATED)->exists());
        $this->assertTrue(VaultActivityLog::where('activity_type', VaultActivityLog::TYPE_POLICY_RENEWED)->exists());
    }

    public function test_notification_milestones_duplicate_prevention_permanent_exclusion_and_mark_read(): void
    {
        $vaultUser = $this->createUser('VAULT_HUB');
        $session = ['auth_user' => $vaultUser->toArray()];
        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $today = Carbon::now('Asia/Kolkata');

        $expiredDoc = VaultDocument::create([
            'vault_category_id' => $certCat->id,
            'title' => 'Expired Trade License',
            'purchase_from' => 'Municipal Corp',
            'issue_date' => $today->copy()->subYear()->toDateString(),
            'expiry_date' => $today->copy()->subDays(3)->toDateString(),
            'is_lifetime' => false,
            'current_version' => 1,
            'status' => VaultDocument::STATUS_ACTIVE,
        ]);

        $soonDoc = VaultDocument::create([
            'vault_category_id' => $certCat->id,
            'title' => 'Factory Boiler Certificate',
            'purchase_from' => 'Boiler Inspectorate',
            'issue_date' => $today->copy()->subMonths(11)->toDateString(),
            'expiry_date' => $today->copy()->addDays(7)->toDateString(),
            'is_lifetime' => false,
            'current_version' => 1,
            'status' => VaultDocument::STATUS_ACTIVE,
        ]);

        $permDoc = VaultDocument::create([
            'vault_category_id' => $certCat->id,
            'title' => 'Company PAN Card',
            'purchase_from' => 'Income Tax Dept',
            'issue_date' => $today->copy()->subYears(3)->toDateString(),
            'expiry_date' => null,
            'is_lifetime' => true,
            'current_version' => 1,
            'status' => VaultDocument::STATUS_ACTIVE,
        ]);

        $notifService = app(VaultNotificationService::class);
        $firstRun = $notifService->syncExpiryMilestones();
        $secondRun = $notifService->syncExpiryMilestones();

        $this->assertSame(2, $firstRun['created']);
        $this->assertSame(0, $secondRun['created'], 'Duplicate milestone notifications must not be created');

        // Permanent document NEVER gets expiry notifications
        $this->assertSame(0, VaultNotification::where('vault_document_id', $permDoc->id)->count());
        $this->assertSame('PERMANENT', $permDoc->computed_status);
        $this->assertSame('EXPIRED', $expiredDoc->computed_status);
        $this->assertSame('EXPIRING_SOON', $soonDoc->computed_status);

        // VAULT_HUB cannot access or mark notifications read; ADMIN handles monitoring in Admin Vault Management
        $admin = $this->createUser('ADMIN', ['username' => 'admin_notif_marker']);
        $notif = VaultNotification::where('vault_document_id', $expiredDoc->id)->firstOrFail();

        $this->withSession($session)
            ->postJson("/vault_hub/notifications/{$notif->id}/read")
            ->assertStatus(403);
        $this->withSession($session)
            ->postJson('/vault_hub/notifications/read-all')
            ->assertStatus(403);

        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson("/admin/vault-hub/notifications/{$notif->id}/read")
            ->assertStatus(200)
            ->assertJson(['success' => true, 'unread_count' => 1]);

        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/vault-hub/notifications/read-all')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'unread_count' => 0]);

        // Search & filter on Dashboard & Vault pages
        $this->withSession($session)
            ->get('/vault_hub/home?search=Boiler')
            ->assertStatus(200)
            ->assertSee('Factory Boiler Certificate')
            ->assertDontSee('Expired Trade License');

        $this->withSession($session)
            ->get('/vault_hub/certificates?status=permanent')
            ->assertStatus(200)
            ->assertSee('Company PAN Card')
            ->assertDontSee('Expired Trade License');
    }

    public function test_upload_validation_blocks_spoofed_files_and_bad_dates_and_enforces_rbac(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB');
        $salesUser = $this->createUser('SALES');
        $viewerSub = $this->createUser('SUB_ADMIN', [
            'permissions' => ['view_vault_hub_home', 'view_vault_hub_certificates'],
        ]);
        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $today = Carbon::now('Asia/Kolkata');

        // Reject spoofed PHP renamed to .pdf
        $spoof = UploadedFile::fake()->createWithContent('bad.pdf', '<?php system("id"); ?>');
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson('/vault_hub/upload', [
                'vault_category_id' => $certCat->id,
                'document_name' => 'Bad File',
                'issue_date' => $today->toDateString(),
                'expiry_date' => $today->copy()->addDays(30)->toDateString(),
                'document_file' => $spoof,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('document_file');

        // Reject expiry date earlier than issue date
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson('/vault_hub/upload', [
                'vault_category_id' => $certCat->id,
                'document_name' => 'Invalid Dates',
                'issue_date' => $today->toDateString(),
                'expiry_date' => $today->copy()->subDays(2)->toDateString(),
                'document_file' => $this->fakeValidPdf(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('expiry_date');

        // Reject unauthorized SALES role across Vault Hub pages
        $this->withSession(['auth_user' => $salesUser->toArray()])
            ->get('/vault_hub/home')
            ->assertStatus(403);
        $this->withSession(['auth_user' => $salesUser->toArray()])
            ->get('/vault_hub/activity-log')
            ->assertStatus(403);

        // View-Only SUB_ADMIN can read Certificates (200) but cannot upload (403)
        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->get('/sub_admin/vault-hub/certificates')
            ->assertStatus(200);
        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->postJson('/sub_admin/vault-hub/upload', [
                'vault_category_id' => $certCat->id,
                'document_name' => 'Blocked Upload',
                'issue_date' => $today->toDateString(),
                'is_lifetime' => '1',
                'document_file' => $this->fakeValidPdf(),
            ])
            ->assertStatus(403);

        // External SSO endpoint stays removed
        $this->postJson('/api/vault-auth/verify', ['login_id' => 'admin', 'password' => 'x'])
            ->assertStatus(404);
    }

    public function test_stop_and_resume_policy_and_documents_across_all_three_vaults(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB');
        $viewerSub = $this->createUser('SUB_ADMIN', [
            'permissions' => ['view_vault_hub_home', 'view_vault_hub_insurance', 'view_vault_hub_certificates', 'view_vault_hub_other_documents'],
        ]);

        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $otherCat = VaultCategory::where('slug', VaultDocument::VAULT_OTHER)->firstOrFail();
        $today = Carbon::now('Asia/Kolkata');

        // Upload 1 expiring/overdue document in each of the 3 vaults
        $uploads = [
            [$certCat->id, 'Old Trade License', $today->copy()->subDays(4)->toDateString()],
            [$insCat->id, 'Truck Commercial Insurance', $today->copy()->addDays(6)->toDateString()],
            [$otherCat->id, 'Old Warehouse Lease', $today->copy()->addDays(9)->toDateString()],
        ];

        $docIds = [];
        foreach ($uploads as [$catId, $name, $expDate]) {
            $res = $this->withSession(['auth_user' => $vaultUser->toArray()])
                ->postJson('/vault_hub/upload', [
                    'vault_category_id' => $catId,
                    'document_name' => $name,
                    'purchase_from' => 'Test Vendor',
                    'issue_date' => $today->copy()->subYear()->toDateString(),
                    'expiry_date' => $expDate,
                    'payment_mode' => 'Bank',
                    'document_file' => $this->fakeValidPdf(strtolower(str_replace(' ', '_', $name)) . '.pdf'),
                ]);
            $res->assertStatus(201)->assertJson(['success' => true]);
            $docIds[] = (int) $res->json('document.id');
        }

        [$certId, $insId, $otherId] = $docIds;
        $this->assertEquals(3, VaultDocument::needsAttention()->count());

        // View-Only SUB_ADMIN is blocked from stopping or resuming (403)
        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->postJson("/sub_admin/vault-hub/document/{$insId}/stop", ['reason' => 'Unauthorized attempt'])
            ->assertStatus(403);
        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->postJson("/sub_admin/vault-hub/document/{$insId}/resume")
            ->assertStatus(403);

        // Stop all 3 documents (Certificates, Insurance, Other)
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson("/vault_hub/document/{$insId}/stop", ['reason' => 'Truck sold in Dec 2026'])
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson("/vault_hub/document/{$certId}/stop", ['reason' => 'Branch closed'])
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson("/vault_hub/document/{$otherId}/stop", ['reason' => 'Lease ended'])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        // Verify backend status, exclusion from urgent reminders/expired/expiring counts, and preserved files/versions
        $insDoc = VaultDocument::with('versions')->findOrFail($insId);
        $this->assertTrue($insDoc->is_stopped);
        $this->assertEquals('STOPPED', $insDoc->computed_status);
        $this->assertEquals('Truck sold in Dec 2026', $insDoc->stopped_reason);
        $this->assertNotNull($insDoc->stopped_at);
        $this->assertCount(1, $insDoc->versions);

        // None of the 3 stopped docs trigger expiry attention, expired, or expiring soon counts
        $this->assertEquals(0, VaultDocument::needsAttention()->count());
        $this->assertEquals(0, VaultDocument::expired()->count());
        $this->assertEquals(0, VaultDocument::expiringInDays(15)->count());
        $this->assertEquals(3, VaultDocument::stoppedOnly()->count());

        // Stale expiry notifications for stopped docs were resolved
        $this->assertEquals(
            0,
            VaultNotification::whereIn('vault_document_id', $docIds)
                ->whereIn('type', [VaultNotification::TYPE_EXPIRING_SOON, VaultNotification::TYPE_EXPIRED])
                ->where('is_resolved', false)
                ->count()
        );

        // Stopped filter works cleanly across Dashboard + all 3 vaults, and files stay downloadable
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get('/vault_hub/insurance?status=stopped')
            ->assertStatus(200)
            ->assertSee('Truck Commercial Insurance')
            ->assertSee('Stopped')
            ->assertSee('Resume Policy');
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get('/vault_hub/certificates?status=stopped')
            ->assertStatus(200)
            ->assertSee('Old Trade License')
            ->assertSee('Resume Document');
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get('/vault_hub/other-documents?status=stopped')
            ->assertStatus(200)
            ->assertSee('Old Warehouse Lease')
            ->assertSee('Resume Document');
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get("/vault_hub/document/{$insId}/file?download=1")
            ->assertStatus(200);

        // Activity log recorded DOCUMENT_STOPPED
        $this->assertDatabaseHas('vault_activity_logs', [
            'vault_document_id' => $insId,
            'activity_type' => VaultActivityLog::TYPE_DOCUMENT_STOPPED,
        ]);

        // Resume Insurance policy and confirm expiry tracking + activity log resume
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson("/vault_hub/document/{$insId}/resume")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $insDoc->refresh();
        $this->assertFalse($insDoc->is_stopped);
        $this->assertEquals('EXPIRING_SOON', $insDoc->computed_status);
        $this->assertNull($insDoc->stopped_at);
        $this->assertNull($insDoc->stopped_reason);
        $this->assertEquals(1, VaultDocument::needsAttention()->count());
        $this->assertDatabaseHas('vault_activity_logs', [
            'vault_document_id' => $insId,
            'activity_type' => VaultActivityLog::TYPE_DOCUMENT_RESUMED,
        ]);
    }

    public function test_production_edge_cases_security_integrity_resumed_alerts_and_cli(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB');
        $adminUser = $this->createUser('ADMIN');
        $dispatchUser = $this->createUser('DISPATCH');
        $cashierUser = $this->createUser('CASHIER');
        $viewerSub = $this->createUser('SUB_ADMIN', [
            'permissions' => ['view_vault_hub_home', 'view_vault_hub_notifications'],
        ]);

        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $today = Carbon::now('Asia/Kolkata');

        // 1. Unauthenticated guest redirected to login across all 6 Vault pages
        foreach (['/vault_hub/home', '/vault_hub/certificates', '/vault_hub/insurance', '/vault_hub/other-documents', '/vault_hub/notifications', '/vault_hub/activity-log'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        // 2. Non-Vault roles blocked with 403
        foreach ([$dispatchUser, $cashierUser] as $blocked) {
            $this->withSession(['auth_user' => $blocked->toArray()])
                ->get('/vault_hub/home')
                ->assertStatus(403);
        }

        // 3. Reject inactive legacy vault_category_id injection (422)
        $legacyCat = VaultCategory::create([
            'name' => 'Legacy Inactive Bucket',
            'slug' => 'legacy-inactive-bucket',
            'default_reminder_days' => 15,
            'color' => '#64748B',
            'is_active' => false,
        ]);
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson('/vault_hub/upload', [
                'vault_category_id' => $legacyCat->id,
                'document_name' => 'Legacy Category Injection',
                'issue_date' => $today->toDateString(),
                'is_lifetime' => '1',
                'document_file' => $this->fakeValidPdf(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('vault_category_id');

        // 4. Reject mismatched JPEG bytes renamed to .pdf (422)
        $jpegRenamedToPdf = UploadedFile::fake()->createWithContent('fake.pdf', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9");
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson('/vault_hub/upload', [
                'vault_category_id' => $certCat->id,
                'document_name' => 'Extension Mismatch',
                'issue_date' => $today->toDateString(),
                'is_lifetime' => '1',
                'document_file' => $jpegRenamedToPdf,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('document_file');

        // 5. Upload a 180-character max-length title expiring in 10 days (tests MySQL VARCHAR(200) notification title cap)
        $longTitle = str_repeat('Factory Safety & Environmental Compliance Permit ', 3) . '2026-2027-MAXLEN';
        $longTitle = substr($longTitle, 0, 180);
        $uploadRes = $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson('/vault_hub/upload', [
                'vault_category_id' => $certCat->id,
                'document_name' => $longTitle,
                'purchase_from' => 'GPCB Board',
                'issue_date' => $today->copy()->subMonths(6)->toDateString(),
                'expiry_date' => $today->copy()->addDays(10)->toDateString(),
                'payment_mode' => 'Bank',
                'document_file' => $this->fakeValidPdf('gpcb.pdf'),
            ]);
        $uploadRes->assertStatus(201)->assertJson(['success' => true]);
        $docId = (int) $uploadRes->json('document.id');

        // Every generated notification title fits safely within VARCHAR(200)
        VaultNotification::where('vault_document_id', $docId)->get()->each(function ($n) {
            $this->assertLessThanOrEqual(200, strlen($n->title));
        });

        // 6. Stop -> milestone notification resolves; Resume -> exact same milestone re-opens without duplicating rows!
        $this->assertSame(1, VaultNotification::where('vault_document_id', $docId)->where('milestone_key', '15_DAYS')->where('is_resolved', false)->count());
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson("/vault_hub/document/{$docId}/stop", ['reason' => 'Temporarily paused'])
            ->assertStatus(200);
        $this->assertSame(0, VaultNotification::where('vault_document_id', $docId)->where('milestone_key', '15_DAYS')->where('is_resolved', false)->count());

        // Preview JSON reports Stopped status for current version
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->getJson("/vault_hub/document/{$docId}")
            ->assertStatus(200)
            ->assertJsonPath('document.computed_status', 'STOPPED')
            ->assertJsonPath('document.versions.0.version_status', 'Stopped');

        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson("/vault_hub/document/{$docId}/resume")
            ->assertStatus(200);
        $this->assertSame(1, VaultNotification::where('vault_document_id', $docId)->where('milestone_key', '15_DAYS')->count());
        $this->assertSame(1, VaultNotification::where('vault_document_id', $docId)->where('milestone_key', '15_DAYS')->where('is_resolved', false)->count());

        // 7. Milestone superseding: when expiry moves past today, old 15_DAYS auto-resolves and only AFTER_EXPIRY stays open
        $doc = VaultDocument::findOrFail($docId);
        $doc->expiry_date = $today->copy()->subDays(2)->toDateString();
        $doc->save();
        app(VaultNotificationService::class)->syncExpiryMilestones();
        $this->assertSame(0, VaultNotification::where('vault_document_id', $docId)->where('milestone_key', '15_DAYS')->where('is_resolved', false)->count());
        $this->assertSame(1, VaultNotification::where('vault_document_id', $docId)->where('milestone_key', 'AFTER_EXPIRY')->where('is_resolved', false)->count());

        // 8. Renewal rejects expiry_date earlier than today even when issue_date is omitted (422)
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson("/vault_hub/document/{$docId}/renew", [
                'expiry_date' => $today->copy()->subDays(5)->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('expiry_date');

        // 9. View-Only SUB_ADMIN on Notifications sees page (200), does not see Mark Read button, and gets 403 on write POST
        $notifId = (int) VaultNotification::where('vault_document_id', $docId)->where('is_resolved', false)->value('id');
        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->get('/sub_admin/vault-hub/notifications')
            ->assertStatus(200)
            ->assertDontSee('Mark All as Read')
            ->assertDontSee('>Mark Read<', false);
        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->postJson("/sub_admin/vault-hub/notifications/{$notifId}/read")
            ->assertStatus(403);

        // 10. ADMIN accesses all 6 Vault pages via /admin/vault-hub/*
        foreach (['/admin/vault-hub/home', '/admin/vault-hub/certificates', '/admin/vault-hub/insurance', '/admin/vault-hub/other-documents', '/admin/vault-hub/notifications', '/admin/vault-hub/activity-log'] as $adminUrl) {
            $this->withSession(['auth_user' => $adminUser->toArray()])
                ->get($adminUrl)
                ->assertStatus(200);
        }

        // 11. Path traversal guard + SHA-256 tamper detection
        $fileService = app(\App\Services\VaultFileService::class);
        $this->assertFalse($fileService->isSafeVaultPath('../.env'));
        $this->assertFalse($fileService->isSafeVaultPath('vault_documents/../.env'));
        $this->assertFalse($fileService->isSafeVaultPath('/etc/passwd'));
        $this->assertTrue($fileService->isSafeVaultPath('vault_documents/2026/12/test.pdf'));

        Storage::disk('local')->put($doc->file_path, '%PDF-1.4 TAMPERED BYTES');
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get("/vault_hub/document/{$docId}/file?download=1")
            ->assertStatus(500);

        // 12. Artisan reminder CLI runs cleanly
        $this->artisan('vault:send-expiry-reminders --force')
            ->assertExitCode(0);
    }

    public function test_admin_users_panel_creates_edits_and_enforces_granular_vault_hub_permissions(): void
    {
        Storage::fake('local');
        $admin = $this->createUser('ADMIN', ['username' => 'admin_users_vault']);
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $today = Carbon::now('Asia/Kolkata');

        // 1. /admin/users renders VAULT HUB role option, Company Vault Panel permissions, and existing default vaulthub row
        $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/users')
            ->assertStatus(200)
            ->assertSee('VAULT HUB')
            ->assertSee('Company Vault Panel')
            ->assertSee('vaulthub');

        // 2. Admin creates a restricted View-Only Insurance VAULT_HUB user via /admin/users
        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'name' => 'Insurance Auditor',
                'username' => 'vault_ins_viewer',
                'phone' => '+91 9825099887',
                'role' => 'VAULT_HUB',
                'password' => 'auditor123',
                'permissions' => ['view_vault_hub_insurance'],
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $auditor = User::where('username', 'vault_ins_viewer')->firstOrFail();
        $this->assertSame(['view_vault_hub_insurance'], $auditor->permissions);

        // 3. Login as restricted Insurance Auditor -> redirected to /vault_hub2/home -> auto-redirected to /vault_hub2/insurance
        $this->post('/login', [
            'username' => 'vault_ins_viewer',
            'password' => 'auditor123',
        ])->assertRedirect('/vault_hub2/home');

        $this->get('/vault_hub2/home')->assertRedirect('/vault_hub2/insurance');

        $insRes = $this->get('/vault_hub2/insurance');
        $insRes->assertStatus(200);
        $this->assertSame(1, substr_count($insRes->getContent(), 'class="cv-nav-link'), 'Restricted Vault user only sees permitted sidebar page');
        $this->assertStringContainsString('window.isReadOnly = true;', $insRes->getContent());
        $this->assertStringNotContainsString('onclick="cvOpenUploadModal(', $insRes->getContent());

        // Blocked from unpermitted Certificates page (403), Admin panel (403), and upload write (403)
        $this->get('/vault_hub2/certificates')->assertStatus(403);
        $this->get('/admin/users')->assertStatus(403);
        $this->postJson('/vault_hub2/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'Blocked Auditor Upload',
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addMonths(6)->toDateString(),
            'document_file' => $this->fakeValidPdf(),
        ])->assertStatus(403);

        // 4. Admin updates auditor to grant edit_vault_hub_insurance + view_vault_hub_home via /admin/users
        $this->withSession(['auth_user' => $admin->toArray()])
            ->postJson('/admin/users', [
                'user_id' => $auditor->id,
                'name' => 'Insurance Auditor',
                'username' => 'vault_ins_viewer',
                'phone' => '+91 9825099887',
                'role' => 'VAULT_HUB',
                'permissions' => ['view_vault_hub_home', 'view_vault_hub_insurance', 'edit_vault_hub_insurance'],
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        // Auditor now uploads an insurance policy cleanly -> delete protection activates in /admin/users
        $auditor->refresh();
        $this->withSession(['auth_user' => array_merge($auditor->toArray(), ['login_slug' => 'vault_hub2'])])
            ->postJson('/vault_hub2/upload', [
                'vault_category_id' => $insCat->id,
                'document_name' => 'Fleet Policy Uploaded by Auditor',
                'issue_date' => $today->toDateString(),
                'expiry_date' => $today->copy()->addMonths(6)->toDateString(),
                'document_file' => $this->fakeValidPdf('fleet.pdf'),
            ])
            ->assertStatus(201)
            ->assertJson(['success' => true]);

        // Admin cannot delete auditor while they own uploaded Vault documents (422 + disabled button counter in UI)
        $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/users?search=vault_ins_viewer')
            ->assertStatus(200)
            ->assertSee('1 Vault Doc')
            ->assertSee('Cannot delete: User has 1 associated record(s)');

        $this->withSession(['auth_user' => $admin->toArray()])
            ->deleteJson("/admin/users/{$auditor->id}")
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_admin_vault_management_one_page_shows_all_sections_highlights_expired_in_red_and_enforces_rbac(): void
    {
        Storage::fake('local');
        $admin = $this->createUser('ADMIN', ['username' => 'admin_vm_tester']);
        $vaultUser = $this->createUser('VAULT_HUB', ['username' => 'vault_vm_seeder']);
        $subInsViewer = $this->createUser('SUB_ADMIN', [
            'username' => 'sub_vm_ins_viewer',
            'permissions' => ['view_vault_hub_insurance'],
        ]);
        $subNoVault = $this->createUser('SUB_ADMIN', [
            'username' => 'sub_vm_no_vault',
            'permissions' => ['view_admin_dashboard'],
        ]);

        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $otherCat = VaultCategory::where('slug', VaultDocument::VAULT_OTHER)->firstOrFail();
        $today = Carbon::now('Asia/Kolkata');

        // 1. Seed Expired Insurance Policy, Expiring Certificate, and Permanent Other Document via VAULT_HUB user
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson('/vault_hub/upload', [
                'vault_category_id' => $insCat->id,
                'document_name' => 'Factory Fire & Burglary Policy',
                'purchase_from' => 'New India Assurance',
                'issue_date' => $today->copy()->subYear()->toDateString(),
                'expiry_date' => $today->copy()->subDays(6)->toDateString(),
                'payment_mode' => 'Bank',
                'remarks' => 'Expired factory cover needing urgent renewal',
                'document_file' => $this->fakeValidPdf('fire_ins.pdf', 'ins1'),
            ])
            ->assertStatus(201);

        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson('/vault_hub/upload', [
                'vault_category_id' => $certCat->id,
                'document_name' => 'Pollution Control NOC',
                'purchase_from' => 'GPCB Gujarat',
                'issue_date' => $today->copy()->subMonths(11)->toDateString(),
                'expiry_date' => $today->copy()->addDays(9)->toDateString(),
                'payment_mode' => 'Bank',
                'document_file' => $this->fakeValidPdf('gpcb_noc.pdf', 'cert1'),
            ])
            ->assertStatus(201);

        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->postJson('/vault_hub/upload', [
                'vault_category_id' => $otherCat->id,
                'document_name' => 'Company Incorporation Deed',
                'purchase_from' => 'ROC Ahmedabad',
                'issue_date' => $today->copy()->subYears(3)->toDateString(),
                'is_lifetime' => '1',
                'payment_mode' => 'N/A (No Payment)',
                'document_file' => $this->fakeValidPdf('incorp.pdf', 'oth1'),
            ])
            ->assertStatus(201);

        // 2. Legacy /admin/company-vault redirects cleanly to /admin/vault-management
        $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/company-vault')
            ->assertRedirect('/admin/vault-management');

        // 3. /admin/vault-management shows ALL sections on ONE page + bold red expired highlighting in strict View-Only mode
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $res = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/vault-management');
        $queriesSql = implode("\n", array_column(\Illuminate\Support\Facades\DB::getQueryLog(), 'query'));
        \Illuminate\Support\Facades\DB::disableQueryLog();
        $this->assertStringNotContainsString('is_read', $queriesSql, 'MySQL safety: vault_notifications does not have an is_read column');
        $this->assertStringNotContainsString('document_category', $queriesSql, 'MySQL safety: vault_activity_logs uses category_name');
        $res->assertStatus(200)
            ->assertSee('Vault Management')
            ->assertDontSee('View Only')
            ->assertSee('Insurance Policies')
            ->assertSee('Certificates &amp; Licenses', false)
            ->assertSee('Other Documents')
            ->assertSee('Notifications &amp; Expiry Milestones', false)
            ->assertSee('Vault Activity Log')
            ->assertSee('Document Uploaded')
            ->assertSee('data-filterable="false"', false)
            ->assertSee('Factory Fire &amp; Burglary Policy', false)
            ->assertSee('Pollution Control NOC')
            ->assertSee('Company Incorporation Deed')
            ->assertSee('is-expired-alert')
            ->assertSee('vm-row-expired')
            ->assertSee('vm-badge-expired-solid')
            ->assertSee('is-expired-title')
            ->assertSee('Expired 6d ago')
            ->assertSee('cvOpenPreviewModal(', false)
            ->assertSee('+ Upload Document')
            ->assertSee('+ Add Insurance Policy')
            ->assertSee('+ Add Certificate / License')
            ->assertSee('+ Add Other Document')
            ->assertSee('cvOpenUploadModal(', false)
            ->assertSee('cvOpenUpdateVersionModal(', false)
            ->assertSee('cvOpenRenewModal(', false)
            ->assertSee('cvOpenEditModal(', false)
            ->assertSee('cvOpenStopModal(', false)
            ->assertSee('id="cv-upload-modal"', false);

        // 4. Server-side ?status=expired isolates only the expired policy inside the document sections
        $expRes = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/vault-management?status=expired');
        $expRes->assertStatus(200)
            ->assertSee('Factory Fire &amp; Burglary Policy', false)
            ->assertSee('No certificates or licenses found')
            ->assertSee('No other documents found');
        $expHtml = $expRes->getContent();
        $otherPos = strpos($expHtml, 'id="section-other"');
        $monPos = strpos($expHtml, 'id="section-monitoring"');
        $this->assertNotFalse($otherPos);
        $this->assertNotFalse($monPos);
        $otherSectionHtml = substr($expHtml, $otherPos, $monPos - $otherPos);
        $this->assertStringNotContainsString('Company Incorporation Deed', $otherSectionHtml);

        // 5. Server-side ?search= filters accurately across sections & monitoring
        $searchRes = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/vault-management?search=Pollution');
        $searchRes->assertStatus(200)
            ->assertSee('Pollution Control NOC')
            ->assertDontSee('Factory Fire &amp; Burglary Policy', false)
            ->assertDontSee('Company Incorporation Deed');

        // 6. Restricted SUB_ADMIN (view_vault_hub_insurance only) sees ONLY Insurance in strict read-only mode
        $subRes = $this->withSession(['auth_user' => $subInsViewer->toArray()])
            ->get('/sub_admin/vault-management');
        $subRes->assertStatus(200)
            ->assertSee('View Only')
            ->assertSee('Insurance Policies')
            ->assertSee('Factory Fire &amp; Burglary Policy', false)
            ->assertDontSee('id="section-certificates"', false)
            ->assertDontSee('id="section-other"', false)
            ->assertDontSee('Pollution Control NOC')
            ->assertDontSee('Company Incorporation Deed')
            ->assertDontSee('+ Upload Document')
            ->assertDontSee('+ Add Insurance Policy')
            ->assertDontSee('cvOpenUploadModal(', false)
            ->assertDontSee('cvOpenStopModal(', false)
            ->assertDontSee('cvOpenRenewModal(', false)
            ->assertDontSee('cvOpenEditModal(', false)
            ->assertDontSee('id="cv-upload-modal"', false);

        // 7. SUB_ADMIN without any vault permission is rejected with 403
        $this->withSession(['auth_user' => $subNoVault->toArray()])
            ->get('/sub_admin/vault-management')
            ->assertStatus(403);
    }

    public function test_multiple_media_upload_add_media_version_preservation_and_security(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['username' => 'vault_multi_user']);
        $admin = $this->createUser('ADMIN', ['username' => 'admin_multi_viewer']);
        $viewerSub = $this->createUser('SUB_ADMIN', [
            'username' => 'sub_multi_viewer',
            'permissions' => ['view_vault_hub_home', 'view_vault_hub_insurance'],
        ]);
        $salesUser = $this->createUser('SALES', ['username' => 'sales_multi_blocked']);

        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $today = Carbon::now('Asia/Kolkata');

        // 1. Upload document with 3 files at once (PDF + JPG + PNG)
        $upRes = $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->post('/vault_hub/upload', [
                'vault_category_id' => $insCat->id,
                'document_name' => 'Fleet Commercial Vehicle Insurance',
                'purchase_from' => 'New India Assurance',
                'issue_date' => $today->toDateString(),
                'expiry_date' => $today->copy()->addYear()->toDateString(),
                'payment_mode' => 'Bank',
                'remarks' => 'Policy schedule + RC front + payment receipt',
                'document_file' => $this->fakeValidPdf('policy_schedule.pdf', 'm1'),
                'additional_files' => [
                    $this->fakeValidJpg('rc_book_photo.jpg', 'm2'),
                    $this->fakeValidPng('payment_receipt.png', 'm3'),
                ],
            ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $upRes->assertStatus(201)
            ->assertJson(['success' => true, 'file_count' => 3]);

        $docId = (int) $upRes->json('document.id');
        $doc = VaultDocument::with(['versions.files'])->findOrFail($docId);
        $v1 = $doc->versions->firstWhere('version_number', 1);
        $this->assertNotNull($v1);
        $this->assertCount(3, $v1->files);
        $this->assertSame(['policy_schedule.pdf', 'rc_book_photo.jpg', 'payment_receipt.png'], $v1->files->pluck('file_original_name')->all());

        // All 3 files exist privately on local disk with SHA-256 checksums
        foreach ($v1->files as $vf) {
            Storage::disk('local')->assertExists($vf->file_path);
            $this->assertSame(64, strlen((string) $vf->file_checksum));
        }

        // 2. JSON showDocument returns all 3 files with per-file preview & download URLs
        $showRes = $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->getJson("/vault_hub/document/{$docId}");
        $showRes->assertStatus(200)
            ->assertJsonPath('document.file_count', 3)
            ->assertJsonCount(3, 'document.files')
            ->assertJsonCount(3, 'document.versions.0.files');

        // 3. Stream & download each individual file via /vault_hub/file/{id}
        $fileIdsV1 = $v1->files->pluck('id')->all();
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get("/vault_hub/file/{$fileIdsV1[0]}?preview=1")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');

        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get("/vault_hub/file/{$fileIdsV1[1]}?preview=1")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get("/vault_hub/file/{$fileIdsV1[2]}?download=1")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');

        // 4. Vault Hub pages show multi-file badge, all filenames, Add Media button, and modal "+ Add Another File / Media"
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get('/vault_hub/insurance')
            ->assertStatus(200)
            ->assertSee('3 files')
            ->assertSee('policy_schedule.pdf')
            ->assertSee('rc_book_photo.jpg')
            ->assertSee('payment_receipt.png')
            ->assertSee('Add Media')
            ->assertSee('Add Another File / Media');

        // 5. Admin /admin/vault-management shows all 3 files with + Add Media popup; View-Only SUB_ADMIN stays read-only
        $adminRes = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/vault-management');
        $adminRes->assertStatus(200)
            ->assertSee('3 files')
            ->assertSee('policy_schedule.pdf')
            ->assertSee('rc_book_photo.jpg')
            ->assertSee('payment_receipt.png')
            ->assertSee('cvOpenAddMediaModal(', false)
            ->assertSee('id="cv-add-media-modal"', false);

        $viewerRes = $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->get('/sub_admin/vault-management');
        $viewerRes->assertStatus(200)
            ->assertSee('3 files')
            ->assertSee('policy_schedule.pdf')
            ->assertDontSee('cvOpenAddMediaModal(', false)
            ->assertDontSee('id="cv-add-media-modal"', false);

        // 6. Attach a 4th media file (WEBP) to existing document v1 without replacing files 1-3
        $addRes = $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->post("/vault_hub/document/{$docId}/media", [
                'media_files' => [
                    $this->fakeValidWebp('vehicle_photo.webp', 'm4'),
                ],
            ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $addRes->assertStatus(201)
            ->assertJson(['success' => true, 'added_count' => 1]);

        $v1->refresh()->load('files');
        $this->assertCount(4, $v1->files);
        $this->assertSame('vehicle_photo.webp', $v1->files->last()->file_original_name);
        $this->assertEquals(4, $v1->files->last()->sort_order);

        $webpFileId = $v1->files->last()->id;
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get("/vault_hub/file/{$webpFileId}?preview=1")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/webp');

        // 7. Renew policy with 2 new files -> v2 has 2 files while v1's 4 files stay preserved immutably
        $renRes = $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->post("/vault_hub/document/{$docId}/renew", [
                'document_name' => 'Fleet Commercial Vehicle Insurance',
                'purchase_from' => 'New India Assurance',
                'issue_date' => $today->toDateString(),
                'expiry_date' => $today->copy()->addYears(2)->toDateString(),
                'payment_mode' => 'Bank',
                'remarks' => 'Renewed for 2028 with 2 files',
                'document_file' => $this->fakeValidPdf('renewed_policy_v2.pdf', 'r1'),
                'additional_files' => [
                    $this->fakeValidPng('renewed_receipt_v2.png', 'r2'),
                ],
            ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $renRes->assertStatus(200)
            ->assertJson(['success' => true, 'file_count' => 2]);

        $doc->refresh()->load('versions.files');
        $v2 = $doc->versions->firstWhere('version_number', 2);
        $v1After = $doc->versions->firstWhere('version_number', 1);
        $this->assertCount(2, $v2->files);
        $this->assertCount(4, $v1After->files);

        // Old v1 file still streams cleanly
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get("/vault_hub/file/{$fileIdsV1[1]}?download=1")
            ->assertStatus(200);

        // 8. Spoofed file in additional_files[] fails 422 AND leaves ZERO orphan files on disk
        $filesBeforeSpoof = Storage::disk('local')->allFiles('vault_documents');
        $spoof = UploadedFile::fake()->createWithContent('evil.pdf', '<?php echo "hacked"; ?>');
        $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->post('/vault_hub/upload', [
                'vault_category_id' => $insCat->id,
                'document_name' => 'Spoof Batch Test',
                'issue_date' => $today->toDateString(),
                'expiry_date' => $today->copy()->addYear()->toDateString(),
                'document_file' => $this->fakeValidPdf('good_first.pdf', 'clean1'),
                'additional_files' => [$spoof],
            ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('additional_files.0');

        $filesAfterSpoof = Storage::disk('local')->allFiles('vault_documents');
        $this->assertSame($filesBeforeSpoof, $filesAfterSpoof, 'Failed multi-file upload must clean up all earlier files in the batch');

        // 9. RBAC: View-Only SUB_ADMIN can read /file/{id} (200) but cannot POST /document/{id}/media (403); SALES blocked (403)
        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->get("/sub_admin/vault-hub/file/{$fileIdsV1[0]}?preview=1")
            ->assertStatus(200);

        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->post("/sub_admin/vault-hub/document/{$docId}/media", [
                'media_files' => [$this->fakeValidJpg('blocked.jpg', 'x')],
            ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(403);

        $this->withSession(['auth_user' => $salesUser->toArray()])
            ->get("/vault_hub/file/{$fileIdsV1[0]}?preview=1")
            ->assertStatus(403);

        $this->withSession(['auth_user' => $salesUser->toArray()])
            ->post("/vault_hub/document/{$docId}/media", [
                'media_files' => [$this->fakeValidJpg('blocked2.jpg', 'y')],
            ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(403);

        // Verify activity log recorded media attachment
        $this->assertTrue(
            VaultActivityLog::where('vault_document_id', $docId)
                ->where('activity_type', VaultActivityLog::TYPE_DOCUMENT_UPDATED)
                ->where('description', 'like', '%Attached 1 additional file%')
                ->exists()
        );
    }

    public function test_transaction_date_is_unlocked_for_before_and_after_dates_and_15_day_expiring_rows_highlighted(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Vault Manager Dates']);
        $session = ['auth_user' => $vaultUser->toArray()];

        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $otherCat = VaultCategory::where('slug', VaultDocument::VAULT_OTHER)->firstOrFail();

        $today = VaultDocument::todayIst();
        $pastTx = $today->copy()->subDays(20)->toDateString();
        $futureTx = $today->copy()->addDays(25)->toDateString();
        $renewPastTx = $today->copy()->subDays(5)->toDateString();
        $renewFutureTx = $today->copy()->addDays(12)->toDateString();

        // 1. Verify Transaction Date fields across Upload, Update Version, Renew Policy, and Edit modals are unlocked (no Auto lock, no readonly, no min/max)
        $homeHtml = $this->withSession($session)->get('/vault_hub/home')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('Transaction Date (Auto)', $homeHtml);
        $this->assertSame(4, substr_count($homeHtml, 'Transaction Date *</label>'));
        foreach (['up-tx-date', 'ver-tx-date', 'ren-tx-date', 'edit-tx-date'] as $inputId) {
            $this->assertMatchesRegularExpression(
                '/<input[^>]*id="' . preg_quote($inputId, '/') . '"[^>]*required>/',
                $homeHtml
            );
            $this->assertDoesNotMatchRegularExpression(
                '/<input[^>]*id="' . preg_quote($inputId, '/') . '"[^>]*(readonly|disabled|\bmin=|\bmax=)/',
                $homeHtml
            );
        }

        // 2. Upload Certificate with BEFORE (past) transaction_date, then Update Version with AFTER (future) transaction_date
        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $certCat->id,
            'document_name' => 'Factory Fire Safety NOC',
            'purchase_from' => 'Municipal Fire Dept',
            'transaction_date' => $pastTx,
            'issue_date' => $today->copy()->subMonths(11)->toDateString(),
            'expiry_date' => $today->copy()->addDays(10)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('fire-noc-v1.pdf', 'noc1'),
        ])->assertStatus(201)->assertJson(['success' => true]);

        $certDoc = VaultDocument::where('title', 'Factory Fire Safety NOC')->firstOrFail();
        $this->assertSame($pastTx, $certDoc->transaction_date?->toDateString());
        $certV1 = VaultDocumentVersion::where('vault_document_id', $certDoc->id)->where('version_number', 1)->firstOrFail();
        $this->assertSame($pastTx, $certV1->transaction_date?->toDateString());

        $this->withSession($session)->postJson("/vault_hub/document/{$certDoc->id}/version", [
            'document_name' => 'Factory Fire Safety NOC',
            'purchase_from' => 'Municipal Fire Dept',
            'transaction_date' => $futureTx,
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(10)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('fire-noc-v2.pdf', 'noc2'),
        ])->assertStatus(200)->assertJson(['success' => true]);

        $certDoc->refresh();
        $certV1->refresh();
        $certV2 = VaultDocumentVersion::where('vault_document_id', $certDoc->id)->where('version_number', 2)->firstOrFail();
        $this->assertSame($futureTx, $certDoc->transaction_date?->toDateString());
        $this->assertSame($futureTx, $certV2->transaction_date?->toDateString());
        $this->assertSame($pastTx, $certV1->transaction_date?->toDateString());

        // 3. Upload Insurance with AFTER (future) transaction_date, renew once with BEFORE date & renew once with AFTER date
        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'Warehouse Policy Renewal Test',
            'purchase_from' => 'ICICI Lombard',
            'transaction_date' => $futureTx,
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(90)->toDateString(),
            'payment_mode' => 'G Pay',
            'document_file' => $this->fakeValidPdf('wh-v1.pdf', 'wh1'),
        ])->assertStatus(201);

        $insDoc = VaultDocument::where('title', 'Warehouse Policy Renewal Test')->firstOrFail();
        $this->assertSame($futureTx, $insDoc->transaction_date?->toDateString());

        $this->withSession($session)->postJson("/vault_hub/document/{$insDoc->id}/renew", [
            'document_name' => 'Warehouse Policy Renewal Test',
            'purchase_from' => 'ICICI Lombard',
            'transaction_date' => $renewPastTx,
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(120)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('wh-v2.pdf', 'wh2'),
        ])->assertStatus(200);

        $insDoc->refresh();
        $this->assertSame($renewPastTx, $insDoc->transaction_date?->toDateString());

        $this->withSession($session)->postJson("/vault_hub/document/{$insDoc->id}/renew", [
            'document_name' => 'Warehouse Policy Renewal Test',
            'purchase_from' => 'ICICI Lombard',
            'transaction_date' => $renewFutureTx,
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(180)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('wh-v3.pdf', 'wh3'),
        ])->assertStatus(200);

        $insDoc->refresh();
        $insV3 = VaultDocumentVersion::where('vault_document_id', $insDoc->id)->where('version_number', 3)->firstOrFail();
        $this->assertSame($renewFutureTx, $insDoc->transaction_date?->toDateString());
        $this->assertSame($renewFutureTx, $insV3->transaction_date?->toDateString());

        // 4. Verify <= 15 days expiring highlight & countdown pill render on dashboard and category views
        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $otherCat->id,
            'document_name' => 'Trade Agreement Expires Today',
            'purchase_from' => 'Partner Co',
            'transaction_date' => $pastTx,
            'issue_date' => $today->copy()->subDays(30)->toDateString(),
            'expiry_date' => $today->toDateString(),
            'payment_mode' => 'Cash',
            'document_file' => $this->fakeValidPdf('today-exp.pdf', 'te1'),
        ])->assertStatus(201);

        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $otherCat->id,
            'document_name' => 'Expired Vendor Contract',
            'purchase_from' => 'Vendor Co',
            'transaction_date' => $pastTx,
            'issue_date' => $today->copy()->subDays(30)->toDateString(),
            'expiry_date' => $today->copy()->subDays(2)->toDateString(),
            'payment_mode' => 'Cash',
            'document_file' => $this->fakeValidPdf('expired-doc.pdf', 'ed1'),
        ])->assertStatus(201);

        $dashAfter = $this->withSession($session)->get('/vault_hub/home')->assertStatus(200)->getContent();
        $this->assertStringContainsString('cv-doc-row is-expiring-soon', $dashAfter);
        $this->assertStringContainsString('10 days left', $dashAfter);
        $this->assertStringContainsString('Expires today', $dashAfter);
        $this->assertStringContainsString('cv-doc-row is-expired', $dashAfter);
        $this->assertStringContainsString('Expired 2d ago', $dashAfter);
        $this->assertStringContainsString('cv-reminder-row is-expiring', $dashAfter);
        $this->assertStringContainsString('cv-reminder-row is-expired', $dashAfter);

        $certHtml = $this->withSession($session)->get('/vault_hub/certificates')->assertStatus(200)->getContent();
        $this->assertStringContainsString('cv-doc-row is-expiring-soon', $certHtml);
        $this->assertStringContainsString('10 days left', $certHtml);
    }

    public function test_vault_hub_and_admin_vault_management_enforce_full_panel_and_live_input_uppercase(): void
    {
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Vault Uppercase User']);
        $admin = $this->createUser('ADMIN', ['name' => 'Admin Uppercase User']);

        $vaultPages = [
            '/vault_hub/home',
            '/vault_hub/certificates',
            '/vault_hub/insurance',
            '/vault_hub/other-documents',
        ];

        foreach ($vaultPages as $uri) {
            $html = $this->withSession(['auth_user' => $vaultUser->toArray()])
                ->get($uri)
                ->assertStatus(200)
                ->getContent();

            $this->assertStringContainsString('text-transform: uppercase;', $html, "Missing full-panel uppercase CSS on {$uri}");
            $this->assertStringContainsString('window.cvApplyUppercaseValue', $html, "Missing live auto-uppercase handler on {$uri}");
            $this->assertStringContainsString('window.cvForceUppercaseForm', $html, "Missing submit auto-uppercase handler on {$uri}");
            $this->assertStringContainsString("document.addEventListener('input'", $html, "Missing delegated input uppercase listener on {$uri}");
            $this->assertStringContainsString("document.addEventListener('submit'", $html, "Missing delegated submit uppercase listener on {$uri}");
        }

        $homeHtml = $this->withSession(['auth_user' => $vaultUser->toArray()])
            ->get('/vault_hub/home')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('cvForceUppercaseForm(uploadFormEl)', $homeHtml);
        $this->assertStringContainsString('cvForceUppercaseForm(versionFormEl)', $homeHtml);
        $this->assertStringContainsString('cvForceUppercaseForm(renewFormEl)', $homeHtml);
        $this->assertStringContainsString('cvForceUppercaseForm(editFormEl)', $homeHtml);
        $this->assertStringContainsString('cvApplyUppercaseValue(stopReasonEl)', $homeHtml);

        $vmHtml = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/vault-management')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('text-transform: uppercase !important;', $vmHtml);
        $this->assertStringContainsString('forceVmSearchUpper', $vmHtml);
    }

    public function test_insurance_and_vault_modals_sync_issue_and_one_year_expiry_from_transaction_date_while_remaining_editable(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Insurance Date Sync User']);
        $session = ['auth_user' => $vaultUser->toArray()];
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();

        $today = VaultDocument::todayIst();
        $expectedDefaultExpiry = $today->copy()->addYearNoOverflow()->toDateString();

        $insHtml = $this->withSession($session)
            ->get('/vault_hub/insurance')
            ->assertStatus(200)
            ->getContent();

        $this->assertStringContainsString('cvAddOneYearIso', $insHtml);
        $this->assertStringContainsString("cvSyncDatesFromTransactionDate('up')", $insHtml);
        $this->assertStringContainsString("cvSyncDatesFromTransactionDate('ver')", $insHtml);
        $this->assertStringContainsString("cvSyncDatesFromTransactionDate('ren')", $insHtml);
        $this->assertStringContainsString("cvSyncDatesFromTransactionDate('edit')", $insHtml);
        $this->assertMatchesRegularExpression(
            '/<input[^>]*id="up-expiry-date"[^>]*value="' . preg_quote($expectedDefaultExpiry, '/') . '"[^>]*required>/',
            $insHtml
        );
        $this->assertMatchesRegularExpression(
            '/<input[^>]*id="ren-expiry-date"[^>]*value="' . preg_quote($expectedDefaultExpiry, '/') . '"[^>]*required>/',
            $insHtml
        );
        foreach (['up-issue-date', 'up-expiry-date', 'ver-issue-date', 'ver-expiry-date', 'ren-issue-date', 'ren-expiry-date'] as $dateId) {
            $this->assertDoesNotMatchRegularExpression(
                '/<input[^>]*id="' . preg_quote($dateId, '/') . '"[^>]*(readonly|disabled)/',
                $insHtml
            );
        }

        // Verify customized (edited) Transaction Date, Issue Date, and Expiry Date still save cleanly when user overrides them
        $customTx = $today->copy()->subDays(10)->toDateString();
        $customIssue = $today->copy()->subDays(8)->toDateString();
        $customExpiry = $today->copy()->addYears(2)->toDateString();

        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'EDITABLE CUSTOM POLICY DATES',
            'purchase_from' => 'NEW INDIA ASSURANCE',
            'transaction_date' => $customTx,
            'issue_date' => $customIssue,
            'expiry_date' => $customExpiry,
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('custom-dates.pdf', 'cd1'),
        ])->assertStatus(201)->assertJson(['success' => true]);

        $doc = VaultDocument::where('title', 'EDITABLE CUSTOM POLICY DATES')->firstOrFail();
        $this->assertSame($customTx, $doc->transaction_date?->toDateString());
        $this->assertSame($customIssue, $doc->issue_date?->toDateString());
        $this->assertSame($customExpiry, $doc->expiry_date?->toDateString());
    }

    public function test_row_renew_button_shows_when_expiry_within_15_days_and_hides_otherwise(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Renew Button Checker']);
        $session = ['auth_user' => $vaultUser->toArray()];
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $otherCat = VaultCategory::where('slug', VaultDocument::VAULT_OTHER)->firstOrFail();
        $today = VaultDocument::todayIst();

        // 1. Insurance expiring in 15 days -> MUST show direct row Renew button
        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'BOUNDARY 15 DAYS POLICY',
            'purchase_from' => 'LIC',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(15)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('b15.pdf', 'b15'),
        ])->assertStatus(201);
        $exp15Doc = VaultDocument::where('title', 'BOUNDARY 15 DAYS POLICY')->firstOrFail();

        // 2. Insurance expiring in 20 days (> 15 days) -> must NOT show direct row Renew button
        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'ACTIVE 20 DAYS POLICY',
            'purchase_from' => 'LIC',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(20)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('a20.pdf', 'a20'),
        ])->assertStatus(201);
        $active20Doc = VaultDocument::where('title', 'ACTIVE 20 DAYS POLICY')->firstOrFail();

        // 3. Other Document expiring in 7 days -> MUST show direct row Renew button on /vault_hub/other-documents
        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $otherCat->id,
            'document_name' => 'URGENT RENT LEASE 7D',
            'purchase_from' => 'SHREEJI ESTATES',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(7)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('o7.pdf', 'o7'),
        ])->assertStatus(201);
        $other7Doc = VaultDocument::where('title', 'URGENT RENT LEASE 7D')->firstOrFail();

        foreach (['/vault_hub/home', '/vault_hub/insurance'] as $uri) {
            $html = $this->withSession($session)->get($uri)->assertStatus(200)->getContent();
            $this->assertMatchesRegularExpression(
                '/cv-row-renew-btn[^>]*aria-label="Renew BOUNDARY 15 DAYS POLICY"/s',
                $html,
                "Expected row Renew button for 15-day expiring policy on {$uri}"
            );
            $this->assertDoesNotMatchRegularExpression(
                '/cv-row-renew-btn[^>]*aria-label="Renew ACTIVE 20 DAYS POLICY"/s',
                $html,
                "Did not expect row Renew button for >15d active policy on {$uri}"
            );
        }

        $otherHtml = $this->withSession($session)->get('/vault_hub/other-documents')->assertStatus(200)->getContent();
        $this->assertMatchesRegularExpression(
            '/cv-row-renew-btn[^>]*aria-label="Renew URGENT RENT LEASE 7D"/s',
            $otherHtml
        );

        // Read-only viewer must NOT see row Renew button or cvOpenRenewModal trigger in body
        $viewerSub = $this->createUser('SUB_ADMIN', ['permissions' => ['view_vault_hub_insurance', 'view_vault_hub_home']]);
        $viewerHtml = $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->get('/sub_admin/vault-hub/insurance')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringNotContainsString('class="cv-btn cv-btn-primary cv-btn-sm cv-row-renew-btn"', $viewerHtml);
        $this->assertStringNotContainsString('onclick="cvOpenRenewModal(', $viewerHtml);

        $this->assertSame('EXPIRING_SOON', $exp15Doc->computed_status);
        $this->assertSame('ACTIVE', $active20Doc->computed_status);
        $this->assertSame('EXPIRING_SOON', $other7Doc->computed_status);
    }

    public function test_add_controls_and_in_place_edit_document_preserve_versions_files_and_rbac(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Edit Flow User']);
        $session = ['auth_user' => $vaultUser->toArray()];
        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $otherCat = VaultCategory::where('slug', VaultDocument::VAULT_OTHER)->firstOrFail();
        $today = VaultDocument::todayIst();

        // 1. Add + Edit UI controls render on writable dashboard and category pages
        foreach ([
            '/vault_hub/home' => '+ Add Document',
            '/vault_hub/certificates' => '+ Add Document',
            '/vault_hub/insurance' => '+ Add Policy',
            '/vault_hub/other-documents' => '+ Add Document',
        ] as $uri => $addLabel) {
            $html = $this->withSession($session)->get($uri)->assertStatus(200)->getContent();
            $this->assertStringContainsString($addLabel, $html);
            $this->assertStringContainsString('id="cv-edit-modal"', $html);
        }

        // 2. Upload v1 expiring in 5 days, renew to v2 so v1 history exists
        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'ORIGINAL CAR POLICY',
            'purchase_from' => 'OLD AGENT',
            'transaction_date' => $today->copy()->subDays(15)->toDateString(),
            'issue_date' => $today->copy()->subDays(15)->toDateString(),
            'expiry_date' => $today->copy()->addDays(5)->toDateString(),
            'payment_mode' => 'Cash',
            'remarks' => 'INITIAL REMARK',
            'document_file' => $this->fakeValidPdf('car-v1.pdf', 'e1'),
        ])->assertStatus(201);

        $doc = VaultDocument::where('title', 'ORIGINAL CAR POLICY')->firstOrFail();
        $v1Path = $doc->file_path;

        $this->withSession($session)->postJson("/vault_hub/document/{$doc->id}/renew", [
            'document_name' => 'CAR POLICY V2',
            'purchase_from' => 'BROKER A',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addDays(6)->toDateString(),
            'payment_mode' => 'Bank',
            'remarks' => 'SHORT EXTENSION',
            'document_file' => $this->fakeValidPdf('car-v2.pdf', 'e2'),
        ])->assertStatus(200);

        $doc->refresh();
        $v2OriginalPath = $doc->file_path;

        // Verify row index keeps only View/Download/Renew(<=15d)/Chevron while Edit/Stop stay inside expanded dropdown
        $insHtml = $this->withSession($session)->get('/vault_hub/insurance')->assertStatus(200)->getContent();
        $rowEnd = strpos($insHtml, "id=\"cv-expand-{$doc->id}\"");
        $rowStart = strrpos(substr($insHtml, 0, $rowEnd), '<tr class="cv-doc-row');
        $indexRowHtml = substr($insHtml, $rowStart, $rowEnd - $rowStart);
        $this->assertStringNotContainsString("cvOpenEditModal({$doc->id})", $indexRowHtml);
        $this->assertStringNotContainsString("cvOpenStopModal({$doc->id}", $indexRowHtml);
        $this->assertStringNotContainsString("cvResumeDocument({$doc->id}", $indexRowHtml);

        $dropdownHtml = substr($insHtml, $rowEnd, strpos($insHtml, '</tr>', strpos($insHtml, 'Previous History (Expired / Archived)', $rowEnd)) - $rowEnd);
        $this->assertStringContainsString("cvOpenEditModal({$doc->id})", $dropdownHtml);
        $this->assertStringContainsString("cvOpenStopModal({$doc->id}", $dropdownHtml);

        // 3. Edit metadata in-place (no new files, updates category/name/dates/payment/remarks, bumps version stays 2, resolves urgent expiry)
        $editedTx = $today->copy()->subDays(3)->toDateString();
        $editedIssue = $today->copy()->subDays(2)->toDateString();
        $editedExpiry = $today->copy()->addDays(365)->toDateString();

        $this->withSession($session)->postJson("/vault_hub/document/{$doc->id}/edit", [
            'vault_category_id' => $certCat->id,
            'document_name' => 'UPDATED SAFETY CERTIFICATE',
            'purchase_from' => 'VERIFIED AUTHORITY',
            'transaction_date' => $editedTx,
            'issue_date' => $editedIssue,
            'expiry_date' => $editedExpiry,
            'payment_mode' => 'G Pay',
            'remarks' => 'CORRECTED CATEGORY AND EXPIRY',
        ])->assertStatus(200)->assertJson(['success' => true, 'added_count' => 0]);

        $doc->refresh()->load('versions.files');
        $this->assertSame(2, $doc->current_version);
        $this->assertSame(2, $doc->versions->count());
        $this->assertSame($certCat->id, $doc->vault_category_id);
        $this->assertSame('UPDATED SAFETY CERTIFICATE', $doc->title);
        $this->assertSame('VERIFIED AUTHORITY', $doc->purchase_from);
        $this->assertSame($editedTx, $doc->transaction_date?->toDateString());
        $this->assertSame($editedIssue, $doc->issue_date?->toDateString());
        $this->assertSame($editedExpiry, $doc->expiry_date?->toDateString());
        $this->assertSame('G Pay', $doc->payment_mode);
        $this->assertSame('CORRECTED CATEGORY AND EXPIRY', $doc->notes);
        $this->assertSame('ACTIVE', $doc->computed_status);

        $v1 = $doc->versions->firstWhere('version_number', 1);
        $v2 = $doc->versions->firstWhere('version_number', 2);
        $this->assertSame('ORIGINAL CAR POLICY', $v1->document_name);
        $this->assertSame('UPDATED SAFETY CERTIFICATE', $v2->document_name);
        $this->assertSame($editedExpiry, $v2->expiry_date?->toDateString());
        Storage::disk('local')->assertExists($v1Path);
        Storage::disk('local')->assertExists($v2OriginalPath);

        // 4. Edit with optional extra file -> appends safely alongside existing v2 file
        $this->withSession($session)->post("/vault_hub/document/{$doc->id}/edit", [
            'vault_category_id' => $otherCat->id,
            'document_name' => 'UPDATED LEASE AGREEMENT',
            'purchase_from' => 'LANDLORD LLP',
            'transaction_date' => $editedTx,
            'issue_date' => $editedIssue,
            'is_lifetime' => '1',
            'payment_mode' => 'Paid by Consultant',
            'remarks' => 'ADDED ANNEXURE JPG IN EDIT',
            'additional_files' => [
                $this->fakeValidJpg('annexure-edit.jpg', 'ej1'),
            ],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'added_count' => 1]);

        $doc->refresh()->load('versions.files');
        $v2->refresh()->load('files');
        $this->assertTrue($doc->is_lifetime);
        $this->assertSame('PERMANENT', $doc->computed_status);
        $this->assertCount(2, $v2->files);
        Storage::disk('local')->assertExists($v2OriginalPath);
        Storage::disk('local')->assertExists($v2->files->last()->file_path);

        // 5. Spoofed file on edit fails 422 and cleans up orphan files
        $beforeFiles = Storage::disk('local')->allFiles('vault_documents');
        $badUpload = UploadedFile::fake()->createWithContent('bad-edit.pdf', 'not-a-pdf');
        $this->withSession($session)->post("/vault_hub/document/{$doc->id}/edit", [
            'vault_category_id' => $otherCat->id,
            'document_name' => 'SHOULD ROLLBACK EDIT',
            'issue_date' => $editedIssue,
            'is_lifetime' => '1',
            'additional_files' => [$badUpload],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(422);
        $this->assertSame($beforeFiles, Storage::disk('local')->allFiles('vault_documents'));
        $this->assertSame('UPDATED LEASE AGREEMENT', $doc->fresh()->title);

        // 6. RBAC: Read-Only SUB_ADMIN & unrelated SALES blocked (403) from editing
        $viewerSub = $this->createUser('SUB_ADMIN', ['permissions' => ['view_vault_hub_insurance', 'view_vault_hub_other_documents']]);
        $viewerHtml = $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->get('/sub_admin/vault-hub/other-documents')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringNotContainsString("cvOpenEditModal({$doc->id})", $viewerHtml);

        $this->withSession(['auth_user' => $viewerSub->toArray()])
            ->postJson("/sub_admin/vault-hub/document/{$doc->id}/edit", [
                'vault_category_id' => $otherCat->id,
                'document_name' => 'UNAUTHORIZED EDIT',
                'issue_date' => $editedIssue,
                'is_lifetime' => '1',
            ])->assertStatus(403);

        $salesUser = $this->createUser('SALES');
        $this->withSession(['auth_user' => $salesUser->toArray()])
            ->postJson("/vault_hub/document/{$doc->id}/edit", [
                'vault_category_id' => $otherCat->id,
                'document_name' => 'SALES UNAUTHORIZED EDIT',
                'issue_date' => $editedIssue,
                'is_lifetime' => '1',
            ])->assertStatus(403);
    }

    public function test_dropdown_history_shows_only_past_expired_or_archived_versions_not_current_active_version(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'History Dropdown Verifier']);
        $admin = $this->createUser('ADMIN', ['name' => 'Admin History Verifier']);
        $session = ['auth_user' => $vaultUser->toArray()];
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $today = VaultDocument::todayIst();

        // Upload V1 and renew to V2
        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'NIA EECO POLICY',
            'purchase_from' => 'NIA FROM KEYURBHAI',
            'transaction_date' => $today->copy()->subYear()->toDateString(),
            'issue_date' => $today->copy()->subYear()->toDateString(),
            'expiry_date' => $today->copy()->subDay()->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('N1759104_E_1.pdf', 'old1'),
        ])->assertStatus(201);

        $doc = VaultDocument::where('title', 'NIA EECO POLICY')->firstOrFail();

        $this->withSession($session)->postJson("/vault_hub/document/{$doc->id}/renew", [
            'document_name' => 'NIA EECO POLICY',
            'purchase_from' => 'NIA FROM KEYURBHAI',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addYear()->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('NIA-ECCO-CURRENT-2027.pdf', 'new2'),
        ])->assertStatus(200);

        foreach ([
            $this->withSession($session)->get('/vault_hub/insurance'),
            $this->withSession(['auth_user' => $admin->toArray()])->get('/admin/vault-management'),
        ] as $res) {
            $html = $res->assertStatus(200)->getContent();
            $this->assertStringContainsString('Previous History (Expired / Archived) (1)', $html);
            $startPos = strpos($html, "id=\"cv-expand-{$doc->id}\"");
            $this->assertNotFalse($startPos);
            $historyHeading = strpos($html, 'Previous History (Expired / Archived) (1)', $startPos);
            $this->assertNotFalse($historyHeading);
            $rowEndPos = strpos($html, '</tr>', $historyHeading);
            $this->assertNotFalse($rowEndPos);
            $slice = substr($html, $historyHeading, $rowEndPos - $historyHeading);

            // Must show past V1 in history and MUST NOT duplicate active V2 filename inside History
            $this->assertStringContainsString('N1759104_E_1.pdf', $slice);
            $this->assertStringContainsString('Expired / Renewed', $slice);
            $this->assertStringNotContainsString('NIA-ECCO-CURRENT-2027.pdf', $slice);
        }
    }

    public function test_permanent_documents_display_green_latest_status_badge_across_all_vault_pages(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Permanent Label Verifier']);
        $admin = $this->createUser('ADMIN', ['name' => 'Admin Permanent Verifier']);
        $session = ['auth_user' => $vaultUser->toArray()];

        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $otherCat = VaultCategory::where('slug', VaultDocument::VAULT_OTHER)->firstOrFail();
        $today = VaultDocument::todayIst();

        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $certCat->id,
            'document_name' => 'GST REGISTRATION CERTIFICATE',
            'purchase_from' => 'GST DEPARTMENT',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'is_lifetime' => '1',
            'payment_mode' => 'N/A (No Payment)',
            'document_file' => $this->fakeValidPdf('gst-perm.pdf', 'certperm'),
        ])->assertStatus(201);

        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $otherCat->id,
            'document_name' => 'PAN CARD',
            'purchase_from' => 'INCOME TAX DEPT',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'is_lifetime' => '1',
            'payment_mode' => 'N/A (No Payment)',
            'document_file' => $this->fakeValidPdf('pan-perm.pdf', 'otherperm'),
        ])->assertStatus(201);

        $certDoc = VaultDocument::where('title', 'GST REGISTRATION CERTIFICATE')->firstOrFail();
        $this->assertSame('PERMANENT', $certDoc->computed_status);
        $this->assertSame('Latest', $certDoc->computed_status_label);
        $this->assertSame('Latest', $certDoc->currentVersionRecord()->computed_status);

        $this->withSession($session)
            ->getJson("/vault_hub/document/{$certDoc->id}")
            ->assertStatus(200)
            ->assertJsonPath('document.computed_status', 'PERMANENT')
            ->assertJsonPath('document.computed_status_label', 'Latest')
            ->assertJsonPath('document.versions.0.version_status', 'Latest');

        foreach ([
            $this->withSession($session)->get('/vault_hub/certificates'),
            $this->withSession($session)->get('/vault_hub/other-documents'),
            $this->withSession($session)->get('/vault_hub/home'),
            $this->withSession(['auth_user' => $admin->toArray()])->get('/admin/vault-management'),
        ] as $res) {
            $html = $res->assertStatus(200)->getContent();
            $this->assertStringContainsString('<span class="cv-badge cv-badge-active">Latest</span>', $html);
            $this->assertStringNotContainsString('>Permanent</span>', $html);
            $this->assertStringContainsString('No Expiry (Permanent)', $html);
        }

        // Preserve Permanent Docs card and Permanent filter tab on Certificates & Licenses
        $certHtml = $this->withSession($session)->get('/vault_hub/certificates?status=permanent')->assertStatus(200)->getContent();
        $this->assertStringContainsString('Permanent Docs', $certHtml);
        $this->assertStringContainsString('GST REGISTRATION CERTIFICATE', $certHtml);
        $this->assertStringContainsString('<span class="cv-badge cv-badge-active">Latest</span>', $certHtml);
    }

    public function test_all_vault_hub_pages_and_admin_vault_management_render_full_width(): void
    {
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Full Width Verifier']);
        $admin = $this->createUser('ADMIN', ['name' => 'Admin Full Width Verifier']);
        $session = ['auth_user' => $vaultUser->toArray()];

        foreach ([
            '/vault_hub/home',
            '/vault_hub/certificates',
            '/vault_hub/insurance',
            '/vault_hub/other-documents',
        ] as $uri) {
            $html = $this->withSession($session)->get($uri)->assertStatus(200)->getContent();
            $this->assertMatchesRegularExpression('/\.cv-content\s*\{[^}]*max-width:\s*none;/s', $html, "Expected full-width .cv-content on {$uri}");
            $this->assertStringNotContainsString('max-width: 1440px;', $html, "Did not expect 1440px cap on {$uri}");
        }

        $adminHtml = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/vault-management')
            ->assertStatus(200)
            ->getContent();
        $this->assertMatchesRegularExpression('/\.vm-page\s*\{[^}]*max-width:\s*none;/s', $adminHtml);
        $this->assertStringNotContainsString('max-width: 1480px;', $adminHtml);
    }

    public function test_expiring_soon_badge_countdown_and_date_use_red_font_with_soft_yellow_background(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Expiring Red Font Verifier']);
        $admin = $this->createUser('ADMIN', ['name' => 'Admin Expiring Font Verifier']);
        $session = ['auth_user' => $vaultUser->toArray()];

        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $today = VaultDocument::todayIst();

        $this->withSession($session)->postJson('/vault_hub/upload', [
            'vault_category_id' => $certCat->id,
            'document_name' => 'FACTORY LICENSE 7D',
            'purchase_from' => 'LABOUR COMMISSIONER',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->copy()->subYear()->toDateString(),
            'expiry_date' => $today->copy()->addDays(7)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('factory-7d.pdf', 'exp7d'),
        ])->assertStatus(201);

        $doc = VaultDocument::where('title', 'FACTORY LICENSE 7D')->firstOrFail();
        $this->assertSame('EXPIRING_SOON', $doc->computed_status);
        $this->assertSame('#FEF3C7', $doc->urgency_colors['bg']);
        $this->assertSame('#DC2626', $doc->urgency_colors['text']);

        $certHtml = $this->withSession($session)
            ->get('/vault_hub/certificates')
            ->assertStatus(200)
            ->getContent();

        $this->assertStringContainsString('7 days left', $certHtml);
        $this->assertStringContainsString('color:#DC2626;', $certHtml);
        $this->assertMatchesRegularExpression('/\.cv-badge-expiring\s*\{\s*background:\s*var\(--cv-amber-bg\);\s*color:\s*var\(--cv-red\);/s', $certHtml);
        $this->assertMatchesRegularExpression('/\.cv-countdown-pill\.is-warn\s*\{[^}]*background:\s*var\(--cv-amber-bg\);\s*color:\s*var\(--cv-red\);/s', $certHtml);

        $adminHtml = $this->withSession(['auth_user' => $admin->toArray()])
            ->get('/admin/vault-management')
            ->assertStatus(200)
            ->getContent();

        $this->assertStringContainsString('7 days left', $adminHtml);
        $this->assertMatchesRegularExpression('/\.cv-badge-expiring\s*\{[^}]*background:\s*var\(--cv-amber-pill\);\s*color:\s*#DC2626\s*!important;/s', $adminHtml);
        $this->assertMatchesRegularExpression('/\.vm-countdown-pill\.is-warn\s*\{[^}]*background:\s*var\(--cv-amber-pill\);\s*color:\s*#DC2626\s*!important;/s', $adminHtml);
        $this->assertMatchesRegularExpression('/\.vm-date-expiry\.is-warn\s*\{[^}]*color:\s*#DC2626\s*!important;/s', $adminHtml);
    }

    public function test_vault_hub_removes_monitoring_and_restricts_to_admin_while_admin_vault_management_includes_full_notifications_and_activity_log(): void
    {
        Storage::fake('local');
        $vaultUser = $this->createUser('VAULT_HUB', ['name' => 'Vault Only Operator', 'username' => 'vault_no_mon']);
        $admin = $this->createUser('ADMIN', ['name' => 'Root Vault Admin', 'username' => 'vault_mon_admin']);
        $multiUser = $this->createUser('MULTI_USER', [
            'username' => 'multi_mon_blocked',
            'permissions' => ['view_vault_hub_home', 'view_vault_hub_notifications', 'view_vault_hub_activity_log'],
        ]);

        $certCat = VaultCategory::where('slug', VaultDocument::VAULT_CERTIFICATES)->firstOrFail();
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $today = VaultDocument::todayIst();

        $vaultSession = ['auth_user' => $vaultUser->toArray()];

        // Upload an expired insurance policy + active certificate as VAULT_HUB user (generates upload logs & expiry notifications)
        $this->withSession($vaultSession)->postJson('/vault_hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'BOILER INSURANCE 2026',
            'purchase_from' => 'NEW INDIA ASSURANCE',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->copy()->subYear()->toDateString(),
            'expiry_date' => $today->copy()->subDays(3)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('boiler-ins.pdf', 'bins'),
        ])->assertStatus(201);

        $this->withSession($vaultSession)->postJson('/vault_hub/upload', [
            'vault_category_id' => $certCat->id,
            'document_name' => 'ISO COMPLIANCE CERT',
            'purchase_from' => 'TUV INDIA',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'is_lifetime' => '1',
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('iso-cert.pdf', 'iso1'),
        ])->assertStatus(201);

        // 1. /vault_hub/* sidebar & topbar have NO Monitoring section, NO bell icon, NO notifications/activity links
        foreach (['/vault_hub/home', '/vault_hub/certificates', '/vault_hub/insurance', '/vault_hub/other-documents'] as $uri) {
            $vhHtml = $this->withSession($vaultSession)->get($uri)->assertStatus(200)->getContent();
            $this->assertSame(4, substr_count($vhHtml, 'class="cv-nav-link'), "Expected 4 sidebar links on {$uri}");
            $this->assertStringNotContainsString('<div class="cv-nav-group-label">Monitoring</div>', $vhHtml);
            $this->assertStringNotContainsString('/vault_hub/notifications', $vhHtml);
            $this->assertStringNotContainsString('/vault_hub/activity-log', $vhHtml);
            $this->assertStringNotContainsString('id="cv-header-notif-badge"', $vhHtml);
            $this->assertStringNotContainsString('All Alerts', $vhHtml);
        }

        // 2. Direct /vault_hub/notifications* and /vault_hub/activity-log blocked for VAULT_HUB and non-ADMIN users, allowed for ADMIN
        $this->withSession($vaultSession)->get('/vault_hub/notifications')->assertStatus(403);
        $this->withSession($vaultSession)->get('/vault_hub/activity-log')->assertStatus(403);
        $this->withSession($vaultSession)->postJson('/vault_hub/notifications/read-all')->assertStatus(403);
        $this->withSession(['auth_user' => array_merge($multiUser->toArray(), ['login_slug' => 'multi_user'])])
            ->get('/vault_hub/notifications')->assertStatus(403);
        $this->withSession(['auth_user' => array_merge($multiUser->toArray(), ['login_slug' => 'multi_user'])])
            ->get('/vault_hub/activity-log')->assertStatus(403);
        $this->withSession(['auth_user' => $admin->toArray()])->get('/vault_hub/notifications')->assertStatus(200);
        $this->withSession(['auth_user' => $admin->toArray()])->get('/vault_hub/activity-log')->assertStatus(200);

        // 3. /admin/vault-management renders BOTH full Notifications & Expiry Milestones and full Activity Log
        $adminSession = ['auth_user' => $admin->toArray()];
        $vmHtml = $this->withSession($adminSession)->get('/admin/vault-management')->assertStatus(200)->getContent();

        $this->assertStringContainsString('id="section-notifications"', $vmHtml);
        $this->assertStringContainsString('id="section-activity-log"', $vmHtml);
        $this->assertStringContainsString('Notifications &amp; Expiry Milestones', $vmHtml);
        $this->assertStringContainsString('Vault Activity Log', $vmHtml);
        $this->assertStringContainsString('Expiring Soon (', $vmHtml);
        $this->assertStringContainsString('Expired (', $vmHtml);
        $this->assertStringContainsString('New Uploads (', $vmHtml);
        $this->assertStringContainsString('Mark All as Read', $vmHtml);
        $this->assertStringContainsString('vmMarkNotificationRead(', $vmHtml);
        $this->assertStringContainsString('name="notif_search"', $vmHtml);
        $this->assertStringContainsString('name="notif_read"', $vmHtml);
        $this->assertStringContainsString('name="act_from"', $vmHtml);
        $this->assertStringContainsString('name="act_to"', $vmHtml);
        $this->assertStringContainsString('name="act_user"', $vmHtml);
        $this->assertStringContainsString('name="act_type"', $vmHtml);
        $this->assertStringContainsString('name="act_cat"', $vmHtml);
        $this->assertStringContainsString('name="act_search"', $vmHtml);
        $this->assertStringContainsString('BOILER INSURANCE 2026', $vmHtml);
        $this->assertStringContainsString('ISO COMPLIANCE CERT', $vmHtml);
        $this->assertStringContainsString('Vault Only Operator', $vmHtml);

        // 4. Notifications & Activity Log filters inside /admin/vault-management isolate records accurately
        $notifFiltered = $this->withSession($adminSession)
            ->get('/admin/vault-management?notif_type=EXPIRED&notif_read=unread')
            ->assertStatus(200)
            ->getContent();
        $notifSectionPos = strpos($notifFiltered, 'id="section-notifications"');
        $actSectionPos = strpos($notifFiltered, 'id="section-activity-log"');
        $this->assertNotFalse($notifSectionPos);
        $this->assertNotFalse($actSectionPos);
        $notifSlice = substr($notifFiltered, $notifSectionPos, $actSectionPos - $notifSectionPos);
        $this->assertStringContainsString('BOILER INSURANCE 2026', $notifSlice);
        $this->assertStringNotContainsString('ISO COMPLIANCE CERT', $notifSlice);

        $actFiltered = $this->withSession($adminSession)
            ->get('/admin/vault-management?act_type=DOCUMENT_UPLOADED&act_cat=' . $certCat->id)
            ->assertStatus(200)
            ->getContent();
        $actPos2 = strpos($actFiltered, 'id="section-activity-log"');
        $this->assertNotFalse($actPos2);
        $actSlice = substr($actFiltered, $actPos2);
        $this->assertStringContainsString('ISO COMPLIANCE CERT', $actSlice);
        $this->assertStringNotContainsString('BOILER INSURANCE 2026', $actSlice);

        // 5. Admin marks notifications read via /admin/vault-hub/notifications/* and /admin/vault-management reflects 0 unread
        $notifRow = VaultNotification::where('document_name', 'BOILER INSURANCE 2026')->where('is_resolved', false)->firstOrFail();
        $this->withSession($adminSession)
            ->postJson("/admin/vault-hub/notifications/{$notifRow->id}/read")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->withSession($adminSession)
            ->postJson('/admin/vault-hub/notifications/read-all')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'unread_count' => 0]);

        $afterReadHtml = $this->withSession($adminSession)->get('/admin/vault-management')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('Mark All as Read', $afterReadHtml);
    }

    public function test_admin_sidebar_vault_dropdown_shows_all_pages_inside_admin_layout_and_admin_popups_work_end_to_end(): void
    {
        Storage::fake('local');
        $admin = $this->createUser('ADMIN', ['name' => 'Admin Dropdown Verifier', 'username' => 'admin_vault_dd']);
        $insCat = VaultCategory::where('slug', VaultDocument::VAULT_INSURANCE)->firstOrFail();
        $today = VaultDocument::todayIst();
        $adminSession = ['auth_user' => $admin->toArray()];

        // 1. Admin sidebar turns Vault Management into an auto-open dropdown showing all 7 Vault pages inside Admin layout
        $adminVaultUrls = [
            '/admin/vault-management' => 'All-in-One Overview',
            '/admin/vault-hub/home' => 'Dashboard',
            '/admin/vault-hub/certificates' => 'Certificates &amp; Licenses',
            '/admin/vault-hub/insurance' => 'Insurance',
            '/admin/vault-hub/other-documents' => 'Other Documents',
            '/admin/vault-hub/notifications' => 'Notifications',
            '/admin/vault-hub/activity-log' => 'Activity Log',
        ];

        foreach ($adminVaultUrls as $url => $expectedLabel) {
            $html = $this->withSession($adminSession)->get($url)->assertStatus(200)->getContent();
            $this->assertStringContainsString('id="admin-sidebar"', $html, "Expected Admin sidebar on {$url}");
            $this->assertStringContainsString('id="vault-mgmt-toggle"', $html, "Expected Vault Management accordion toggle on {$url}");
            $this->assertStringContainsString('id="vault-mgmt-submenu"', $html, "Expected Vault Management dropdown submenu on {$url}");
            $this->assertStringContainsString('All-in-One Overview', $html);
            $this->assertStringContainsString('/admin/vault-hub/home', $html);
            $this->assertStringContainsString('/admin/vault-hub/certificates', $html);
            $this->assertStringContainsString('/admin/vault-hub/insurance', $html);
            $this->assertStringContainsString('/admin/vault-hub/other-documents', $html);
            $this->assertStringContainsString('/admin/vault-hub/notifications', $html);
            $this->assertStringContainsString('/admin/vault-hub/activity-log', $html);
            $this->assertStringNotContainsString('class="cv-sidebar"', $html, "Should not swap out Admin sidebar for standalone cv-sidebar on {$url}");
        }

        // 2. /admin/vault-management renders all popup modals and triggers for Admin (Upload, Edit, Renew, Update, Add Media, Stop, Preview)
        $vmHtml = $this->withSession($adminSession)->get('/admin/vault-management')->assertStatus(200)->getContent();
        foreach (['cv-upload-modal', 'cv-version-modal', 'cv-renew-modal', 'cv-stop-modal', 'cv-add-media-modal', 'cv-edit-modal', 'cv-preview-modal'] as $modalId) {
            $this->assertStringContainsString("id=\"{$modalId}\"", $vmHtml);
        }

        // 3. Admin executes real Upload, Edit, Renew, Stop & Resume via Admin endpoints
        $upRes = $this->withSession($adminSession)->postJson('/admin/vault-hub/upload', [
            'vault_category_id' => $insCat->id,
            'document_name' => 'ADMIN TRUCK POLICY',
            'purchase_from' => 'ICICI LOMBARD',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->copy()->subMonths(11)->toDateString(),
            'expiry_date' => $today->copy()->addDays(5)->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('admin-truck-v1.pdf', 'admv1'),
        ])->assertStatus(201)->assertJson(['success' => true]);
        $docId = (int) $upRes->json('document.id');

        $this->withSession($adminSession)->postJson("/admin/vault-hub/document/{$docId}/edit", [
            'vault_category_id' => $insCat->id,
            'document_name' => 'ADMIN TRUCK POLICY UPDATED',
            'purchase_from' => 'ICICI LOMBARD',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->copy()->subMonths(11)->toDateString(),
            'expiry_date' => $today->copy()->addDays(6)->toDateString(),
            'payment_mode' => 'Bank',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->withSession($adminSession)->postJson("/admin/vault-hub/document/{$docId}/renew", [
            'document_name' => 'ADMIN TRUCK POLICY UPDATED',
            'purchase_from' => 'ICICI LOMBARD',
            'transaction_date' => $today->toDateString(),
            'issue_date' => $today->toDateString(),
            'expiry_date' => $today->copy()->addYear()->toDateString(),
            'payment_mode' => 'Bank',
            'document_file' => $this->fakeValidPdf('admin-truck-v2.pdf', 'admv2'),
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->withSession($adminSession)->postJson("/admin/vault-hub/document/{$docId}/stop", [
            'reason' => 'Vehicle sold',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->withSession($adminSession)->postJson("/admin/vault-hub/document/{$docId}/resume")
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_admin_sidebar_places_notifications_and_activity_logs_at_bottom(): void
    {
        $admin = $this->createUser('ADMIN', ['name' => 'Admin Sidebar Order User', 'username' => 'admin_sidebar_order']);
        $adminSession = ['auth_user' => $admin->toArray()];

        foreach (['/admin/home', '/admin/vault-management'] as $url) {
            $html = $this->withSession($adminSession)->get($url)->assertStatus(200)->getContent();

            $sidebarStart = strpos($html, 'id="admin-sidebar"');
            $logoutStart = strpos($html, 'id="admin-logout-form"');
            $this->assertNotFalse($sidebarStart, "Sidebar missing on {$url}");
            $this->assertNotFalse($logoutStart, "Logout form missing on {$url}");

            $sidebarHtml = substr($html, $sidebarStart, $logoutStart - $sidebarStart);

            $cashierPos = strpos($sidebarHtml, '/admin/cashier-overview');
            $vaultPos = strpos($sidebarHtml, 'id="vault-mgmt-toggle"');
            $attPos = strpos($sidebarHtml, 'id="att-toggle"');
            $notifPos = strpos($sidebarHtml, 'href="' . url('/admin/notifications') . '"');
            $logsPos = strpos($sidebarHtml, 'href="' . url('/admin/logs') . '"');

            $this->assertNotFalse($cashierPos);
            $this->assertNotFalse($vaultPos);
            $this->assertNotFalse($attPos);
            $this->assertNotFalse($notifPos);
            $this->assertNotFalse($logsPos);

            $this->assertGreaterThan($cashierPos, $vaultPos, "Vault Management should follow Cashier Overview on {$url}");
            $this->assertGreaterThan($vaultPos, $attPos, "Attendance & HR should follow Vault Management on {$url}");
            $this->assertGreaterThan($attPos, $notifPos, "Notifications should sit below Attendance & HR at sidebar bottom on {$url}");
            $this->assertGreaterThan($notifPos, $logsPos, "Activity Logs should sit below Notifications at sidebar bottom on {$url}");
        }
    }
}
