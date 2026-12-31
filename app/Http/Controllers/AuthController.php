<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        if ($request->has('logout')) {
            session()->forget('auth_user');
            session()->flush();
        }
        if (session('auth_user')) {
            $role = session('auth_user')['role'] ?? null;
            $slug = session('auth_user')['login_slug'] ?? strtolower($role ?? '');
            if (!$slug || !\Illuminate\Support\Facades\Route::has($slug . '.home')) {
                session()->forget('auth_user');
                session()->flush();
                return view('auth.login');
            }
            return $this->authenticatedRedirect();
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $loginId = trim($request->username ?? $request->user_id ?? '');

        $request->validate([
            'password' => 'required|string|min:4',
        ]);

        if (empty($loginId)) {
            return back()->with('error', 'User ID is required.')->withInput();
        }

        // Lookup user by username, email, id, or name safely
        $hasUsernameCol = \Illuminate\Support\Facades\Schema::hasColumn('users', 'username');
        if ($hasUsernameCol) {
            $user = User::where('username', strtolower($loginId))
                        ->orWhere('email', strtolower($loginId))
                        ->orWhere('id', $loginId)
                        ->first();
        } else {
            $user = User::where('email', strtolower($loginId))
                        ->orWhere('id', $loginId)
                        ->orWhere('name', strtolower($loginId))
                        ->first();
        }

        if (!$user) {
            return back()->with('error', 'User ID or Password is incorrect.')->withInput();
        }

        $disabledPanels = ['RAW', 'SEMI', 'FINISHED'];
        if (in_array($user->role, $disabledPanels, true)) {
            return back()->with('error', 'This panel has been disabled.')->withInput();
        }

        if (!(Hash::check($request->password, $user->password) || Hash::check(strtolower($request->password), $user->password) || Hash::check(strtoupper($request->password), $user->password))) {
            return back()->with('error', 'Password is incorrect.')->withInput();
        }

        if ($user->status === 'BLOCKED') {
            return back()->with('error', 'Your account has been blocked. Contact Admin.');
        }

        // Calculate login_slug to store in session
        $disabledPanels = ['RAW', 'SEMI', 'FINISHED'];
        $allUsers = User::where('status', 'ACTIVE')->whereNotIn('role', $disabledPanels)->orderBy('role')->orderBy('id')->get();
        $roleCounts = [];
        $login_slug = strtolower($user->role);
        foreach ($allUsers as $u) {
            $r = strtolower($u->role);
            if (!isset($roleCounts[$r])) {
                $roleCounts[$r] = 1;
                $u->login_slug = $r;
            } else {
                $roleCounts[$r]++;
                $u->login_slug = $r . $roleCounts[$r];
            }
            if ($u->id === $user->id) {
                $login_slug = $u->login_slug;
            }
        }

        session(['auth_user' => [
            'id'          => $user->id,
            'name'        => $user->name,
            'username'    => $hasUsernameCol ? ($user->username ?? $user->name) : $user->name,
            'role'        => $user->role,
            'branch'      => $user->branch,
            'permissions' => $user->permissions,
            'login_slug'  => $login_slug,
        ]]);

        // Save Push Subscription if provided during login
        if ($request->push_subscription) {
            \Log::info('Login with Push Subscription detected for user: ' . $user->name);
            $sub = json_decode($request->push_subscription, true);
            if (isset($sub['endpoint'], $sub['keys']['p256dh'], $sub['keys']['auth'])) {
                $user->updatePushSubscription(
                    $sub['endpoint'],
                    $sub['keys']['p256dh'],
                    $sub['keys']['auth']
                );
                \Log::info('Push Subscription updated for user: ' . $user->name);
            } else {
                \Log::error('Invalid Push Subscription data format during login');
            }
        }

        return $this->authenticatedRedirect();
    }

    public function logout(\Illuminate\Http\Request $request = null)
    {
        session()->forget('auth_user');
        session()->flush();
        if ($request && $request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        if (\Illuminate\Support\Facades\Auth::check()) {
            \Illuminate\Support\Facades\Auth::logout();
        }
        return redirect()->route('global.login')->with('success', 'Logged out successfully.');
    }

    public function redirectToRole(?string $role = null)
    {
        $role = $role ?? (session('auth_user')['role'] ?? null);
        $slug = session('auth_user')['login_slug'] ?? strtolower($role ?? '');

        if (in_array($role, ['SUB_ADMIN', 'STOCK_MANAGER'])) {
            $perms = session('auth_user')['permissions'] ?? [];
            if (is_string($perms)) {
                $perms = json_decode($perms, true) ?: [];
            }
            if (!is_array($perms)) {
                $perms = [];
            }

            // If user has assigned departments in attendance and no specific module perms, redirect to attendance dashboard
            $hasAssignedDepts = false;
            foreach ($perms as $p) {
                if (is_numeric($p) && (int)$p > 0) {
                    $hasAssignedDepts = true;
                    break;
                }
            }
            if ($hasAssignedDepts && empty(array_filter($perms, fn($p) => is_string($p) && (str_starts_with($p, 'view_') || str_starts_with($p, 'edit_'))))) {
                return redirect('/' . $slug . '/attendance/dashboard');
            }

            $moduleEquivalents = [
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
            ];

            $hasPerm = function($modKey) use ($perms, $moduleEquivalents) {
                $norm = array_map(fn($p) => is_string($p) ? strtolower(trim($p)) : $p, $perms);
                if (in_array('can_manage', $norm, true)) return true;
                $candidates = $moduleEquivalents[$modKey] ?? [$modKey];
                foreach ($candidates as $c) {
                    if (in_array('view_' . $c, $norm, true)
                        || in_array('edit_' . $c, $norm, true)
                        || in_array('module_' . $c, $norm, true)
                        || in_array($c, $norm, true)) {
                        return true;
                    }
                }
                return false;
            };

            $isSubAdmin = ($role === 'SUB_ADMIN');
            $routeMap = [
                'admin_dashboard' => $slug . '.home',
                'admin_users' => $slug . '.users',
                'admin_stock' => $slug . '.stock',
                'admin_products' => $slug . '.products',
                'admin_grades' => $slug . '.grades',
                'admin_locations' => $slug . '.locations',
                'admin_po' => $slug . '.po',
                'admin_dispatch_activity' => $slug . '.dispatch.activity',
                'admin_cashier_overview' => $slug . '.cashier_overview',
                'admin_categories' => $slug . '.categories',
                'admin_logs' => $slug . '.logs',
                'admin_notifications' => $slug . '.notifications',
                'cashier_action' => $isSubAdmin ? '/' . $slug . '/cashier/action' : '/cashier2/action',
                'cashier_history' => $isSubAdmin ? '/' . $slug . '/cashier/history' : '/cashier2/history',
                'cashier_ledger' => $isSubAdmin ? '/' . $slug . '/cashier/ledger' : '/cashier2/ledger',
                'cashier_categories' => $isSubAdmin ? '/' . $slug . '/categories' : '/cashier2/categories',
                'sales_home' => $isSubAdmin ? '/' . $slug . '/sales/home' : '/sales/home',
                'sales_action' => $isSubAdmin ? '/' . $slug . '/sales/action' : '/sales/action',
                'sales_history' => $isSubAdmin ? '/' . $slug . '/sales/history' : '/sales/history',
                'dispatch_home' => $isSubAdmin ? '/' . $slug . '/dispatch/home' : '/dispatch/home',
                'dispatch_action' => $isSubAdmin ? '/' . $slug . '/dispatch/action' : '/dispatch/action',
                'dispatch_history' => $isSubAdmin ? '/' . $slug . '/dispatch/history' : '/dispatch/history',
                'stock_manager_home' => '/' . $slug . '/home',
                'stock_manager_action' => $isSubAdmin ? '/' . $slug . '/stock-manager/action' : '/' . $slug . '/action',
                'stock_manager_stock' => $isSubAdmin ? '/' . $slug . '/stock-manager/stock' : '/' . $slug . '/stock',
                'stock_manager_po' => $isSubAdmin ? '/' . $slug . '/stock-manager/po' : '/' . $slug . '/po',
                'stock_manager_history' => $isSubAdmin ? '/' . $slug . '/stock-manager/history' : '/' . $slug . '/history',
                'stock_manager_products' => $isSubAdmin ? '/' . $slug . '/stock-manager/products' : '/' . $slug . '/products',
                'stock_manager_grades' => $isSubAdmin ? '/' . $slug . '/stock-manager/grades' : '/' . $slug . '/grades',
                'stock_manager_locations' => $isSubAdmin ? '/' . $slug . '/stock-manager/locations' : '/' . $slug . '/locations',
                'attendance_dashboard' => $isSubAdmin ? '/' . $slug . '/attendance/dashboard' : '/attendance/dashboard',
                'attendance_departments' => $isSubAdmin ? '/' . $slug . '/attendance/departments' : '/attendance/departments',
                'attendance_workers' => $isSubAdmin ? '/' . $slug . '/attendance/workers' : '/attendance/workers',
                'attendance_daily' => $isSubAdmin ? '/' . $slug . '/attendance/daily' : '/attendance/daily',
                'attendance_reports' => $isSubAdmin ? '/' . $slug . '/attendance/reports' : '/attendance/reports',
            ];

            foreach ($routeMap as $key => $target) {
                if ($hasPerm($key)) {
                    if (str_starts_with($target, '/')) {
                        return redirect($target);
                    }
                    if (\Illuminate\Support\Facades\Route::has($target)) {
                        return redirect()->route($target);
                    }
                }
            }
        }

        if (\Illuminate\Support\Facades\Route::has($slug . '.home')) {
            return redirect()->route($slug . '.home');
        }

        $fallbackRole = strtolower($role ?? 'admin');
        if (\Illuminate\Support\Facades\Route::has($fallbackRole . '.home')) {
            return redirect()->route($fallbackRole . '.home');
        }

        return redirect('/admin/home');
    }

    protected function authenticatedRedirect()
    {
        return $this->redirectToRole();
    }

    /**
     * Server-to-server HMAC-SHA256 authenticated credential check for standalone Company Vault.
     */
    public function verifyForVault(Request $request)
    {
        $secret = (string) config('services.company_vault.sso_secret');
        if ($secret === '') {
            return response()->json(['ok' => false, 'message' => 'SSO bridge not configured.'], 503);
        }

        $timestamp = (string) $request->header('X-Vault-Timestamp', '');
        $signature = (string) $request->header('X-Vault-Signature', '');
        $rawBody = (string) $request->getContent();

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 60) {
            return response()->json(['ok' => false, 'message' => 'Request timestamp expired.'], 401);
        }

        $expected = hash_hmac('sha256', "{$timestamp}|{$rawBody}", $secret);
        if (! hash_equals($expected, $signature)) {
            return response()->json(['ok' => false, 'message' => 'Invalid signature.'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['ok' => false, 'message' => 'Malformed payload.'], 400);
        }

        $loginId = trim((string) ($payload['login_id'] ?? ''));
        $password = (string) ($payload['password'] ?? '');
        if ($loginId === '' || $password === '') {
            return response()->json(['ok' => false, 'message' => 'Credentials required.'], 422);
        }

        $hasUsernameCol = \Illuminate\Support\Facades\Schema::hasColumn('users', 'username');
        $norm = strtolower($loginId);
        $user = User::query()
            ->where(function ($q) use ($hasUsernameCol, $norm) {
                if ($hasUsernameCol) {
                    $q->whereRaw('LOWER(username) = ?', [$norm]);
                } else {
                    $q->whereRaw('LOWER(name) = ?', [$norm]);
                }
                $q->orWhereRaw('LOWER(email) = ?', [$norm]);
            })
            ->first();

        if (! $user || strtoupper((string) $user->status) === 'BLOCKED') {
            return response()->json(['ok' => false, 'message' => 'Invalid credentials.'], 401);
        }

        $roleUpper = strtoupper((string) $user->role);
        if (in_array($roleUpper, ['RAW', 'SEMI', 'FINISHED'], true)) {
            return response()->json(['ok' => false, 'message' => 'Account disabled.'], 403);
        }

        $validPassword = Hash::check($password, $user->password)
            || Hash::check(strtolower($password), $user->password)
            || Hash::check(strtoupper($password), $user->password);

        if (! $validPassword) {
            return response()->json(['ok' => false, 'message' => 'Invalid credentials.'], 401);
        }

        $perms = $user->permissions ?? [];
        if (is_string($perms)) {
            $perms = json_decode($perms, true) ?: [];
        }
        $normPerms = is_array($perms) ? array_map(fn ($p) => is_string($p) ? strtolower(trim($p)) : $p, $perms) : [];

        $vaultRole = 'viewer';
        if ($roleUpper === 'ADMIN') {
            $vaultRole = 'admin';
        } elseif ($roleUpper === 'SUB_ADMIN') {
            $canEditVault = in_array('can_manage', $normPerms, true)
                || in_array('edit_admin_company_vault', $normPerms, true)
                || in_array('admin_company_vault', $normPerms, true)
                || in_array('module_admin_company_vault', $normPerms, true);
            $canViewVault = $canEditVault || in_array('view_admin_company_vault', $normPerms, true);
            if (! $canViewVault) {
                return response()->json(['ok' => false, 'message' => 'Company Vault permission required.'], 403);
            }
            $vaultRole = $canEditVault ? 'document_manager' : 'viewer';
        } elseif ($roleUpper === 'STOCK_MANAGER') {
            $canEditVault = in_array('edit_admin_company_vault', $normPerms, true)
                || in_array('admin_company_vault', $normPerms, true);
            $canViewVault = $canEditVault || in_array('view_admin_company_vault', $normPerms, true);
            if (! $canViewVault) {
                return response()->json(['ok' => false, 'message' => 'Company Vault permission required.'], 403);
            }
            $vaultRole = $canEditVault ? 'document_manager' : 'viewer';
        } else {
            return response()->json(['ok' => false, 'message' => 'Role does not have Company Vault access.'], 403);
        }

        $username = $hasUsernameCol && ! empty($user->username)
            ? strtolower(trim((string) $user->username))
            : strtolower(trim((string) $user->name));

        return response()->json([
            'ok' => true,
            'user' => [
                'username' => $username,
                'name' => $user->name,
                'email' => $user->email ?: null,
                'pentapure_role' => $roleUpper,
                'vault_role' => $vaultRole,
                'status' => $user->status ?: 'ACTIVE',
            ],
        ]);
    }
}
