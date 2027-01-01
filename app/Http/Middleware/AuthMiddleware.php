<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AuthMiddleware
{
    public function handle(Request $request, Closure $next, ...$roles)
    {
        $user = session('auth_user');

        if (!$user) {
            return redirect()->route('global.login')->with('error', 'Please login to continue.');
        }

        // Live sync permissions and status from database on every request
        $hasConfiguredPerms = isset($user['permissions']) && $user['permissions'] !== null;
        $hasExplicitSessionSlug = !empty($user['login_slug']);
        $dbUser = null;
        if (isset($user['id'])) {
            $dbUser = \App\Models\User::find($user['id']);
            if (!$dbUser) {
                session()->forget('auth_user');
                if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Session invalid. Please login again.'], 401);
                }
                return redirect()->route('global.login')->with('error', 'Your session has expired. Please login again.');
            }
            if ($dbUser->status === 'BLOCKED') {
                session()->forget('auth_user');
                if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Your account has been blocked.'], 403);
                }
                return redirect()->route('global.login')->with('error', 'Your account has been blocked.');
            }
            $user['name'] = $dbUser->name;
            $user['branch'] = $dbUser->branch;
            if ($dbUser->permissions !== null) {
                $user['permissions'] = $dbUser->permissions;
                $hasConfiguredPerms = true;
            } else {
                $hasConfiguredPerms = false;
            }
            $user['role'] = $dbUser->role;
            if ($hasExplicitSessionSlug) {
                $user['login_slug'] = $this->resolveAuthoritativeUserSlug($user, $dbUser);
            }
            session(['auth_user' => $user]);
        }

        $userRoleUpper = strtoupper($user['role'] ?? '');

        // Strict URL slug ownership check: block cross-user / cross-panel URL hijacking for all non-Admin roles
        $reqSeg1Raw = (string) ($request->segment(1) === 'public' ? $request->segment(2) : $request->segment(1));
        $reqSeg1Lower = strtolower(trim($reqSeg1Raw));
        $isGlobalDispatchDetailsHelper = !$hasExplicitSessionSlug && $request->is('dispatch/order-details/*');
        if ($userRoleUpper !== 'ADMIN' && !$isGlobalDispatchDetailsHelper && preg_match('/^(admin|sub_admin|subadmin|multi_user|multiuser|stock_manager|stockmanager|cashier|sales|dispatch|attendance|vault_hub|vaulthub|raw|semi|finished)\d*$/i', $reqSeg1Lower)) {
            $normalizedReqSeg1 = $this->normalizeRoleSlug($reqSeg1Lower);
            if ($hasExplicitSessionSlug) {
                $expectedSlug = $this->normalizeRoleSlug((string) $user['login_slug']);
                $isSlugAllowed = ($normalizedReqSeg1 === $expectedSlug);
            } else {
                $reqBaseRole = preg_replace('/\d+$/', '', $normalizedReqSeg1);
                $isSlugAllowed = ($reqBaseRole === strtolower($userRoleUpper));
            }
            if (!$isSlugAllowed) {
                if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Unauthorized. You cannot access another user or panel URL.'], 403);
                }
                abort(403, 'Unauthorized. You cannot access another user or panel URL.');
            }
        }

        if (!empty($roles) && !in_array($userRoleUpper, array_map('strtoupper', $roles))) {
            if (in_array($userRoleUpper, ['SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER'])) {
                // Allowed into middleware check for granular module evaluation below
            } else {
                abort(403, 'Unauthorized. You do not have access to this section.');
            }
        }

        // Granular permission check for SUB_ADMIN, MULTI_USER, STOCK_MANAGER, and VAULT_HUB
        if (in_array($userRoleUpper, ['SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER', 'VAULT_HUB'])) {
            $pathLower = strtolower($request->path());
            $isExport = str_ends_with($pathLower, '/pdf')
                || str_ends_with($pathLower, '/csv')
                || str_contains($pathLower, '/pdf/')
                || str_contains($pathLower, '/csv/')
                || str_contains($pathLower, 'download-lr')
                || str_contains($pathLower, 'download-multiple-lr');
            $isWrite = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE']) && !$isExport;
            $moduleKey = $this->resolveModuleKey($request);

            // Skip strict checks ONLY for explicit safe self-service routes (profile, logout, user notifications API)
            if ($moduleKey === null) {
                view()->share('isReadOnly', false);
                view()->share('authUser', $user);
                return $next($request);
            }

            if (in_array($moduleKey, ['__admin_only__', '__unmapped_denied__'], true)) {
                if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Unauthorized. Access to this endpoint is restricted.'], 403);
                }
                abort(403, 'Unauthorized. Access to this endpoint is restricted.');
            }

            $reqSeg1 = strtolower((string) ($request->segment(1) === 'public' ? $request->segment(2) : $request->segment(1)));
            if (
                in_array($moduleKey, ['vault_hub_notifications', 'vault_hub_activity_log'], true)
                && ($userRoleUpper === 'VAULT_HUB' || str_starts_with($reqSeg1, 'vault_hub'))
            ) {
                if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Unauthorized. Vault Monitoring is available in Admin Vault Management only.'], 403);
                }
                abort(403, 'Unauthorized. Vault Monitoring is available in Admin Vault Management only.');
            }

            if (
                $userRoleUpper === 'MULTI_USER'
                && in_array($moduleKey, ['admin_categories', 'cashier_categories', 'cashier_history'], true)
            ) {
                if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Unauthorized. This legacy page is disabled for Multi User accounts.'], 403);
                }
                abort(403, 'Unauthorized. This legacy page is disabled for Multi User accounts.');
            }

            $userPermissions = $user['permissions'] ?? [];
            if (is_string($userPermissions)) {
                $userPermissions = json_decode($userPermissions, true) ?: [];
            }
            if (!is_array($userPermissions)) {
                $userPermissions = [];
            }

            // Normalise permissions for case-insensitive and string matching
            $normalizedPerms = [];
            foreach ($userPermissions as $p) {
                if (is_string($p)) {
                    $normalizedPerms[] = strtolower(trim($p));
                } elseif (is_numeric($p)) {
                    $normalizedPerms[] = (int)$p;
                }
            }

            // Check module equivalents so admin and stock_manager permissions align
            $moduleEquivalents = [
                'sales_order_pdf' => [
                    'sales_order_pdf',
                    'sales_history',
                    'sales_action',
                    'sales_home',
                    'dispatch_report',
                    'dispatch_history',
                    'dispatch_home',
                    'dispatch_action',
                    'admin_dispatch_activity',
                    'admin_dashboard',
                ],
                'admin_stock' => ['admin_stock', 'stock_manager_stock'],
                'stock_manager_stock' => ['stock_manager_stock', 'admin_stock'],
                'admin_products' => ['admin_products', 'stock_manager_products'],
                'stock_manager_products' => ['stock_manager_products', 'admin_products'],
                'admin_grades' => ['admin_grades', 'stock_manager_grades'],
                'stock_manager_grades' => ['stock_manager_grades', 'admin_grades'],
                'admin_locations' => ['admin_locations', 'stock_manager_locations'],
                'stock_manager_locations' => ['stock_manager_locations', 'admin_locations'],
                'admin_po' => ['admin_po', 'stock_manager_po'],
                'stock_manager_po' => ['stock_manager_po', 'admin_po'],
                'admin_categories' => ['admin_categories', 'cashier_categories'],
                'cashier_categories' => ['cashier_categories', 'admin_categories'],
                'stock_manager_home' => ['stock_manager_home'],
                'admin_dashboard' => ['admin_dashboard'],
                'stock_locations_read' => [
                    'admin_stock',
                    'stock_manager_stock',
                    'stock_manager_action',
                    'admin_locations',
                    'stock_manager_locations',
                    'sales_action',
                    'dispatch_action',
                ],
                'stock_breakdown_read' => [
                    'admin_stock',
                    'stock_manager_stock',
                    'stock_manager_action',
                    'dispatch_action',
                    'dispatch_home',
                ],
                'cashier_bill_view' => ['cashier_action', 'cashier_history', 'cashier_ledger', 'admin_cashier_overview'],
                'cashier_pdf_read' => ['cashier_history', 'cashier_ledger', 'admin_cashier_overview'],
                'sales_history' => ['sales_history'],
                'sales_order_mutate' => ['sales_action', 'sales_history'],
                'cashier_bill_manage' => ['cashier_history', 'cashier_action', 'cashier_ledger', 'admin_cashier_overview'],
                'cashier_tx_manage' => ['cashier_history', 'cashier_ledger', 'cashier_action'],
                'dispatch_history' => ['dispatch_history', 'dispatch_report'],
                'dispatch_report' => ['dispatch_report', 'dispatch_history'],
                'dispatch_lr_read' => ['dispatch_history', 'dispatch_report', 'dispatch_action', 'sales_history', 'sales_action', 'admin_dispatch_activity', 'admin_dashboard'],
                'dispatch_lr_recover' => ['dispatch_history', 'dispatch_action', 'admin_dispatch_activity'],
                'dispatch_update_lr' => ['dispatch_history', 'dispatch_action', 'dispatch_report', 'admin_dispatch_activity'],
                'dispatch_revert' => ['dispatch_history', 'dispatch_action', 'admin_dispatch_activity'],
                'dispatch_update' => ['dispatch_history', 'dispatch_action', 'admin_dispatch_activity'],
                'attendance_dashboard' => ['attendance_dashboard', 'attendance_home', 'attendance', 'admin_attendance'],
                'attendance_daily' => ['attendance_daily', 'daily', 'attendance_entry', 'admin_attendance'],
                'attendance_departments' => ['attendance_departments', 'attendance_department', 'departments', 'admin_attendance'],
                'attendance_workers' => ['attendance_workers', 'attendance_worker', 'workers', 'team', 'admin_attendance'],
                'attendance_reports' => ['attendance_reports', 'attendance_history', 'reports', 'history', 'admin_attendance'],
                'admin_attendance' => ['admin_attendance'],
                'vault_hub_home' => ['vault_hub_home', 'vault_hub_documents', 'admin_company_vault'],
                'vault_hub_certificates' => ['vault_hub_certificates', 'vault_hub_documents', 'admin_company_vault'],
                'vault_hub_insurance' => ['vault_hub_insurance', 'vault_hub_documents', 'admin_company_vault'],
                'vault_hub_other_documents' => ['vault_hub_other_documents', 'vault_hub_documents', 'admin_company_vault'],
                'vault_hub_notifications' => ['vault_hub_notifications', 'vault_hub_reminders', 'admin_company_vault'],
                'vault_hub_activity_log' => ['vault_hub_activity_log', 'admin_company_vault'],
                'vault_hub_document_read' => [
                    'vault_hub_home', 'vault_hub_certificates', 'vault_hub_insurance', 'vault_hub_other_documents',
                    'vault_hub_notifications', 'vault_hub_documents', 'vault_hub_reminders', 'vault_hub_action', 'admin_company_vault',
                ],
                'vault_hub_document_write' => [
                    'vault_hub_home', 'vault_hub_certificates', 'vault_hub_insurance', 'vault_hub_other_documents',
                    'vault_hub_documents', 'vault_hub_action', 'admin_company_vault',
                ],
                'admin_company_vault' => ['admin_company_vault'],
                'admin_company_vault_strict' => ['admin_company_vault'],
            ];
            $keysToCheck = $moduleEquivalents[$moduleKey] ?? [$moduleKey];

            // Fallback flag for whether granular (view_/edit_) permissions are configured at all
            $hasAnyModulePerm = false;
            foreach ($normalizedPerms as $np) {
                if (is_string($np) && (str_starts_with($np, 'view_') || str_starts_with($np, 'edit_'))) {
                    $hasAnyModulePerm = true;
                    break;
                }
            }

            // 1. Check Edit (Write) Access: requires explicit edit permission or can_manage
            $hasEdit = false;
            if (in_array('can_manage', $normalizedPerms, true)) {
                $hasEdit = true;
            } else {
                foreach ($keysToCheck as $k) {
                    if (
                        in_array('edit_' . $k, $normalizedPerms, true) ||
                        in_array('edit_module_' . $k, $normalizedPerms, true) ||
                        (!$hasAnyModulePerm && (in_array($k, $normalizedPerms, true) || in_array('module_' . $k, $normalizedPerms, true)))
                    ) {
                        $hasEdit = true;
                        break;
                    }
                }
            }

            // 2. Check View (Read) Access: Edit automatically grants View
            $hasView = false;
            if ($hasEdit || in_array('can_manage', $normalizedPerms, true)) {
                $hasView = true;
            } else {
                foreach ($keysToCheck as $k) {
                    if (
                        in_array('view_' . $k, $normalizedPerms, true) ||
                        in_array('module_' . $k, $normalizedPerms, true) ||
                        in_array($k, $normalizedPerms, true)
                    ) {
                        $hasView = true;
                        break;
                    }
                }
            }

            // If user has assigned departments in attendance, grant view access to attendance modules
            $hasAssignedDepts = false;
            foreach ($normalizedPerms as $np) {
                if (is_numeric($np) && (int)$np > 0) {
                    $hasAssignedDepts = true;
                    break;
                }
            }
            if (str_starts_with($moduleKey, 'attendance_') && $hasAssignedDepts) {
                $hasView = true;
            }

            // If user has access to attendance dashboard, grant view access to attendance daily (as dashboard links to daily records)
            if ($moduleKey === 'attendance_daily' && (in_array('view_attendance_dashboard', $normalizedPerms, true) || in_array('edit_attendance_dashboard', $normalizedPerms, true))) {
                $hasView = true;
            }

            if (!$hasAnyModulePerm && empty($normalizedPerms)) {
                if ($user['role'] === 'STOCK_MANAGER' && !$hasConfiguredPerms && (str_starts_with($moduleKey, 'stock_manager_') || in_array($moduleKey, ['admin_categories', 'cashier_categories', 'stock_locations_read', 'stock_breakdown_read'], true))) {
                    $hasView = true;
                    $hasEdit = true;
                } elseif ($user['role'] === 'VAULT_HUB' && in_array($moduleKey, [
                    'vault_hub_home',
                    'vault_hub_certificates',
                    'vault_hub_insurance',
                    'vault_hub_other_documents',
                    'vault_hub_document_read',
                    'vault_hub_document_write',
                ], true)) {
                    // Legacy / default VAULT_HUB accounts without custom restrictions retain full 4-vault access (without Monitoring)
                    $hasView = true;
                    $hasEdit = true;
                } elseif (in_array($user['role'], ['SUB_ADMIN', 'MULTI_USER'], true) && !$hasConfiguredPerms && in_array($moduleKey, ['admin_dashboard', 'stock_manager_home'])) {
                    $hasView = true;
                    $hasEdit = false;
                }
            }

            // Deny if no View access
            if (!$hasView) {
                // Only redirect landing /home requests to the user's first permitted module; all specific section URLs strictly return 403
                $shouldRedirectLandingHome = $request->isMethod('GET') && (
                    $moduleKey === 'stock_manager_home'
                    || ($moduleKey === 'vault_hub_home' && $userRoleUpper === 'VAULT_HUB')
                );
                if ($shouldRedirectLandingHome) {
                    $firstUrl = $this->getFirstPermittedUrl($user, $normalizedPerms, $request);
                    if ($firstUrl && $firstUrl !== $request->url()) {
                        return redirect($firstUrl);
                    }
                }

                if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Unauthorized. You do not have View access to this section.'], 403);
                }
                abort(403, 'Unauthorized. You do not have View access to this section.');
            }

            $isReadOnly = !$hasEdit;
            view()->share('isReadOnly', $isReadOnly);

            // Block write requests if user only has View-Only permission
            if ($isWrite && !$hasEdit) {
                if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Unauthorized. You only have View-Only permissions for this section.'], 403);
                }
                return redirect()->back()->with('error', 'Unauthorized. You only have View-Only permissions for this section.');
            }
        } else {
            view()->share('isReadOnly', false);
        }

        // Share user with all views
        view()->share('authUser', $user);

        return $next($request);
    }

    /**
     * Map request path to canonical permission module key
     */
    protected function resolveModuleKey(Request $request): ?string
    {
        $path = trim($request->path(), '/');
        $segments = explode('/', $path);
        if (strtolower($segments[0] ?? '') === 'public') {
            array_shift($segments);
        }

        $seg1 = strtolower($segments[0] ?? '');
        $seg2 = strtolower($segments[1] ?? 'home');
        $seg3 = strtolower($segments[2] ?? '');
        $seg4 = strtolower($segments[3] ?? '');

        // Skip explicit safe self-service auth/session/user-notification helpers
        if (in_array($seg1, ['logout'], true) || in_array($seg2, ['profile', 'logout'], true)) {
            return null;
        }
        if ($seg1 === 'notifications' && $seg2 === 'subscribe') {
            return null;
        }
        if ($seg1 === 'api') {
            if ($seg2 === 'notifications') return null;
            if ($seg2 === 'locations') {
                return $request->isMethod('GET') ? 'stock_locations_read' : 'stock_manager_locations';
            }
            if ($seg2 === 'stock' && $seg3 === 'locations') {
                if ($seg4 === 'transfer') return 'stock_manager_stock';
                return $request->isMethod('GET') ? 'stock_breakdown_read' : 'stock_manager_stock';
            }
            if ($seg2 === 'dispatch' && $seg3 === 'order-details') {
                return 'dispatch_lr_read';
            }
            return '__unmapped_denied__';
        }

        // Check if $seg1 is a role or user slug prefix (e.g. admin, sub_admin, multi_user, cashier, vault_hub, etc.)
        $isRoleSlug = preg_match('/^(admin|sub_admin|subadmin|multi_user|multiuser|stock_manager|stockmanager|cashier|sales|dispatch|attendance|vault_hub|vaulthub|raw|semi|finished)\d*$/i', $seg1);

        if ($isRoleSlug) {
            $prefix = preg_replace('/\d+$/', '', $seg1);
            if ($prefix === 'subadmin') $prefix = 'sub_admin';
            if ($prefix === 'multiuser') $prefix = 'multi_user';
            if ($prefix === 'stockmanager') $prefix = 'stock_manager';
            if ($prefix === 'vaulthub') $prefix = 'vault_hub';
            $section = $seg2;
            $action = $seg3;
            $subaction = $seg4;
        } else {
            $prefix = '';
            $section = $seg1;
            $action = $seg2;
            $subaction = $seg3;
        }
        $extra = strtolower($segments[$isRoleSlug ? 4 : 3] ?? '');

        if (in_array($section, ['debug-notifications', 'debug-check-sub'], true)) {
            return '__admin_only__';
        }

        // Nested /{slug}/admin/* aliases must also enforce explicit module permissions (fail-closed)
        if ($section === 'admin' && $prefix !== '') {
            if ($action === 'stock') return 'admin_stock';
            if ($action === 'logs') return 'admin_logs';
            if ($action === 'sales') return 'sales_history';
            if ($action === 'dispatch') return 'dispatch_history';
            if ($action === 'cashier') {
                if ($subaction === 'bill') return 'cashier_bill_view';
                if (in_array($subaction, ['auto-recover-bills', 'restore-bill-archive'], true)) return 'cashier_bill_manage';
                return 'cashier_ledger';
            }
            if ($action === 'attendance') return 'attendance_daily';
            if ($action === 'notifications') return '__admin_only__';
            return '__admin_only__';
        }

        // Prefixed API helpers (must strictly enforce read/write module permissions)
        if ($section === 'api') {
            if ($action === 'notifications') return null;
            if ($action === 'locations') {
                return $request->isMethod('GET') ? 'stock_locations_read' : 'stock_manager_locations';
            }
            if ($action === 'stock' && $subaction === 'locations') {
                if ($extra === 'transfer') return 'stock_manager_stock';
                return $request->isMethod('GET') ? 'stock_breakdown_read' : 'stock_manager_stock';
            }
            if ($action === 'dispatch') {
                return $subaction === 'order-details' ? 'dispatch_lr_read' : 'dispatch_action';
            }
            return '__unmapped_denied__';
        }

        // 1. Attendance module
        if ($section === 'attendance' || $prefix === 'attendance' || in_array($section, ['attendance', 'departments', 'workers', 'daily', 'team', 'reports'])) {
            $attSub = ($section === 'attendance') ? $action : $section;
            if (in_array($attSub, ['dashboard', 'home', ''])) return 'attendance_dashboard';
            if (in_array($attSub, ['departments', 'department'])) return 'attendance_departments';
            if (in_array($attSub, ['workers', 'worker', 'team'])) return 'attendance_workers';
            if (in_array($attSub, ['daily', 'clear'])) return 'attendance_daily';
            if (in_array($attSub, ['reports', 'history', 'report'])) return 'attendance_reports';
            return 'attendance_dashboard';
        }

        // 2. Cashier module
        if ($section === 'cashier' || $prefix === 'cashier') {
            $cashierSub = ($section === 'cashier') ? $action : $section;
            if ($cashierSub === 'bill') {
                if ($request->isMethod('GET') || $subaction === 'view' || $extra === 'view') {
                    return 'cashier_bill_view';
                }
                return 'cashier_bill_manage';
            }
            if ($cashierSub === 'action' && in_array($request->method(), ['PUT', 'DELETE'], true)) {
                return 'cashier_tx_manage';
            }
            if (in_array($cashierSub, ['auto-recover-bills', 'restore-bill-archive'], true)) {
                return 'cashier_bill_manage';
            }
            if ($cashierSub === 'history' && ($subaction === 'pdf' || in_array('pdf', $segments, true))) {
                return 'cashier_pdf_read';
            }
            if ($cashierSub === 'clear') return 'cashier_ledger';
            if (in_array($cashierSub, ['action', 'home'])) return 'cashier_action';
            if (in_array($cashierSub, ['history'])) return 'cashier_history';
            if (in_array($cashierSub, ['ledger'])) return 'cashier_ledger';
            if (in_array($cashierSub, ['categories', 'category'])) return 'admin_categories';
            if (in_array($cashierSub, ['products'])) return 'admin_products';
            if (in_array($cashierSub, ['grades'])) return 'admin_grades';
            if (in_array($cashierSub, ['locations'])) return 'admin_locations';
            if (in_array($cashierSub, ['stock'])) return 'admin_stock';
            return 'cashier_action';
        }
        if ($section === 'restore-bill-archive') {
            return 'cashier_bill_manage';
        }
        if ($section === 'bill') {
            if ($request->isMethod('GET') || $action === 'view' || $subaction === 'view') {
                return 'cashier_bill_view';
            }
            return 'cashier_bill_manage';
        }

        // 3. Sales module
        if ($section === 'sales' || $prefix === 'sales') {
            $salesSub = ($section === 'sales') ? $action : $section;
            if ($salesSub === 'clear') return 'sales_history';
            if (in_array($salesSub, ['home', 'dashboard', ''])) return 'sales_home';
            if ($salesSub === 'order' && ($subaction === 'pdf' || in_array('pdf', $segments))) return 'sales_order_pdf';
            if ($salesSub === 'order' && (
                $extra === 'cancel'
                || $extra === 'delete'
                || $request->isMethod('DELETE')
                || (!empty($subaction) && ctype_digit((string) $subaction))
            )) {
                return 'sales_order_mutate';
            }
            if ($salesSub === 'action' && ($request->filled('edit') || $request->filled('order_id'))) {
                return 'sales_order_mutate';
            }
            if (in_array($salesSub, ['action', 'order', 'company', 'transport'])) return 'sales_action';
            if (in_array($salesSub, ['download-lr', 'download-multiple-lr', 'view-lr'])) return 'dispatch_lr_read';
            if (in_array($salesSub, ['history'])) return 'sales_history';
            return 'sales_action';
        }
        if (in_array($section, ['order', 'company', 'transport'])) {
            if ($action === 'pdf' || $subaction === 'pdf' || in_array('pdf', $segments)) {
                return 'sales_order_pdf';
            }
            if ($section === 'order' && (
                $subaction === 'cancel'
                || $subaction === 'delete'
                || $request->isMethod('DELETE')
                || (!empty($action) && ctype_digit((string) $action))
            )) {
                return 'sales_order_mutate';
            }
            return 'sales_action';
        }

        // 4. Dispatch module
        if ($section === 'dispatch' || $prefix === 'dispatch') {
            $dispSub = ($section === 'dispatch') ? $action : $section;
            if ($dispSub === 'clear') return 'dispatch_history';
            if ($dispSub === 'order' && in_array('pdf', $segments)) return 'sales_order_pdf';
            if ($dispSub === 'order-details') return 'dispatch_lr_read';
            if (in_array($dispSub, ['home', 'dashboard', ''])) return 'dispatch_home';
            if ($dispSub === 'update-lr') return 'dispatch_update_lr';
            if ($dispSub === 'revert') return 'dispatch_revert';
            if (in_array($dispSub, ['update', 'dispatch-update'])) return 'dispatch_update';
            if (in_array($dispSub, ['action'])) return 'dispatch_action';
            if (in_array($dispSub, ['download-lr', 'download-multiple-lr', 'view-lr'])) return 'dispatch_lr_read';
            if (in_array($dispSub, ['restore-lr-archive', 'clear-missing-lr', 'auto-recover-lr'])) return 'dispatch_lr_recover';
            if (in_array($dispSub, ['history', 'pdf'])) return 'dispatch_history';
            if (in_array($dispSub, ['report'])) return 'dispatch_report';
            return 'dispatch_action';
        }

        if ($section === 'update-lr') return 'dispatch_update_lr';
        if ($section === 'revert') return 'dispatch_revert';
        if (in_array($section, ['download-lr', 'download-multiple-lr', 'view-lr'])) return 'dispatch_lr_read';
        if (in_array($section, ['restore-lr-archive', 'clear-missing-lr', 'auto-recover-lr'])) return 'dispatch_lr_recover';

        // API stock transfer endpoints (must enforce edit_stock_manager_stock / edit_admin_stock)
        if ($section === 'api' && $action === 'stock' && $subaction === 'locations' && $extra === 'transfer') {
            return 'stock_manager_stock';
        }

        // 5. Stock Manager panel routes
        if (in_array($section, ['stock-manager', 'stock_manager']) || $prefix === 'stock_manager') {
            $smSub = in_array($section, ['stock-manager', 'stock_manager']) ? $action : $section;
            $smArg = in_array($section, ['stock-manager', 'stock_manager']) ? $subaction : $action;
            if (in_array($smSub, ['home', 'dashboard', ''])) return 'stock_manager_home';
            if ($smSub === 'action' && in_array($request->method(), ['PUT', 'DELETE'], true)) return 'cashier_tx_manage';
            if (in_array($smSub, ['action', 'outward'])) return 'stock_manager_action';
            if ($smSub === 'stock' && $smArg === 'note') return 'stock_manager_history';
            if (in_array($smSub, ['stock', 'live', 'adjust', 'limit', 'rate', 'delete', 'bulk-add', 'product'])) return 'stock_manager_stock';
            if (in_array($smSub, ['po'])) return 'stock_manager_po';
            if (in_array($smSub, ['history', 'note'])) return 'stock_manager_history';
            if (in_array($smSub, ['products'])) return 'stock_manager_products';
            if (in_array($smSub, ['grades'])) return 'stock_manager_grades';
            if (in_array($smSub, ['locations'])) return 'stock_manager_locations';
            if (in_array($smSub, ['categories'])) return 'admin_categories';
            if (in_array($smSub, ['dispatch-activity'])) return 'admin_dispatch_activity';
            if (in_array($smSub, ['cashier-overview'])) return 'admin_cashier_overview';
            if (in_array($smSub, ['users', 'branches'])) return 'admin_users';
            return 'stock_manager_home';
        }

        // 5b. Vault Hub / Company Vault panel routes
        if (in_array($section, ['vault-hub', 'vault_hub', 'company-vault', 'vault-management']) || $prefix === 'vault_hub') {
            if ($section === 'vault-management') {
                return str_starts_with($prefix, 'multi_user') ? 'admin_company_vault_strict' : 'vault_hub_document_read';
            }
            $vhSub = in_array($section, ['vault-hub', 'vault_hub']) ? $action : $section;
            if (in_array($vhSub, ['home', 'dashboard', '', 'company-vault', 'documents'])) return 'vault_hub_home';
            if (in_array($vhSub, ['certificates'])) return 'vault_hub_certificates';
            if (in_array($vhSub, ['insurance'])) return 'vault_hub_insurance';
            if (in_array($vhSub, ['other-documents'])) return 'vault_hub_other_documents';
            if (in_array($vhSub, ['notifications', 'reminders'])) return 'vault_hub_notifications';
            if (in_array($vhSub, ['activity-log'])) return 'vault_hub_activity_log';
            if (in_array($vhSub, ['upload', 'action'])) return 'vault_hub_document_write';
            if (in_array($vhSub, ['document', 'version', 'renewal', 'file'])) {
                if ($request->isMethod('GET')) {
                    return 'vault_hub_document_read';
                }
                return 'vault_hub_document_write';
            }
            return 'vault_hub_home';
        }

        // 6. Admin Panel routes (or under admin / sub_admin / multi_user prefix)
        if (in_array($section, ['home', 'dashboard', ''])) {
            if (in_array($prefix, ['sub_admin', 'multi_user', 'stock_manager'], true) && in_array($section, ['home', ''])) {
                return 'stock_manager_home';
            }
            return 'admin_dashboard';
        }
        if ($section === 'order-details') return 'dispatch_lr_read';
        if ($section === 'pdf') return 'dispatch_history';
        if ($section === 'action' && in_array($request->method(), ['PUT', 'DELETE'], true)) return 'cashier_tx_manage';
        if (in_array($section, ['action', 'outward'])) return 'stock_manager_action';
        if (in_array($section, ['history'])) {
            if ($action === 'all-sheets') return 'attendance_reports';
            if ($action === 'cashier' || $action === 'pdf') return 'cashier_pdf_read';
            if ($action === 'dispatch' || $subaction === 'dispatch') return 'dispatch_history';
            if ($action === 'sales' || $subaction === 'sales') return 'sales_history';
            return 'stock_manager_history';
        }
        if (in_array($section, ['users', 'branches'])) return 'admin_users';
        if (in_array($section, ['products'])) return 'admin_products';
        if ($section === 'stock' && $action === 'note') return 'stock_manager_history';
        if (in_array($section, ['stock', 'product'])) return 'admin_stock';
        if (in_array($section, ['po'])) return 'admin_po';
        if (in_array($section, ['logs', 'cashier-logs'])) return 'admin_logs';
        if (in_array($section, ['grades'])) return 'admin_grades';
        if (in_array($section, ['locations'])) return 'admin_locations';
        if (in_array($section, ['dispatch-activity'])) return 'admin_dispatch_activity';
        if (in_array($section, ['cashier-overview'])) return 'admin_cashier_overview';
        if (in_array($section, ['categories', 'category'])) return 'admin_categories';
        if (in_array($section, ['notifications'])) return 'admin_notifications';

        return '__unmapped_denied__';
    }

    protected function normalizeRoleSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $base = preg_replace('/\d+$/', '', $slug);
        $num = substr($slug, strlen((string) $base));
        $base = match ($base) {
            'subadmin' => 'sub_admin',
            'multiuser' => 'multi_user',
            'stockmanager' => 'stock_manager',
            'vaulthub' => 'vault_hub',
            default => $base,
        };
        return $base . $num;
    }

    protected function computeCanonicalSlugForUser(\App\Models\User $targetUser): string
    {
        $disabledPanels = ['RAW', 'SEMI', 'FINISHED'];
        $allUsers = \App\Models\User::where('status', 'ACTIVE')
            ->whereNotIn('role', $disabledPanels)
            ->orderBy('role')
            ->orderBy('id')
            ->get(['id', 'role']);
        $roleCounts = [];
        foreach ($allUsers as $u) {
            $r = strtolower((string) $u->role);
            if (!isset($roleCounts[$r])) {
                $roleCounts[$r] = 1;
                $slug = $r;
            } else {
                $roleCounts[$r]++;
                $slug = $r . $roleCounts[$r];
            }
            if ((int) $u->id === (int) $targetUser->id) {
                return $slug;
            }
        }
        return strtolower((string) $targetUser->role);
    }

    protected function resolveAuthoritativeUserSlug(array $user, \App\Models\User $dbUser): string
    {
        $roleBase = strtolower((string) $dbUser->role);
        $sessSlug = $this->normalizeRoleSlug((string) ($user['login_slug'] ?? ''));
        if ($sessSlug !== '' && preg_match('/^' . preg_quote($roleBase, '/') . '\d*$/', $sessSlug)) {
            return $sessSlug;
        }
        return $this->computeCanonicalSlugForUser($dbUser);
    }

    /**
     * Get the first permitted URL for a user to redirect to
     */
    protected function getFirstPermittedUrl(array $user, array $normalizedPerms, ?Request $request = null): ?string
    {
        $slug = $user['login_slug'] ?? ($request?->segment(1) ?: strtolower($user['role'] ?? 'sub_admin'));
        $isSubAdmin = in_array($user['role'] ?? '', ['SUB_ADMIN', 'MULTI_USER'], true);
        $vaultPrefix = $isSubAdmin ? '/' . $slug . '/vault-hub' : '/' . ($user['role'] === 'VAULT_HUB' ? $slug : 'vault_hub');

        $routeMap = [
            'admin_dashboard'         => '/' . $slug . '/dashboard',
            'admin_users'             => '/' . $slug . '/users',
            'admin_stock'             => '/' . $slug . '/stock',
            'admin_products'          => '/' . $slug . '/products',
            'admin_grades'            => '/' . $slug . '/grades',
            'admin_locations'         => '/' . $slug . '/locations',
            'admin_po'                => '/' . $slug . '/po',
            'admin_dispatch_activity' => '/' . $slug . '/dispatch-activity',
            'admin_cashier_overview'  => '/' . $slug . '/cashier-overview',
            'admin_company_vault'     => $isSubAdmin ? '/' . $slug . '/vault-management' : $vaultPrefix . '/home',
            'admin_attendance'        => '/' . $slug . '/attendance/dashboard',
            'admin_notifications'     => '/' . $slug . '/notifications',
            'admin_logs'              => '/' . $slug . '/logs',
            'stock_manager_home'      => '/' . $slug . '/home',
            'stock_manager_action'    => $isSubAdmin ? '/' . $slug . '/stock-manager/action' : '/' . $slug . '/action',
            'stock_manager_stock'     => $isSubAdmin ? '/' . $slug . '/stock-manager/stock' : '/' . $slug . '/stock',
            'stock_manager_po'        => $isSubAdmin ? '/' . $slug . '/stock-manager/po' : '/' . $slug . '/po',
            'stock_manager_history'   => $isSubAdmin ? '/' . $slug . '/stock-manager/history' : '/' . $slug . '/history',
            'stock_manager_products'  => $isSubAdmin ? '/' . $slug . '/stock-manager/products' : '/' . $slug . '/products',
            'stock_manager_grades'    => $isSubAdmin ? '/' . $slug . '/stock-manager/grades' : '/' . $slug . '/grades',
            'stock_manager_locations' => $isSubAdmin ? '/' . $slug . '/stock-manager/locations' : '/' . $slug . '/locations',
            'sales_home'              => '/' . $slug . '/sales/home',
            'sales_action'            => '/' . $slug . '/sales/action',
            'sales_history'           => '/' . $slug . '/sales/history',
            'dispatch_home'           => '/' . $slug . '/dispatch/home',
            'dispatch_action'         => '/' . $slug . '/dispatch/action',
            'dispatch_history'        => '/' . $slug . '/dispatch/history',
            'dispatch_report'         => '/' . $slug . '/dispatch/report',
            'cashier_action'          => $isSubAdmin ? '/' . $slug . '/cashier/action' : '/' . $slug . '/action',
            'cashier_ledger'          => $isSubAdmin ? '/' . $slug . '/cashier/ledger' : '/' . $slug . '/ledger',
            'attendance_dashboard'    => '/' . $slug . '/attendance/dashboard',
            'attendance_daily'        => '/' . $slug . '/attendance/daily',
            'attendance_departments'  => '/' . $slug . '/attendance/departments',
            'attendance_workers'      => '/' . $slug . '/attendance/workers',
            'attendance_reports'      => '/' . $slug . '/attendance/reports',
            'vault_hub_home'            => $vaultPrefix . '/home',
            'vault_hub_certificates'    => $vaultPrefix . '/certificates',
            'vault_hub_insurance'       => $vaultPrefix . '/insurance',
            'vault_hub_other_documents' => $vaultPrefix . '/other-documents',
        ];
        if (($user['role'] ?? '') === 'STOCK_MANAGER') {
            $routeMap['admin_categories'] = '/' . $slug . '/categories';
        } elseif (($user['role'] ?? '') === 'SUB_ADMIN') {
            $routeMap['cashier_history'] = '/' . $slug . '/cashier/history';
            $routeMap['vault_hub_notifications'] = $vaultPrefix . '/notifications';
            $routeMap['vault_hub_activity_log'] = $vaultPrefix . '/activity-log';
        }

        foreach ($routeMap as $k => $targetUrl) {
            if (
                in_array('view_' . $k, $normalizedPerms, true) ||
                in_array('edit_' . $k, $normalizedPerms, true) ||
                in_array('module_' . $k, $normalizedPerms, true) ||
                in_array($k, $normalizedPerms, true)
            ) {
                return $targetUrl;
            }
        }

        // If user has assigned departments, fallback to attendance dashboard
        foreach ($normalizedPerms as $np) {
            if (is_numeric($np) && (int)$np > 0) {
                return $isSubAdmin ? '/' . $slug . '/attendance/dashboard' : '/attendance/dashboard';
            }
        }

        return null;
    }
}

