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
        if (isset($user['id'])) {
            $dbUser = \App\Models\User::find($user['id']);
            if ($dbUser) {
                if ($dbUser->status === 'BLOCKED') {
                    session()->forget('auth_user');
                    return redirect()->route('global.login')->with('error', 'Your account has been blocked.');
                }
                if ($dbUser->permissions !== null) {
                    $user['permissions'] = $dbUser->permissions;
                    $hasConfiguredPerms = true;
                } else {
                    $hasConfiguredPerms = false;
                }
                $user['role'] = $dbUser->role;
                session(['auth_user' => $user]);
            }
        }

        $userRoleUpper = strtoupper($user['role'] ?? '');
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

            // Skip strict checks for routes that are not module-specific (profile, logout, notifications, etc.)
            if ($moduleKey === null) {
                view()->share('isReadOnly', false);
                view()->share('authUser', $user);
                return $next($request);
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
                    'stock_manager_home',
                    'stock_manager_stock',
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
                'stock_manager_home' => ['stock_manager_home', 'admin_dashboard'],
                'admin_dashboard' => ['admin_dashboard', 'stock_manager_home'],
                'sales_history' => ['sales_history'],
                'sales_order_mutate' => ['sales_action', 'sales_history'],
                'cashier_bill_manage' => ['cashier_history', 'cashier_action', 'cashier_ledger', 'admin_cashier_overview'],
                'cashier_tx_manage' => ['cashier_history', 'cashier_ledger', 'cashier_action'],
                'dispatch_history' => ['dispatch_history', 'dispatch_report'],
                'dispatch_report' => ['dispatch_report', 'dispatch_history'],
                'dispatch_lr_read' => ['dispatch_history', 'dispatch_report', 'dispatch_action', 'sales_history', 'sales_action', 'admin_dispatch_activity', 'admin_dashboard', 'stock_manager_home'],
                'dispatch_lr_recover' => ['dispatch_history', 'dispatch_action', 'admin_dispatch_activity'],
                'dispatch_update_lr' => ['dispatch_history', 'dispatch_action', 'dispatch_report', 'admin_dispatch_activity'],
                'dispatch_revert' => ['dispatch_history', 'dispatch_action', 'admin_dispatch_activity'],
                'dispatch_update' => ['dispatch_history', 'dispatch_action', 'admin_dispatch_activity'],
                'attendance_dashboard' => ['attendance_dashboard', 'attendance_home', 'attendance'],
                'attendance_daily' => ['attendance_daily', 'daily', 'attendance_entry'],
                'attendance_departments' => ['attendance_departments', 'attendance_department', 'departments'],
                'attendance_workers' => ['attendance_workers', 'attendance_worker', 'workers', 'team'],
                'attendance_reports' => ['attendance_reports', 'attendance_history', 'reports', 'history'],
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
                'admin_company_vault' => ['admin_company_vault', 'vault_hub_home', 'vault_hub_certificates'],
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
                if ($user['role'] === 'STOCK_MANAGER' && !$hasConfiguredPerms && (str_starts_with($moduleKey, 'stock_manager_') || in_array($moduleKey, ['admin_categories', 'cashier_categories']))) {
                    $hasView = true;
                    $hasEdit = true;
                } elseif ($user['role'] === 'VAULT_HUB' && str_starts_with($moduleKey, 'vault_hub_')) {
                    // Legacy / default VAULT_HUB accounts without custom restrictions retain full 6-page access
                    $hasView = true;
                    $hasEdit = true;
                } elseif (in_array($user['role'], ['SUB_ADMIN', 'MULTI_USER'], true) && !$hasConfiguredPerms && in_array($moduleKey, ['admin_dashboard', 'stock_manager_home'])) {
                    $hasView = true;
                    $hasEdit = false;
                }
            }

            // Deny if no View access
            if (!$hasView) {
                // If hitting the home/dashboard without view permission, redirect to their first permitted page
                if ($request->isMethod('GET') && in_array($moduleKey, ['admin_dashboard', 'stock_manager_home', 'vault_hub_home'])) {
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

        // Skip auth/session helpers
        if (in_array($seg1, ['logout', 'notifications']) || in_array($seg2, ['profile', 'logout'])) {
            return null;
        }
        if ($seg1 === 'api') {
            if ($seg2 === 'notifications') return null;
            if ($seg2 === 'locations') {
                return $request->isMethod('GET') ? null : 'stock_manager_locations';
            }
            if ($seg2 === 'stock' && $seg3 === 'locations') {
                if ($seg4 === 'transfer') return 'stock_manager_stock';
                return $request->isMethod('GET') ? null : 'stock_manager_stock';
            }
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

        // Prefixed API helpers (must work for any Stock Manager / Sub-Admin regardless of home permission)
        if ($section === 'api') {
            if ($action === 'notifications') return null;
            if ($action === 'locations') {
                return $request->isMethod('GET') ? null : 'stock_manager_locations';
            }
            if ($action === 'stock' && $subaction === 'locations') {
                if ($extra === 'transfer') return 'stock_manager_stock';
                return $request->isMethod('GET') ? null : 'stock_manager_stock';
            }
            if ($action === 'dispatch') {
                return 'dispatch_action';
            }
            return null;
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
                    return null;
                }
                return 'cashier_bill_manage';
            }
            if ($cashierSub === 'action' && in_array($request->method(), ['PUT', 'DELETE'], true)) {
                return 'cashier_tx_manage';
            }
            if (in_array($cashierSub, ['auto-recover-bills', 'restore-bill-archive'], true)) {
                return 'cashier_bill_manage';
            }
            if (in_array($cashierSub, ['action', 'home', 'bill'])) return 'cashier_action';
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
                return null;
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
            if ($smSub === 'action' && in_array($request->method(), ['PUT', 'DELETE'], true)) return 'cashier_history';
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
            if ($section === 'vault-management') return 'vault_hub_document_read';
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
            if (in_array($prefix, ['sub_admin', 'multi_user'], true) && in_array($section, ['home', ''])) {
                return 'stock_manager_home';
            }
            return 'admin_dashboard';
        }
        if ($section === 'action' && in_array($request->method(), ['PUT', 'DELETE'], true)) return 'cashier_tx_manage';
        if (in_array($section, ['action', 'outward'])) return 'stock_manager_action';
        if (in_array($section, ['history'])) {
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
        if (in_array($section, ['categories'])) return 'admin_categories';
        if (in_array($section, ['notifications'])) return 'admin_notifications';

        return null;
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
            'stock_manager_stock'     => $isSubAdmin ? '/' . $slug . '/stock-manager/stock' : '/' . $slug . '/stock',
            'admin_products'          => '/' . $slug . '/products',
            'stock_manager_products'  => $isSubAdmin ? '/' . $slug . '/stock-manager/products' : '/' . $slug . '/products',
            'admin_grades'            => '/' . $slug . '/grades',
            'stock_manager_grades'    => $isSubAdmin ? '/' . $slug . '/stock-manager/grades' : '/' . $slug . '/grades',
            'admin_locations'         => '/' . $slug . '/locations',
            'stock_manager_locations' => $isSubAdmin ? '/' . $slug . '/stock-manager/locations' : '/' . $slug . '/locations',
            'admin_po'                => '/' . $slug . '/po',
            'stock_manager_po'        => $isSubAdmin ? '/' . $slug . '/stock-manager/po' : '/' . $slug . '/po',
            'admin_dispatch_activity' => '/' . $slug . '/dispatch-activity',
            'admin_cashier_overview'  => '/' . $slug . '/cashier-overview',
            'admin_categories'        => '/' . $slug . '/categories',
            'admin_logs'              => '/' . $slug . '/logs',
            'admin_notifications'     => '/' . $slug . '/notifications',
            'vault_hub_home'            => $vaultPrefix . '/home',
            'vault_hub_certificates'    => $vaultPrefix . '/certificates',
            'vault_hub_insurance'       => $vaultPrefix . '/insurance',
            'vault_hub_other_documents' => $vaultPrefix . '/other-documents',
            'vault_hub_notifications'   => $vaultPrefix . '/notifications',
            'vault_hub_activity_log'    => $vaultPrefix . '/activity-log',
            'admin_company_vault'       => $vaultPrefix . '/home',
            'cashier_action'          => $isSubAdmin ? '/' . $slug . '/cashier/action' : '/cashier2/action',
            'cashier_history'         => $isSubAdmin ? '/' . $slug . '/cashier/history' : '/cashier2/history',
            'cashier_ledger'          => $isSubAdmin ? '/' . $slug . '/cashier/ledger' : '/cashier2/ledger',
            'sales_home'              => '/' . $slug . '/sales/home',
            'sales_action'            => '/' . $slug . '/sales/action',
            'sales_history'           => '/' . $slug . '/sales/history',
            'dispatch_home'           => '/' . $slug . '/dispatch/home',
            'dispatch_action'         => '/' . $slug . '/dispatch/action',
            'dispatch_history'        => '/' . $slug . '/dispatch/history',
            'dispatch_report'         => '/' . $slug . '/dispatch/report',
            'stock_manager_home'      => $isSubAdmin ? '/' . $slug . '/home' : '/' . $slug . '/home',
            'stock_manager_action'    => $isSubAdmin ? '/' . $slug . '/stock-manager/action' : '/' . $slug . '/action',
            'stock_manager_history'   => $isSubAdmin ? '/' . $slug . '/stock-manager/history' : '/' . $slug . '/history',
            'attendance_dashboard'    => '/' . $slug . '/attendance/dashboard',
            'attendance_daily'        => '/' . $slug . '/attendance/daily',
            'attendance_departments'  => '/' . $slug . '/attendance/departments',
            'attendance_workers'      => '/' . $slug . '/attendance/workers',
            'attendance_reports'      => '/' . $slug . '/attendance/reports',
        ];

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

