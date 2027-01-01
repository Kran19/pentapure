<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VaultActivityLog;
use App\Models\VaultCategory;
use App\Models\VaultDocument;
use App\Models\VaultDocumentFile;
use App\Models\VaultDocumentRenewal;
use App\Models\VaultDocumentVersion;
use App\Models\VaultNotification;
use App\Services\VaultActivityService;
use App\Services\VaultFileService;
use App\Services\VaultNotificationService;
use App\Services\VaultReminderService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VaultHubController extends Controller
{
    public function __construct(
        protected VaultFileService $fileService,
        protected VaultNotificationService $notificationService,
        protected VaultActivityService $activityService,
        protected VaultReminderService $reminderService,
    ) {
    }

    protected function authUser(): array
    {
        return session('auth_user') ?? [];
    }

    protected function resolveBasePath(Request $request): string
    {
        $seg1 = (string) ($request->segment(1) === 'public' ? $request->segment(2) : $request->segment(1));

        if ($seg1 === '') {
            $seg1 = strtolower((string) ($this->authUser()['login_slug'] ?? 'vault_hub'));
        }

        if (str_starts_with(strtolower($seg1), 'vault_hub')) {
            return '/' . $seg1;
        }

        return '/' . $seg1 . '/vault-hub';
    }

    protected function assertMonitoringAccess(Request $request): void
    {
        $role = strtoupper((string) ($this->authUser()['role'] ?? ''));
        $seg1 = strtolower((string) ($request->segment(1) === 'public' ? $request->segment(2) : $request->segment(1)));

        if ($role === 'VAULT_HUB' || (str_starts_with($seg1, 'vault_hub') && $role !== 'ADMIN')) {
            abort(403, 'Unauthorized. Vault Monitoring is available in Admin Vault Management only.');
        }
    }

    /**
     * Enforce per-category Vault permission so a user with Insurance-only cannot inspect, upload into,
     * edit, renew, stop, resume, delete, or stream Certificates / Other Documents by ID tampering.
     */
    protected function assertVaultCategoryAccess(?VaultCategory $category, bool $requireWrite = false): void
    {
        $user = $this->authUser();
        $role = strtoupper((string) ($user['role'] ?? ''));
        if ($role === 'ADMIN') {
            return;
        }

        $rawPerms = $user['permissions'] ?? [];
        if (is_string($rawPerms)) {
            $rawPerms = json_decode($rawPerms, true) ?: [];
        }
        $perms = array_map(fn ($p) => strtolower(trim((string) $p)), is_array($rawPerms) ? $rawPerms : []);

        if (in_array('can_manage', $perms, true)) {
            return;
        }

        if ($role === 'VAULT_HUB' && empty($perms)) {
            return;
        }

        $slug = strtolower((string) ($category?->slug ?? ''));
        $keys = match ($slug) {
            VaultDocument::VAULT_CERTIFICATES => ['vault_hub_certificates', 'vault_hub_documents', 'vault_hub_home', 'admin_company_vault'],
            VaultDocument::VAULT_INSURANCE => ['vault_hub_insurance', 'vault_hub_documents', 'vault_hub_home', 'admin_company_vault'],
            VaultDocument::VAULT_OTHER => ['vault_hub_other_documents', 'vault_hub_documents', 'vault_hub_home', 'admin_company_vault'],
            default => ['vault_hub_documents', 'vault_hub_home', 'admin_company_vault'],
        };

        $hasGranular = false;
        foreach ($perms as $p) {
            if (str_starts_with($p, 'view_') || str_starts_with($p, 'edit_')) {
                $hasGranular = true;
                break;
            }
        }

        foreach ($keys as $k) {
            if (
                in_array('edit_' . $k, $perms, true)
                || in_array('edit_module_' . $k, $perms, true)
                || (!$hasGranular && (in_array($k, $perms, true) || in_array('module_' . $k, $perms, true)))
            ) {
                return;
            }
            if (
                !$requireWrite && (
                    in_array('view_' . $k, $perms, true)
                    || in_array('module_' . $k, $perms, true)
                    || in_array($k, $perms, true)
                )
            ) {
                return;
            }
        }

        abort(403, 'Unauthorized. You do not have permission for this Company Vault category.');
    }

    protected function resolveIdParam($param1 = null, $param2 = null): int
    {
        $routeId = request()->route('id');
        if ($routeId !== null && is_numeric($routeId)) {
            return (int) $routeId;
        }
        if ($param2 !== null && is_numeric($param2)) {
            return (int) $param2;
        }
        if ($param1 !== null && is_numeric($param1)) {
            return (int) $param1;
        }

        abort(404, 'Record not found.');
    }

    protected function canonicalCategories()
    {
        $order = [
            VaultDocument::VAULT_CERTIFICATES => 1,
            VaultDocument::VAULT_INSURANCE => 2,
            VaultDocument::VAULT_OTHER => 3,
        ];

        return VaultCategory::where('is_active', true)
            ->whereIn('slug', array_keys($order))
            ->get()
            ->sortBy(fn ($c) => $order[$c->slug] ?? 99)
            ->values();
    }

    protected function vaultDocRelations(bool $withCreator = true): array
    {
        $rels = ['category', 'versions.uploader'];
        if (VaultDocument::hasFilesTable()) {
            $rels[] = 'versions.files';
        }
        if ($withCreator) {
            $rels[] = 'creator';
            $rels[] = 'stoppedByUser';
        }

        return $rels;
    }

    /**
     * Collects primary `document_file` + optional `additional_files[]` (or `media_files[]`) into a single batch
     * and validates/stores them atomically via VaultFileService.
     *
     * @return array<int, array{path:string,original_name:string,mime:string,size:int,checksum:string}>
     */
    protected function storeIncomingVaultFiles(Request $request, array $arrayFieldNames = ['additional_files']): array
    {
        $entries = [];

        if ($request->hasFile('document_file')) {
            $primary = $request->file('document_file');
            if (is_array($primary)) {
                foreach ($primary as $idx => $file) {
                    if ($file instanceof \Illuminate\Http\UploadedFile) {
                        $entries[] = ['file' => $file, 'field' => $idx === 0 ? 'document_file' : "document_file.{$idx}"];
                    }
                }
            } elseif ($primary instanceof \Illuminate\Http\UploadedFile) {
                $entries[] = ['file' => $primary, 'field' => 'document_file'];
            }
        }

        foreach ($arrayFieldNames as $fieldName) {
            if ($request->hasFile($fieldName)) {
                $extra = $request->file($fieldName);
                $extraList = is_array($extra) ? $extra : [$extra];
                foreach ($extraList as $idx => $file) {
                    if ($file instanceof \Illuminate\Http\UploadedFile) {
                        $entries[] = ['file' => $file, 'field' => "{$fieldName}.{$idx}"];
                    }
                }
            }
        }

        if (count($entries) > 10) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'additional_files' => ['You can upload at most 10 files in a single submission.'],
            ]);
        }

        if (empty($entries)) {
            return [];
        }

        return $this->fileService->storeBatch($entries);
    }

    /**
     * Persist stored file metadata rows in `vault_document_files` when the table is migrated.
     *
     * @param  array<int, array{path:string,original_name:string,mime:string,size:int,checksum:string}>  $storedFiles
     * @return array<int, VaultDocumentFile>
     */
    protected function persistVersionFiles(
        VaultDocument $doc,
        VaultDocumentVersion $version,
        array $storedFiles,
        ?int $userId,
        int $startSortOrder = 1
    ): array {
        if (empty($storedFiles) || ! VaultDocument::hasFilesTable()) {
            return [];
        }

        $created = [];
        $order = $startSortOrder;
        foreach ($storedFiles as $meta) {
            $created[] = VaultDocumentFile::create([
                'vault_document_id' => $doc->id,
                'vault_document_version_id' => $version->id,
                'sort_order' => $order++,
                'file_path' => $meta['path'],
                'file_original_name' => $meta['original_name'],
                'file_mime' => $meta['mime'],
                'file_size' => $meta['size'],
                'file_checksum' => $meta['checksum'],
                'uploaded_by' => $userId,
            ]);
        }

        return $created;
    }

    protected function applySearchFilter(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $like = '%' . $search . '%';
        $query->where(function ($q) use ($like) {
            $q->where('title', 'like', $like)
                ->orWhere('document_number', 'like', $like)
                ->orWhere('purchase_from', 'like', $like)
                ->orWhere('issuing_authority', 'like', $like)
                ->orWhere('holder_or_department', 'like', $like)
                ->orWhere('payment_mode', 'like', $like)
                ->orWhere('notes', 'like', $like)
                ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like));
        });
    }

    protected function applyStatusFilter(Builder $query, string $statusFilter): void
    {
        match (strtolower(trim($statusFilter))) {
            'permanent', 'lifetime' => $query->lifetimeOnly(),
            'active', 'valid' => $query->validOnly(),
            'expiring_soon', 'expiring' => $query->expiringSoon(),
            'expired' => $query->expired(),
            'stopped' => $query->stoppedOnly(),
            'needs_attention' => $query->needsAttention(),
            default => $query->notArchived(),
        };
    }

    /**
     * ADMIN 1-PAGE VAULT MANAGEMENT (All Vault Sections + Red Expired Highlighting Inside Admin Layout)
     */
    public function adminManagement(Request $request)
    {
        $this->notificationService->syncExpiryMilestones();

        $user = $this->authUser();
        $isAdmin = strtoupper((string) ($user['role'] ?? '')) === 'ADMIN';
        $rawPerms = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
        $perms = array_map(fn ($p) => strtolower((string) $p), $rawPerms);
        $hasGranular = false;
        foreach ($perms as $p) {
            if (str_starts_with($p, 'view_') || str_starts_with($p, 'edit_')) {
                $hasGranular = true;
                break;
            }
        }
        $hasEditKey = function (array $keys) use ($isAdmin, $perms, $hasGranular): bool {
            if ($isAdmin || in_array('can_manage', $perms, true)) {
                return true;
            }
            foreach ($keys as $k) {
                if (
                    in_array('edit_' . $k, $perms, true)
                    || in_array('edit_module_' . $k, $perms, true)
                    || (!$hasGranular && (in_array($k, $perms, true) || in_array('module_' . $k, $perms, true)))
                ) {
                    return true;
                }
            }
            return false;
        };
        $hasViewKey = function (array $keys) use ($hasEditKey, $perms): bool {
            if ($hasEditKey($keys)) {
                return true;
            }
            foreach ($keys as $k) {
                if (
                    in_array('view_' . $k, $perms, true)
                    || in_array('view_module_' . $k, $perms, true)
                    || in_array('module_' . $k, $perms, true)
                    || in_array($k, $perms, true)
                ) {
                    return true;
                }
            }
            return false;
        };

        $fullVaultKeys = ['vault_hub_home', 'vault_hub_documents', 'admin_company_vault'];
        $sectionPerms = [
            'insurance'     => [
                'view' => $hasViewKey(array_merge(['vault_hub_insurance'], $fullVaultKeys)),
                'edit' => $hasEditKey(array_merge(['vault_hub_insurance'], $fullVaultKeys)),
            ],
            'certificates'  => [
                'view' => $hasViewKey(array_merge(['vault_hub_certificates'], $fullVaultKeys)),
                'edit' => $hasEditKey(array_merge(['vault_hub_certificates'], $fullVaultKeys)),
            ],
            'other'         => [
                'view' => $hasViewKey(array_merge(['vault_hub_other_documents'], $fullVaultKeys)),
                'edit' => $hasEditKey(array_merge(['vault_hub_other_documents'], $fullVaultKeys)),
            ],
            'notifications' => [
                'view' => $hasViewKey(array_merge(['vault_hub_notifications', 'vault_hub_reminders'], $fullVaultKeys)),
                'edit' => $hasEditKey(array_merge(['vault_hub_notifications', 'vault_hub_reminders'], $fullVaultKeys)),
            ],
            'activity'      => [
                'view' => $hasViewKey(array_merge(['vault_hub_activity_log'], $fullVaultKeys)),
                'edit' => false,
            ],
        ];

        $allowedSlugs = [];
        if ($sectionPerms['insurance']['view']) {
            $allowedSlugs[] = VaultDocument::VAULT_INSURANCE;
        }
        if ($sectionPerms['certificates']['view']) {
            $allowedSlugs[] = VaultDocument::VAULT_CERTIFICATES;
        }
        if ($sectionPerms['other']['view']) {
            $allowedSlugs[] = VaultDocument::VAULT_OTHER;
        }

        $scopeAllowed = function (Builder $q) use ($allowedSlugs): Builder {
            if (empty($allowedSlugs)) {
                return $q->whereRaw('1 = 0');
            }
            return $q->whereHas('category', fn ($cq) => $cq->whereIn('slug', $allowedSlugs));
        };

        $basePath = $this->resolveBasePath($request);
        $seg1 = (string) ($request->segment(1) === 'public' ? $request->segment(2) : $request->segment(1));
        if ($seg1 === '') {
            $seg1 = strtolower((string) ($user['login_slug'] ?? 'admin'));
        }
        $managementUrl = '/' . $seg1 . '/vault-management';

        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $categories = $this->canonicalCategories()
            ->filter(fn ($c) => in_array($c->slug, $allowedSlugs, true))
            ->values();
        $catBySlug = $categories->keyBy('slug');

        // Live database KPIs across permitted vaults
        $kpis = [
            'totalDocuments'     => $scopeAllowed(VaultDocument::notArchived())->count(),
            'expiredDocuments'   => $scopeAllowed(VaultDocument::expired())->count(),
            'expiringIn15Days'   => $scopeAllowed(VaultDocument::expiringInDays(VaultDocument::EXPIRING_SOON_DAYS))->count(),
            'activeDocuments'    => $scopeAllowed(VaultDocument::validOnly())->count(),
            'permanentDocuments' => $scopeAllowed(VaultDocument::lifetimeOnly())->count(),
            'stoppedDocuments'   => $scopeAllowed(VaultDocument::stoppedOnly())->count(),
            'uploadedThisMonth'  => $scopeAllowed(VaultDocument::uploadedThisMonth())->count(),
        ];

        // Urgent Expired + Expiring Soon (<= 15 days), Expired sorted first
        $todayStr = VaultDocument::todayIst()->toDateString();
        $remQuery = $scopeAllowed(
            VaultDocument::with(['category', 'versions.uploader'])
                ->needsAttention(VaultDocument::EXPIRING_SOON_DAYS)
        );
        if ($search !== '') {
            $this->applySearchFilter($remQuery, $search);
        }
        $urgentDocuments = in_array(strtolower($statusFilter), ['permanent', 'lifetime', 'active', 'valid', 'stopped'], true)
            ? collect()
            : $remQuery
                ->orderByRaw("CASE WHEN expiry_date < ? THEN 0 ELSE 1 END ASC", [$todayStr])
                ->orderBy('expiry_date', 'asc')
                ->limit(25)
                ->get();

        // Build each dedicated vault section with Expired rows prioritized at the top
        $buildSection = function (string $slug, string $pageParam, bool $allowed) use ($search, $statusFilter, $todayStr) {
            if (!$allowed) {
                return null;
            }
            $baseQuery = VaultDocument::with($this->vaultDocRelations(true))
                ->inVault($slug)
                ->notArchived();

            if ($statusFilter !== '') {
                $this->applyStatusFilter($baseQuery, $statusFilter);
            }
            $this->applySearchFilter($baseQuery, $search);

            $docs = $baseQuery
                ->orderByRaw("CASE
                    WHEN status = 'STOPPED' THEN 4
                    WHEN is_lifetime = 1 OR expiry_date IS NULL THEN 3
                    WHEN expiry_date < ? THEN 0
                    WHEN expiry_date <= ? THEN 1
                    ELSE 2
                END ASC", [$todayStr, VaultDocument::todayIst()->addDays(VaultDocument::EXPIRING_SOON_DAYS)->toDateString()])
                ->orderBy('expiry_date', 'asc')
                ->orderByDesc('updated_at')
                ->paginate(15, ['*'], $pageParam)
                ->withQueryString();

            return [
                'documents'     => $docs,
                'totalAll'      => VaultDocument::inVault($slug)->notArchived()->count(),
                'expiredCount'  => VaultDocument::inVault($slug)->expired()->count(),
                'expiringCount' => VaultDocument::inVault($slug)->expiringInDays(VaultDocument::EXPIRING_SOON_DAYS)->count(),
            ];
        };

        $insuranceSection    = $buildSection(VaultDocument::VAULT_INSURANCE, 'ins_page', $sectionPerms['insurance']['view']);
        $certificatesSection = $buildSection(VaultDocument::VAULT_CERTIFICATES, 'cert_page', $sectionPerms['certificates']['view']);
        $otherSection        = $buildSection(VaultDocument::VAULT_OTHER, 'other_page', $sectionPerms['other']['view']);

        $authUserId = isset($user['id']) ? (int) $user['id'] : null;

        // Full Notifications & Expiry Milestones query (paginated & filterable inside Admin Vault Management)
        $notifType = strtoupper(trim((string) $request->query('notif_type', '')));
        $notifRead = strtolower(trim((string) $request->query('notif_read', '')));
        $notifSearch = trim((string) $request->query('notif_search', ''));
        $effectiveNotifSearch = $notifSearch !== '' ? $notifSearch : $search;

        $notifCounts = [
            'all'           => 0,
            'expiring_soon' => 0,
            'expired'       => 0,
            'new_upload'    => 0,
            'updated'       => 0,
            'renewed'       => 0,
            'unread'        => 0,
        ];

        $notificationsFeed = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15, 1, [
            'path' => $request->url(),
            'pageName' => 'notif_page',
        ]);

        if ($sectionPerms['notifications']['view']) {
            $notifQuery = VaultNotification::with(['document.category', 'document.versions'])
                ->where('is_resolved', false);

            if (in_array($notifType, [
                VaultNotification::TYPE_EXPIRING_SOON,
                VaultNotification::TYPE_EXPIRED,
                VaultNotification::TYPE_NEW_UPLOAD,
                VaultNotification::TYPE_UPDATED,
                VaultNotification::TYPE_RENEWED,
            ], true)) {
                $notifQuery->where('type', $notifType);
            }

            if ($authUserId) {
                if ($notifRead === 'unread') {
                    $notifQuery->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $authUserId));
                } elseif ($notifRead === 'read') {
                    $notifQuery->whereHas('reads', fn ($q) => $q->where('user_id', $authUserId));
                }
            }

            if ($effectiveNotifSearch !== '') {
                $like = '%' . $effectiveNotifSearch . '%';
                $notifQuery->where(function (Builder $sub) use ($like) {
                    $sub->where('title', 'like', $like)
                        ->orWhere('document_name', 'like', $like)
                        ->orWhere('category_name', 'like', $like)
                        ->orWhere('message', 'like', $like)
                        ->orWhereHas('document', fn ($dq) => $dq->where('title', 'like', $like));
                });
            }

            $notificationsFeed = $notifQuery
                ->orderByRaw("CASE priority WHEN 'CRITICAL' THEN 1 WHEN 'HIGH' THEN 2 WHEN 'MEDIUM' THEN 3 ELSE 4 END ASC")
                ->orderByDesc('created_at')
                ->paginate(15, ['*'], 'notif_page')
                ->withQueryString();

            $notifCounts = [
                'all'           => VaultNotification::where('is_resolved', false)->count(),
                'expiring_soon' => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_EXPIRING_SOON)->count(),
                'expired'       => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_EXPIRED)->count(),
                'new_upload'    => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_NEW_UPLOAD)->count(),
                'updated'       => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_UPDATED)->count(),
                'renewed'       => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_RENEWED)->count(),
                'unread'        => $this->notificationService->unreadCountForUser($authUserId),
            ];
        }

        $readNotifIds = ($sectionPerms['notifications']['view'] && $authUserId && $notificationsFeed->isNotEmpty())
            ? DB::table('vault_notification_reads')
                ->where('user_id', $authUserId)
                ->whereIn('vault_notification_id', $notificationsFeed->pluck('id'))
                ->pluck('vault_notification_id')
                ->flip()
                ->all()
            : [];

        // Full Activity Log query (filterable & paginated inside Admin Vault Management)
        $actFrom = trim((string) $request->query('act_from', ''));
        $actTo = trim((string) $request->query('act_to', ''));
        $actUser = trim((string) $request->query('act_user', ''));
        $actType = strtoupper(trim((string) $request->query('act_type', '')));
        $actCat = trim((string) $request->query('act_cat', ''));
        $actSearch = trim((string) $request->query('act_search', ''));
        $effectiveActSearch = $actSearch !== '' ? $actSearch : $search;

        $activitiesFeed = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20, 1, [
            'path' => $request->url(),
            'pageName' => 'act_page',
        ]);
        $activityUsers = collect();

        if ($sectionPerms['activity']['view']) {
            $actQuery = VaultActivityLog::with(['user', 'document.category']);

            if ($actFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $actFrom)) {
                $actQuery->whereDate('created_at', '>=', $actFrom);
            }
            if ($actTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $actTo)) {
                $actQuery->whereDate('created_at', '<=', $actTo);
            }
            if ($actUser !== '' && ctype_digit($actUser)) {
                $actQuery->where('user_id', (int) $actUser);
            }
            if ($actType !== '' && array_key_exists($actType, VaultActivityLog::labels())) {
                $actQuery->where('activity_type', $actType);
            }
            if ($actCat !== '' && ctype_digit($actCat)) {
                $actQuery->where('vault_category_id', (int) $actCat);
            }
            if ($effectiveActSearch !== '') {
                $like = '%' . $effectiveActSearch . '%';
                $actQuery->where(function (Builder $sub) use ($like) {
                    $sub->where('document_name', 'like', $like)
                        ->orWhere('category_name', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('user_name', 'like', $like)
                        ->orWhere('ip_address', 'like', $like);
                });
            }

            $activitiesFeed = $actQuery
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(20, ['*'], 'act_page')
                ->withQueryString();

            $activityUsers = User::whereIn('role', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'VAULT_HUB'])
                ->orderBy('name')
                ->get(['id', 'name', 'role']);
        }

        $unreadNotifCount = (int) ($notifCounts['unread'] ?? 0);
        $canUploadAny = $sectionPerms['insurance']['edit'] || $sectionPerms['certificates']['edit'] || $sectionPerms['other']['edit'];
        $editableCategories = $this->canonicalCategories()->filter(function ($c) use ($sectionPerms) {
            return match ($c->slug) {
                VaultDocument::VAULT_INSURANCE => !empty($sectionPerms['insurance']['edit']),
                VaultDocument::VAULT_CERTIFICATES => !empty($sectionPerms['certificates']['edit']),
                VaultDocument::VAULT_OTHER => !empty($sectionPerms['other']['edit']),
                default => false,
            };
        })->values();

        return view('admin.vault_management', [
            'vaultBasePath'        => $basePath,
            'managementUrl'        => $managementUrl,
            'categories'           => $categories,
            'allVaultCategories'   => $this->canonicalCategories(),
            'vaultCanonicalCategories' => $editableCategories->isNotEmpty() ? $editableCategories : $this->canonicalCategories(),
            'catBySlug'            => $catBySlug,
            'sectionPerms'         => $sectionPerms,
            'canUploadAny'         => $canUploadAny,
            'isReadOnly'           => !$canUploadAny,
            'kpis'                 => $kpis,
            'urgentDocuments'      => $urgentDocuments,
            'insuranceSection'     => $insuranceSection,
            'certificatesSection'  => $certificatesSection,
            'otherSection'         => $otherSection,
            'notificationsFeed'    => $notificationsFeed,
            'notifCounts'          => $notifCounts,
            'readNotifIds'         => $readNotifIds,
            'activitiesFeed'       => $activitiesFeed,
            'activityUsers'        => $activityUsers,
            'activityLabels'       => VaultActivityLog::labels(),
            'unreadNotifCount'     => $unreadNotifCount,
            'filters'              => [
                'search' => $search,
                'status' => $statusFilter,
            ],
            'notifFilters'         => [
                'type'   => $notifType,
                'read'   => $notifRead,
                'search' => $notifSearch,
            ],
            'actFilters'           => [
                'date_from'     => $actFrom,
                'date_to'       => $actTo,
                'user_id'       => $actUser,
                'activity_type' => $actType,
                'category_id'   => $actCat,
                'search'        => $actSearch,
            ],
        ]);
    }

    /**
     * PAGE 1 — DASHBOARD
     */
    public function home(Request $request)
    {
        $this->notificationService->syncExpiryMilestones();

        $basePath = $this->resolveBasePath($request);
        $search = trim((string) $request->query('search', ''));
        $categorySlug = trim((string) $request->query('category', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $kpis = [
            'totalDocuments' => VaultDocument::notArchived()->count(),
            'expiringIn15Days' => VaultDocument::expiringInDays(VaultDocument::EXPIRING_SOON_DAYS)->count(),
            'expiredDocuments' => VaultDocument::expired()->count(),
            'uploadedThisMonth' => VaultDocument::uploadedThisMonth()->count(),
        ];

        // Urgent Action-Required Expiry Reminders (Expired + Expiring within 15 days)
        $remQuery = VaultDocument::with(['category', 'versions.uploader'])
            ->needsAttention(VaultDocument::EXPIRING_SOON_DAYS);
        if ($search !== '') {
            $this->applySearchFilter($remQuery, $search);
        }
        $expiryReminders = in_array(strtolower($statusFilter), ['permanent', 'lifetime', 'active', 'valid', 'stopped'], true)
            ? collect()
            : $remQuery->orderBy('expiry_date', 'asc')->limit(15)->get();

        // Combined Company Documents Overview Table across all 3 vaults
        $docsQuery = VaultDocument::with($this->vaultDocRelations(true))
            ->notArchived();

        if (in_array($categorySlug, [
            VaultDocument::VAULT_CERTIFICATES,
            VaultDocument::VAULT_INSURANCE,
            VaultDocument::VAULT_OTHER,
        ], true)) {
            $docsQuery->inVault($categorySlug);
        }

        if ($statusFilter !== '') {
            $this->applyStatusFilter($docsQuery, $statusFilter);
        }

        $this->applySearchFilter($docsQuery, $search);

        $documents = $docsQuery
            ->orderByRaw("CASE WHEN status = 'STOPPED' THEN 2 WHEN is_lifetime = 1 OR expiry_date IS NULL THEN 1 ELSE 0 END ASC")
            ->orderBy('expiry_date', 'asc')
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        return view('vault_hub.home', [
            'vaultBasePath' => $basePath,
            'activeVaultPage' => 'dashboard',
            'pageTitle' => 'Dashboard',
            'breadcrumbs' => ['Dashboard', 'All Company Documents'],
            'kpis' => $kpis,
            'expiryReminders' => $expiryReminders,
            'documents' => $documents,
            'categories' => $this->canonicalCategories(),
            'filters' => [
                'search' => $search,
                'category' => $categorySlug,
                'status' => $statusFilter,
            ],
        ]);
    }

    /**
     * PAGE 2 — CERTIFICATES & LICENSES
     */
    public function certificates(Request $request)
    {
        return $this->renderCategoryVault($request, VaultDocument::VAULT_CERTIFICATES, [
            'activeVaultPage' => 'certificates',
            'pageTitle' => 'Certificates & Licenses',
            'subtitle' => 'Manage GST registrations, company PAN, trade & factory licenses, and compliance certificates.',
            'breadcrumbs' => ['Dashboard', 'Certificates & Licenses'],
            'issuerColumnLabel' => 'Purchase From / Issuing Authority',
            'nameColumnLabel' => 'Document Name',
            'primaryActionLabel' => 'Update Version',
            'showPermanentFilter' => true,
            'showExpiryReminders' => true,
            'isInsurance' => false,
            'kpiLabels' => [
                'total' => 'Total Certificates & Licenses',
                'expiring' => 'Expiring in 15 Days',
                'third' => 'Permanent Documents',
                'month' => 'Uploaded This Month',
            ],
            'thirdMetric' => 'permanent',
        ]);
    }

    /**
     * PAGE 3 — INSURANCE
     */
    public function insurance(Request $request)
    {
        return $this->renderCategoryVault($request, VaultDocument::VAULT_INSURANCE, [
            'activeVaultPage' => 'insurance',
            'pageTitle' => 'Insurance',
            'subtitle' => 'Track active company insurance policies, renewal dates, and archived historical policies.',
            'breadcrumbs' => ['Dashboard', 'Insurance'],
            'issuerColumnLabel' => 'Purchase From / Insurance Company',
            'nameColumnLabel' => 'Policy / Document Name',
            'primaryActionLabel' => 'Renew Policy',
            'showPermanentFilter' => false,
            'showExpiryReminders' => true,
            'isInsurance' => true,
            'kpiLabels' => [
                'total' => 'Total Insurance Policies',
                'expiring' => 'Expiring in 15 Days',
                'third' => 'Expired Policies',
                'month' => 'Uploaded This Month',
            ],
            'thirdMetric' => 'expired',
        ]);
    }

    /**
     * PAGE 4 — OTHER DOCUMENTS
     */
    public function otherDocuments(Request $request)
    {
        return $this->renderCategoryVault($request, VaultDocument::VAULT_OTHER, [
            'activeVaultPage' => 'other-documents',
            'pageTitle' => 'Other Documents',
            'subtitle' => 'Store ITR filings, statutory audit reports, rent agreements, board resolutions, and signatory records.',
            'breadcrumbs' => ['Dashboard', 'Other Documents'],
            'issuerColumnLabel' => 'Purchase From / Issuer',
            'nameColumnLabel' => 'Document Name',
            'primaryActionLabel' => 'Update Version',
            'showPermanentFilter' => true,
            'showExpiryReminders' => false,
            'isInsurance' => false,
            'kpiLabels' => [
                'total' => 'Total Other Documents',
                'expiring' => 'Expiring in 15 Days',
                'third' => 'Permanent Documents',
                'month' => 'Uploaded This Month',
            ],
            'thirdMetric' => 'permanent',
        ]);
    }

    protected function renderCategoryVault(Request $request, string $vaultSlug, array $meta)
    {
        $this->notificationService->syncExpiryMilestones();

        $basePath = $this->resolveBasePath($request);
        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $kpis = [
            'total' => VaultDocument::inVault($vaultSlug)->notArchived()->count(),
            'expiring' => VaultDocument::inVault($vaultSlug)->expiringInDays(VaultDocument::EXPIRING_SOON_DAYS)->count(),
            'third' => $meta['thirdMetric'] === 'expired'
                ? VaultDocument::inVault($vaultSlug)->expired()->count()
                : VaultDocument::inVault($vaultSlug)->lifetimeOnly()->count(),
            'month' => VaultDocument::inVault($vaultSlug)->uploadedThisMonth()->count(),
        ];

        $showRemNow = $meta['showExpiryReminders']
            && ! in_array(strtolower($statusFilter), ['permanent', 'lifetime', 'active', 'valid', 'stopped'], true);

        if ($showRemNow) {
            $vaultRemQuery = VaultDocument::with(['category', 'versions.uploader'])
                ->inVault($vaultSlug)
                ->needsAttention(VaultDocument::EXPIRING_SOON_DAYS);
            if ($search !== '') {
                $this->applySearchFilter($vaultRemQuery, $search);
            }
            $expiryReminders = $vaultRemQuery->orderBy('expiry_date', 'asc')->limit(12)->get();
        } else {
            $expiryReminders = collect();
        }

        $docsQuery = VaultDocument::with($this->vaultDocRelations(true))
            ->inVault($vaultSlug);

        if ($statusFilter !== '') {
            $this->applyStatusFilter($docsQuery, $statusFilter);
        } else {
            $docsQuery->notArchived();
        }

        $this->applySearchFilter($docsQuery, $search);

        $documents = $docsQuery
            ->orderByRaw("CASE WHEN status = 'STOPPED' THEN 2 WHEN is_lifetime = 1 OR expiry_date IS NULL THEN 1 ELSE 0 END ASC")
            ->orderBy('expiry_date', 'asc')
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        $activeCategory = VaultCategory::where('slug', $vaultSlug)->first();

        return view('vault_hub.vault_category', array_merge($meta, [
            'vaultBasePath' => $basePath,
            'vaultSlug' => $vaultSlug,
            'activeCategory' => $activeCategory,
            'kpis' => $kpis,
            'expiryReminders' => $expiryReminders,
            'documents' => $documents,
            'categories' => $this->canonicalCategories(),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
        ]));
    }

    /**
     * PAGE 5 — NOTIFICATIONS
     */
    public function notifications(Request $request)
    {
        $this->assertMonitoringAccess($request);
        $this->notificationService->syncExpiryMilestones();

        $basePath = $this->resolveBasePath($request);
        $userId = isset($this->authUser()['id']) ? (int) $this->authUser()['id'] : null;

        $typeFilter = strtoupper(trim((string) $request->query('type', '')));
        $readFilter = strtolower(trim((string) $request->query('read', '')));
        $search = trim((string) $request->query('search', ''));

        $query = VaultNotification::with(['document.category', 'document.versions'])
            ->where('is_resolved', false);

        if (in_array($typeFilter, [
            VaultNotification::TYPE_EXPIRING_SOON,
            VaultNotification::TYPE_EXPIRED,
            VaultNotification::TYPE_NEW_UPLOAD,
            VaultNotification::TYPE_UPDATED,
            VaultNotification::TYPE_RENEWED,
        ], true)) {
            $query->where('type', $typeFilter);
        }

        if ($userId) {
            if ($readFilter === 'unread') {
                $query->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $userId));
            } elseif ($readFilter === 'read') {
                $query->whereHas('reads', fn ($q) => $q->where('user_id', $userId));
            }
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('document_name', 'like', $like)
                    ->orWhere('category_name', 'like', $like)
                    ->orWhere('message', 'like', $like);
            });
        }

        $notifications = $query
            ->orderByRaw("CASE priority WHEN 'CRITICAL' THEN 1 WHEN 'HIGH' THEN 2 WHEN 'MEDIUM' THEN 3 ELSE 4 END ASC")
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $readIds = $userId
            ? DB::table('vault_notification_reads')
                ->where('user_id', $userId)
                ->whereIn('vault_notification_id', $notifications->pluck('id'))
                ->pluck('vault_notification_id')
                ->flip()
                ->all()
            : [];

        $counts = [
            'all' => VaultNotification::where('is_resolved', false)->count(),
            'expiring_soon' => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_EXPIRING_SOON)->count(),
            'expired' => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_EXPIRED)->count(),
            'new_upload' => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_NEW_UPLOAD)->count(),
            'updated' => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_UPDATED)->count(),
            'renewed' => VaultNotification::where('is_resolved', false)->where('type', VaultNotification::TYPE_RENEWED)->count(),
            'unread' => $this->notificationService->unreadCountForUser($userId),
        ];

        return view('vault_hub.notifications', [
            'vaultBasePath' => $basePath,
            'activeVaultPage' => 'notifications',
            'pageTitle' => 'Notifications',
            'breadcrumbs' => ['Dashboard', 'Notifications'],
            'notifications' => $notifications,
            'readIds' => $readIds,
            'counts' => $counts,
            'categories' => $this->canonicalCategories(),
            'filters' => [
                'type' => $typeFilter,
                'read' => $readFilter,
                'search' => $search,
            ],
        ]);
    }

    public function markNotificationRead(Request $request, $param1 = null, $param2 = null)
    {
        $this->assertMonitoringAccess($request);
        $id = $this->resolveIdParam($param1, $param2);
        $userId = isset($this->authUser()['id']) ? (int) $this->authUser()['id'] : 0;

        if ($userId <= 0) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }

        $notif = VaultNotification::with('document')->findOrFail($id);
        $this->notificationService->markAsRead($notif->id, $userId);

        $this->activityService->log(
            VaultActivityLog::TYPE_NOTIFICATION_READ,
            "Marked notification \"{$notif->title}\" as read.",
            $notif->document,
            $notif->version_number,
            $this->authUser(),
            $request
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Notification marked as read.',
                'unread_count' => $this->notificationService->unreadCountForUser($userId),
            ]);
        }

        return redirect()->back()->with('success', 'Notification marked as read.');
    }

    public function markAllNotificationsRead(Request $request)
    {
        $this->assertMonitoringAccess($request);
        $userId = isset($this->authUser()['id']) ? (int) $this->authUser()['id'] : 0;
        if ($userId <= 0) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }

        $marked = $this->notificationService->markAllAsRead($userId);

        if ($marked > 0) {
            $this->activityService->log(
                VaultActivityLog::TYPE_NOTIFICATION_READ,
                "Marked all {$marked} unread notification(s) as read.",
                null,
                null,
                $this->authUser(),
                $request
            );
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $marked > 0 ? "Marked {$marked} notification(s) as read." : 'All notifications are already read.',
                'unread_count' => 0,
            ]);
        }

        return redirect()->back()->with('success', 'All notifications marked as read.');
    }

    /**
     * PAGE 6 — ACTIVITY LOG
     */
    public function activityLog(Request $request)
    {
        $this->assertMonitoringAccess($request);
        $basePath = $this->resolveBasePath($request);

        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        $userIdFilter = trim((string) $request->query('user_id', ''));
        $activityType = strtoupper(trim((string) $request->query('activity_type', '')));
        $categoryId = trim((string) $request->query('category_id', ''));
        $search = trim((string) $request->query('search', ''));

        $query = VaultActivityLog::query();

        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('created_at', '<=', $dateTo);
        }
        if ($userIdFilter !== '' && ctype_digit($userIdFilter)) {
            $query->where('user_id', (int) $userIdFilter);
        }
        if ($activityType !== '' && array_key_exists($activityType, VaultActivityLog::labels())) {
            $query->where('activity_type', $activityType);
        }
        if ($categoryId !== '' && ctype_digit($categoryId)) {
            $query->where('vault_category_id', (int) $categoryId);
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('document_name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('user_name', 'like', $like)
                    ->orWhere('category_name', 'like', $like)
                    ->orWhere('ip_address', 'like', $like);
            });
        }

        $activities = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $users = User::whereIn('role', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'VAULT_HUB'])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        return view('vault_hub.activity_log', [
            'vaultBasePath' => $basePath,
            'activeVaultPage' => 'activity-log',
            'pageTitle' => 'Activity Log',
            'breadcrumbs' => ['Dashboard', 'Activity Log'],
            'activities' => $activities,
            'activityLabels' => VaultActivityLog::labels(),
            'users' => $users,
            'categories' => $this->canonicalCategories(),
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'user_id' => $userIdFilter,
                'activity_type' => $activityType,
                'category_id' => $categoryId,
                'search' => $search,
            ],
        ]);
    }

    /**
     * GLOBAL UPLOAD DOCUMENT (Accessible from header modal on all 6 pages)
     */
    public function storeDocument(Request $request)
    {
        $isLifetime = $request->boolean('is_lifetime');

        // Support both `document_name` (new modal) and `title` (legacy tests/API)
        if (! $request->filled('title') && $request->filled('document_name')) {
            $request->merge(['title' => $request->input('document_name')]);
        }
        if (! $request->filled('notes') && $request->filled('remarks')) {
            $request->merge(['notes' => $request->input('remarks')]);
        }

        $validated = $request->validate([
            'vault_category_id' => ['required', 'integer', Rule::exists('vault_categories', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:180'],
            'document_number' => ['nullable', 'string', 'max:120'],
            'purchase_from' => ['nullable', 'string', 'max:180'],
            'issuing_authority' => ['nullable', 'string', 'max:150'],
            'holder_or_department' => ['nullable', 'string', 'max:120'],
            'transaction_date' => ['nullable', 'date'],
            'issue_date' => ['required', 'date'],
            'is_lifetime' => ['nullable', 'boolean'],
            'expiry_date' => $isLifetime
                ? ['nullable', 'date']
                : ['required', 'date', 'after_or_equal:issue_date'],
            'payment_mode' => ['nullable', 'string', Rule::in(VaultDocument::PAYMENT_MODES)],
            'reminder_days_before' => ['nullable', 'integer', 'min:1', 'max:365'],
            'renewal_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'document_file' => ['required_without:additional_files', 'file', 'max:15360'],
            'additional_files' => ['nullable', 'array', 'max:9'],
            'additional_files.*' => ['file', 'max:15360'],
        ]);

        $category = VaultCategory::findOrFail((int) $validated['vault_category_id']);
        $this->assertVaultCategoryAccess($category, true);

        $storedFiles = $this->storeIncomingVaultFiles($request, ['additional_files']);
        if (empty($storedFiles)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'document_file' => ['Please select at least one document or media file to upload.'],
            ]);
        }

        $uploadedFileMeta = $storedFiles[0];
        $actor = $this->authUser();
        $userId = isset($actor['id']) ? (int) $actor['id'] : null;

        $purchaseFrom = trim((string) ($validated['purchase_from'] ?? $validated['issuing_authority'] ?? '')) ?: null;
        $transactionDate = $validated['transaction_date'] ?? VaultDocument::todayIst()->toDateString();
        $paymentMode = $validated['payment_mode'] ?? 'N/A (No Payment)';

        try {
            $document = DB::transaction(function () use (
                $validated,
                $isLifetime,
                $uploadedFileMeta,
                $storedFiles,
                $category,
                $userId,
                $purchaseFrom,
                $transactionDate,
                $paymentMode
            ) {
                $doc = VaultDocument::create([
                    'vault_category_id' => $category->id,
                    'title' => trim($validated['title']),
                    'document_number' => isset($validated['document_number']) ? trim((string) $validated['document_number']) ?: null : null,
                    'purchase_from' => $purchaseFrom,
                    'issuing_authority' => $purchaseFrom,
                    'holder_or_department' => isset($validated['holder_or_department']) ? trim((string) $validated['holder_or_department']) ?: null : null,
                    'transaction_date' => $transactionDate,
                    'issue_date' => $validated['issue_date'],
                    'expiry_date' => $isLifetime ? null : ($validated['expiry_date'] ?? null),
                    'is_lifetime' => $isLifetime,
                    'reminder_days_before' => (int) ($validated['reminder_days_before'] ?? VaultDocument::EXPIRING_SOON_DAYS),
                    'status' => VaultDocument::STATUS_ACTIVE,
                    'current_version' => 1,
                    'renewal_fee' => $validated['renewal_fee'] ?? null,
                    'payment_mode' => $paymentMode,
                    'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) ?: null : null,
                    'file_path' => $uploadedFileMeta['path'],
                    'file_original_name' => $uploadedFileMeta['original_name'],
                    'file_mime' => $uploadedFileMeta['mime'],
                    'file_size' => $uploadedFileMeta['size'],
                    'file_checksum' => $uploadedFileMeta['checksum'],
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);

                $version = VaultDocumentVersion::create([
                    'vault_document_id' => $doc->id,
                    'version_number' => 1,
                    'is_current' => true,
                    'version_status' => 'CURRENT',
                    'transaction_date' => $transactionDate,
                    'document_name' => $doc->title,
                    'purchase_from' => $purchaseFrom,
                    'issue_date' => $doc->issue_date,
                    'expiry_date' => $doc->expiry_date,
                    'is_lifetime' => $isLifetime,
                    'payment_mode' => $paymentMode,
                    'remarks' => $doc->notes,
                    'file_path' => $uploadedFileMeta['path'],
                    'file_original_name' => $uploadedFileMeta['original_name'],
                    'file_mime' => $uploadedFileMeta['mime'],
                    'file_size' => $uploadedFileMeta['size'],
                    'file_checksum' => $uploadedFileMeta['checksum'],
                    'uploaded_by' => $userId,
                ]);

                $this->persistVersionFiles($doc, $version, $storedFiles, $userId, 1);

                return $doc->load($this->vaultDocRelations(false));
            });
        } catch (\Throwable $e) {
            $this->fileService->deleteBatch($storedFiles);
            throw $e;
        }

        $fileCount = count($storedFiles);
        $fileNote = $fileCount > 1 ? " with {$fileCount} files" : '';

        $this->notificationService->recordUploadNotification($document, $userId);
        $this->notificationService->syncForDocument($document);
        $this->activityService->log(
            VaultActivityLog::TYPE_DOCUMENT_UPLOADED,
            "Uploaded \"{$document->title}\" (v1{$fileNote}) to {$category->name}.",
            $document,
            1,
            $actor,
            $request
        );

        $msg = "Document \"{$document->title}\" uploaded successfully (v1{$fileNote}).";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'file_count' => $fileCount,
                'document' => $document,
            ], 201);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * UPDATE DOCUMENT VERSION (Preserves previous version & file, increments version number)
     */
    public function updateVersion(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $document = VaultDocument::with('category')->findOrFail($id);
        $this->assertVaultCategoryAccess($document->category, true);
        $isLifetime = $request->boolean('is_lifetime');

        if (! $request->filled('title') && $request->filled('document_name')) {
            $request->merge(['title' => $request->input('document_name')]);
        }
        if (! $request->filled('notes') && $request->filled('remarks')) {
            $request->merge(['notes' => $request->input('remarks')]);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'purchase_from' => ['nullable', 'string', 'max:180'],
            'transaction_date' => ['nullable', 'date'],
            'issue_date' => ['required', 'date'],
            'is_lifetime' => ['nullable', 'boolean'],
            'expiry_date' => $isLifetime
                ? ['nullable', 'date']
                : ['required', 'date', 'after_or_equal:issue_date'],
            'payment_mode' => ['nullable', 'string', Rule::in(VaultDocument::PAYMENT_MODES)],
            'notes' => ['nullable', 'string', 'max:3000'],
            'document_file' => ['required_without:additional_files', 'file', 'max:15360'],
            'additional_files' => ['nullable', 'array', 'max:9'],
            'additional_files.*' => ['file', 'max:15360'],
        ]);

        $storedFiles = $this->storeIncomingVaultFiles($request, ['additional_files']);
        if (empty($storedFiles)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'document_file' => ['Please select at least one replacement document or media file.'],
            ]);
        }

        $uploadedFileMeta = $storedFiles[0];
        $actor = $this->authUser();
        $userId = isset($actor['id']) ? (int) $actor['id'] : null;

        $purchaseFrom = trim((string) ($validated['purchase_from'] ?? $document->purchase_from ?? '')) ?: null;
        $transactionDate = $validated['transaction_date'] ?? VaultDocument::todayIst()->toDateString();
        $paymentMode = $validated['payment_mode'] ?? ($document->payment_mode ?: 'N/A (No Payment)');
        $nextVersion = 1;

        try {
            DB::transaction(function () use (
                $document,
                $validated,
                $isLifetime,
                $uploadedFileMeta,
                $storedFiles,
                $userId,
                $purchaseFrom,
                $transactionDate,
                $paymentMode,
                &$nextVersion
            ) {
                $locked = VaultDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
                $maxVersion = (int) VaultDocumentVersion::where('vault_document_id', $locked->id)->max('version_number');
                $nextVersion = max(1, (int) ($locked->current_version ?: 1), $maxVersion) + 1;

                // Ensure previous versions are preserved and marked SUPERSEDED (never overwritten/deleted)
                VaultDocumentVersion::where('vault_document_id', $locked->id)
                    ->where('is_current', true)
                    ->update([
                        'is_current' => false,
                        'version_status' => 'SUPERSEDED',
                    ]);

                $newVersion = VaultDocumentVersion::create([
                    'vault_document_id' => $locked->id,
                    'version_number' => $nextVersion,
                    'is_current' => true,
                    'version_status' => 'CURRENT',
                    'transaction_date' => $transactionDate,
                    'document_name' => trim($validated['title']),
                    'purchase_from' => $purchaseFrom,
                    'issue_date' => $validated['issue_date'],
                    'expiry_date' => $isLifetime ? null : ($validated['expiry_date'] ?? null),
                    'is_lifetime' => $isLifetime,
                    'payment_mode' => $paymentMode,
                    'remarks' => isset($validated['notes']) ? trim((string) $validated['notes']) ?: null : null,
                    'file_path' => $uploadedFileMeta['path'],
                    'file_original_name' => $uploadedFileMeta['original_name'],
                    'file_mime' => $uploadedFileMeta['mime'],
                    'file_size' => $uploadedFileMeta['size'],
                    'file_checksum' => $uploadedFileMeta['checksum'],
                    'uploaded_by' => $userId,
                ]);

                $this->persistVersionFiles($locked, $newVersion, $storedFiles, $userId, 1);

                $locked->title = trim($validated['title']);
                $locked->purchase_from = $purchaseFrom;
                $locked->issuing_authority = $purchaseFrom;
                $locked->transaction_date = $transactionDate;
                $locked->issue_date = $validated['issue_date'];
                $locked->is_lifetime = $isLifetime;
                $locked->expiry_date = $isLifetime ? null : ($validated['expiry_date'] ?? null);
                $locked->payment_mode = $paymentMode;
                $locked->notes = isset($validated['notes']) ? trim((string) $validated['notes']) ?: null : null;
                $locked->current_version = $nextVersion;
                $locked->status = VaultDocument::STATUS_ACTIVE;
                $locked->stopped_at = null;
                $locked->stopped_reason = null;
                $locked->stopped_by = null;
                $locked->file_path = $uploadedFileMeta['path'];
                $locked->file_original_name = $uploadedFileMeta['original_name'];
                $locked->file_mime = $uploadedFileMeta['mime'];
                $locked->file_size = $uploadedFileMeta['size'];
                $locked->file_checksum = $uploadedFileMeta['checksum'];
                $locked->last_reminded_at = null;
                $locked->updated_by = $userId;
                $locked->save();
            });
        } catch (\Throwable $e) {
            $this->fileService->deleteBatch($storedFiles);
            throw $e;
        }

        $document->refresh()->load($this->vaultDocRelations(false));
        $fileCount = count($storedFiles);
        $fileNote = $fileCount > 1 ? " with {$fileCount} files" : '';

        $this->notificationService->resolveStaleExpiryNotifications($document);
        $this->notificationService->recordUpdateNotification($document, $nextVersion, $userId);
        $this->notificationService->syncForDocument($document);

        $this->activityService->log(
            VaultActivityLog::TYPE_VERSION_CREATED,
            "Updated \"{$document->title}\" to version v{$nextVersion}{$fileNote} (previous version preserved in history).",
            $document,
            $nextVersion,
            $actor,
            $request
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Document updated to v{$nextVersion}{$fileNote}. Previous version preserved in history.",
                'file_count' => $fileCount,
                'document' => $document,
            ]);
        }

        return redirect()->back()->with('success', "Document updated to v{$nextVersion}{$fileNote}.");
    }

    /**
     * RENEW INSURANCE POLICY / EXPIRING DOCUMENT (Preserves previous policy version forever)
     */
    public function renewDocument(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $document = VaultDocument::with('category')->findOrFail($id);
        $this->assertVaultCategoryAccess($document->category, true);

        if (! $request->filled('title') && $request->filled('document_name')) {
            $request->merge(['title' => $request->input('document_name')]);
        }
        if (! $request->filled('expiry_date') && $request->filled('new_expiry_date')) {
            $request->merge(['expiry_date' => $request->input('new_expiry_date')]);
        }
        if (! $request->filled('notes') && $request->filled('remarks')) {
            $request->merge(['notes' => $request->input('remarks')]);
        }
        if (! $request->filled('issue_date')) {
            $request->merge(['issue_date' => VaultDocument::todayIst()->toDateString()]);
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:180'],
            'purchase_from' => ['nullable', 'string', 'max:180'],
            'transaction_date' => ['nullable', 'date'],
            'issue_date' => ['required', 'date'],
            'expiry_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'payment_mode' => ['nullable', 'string', Rule::in(VaultDocument::PAYMENT_MODES)],
            'document_number' => ['nullable', 'string', 'max:120'],
            'renewal_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'document_file' => ['nullable', 'file', 'max:15360'],
            'additional_files' => ['nullable', 'array', 'max:9'],
            'additional_files.*' => ['file', 'max:15360'],
        ]);

        $storedFiles = $this->storeIncomingVaultFiles($request, ['additional_files']);
        $uploadedFileMeta = $storedFiles[0] ?? null;

        $actor = $this->authUser();
        $userId = isset($actor['id']) ? (int) $actor['id'] : null;

        $newTitle = trim((string) ($validated['title'] ?? '')) ?: $document->title;
        $purchaseFrom = trim((string) ($validated['purchase_from'] ?? '')) ?: ($document->purchase_from ?: $document->issuing_authority);
        $transactionDate = $validated['transaction_date'] ?? VaultDocument::todayIst()->toDateString();
        $issueDate = $validated['issue_date'];
        $paymentMode = $validated['payment_mode'] ?? ($document->payment_mode ?: 'N/A (No Payment)');
        $nextVersion = 1;

        try {
            DB::transaction(function () use (
                $document,
                $validated,
                $uploadedFileMeta,
                $storedFiles,
                $userId,
                $newTitle,
                $purchaseFrom,
                $transactionDate,
                $issueDate,
                $paymentMode,
                &$nextVersion
            ) {
                $locked = VaultDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
                $maxVersion = (int) VaultDocumentVersion::where('vault_document_id', $locked->id)->max('version_number');
                $nextVersion = max(1, (int) ($locked->current_version ?: 1), $maxVersion) + 1;

                $oldExpiry = $locked->expiry_date;
                $oldFilePath = $locked->file_path;
                $oldFileName = $locked->file_original_name;
                $oldFileMime = $locked->file_mime;

                // Mark existing current version as RENEWED (preserved immutably in version history)
                VaultDocumentVersion::where('vault_document_id', $locked->id)
                    ->where('is_current', true)
                    ->update([
                        'is_current' => false,
                        'version_status' => 'RENEWED',
                    ]);

                $activeFilePath = $uploadedFileMeta['path'] ?? $locked->file_path;
                $activeFileName = $uploadedFileMeta['original_name'] ?? $locked->file_original_name;
                $activeFileMime = $uploadedFileMeta['mime'] ?? $locked->file_mime;
                $activeFileSize = $uploadedFileMeta['size'] ?? $locked->file_size;
                $activeFileChecksum = $uploadedFileMeta['checksum'] ?? $locked->file_checksum;

                $newVersion = VaultDocumentVersion::create([
                    'vault_document_id' => $locked->id,
                    'version_number' => $nextVersion,
                    'is_current' => true,
                    'version_status' => 'CURRENT',
                    'transaction_date' => $transactionDate,
                    'document_name' => $newTitle,
                    'purchase_from' => $purchaseFrom,
                    'issue_date' => $issueDate,
                    'expiry_date' => $validated['expiry_date'],
                    'is_lifetime' => false,
                    'payment_mode' => $paymentMode,
                    'remarks' => isset($validated['notes']) ? trim((string) $validated['notes']) ?: null : $locked->notes,
                    'file_path' => $activeFilePath,
                    'file_original_name' => $activeFileName,
                    'file_mime' => $activeFileMime,
                    'file_size' => $activeFileSize,
                    'file_checksum' => $activeFileChecksum,
                    'uploaded_by' => $userId,
                ]);

                if (! empty($storedFiles)) {
                    $this->persistVersionFiles($locked, $newVersion, $storedFiles, $userId, 1);
                }

                // Legacy renewal audit compatibility
                VaultDocumentRenewal::create([
                    'vault_document_id' => $locked->id,
                    'action_type' => 'RENEWED',
                    'previous_expiry_date' => $oldExpiry,
                    'new_expiry_date' => $validated['expiry_date'],
                    'renewal_cost' => $validated['renewal_cost'] ?? null,
                    'previous_file_path' => $uploadedFileMeta ? $oldFilePath : null,
                    'previous_file_name' => $uploadedFileMeta ? $oldFileName : null,
                    'previous_file_mime' => $uploadedFileMeta ? $oldFileMime : null,
                    'remarks' => isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                        ? trim((string) $validated['notes'])
                        : 'Policy renewed.',
                    'performed_by' => $userId,
                    'created_at' => now(),
                ]);

                $locked->title = $newTitle;
                $locked->purchase_from = $purchaseFrom;
                $locked->issuing_authority = $purchaseFrom;
                $locked->transaction_date = $transactionDate;
                $locked->issue_date = $issueDate;
                $locked->expiry_date = $validated['expiry_date'];
                $locked->is_lifetime = false;
                $locked->status = VaultDocument::STATUS_ACTIVE;
                $locked->stopped_at = null;
                $locked->stopped_reason = null;
                $locked->stopped_by = null;
                $locked->current_version = $nextVersion;
                $locked->payment_mode = $paymentMode;
                $locked->last_reminded_at = null;
                if (! empty($validated['document_number'])) {
                    $locked->document_number = trim((string) $validated['document_number']);
                }
                if (isset($validated['renewal_cost']) && $validated['renewal_cost'] !== '') {
                    $locked->renewal_fee = $validated['renewal_cost'];
                }
                if (isset($validated['notes']) && trim((string) $validated['notes']) !== '') {
                    $locked->notes = trim((string) $validated['notes']);
                }
                if ($uploadedFileMeta) {
                    $locked->file_path = $uploadedFileMeta['path'];
                    $locked->file_original_name = $uploadedFileMeta['original_name'];
                    $locked->file_mime = $uploadedFileMeta['mime'];
                    $locked->file_size = $uploadedFileMeta['size'];
                    $locked->file_checksum = $uploadedFileMeta['checksum'];
                }
                $locked->updated_by = $userId;
                $locked->save();
            });
        } catch (\Throwable $e) {
            $this->fileService->deleteBatch($storedFiles);
            throw $e;
        }

        $document->refresh()->load($this->vaultDocRelations(false));
        $fileCount = count($storedFiles);
        $fileNote = $fileCount > 1 ? " with {$fileCount} files" : '';

        $this->notificationService->resolveStaleExpiryNotifications($document);
        $this->notificationService->recordRenewalNotification($document, $nextVersion, $userId);
        $this->notificationService->syncForDocument($document);

        $expStr = Carbon::parse($validated['expiry_date'])->format('d M Y');
        $this->activityService->log(
            VaultActivityLog::TYPE_POLICY_RENEWED,
            "Renewed \"{$document->title}\" to v{$nextVersion}{$fileNote} (valid until {$expStr}). Previous version preserved.",
            $document,
            $nextVersion,
            $actor,
            $request
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Policy renewed to v{$nextVersion}{$fileNote} (valid until {$expStr}).",
                'file_count' => $fileCount,
                'document' => $document,
            ]);
        }

        return redirect()->back()->with('success', "Policy \"{$document->title}\" renewed to v{$nextVersion}{$fileNote}.");
    }

    /**
     * EDIT EXISTING DOCUMENT DETAILS IN-PLACE (+ optional additional file attachment without losing prior versions/files)
     */
    public function editDocument(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $document = VaultDocument::with('category')->findOrFail($id);
        $this->assertVaultCategoryAccess($document->category, true);
        $isLifetime = $request->boolean('is_lifetime');

        if (! $request->filled('title') && $request->filled('document_name')) {
            $request->merge(['title' => $request->input('document_name')]);
        }
        if (! $request->filled('notes') && $request->filled('remarks')) {
            $request->merge(['notes' => $request->input('remarks')]);
        }
        if (! $request->filled('vault_category_id')) {
            $request->merge(['vault_category_id' => $document->vault_category_id]);
        }

        $validated = $request->validate([
            'vault_category_id' => ['required', 'integer', Rule::exists('vault_categories', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:180'],
            'document_number' => ['nullable', 'string', 'max:120'],
            'purchase_from' => ['nullable', 'string', 'max:180'],
            'issuing_authority' => ['nullable', 'string', 'max:150'],
            'holder_or_department' => ['nullable', 'string', 'max:120'],
            'transaction_date' => ['nullable', 'date'],
            'issue_date' => ['required', 'date'],
            'is_lifetime' => ['nullable', 'boolean'],
            'expiry_date' => $isLifetime
                ? ['nullable', 'date']
                : ['required', 'date', 'after_or_equal:issue_date'],
            'payment_mode' => ['nullable', 'string', Rule::in(VaultDocument::PAYMENT_MODES)],
            'notes' => ['nullable', 'string', 'max:3000'],
            'document_file' => ['nullable', 'file', 'max:15360'],
            'additional_files' => ['nullable', 'array', 'max:10'],
            'additional_files.*' => ['file', 'max:15360'],
            'media_files' => ['nullable', 'array', 'max:10'],
            'media_files.*' => ['file', 'max:15360'],
        ]);

        $category = VaultCategory::findOrFail((int) $validated['vault_category_id']);
        $this->assertVaultCategoryAccess($category, true);

        $storedFiles = $this->storeIncomingVaultFiles($request, ['additional_files', 'media_files']);
        $actor = $this->authUser();
        $userId = isset($actor['id']) ? (int) $actor['id'] : null;

        $purchaseFrom = array_key_exists('purchase_from', $validated) || array_key_exists('issuing_authority', $validated)
            ? (trim((string) ($validated['purchase_from'] ?? $validated['issuing_authority'] ?? '')) ?: null)
            : ($document->purchase_from ?: $document->issuing_authority);
        $transactionDate = $validated['transaction_date']
            ?? ($document->transaction_date?->toDateString() ?: VaultDocument::todayIst()->toDateString());
        $paymentMode = $validated['payment_mode'] ?? ($document->payment_mode ?: 'N/A (No Payment)');
        $notes = array_key_exists('notes', $validated)
            ? (trim((string) $validated['notes']) ?: null)
            : $document->notes;

        $addedCount = 0;

        try {
            DB::transaction(function () use (
                $document,
                $validated,
                $isLifetime,
                $storedFiles,
                $category,
                $userId,
                $purchaseFrom,
                $transactionDate,
                $paymentMode,
                $notes,
                &$addedCount
            ) {
                $locked = VaultDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();

                $locked->vault_category_id = $category->id;
                $locked->title = trim($validated['title']);
                if (array_key_exists('document_number', $validated)) {
                    $locked->document_number = trim((string) $validated['document_number']) ?: null;
                }
                $locked->purchase_from = $purchaseFrom;
                $locked->issuing_authority = $purchaseFrom;
                if (array_key_exists('holder_or_department', $validated)) {
                    $locked->holder_or_department = trim((string) $validated['holder_or_department']) ?: null;
                }
                $locked->transaction_date = $transactionDate;
                $locked->issue_date = $validated['issue_date'];
                $locked->is_lifetime = $isLifetime;
                $locked->expiry_date = $isLifetime ? null : ($validated['expiry_date'] ?? null);
                $locked->payment_mode = $paymentMode;
                $locked->notes = $notes;
                $locked->last_reminded_at = null;
                $locked->updated_by = $userId;

                $currentVersion = VaultDocumentVersion::where('vault_document_id', $locked->id)
                    ->orderByDesc('is_current')
                    ->orderByDesc('version_number')
                    ->first();

                if ($currentVersion) {
                    $currentVersion->transaction_date = $transactionDate;
                    $currentVersion->document_name = $locked->title;
                    $currentVersion->purchase_from = $purchaseFrom;
                    $currentVersion->issue_date = $locked->issue_date;
                    $currentVersion->expiry_date = $locked->expiry_date;
                    $currentVersion->is_lifetime = $isLifetime;
                    $currentVersion->payment_mode = $paymentMode;
                    $currentVersion->remarks = $notes;
                    $currentVersion->save();
                }

                if (! empty($storedFiles)) {
                    $appended = $this->appendFilesToCurrentVersion($locked, $storedFiles, $userId, 'additional_files');
                    $addedCount = count($appended['createdFiles']);
                } else {
                    $locked->save();
                }
            });
        } catch (\Throwable $e) {
            $this->fileService->deleteBatch($storedFiles);
            throw $e;
        }

        $document->refresh()->load($this->vaultDocRelations(false));

        $this->notificationService->resolveStaleExpiryNotifications($document);
        $this->notificationService->syncForDocument($document);

        $ver = max(1, (int) ($document->current_version ?: 1));
        $extraFileNote = $addedCount > 0 ? " and attached {$addedCount} file(s)" : '';

        $this->activityService->log(
            VaultActivityLog::TYPE_DOCUMENT_UPDATED,
            "Updated details for \"{$document->title}\" (v{$ver}){$extraFileNote}.",
            $document,
            $ver,
            $actor,
            $request
        );

        $msg = "Updated \"{$document->title}\" successfully" . ($addedCount > 0 ? " ({$addedCount} file(s) attached)" : '') . '.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'added_count' => $addedCount,
                'document' => $document,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Appends stored files to the document's current version inside an open DB transaction without losing prior files.
     *
     * @param  array<int, array{path:string,original_name:string,mime:string,size:int,checksum:string}>  $storedFiles
     * @return array{versionNumber:int,createdFiles:array<int, VaultDocumentFile>}
     */
    protected function appendFilesToCurrentVersion(
        VaultDocument $locked,
        array $storedFiles,
        ?int $userId,
        string $errorKey = 'media_files'
    ): array {
        $currentVersion = VaultDocumentVersion::where('vault_document_id', $locked->id)
            ->orderByDesc('is_current')
            ->orderByDesc('version_number')
            ->first();

        if (! $currentVersion) {
            $currentVersion = VaultDocumentVersion::create([
                'vault_document_id' => $locked->id,
                'version_number' => max(1, (int) ($locked->current_version ?: 1)),
                'is_current' => true,
                'version_status' => 'CURRENT',
                'transaction_date' => $locked->transaction_date ?: VaultDocument::todayIst()->toDateString(),
                'document_name' => $locked->title,
                'purchase_from' => $locked->purchase_from ?: $locked->issuing_authority,
                'issue_date' => $locked->issue_date,
                'expiry_date' => $locked->expiry_date,
                'is_lifetime' => (bool) $locked->is_lifetime,
                'payment_mode' => $locked->payment_mode ?: 'N/A (No Payment)',
                'remarks' => $locked->notes,
                'file_path' => $locked->file_path,
                'file_original_name' => $locked->file_original_name,
                'file_mime' => $locked->file_mime,
                'file_size' => $locked->file_size,
                'file_checksum' => $locked->file_checksum,
                'uploaded_by' => $locked->created_by ?: $userId,
            ]);
        }

        $versionNumber = (int) $currentVersion->version_number;
        $createdFiles = [];

        if (VaultDocument::hasFilesTable()) {
            $existingCount = VaultDocumentFile::where('vault_document_version_id', $currentVersion->id)->count();

            if ($existingCount === 0 && ! empty($currentVersion->file_path)) {
                VaultDocumentFile::create([
                    'vault_document_id' => $locked->id,
                    'vault_document_version_id' => $currentVersion->id,
                    'sort_order' => 1,
                    'file_path' => $currentVersion->file_path,
                    'file_original_name' => $currentVersion->file_original_name ?: basename((string) $currentVersion->file_path),
                    'file_mime' => $currentVersion->file_mime,
                    'file_size' => $currentVersion->file_size,
                    'file_checksum' => $currentVersion->file_checksum,
                    'uploaded_by' => $currentVersion->uploaded_by ?: $userId,
                ]);
                $existingCount = 1;
            }

            if ($existingCount + count($storedFiles) > 25) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    $errorKey => ['A document version can hold up to 25 attached files.'],
                ]);
            }

            $nextOrder = (int) VaultDocumentFile::where('vault_document_version_id', $currentVersion->id)->max('sort_order') + 1;
            $createdFiles = $this->persistVersionFiles($locked, $currentVersion, $storedFiles, $userId, max(1, $nextOrder));
        }

        if (empty($locked->file_path) && ! empty($storedFiles[0])) {
            $first = $storedFiles[0];
            $locked->file_path = $first['path'];
            $locked->file_original_name = $first['original_name'];
            $locked->file_mime = $first['mime'];
            $locked->file_size = $first['size'];
            $locked->file_checksum = $first['checksum'];
        }
        if (empty($currentVersion->file_path) && ! empty($storedFiles[0])) {
            $first = $storedFiles[0];
            $currentVersion->file_path = $first['path'];
            $currentVersion->file_original_name = $first['original_name'];
            $currentVersion->file_mime = $first['mime'];
            $currentVersion->file_size = $first['size'];
            $currentVersion->file_checksum = $first['checksum'];
            $currentVersion->save();
        }

        $locked->updated_by = $userId;
        $locked->save();

        return [
            'versionNumber' => $versionNumber,
            'createdFiles' => $createdFiles,
        ];
    }

    /**
     * ADD ADDITIONAL MEDIA / FILES to an existing document's current version (never overwrites existing files)
     */
    public function addMedia(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $document = VaultDocument::with('category')->findOrFail($id);
        $this->assertVaultCategoryAccess($document->category, true);

        if (! VaultDocument::hasFilesTable()) {
            return response()->json([
                'success' => false,
                'message' => 'Multi-file storage is not initialized yet. Please run database migrations.',
            ], 503);
        }

        $request->validate([
            'document_file' => ['nullable', 'file', 'max:15360'],
            'media_files' => ['nullable', 'array', 'max:10'],
            'media_files.*' => ['file', 'max:15360'],
            'additional_files' => ['nullable', 'array', 'max:10'],
            'additional_files.*' => ['file', 'max:15360'],
        ]);

        $storedFiles = $this->storeIncomingVaultFiles($request, ['media_files', 'additional_files']);
        if (empty($storedFiles)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'media_files' => ['Please select at least one PDF, JPG, PNG, or WEBP file to attach.'],
            ]);
        }

        $actor = $this->authUser();
        $userId = isset($actor['id']) ? (int) $actor['id'] : null;
        $basePath = $this->resolveBasePath($request);
        $createdFiles = [];
        $versionNumber = max(1, (int) ($document->current_version ?: 1));

        try {
            DB::transaction(function () use ($document, $storedFiles, $userId, &$createdFiles, &$versionNumber) {
                $locked = VaultDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
                $result = $this->appendFilesToCurrentVersion($locked, $storedFiles, $userId, 'media_files');
                $versionNumber = $result['versionNumber'];
                $createdFiles = $result['createdFiles'];
            });
        } catch (\Throwable $e) {
            $this->fileService->deleteBatch($storedFiles);
            throw $e;
        }

        $addedCount = count($createdFiles);
        $label = $addedCount === 1 ? '1 additional file' : "{$addedCount} additional files";

        $this->activityService->log(
            VaultActivityLog::TYPE_DOCUMENT_UPDATED,
            "Attached {$label} to \"{$document->title}\" (v{$versionNumber}).",
            $document,
            $versionNumber,
            $actor,
            $request
        );

        $msg = "Attached {$label} to \"{$document->title}\" (v{$versionNumber}).";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'added_count' => $addedCount,
                'files' => collect($createdFiles)->map(fn (VaultDocumentFile $f) => [
                    'id' => $f->id,
                    'original_name' => $f->file_original_name,
                    'mime' => $f->file_mime,
                    'size_kb' => $f->file_size_kb,
                    'preview_url' => url($basePath . '/file/' . $f->id . '?preview=1'),
                    'download_url' => url($basePath . '/file/' . $f->id . '?download=1'),
                ])->values(),
            ], 201);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * JSON Document Details + Complete Version History (Used by Preview, Update Version & Renew Modals)
     */
    public function showDocument(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $basePath = $this->resolveBasePath($request);

        $showRels = ['category', 'creator', 'updater', 'versions.uploader'];
        if (VaultDocument::hasFilesTable()) {
            $showRels[] = 'versions.files';
        }
        $doc = VaultDocument::with($showRels)->findOrFail($id);
        $this->assertVaultCategoryAccess($doc->category, false);

        if ($request->boolean('log_view', false)) {
            $this->activityService->log(
                VaultActivityLog::TYPE_DOCUMENT_VIEWED,
                "Viewed document details for \"{$doc->title}\" (v{$doc->current_version}).",
                $doc,
                $doc->current_version,
                $this->authUser(),
                $request
            );
        }

        $mappedVersions = $doc->versions->map(function (VaultDocumentVersion $v) use ($doc, $basePath) {
            $files = $v->resolvedFileEntries($basePath);
            $primaryFile = $files[0] ?? null;

            return [
                'id' => $v->id,
                'version_number' => $v->version_number,
                'is_current' => $v->is_current,
                'version_status' => ($v->is_current && $doc->is_stopped) ? 'Stopped' : $v->computed_status,
                'transaction_date' => $v->transaction_date?->format('d M Y'),
                'document_name' => $v->document_name,
                'purchase_from' => $v->purchase_from,
                'issue_date' => $v->issue_date?->format('d M Y'),
                'expiry_date' => $v->is_lifetime ? 'No Expiry' : ($v->expiry_date?->format('d M Y') ?? '—'),
                'is_lifetime' => $v->is_lifetime,
                'payment_mode' => $v->payment_mode ?: 'N/A (No Payment)',
                'remarks' => $v->remarks,
                'file_original_name' => $v->file_original_name ?: ($primaryFile['original_name'] ?? null),
                'file_mime' => $v->file_mime ?: ($primaryFile['mime'] ?? null),
                'file_size_kb' => $v->file_size ? round($v->file_size / 1024, 1) : ($primaryFile['size_kb'] ?? null),
                'has_file' => count($files) > 0,
                'file_count' => count($files),
                'files' => $files,
                'preview_url' => ! empty($v->file_path)
                    ? url($basePath . '/version/' . $v->id . '/file?preview=1')
                    : ($primaryFile['preview_url'] ?? null),
                'download_url' => ! empty($v->file_path)
                    ? url($basePath . '/version/' . $v->id . '/file?download=1')
                    : ($primaryFile['download_url'] ?? null),
                'uploaded_by' => $v->uploader?->name ?? 'System',
                'created_at' => $v->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ];
        })->values();

        $currentVerData = $mappedVersions->firstWhere('is_current', true) ?? $mappedVersions->first();
        $currentFiles = $currentVerData['files'] ?? (
            ! empty($doc->file_path)
                ? [[
                    'id' => null,
                    'original_name' => $doc->file_original_name ?: $doc->title,
                    'mime' => $doc->file_mime,
                    'size' => $doc->file_size,
                    'size_kb' => $doc->file_size ? round($doc->file_size / 1024, 1) : null,
                    'is_image' => $doc->file_mime !== null && str_starts_with($doc->file_mime, 'image/'),
                    'preview_url' => url($basePath . '/document/' . $doc->id . '/file?preview=1'),
                    'download_url' => url($basePath . '/document/' . $doc->id . '/file?download=1'),
                ]]
                : []
        );

        return response()->json([
            'success' => true,
            'document' => [
                'id' => $doc->id,
                'title' => $doc->title,
                'vault_category_id' => $doc->vault_category_id,
                'category_name' => $doc->category?->name ?? 'Company Vault',
                'category_slug' => $doc->category?->slug ?? '',
                'is_insurance' => $doc->is_insurance,
                'current_version' => max(1, (int) ($doc->current_version ?: 1)),
                'transaction_date' => $doc->transaction_date?->format('d M Y') ?? $doc->created_at?->format('d M Y'),
                'transaction_date_iso' => $doc->transaction_date?->format('Y-m-d') ?? $doc->created_at?->format('Y-m-d'),
                'purchase_from' => $doc->purchase_from ?: $doc->issuing_authority,
                'document_number' => $doc->document_number,
                'issue_date' => $doc->issue_date?->format('d M Y'),
                'issue_date_iso' => $doc->issue_date?->format('Y-m-d'),
                'expiry_date' => $doc->is_lifetime ? 'No Expiry (Permanent)' : ($doc->expiry_date?->format('d M Y') ?? '—'),
                'expiry_date_iso' => $doc->expiry_date?->format('Y-m-d'),
                'is_lifetime' => $doc->is_lifetime,
                'payment_mode' => $doc->payment_mode ?: 'N/A (No Payment)',
                'notes' => $doc->notes,
                'is_stopped' => $doc->is_stopped,
                'stopped_at' => $doc->stopped_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'stopped_reason' => $doc->stopped_reason,
                'computed_status' => $doc->computed_status,
                'computed_status_label' => $doc->computed_status_label,
                'days_remaining_label' => $doc->days_remaining_label,
                'urgency_colors' => $doc->urgency_colors,
                'has_file' => count($currentFiles) > 0 || ! empty($doc->file_path),
                'file_count' => count($currentFiles),
                'files' => $currentFiles,
                'file_original_name' => $doc->file_original_name,
                'file_mime' => $doc->file_mime,
                'file_size_kb' => $doc->file_size ? round($doc->file_size / 1024, 1) : null,
                'file_checksum_short' => $doc->file_checksum ? substr($doc->file_checksum, 0, 12) : null,
                'file_preview_url' => ! empty($doc->file_path) ? url($basePath . '/document/' . $doc->id . '/file?preview=1') : ($currentFiles[0]['preview_url'] ?? null),
                'file_download_url' => ! empty($doc->file_path) ? url($basePath . '/document/' . $doc->id . '/file?download=1') : ($currentFiles[0]['download_url'] ?? null),
                'versions' => $mappedVersions,
            ],
        ]);
    }

    /**
     * Stream current document version privately + log Preview or Download in Activity Log
     */
    public function streamFile(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $doc = VaultDocument::with('category')->findOrFail($id);
        $this->assertVaultCategoryAccess($doc->category, false);
        $isDownload = $request->boolean('download');

        $this->activityService->log(
            $isDownload ? VaultActivityLog::TYPE_DOCUMENT_DOWNLOADED : VaultActivityLog::TYPE_DOCUMENT_PREVIEWED,
            ($isDownload ? 'Downloaded' : 'Previewed') . " \"{$doc->title}\" (v{$doc->current_version}).",
            $doc,
            $doc->current_version,
            $this->authUser(),
            $request
        );

        return $this->fileService->stream(
            $doc->file_path,
            $doc->file_original_name,
            $doc->file_mime,
            $isDownload,
            $doc->file_checksum
        );
    }

    /**
     * Stream ANY specific historical version privately + log Preview or Download in Activity Log
     */
    public function streamVersionFile(Request $request, $param1 = null, $param2 = null)
    {
        $versionId = $this->resolveIdParam($param1, $param2);
        $version = VaultDocumentVersion::with('document.category')->findOrFail($versionId);
        $this->assertVaultCategoryAccess($version->document?->category, false);
        $isDownload = $request->boolean('download');

        $this->activityService->log(
            $isDownload ? VaultActivityLog::TYPE_DOCUMENT_DOWNLOADED : VaultActivityLog::TYPE_DOCUMENT_PREVIEWED,
            ($isDownload ? 'Downloaded' : 'Previewed') . " \"{$version->document_name}\" (v{$version->version_number}).",
            $version->document,
            $version->version_number,
            $this->authUser(),
            $request
        );

        return $this->fileService->stream(
            $version->file_path,
            $version->file_original_name,
            $version->file_mime,
            $isDownload,
            $version->file_checksum
        );
    }

    /**
     * Stream ANY individual attached media file privately + log Preview or Download in Activity Log
     */
    public function streamAttachmentFile(Request $request, $param1 = null, $param2 = null)
    {
        $fileId = $this->resolveIdParam($param1, $param2);
        $file = VaultDocumentFile::with(['document.category', 'version'])->findOrFail($fileId);

        if (! $file->document) {
            abort(404, 'Document not found.');
        }
        $this->assertVaultCategoryAccess($file->document->category, false);

        $isDownload = $request->boolean('download');
        $verNum = $file->version?->version_number ?? $file->document->current_version ?? 1;

        $this->activityService->log(
            $isDownload ? VaultActivityLog::TYPE_DOCUMENT_DOWNLOADED : VaultActivityLog::TYPE_DOCUMENT_PREVIEWED,
            ($isDownload ? 'Downloaded' : 'Previewed') . " \"{$file->file_original_name}\" of \"{$file->document->title}\" (v{$verNum}).",
            $file->document,
            $verNum,
            $this->authUser(),
            $request
        );

        return $this->fileService->stream(
            $file->file_path,
            $file->file_original_name,
            $file->file_mime,
            $isDownload,
            $file->file_checksum
        );
    }

    /**
     * STOP POLICY / DOCUMENT (Discontinue reminders while preserving all files & version history)
     */
    public function stopDocument(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $document = VaultDocument::with('category')->findOrFail($id);
        $this->assertVaultCategoryAccess($document->category, true);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $actor = $this->authUser();
        $userId = isset($actor['id']) ? (int) $actor['id'] : null;
        $reason = isset($validated['reason']) && trim((string) $validated['reason']) !== ''
            ? trim((string) $validated['reason'])
            : null;

        DB::transaction(function () use ($document, $reason, $userId) {
            $document->status = VaultDocument::STATUS_STOPPED;
            $document->stopped_at = now();
            $document->stopped_reason = $reason;
            $document->stopped_by = $userId;
            $document->updated_by = $userId;
            $document->save();
        });

        $document->refresh()->load('category');
        $this->notificationService->resolveStaleExpiryNotifications($document);
        $this->notificationService->recordStoppedNotification($document, $reason, $userId);

        $kind = $document->is_insurance ? 'policy' : 'document';
        $desc = "Stopped {$kind} \"{$document->title}\" (expiry reminders disabled; files and version history preserved)."
            . ($reason ? " Reason: {$reason}" : '');

        $this->activityService->log(
            VaultActivityLog::TYPE_DOCUMENT_STOPPED,
            $desc,
            $document,
            $document->current_version,
            $actor,
            $request
        );

        $msg = ($document->is_insurance ? 'Insurance policy' : 'Document')
            . " \"{$document->title}\" stopped. Expiry reminders disabled while history remains preserved.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'document' => $document,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * RESUME STOPPED POLICY / DOCUMENT (Re-enables status tracking & expiry reminders)
     */
    public function resumeDocument(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $document = VaultDocument::with('category')->findOrFail($id);
        $this->assertVaultCategoryAccess($document->category, true);

        $actor = $this->authUser();
        $userId = isset($actor['id']) ? (int) $actor['id'] : null;

        DB::transaction(function () use ($document, $userId) {
            $document->status = VaultDocument::STATUS_ACTIVE;
            $document->stopped_at = null;
            $document->stopped_reason = null;
            $document->stopped_by = null;
            $document->updated_by = $userId;
            $document->save();
        });

        $document->refresh()->load('category');
        $this->notificationService->syncForDocument($document);

        $kind = $document->is_insurance ? 'policy' : 'document';
        $this->activityService->log(
            VaultActivityLog::TYPE_DOCUMENT_RESUMED,
            "Resumed {$kind} \"{$document->title}\" (status tracking and expiry reminders re-enabled).",
            $document,
            $document->current_version,
            $actor,
            $request
        );

        $msg = ($document->is_insurance ? 'Insurance policy' : 'Document')
            . " \"{$document->title}\" resumed.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'document' => $document,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Soft Delete a Vault Document
     */
    public function destroyDocument(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $document = VaultDocument::with('category')->findOrFail($id);
        $this->assertVaultCategoryAccess($document->category, true);
        $actor = $this->authUser();

        $document->updated_by = isset($actor['id']) ? (int) $actor['id'] : null;
        $document->save();
        $document->delete();

        $this->notificationService->resolveStaleExpiryNotifications($document);
        $this->activityService->log(
            VaultActivityLog::TYPE_DOCUMENT_UPDATED,
            "Archived/removed document \"{$document->title}\".",
            $document,
            $document->current_version,
            $actor,
            $request
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Document removed from active vault.',
            ]);
        }

        return redirect()->back()->with('success', 'Document removed from active vault.');
    }

    /**
     * Legacy route fallbacks (keep old links redirecting cleanly to the 6 canonical pages)
     */
    public function documents(Request $request)
    {
        return redirect($this->resolveBasePath($request) . '/home' . ($request->getQueryString() ? '?' . $request->getQueryString() : ''));
    }

    public function reminders(Request $request)
    {
        $this->assertMonitoringAccess($request);
        return redirect($this->resolveBasePath($request) . '/notifications');
    }

    public function sendDueReminders(Request $request)
    {
        $this->assertMonitoringAccess($request);
        $result = $this->reminderService->dispatchDueReminders(
            force: $request->boolean('force', true),
            triggeredBy: $this->authUser()['id'] ?? null,
        );

        $msg = "Expiry reminders refreshed ({$result['vault_notifications_created']} new milestone alert(s)).";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => $msg, 'stats' => $result]);
        }

        return redirect()->back()->with('success', $msg);
    }

    public function streamRenewalFile(Request $request, $param1 = null, $param2 = null)
    {
        $id = $this->resolveIdParam($param1, $param2);
        $renewal = VaultDocumentRenewal::with('document.category')->findOrFail($id);
        $this->assertVaultCategoryAccess($renewal->document?->category, false);

        return $this->fileService->stream(
            $renewal->previous_file_path,
            $renewal->previous_file_name,
            $renewal->previous_file_mime,
            $request->boolean('download')
        );
    }

    public function stylesheet()
    {
        $path = public_path('css/vault.css');
        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
