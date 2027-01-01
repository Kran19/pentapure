<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Category;
use App\Models\Company;
use App\Models\DispatchLog;
use App\Models\Location;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductionLog;
use App\Models\PurchaseOrder;
use App\Models\Stock;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;


class AdminController extends Controller
{
    public function dashboard()
    {
        if ((str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user')) && request()->is('*home')) {
            return app(\App\Http\Controllers\StockManagerController::class)->home();
        }

        $getStockByUnits = function (string $stage) {
            $stagesList = match($stage) {
                'FINISHED', 'FG' => ['FINISHED', 'FG'],
                'PACKAGING', 'PKG', 'PM' => ['PACKAGING', 'PKG', 'PM'],
                default => [$stage],
            };
            return DB::table('stocks')
                ->leftJoin('products', 'stocks.product_id', '=', 'products.id')
                ->whereIn('stocks.stage', $stagesList)
                ->selectRaw("
                    products.unit,
                    SUM(CASE WHEN stocks.transaction_type='IN' THEN stocks.quantity ELSE -stocks.quantity END) as net
                ")
                ->groupBy('products.unit')
                ->havingRaw('net > 0')
                ->orderByDesc('net')
                ->get()
                ->map(fn($r) => [
                    'unit'     => strtoupper(trim($r->unit ?: 'KG')),
                    'quantity' => (float) $r->net,
                ])
                ->groupBy('unit')
                ->map(fn($group, $unit) => [
                    'unit'     => $unit,
                    'quantity' => (float) $group->sum('quantity'),
                ])
                ->sortByDesc('quantity')
                ->values()
                ->toArray();
        };

        $rawStockUnits       = $getStockByUnits('RAW');
        $semiStockUnits      = $getStockByUnits('SEMI');
        $finishedStockUnits  = $getStockByUnits('FINISHED');
        $packagingStockUnits = $getStockByUnits('PACKAGING');

        $rawQty       = count($rawStockUnits) > 0 ? array_sum(array_column($rawStockUnits, 'quantity')) : 0;
        $semiQty      = count($semiStockUnits) > 0 ? array_sum(array_column($semiStockUnits, 'quantity')) : 0;
        $finishedQty  = count($finishedStockUnits) > 0 ? array_sum(array_column($finishedStockUnits, 'quantity')) : 0;
        $packagingQty = count($packagingStockUnits) > 0 ? array_sum(array_column($packagingStockUnits, 'quantity')) : 0;

        $aggregatedStock = $this->getAggregatedLiveStock()
            ->unique(fn ($s) => ($s->productId ?? '') . '_' . ($s->grade ?? '') . '_' . ($s->stage ?? ''));

        $isLowStockItem = function ($s): bool {
            $limit = (float) ($s->alert_limit ?? $s->threshold ?? 0);
            return $limit > 0 && (float) ($s->quantity ?? 0) <= $limit;
        };

        $lowRawCount       = $aggregatedStock->where('stage', 'RAW')->filter($isLowStockItem)->count();
        $lowSemiCount      = $aggregatedStock->where('stage', 'SEMI')->filter($isLowStockItem)->count();
        $lowFinishedCount  = $aggregatedStock->filter(fn ($s) => in_array($s->stage, ['FINISHED', 'FG'], true))->filter($isLowStockItem)->count();
        $lowPackagingCount = $aggregatedStock->filter(fn ($s) => in_array($s->stage, ['PACKAGING', 'PKG', 'PM'], true))->filter($isLowStockItem)->count();

        $totalOrders  = Order::count();
        $totalRevenue = Order::sum('total');
        $pendingPOs   = PurchaseOrder::where('status', 'PENDING')->count();
        
        $totalWorkers = Worker::count();
        $presentToday = Attendance::where('date', \Carbon\Carbon::today()->toDateString())->whereIn('status', ['PRESENT', 'HALF_DAY'])->count();

        // --- Chart Data ---
        $days = [];
        $salesTrend = [];
        $productionTrend = [];
        
        for ($i = 6; $i >= 0; $i--) {
            $date = \Carbon\Carbon::today()->subDays($i);
            $days[] = $date->format('D (d M)');
            
            $salesTrend[] = Order::whereDate('created_at', $date)->sum('total') ?: 0;
            $productionTrend[] = ProductionLog::whereDate('created_at', $date)->sum('output_qty') ?: 0;
        }

        $pageData = compact(
            'rawQty', 'semiQty', 'finishedQty', 'packagingQty',
            'rawStockUnits', 'semiStockUnits', 'finishedStockUnits', 'packagingStockUnits',
            'lowRawCount', 'lowSemiCount', 'lowFinishedCount', 'lowPackagingCount',
            'totalOrders', 'totalRevenue', 'pendingPOs', 
            'totalWorkers', 'presentToday',
            'days', 'salesTrend', 'productionTrend'
        );
        return view('admin.dashboard', compact('pageData'));
    }

    public function users(Request $request)
    {
        $search = trim((string)$request->query('search', ''));

        $counts = [
            'stocks',
            'transactions',
            'transactionLogs',
            'dispatchLogs',
            'orders',
            'productionLogs',
            'purchaseOrders',
            'attendanceSubmissions',
            'subordinates',
        ];
        if (\Illuminate\Support\Facades\Schema::hasTable('vault_documents')) {
            $counts[] = 'vaultDocuments';
        }

        $query = User::with('parent')->withCount($counts);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('role', 'like', "%{$search}%")
                  ->orWhere('branch', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('role')
            ->paginate(15)
            ->withQueryString();

        $allCashiers = User::where('role', 'CASHIER')->orderBy('name')->get(['id', 'name', 'branch', 'status']);
        $departments = \App\Models\Department::orderBy('name')->get();
        $userBranches = User::whereNotNull('branch')->where('branch', '!=', '')->distinct()->pluck('branch')->toArray();
        $txSites = \App\Models\Transaction::whereNotNull('site')->where('site', '!=', '')->distinct()->pluck('site')->toArray();
        $branches = collect(array_merge($userBranches, $txSites))->map(fn($b) => trim((string)$b))->filter()->unique()->sort()->values()->toArray();

        return view('admin.users', ['pageData' => [
            'users' => $users,
            'cashiers' => $allCashiers,
            'departments' => $departments,
            'branches' => $branches,
            'search' => $search,
        ]]);
    }

    public function storeUser(Request $request)
    {
        if (empty($request->username)) {
            $baseUser = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $request->name ?: ($request->role ?: 'user')));
            if (empty($baseUser)) $baseUser = 'user';
            $candidateUser = $baseUser;
            $counter = 1;
            while (User::where('username', $candidateUser)->where('id', '!=', $request->user_id ?? 0)->exists()) {
                $counter++;
                $candidateUser = $baseUser . $counter;
            }
            $request->merge(['username' => $candidateUser]);
        }

        $rules = [
            'name'     => 'required|string|max:100',
            'username' => 'required|string|max:50|unique:users,username,' . ($request->user_id ?? 'NULL') . ',id',
            'role'     => 'required|in:ADMIN,SUB_ADMIN,MULTI_USER,STOCK_MANAGER,CASHIER,SALES,DISPATCH,ATTENDANCE,VAULT_HUB', // RAW, SEMI, FINISHED disabled
            'branch'   => 'required_if:role,CASHIER|nullable|string|max:100',
            'phone'    => 'nullable|string|max:20',
            'email'    => 'nullable|email',
            'permissions' => 'nullable',
            'visible_cashiers' => 'nullable|array',
            'visible_cashiers.*' => 'exists:users,id',
        ];

        if (!$request->user_id) {
            $rules['password'] = 'required|string|min:4';
        } else {
            $rules['password'] = 'nullable|string|min:4';
        }

        $request->validate($rules);

        $actorRole = strtoupper((string) (session('auth_user')['role'] ?? ''));
        if ($actorRole !== 'ADMIN' && strtoupper((string) $request->role) === 'ADMIN') {
            return response()->json(['success' => false, 'message' => 'Only Super Admin can create or promote an Admin user.'], 403);
        }
        
        $rawPermsInput = $request->input('permissions');
        $permissions = is_string($rawPermsInput) ? json_decode($rawPermsInput, true) : ($rawPermsInput ?? []);
        if (!is_array($permissions)) {
            $permissions = [];
        }
        $permissions = array_values(array_unique(array_filter(array_map(function ($p) {
            if (is_int($p) || (is_string($p) && ctype_digit(trim($p)))) {
                $id = (int) $p;
                return $id > 0 ? $id : null;
            }
            $s = is_string($p) ? strtolower(trim($p)) : '';
            return $s !== '' ? $s : null;
        }, $permissions), fn ($v) => $v !== null)));

        if (!in_array($request->role, ['SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER', 'ATTENDANCE', 'VAULT_HUB'])) {
            $permissions = [];
        }

        if ($request->role === 'STOCK_MANAGER' && !$request->user_id && !$request->exists('permissions')) {
            $permissions = [
                'view_stock_manager_home', 'edit_stock_manager_home',
                'view_stock_manager_action', 'edit_stock_manager_action',
                'view_stock_manager_stock', 'edit_stock_manager_stock',
                'view_stock_manager_po', 'edit_stock_manager_po',
                'view_stock_manager_history', 'edit_stock_manager_history',
                'view_stock_manager_products', 'edit_stock_manager_products',
                'view_stock_manager_grades', 'edit_stock_manager_grades',
                'view_stock_manager_locations', 'edit_stock_manager_locations'
            ];
        }

        if ($request->role === 'VAULT_HUB' && !$request->user_id && !$request->exists('permissions')) {
            $permissions = [
                'view_vault_hub_home', 'edit_vault_hub_home',
                'view_vault_hub_certificates', 'edit_vault_hub_certificates',
                'view_vault_hub_insurance', 'edit_vault_hub_insurance',
                'view_vault_hub_other_documents', 'edit_vault_hub_other_documents',
                'view_vault_hub_notifications', 'edit_vault_hub_notifications',
                'view_vault_hub_activity_log', 'edit_vault_hub_activity_log',
            ];
        }
        
        if ($request->role === 'CASHIER') {
            $visibleCashiers = $request->visible_cashiers ?? [];
            if (is_string($visibleCashiers)) {
                $visibleCashiers = json_decode($visibleCashiers, true) ?? [];
            }
            if (is_array($visibleCashiers)) {
                $targetId = (int)($request->user_id ?? 0);
                $visibleCashiers = array_values(array_filter(
                    array_map('intval', $visibleCashiers),
                    fn($id) => $id > 0 && $id !== $targetId
                ));
            } else {
                $visibleCashiers = [];
            }
        } else {
            $visibleCashiers = null;
        }

        if ($request->user_id) {
            $user = User::findOrFail($request->user_id);
            if ($actorRole !== 'ADMIN' && strtoupper((string) $user->role) === 'ADMIN') {
                return response()->json(['success' => false, 'message' => 'Only Super Admin can modify an Admin account.'], 403);
            }
            $oldBranch = trim((string)$user->branch);
            $newBranch = trim((string)$request->branch);

            $user->name     = $request->name;
            $user->username = strtolower(trim($request->username));
            $user->email    = $request->email;
            $user->phone    = $request->phone;
            $user->role     = $request->role;
            if ($request->password) {
                $user->password = Hash::make($request->password);
            }
            $user->parent_id = $request->parent_id ?: null;
            if ($request->role === 'CASHIER') {
                $user->branch = $newBranch ?: null;
            } else {
                $user->branch = null;
            }
            $user->permissions = $permissions;
            $user->visible_cashiers = $visibleCashiers;
            $user->save();

            // When editing a Cashier branch:
            // If the branch name changed, update the branch across transactions and users so it edits the branch instead of creating a new duplicate branch!
            if ($request->role === 'CASHIER' && !empty($newBranch)) {
                if (!empty($oldBranch) && strcasecmp($oldBranch, $newBranch) !== 0) {
                    // Update all transactions that had the old branch name as site
                    \App\Models\Transaction::where(function($q) use ($oldBranch) {
                        $q->where('site', $oldBranch)
                          ->orWhereRaw('LOWER(TRIM(site)) = ?', [strtolower($oldBranch)]);
                    })->update(['site' => $newBranch]);

                    // Update any transactions by this cashier that had null or empty site
                    \App\Models\Transaction::where('user_id', $user->id)
                        ->where(function($q) {
                            $q->whereNull('site')->orWhere('site', '');
                        })->update(['site' => $newBranch]);

                    // Update any other cashiers who had this same old branch name
                    User::where('role', 'CASHIER')
                        ->where('id', '!=', $user->id)
                        ->where(function($q) use ($oldBranch) {
                            $q->where('branch', $oldBranch)
                              ->orWhereRaw('LOWER(TRIM(branch)) = ?', [strtolower($oldBranch)]);
                        })->update(['branch' => $newBranch]);

                    // Update session if current user is logged into this branch
                    if (session('auth_user') && strcasecmp(session('auth_user.branch') ?? '', $oldBranch) === 0) {
                        $sess = session('auth_user');
                        $sess['branch'] = $newBranch;
                        session(['auth_user' => $sess]);
                    }
                } else {
                    // If user was previously assigned no branch, attach unassigned transactions by this user to this branch
                    \App\Models\Transaction::where('user_id', $user->id)
                        ->where(function($q) {
                            $q->whereNull('site')->orWhere('site', '');
                        })->update(['site' => $newBranch]);
                }
            }

            $msg = 'User updated!';
        } else {
            $newBranch = trim((string)$request->branch);
            User::create([
                'name'      => $request->name,
                'username'  => strtolower(trim($request->username)),
                'email'     => $request->email,
                'phone'     => $request->phone,
                'password'  => Hash::make($request->password),
                'role'      => $request->role,
                'parent_id' => $request->parent_id ?: null,
                'branch'    => $request->role === 'CASHIER' ? ($newBranch ?: null) : null,
                'status'    => 'ACTIVE',
                'permissions' => $permissions,
                'visible_cashiers' => $visibleCashiers,
            ]);
            $msg = 'User created!';
        }

        return response()->json(['success' => true, 'message' => $msg]);
    }

    public function renameBranch(Request $request)
    {
        $request->validate([
            'old_branch' => 'required|string',
            'new_branch' => 'required|string|max:100',
        ]);

        $oldBranch = trim((string)$request->old_branch);
        $newBranch = trim((string)$request->new_branch);

        if ($oldBranch === '' || $newBranch === '') {
            return response()->json(['success' => false, 'message' => 'Branch name cannot be empty.'], 422);
        }

        if (strcasecmp($oldBranch, $newBranch) === 0) {
            return response()->json(['success' => true, 'message' => 'Branch name unchanged.']);
        }

        $usersUpdated = User::where('role', 'CASHIER')
            ->where(function($q) use ($oldBranch) {
                $q->where('branch', $oldBranch)
                  ->orWhereRaw('LOWER(TRIM(branch)) = ?', [strtolower($oldBranch)]);
            })
            ->update(['branch' => $newBranch]);

        $txsUpdated = \App\Models\Transaction::where(function($q) use ($oldBranch) {
                $q->where('site', $oldBranch)
                  ->orWhereRaw('LOWER(TRIM(site)) = ?', [strtolower($oldBranch)]);
            })
            ->update(['site' => $newBranch]);

        if (session('auth_user') && strcasecmp(session('auth_user.branch') ?? '', $oldBranch) === 0) {
            $sess = session('auth_user');
            $sess['branch'] = $newBranch;
            session(['auth_user' => $sess]);
        }

        return response()->json([
            'success' => true,
            'message' => "Branch successfully renamed from '{$oldBranch}' to '{$newBranch}'.",
            'users_updated' => $usersUpdated,
            'transactions_updated' => $txsUpdated
        ]);
    }

    public function toggleUserStatus(Request $request)
    {
        if($request->user_id == session('auth_user')['id']) {
            return response()->json(['success' => false, 'message' => 'Cannot block yourself!']);
        }
        $user = User::findOrFail($request->user_id);
        $actorRole = strtoupper((string) (session('auth_user')['role'] ?? ''));
        if ($actorRole !== 'ADMIN' && strtoupper((string) $user->role) === 'ADMIN') {
            return response()->json(['success' => false, 'message' => 'Only Super Admin can block or unblock an Admin account.'], 403);
        }
        $user->status = $user->status === 'BLOCKED' ? 'ACTIVE' : 'BLOCKED';
        $user->save();
        return response()->json(['success' => true, 'message' => "User {$user->status}!"]);
    }

    public function destroyUser($id)
    {
        if ($id == session('auth_user')['id']) {
            return response()->json(['success' => false, 'message' => 'Cannot delete yourself!'], 422);
        }
        $targetUser = User::find($id);
        if (!$targetUser) {
            return response()->json(['success' => false, 'message' => 'User not found!'], 404);
        }
        if ($targetUser->role === 'ADMIN' || strtoupper($targetUser->role) === 'SUPER_ADMIN' || strtolower($targetUser->name) === 'super admin') {
            return response()->json(['success' => false, 'message' => 'Super Admin cannot be deleted!'], 422);
        }

        $summary = $targetUser->getAssociatedDataSummary();
        if (!empty($summary)) {
            $details = collect($summary)->map(fn($cnt, $type) => "{$cnt} {$type}")->implode(', ');
            return response()->json([
                'success' => false,
                'message' => "Cannot delete user '{$targetUser->name}': this user has associated data ({$details}) in the system! To delete this user, their associated records must be cleared or reassigned first."
            ], 422);
        }

        User::destroy($id);
        return response()->json(['success' => true, 'message' => 'User deleted!']);
    }

    public function sendNotification(Request $request)
    {
        try {
            $request->validate([
                'user_id' => 'required|exists:users,id',
                'title'   => 'required|string|max:100',
                'message' => 'required|string|max:500',
                'type'    => 'required|in:info,warning,success,danger'
            ]);

            $user = User::findOrFail($request->user_id);
            \Log::info("Admin sending notification to User ID: {$user->id}, Title: {$request->title}");
            
            $user->notify(new \App\Notifications\GeneralNotification(
                $request->title,
                $request->message,
                $request->type
            ));

            return response()->json(['success' => true, 'message' => 'Notification sent successfully!']);
        } catch (\Exception $e) {
            \Log::error("Failed to send notification: " . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to send notification: ' . $e->getMessage()]);
        }
    }

    // ── PRODUCTS ───────────────────────────────────────────────────────────
    public function products()
    {
        $this->cleanupDuplicateProductsAndLimits();

        // Calculate available stock per product as shown in admin/stock
        $stockMap = DB::table('stocks')
            ->groupBy('product_id', 'stage', 'grade')
            ->selectRaw("product_id, SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as qty")
            ->havingRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) > 0")
            ->get()
            ->groupBy('product_id')
            ->map(fn($group) => (float)$group->sum('qty'));

        $gradeStockRows = DB::table('stocks')
            ->selectRaw("product_id, UPPER(TRIM(grade)) as grade_norm, SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as qty")
            ->groupBy('product_id', DB::raw("UPPER(TRIM(grade))"))
            ->havingRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) > 0")
            ->get();

        $productGradeStockMap = [];
        foreach ($gradeStockRows as $gs) {
            $productGradeStockMap[$gs->product_id][$gs->grade_norm] = (float)$gs->qty;
        }

        $allGradesKeyed = \App\Models\Grade::all()->keyBy(fn($g) => strtoupper(trim($g->name)));

        // Pre-fetch in bulk all historical stock activity (even if current net stock is 0)
        $stockHistoryCountMap = [];
        if (Schema::hasTable('stocks')) {
            $stockHistoryCountMap = DB::table('stocks')
                ->selectRaw('product_id, COUNT(*) as cnt')
                ->groupBy('product_id')
                ->pluck('cnt', 'product_id')
                ->toArray();
        }

        // Pre-fetch in bulk all usages across orders (including cancelled), POs, production, and transactions
        $pendingOrderMap = [];
        $allOrderMap = [];
        $anyOrderMap = [];
        if (Schema::hasTable('order_items') && Schema::hasTable('orders')) {
            $orderItems = DB::table('order_items')
                ->leftJoin('orders', 'order_items.order_id', '=', 'orders.id')
                ->select(
                    'order_items.product_id',
                    'order_items.order_id',
                    'orders.status as order_status',
                    'orders.dispatch_status',
                    'order_items.quantity',
                    'order_items.dispatched_qty'
                )
                ->orderBy('order_items.order_id', 'desc')
                ->get();

            foreach ($orderItems as $item) {
                if (!isset($anyOrderMap[$item->product_id])) {
                    $anyOrderMap[$item->product_id] = $item->order_id;
                }

                $oStatus = strtoupper(trim((string)($item->order_status ?? '')));
                if ($oStatus === 'CANCELLED') {
                    continue;
                }

                if (!isset($allOrderMap[$item->product_id])) {
                    $allOrderMap[$item->product_id] = $item->order_id;
                }

                $dStatus = strtoupper(trim(str_replace('_', ' ', (string)($item->dispatch_status ?? ''))));
                $isPendingDispatch = !in_array($dStatus, ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'FULLY_DISPATCHED', 'CLOSED'])
                    || ((float)$item->quantity > (float)($item->dispatched_qty ?? 0));

                if ($isPendingDispatch && !isset($pendingOrderMap[$item->product_id])) {
                    $pendingOrderMap[$item->product_id] = $item->order_id;
                }
            }
        }

        $pendingPoMap = [];
        $allPoMap = [];
        if (Schema::hasTable('purchase_orders')) {
            $poRows = DB::table('purchase_orders')
                ->select('product_id', 'id as po_id', 'status')
                ->orderBy('id', 'desc')
                ->get();

            foreach ($poRows as $po) {
                if (!isset($allPoMap[$po->product_id])) {
                    $allPoMap[$po->product_id] = $po->po_id;
                }
                $poStatus = strtoupper(trim((string)$po->status));
                if (in_array($poStatus, ['PENDING', 'OPEN', 'IN_PROGRESS', 'PROCESSING']) || $poStatus === '') {
                    if (!isset($pendingPoMap[$po->product_id])) {
                        $pendingPoMap[$po->product_id] = $po->po_id;
                    }
                }
            }
        }

        $prodOutputs = [];
        $prodLegacyInputs = [];
        if (Schema::hasTable('production_logs')) {
            $prodOutputs = DB::table('production_logs')->pluck('output_product_id', 'output_product_id')->toArray();
            if (Schema::hasColumn('production_logs', 'input_product_id')) {
                $prodLegacyInputs = DB::table('production_logs')
                    ->whereNotNull('input_product_id')
                    ->pluck('input_product_id', 'input_product_id')
                    ->toArray();
            }
        }

        $prodInputs = [];
        if (Schema::hasTable('production_log_inputs')) {
            $prodInputs = DB::table('production_log_inputs')->pluck('input_product_id', 'input_product_id')->toArray();
        }

        $txProductIds = [];
        if (Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'product_id')) {
            $txProductIds = DB::table('transactions')
                ->whereNotNull('product_id')
                ->pluck('product_id', 'product_id')
                ->toArray();
        }

        $attachData = function($p) use ($stockMap, $stockHistoryCountMap, $productGradeStockMap, $allGradesKeyed, $pendingOrderMap, $allOrderMap, $anyOrderMap, $pendingPoMap, $allPoMap, $prodOutputs, $prodLegacyInputs, $prodInputs, $txProductIds) {
            $gradeIds = $p->grades->pluck('id')->toArray();
            $gradeNames = $p->grades->pluck('name')->toArray();
            $currStock = (float)($stockMap[$p->id] ?? 0);
            $p->current_stock = $currStock;

            $canDelete = true;
            $cannotDeleteReason = null;

            if ($currStock > 0.0001) {
                $canDelete = false;
                $cannotDeleteReason = "Cannot delete: Product currently has " . number_format($currStock, 2) . " " . ($p->unit ?? 'units') . " in Stock";
            } elseif (isset($pendingOrderMap[$p->id])) {
                $canDelete = false;
                $ordCode = 'ORD-' . str_pad($pendingOrderMap[$p->id], 4, '0', STR_PAD_LEFT);
                $cannotDeleteReason = "Cannot delete: Product is in use by pending Order #{$ordCode} (Sales / Dispatch)";
            } elseif (isset($allOrderMap[$p->id])) {
                $canDelete = false;
                $ordCode = 'ORD-' . str_pad($allOrderMap[$p->id], 4, '0', STR_PAD_LEFT);
                $cannotDeleteReason = "Cannot delete: Product is in use in Order #{$ordCode}";
            } elseif (isset($anyOrderMap[$p->id])) {
                $canDelete = false;
                $ordCode = 'ORD-' . str_pad($anyOrderMap[$p->id], 4, '0', STR_PAD_LEFT);
                $cannotDeleteReason = "Cannot delete: Product was used in Order #{$ordCode} (order history)";
            } elseif (isset($pendingPoMap[$p->id])) {
                $canDelete = false;
                $poCode = 'PO-' . str_pad($pendingPoMap[$p->id], 4, '0', STR_PAD_LEFT);
                $cannotDeleteReason = "Cannot delete: Product has pending Purchase Order #{$poCode}";
            } elseif (isset($allPoMap[$p->id])) {
                $canDelete = false;
                $poCode = 'PO-' . str_pad($allPoMap[$p->id], 4, '0', STR_PAD_LEFT);
                $cannotDeleteReason = "Cannot delete: Product is in use in Purchase Order #{$poCode}";
            } elseif (isset($prodOutputs[$p->id]) || isset($prodLegacyInputs[$p->id]) || isset($prodInputs[$p->id])) {
                $canDelete = false;
                $cannotDeleteReason = "Cannot delete: Product is recorded in Production Logs";
            } elseif (!empty($stockHistoryCountMap[$p->id])) {
                $canDelete = false;
                $stockCnt = (int) $stockHistoryCountMap[$p->id];
                $cannotDeleteReason = "Cannot delete: Product has Stock history ({$stockCnt} " . ($stockCnt === 1 ? 'entry' : 'entries') . ") and cannot be deleted";
            } elseif (isset($txProductIds[$p->id])) {
                $canDelete = false;
                $cannotDeleteReason = "Cannot delete: Product is recorded in Transactions history";
            }

            $p->can_delete = $canDelete;
            $p->cannot_delete_reason = $cannotDeleteReason;

            $pStock = $productGradeStockMap[$p->id] ?? [];
            $gradeStocks = [];
            $lockedGradeIds = [];

            foreach ($p->grades as $g) {
                $gNameUpper = strtoupper(trim($g->name));
                $qty = 0;
                if (isset($pStock[$gNameUpper])) {
                    $qty = $pStock[$gNameUpper];
                } elseif (in_array($gNameUpper, ['N/A', 'NONE', 'NA', 'N / A'])) {
                    $qty = $pStock['NONE'] ?? $pStock['N/A'] ?? $pStock[''] ?? 0;
                }

                if ($qty > 0) {
                    $gradeStocks[$g->id] = [
                        'qty' => $qty,
                        'name' => $g->name,
                        'has_stock' => true
                    ];
                    $lockedGradeIds[] = $g->id;
                }
            }

            foreach ($pStock as $stkGradeNorm => $stkQty) {
                if ($stkQty > 0) {
                    $matchedG = $allGradesKeyed->get($stkGradeNorm);
                    if (!$matchedG && in_array($stkGradeNorm, ['NONE', 'N/A', '', 'DEFAULT'])) {
                        $matchedG = $allGradesKeyed->get('N/A') ?: $allGradesKeyed->get('NONE');
                    }
                    if ($matchedG && !in_array($matchedG->id, $lockedGradeIds)) {
                        $gradeStocks[$matchedG->id] = [
                            'qty' => $stkQty,
                            'name' => $matchedG->name,
                            'has_stock' => true
                        ];
                        $lockedGradeIds[] = $matchedG->id;
                        if (!in_array($matchedG->id, $gradeIds)) {
                            $gradeIds[] = $matchedG->id;
                            $gradeNames[] = $matchedG->name;
                        }
                    }
                }
            }

            $p->gradeIds = $gradeIds;
            $p->gradeNames = $gradeNames;
            $p->grade_stocks = $gradeStocks;
            $p->locked_grade_ids = $lockedGradeIds;
            return $p;
        };

        $rawProducts = Product::with('grades')
            ->where('type', 'RAW')
            ->orderBy('name', 'asc')
            ->get()
            ->map($attachData);
            
        $semiProducts = Product::with('grades')
            ->where('type', 'SEMI')
            ->orderBy('name', 'asc')
            ->get()
            ->map($attachData);

        $finishedProducts = Product::with('grades')
            ->where('type', 'FINISHED')
            ->orderBy('name', 'asc')
            ->get()
            ->map($attachData);

        $packagingProducts = Product::with('grades')
            ->where('type', 'PACKAGING')
            ->orderBy('name', 'asc')
            ->get()
            ->map($attachData);
            
        $allActiveGrades = \App\Models\Grade::where('is_active', true)->orderByRaw("CASE WHEN UPPER(name) IN ('NONE', 'N/A') THEN 0 ELSE 1 END")->orderBy('id')->get();
        
        $pageData = [
            'rawProducts' => $rawProducts,
            'semiProducts' => $semiProducts,
            'finishedProducts' => $finishedProducts,
            'packagingProducts' => $packagingProducts,
            'allGrades' => $allActiveGrades,
        ];
        return view('admin.products', compact('pageData'));
    }

    public function productsPdf()
    {
        @ini_set('memory_limit', '1024M');
        if (!app()->runningInConsole()) {
            @set_time_limit(300);
        }

        $rawProducts = Product::where('type', 'RAW')
            ->orderBy('name', 'asc')
            ->get();
            
        $semiProducts = Product::with('grades')
            ->where('type', 'SEMI')
            ->orderBy('name', 'asc')
            ->get();

        $semiProducts->transform(function($p) {
            $p->gradeNames = $p->grades->pluck('name')->toArray();
            return $p;
        });

        $finishedProducts = Product::with('grades')
            ->where('type', 'FINISHED')
            ->orderBy('name', 'asc')
            ->get();
            
        $finishedProducts->transform(function($p) {
            $p->gradeNames = $p->grades->pluck('name')->toArray();
            return $p;
        });

        $packagingProducts = Product::with('grades')
            ->where('type', 'PACKAGING')
            ->orderBy('name', 'asc')
            ->get();
            
        $packagingProducts->transform(function($p) {
            $p->gradeNames = $p->grades->pluck('name')->toArray();
            return $p;
        });

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.products_pdf', [
            'rawProducts' => $rawProducts,
            'semiProducts' => $semiProducts,
            'finishedProducts' => $finishedProducts,
            'packagingProducts' => $packagingProducts,
        ])->setPaper('A4', 'portrait');

        return $pdf->download('PPF_PRODUCTS_LIST_' . now()->format('Ymd_His') . '.pdf');
    }

    private function canModifyProducts(): bool
    {
        $authUser = session('auth_user') ?? (auth()->check() ? auth()->user()->toArray() : null);
        $userRole = strtoupper((string)($authUser['role'] ?? ''));
        if ($userRole === 'ADMIN') {
            return true;
        }
        $rawPerms = $authUser['permissions'] ?? null;
        if (is_string($rawPerms)) {
            $decoded = json_decode($rawPerms, true);
            $userPerms = is_array($decoded) ? $decoded : [];
        } elseif (is_array($rawPerms)) {
            $userPerms = $rawPerms;
        } else {
            $userPerms = null;
        }

        if ($userPerms === null) {
            return in_array($userRole, ['STOCK_MANAGER', 'FINISHED'], true);
        }

        $normalized = array_map(fn($p) => is_string($p) ? strtolower(trim($p)) : $p, $userPerms);
        $hasGranular = false;
        foreach ($normalized as $np) {
            if (is_string($np) && (str_starts_with($np, 'view_') || str_starts_with($np, 'edit_'))) {
                $hasGranular = true;
                break;
            }
        }

        $canEdit = in_array('can_manage', $normalized, true)
            || in_array('edit_admin_products', $normalized, true)
            || in_array('edit_stock_manager_products', $normalized, true)
            || in_array('edit_products', $normalized, true)
            || (!$hasGranular && (
                in_array('admin_products', $normalized, true)
                || in_array('stock_manager_products', $normalized, true)
                || in_array('module_admin_products', $normalized, true)
                || in_array('module_stock_manager_products', $normalized, true)
            ));

        if ($canEdit) {
            return true;
        }
        if (in_array($userRole, ['SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER'], true)) {
            return false;
        }
        return true;
    }

    public function storeProduct(Request $request)
    {
        if (!$this->canModifyProducts()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. You have View-Only permissions for products and cannot add or edit products.'
            ], 403);
        }

        try {
            $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'type' => 'required|in:RAW,SEMI,FINISHED,PACKAGING',
                'rate' => 'nullable|numeric|min:0',
                'threshold' => 'nullable|numeric|min:0',
                'grades' => 'nullable',
                'allowed_roles' => 'nullable',
                'image' => 'nullable|image|max:2048'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors()
                ], 422);
            }

            // Parse JSON arrays safely
            $grades = [];
            if ($request->has('grades') && $request->grades !== null && $request->grades !== '' && $request->grades !== 'null') {
                if (is_array($request->grades)) {
                    $grades = $request->grades;
                } else {
                    $decoded = json_decode($request->grades, true);
                    $grades = is_array($decoded) ? $decoded : [];
                }
                $grades = array_values(array_filter($grades, fn($g) => !empty($g)));
            }

            $allowedRoles = [];
            if ($request->has('allowed_roles') && $request->allowed_roles !== null && $request->allowed_roles !== '' && $request->allowed_roles !== 'null') {
                if (is_array($request->allowed_roles)) {
                    $allowedRoles = $request->allowed_roles;
                } else {
                    $decoded = json_decode($request->allowed_roles, true);
                    $allowedRoles = is_array($decoded) ? $decoded : [];
                }
                $allowedRoles = array_values(array_filter($allowedRoles, fn($r) => !empty($r)));
            }

            $imageUrl = $request->image_url;
            if ($request->hasFile('image')) {
                $path = $request->file('image')->store('products', 'public');
                $imageUrl = '/storage/' . $path;
            }

            $data = [
                'name' => trim((string)$request->name),
                'type' => strtoupper(trim((string)$request->type)),
                'unit' => !empty($request->unit) ? trim((string)$request->unit) : 'KG',
                'rate' => (float)($request->filled('rate') ? $request->rate : 0.00),
                'threshold' => (float)($request->filled('threshold') ? $request->threshold : 0.00),
                'allowed_roles' => $allowedRoles
            ];
            
            if ($imageUrl !== null) {
                $data['image_url'] = $imageUrl;
            }

            $oldType = null;
            if ($request->filled('product_id')) {
                $product = Product::findOrFail($request->product_id);
                $oldType = $product->type;
                $oldBaseRate = (float) ($product->rate ?? 0);
                try {
                    $product->update($data);
                } catch (\Throwable $saveEx) {
                    if (str_contains($saveEx->getMessage(), '1265') || str_contains(strtolower($saveEx->getMessage()), 'truncated')) {
                        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite') {
                            \Illuminate\Support\Facades\DB::statement("ALTER TABLE products MODIFY COLUMN type VARCHAR(50) NOT NULL DEFAULT 'RAW'");
                            \Illuminate\Support\Facades\DB::statement("ALTER TABLE stocks MODIFY COLUMN stage VARCHAR(50) NOT NULL DEFAULT 'RAW'");
                        }
                        $product->update($data);
                    } else {
                        throw $saveEx;
                    }
                }

                \App\Models\StockRateHistory::recordChange(
                    (int) $product->id,
                    null,
                    null,
                    (float) ($product->rate ?? 0),
                    $oldBaseRate,
                    'product_update'
                );

                if (is_array($grades)) {
                    // Prevent unselecting grades that currently have stock (> 0)
                    $stockGrades = DB::table('stocks')
                        ->where('product_id', $product->id)
                        ->groupBy(DB::raw("UPPER(TRIM(grade))"))
                        ->selectRaw("UPPER(TRIM(grade)) as grade_norm, SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as net_qty")
                        ->havingRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) > 0")
                        ->get();

                    if ($stockGrades->isNotEmpty()) {
                        $allGradeModels = \App\Models\Grade::all()->keyBy(fn($g) => strtoupper(trim($g->name)));
                        foreach ($stockGrades as $esg) {
                            $norm = $esg->grade_norm;
                            $matchedGrade = $allGradeModels->get($norm);
                            if (!$matchedGrade && in_array($norm, ['NONE', 'N/A', '', 'DEFAULT'])) {
                                $matchedGrade = $allGradeModels->get('N/A') ?: $allGradeModels->get('NONE');
                            }
                            if ($matchedGrade && !in_array($matchedGrade->id, $grades)) {
                                $grades[] = $matchedGrade->id;
                            }
                        }
                    }

                    $product->grades()->sync($grades);
                }
                
                // If type/category changed (e.g. RAW -> PACKAGING), update existing stocks stage
                if (!empty($oldType) && $oldType !== $data['type']) {
                    try {
                        \App\Models\Stock::where('product_id', $product->id)
                            ->where('stage', $oldType)
                            ->update(['stage' => $data['type']]);
                    } catch (\Throwable $stockEx) {
                        \Illuminate\Support\Facades\Log::warning('Stock stage sync notice: ' . $stockEx->getMessage());
                    }
                }

                // Sync to stock_limits table if present
                try {
                    \Illuminate\Support\Facades\DB::table('stock_limits')
                        ->where('product_id', $product->id)
                        ->update(['alert_limit' => $data['threshold']]);
                } catch (\Throwable $limitEx) {
                    \Illuminate\Support\Facades\Log::warning('Stock limits sync skipped: ' . $limitEx->getMessage());
                }
                    
                $msg = 'Product updated successfully!';
            } else {
                try {
                    $product = Product::create($data);
                } catch (\Throwable $saveEx) {
                    if (str_contains($saveEx->getMessage(), '1265') || str_contains(strtolower($saveEx->getMessage()), 'truncated')) {
                        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite') {
                            \Illuminate\Support\Facades\DB::statement("ALTER TABLE products MODIFY COLUMN type VARCHAR(50) NOT NULL DEFAULT 'RAW'");
                            \Illuminate\Support\Facades\DB::statement("ALTER TABLE stocks MODIFY COLUMN stage VARCHAR(50) NOT NULL DEFAULT 'RAW'");
                        }
                        $product = Product::create($data);
                    } else {
                        throw $saveEx;
                    }
                }

                if (is_array($grades) && !empty($grades)) {
                    $product->grades()->sync($grades);
                }
                \App\Models\StockRateHistory::recordChange(
                    (int) $product->id,
                    null,
                    null,
                    (float) ($product->rate ?? 0),
                    (float) ($product->rate ?? 0),
                    'product_create'
                );
                $msg = 'Product created successfully!';
            }

            return response()->json([
                'success' => true,
                'message' => $msg,
                'product' => $product
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('storeProduct failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'request' => $request->except(['image'])
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save product: ' . $e->getMessage()
            ], 500);
        }
    }

    public function checkProductDeletionBlock(Product $product): ?string
    {
        // 1. Check stock
        $stockBreakdown = DB::table('stocks')
            ->where('product_id', $product->id)
            ->groupBy('stage', 'grade')
            ->selectRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as qty")
            ->havingRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) > 0")
            ->get();

        $totalAvailable = (float) $stockBreakdown->sum('qty');
        if ($totalAvailable > 0.0001) {
            return "Cannot delete product: it has " . number_format($totalAvailable, 2) . " " . ($product->unit ?? 'units') . " available in Stock! Please dispatch or adjust stock to 0 first.";
        }

        // 2. Check pending orders in Sales / Dispatch / Subadmin
        if (Schema::hasTable('order_items') && Schema::hasTable('orders')) {
            $pendingItem = DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->where('order_items.product_id', $product->id)
                ->where(function($q) {
                    $q->whereNull('orders.status')
                      ->orWhere('orders.status', '!=', 'CANCELLED');
                })
                ->where(function($q) {
                    $q->whereNotIn(DB::raw("UPPER(TRIM(COALESCE(orders.dispatch_status, '')))"), [
                        'DONE', 'COMPLETED', 'FULLY DISPATCHED', 'FULLY_DISPATCHED', 'CLOSED'
                    ])
                    ->orWhereNull('orders.dispatch_status')
                    ->orWhereRaw("order_items.quantity > COALESCE(order_items.dispatched_qty, 0)");
                })
                ->select('orders.id as order_id')
                ->orderBy('orders.id', 'desc')
                ->first();

            if ($pendingItem) {
                $ordCode = 'ORD-' . str_pad($pendingItem->order_id, 4, '0', STR_PAD_LEFT);
                return "Cannot delete product: in use by pending Order #{$ordCode} (Sales / Dispatch)! Please cancel or complete the order first.";
            }

            // Check any non-cancelled order history
            $historyItem = DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->where('order_items.product_id', $product->id)
                ->where(function($q) {
                    $q->whereNull('orders.status')
                      ->orWhere('orders.status', '!=', 'CANCELLED');
                })
                ->select('orders.id as order_id')
                ->orderBy('orders.id', 'desc')
                ->first();

            if ($historyItem) {
                $ordCode = 'ORD-' . str_pad($historyItem->order_id, 4, '0', STR_PAD_LEFT);
                return "Cannot delete product: in use in Order #{$ordCode}! Deleting it would corrupt order history.";
            }

            // Check ANY order item including cancelled orders so historical records are never lost
            $anyOrderItem = DB::table('order_items')
                ->where('product_id', $product->id)
                ->orderBy('order_id', 'desc')
                ->first();

            if ($anyOrderItem) {
                $ordCode = 'ORD-' . str_pad($anyOrderItem->order_id, 4, '0', STR_PAD_LEFT);
                return "Cannot delete product: previously used in Order #{$ordCode} (order history)! Deleting it would cause data loss.";
            }
        }

        // 3. Check purchase orders
        if (Schema::hasTable('purchase_orders')) {
            $pendingPo = DB::table('purchase_orders')
                ->where('product_id', $product->id)
                ->where(function($q) {
                    $q->whereIn(DB::raw("UPPER(TRIM(status))"), ['PENDING', 'OPEN', 'IN_PROGRESS', 'PROCESSING'])
                      ->orWhereNull('status');
                })
                ->orderBy('id', 'desc')
                ->first();

            if ($pendingPo) {
                $poCode = 'PO-' . str_pad($pendingPo->id, 4, '0', STR_PAD_LEFT);
                return "Cannot delete product: in use by pending Purchase Order #{$poCode}!";
            }

            $existingPo = DB::table('purchase_orders')
                ->where('product_id', $product->id)
                ->orderBy('id', 'desc')
                ->first();

            if ($existingPo) {
                $poCode = 'PO-' . str_pad($existingPo->id, 4, '0', STR_PAD_LEFT);
                return "Cannot delete product: in use in Purchase Order #{$poCode}!";
            }
        }

        // 4. Check production logs (outputs & inputs)
        if (Schema::hasTable('production_logs')) {
            $prodLog = DB::table('production_logs')->where('output_product_id', $product->id)->first();
            if ($prodLog) {
                return "Cannot delete product: recorded as output in Production Log #{$prodLog->id}!";
            }
            if (Schema::hasColumn('production_logs', 'input_product_id')) {
                $legacyInput = DB::table('production_logs')->where('input_product_id', $product->id)->first();
                if ($legacyInput) {
                    return "Cannot delete product: recorded as input in Production Log #{$legacyInput->id}!";
                }
            }
        }
        if (Schema::hasTable('production_log_inputs')) {
            $prodInput = DB::table('production_log_inputs')->where('input_product_id', $product->id)->first();
            if ($prodInput) {
                return "Cannot delete product: recorded as input in Production Log #{$prodInput->production_log_id}!";
            }
        }

        // 5. Check ANY historical stock activity (even if net stock is currently 0)
        if (Schema::hasTable('stocks')) {
            $stockHistoryCount = DB::table('stocks')->where('product_id', $product->id)->count();
            if ($stockHistoryCount > 0) {
                return "Cannot delete product: it has {$stockHistoryCount} historical Stock " . ($stockHistoryCount === 1 ? 'entry' : 'entries') . " in the software and cannot be deleted to prevent data loss.";
            }
        }

        // 6. Check transactions referencing product_id (if column exists)
        if (Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'product_id')) {
            if (DB::table('transactions')->where('product_id', $product->id)->exists()) {
                return "Cannot delete product: recorded in Transactions history!";
            }
        }

        return null;
    }

    public function destroyProduct($id)
    {
        if (!$this->canModifyProducts()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. You have View-Only permissions for products and cannot delete products.'
            ], 403);
        }

        $blockReason = null;
        DB::transaction(function () use ($id, &$blockReason) {
            $product = Product::whereKey($id)->lockForUpdate()->firstOrFail();

            $blockReason = $this->checkProductDeletionBlock($product);
            if ($blockReason !== null) {
                return;
            }

            // Product has never been used anywhere in the software: safely clean up metadata and delete
            if (Schema::hasTable('stock_rate_histories')) {
                \App\Models\StockRateHistory::where('product_id', $product->id)->delete();
            }
            \App\Models\StockLimit::where('product_id', $product->id)->delete();
            $product->grades()->detach();
            $product->delete();
        });

        if ($blockReason !== null) {
            return response()->json([
                'success' => false,
                'message' => $blockReason
            ], 422);
        }

        return response()->json(['success' => true, 'message' => 'Product deleted!']);
    }

    public function toggleProductStatus($id)
    {
        if (!$this->canModifyProducts()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. You have View-Only permissions for products.'
            ], 403);
        }

        $p = Product::findOrFail($id);
        $p->is_active = !$p->is_active;
        $p->save();
        return response()->json(['success' => true]);
    }

    public function hasStockLimitsRateColumn(): bool
    {
        static $hasCol = null;
        if ($hasCol !== null) return $hasCol;

        try {
            if (\Illuminate\Support\Facades\Schema::hasColumn('stock_limits', 'rate')) {
                return $hasCol = true;
            }
            \Illuminate\Support\Facades\Schema::table('stock_limits', function (\Illuminate\Database\Schema\Blueprint $table) {
                if (!\Illuminate\Support\Facades\Schema::hasColumn('stock_limits', 'rate')) {
                    $table->decimal('rate', 10, 2)->nullable()->default(null)->after('alert_limit');
                }
            });
            return $hasCol = \Illuminate\Support\Facades\Schema::hasColumn('stock_limits', 'rate');
        } catch (\Throwable $e) {
            return $hasCol = false;
        }
    }

    public function cleanupDuplicateProductsAndLimits(): void
    {
        try {
            // 1. Clean up duplicate stock_limits where stage & grade normalize to the same values
            $limits = DB::table('stock_limits')->get();
            $seen = [];
            $idsToDelete = [];

            foreach ($limits as $l) {
                $st = strtoupper(trim((string)$l->stage));
                if (in_array($st, ['FG', 'FINISHED'])) $st = 'FINISHED';
                elseif (in_array($st, ['PKG', 'PM', 'PACKAGING'])) $st = 'PACKAGING';
                elseif ($st === 'SEMI') $st = 'SEMI';
                elseif ($st === 'RAW') $st = 'RAW';

                $gr = strtoupper(trim((string)($l->grade ?? '')));
                if (in_array($gr, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'])) $gr = 'NONE';

                $key = "{$l->product_id}_{$st}_{$gr}";
                if (isset($seen[$key])) {
                    $idsToDelete[] = $l->id;
                } else {
                    $seen[$key] = $l->id;
                }
            }

            if (!empty($idsToDelete)) {
                DB::table('stock_limits')->whereIn('id', $idsToDelete)->delete();
            }

            // 2. Find and merge duplicate products in products table (e.g. HVP SOYA POWDER SD)
            $products = Product::orderBy('id', 'asc')->get();
            $grouped = [];
            foreach ($products as $p) {
                $nameNorm = strtoupper(trim((string)$p->name));
                $tNorm = strtoupper(trim((string)$p->type));
                if (in_array($tNorm, ['FG', 'FINISHED'])) $tNorm = 'FINISHED';
                elseif (in_array($tNorm, ['PKG', 'PM', 'PACKAGING'])) $tNorm = 'PACKAGING';

                $key = "{$nameNorm}_{$tNorm}";
                $grouped[$key][] = $p;
            }

            foreach ($grouped as $prods) {
                if (count($prods) <= 1) continue;

                $primary = $prods[0];
                $duplicatesToDelete = array_slice($prods, 1);

                $primaryStock = (float) DB::table('stocks')
                    ->where('product_id', $primary->id)
                    ->selectRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as net")
                    ->value('net');

                foreach ($duplicatesToDelete as $extra) {
                    $extraStock = (float) DB::table('stocks')
                        ->where('product_id', $extra->id)
                        ->selectRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as net")
                        ->value('net');

                    // NEVER delete stock records - always reassign duplicate product's stock to primary to prevent any data loss
                    DB::table('stocks')->where('product_id', $extra->id)->update(['product_id' => $primary->id]);
                    $primaryStock += $extraStock;

                    // Reassign any orders / order_items from extra to primary
                    DB::table('order_items')->where('product_id', $extra->id)->update(['product_id' => $primary->id]);

                    // Reassign production logs
                    DB::table('production_logs')->where('output_product_id', $extra->id)->update(['output_product_id' => $primary->id]);
                    DB::table('production_logs')->where('input_product_id', $extra->id)->update(['input_product_id' => $primary->id]);

                    // Reassign transactions
                    DB::table('transactions')->where('product_id', $extra->id)->update(['product_id' => $primary->id]);

                    // Migrate any stock_limits (min_qty / rate) from duplicate product to primary before cleanup
                    $extraLimits = DB::table('stock_limits')->where('product_id', $extra->id)->get();
                    foreach ($extraLimits as $el) {
                        $elSt = strtoupper(trim((string) $el->stage));
                        if (in_array($elSt, ['FG', 'FINISHED'])) $elSt = 'FINISHED';
                        elseif (in_array($elSt, ['PKG', 'PM', 'PACKAGING'])) $elSt = 'PACKAGING';
                        $elGr = strtoupper(trim((string) ($el->grade ?? '')));
                        if (in_array($elGr, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'])) $elGr = 'NONE';

                        $primaryLimit = \App\Models\StockLimit::where('product_id', $primary->id)
                            ->where('stage', $elSt)
                            ->where('grade', $elGr)
                            ->first();
                        if ($primaryLimit) {
                            $dirty = false;
                            if ((float) ($primaryLimit->alert_limit ?? 0) <= 0 && (float) ($el->alert_limit ?? 0) > 0) {
                                $primaryLimit->alert_limit = $el->alert_limit;
                                $dirty = true;
                            }
                            if ($this->hasStockLimitsRateColumn() && ($primaryLimit->rate === null || (float) $primaryLimit->rate <= 0) && isset($el->rate) && (float) $el->rate > 0) {
                                $primaryLimit->rate = $el->rate;
                                $dirty = true;
                            }
                            if ($dirty) {
                                $primaryLimit->save();
                            }
                        } else {
                            $insertData = [
                                'product_id' => $primary->id,
                                'stage' => $elSt,
                                'grade' => $elGr,
                                'alert_limit' => $el->alert_limit ?? 0,
                            ];
                            if ($this->hasStockLimitsRateColumn() && isset($el->rate)) {
                                $insertData['rate'] = $el->rate;
                            }
                            \App\Models\StockLimit::create($insertData);
                        }
                    }

                    // Reassign rate history records before deleting duplicate product
                    if (Schema::hasTable('stock_rate_histories')) {
                        DB::table('stock_rate_histories')->where('product_id', $extra->id)->update(['product_id' => $primary->id]);
                    }

                    // Delete pivot & limits for extra
                    DB::table('grade_product')->where('product_id', $extra->id)->delete();
                    DB::table('stock_limits')->where('product_id', $extra->id)->delete();

                    // Delete the duplicate product
                    $extra->delete();
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('cleanupDuplicateProductsAndLimits warning: ' . $e->getMessage());
        }
    }

    // ── LIVE STOCK ─────────────────────────────────────────────────────────
    public function stock()
    {
        $this->cleanupDuplicateProductsAndLimits();

        $allStock = $this->getAggregatedLiveStock();

        $allProducts = Product::with('grades')
            ->orderBy('name', 'asc')
            ->get();

        $stockLogsByKey = Stock::with(['user:id,name', 'product:id,name,unit'])
            ->latest()
            ->limit(500)
            ->get()
            ->groupBy(fn ($log) => "{$log->product_id}_{$log->grade}_{$log->stage}")
            ->map(fn ($logs) => $logs->map(fn ($log) => [
                'id' => $log->id,
                'product_id' => $log->product_id,
                'product_name' => $log->product?->name,
                'unit' => $log->product?->unit,
                'stage' => $log->stage,
                'grade' => $log->grade,
                'quantity' => (float) $log->quantity,
                'transaction_type' => $log->transaction_type,
                'notes' => $log->notes,
                'user_name' => $log->user?->name ?? 'Unknown',
                'date' => $log->date ? \Carbon\Carbon::parse($log->date)->timezone('Asia/Kolkata')->format('d M Y, h:i A') : optional($log->created_at)->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'created_at' => optional($log->created_at)->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ])->values());

        $allLocations = Location::orderBy('name')->get(['id', 'name']);
        $primaryLocName = $allLocations->first(fn($l) => in_array(strtoupper(trim($l->name)), ['MAIN WAREHOUSE', 'DEFAULT', 'GENERAL', 'WAREHOUSE', 'MAIN']))?->name ?: $allLocations->first()?->name;

        $locationMappings = $this->getLocationAndUnassignedMappings($primaryLocName, $allStock);

        $pageData = [
            'allStock' => $allStock,
            'allProducts' => $allProducts,
            'stockLogsByKey' => $stockLogsByKey,
            'locationMappings' => $locationMappings,
            'allLocations' => $allLocations,
        ];
        return view('admin.stock', compact('pageData'));
    }

    /**
     * Helper to get aggregated live stock cleanly across all SQL modes.
     * Groups strictly by table columns to guarantee 100% ONLY_FULL_GROUP_BY compliance on all MySQL/MariaDB engines.
     */
    protected function getAggregatedLiveStock(?string $date = null): \Illuminate\Support\Collection
    {
        $query = DB::table('stocks')
            ->selectRaw("
                stocks.product_id,
                stocks.stage,
                stocks.grade,
                SUM(CASE WHEN stocks.transaction_type = 'IN' THEN stocks.quantity ELSE -stocks.quantity END) as quantity
            ");

        if ($date) {
            $query->whereRaw('COALESCE(stocks.date, stocks.created_at) <= ?', [$date . ' 23:59:59']);
        }

        $rawStockAgg = $query->groupBy('stocks.product_id', 'stocks.stage', 'stocks.grade')->get();

        $stockAggMap = [];
        foreach ($rawStockAgg as $row) {
            $st = strtoupper(trim((string)$row->stage));
            if (in_array($st, ['FG', 'FINISHED'])) $st = 'FINISHED';
            elseif (in_array($st, ['PKG', 'PM', 'PACKAGING'])) $st = 'PACKAGING';
            elseif ($st === 'SEMI') $st = 'SEMI';
            elseif ($st === 'RAW') $st = 'RAW';

            $gr = strtoupper(trim((string)($row->grade ?? '')));
            if (in_array($gr, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'])) $gr = 'NONE';

            $key = "{$row->product_id}_{$st}_{$gr}";
            if (!isset($stockAggMap[$key])) {
                $stockAggMap[$key] = [
                    'product_id' => $row->product_id,
                    'stage'      => $st,
                    'grade'      => $gr,
                    'quantity'   => (float) $row->quantity,
                ];
            } else {
                $stockAggMap[$key]['quantity'] += (float) $row->quantity;
            }
        }

        $products = DB::table('products')->get()->keyBy('id');
        $hasLimitRate = $this->hasStockLimitsRateColumn();
        $limits = DB::table('stock_limits')->get();
        $limitsMap = [];
        foreach ($limits as $l) {
            $st = strtoupper(trim((string)$l->stage));
            if (in_array($st, ['FG', 'FINISHED'])) $st = 'FINISHED';
            elseif (in_array($st, ['PKG', 'PM', 'PACKAGING'])) $st = 'PACKAGING';
            elseif ($st === 'SEMI') $st = 'SEMI';
            elseif ($st === 'RAW') $st = 'RAW';

            $gr = strtoupper(trim((string)($l->grade ?? '')));
            if (in_array($gr, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'])) $gr = 'NONE';

            $key = "{$l->product_id}_{$st}_{$gr}";
            if (!isset($limitsMap[$key])) {
                $limitsMap[$key] = $l;
            } else {
                if (($l->alert_limit ?? 0) > ($limitsMap[$key]->alert_limit ?? 0)) {
                    $limitsMap[$key]->alert_limit = $l->alert_limit;
                }
                if ($hasLimitRate && isset($l->rate) && ($l->rate ?? 0) > ($limitsMap[$key]->rate ?? 0)) {
                    $limitsMap[$key]->rate = $l->rate;
                }
            }
        }

        $cutoffStr = null;
        $hasRateHistory = false;
        $rateHistoryByProduct = [];
        $rateHistoryByStage = [];
        if ($date) {
            $normalizedDate = Carbon::parse($date)->format('Y-m-d');
            $cutoffStr = $normalizedDate . ' 23:59:59';
            $hasRateHistory = Schema::hasTable('stock_rate_histories');
            if ($hasRateHistory && !empty($stockAggMap)) {
                $productIdsForRates = array_values(array_unique(array_column($stockAggMap, 'product_id')));
                $historyRows = DB::table('stock_rate_histories')
                    ->whereIn('product_id', $productIdsForRates)
                    ->orderBy('effective_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();

                foreach ($historyRows as $hr) {
                    $normHrStage = \App\Models\StockRateHistory::normalizeStage($hr->stage);
                    if ($normHrStage === null) {
                        $rateHistoryByProduct[$hr->product_id][] = $hr;
                    } else {
                        $normHrGrade = \App\Models\StockRateHistory::normalizeGrade($hr->grade);
                        $rateHistoryByStage["{$hr->product_id}_{$normHrStage}_{$normHrGrade}"][] = $hr;
                    }
                }
            }
        }

        $allStock = collect();
        $dedupByKey = [];

        foreach ($stockAggMap as $key => $agg) {
            $product = $products->get($agg['product_id']);
            if (!$product) {
                continue;
            }

            $lim = $limitsMap[$key] ?? null;
            if ($cutoffStr !== null && $hasRateHistory) {
                $prodId = $agg['product_id'];
                $stageKey = "{$prodId}_{$agg['stage']}_{$agg['grade']}";
                $stageRows = $rateHistoryByStage[$stageKey] ?? [];
                $prodRows = $rateHistoryByProduct[$prodId] ?? [];

                if (!empty($stageRows)) {
                    $resolvedLimitRate = \App\Models\StockRateHistory::resolveRateAtCutoff($stageRows, $cutoffStr);
                    $limitRate = $resolvedLimitRate !== null ? $resolvedLimitRate : 0.0;
                } else {
                    $limitRate = $hasLimitRate && $lim ? (float) ($lim->rate ?? 0) : 0.0;
                }

                if (!empty($prodRows)) {
                    $resolvedProdRate = \App\Models\StockRateHistory::resolveRateAtCutoff($prodRows, $cutoffStr);
                    $baseProductRate = $resolvedProdRate !== null ? $resolvedProdRate : (float) ($product->rate ?? 0);
                } else {
                    $baseProductRate = (float) ($product->rate ?? 0);
                }

                $rate = $limitRate > 0 ? $limitRate : $baseProductRate;
            } else {
                $limitRate = $hasLimitRate && $lim ? (float)($lim->rate ?? 0) : 0;
                $rate = $limitRate > 0 ? $limitRate : (float)($product->rate ?? 0);
            }

            $alertLim = $lim ? (float)($lim->alert_limit ?? 0) : 0;
            $thresh = (float)($product->threshold ?? 0);
            $hasExplicitZeroLimit = $lim !== null && $alertLim <= 0 && (!isset($lim->rate) || $lim->rate === null);
            $alertLimit = ($lim !== null && ($alertLim > 0 || $hasExplicitZeroLimit)) ? $alertLim : $thresh;

            $normName = strtoupper(trim((string)$product->name));
            $dedupKey = "{$normName}_{$agg['stage']}_{$agg['grade']}";

            if (isset($dedupByKey[$dedupKey])) {
                // If multiple product entries share the exact same name, stage, and grade, merge quantity to ensure zero duplicates
                $existing = $dedupByKey[$dedupKey];
                $existing->quantity += $agg['quantity'];
                if ($rate > $existing->rate) {
                    $existing->rate = $rate;
                }
                if ((float) ($existing->alert_limit ?? 0) <= 0 && $alertLimit > 0) {
                    $existing->alert_limit = $alertLimit;
                }
                continue;
            }

            $item = (object) [
                'productId'    => $agg['product_id'],
                'name'         => $product->name,
                'type'         => $product->type ?? null,
                'unit'         => $product->unit,
                'threshold'    => $product->threshold,
                'product_rate' => $product->rate,
                'rate'         => $rate,
                'sort_order'   => $product->sort_order ?? 0,
                'stage'        => $agg['stage'],
                'grade'        => $agg['grade'],
                'alert_limit'  => $alertLimit,
                'quantity'     => $agg['quantity'],
            ];

            $dedupByKey[$dedupKey] = $item;
            $allStock->push($item);
        }

        return $allStock->sort(function ($a, $b) {
            $stageOrder = ['RAW' => 1, 'SEMI' => 2, 'FINISHED' => 3, 'PACKAGING' => 4];
            $prioA = $stageOrder[$a->stage] ?? 99;
            $prioB = $stageOrder[$b->stage] ?? 99;
            if ($prioA !== $prioB) return $prioA <=> $prioB;

            $nameCmp = strcasecmp(trim($a->name), trim($b->name));
            if ($nameCmp !== 0) return $nameCmp;

            return strcasecmp(trim($a->grade), trim($b->grade));
        })->values();
    }

    /**
     * Helper to get location and unassigned mappings cleanly across all SQL modes.
     */
    protected function getLocationAndUnassignedMappings(?string $primaryLocName, ?\Illuminate\Support\Collection $allStock = null, ?string $date = null): array
    {
        if ($allStock === null) {
            $allStock = $this->getAggregatedLiveStock($date);
        }

        $locQuery = DB::table('stocks')
            ->join('locations', 'stocks.location_id', '=', 'locations.id')
            ->selectRaw("
                stocks.product_id,
                CASE
                    WHEN UPPER(TRIM(stocks.stage)) IN ('FG', 'FINISHED') THEN 'FINISHED'
                    WHEN UPPER(TRIM(stocks.stage)) IN ('PKG', 'PM', 'PACKAGING') THEN 'PACKAGING'
                    ELSE UPPER(TRIM(stocks.stage))
                END as norm_stage,
                CASE 
                    WHEN UPPER(TRIM(COALESCE(stocks.grade, ''))) IN ('', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-') THEN 'NONE'
                    ELSE UPPER(TRIM(stocks.grade))
                END as norm_grade,
                locations.name as location_name,
                SUM(CASE WHEN stocks.transaction_type = 'IN' THEN stocks.quantity ELSE -stocks.quantity END) as quantity
            ");

        if ($date) {
            $locQuery->whereRaw('COALESCE(stocks.date, stocks.created_at) <= ?', [$date . ' 23:59:59']);
        }

        $rawLocationStock = $locQuery->groupBy('stocks.product_id', 'norm_stage', 'norm_grade', 'locations.name')
            ->havingRaw("SUM(CASE WHEN stocks.transaction_type = 'IN' THEN stocks.quantity ELSE -stocks.quantity END) > 0")
            ->get();

        $unassignedQuery = DB::table('stocks')
            ->whereNull('stocks.location_id')
            ->selectRaw("
                stocks.product_id,
                CASE
                    WHEN UPPER(TRIM(stocks.stage)) IN ('FG', 'FINISHED') THEN 'FINISHED'
                    WHEN UPPER(TRIM(stocks.stage)) IN ('PKG', 'PM', 'PACKAGING') THEN 'PACKAGING'
                    ELSE UPPER(TRIM(stocks.stage))
                END as norm_stage,
                CASE 
                    WHEN UPPER(TRIM(COALESCE(stocks.grade, ''))) IN ('', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-') THEN 'NONE'
                    ELSE UPPER(TRIM(stocks.grade))
                END as norm_grade,
                SUM(CASE WHEN stocks.transaction_type = 'IN' THEN stocks.quantity ELSE -stocks.quantity END) as quantity
            ");

        if ($date) {
            $unassignedQuery->whereRaw('COALESCE(stocks.date, stocks.created_at) <= ?', [$date . ' 23:59:59']);
        }

        $rawUnassignedStock = $unassignedQuery->groupBy('stocks.product_id', 'norm_stage', 'norm_grade')
            ->havingRaw("SUM(CASE WHEN stocks.transaction_type = 'IN' THEN stocks.quantity ELSE -stocks.quantity END) > 0")
            ->get();

        $locationMappings = [];
        foreach ($rawLocationStock as $ls) {
            $qty = (float) $ls->quantity;
            foreach (["{$ls->product_id}_{$ls->norm_grade}_{$ls->norm_stage}", "{$ls->product_id}__{$ls->norm_stage}"] as $k) {
                $locationMappings[$k][$ls->location_name] = ($locationMappings[$k][$ls->location_name] ?? 0) + $qty;
            }
        }

        if ($primaryLocName) {
            foreach ($rawUnassignedStock as $us) {
                $qty = (float) $us->quantity;
                foreach (["{$us->product_id}_{$us->norm_grade}_{$us->norm_stage}", "{$us->product_id}__{$us->norm_stage}"] as $k) {
                    $locationMappings[$k][$primaryLocName] = max(0, ($locationMappings[$k][$primaryLocName] ?? 0) + $qty);
                }
            }
        }

        if ($allStock) {
            foreach ($allStock as $s) {
                if ((float)($s->quantity ?? 0) <= 0) {
                    $pId = $s->productId ?? $s->product_id ?? null;
                    $st = strtoupper(trim((string)($s->stage ?? '')));
                    if (in_array($st, ['FG', 'FINISHED'])) $st = 'FINISHED';
                    elseif (in_array($st, ['PKG', 'PM', 'PACKAGING'])) $st = 'PACKAGING';
                    elseif ($st === 'SEMI') $st = 'SEMI';
                    elseif ($st === 'RAW') $st = 'RAW';

                    $normG = strtoupper(trim((string)($s->grade ?? '')));
                    if (in_array($normG, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'])) $normG = 'NONE';

                    if ($pId) {
                        unset($locationMappings["{$pId}_{$normG}_{$st}"]);
                        unset($locationMappings["{$pId}__{$st}"]);
                    }
                }
            }
        }

        return $locationMappings;
    }

    public function clearStock(Request $request)
    {
        $authUser = session('auth_user') ?? [];
        if (!empty($authUser['role']) && !in_array($authUser['role'], ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized. Only Admin can clear stock data.'], 403);
            }
            abort(403, 'Unauthorized.');
        }

        try {
            Schema::disableForeignKeyConstraints();
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        } catch (\Throwable $e) {}

        if (Schema::hasTable('stocks')) {
            try {
                DB::table('stocks')->truncate();
            } catch (\Throwable $e) {
                DB::table('stocks')->delete();
            }
        }

        try {
            Schema::enableForeignKeyConstraints();
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        } catch (\Throwable $e) {}

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'All live stock inventory data has been cleared successfully! All stock reset to 0.'
            ]);
        }

        return redirect()->back()->with('success', 'All live stock inventory data has been cleared successfully! All stock reset to 0.');
    }

    /**
     * Unified clean stock data aggregator for both PDF and CSV exports.
     * Guaranteed zero duplicates, 100% accurate quantities, and precise location mapping.
     */
    protected function getExportStockData(array $stages, ?string $date = null, bool $includeZero = true, bool $isHtmlLocation = true): array
    {
        $this->cleanupDuplicateProductsAndLimits();

        // 1. Get live/historical stock items aggregated cleanly and deduplicated
        $allStock = $this->getAggregatedLiveStock($date);

        // 2. Filter by requested stages
        $stageNormalized = array_map(function($st) {
            $st = strtoupper(trim((string)$st));
            if (in_array($st, ['FG', 'FINISHED'])) return 'FINISHED';
            if (in_array($st, ['PKG', 'PM', 'PACKAGING'])) return 'PACKAGING';
            return $st;
        }, $stages);

        $allLocations = Location::orderBy('name')->get(['id', 'name']);
        $primaryLocName = $allLocations->first(fn($l) => in_array(strtoupper(trim($l->name)), ['MAIN WAREHOUSE', 'DEFAULT', 'GENERAL', 'WAREHOUSE', 'MAIN']))?->name ?: $allLocations->first()?->name;

        // 3. Get accurate location mapping
        $locationMappings = $this->getLocationAndUnassignedMappings($primaryLocName, $allStock, $date);

        $items = [];
        $totalValuation = 0.0;
        $totalQuantity = 0.0;

        foreach ($allStock as $s) {
            $st = strtoupper(trim((string)$s->stage));
            if (in_array($st, ['FG', 'FINISHED'])) $normStage = 'FINISHED';
            elseif (in_array($st, ['PKG', 'PM', 'PACKAGING'])) $normStage = 'PACKAGING';
            else $normStage = $st;

            if (!in_array($normStage, $stageNormalized, true) && !in_array($st, $stageNormalized, true)) {
                continue;
            }

            $qty = (float)($s->quantity ?? 0);
            if (!$includeZero && $qty <= 0) {
                continue;
            }

            $normG = strtoupper(trim((string)($s->grade ?? '')));
            if (in_array($normG, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'])) {
                $normG = 'NONE';
            }

            // Location breakdown
            $locMapKey = "{$s->productId}_{$normG}_{$normStage}";
            $locFallbackKey = "{$s->productId}__{$normStage}";
            $locs = $locationMappings[$locMapKey] ?? ($locationMappings[$locFallbackKey] ?? []);

            if ($qty <= 0) {
                $locationText = 'Not Set';
            } elseif (!empty($locs)) {
                $locStrings = [];
                foreach ($locs as $locName => $lQty) {
                    if ($lQty > 0.0001) {
                        $locStrings[] = $locName . ' (' . number_format($lQty, 2) . ' ' . $s->unit . ')';
                    }
                }
                if ($isHtmlLocation) {
                    $locationText = !empty($locStrings) ? '&bull; ' . implode('<br>&bull; ', $locStrings) : ($primaryLocName ? $primaryLocName . ' (' . number_format($qty, 2) . ' ' . $s->unit . ')' : 'Not Set');
                } else {
                    $locationText = !empty($locStrings) ? implode(' | ', $locStrings) : ($primaryLocName ? $primaryLocName . ' (' . number_format($qty, 2) . ' ' . $s->unit . ')' : 'Not Set');
                }
            } else {
                if ($primaryLocName && $qty > 0) {
                    $locationText = $isHtmlLocation ? "&bull; {$primaryLocName} (" . number_format($qty, 2) . " {$s->unit})" : "{$primaryLocName} (" . number_format($qty, 2) . " {$s->unit})";
                } else {
                    $locationText = 'Not Set';
                }
            }

            $rate = (float) ($s->rate ?? 0.00);
            $amount = round($qty * $rate, 2);

            if ($qty > 0) {
                $totalValuation += $amount;
                $totalQuantity += $qty;
            }

            $items[] = [
                'productId' => $s->productId,
                'name'      => $s->name,
                'stage'     => $s->stage,
                'grade'     => $s->grade,
                'quantity'  => $qty,
                'unit'      => $s->unit,
                'rate'      => $rate,
                'amount'    => $amount,
                'location'  => $locationText,
            ];
        }

        return [
            'items'          => $items,
            'totalValuation' => $totalValuation,
            'totalQuantity'  => $totalQuantity,
        ];
    }

    public function downloadStockPdf(Request $request)
    {
        @ini_set('memory_limit', '1024M');
        if (!app()->runningInConsole()) {
            @set_time_limit(300);
        }

        $stages = $request->input('stages', ['RAW', 'SEMI', 'FINISHED', 'PACKAGING']);
        if (!is_array($stages)) {
            $stages = explode(',', $stages);
        }
        $stages = array_filter(array_map('trim', array_map('strtoupper', $stages)));
        if (empty($stages)) {
            $stages = ['RAW', 'SEMI', 'FINISHED', 'PACKAGING'];
        }
        
        $date = $request->input('date');
        $includeZero = $request->boolean('include_zero', true);

        $exportData = $this->getExportStockData($stages, $date, $includeZero, true);
        $items = $exportData['items'];
        $totalValuation = $exportData['totalValuation'];

        $authUser = session('auth_user');
        $userRole = strtoupper($authUser['role'] ?? '');
        $referer = strtolower($request->header('referer') ?? '');
        $path = strtolower($request->path());

        $isStockManager = ($userRole === 'STOCK_MANAGER')
            || str_contains($path, 'stock-manager')
            || str_contains($path, 'stock_manager')
            || in_array(strtolower($request->input('panel', '')), ['stock_manager', 'stock-manager'])
            || in_array(strtolower($request->input('source', '')), ['stock_manager', 'stock-manager'])
            || $request->boolean('is_stock_manager')
            || $request->boolean('hide_rate')
            || $request->boolean('hide_rates')
            || str_contains($referer, 'stock-manager')
            || str_contains($referer, 'stock_manager');

        $pdfData = [
            'items'          => $items,
            'totalValuation' => $totalValuation,
            'generatedOn'    => now()->format('d M Y, h:i A'),
            'stages'         => $stages,
            'date'           => $date,
            'isStockManager' => $isStockManager,
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.live-stock', $pdfData)
            ->setPaper('A4', 'portrait')
            ->setOption('isRemoteEnabled', true)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isFontSubsettingEnabled', true);
        
        $filename = 'PPF LIVE STOCK.pdf';

        return $pdf->download($filename);
    }

    public function downloadStockCsv(Request $request)
    {
        $stages = $request->input('stages', ['RAW', 'SEMI', 'FINISHED', 'PACKAGING']);
        if (!is_array($stages)) {
            $stages = explode(',', $stages);
        }
        $stages = array_filter(array_map('trim', array_map('strtoupper', $stages)));
        if (empty($stages)) {
            $stages = ['RAW', 'SEMI', 'FINISHED', 'PACKAGING'];
        }

        $date = $request->input('date');
        $includeZero = $request->boolean('include_zero', true);

        $exportData = $this->getExportStockData($stages, $date, $includeZero, false);
        $items = $exportData['items'];
        $totalValuation = $exportData['totalValuation'];
        $totalQuantity = $exportData['totalQuantity'];

        $authUser = session('auth_user');
        $userRole = strtoupper($authUser['role'] ?? '');
        $referer = strtolower($request->header('referer') ?? '');
        $path = strtolower($request->path());

        $isStockManager = ($userRole === 'STOCK_MANAGER')
            || str_contains($path, 'stock-manager')
            || str_contains($path, 'stock_manager')
            || in_array(strtolower($request->input('panel', '')), ['stock_manager', 'stock-manager'])
            || in_array(strtolower($request->input('source', '')), ['stock_manager', 'stock-manager'])
            || $request->boolean('is_stock_manager')
            || $request->boolean('hide_rate')
            || $request->boolean('hide_rates')
            || str_contains($referer, 'stock-manager')
            || str_contains($referer, 'stock_manager');

        $asOnDate = $date ? \Carbon\Carbon::parse($date)->format('d M Y') : now()->format('d M Y');
        $filename = 'ppf live stock.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0'
        ];

        $callback = function() use ($items, $stages, $date, $asOnDate, $isStockManager, $totalValuation, $totalQuantity) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");

            // Header Section
            fputcsv($handle, ['PENTAPURE LIVE STOCK AS ON DATE ' . $asOnDate]);
            fputcsv($handle, [
                $date 
                    ? 'Historical Stock Valuation Report as on ' . \Carbon\Carbon::parse($date)->format('d M Y')
                    : 'Real-Time Live Stock Inventory Status'
            ]);
            fputcsv($handle, ['PentaPure FOOD & SPICES PVT. LTD.']);
            
            $stageLabels = array_map(function($st) {
                $st = strtoupper(trim($st));
                return $st === 'FINISHED' ? 'FG' : ($st === 'PACKAGING' ? 'PKG' : $st);
            }, $stages);
            $stageLabelsStr = implode(', ', $stageLabels);
            $reportType = $isStockManager ? 'Live Stock Report' : ($date ? 'Stock Valuation (Historical)' : 'Stock Valuation (Live)');
            $valuationRef = $isStockManager ? 'N/A' : 'Internal Product Reference Rates';

            fputcsv($handle, ['Generated On:', now()->format('d M Y, h:i A'), '', 'Included Stages:', $stageLabelsStr]);
            fputcsv($handle, ['Report Type:', $reportType, '', 'Valuation Ref:', $valuationRef]);

            // Summary Stats
            $totalItemsCount = count($items);
            if (!$isStockManager) {
                fputcsv($handle, [
                    'Total Items:', $totalItemsCount,
                    'Total Stock Qty:', round($totalQuantity, 3),
                    'Total Valuation (Ref):', 'Rs. ' . number_format($totalValuation, 2),
                    'Report Mode:', empty($date) ? 'LIVE' : 'HISTORICAL'
                ]);
            } else {
                fputcsv($handle, [
                    'Total Items:', $totalItemsCount,
                    'Total Stock Qty:', round($totalQuantity, 3),
                    'Active Stages:', count($stages) . ' Stages',
                    'Report Mode:', empty($date) ? 'LIVE' : 'HISTORICAL'
                ]);
            }

            fputcsv($handle, []);

            // Data Table Headers
            if (!$isStockManager) {
                fputcsv($handle, [
                    '#',
                    'Product Name',
                    'Grade',
                    'Stage',
                    'Location Breakdown',
                    'Available Qty',
                    'Unit',
                    'Rate (Ref Rs.)',
                    'Valuation (Rs.)'
                ]);
            } else {
                fputcsv($handle, [
                    '#',
                    'Product Name',
                    'Grade',
                    'Stage',
                    'Location Breakdown',
                    'Available Qty',
                    'Unit'
                ]);
            }

            // Data Rows
            $srNo = 1;
            foreach ($items as $s) {
                $qty = (float) $s['quantity'];
                $rate = (float) ($s['rate'] ?? 0.00);
                $amount = round($qty * $rate, 2);

                $stageRaw = strtoupper($s['stage'] ?? '');
                $stageLabel = $stageRaw === 'FINISHED' ? 'FG' : ($stageRaw === 'PACKAGING' ? 'PKG' : $stageRaw);
                $rawGrade = strtoupper(trim((string)($s['grade'] ?? '')));
                $hasGrade = !empty($rawGrade) && !in_array($rawGrade, ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', '-'], true);
                $gradeText = $hasGrade ? $rawGrade : '-';

                if (!$isStockManager) {
                    fputcsv($handle, [
                        $srNo++,
                        $s['name'],
                        $gradeText,
                        $stageLabel,
                        $s['location'],
                        round($qty, 3),
                        $s['unit'],
                        round($rate, 2),
                        round($amount, 2)
                    ]);
                } else {
                    fputcsv($handle, [
                        $srNo++,
                        $s['name'],
                        $gradeText,
                        $stageLabel,
                        $s['location'],
                        round($qty, 3),
                        $s['unit']
                    ]);
                }
            }

            // Total Row
            fputcsv($handle, []);
            if (!$isStockManager) {
                fputcsv($handle, [
                    'TOTAL',
                    'Total Items: ' . $totalItemsCount,
                    '',
                    '',
                    'TOTAL STOCK VALUATION (REF):',
                    round($totalQuantity, 3),
                    '',
                    '',
                    round($totalValuation, 2)
                ]);
            } else {
                fputcsv($handle, [
                    'TOTAL',
                    'Total Items: ' . $totalItemsCount,
                    '',
                    '',
                    'TOTAL QUANTITY:',
                    round($totalQuantity, 3),
                    ''
                ]);
            }

            fputcsv($handle, []);
            if (!$isStockManager) {
                fputcsv($handle, ['* Note: Rates and valuation amounts listed above are based on internal stock reference costs and are not linked to sales panels.']);
            }
            if ($date) {
                fputcsv($handle, ['* Stock quantities and estimated valuations reflect recorded transactions up to ' . \Carbon\Carbon::parse($date)->format('d M Y') . '.']);
            } else {
                fputcsv($handle, ['* Stock quantities reflect real-time live inventory recorded in the system.']);
            }
            fputcsv($handle, ['* PentaPure Live Stock Inventory System - Automated Export']);

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function liveStockApi()
    {
        $allStock = $this->getAggregatedLiveStock();

        $allLocations = Location::orderBy('name')->get(['id', 'name']);
        $primaryLocName = $allLocations->first(fn($l) => in_array(strtoupper(trim($l->name)), ['MAIN WAREHOUSE', 'DEFAULT', 'GENERAL', 'WAREHOUSE', 'MAIN']))?->name ?: $allLocations->first()?->name;

        $locationMappings = $this->getLocationAndUnassignedMappings($primaryLocName, $allStock);

        return response()->json([
            'success' => true,
            'data' => $allStock,
            'locationMappings' => $locationMappings
        ]);
    }

    public function setStockLimit(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'stage' => 'required|string',
            'grade' => 'nullable|string',
            'alert_limit' => 'required|numeric|min:0'
        ]);

        $rawStage = strtoupper(trim((string) $request->stage));
        $normStage = match($rawStage) {
            'FG', 'FINISHED' => 'FINISHED',
            'PKG', 'PM', 'PACKAGING' => 'PACKAGING',
            'SEMI' => 'SEMI',
            'RAW' => 'RAW',
            default => $rawStage ?: 'RAW',
        };
        $stageList = match($normStage) {
            'FINISHED' => ['FINISHED', 'FG'],
            'PACKAGING' => ['PACKAGING', 'PKG', 'PM'],
            default => [$normStage],
        };

        $rawGrade = strtoupper(trim((string) ($request->grade ?? '')));
        $isDefGrade = in_array($rawGrade, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true);
        $normGrade = $isDefGrade ? 'NONE' : $rawGrade;

        DB::transaction(function () use ($request, $normStage, $stageList, $normGrade, $isDefGrade) {
            $existingRows = \App\Models\StockLimit::where('product_id', $request->product_id)
                ->whereIn('stage', $stageList)
                ->where(function ($q) use ($isDefGrade, $normGrade) {
                    if ($isDefGrade) {
                        $q->whereNull('grade')
                          ->orWhere('grade', '')
                          ->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                    } else {
                        $q->where(DB::raw("UPPER(TRIM(grade))"), $normGrade);
                    }
                })
                ->get();

            $preservedRate = null;
            if ($this->hasStockLimitsRateColumn()) {
                foreach ($existingRows as $row) {
                    if ($row->rate !== null) {
                        $preservedRate = $row->rate;
                        break;
                    }
                }
            }

            $canonical = $existingRows->first(fn($r) => $r->stage === $normStage && $r->grade === $normGrade);
            if ($canonical) {
                $canonical->alert_limit = $request->alert_limit;
                if ($preservedRate !== null && $canonical->rate === null) {
                    $canonical->rate = $preservedRate;
                }
                $canonical->save();
            } else {
                $payload = ['alert_limit' => $request->alert_limit];
                if ($preservedRate !== null) {
                    $payload['rate'] = $preservedRate;
                }
                $canonical = \App\Models\StockLimit::updateOrCreate(
                    [
                        'product_id' => $request->product_id,
                        'stage' => $normStage,
                        'grade' => $normGrade,
                    ],
                    $payload
                );
            }

            $extraIds = $existingRows->pluck('id')->filter(fn($id) => (int) $id !== (int) $canonical->id)->values();
            if ($extraIds->isNotEmpty()) {
                \App\Models\StockLimit::whereIn('id', $extraIds)->delete();
            }
        });

        return response()->json(['success' => true, 'message' => 'Stock alert limit updated!']);
    }

    public function updateProductRate(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'stage' => 'nullable|string',
            'grade' => 'nullable|string',
            'rate' => 'required|numeric|min:0'
        ]);

        $rawStage = strtoupper(trim((string) ($request->input('stage') ?? '')));
        $stage = $rawStage !== '' ? match($rawStage) {
            'FG', 'FINISHED' => 'FINISHED',
            'PKG', 'PM', 'PACKAGING' => 'PACKAGING',
            'SEMI' => 'SEMI',
            'RAW' => 'RAW',
            default => $rawStage,
        } : null;

        $rawGrade = strtoupper(trim((string) ($request->input('grade') ?? '')));
        $grade = in_array($rawGrade, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true) ? 'NONE' : $rawGrade;

        $newRate = (float) $request->rate;

        if ($stage && $this->hasStockLimitsRateColumn()) {
            $product = \App\Models\Product::findOrFail($request->product_id);
            $limit = \App\Models\StockLimit::firstOrNew([
                'product_id' => $request->product_id,
                'stage' => $stage,
                'grade' => $grade,
            ]);
            $prevLimitRate = ($limit->exists && $limit->rate !== null && (float) $limit->rate > 0)
                ? (float) $limit->rate
                : null;
            if (!$limit->exists && $limit->alert_limit === null) {
                $limit->alert_limit = (float) ($product->threshold ?? 0);
            }
            $limit->rate = $newRate;
            $limit->save();

            \App\Models\StockRateHistory::recordChange(
                (int) $product->id,
                $stage,
                $grade,
                $newRate,
                $prevLimitRate,
                'rate_update'
            );
        } else {
            $product = \App\Models\Product::findOrFail($request->product_id);
            $prevBaseRate = (float) ($product->rate ?? 0);
            $product->rate = $newRate;
            $product->save();

            \App\Models\StockRateHistory::recordChange(
                (int) $product->id,
                null,
                null,
                $newRate,
                $prevBaseRate,
                'rate_update'
            );
        }

        return response()->json(['success' => true, 'message' => 'Rate updated successfully!']);
    }

    // ── PURCHASE ORDERS ────────────────────────────────────────────────────
    public function po()
    {
        $statusPriority = "CASE 
            WHEN status = 'PENDING' THEN 1
            WHEN status = 'READ' THEN 2
            WHEN status = 'ORDERED' THEN 3
            WHEN status IN ('RECEIVED', 'DONE', 'COMPLETED') THEN 4
            WHEN status = 'REJECTED' THEN 5
            ELSE 6
        END";

        $pos = PurchaseOrder::with(['user', 'product'])
            ->orderByRaw($statusPriority)
            ->orderByDesc('created_at')
            ->paginate(100);
            
        return view('admin.po', ['pageData' => ['purchaseOrders' => $pos]]);
    }

    public function approvePO(Request $request)
    {
        DB::transaction(function() use ($request) {
            $po = PurchaseOrder::findOrFail($request->po_id);
            $po->status = 'READ';
            $po->save();
        });

        return response()->json(['success' => true, 'message' => 'PO marked as read!']);
    }

    public function orderPO(Request $request)
    {
        DB::transaction(function() use ($request) {
            $po = PurchaseOrder::findOrFail($request->po_id);
            $po->status = 'ORDERED';
            $po->save();
        });

        return response()->json(['success' => true, 'message' => 'PO marked as ordered!']);
    }

    public function rejectPO(Request $request)
    {
        DB::transaction(function() use ($request) {
            $po = PurchaseOrder::findOrFail($request->po_id);
            $po->status = 'REJECTED';
            $po->save();
        });

        return response()->json(['success' => true, 'message' => 'PO request rejected!']);
    }

    public function receivePO(Request $request)
    {
        DB::transaction(function() use ($request) {
            $po = PurchaseOrder::findOrFail($request->po_id);
            $po->status = 'RECEIVED';
            if ($request->filled('date')) {
                $po->date = Carbon::parse($request->date);
            } else {
                $po->date = now();
            }
            if ($request->has('note')) {
                $po->note = $request->note;
            }
            $po->save();
        });

        return response()->json(['success' => true, 'message' => 'PO marked as received!']);
    }

    public function destroyPO($param1, $param2 = null)
    {
        $id = ($param2 !== null && is_numeric($param2)) ? (int) $param2 : (int) request()->route('id', $param1);
        PurchaseOrder::destroy($id);
        return response()->json(['success' => true, 'message' => 'Order deleted!']);
    }

    // ── ACTIVITY LOGS ──────────────────────────────────────────────────────
    public function cashierActivityLogs()
    {
        $logs = \App\Models\TransactionLog::with(['user', 'transaction'])
            ->orderByDesc('created_at')
            ->paginate(50);
            
        return view('admin.cashier_logs', ['pageData' => ['logs' => $logs]]);
    }

    public static function getLogsClearedAt(): ?string
    {
        $file = storage_path('app/admin_logs_cleared_at.txt');
        if (file_exists($file)) {
            $val = trim((string)@file_get_contents($file));
            if (!empty($val)) {
                return $val;
            }
        }
        return \Illuminate\Support\Facades\Cache::get('admin_logs_cleared_at');
    }

    public static function setLogsClearedAt(?string $val = null): string
    {
        $ts = $val ?: now()->toDateTimeString();
        $file = storage_path('app/admin_logs_cleared_at.txt');
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }
        @file_put_contents($file, $ts);
        \Illuminate\Support\Facades\Cache::forever('admin_logs_cleared_at', $ts);
        return $ts;
    }

    public function clearLogs(Request $request)
    {
        try {
            \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
            \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        } catch (\Throwable $e) {}

        $tables = [
            'production_log_inputs',
            'production_logs',
            'transaction_logs',
            'notifications',
            'dispatch_logs',
            'dispatch_log_items',
            'dispatch_item_locations',
        ];

        foreach ($tables as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)) {
                try {
                    \Illuminate\Support\Facades\DB::table($table)->truncate();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\DB::table($table)->delete();
                }
            }
        }

        try {
            \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
            \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        } catch (\Throwable $e) {}

        self::setLogsClearedAt();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'All system activity logs have been cleared successfully!'
            ]);
        }

        return redirect()->back()->with('success', 'All system activity logs have been cleared successfully!');
    }

    public function logs()
    {
        $clearedAt = self::getLogsClearedAt();

        // 1. Production Logs (Raw/Semi/Finished/Packaging)
        $prodQuery = ProductionLog::with(['user', 'outputProduct'])->orderByDesc('created_at');
        if ($clearedAt) $prodQuery->where('created_at', '>', $clearedAt);
        $prodLogs = $prodQuery->get()->map(function($l) {
            $prodName = $l->outputProduct ? $l->outputProduct->formatName($l->output_grade) : 'Product';
            $stage = $l->type ? strtoupper($l->type) : 'PRODUCTION';
            return [
                'category'    => 'Production',
                'date'        => $l->created_at->toISOString(),
                'description' => "Produced " . number_format($l->output_qty, 2) . "kg of {$prodName} [{$stage}]",
                'by'          => $l->user?->name ?? 'System',
                'user_id'     => $l->user?->username ?: $l->user?->id,
                'role'        => $l->user?->role ?? 'PRODUCTION',
            ];
        });

        // 2. Dispatch Logs
        $dispQuery = DispatchLog::with(['user', 'order.company'])->orderByDesc('created_at');
        if ($clearedAt) $dispQuery->where('created_at', '>', $clearedAt);
        $dispLogs = $dispQuery->get()->map(function($d) {
            $company = $d->order?->company?->name ?? 'Customer';
            $lr = $d->lr_number ? " (LR: {$d->lr_number})" : '';
            return [
                'category'    => 'Dispatch',
                'date'        => $d->created_at->toISOString(),
                'description' => "Dispatched Order #{$d->order_id} to {$company}{$lr}",
                'by'          => $d->user?->name ?? 'System',
                'user_id'     => $d->user?->username ?: $d->user?->id,
                'role'        => 'DISPATCH',
            ];
        });

        // 3. Sales Orders
        $salesQuery = Order::with(['creator', 'company'])->orderByDesc('created_at');
        if ($clearedAt) $salesQuery->where('created_at', '>', $clearedAt);
        $salesLogs = $salesQuery->get()->map(function($o) {
            $company = $o->company?->name ?? 'Customer';
            $amount = number_format($o->total ?? 0, 2);
            return [
                'category'    => 'Sales',
                'date'        => $o->created_at->toISOString(),
                'description' => "Created Order #{$o->id} for {$company} (Total: ₹{$amount})",
                'by'          => $o->creator?->name ?? 'System',
                'user_id'     => $o->creator?->username ?: $o->creator?->id,
                'role'        => 'SALES',
            ];
        });

        // 4. Purchase Orders
        $poQuery = PurchaseOrder::with(['user', 'product'])->orderByDesc('created_at');
        if ($clearedAt) $poQuery->where('created_at', '>', $clearedAt);
        $poLogs = $poQuery->get()->map(function($p) {
            $unit = $p->product?->unit ?? 'kg';
            $qty = number_format($p->quantity, 2);
            $prod = $p->product?->name ?? 'Item';
            return [
                'category'    => 'Purchase',
                'date'        => $p->created_at->toISOString(),
                'description' => "Purchase Order #{$p->id}: Requested {$qty} {$unit} of {$prod} (Status: {$p->status})",
                'by'          => $p->user?->name ?? 'System',
                'user_id'     => $p->user?->username ?: $p->user?->id,
                'role'        => $p->user?->role ?? 'STOCK_MANAGER',
            ];
        });

        // 5. Inventory / Stock (All inward, outward, adjustments across all stages)
        $stockQuery = Stock::with(['user', 'product', 'location'])->orderByDesc('created_at');
        if ($clearedAt) $stockQuery->where('created_at', '>', $clearedAt);
        $stockLogs = $stockQuery->get()->map(function($s) {
            $type = $s->transaction_type === 'IN' ? 'Inward' : 'Outward';
            $stage = $s->stage === 'FINISHED' ? 'FG' : ($s->stage === 'PACKAGING' ? 'PM' : $s->stage);
            $unit = $s->product?->unit ?? 'kg';
            $grade = ($s->grade && $s->grade !== 'NONE') ? " (Grade: {$s->grade})" : '';
            $loc = $s->location ? " at {$s->location->name}" : '';
            $notes = $s->notes ? " — Note: {$s->notes}" : '';
            return [
                'category'    => 'Inventory',
                'date'        => $s->created_at->toISOString(),
                'description' => "Stock {$type}: " . number_format($s->quantity, 2) . " {$unit} of " . ($s->product?->name ?? 'Product') . " [{$stage}]{$grade}{$loc}{$notes}",
                'by'          => $s->user?->name ?? 'System',
                'user_id'     => $s->user?->username ?: $s->user?->id,
                'role'        => $s->user?->role ?? 'STOCK_MANAGER',
            ];
        });

        // 6. Cashier Transactions
        $cashQuery = \App\Models\Transaction::with('user')->orderByDesc('created_at');
        if ($clearedAt) $cashQuery->where('created_at', '>', $clearedAt);
        $cashLogs = $cashQuery->get()->map(function($t) {
            $cat = $t->category ? " [{$t->category}]" : '';
            $note = $t->note ? " — Note: {$t->note}" : '';
            return [
                'category'    => 'Cashier',
                'date'        => $t->created_at->toISOString(),
                'description' => "Cash {$t->type}: ₹" . number_format($t->amount, 2) . "{$cat}{$note}",
                'by'          => $t->user?->name ?? 'System',
                'user_id'     => $t->user?->username ?: $t->user?->id,
                'role'        => 'CASHIER',
            ];
        });

        // 7. Cashier Action Logs (Edits, Deletions, Adjustments)
        $txLogQuery = \App\Models\TransactionLog::with('user')->orderByDesc('created_at');
        if ($clearedAt) $txLogQuery->where('created_at', '>', $clearedAt);
        $txLogs = $txLogQuery->get()->map(function($tl) {
            $txId = $tl->transaction_id ?? $tl->resolved_transaction_id;
            return [
                'category'    => 'Cashier',
                'date'        => $tl->created_at->toISOString(),
                'description' => "Cashier Action [{$tl->action}] on Transaction #{$txId}",
                'by'          => $tl->user?->name ?? 'System',
                'user_id'     => $tl->user?->username ?: $tl->user?->id,
                'role'        => 'CASHIER',
            ];
        });

        // 8. Attendance Submissions
        $attSubQuery = \App\Models\AttendanceSubmission::with(['createdBy', 'submittedBy'])->orderByDesc('created_at');
        if ($clearedAt) $attSubQuery->where('created_at', '>', $clearedAt);
        $attSubLogs = $attSubQuery->get()->map(function($a) {
            $date = $a->attendance_date ? \Carbon\Carbon::parse($a->attendance_date)->format('d M Y') : 'Daily';
            $byUser = $a->submittedBy ?? $a->createdBy;
            return [
                'category'    => 'Attendance',
                'date'        => ($a->submitted_at ?? $a->created_at)->toISOString(),
                'description' => "Daily attendance for {$date} marked as {$a->status}",
                'by'          => $byUser?->name ?? 'System',
                'user_id'     => $byUser?->username ?: $byUser?->id,
                'role'        => $byUser?->role ?? 'ATTENDANCE',
            ];
        });

        // 9. Worker Advances & Payroll Adjustments
        $workerAdvQuery = \App\Models\Attendance::with('worker')->where('advance', '>', 0)->orderByDesc('created_at');
        if ($clearedAt) $workerAdvQuery->where('created_at', '>', $clearedAt);
        $workerAdvLogs = $workerAdvQuery->get()->map(function($att) {
            $date = $att->date ? \Carbon\Carbon::parse($att->date)->format('d M Y') : '';
            $worker = $att->worker?->name ?? 'Worker';
            return [
                'category'    => 'Attendance',
                'date'        => $att->created_at->toISOString(),
                'description' => "Worker Advance: ₹" . number_format($att->advance, 2) . " given to {$worker} ({$date})",
                'by'          => 'Attendance Dept',
                'user_id'     => null,
                'role'        => 'ATTENDANCE',
            ];
        });

        $monthlyAdjQuery = \App\Models\WorkerMonthlyAdjustment::with('worker')->orderByDesc('created_at');
        if ($clearedAt) $monthlyAdjQuery->where('created_at', '>', $clearedAt);
        $monthlyAdjLogs = $monthlyAdjQuery->get()->map(function($adj) {
            $worker = $adj->worker?->name ?? 'Worker';
            $parts = [];
            if ($adj->advance > 0) $parts[] = "Advance ₹" . number_format($adj->advance, 2);
            if ($adj->petrol_food_amount > 0) $parts[] = "Allowance ₹" . number_format($adj->petrol_food_amount, 2);
            $detail = !empty($parts) ? " (" . implode(', ', $parts) . ")" : '';
            $status = $adj->is_paid ? ' [PAID]' : '';
            return [
                'category'    => 'Attendance',
                'date'        => $adj->created_at->toISOString(),
                'description' => "Monthly wage adjustment for {$worker} - Month: {$adj->month}{$detail}{$status}",
                'by'          => 'Attendance Dept',
                'user_id'     => null,
                'role'        => 'ATTENDANCE',
            ];
        });

        $allLogs = $prodLogs->concat($dispLogs)
            ->concat($salesLogs)
            ->concat($poLogs)
            ->concat($stockLogs)
            ->concat($cashLogs)
            ->concat($txLogs)
            ->concat($attSubLogs)
            ->concat($workerAdvLogs)
            ->concat($monthlyAdjLogs)
            ->sortByDesc('date')->values();
        
        $pageData = [
            'logs'  => $allLogs,
            'users' => User::whereNotNull('name')->orderBy('name')->get(['id', 'name', 'role', 'username']),
        ];
        return view('admin.logs', compact('pageData'));
    }

    public function grades()
    {
        $grades = \App\Models\Grade::withCount('products')
            ->orderByRaw("CASE WHEN UPPER(name) IN ('NONE', 'N/A') THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->paginate(50);
        return view('admin.grades', ['pageData' => ['grades' => $grades]]);
    }

    public function storeGrade(Request $request)
    {
        if ($request->toggle) {
            $grade = \App\Models\Grade::findOrFail($request->grade_id);
            $grade->is_active = !$grade->is_active;
            $grade->save();
            return response()->json(['success' => true]);
        }

        if ($request->grade_id) {
            $grade = \App\Models\Grade::findOrFail($request->grade_id);
            if (in_array(strtoupper(trim($grade->name)), ['NONE', 'N/A', 'NA', 'N / A'], true)) {
                return response()->json(['success' => false, 'message' => 'Fixed system grade (N/A) cannot be edited!'], 403);
            }
            $grade->update(['name' => $request->name]);
            return response()->json(['success' => true, 'message' => 'Grade updated!']);
        }

        $request->validate(['name' => 'required|string|unique:grades,name']);
        \App\Models\Grade::create(['name' => $request->name]);
        return response()->json(['success' => true, 'message' => 'Grade created!']);
    }

    public function destroyGrade($id)
    {
        $grade = \App\Models\Grade::withCount('products')->findOrFail($id);
        if (in_array(strtoupper(trim($grade->name)), ['NONE', 'N/A', 'NA', 'N / A'], true)) {
            return response()->json(['success' => false, 'message' => 'Fixed system grade (N/A) cannot be deleted!'], 403);
        }
        if ($grade->products_count > 0) {
            return response()->json([
                'success' => false,
                'message' => "Cannot delete grade: it is assigned to {$grade->products_count} product" . ($grade->products_count > 1 ? 's' : '') . "!"
            ], 422);
        }
        $grade->delete();
        return response()->json(['success' => true, 'message' => 'Grade deleted!']);
    }

    public function categories()
    {
        $categories = Category::orderByDesc('is_active')->orderBy('name')->paginate(15);

        foreach ($categories as $cat) {
            $cat->transactions_count = $cat->getUsageCount();
        }

        return view('admin.categories', ['pageData' => ['categories' => $categories]]);
    }

    public function storeCategory(Request $request)
    {

        if ($request->toggle) {
            $category = Category::findOrFail($request->category_id);
            $category->is_active = !$category->is_active;
            $category->save();
            return response()->json(['success' => true]);
        }

        if ($request->category_id) {
            $category = Category::findOrFail($request->category_id);
            $request->validate([
                'name' => 'required|string|max:255|unique:categories,name,' . $category->id,
            ]);
            $category->update(['name' => $request->name]);
            return response()->json(['success' => true, 'message' => 'Category updated!']);
        }

        $catName = trim((string)$request->name);
        $request->merge(['name' => $catName]);
        $request->validate([
            'name' => 'required|string|max:255|unique:categories,name',
        ]);
        $cat = Category::create([
            'name' => $catName,
            'is_active' => true,
        ]);
        return response()->json([
            'success' => true,
            'message' => 'Category created!',
            'category' => [
                'id' => $cat->id,
                'name' => $cat->name,
                'value' => strtolower(preg_replace('/[^a-z0-9]+/i', '_', trim($cat->name))),
                'label' => $cat->name,
            ],
        ]);
    }

    public function toggleCategoryStatus(Request $request)
    {
        $request->validate(['category_id' => 'required|exists:categories,id']);
        $category = Category::findOrFail($request->category_id);
        $category->is_active = !$category->is_active;
        $category->save();
        return response()->json(['success' => true, 'message' => 'Category status updated!']);
    }

    public function destroyCategory($id)
    {
        $category = Category::findOrFail($id);

        $usageCount = $category->getUsageCount();
        if ($usageCount > 0) {
            return response()->json([
                'success' => false,
                'message' => "Cannot delete category '{$category->name}': it is currently in use across {$usageCount} " . (\Illuminate\Support\Str::plural('transaction record', $usageCount)) . "! To delete this category, associated records must be cleared or reassigned first."
            ], 422);
        }

        $category->delete();
        return response()->json(['success' => true, 'message' => 'Category deleted!']);
    }

    public function adjustStock(Request $request)
    {
        try {
            $rawStage = strtoupper(trim((string)$request->input('stage', '')));
            if ($rawStage === 'ALL' && $request->filled('product_id')) {
                $prod = Product::find($request->product_id);
                $rawStage = $prod ? strtoupper(trim((string)$prod->type)) : 'RAW';
            }
            $stage = match($rawStage) {
                'FG', 'FINISHED' => 'FINISHED',
                'PKG', 'PM', 'PACKAGING' => 'PACKAGING',
                'SEMI' => 'SEMI',
                'RAW' => 'RAW',
                default => $rawStage ?: 'FINISHED',
            };
            $request->merge(['stage' => $stage]);

            $rawGrade = strtoupper(trim((string)$request->input('grade', '')));
            $normGrade = in_array($rawGrade, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true) ? 'NONE' : $rawGrade;
            $request->merge(['grade' => $normGrade]);

            $request->validate([
                'product_id'      => 'required|exists:products,id',
                'stage'           => 'required|in:RAW,SEMI,FINISHED,FG,PACKAGING,PKG,PM',
                'grade'           => 'required',
                'date'            => 'nullable|date',
                'quantity'        => 'nullable|numeric|min:0',
                'adjust_type'     => 'nullable|in:set,add,subtract',
                'reason'          => 'nullable|string|max:255',
                'location'        => 'nullable|string',
                'min_qty'         => 'nullable|numeric|min:0',
                'location_splits' => 'nullable|array',
                'location_splits.*.location' => 'required_with:location_splits|string',
                'location_splits.*.quantity' => 'required_with:location_splits|numeric|min:0',
            ]);

            if ($request->has('min_qty') && $request->min_qty !== null) {
                \App\Models\StockLimit::updateOrCreate(
                    ['product_id' => $request->product_id, 'stage' => $request->stage, 'grade' => $request->grade],
                    ['alert_limit' => $request->min_qty]
                );
            }

            $type      = $request->input('adjust_type', 'add');
            $reason    = trim($request->input('reason', ''));
            $userId    = session('auth_user')['id'] ?? auth()->id() ?? User::first()?->id ?? 1;
            $stockDate = $request->filled('date') ? Carbon::parse($request->date)->setTime(now()->hour, now()->minute, now()->second) : now();

            // Handle multiple location splits if provided
            $splits = $request->input('location_splits');
            if (!empty($splits) && is_array($splits)) {
                $summaries = [];
                DB::transaction(function() use ($request, $type, $reason, $userId, $splits, &$summaries, $stockDate, $normGrade) {
                    $targetStage = $request->stage;
                    $stageList = match($targetStage) {
                        'FINISHED', 'FG' => ['FINISHED', 'FG'],
                        'PACKAGING', 'PKG', 'PM' => ['PACKAGING', 'PKG', 'PM'],
                        default => [$targetStage]
                    };

                    $unassignedStock = (float) (DB::table('stocks')
                        ->where('product_id', $request->product_id)
                        ->whereIn('stage', $stageList)
                        ->where(function($q) use ($normGrade) {
                            if ($normGrade === 'NONE') {
                                $q->where('grade', 'NONE')->orWhereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                            } else {
                                $q->where('grade', $normGrade);
                            }
                        })
                        ->whereNull('location_id')
                        ->selectRaw("SUM(CASE WHEN transaction_type='IN' THEN quantity ELSE -quantity END) as net")
                        ->value('net') ?? 0);

                    if ($type === 'set' && $unassignedStock != 0) {
                        $stock = new Stock([
                            'product_id'       => $request->product_id,
                            'user_id'          => $userId,
                            'stage'            => $request->stage,
                            'grade'            => $request->grade,
                            'location_id'      => null,
                            'quantity'         => abs($unassignedStock),
                            'transaction_type' => $unassignedStock > 0 ? 'OUT' : 'IN',
                            'date'             => $stockDate,
                            'notes'            => "Reconciled unassigned stock into locations" . ($reason ? " — {$reason}" : ''),
                        ]);
                        $stock->created_at = $stockDate;
                        $stock->updated_at = $stockDate;
                        $stock->save();
                    }

                    foreach ($splits as $split) {
                        $locName = trim($split['location']);
                        $splitQty = (float) $split['quantity'];
                        if ($splitQty <= 0 && $type !== 'set') continue;

                        $locId = Location::firstOrCreate(['name' => $locName])->id;
                        $note = "Manual adjustment at location '{$locName}'" . ($reason ? " — {$reason}" : '');

                        $locAvail = (float) (DB::table('stocks')
                            ->where('product_id', $request->product_id)
                            ->whereIn('stage', $stageList)
                            ->where(function($q) use ($normGrade) {
                                if ($normGrade === 'NONE') {
                                    $q->where('grade', 'NONE')->orWhereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                                } else {
                                    $q->where('grade', $normGrade);
                                }
                            })
                            ->where('location_id', $locId)
                            ->selectRaw("SUM(CASE WHEN transaction_type='IN' THEN quantity ELSE -quantity END) as net")
                            ->value('net') ?? 0);

                        $createStockTxn = function($txnQty, $txnType, $summary) use ($request, $userId, $locId, $stockDate, $note) {
                            $stock = new Stock([
                                'product_id'       => $request->product_id,
                                'user_id'          => $userId,
                                'stage'            => $request->stage,
                                'grade'            => $request->grade,
                                'location_id'      => $locId,
                                'quantity'         => $txnQty,
                                'transaction_type' => $txnType,
                                'date'             => $stockDate,
                                'notes'            => "{$note} [{$summary}]",
                            ]);
                            $stock->created_at = $stockDate;
                            $stock->updated_at = $stockDate;
                            $stock->save();
                        };

                        if ($type === 'set') {
                            $diff = $splitQty - $locAvail;
                            if ($diff != 0) {
                                $txnQty  = abs($diff);
                                $txnType = $diff > 0 ? 'IN' : 'OUT';
                                $summary = "Set '{$locName}' to {$splitQty} kg (was {$locAvail} kg)";
                                $createStockTxn($txnQty, $txnType, $summary);
                                $summaries[] = $summary;
                            }
                        } elseif ($type === 'add') {
                            if ($splitQty > 0) {
                                $summary = "Added {$splitQty} kg to '{$locName}'";
                                $createStockTxn($splitQty, 'IN', $summary);
                                $summaries[] = $summary;
                            }
                        } else { // subtract
                            if ($splitQty > 0) {
                                if ($splitQty > $locAvail) {
                                    $diff = $splitQty - $locAvail;
                                    if ($unassignedStock >= $diff) {
                                        if ($locAvail > 0) {
                                            $createStockTxn($locAvail, 'OUT', "Subtracted {$locAvail} kg from '{$locName}'");
                                            $splitQty -= $locAvail;
                                        }
                                        $stock = new Stock([
                                            'product_id'       => $request->product_id,
                                            'user_id'          => $userId,
                                            'stage'            => $request->stage,
                                            'grade'            => $request->grade,
                                            'location_id'      => null,
                                            'quantity'         => $splitQty,
                                            'transaction_type' => 'OUT',
                                            'date'             => $stockDate,
                                            'notes'            => "Subtracted {$splitQty} kg (unassigned stock for '{$locName}')" . ($reason ? " — {$reason}" : ''),
                                        ]);
                                        $stock->created_at = $stockDate;
                                        $stock->updated_at = $stockDate;
                                        $stock->save();
                                        $unassignedStock -= $splitQty;
                                        $summaries[] = "Subtracted {$split['quantity']} kg from '{$locName}'";
                                        continue;
                                    } else {
                                        $totalAvail = $locAvail + $unassignedStock;
                                        throw new \Exception("Cannot subtract {$splitQty} kg from location '{$locName}' — total available is {$totalAvail} kg.");
                                    }
                                }
                                $summary = "Subtracted {$splitQty} kg from '{$locName}'";
                                $createStockTxn($splitQty, 'OUT', $summary);
                                $summaries[] = $summary;
                            }
                        }
                    }
                });

                if (empty($summaries)) {
                    return response()->json(['success' => true, 'message' => 'No stock changes were needed.']);
                }

                return response()->json(['success' => true, 'message' => 'Stock updated! ' . implode(' | ', $summaries)]);
            }

            // Single location fallback
            $qty          = (float) $request->quantity;
            $fallbackLoc  = Location::orderBy('name')->value('name') ?: 'Default';
            $locationName = $request->filled('location') ? trim($request->location) : $fallbackLoc;
            $locationId   = Location::firstOrCreate(['name' => $locationName])->id;
            $note = "Manual adjustment at location '{$locationName}'" . ($reason ? " — {$reason}" : '');

            $targetStage = $request->stage;
            $stageList = match($targetStage) {
                'FINISHED', 'FG' => ['FINISHED', 'FG'],
                'PACKAGING', 'PKG', 'PM' => ['PACKAGING', 'PKG', 'PM'],
                default => [$targetStage]
            };

            $locAvailable = (float) (DB::table('stocks')
                ->where('product_id', $request->product_id)
                ->whereIn('stage', $stageList)
                ->where(function($q) use ($normGrade) {
                    if ($normGrade === 'NONE') {
                        $q->where('grade', 'NONE')->orWhereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                    } else {
                        $q->where('grade', $normGrade);
                    }
                })
                ->where('location_id', $locationId)
                ->selectRaw("SUM(CASE WHEN transaction_type='IN' THEN quantity ELSE -quantity END) as net")
                ->value('net') ?? 0);

            if ($type === 'set') {
                $diff = $qty - $locAvailable;
                if ($diff == 0) {
                    return response()->json(['success' => true, 'message' => "Stock at location '{$locationName}' is already {$qty} kg — no change made."]);
                }
                $txnQty  = abs($diff);
                $txnType = $diff > 0 ? 'IN' : 'OUT';
                $summary = "Set location '{$locationName}' to {$qty} kg (was {$locAvailable} kg)";
            } elseif ($type === 'add') {
                if ($qty == 0) {
                    return response()->json(['success' => true, 'message' => 'Nothing to add — quantity is 0.']);
                }
                $txnQty  = $qty;
                $txnType = 'IN';
                $summary = "Added {$qty} kg to '{$locationName}' (location stock was {$locAvailable} kg)";
            } else { // subtract
                if ($qty == 0) {
                    return response()->json(['success' => true, 'message' => 'Nothing to subtract — quantity is 0.']);
                }
                if ($qty > $locAvailable) {
                    return response()->json(['success' => false, 'message' => "Cannot subtract {$qty} kg from location '{$locationName}' — only {$locAvailable} kg available in this location."]);
                }
                $txnQty  = $qty;
                $txnType = 'OUT';
                $summary = "Subtracted {$qty} kg from '{$locationName}' (location stock was {$locAvailable} kg)";
            }

            DB::transaction(function () use ($request, $locationId, $txnQty, $txnType, $note, $summary, $userId, $stockDate) {
                $stock = new Stock([
                    'product_id'       => $request->product_id,
                    'user_id'          => $userId,
                    'stage'            => $request->stage,
                    'grade'            => $request->grade,
                    'location_id'      => $locationId,
                    'quantity'         => $txnQty,
                    'transaction_type' => $txnType,
                    'date'             => $stockDate,
                    'notes'            => "{$note} [{$summary}]",
                ]);
                $stock->created_at = $stockDate;
                $stock->updated_at = $stockDate;
                $stock->save();
            });

            return response()->json(['success' => true, 'message' => "Stock updated! {$summary}."]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => $ve->validator->errors()->first()
            ], 422);
        } catch (\Throwable $e) {
            \Log::error('Stock adjust error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function deleteStock(Request $request)
    {
        try {
            $request->validate([
                'product_id' => 'required|exists:products,id',
                'stage'      => 'required',
                'grade'      => 'nullable',
            ]);

            $product = Product::findOrFail($request->product_id);

            $rawStage = strtoupper(trim((string)$request->stage));
            $normStage = match($rawStage) {
                'FG', 'FINISHED' => 'FINISHED',
                'PKG', 'PM', 'PACKAGING' => 'PACKAGING',
                'SEMI' => 'SEMI',
                'RAW' => 'RAW',
                default => $rawStage ?: 'FINISHED',
            };
            $stageList = match($normStage) {
                'FINISHED' => ['FINISHED', 'FG'],
                'PACKAGING' => ['PACKAGING', 'PKG', 'PM'],
                default => [$normStage]
            };

            $rawGrade = strtoupper(trim((string)($request->grade ?? 'NONE')));
            $isDefGrade = in_array($rawGrade, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true);

            // Check current net quantity across all locations
            $currentQty = (float) (DB::table('stocks')
                ->where('product_id', $request->product_id)
                ->whereIn('stage', $stageList)
                ->where(function($q) use ($isDefGrade, $rawGrade) {
                    if ($isDefGrade) {
                        $q->whereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                    } else {
                        $q->where(DB::raw("UPPER(TRIM(grade))"), $rawGrade);
                    }
                })
                ->selectRaw("SUM(CASE WHEN transaction_type='IN' THEN quantity ELSE -quantity END) as net")
                ->value('net') ?? 0);

            if (abs($currentQty) > 0.001) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot delete stock entry: current quantity is " . number_format($currentQty, 2) . " {$product->unit}. Stock quantity must be 0 to delete."
                ], 422);
            }

            DB::transaction(function() use ($request, $stageList, $isDefGrade, $rawGrade) {
                // Delete all stock logs for this specific product, stage, and grade
                DB::table('stocks')
                    ->where('product_id', $request->product_id)
                    ->whereIn('stage', $stageList)
                    ->where(function($q) use ($isDefGrade, $rawGrade) {
                        if ($isDefGrade) {
                            $q->whereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                        } else {
                            $q->where(DB::raw("UPPER(TRIM(grade))"), $rawGrade);
                        }
                    })
                    ->delete();

                // Also clean up any custom stock_limits entry for this product, stage, grade
                DB::table('stock_limits')
                    ->where('product_id', $request->product_id)
                    ->whereIn('stage', $stageList)
                    ->where(function($q) use ($isDefGrade, $rawGrade) {
                        if ($isDefGrade) {
                            $q->whereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                        } else {
                            $q->where(DB::raw("UPPER(TRIM(grade))"), $rawGrade);
                        }
                    })
                    ->delete();
            });

            return response()->json(['success' => true, 'message' => 'Stock entry deleted successfully.']);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => $ve->validator->errors()->first()
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function bulkAddStock(Request $request)
    {
        try {
            if ($request->has('items') && is_array($request->items)) {
                $items = $request->items;
                foreach ($items as &$item) {
                    if (isset($item['stage'])) {
                        $rawStage = strtoupper(trim((string)$item['stage']));
                        if ($rawStage === 'ALL' && !empty($item['product_id'])) {
                            $prod = Product::find($item['product_id']);
                            $rawStage = $prod ? strtoupper(trim((string)$prod->type)) : 'RAW';
                        }
                        $item['stage'] = match($rawStage) {
                            'FG', 'FINISHED' => 'FINISHED',
                            'PKG', 'PM', 'PACKAGING' => 'PACKAGING',
                            'SEMI' => 'SEMI',
                            'RAW' => 'RAW',
                            default => $rawStage ?: 'FINISHED',
                        };
                    }
                    if (isset($item['grade'])) {
                        $rawGrade = strtoupper(trim((string)$item['grade']));
                        $item['grade'] = in_array($rawGrade, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL'], true) ? 'NONE' : $rawGrade;
                    }
                    if ((empty($item['locations']) || !is_array($item['locations'])) && !empty($item['quantity'])) {
                        $fallbackLocName = Location::orderBy('name')->value('name') ?: 'Default';
                        $item['locations'] = [['name' => $fallbackLocName, 'qty' => (float) $item['quantity']]];
                    }
                }
                unset($item);
                $request->merge(['items' => $items]);
            }

            $request->validate([
                'date'               => 'nullable|date',
                'items'              => 'required|array',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.stage'      => 'required|in:RAW,SEMI,FINISHED,FG,PACKAGING,PKG,PM',
                'items.*.grade'      => 'required',
                'items.*.date'       => 'nullable|date',
                'items.*.alert_limit'=> 'nullable|numeric|min:0',
                'items.*.rate'       => 'nullable|numeric|min:0',
                'items.*.locations'  => 'required|array',
                'items.*.locations.*.name' => 'required|string',
                'items.*.locations.*.qty'  => 'required|numeric|min:0.01',
                'items.*.note'       => 'nullable|string|max:255',
            ]);

            // Prevent duplicate products within items & products already existing in stock
            $seenKeys = [];
            foreach ($request->items as $item) {
                $pId = $item['product_id'];
                $stg = $item['stage'];
                $grd = $item['grade'];
                $key = "{$pId}_{$stg}_{$grd}";
                if (isset($seenKeys[$key])) {
                    $prod = Product::find($pId);
                    $name = $prod?->name ?? "Product #{$pId}";
                    return response()->json([
                        'success' => false,
                        'message' => "Duplicate product '{$name}' in entry. Each product can only be added once per batch."
                    ], 422);
                }
                $seenKeys[$key] = true;
            }

            DB::transaction(function () use ($request) {
                foreach ($request->items as $item) {
                    $productId = $item['product_id'];
                    $stage = $item['stage'];
                    $grade = $item['grade'];
                    $noteText = 'Bulk stock entry' . (!empty($item['note']) ? " — {$item['note']}" : '');
                    $userId = session('auth_user')['id'] ?? auth()->id() ?? User::first()?->id ?? 1;

                    $entryDate = !empty($item['date']) ? $item['date'] : ($request->input('date') ?: now()->toDateString());
                    $stockDate = Carbon::parse($entryDate)->setTime(now()->hour, now()->minute, now()->second);

                    $limitData = [];
                    if (isset($item['alert_limit'])) {
                        $limitData['alert_limit'] = $item['alert_limit'];
                    }
                    if (isset($item['rate']) && $item['rate'] > 0 && $this->hasStockLimitsRateColumn()) {
                        $limitData['rate'] = $item['rate'];
                    }
                    if (!empty($limitData)) {
                        $existingLimit = \App\Models\StockLimit::where([
                            'product_id' => $productId,
                            'stage' => $stage,
                            'grade' => $grade,
                        ])->first();
                        $prevLimitRate = ($existingLimit && $existingLimit->rate !== null && (float) $existingLimit->rate > 0)
                            ? (float) $existingLimit->rate
                            : null;

                        \App\Models\StockLimit::updateOrCreate(
                            ['product_id' => $productId, 'stage' => $stage, 'grade' => $grade],
                            $limitData
                        );

                        if (isset($limitData['rate'])) {
                            \App\Models\StockRateHistory::recordChange(
                                (int) $productId,
                                $stage,
                                $grade,
                                (float) $limitData['rate'],
                                $prevLimitRate,
                                'bulk_add'
                            );
                        }
                    }

                    if (isset($item['rate']) && $item['rate'] > 0) {
                        $product = Product::find($productId);
                        if ($product && empty($product->rate)) {
                            $oldBase = (float) ($product->rate ?? 0);
                            $product->update(['rate' => $item['rate']]);
                            \App\Models\StockRateHistory::recordChange(
                                (int) $product->id,
                                null,
                                null,
                                (float) $item['rate'],
                                $oldBase,
                                'bulk_add'
                            );
                        }
                    }

                    foreach ($item['locations'] as $loc) {
                        $locationId = Location::firstOrCreate(['name' => $loc['name']])->id;
                        $qty = (float) $loc['qty'];

                        $stock = new Stock([
                            'product_id'       => $productId,
                            'user_id'          => $userId,
                            'stage'            => $stage,
                            'grade'            => $grade,
                            'location_id'      => $locationId,
                            'quantity'         => $qty,
                            'transaction_type' => 'IN',
                            'date'             => $stockDate,
                            'notes'            => "{$noteText} [Added {$qty} kg]",
                        ]);
                        $stock->created_at = $stockDate;
                        $stock->updated_at = $stockDate;
                        $stock->save();
                    }
                }
            });

            return response()->json(['success' => true, 'message' => 'Stock entries added successfully!']);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => $ve->validator->errors()->first()
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }
    // ── DISPATCH ACTIVITY ───────────────────────────────────────────────────
    public function dispatchActivity(Request $request)
    {
        $dueCol = Schema::hasColumn('orders', 'due_date') ? 'orders.due_date' : 'orders.date';
        $hasDueCheck = Schema::hasColumn('orders', 'due_date')
            ? "orders.due_date IS NOT NULL AND orders.due_date != ''"
            : "0 = 1";

        $statusPriority = "CASE 
            WHEN orders.status = 'CANCELLED' THEN 6
            WHEN orders.dispatch_status IN ('DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'CLOSED') THEN 5
            WHEN {$hasDueCheck} THEN (
                CASE 
                    WHEN TRIM(COALESCE(orders.dispatch_status, '')) IN ('', 'PENDING', 'OPEN', 'UNASSIGNED') THEN 1
                    ELSE 2
                END
            )
            WHEN TRIM(COALESCE(orders.dispatch_status, '')) IN ('', 'PENDING', 'OPEN', 'UNASSIGNED') THEN 3
            ELSE 4
        END";

        $pendingDueSort = "CASE 
            WHEN orders.dispatch_status IN ('DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'CLOSED') THEN '9999-12-31'
            WHEN {$hasDueCheck} THEN {$dueCol}
            ELSE '9999-12-30'
        END";

        $latestDispatchDateSub = "(SELECT MAX(created_at) FROM dispatch_logs WHERE dispatch_logs.order_id = orders.id)";

        $completedDateSort = "CASE 
            WHEN orders.dispatch_status IN ('DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'CLOSED') THEN COALESCE({$latestDispatchDateSub}, orders.date, orders.created_at)
            ELSE '1970-01-01'
        END";

        $query = Order::with(['company', 'items.product', 'dispatchLog.user', 'dispatchLogs.user', 'dispatchLogs.transporter', 'transporter', 'creator'])
            ->select('orders.*')
            ->addSelect(['dispatch_logs_count' => DispatchLog::selectRaw('COUNT(*)')
                ->whereColumn('order_id', 'orders.id')
            ])
            ->orderByRaw("{$statusPriority} ASC")
            ->orderByRaw("{$pendingDueSort} ASC")
            ->orderByRaw("{$completedDateSort} DESC")
            ->orderByDesc('orders.id');

        \App\Models\DispatchLog::ensureLrTypeColumnExists();

        // Smart Multi-Token Search Filter (Order ID, DSP ID, Company, Salesperson, Transporter, LR No, Vehicle, Driver, Notes, Product, Grade)
        if ($request->filled('q')) {
            $normalizedQ = preg_replace('/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/i', '$1#$2', trim((string) $request->q));
            $tokens = array_values(array_filter(preg_split('/\s+/', (string) $normalizedQ)));
            foreach ($tokens as $tok) {
                $cleanTok = ltrim($tok, '#');
                $digits = preg_match('/^(?:dsp|ord|order)?[-#]*(\d+)$/i', $tok, $m) ? $m[1] : null;
                $isDspSpecific = preg_match('/^dsp[-#]*(\d+)$/i', $tok) === 1;
                $like = '%' . $cleanTok . '%';
                $query->where(function($q) use ($like, $digits, $isDspSpecific) {
                    if (!$isDspSpecific) {
                        $q->where('orders.id', 'LIKE', $like);
                        if ($digits !== null) {
                            $q->orWhere('orders.id', (int) $digits);
                        }
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                    $q->orWhere('orders.notes', 'LIKE', $like)
                      ->orWhereHas('company', function($compQ) use ($like) {
                          $compQ->where('name', 'LIKE', $like);
                      })
                      ->orWhereHas('creator', function($userQ) use ($like) {
                          $userQ->where('name', 'LIKE', $like);
                      })
                      ->orWhereHas('transporter', function($transQ) use ($like) {
                          $transQ->where('name', 'LIKE', $like);
                      })
                      ->orWhereHas('items', function($itemQ) use ($like) {
                          $itemQ->where('grade', 'LIKE', $like)
                                ->orWhereHas('product', function($prodQ) use ($like) {
                                    $prodQ->where('name', 'LIKE', $like);
                                });
                      })
                      ->orWhereHas('dispatchLogs', function($dlQ) use ($like, $digits) {
                          $dlQ->where('lr_no', 'LIKE', $like)
                              ->orWhere('lr_type', 'LIKE', $like)
                              ->orWhere('driver_no', 'LIKE', $like)
                              ->orWhere('vehicle_no', 'LIKE', $like)
                              ->orWhere('notes', 'LIKE', $like)
                              ->orWhereHas('transporter', function($tq) use ($like) {
                                  $tq->where('name', 'LIKE', $like);
                              });
                          if ($digits !== null) {
                              $dlQ->orWhere('dispatch_logs.id', (int) $digits);
                          }
                      });
                });
            }
        }

        $companies = Company::orderBy('name')->get()->map(fn($c) => [
            'id'   => $c->id,
            'name' => strtoupper($c->name ?? '')
        ]);

        $dateRange = $request->range ?? ($request->filled('date_from') || $request->filled('date_to') || $request->filled('start') || $request->filled('end') ? 'custom' : 'all');
        $dateFrom = $request->start ?? $request->date_from;
        $dateTo = $request->end ?? $request->date_to;
        $companyId = $request->company_id;

        if ($companyId) {
            $query->where('orders.company_id', $companyId);
        }

        if ($dateRange && $dateRange !== 'all') {
            if ($dateRange === 'today') {
                $query->whereDate(DB::raw('COALESCE(orders.date, orders.created_at)'), Carbon::today());
            } elseif ($dateRange === 'yesterday') {
                $query->whereDate(DB::raw('COALESCE(orders.date, orders.created_at)'), Carbon::yesterday());
            } elseif ($dateRange === 'this_week') {
                $query->whereBetween(DB::raw('COALESCE(orders.date, orders.created_at)'), [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
            } elseif ($dateRange === 'last_week') {
                $query->whereBetween(DB::raw('COALESCE(orders.date, orders.created_at)'), [Carbon::now()->subWeek()->startOfWeek(), Carbon::now()->subWeek()->endOfWeek()]);
            } elseif ($dateRange === 'this_month') {
                $query->whereBetween(DB::raw('COALESCE(orders.date, orders.created_at)'), [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()]);
            } elseif ($dateRange === 'last_month') {
                $query->whereBetween(DB::raw('COALESCE(orders.date, orders.created_at)'), [Carbon::now()->subMonth()->startOfMonth(), Carbon::now()->subMonth()->endOfMonth()]);
            } elseif ($dateRange === 'custom') {
                if ($dateFrom) {
                    $query->whereDate(DB::raw('COALESCE(orders.date, orders.created_at)'), '>=', $dateFrom);
                }
                if ($dateTo) {
                    $query->whereDate(DB::raw('COALESCE(orders.date, orders.created_at)'), '<=', $dateTo);
                }
            }
        }

        // Compute status counts before applying specific status filter
        $countQuery = clone $query;
        $statusCounts = [
            'ALL' => (clone $countQuery)->count(),
            'PENDING' => (clone $countQuery)->where(function($q) {
                $q->whereIn('dispatch_status', ['PENDING', 'OPEN', 'UNASSIGNED'])
                  ->orWhereNull('dispatch_status');
            })->where(function($q) {
                $q->where('status', '!=', 'CANCELLED')->orWhereNull('status');
            })->count(),
            'PARTIAL' => (clone $countQuery)->where(function($q) {
                $q->whereIn('dispatch_status', ['PARTIAL', 'PARTIAL_PENDING', 'PARTIAL PENDING', 'PARTIAL_DISPATCH', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED'])
                  ->orWhere(function($sub) {
                      $sub->whereIn('dispatch_status', ['DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED'])
                          ->whereRaw('(SELECT COUNT(*) FROM dispatch_logs WHERE dispatch_logs.order_id = orders.id) > 1');
                  });
            })->where(function($q) {
                $q->where('status', '!=', 'CANCELLED')->orWhereNull('status');
            })->count(),
            'FULLY_DISPATCH' => (clone $countQuery)->whereIn('dispatch_status', ['DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED'])
                ->where(function($q) {
                    $q->where('status', '!=', 'CANCELLED')->orWhereNull('status');
                })->count(),
            'CANCELLED' => (clone $countQuery)->where('status', 'CANCELLED')->count(),
        ];

        $status = strtoupper(trim((string)$request->status));
        if ($status && $status !== 'ALL') {
            if ($status === 'CANCELLED') {
                $query->where('orders.status', 'CANCELLED');
            } elseif ($status === 'PENDING') {
                $query->where(function($q) {
                    $q->whereIn('dispatch_status', ['PENDING', 'OPEN', 'UNASSIGNED'])
                      ->orWhereNull('dispatch_status');
                })->where(function($q) {
                    $q->where('orders.status', '!=', 'CANCELLED')->orWhereNull('orders.status');
                });
            } elseif ($status === 'PARTIAL') {
                $query->where(function($q) {
                    $q->whereIn('dispatch_status', ['PARTIAL', 'PARTIAL_PENDING', 'PARTIAL PENDING', 'PARTIAL_DISPATCH', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED'])
                      ->orWhere(function($sub) {
                          $sub->whereIn('dispatch_status', ['DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED'])
                              ->whereRaw('(SELECT COUNT(*) FROM dispatch_logs WHERE dispatch_logs.order_id = orders.id) > 1');
                      });
                })->where(function($q) {
                    $q->where('orders.status', '!=', 'CANCELLED')->orWhereNull('orders.status');
                });
            } elseif ($status === 'PARTIAL_PENDING') {
                $query->whereIn('dispatch_status', ['PARTIAL', 'PARTIAL_PENDING', 'PARTIAL PENDING'])
                      ->where(function($q) {
                          $q->where('orders.status', '!=', 'CANCELLED')->orWhereNull('orders.status');
                      });
            } elseif ($status === 'PARTIAL_DISPATCH') {
                $query->whereIn('dispatch_status', ['DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED'])
                      ->whereRaw('(SELECT COUNT(*) FROM dispatch_logs WHERE dispatch_logs.order_id = orders.id) > 1')
                      ->where(function($q) {
                          $q->where('orders.status', '!=', 'CANCELLED')->orWhereNull('orders.status');
                      })
                      ->reorder()
                      ->orderByRaw("COALESCE({$latestDispatchDateSub}, orders.date, orders.created_at) DESC")
                      ->orderByDesc('orders.id');
            } elseif ($status === 'FULLY_DISPATCH' || $status === 'FULLY_DISPATCHED') {
                $query->whereIn('dispatch_status', ['DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED'])
                      ->where(function($q) {
                          $q->where('orders.status', '!=', 'CANCELLED')->orWhereNull('orders.status');
                      })
                      ->reorder()
                      ->orderByRaw("COALESCE({$latestDispatchDateSub}, orders.date, orders.created_at) DESC")
                      ->orderByDesc('orders.id');
            }
        }

        $orders = $query->paginate(20)->withQueryString();

        $allOrderLogs = $orders->getCollection()
            ->flatMap(fn($o) => collect($o->dispatchLogs ?? [])->when($o->dispatchLog, fn($c) => $c->push($o->dispatchLog)))
            ->unique('id')
            ->filter();
        $backupsByLogId = collect();
        if ($allOrderLogs->isNotEmpty()) {
            try {
                if (Schema::hasTable('dispatch_lr_backups')) {
                    $backupsByLogId = \App\Models\DispatchLrBackup::whereIn('dispatch_log_id', $allOrderLogs->pluck('id')->all())
                        ->get(['id', 'dispatch_log_id', 'file_name', 'file_path', 'mime_type'])
                        ->groupBy('dispatch_log_id');
                }
            } catch (\Throwable $ignored) {
                $backupsByLogId = collect();
            }
        }

        $actSlug = request()->segment(1) ?: 'admin';
        $orderLrData = [];
        foreach ($orders->getCollection() as $o) {
            $orderLrData[$o->id] = DispatchController::collectOrderLrCopies($o, $actSlug, $backupsByLogId);
        }

        \App\Models\DispatchLog::ensureLrTypeColumnExists();

        // Compact global index across orders (up to 500 latest) so Smart Search finds any page or status tab instantly
        $smartSearchOrders = Order::with([
            'company:id,name',
            'transporter:id,name',
            'creator:id,name',
            'items.product:id,name,type',
            'dispatchLogs:id,order_id,lr_no,lr_type,driver_no,vehicle_no'
        ])->orderByDesc('id')->limit(500)->get()->map(function($o) {
            return [
                'id'         => $o->id,
                'companyId'  => $o->company_id,
                'company'    => strtoupper($o->company?->name ?? 'N/A'),
                'transporter'=> strtoupper($o->transporter?->name ?? 'N/A'),
                'salesBy'    => $o->creator?->name ?? 'N/A',
                'total'      => (float) ($o->total ?? 0),
                'dueDate'    => $o->due_date ? Carbon::parse($o->due_date)->format('d M Y') : null,
                'status'     => strtoupper((string) ($o->status ?? '')),
                'dispStatus' => strtoupper((string) ($o->dispatch_status ?? 'PENDING')),
                'notes'      => $o->notes ?? '',
                'lrNos'      => $o->dispatchLogs ? $o->dispatchLogs->pluck('lr_no')->filter()->values()->all() : [],
                'lrModes'    => $o->dispatchLogs ? $o->dispatchLogs->map(fn($dl) => \App\Models\DispatchLog::lrTypeLabel($dl->lr_type))->filter()->unique()->values()->all() : [],
                'dspIds'     => $o->dispatchLogs ? $o->dispatchLogs->pluck('id')->values()->all() : [],
                'vehicles'   => $o->dispatchLogs ? $o->dispatchLogs->pluck('vehicle_no')->filter()->values()->all() : [],
                'drivers'    => $o->dispatchLogs ? $o->dispatchLogs->pluck('driver_no')->filter()->values()->all() : [],
                'items'      => $o->items ? $o->items->map(function($i) {
                    $grade = strtoupper(trim((string) ($i->grade ?? '')));
                    $gradeStr = ($grade && !in_array($grade, ['NONE', 'N/A', 'NA'], true)) ? " {$grade}" : '';
                    return [
                        'name' => trim(($i->product?->name ?? 'Item') . $gradeStr),
                        'qty'  => (float) ($i->quantity ?? 0),
                    ];
                })->values()->all() : [],
            ];
        })->values()->all();

        $pageData = [
            'orders' => $orders,
            'companies' => $companies,
            'statusCounts' => $statusCounts,
            'orderLrData' => $orderLrData,
            'smartSearchOrders' => $smartSearchOrders,
            'filters' => [
                'status' => $request->status ?: 'ALL',
                'range' => $dateRange,
                'start' => $dateFrom,
                'end' => $dateTo,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'company_id' => $companyId,
                'q' => $request->q,
            ]
        ];

        return view('admin.dispatch_activity', compact('pageData'));
    }

    public function dispatchActivityPdf(Request $request)
    {
        try {
            return app(\App\Http\Controllers\HistoryPdfController::class)->download($request, 'DISPATCH');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('HistoryPdfController dispatch download failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

            $query = Order::with(['company', 'items.product', 'dispatchLog.user', 'dispatchLogs.user', 'dispatchLogs.transporter', 'transporter', 'creator'])
                ->orderByDesc('id');
            if ($request->filled('company_id')) {
                $query->where('company_id', $request->company_id);
            }
            if ($request->filled('status') && $request->status !== 'ALL') {
                $query->where('dispatch_status', $request->status);
            }
            $orders = $query->limit(200)->get();
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.dispatch_activity_pdf', compact('orders'))
                ->setPaper('A4', 'landscape');
            return $pdf->download('DISPATCH_ACTIVITY_' . now()->format('Y-m-d') . '.pdf');
        }
    }

    private function toPaise(float|string|int|null $amount): int
    {
        return (int) round(((float) ($amount ?? 0)) * 100);
    }

    private function fromPaise(int $paise): float
    {
        return $paise === 0 ? 0.0 : round($paise / 100, 2);
    }

    private function cleanFilterParam(mixed $val): string
    {
        $str = trim((string) ($val ?? ''));
        return strtolower($str) === 'null' ? '' : $str;
    }

    private function resolveCashierOverviewWindow(Request $request): array
    {
        $tz = 'Asia/Kolkata';
        $nowIst = Carbon::now($tz);

        $startInput = $this->cleanFilterParam($request->input('start') ?: ($request->input('date_from') ?: $request->input('from')));
        $endInput   = $this->cleanFilterParam($request->input('end') ?: ($request->input('date_to') ?: $request->input('to')));

        $dateRange = strtolower($this->cleanFilterParam($request->input('range')));
        if ($dateRange === '') {
            $dateRange = ($startInput !== '' || $endInput !== '') ? 'custom' : 'all';
        }
        if (!in_array($dateRange, ['all', 'today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'custom'], true)) {
            $dateRange = 'all';
        }

        $periodStart = null;
        $periodEnd   = null;

        if ($dateRange === 'today') {
            $periodStart = $nowIst->copy()->startOfDay();
            $periodEnd   = $nowIst->copy()->endOfDay();
        } elseif ($dateRange === 'yesterday') {
            $periodStart = $nowIst->copy()->subDay()->startOfDay();
            $periodEnd   = $nowIst->copy()->subDay()->endOfDay();
        } elseif ($dateRange === 'this_week') {
            $periodStart = $nowIst->copy()->startOfWeek();
            $periodEnd   = $nowIst->copy()->endOfWeek();
        } elseif ($dateRange === 'last_week') {
            $periodStart = $nowIst->copy()->subWeek()->startOfWeek();
            $periodEnd   = $nowIst->copy()->subWeek()->endOfWeek();
        } elseif ($dateRange === 'this_month') {
            $periodStart = $nowIst->copy()->startOfMonth();
            $periodEnd   = $nowIst->copy()->endOfMonth();
        } elseif ($dateRange === 'last_month') {
            $periodStart = $nowIst->copy()->subMonth()->startOfMonth();
            $periodEnd   = $nowIst->copy()->subMonth()->endOfMonth();
        } elseif ($dateRange === 'custom') {
            if ($startInput !== '') {
                try {
                    $periodStart = Carbon::parse($startInput, $tz)->startOfDay();
                } catch (\Throwable $e) {
                    $startInput = '';
                }
            }
            if ($endInput !== '') {
                try {
                    $periodEnd = Carbon::parse($endInput, $tz)->endOfDay();
                } catch (\Throwable $e) {
                    $endInput = '';
                }
            }
            if ($periodStart && $periodEnd && $periodStart->gt($periodEnd)) {
                [$periodStart, $periodEnd] = [$periodEnd->copy()->startOfDay(), $periodStart->copy()->endOfDay()];
                [$startInput, $endInput]   = [$periodStart->format('Y-m-d'), $periodEnd->format('Y-m-d')];
            }
        }

        return [
            'dateRange'   => $dateRange,
            'startInput'  => $startInput,
            'endInput'    => $endInput,
            'periodStart' => $periodStart,
            'periodEnd'   => $periodEnd,
            'fromDateStr' => $periodStart ? $periodStart->format('Y-m-d') : null,
            'toDateStr'   => $periodEnd ? $periodEnd->format('Y-m-d') : null,
        ];
    }

    private function buildCashierOverviewData(Request $request, bool $forPdf = false): array
    {
        $tz = 'Asia/Kolkata';
        $window = $this->resolveCashierOverviewWindow($request);
        $fromDateStr = $window['fromDateStr'];
        $toDateStr   = $window['toDateStr'];

        $rawCashier = $this->cleanFilterParam($request->input('cashier_id'));
        $cashierId  = (is_numeric($rawCashier) && (int) $rawCashier > 0) ? (int) $rawCashier : null;

        $statusFilter = strtoupper($this->cleanFilterParam($request->input('type') ?: $request->input('status')));
        if (!in_array($statusFilter, ['IN', 'OUT'], true)) {
            $statusFilter = '';
        }

        $searchTerm = $this->cleanFilterParam($request->input('q') ?: $request->input('search'));

        $cashiers = User::where('role', 'CASHIER')
            ->orWhereIn('id', \App\Models\Transaction::select('user_id')->distinct())
            ->orderBy('name')
            ->get();
        $userById = $cashiers->keyBy('id');
        if ($cashierId !== null && !$userById->has($cashierId)) {
            $foundCashier = User::find($cashierId);
            if ($foundCashier) {
                $userById->put($foundCashier->id, $foundCashier);
            }
        }

        $dateCol = DB::raw('COALESCE(transactions.date, transactions.created_at)');

        // Opening Balance (all transactions strictly before the period start, ignoring type/search filters)
        $rawOpeningOverride = $this->cleanFilterParam($request->input('opening_balance'));
        $hasOpeningOverride = ($forPdf && $rawOpeningOverride !== '' && is_numeric($rawOpeningOverride));

        $openingPaise = 0;
        $openingByCashier = [];
        if ($fromDateStr !== null) {
            $prevQuery = \App\Models\Transaction::whereDate($dateCol, '<', $fromDateStr);
            if ($cashierId !== null) {
                $prevQuery->where('user_id', $cashierId);
            }
            $prevRows = $prevQuery->select(['user_id', 'type', 'amount'])->get();
            foreach ($prevRows as $pt) {
                $uid = (int) ($pt->user_id ?? 0);
                $amtPaise = $this->toPaise($pt->amount);
                $signed = (strtoupper((string) $pt->type) === 'IN') ? $amtPaise : -$amtPaise;
                $openingByCashier[$uid] = ($openingByCashier[$uid] ?? 0) + $signed;
                $openingPaise += $signed;
            }
        }
        if ($hasOpeningOverride) {
            $openingPaise = $this->toPaise($rawOpeningOverride);
        }
        $hasOpeningBalance = ($fromDateStr !== null) || $hasOpeningOverride;

        // Period transactions (unfiltered by status/search so accounting totals and running balances are always accurate)
        $periodQuery = \App\Models\Transaction::with($forPdf ? ['user'] : ['user', 'bills']);
        if ($cashierId !== null) {
            $periodQuery->where('user_id', $cashierId);
        }
        if ($fromDateStr !== null) {
            $periodQuery->whereDate($dateCol, '>=', $fromDateStr);
        }
        if ($toDateStr !== null) {
            $periodQuery->whereDate($dateCol, '<=', $toDateStr);
        }

        $chronoTxs = $periodQuery
            ->orderByRaw('COALESCE(transactions.date, transactions.created_at) ASC')
            ->orderBy('transactions.id', 'asc')
            ->get()
            ->sort(function ($a, $b) use ($tz) {
                $tA = Carbon::parse($a->date ?: $a->created_at, $tz)->getTimestamp();
                $tB = Carbon::parse($b->date ?: $b->created_at, $tz)->getTimestamp();
                if ($tA === $tB) {
                    return $a->id <=> $b->id;
                }
                return $tA <=> $tB;
            })
            ->values();

        // Accumulate integer paise totals, per-cashier breakdown, and chronological running balance
        $totalInPaise  = 0;
        $totalOutPaise = 0;
        $runningPaise  = $openingPaise;
        $balMap        = [];
        $cashierStats  = [];

        foreach ($openingByCashier as $uid => $cOpenPaise) {
            $cashierStats[$uid] = [
                'openingPaise' => $cOpenPaise,
                'inPaise'      => 0,
                'outPaise'     => 0,
                'txCount'      => 0,
            ];
        }

        foreach ($chronoTxs as $t) {
            $uid      = (int) ($t->user_id ?? 0);
            $amtPaise = $this->toPaise($t->amount);
            $isIn     = (strtoupper((string) $t->type) === 'IN');

            if (!isset($cashierStats[$uid])) {
                $cashierStats[$uid] = [
                    'openingPaise' => 0,
                    'inPaise'      => 0,
                    'outPaise'     => 0,
                    'txCount'      => 0,
                ];
            }

            if ($isIn) {
                $totalInPaise += $amtPaise;
                $cashierStats[$uid]['inPaise'] += $amtPaise;
                $runningPaise += $amtPaise;
            } else {
                $totalOutPaise += $amtPaise;
                $cashierStats[$uid]['outPaise'] += $amtPaise;
                $runningPaise -= $amtPaise;
            }
            $cashierStats[$uid]['txCount']++;
            $balMap[$t->id] = $this->fromPaise($runningPaise);
        }

        $periodNetPaise = $totalInPaise - $totalOutPaise;
        $closingPaise   = $openingPaise + $periodNetPaise;

        $byCashier = collect($cashierStats)
            ->filter(fn ($st) => $st['txCount'] > 0 || $st['openingPaise'] !== 0)
            ->map(function ($st, $uid) use ($userById) {
                $user    = $userById->get($uid) ?: ($uid > 0 ? User::find($uid) : null);
                $netP    = $st['inPaise'] - $st['outPaise'];
                $closeP  = $st['openingPaise'] + $netP;

                return [
                    'user_id'        => $uid,
                    'name'           => $user ? $user->name : 'Unknown',
                    'username'       => $user ? $user->username : null,
                    'openingBalance' => $this->fromPaise($st['openingPaise']),
                    'in'             => $this->fromPaise($st['inPaise']),
                    'out'            => $this->fromPaise($st['outPaise']),
                    'net'            => $this->fromPaise($netP),
                    'balance'        => $this->fromPaise($closeP),
                    'txCount'        => $st['txCount'],
                ];
            })
            ->sortBy(fn ($item) => strtolower((string) $item['name']))
            ->values();

        // Filter displayed rows (status IN/OUT and optional text search) without corrupting accounting balances
        $displayTxs = $chronoTxs;
        if ($statusFilter !== '') {
            $displayTxs = $displayTxs->filter(fn ($t) => strtoupper((string) $t->type) === $statusFilter)->values();
        }
        if ($searchTerm !== '') {
            $needle = mb_strtolower($searchTerm);
            $displayTxs = $displayTxs->filter(function ($t) use ($needle) {
                $fields = [
                    $t->note,
                    $t->description,
                    $t->reference,
                    $t->site,
                    $t->category,
                    (string) $t->amount,
                    $t->user?->name,
                ];
                foreach ($fields as $f) {
                    if ($f !== null && str_contains(mb_strtolower((string) $f), $needle)) {
                        return true;
                    }
                }
                return false;
            })->values();
        }

        $filteredInPaise  = 0;
        $filteredOutPaise = 0;
        foreach ($displayTxs as $ft) {
            $amtPaise = $this->toPaise($ft->amount);
            if (strtoupper((string) $ft->type) === 'IN') {
                $filteredInPaise += $amtPaise;
            } else {
                $filteredOutPaise += $amtPaise;
            }
        }

        $summary = [
            'openingBalance'   => $this->fromPaise($openingPaise),
            'totalIn'          => $this->fromPaise($totalInPaise),
            'totalOut'         => $this->fromPaise($totalOutPaise),
            'balance'          => $this->fromPaise($periodNetPaise),
            'closingBalance'   => $this->fromPaise($closingPaise),
            'hasOpeningBalance'=> $hasOpeningBalance,
            'hasDisplayFilter' => ($statusFilter !== '' || $searchTerm !== ''),
            'statusFilter'     => $statusFilter,
            'searchTerm'       => $searchTerm,
            'filteredIn'       => $this->fromPaise($filteredInPaise),
            'filteredOut'      => $this->fromPaise($filteredOutPaise),
            'filteredNet'      => $this->fromPaise($filteredInPaise - $filteredOutPaise),
            'filteredCount'    => $displayTxs->count(),
            'byCategory'       => $chronoTxs->groupBy('category')->map(function ($group) {
                $inP  = $group->where('type', 'IN')->sum(fn ($t) => $this->toPaise($t->amount));
                $outP = $group->where('type', 'OUT')->sum(fn ($t) => $this->toPaise($t->amount));
                return [
                    'in'  => $this->fromPaise((int) $inP),
                    'out' => $this->fromPaise((int) $outP),
                ];
            }),
            'byCashier'        => $byCashier,
        ];

        $nowDateStr = Carbon::now($tz)->format('Y-m-d');
        $firstChronoDate = $chronoTxs->first()
            ? Carbon::parse($chronoTxs->first()->date ?: $chronoTxs->first()->created_at, $tz)->timezone($tz)->format('Y-m-d')
            : $nowDateStr;
        $lastChronoDate = $chronoTxs->last()
            ? Carbon::parse($chronoTxs->last()->date ?: $chronoTxs->last()->created_at, $tz)->timezone($tz)->format('Y-m-d')
            : $nowDateStr;

        return [
            'window'          => $window,
            'cashierId'       => $cashierId,
            'selectedCashier' => $cashierId,
            'cashierModel'    => $cashierId ? ($userById->get($cashierId) ?: User::find($cashierId)) : null,
            'cashiers'        => $cashiers,
            'chronoTxs'       => $chronoTxs,
            'displayTxs'      => $displayTxs,
            'balMap'          => $balMap,
            'summary'         => $summary,
            'fromDateDisplay' => $fromDateStr ?: $firstChronoDate,
            'toDateDisplay'   => $toDateStr ?: $lastChronoDate,
        ];
    }

    public function cashierOverview(Request $request)
    {
        $computed = $this->buildCashierOverviewData($request, false);
        $txsDesc  = $computed['displayTxs']->reverse()->values();

        $pageData = [
            'transactions'    => $txsDesc,
            'summary'         => $computed['summary'],
            'cashiers'        => $computed['cashiers'],
            'selectedCashier' => $computed['selectedCashier'],
            'balMap'          => $computed['balMap'],
            'dateRange'       => $computed['window']['dateRange'],
            'startDate'       => $computed['window']['fromDateStr'] ?: $computed['window']['startInput'],
            'endDate'         => $computed['window']['toDateStr'] ?: $computed['window']['endInput'],
        ];

        return view('admin.cashier_overview', compact('pageData'));
    }

    public function overviewPdf(Request $request)
    {
        @ini_set('memory_limit', '1024M');
        if (!app()->runningInConsole()) {
            @set_time_limit(300);
        }

        $computed = $this->buildCashierOverviewData($request, true);
        $balMap   = $computed['balMap'];
        $rows     = [];

        foreach ($computed['displayTxs'] as $tx) {
            $amt      = $this->fromPaise($this->toPaise($tx->amount));
            $closeBal = $balMap[$tx->id] ?? 0.0;
            $deltaP   = (strtoupper((string) $tx->type) === 'IN') ? $this->toPaise($tx->amount) : -$this->toPaise($tx->amount);
            $openBal  = $this->fromPaise($this->toPaise($closeBal) - $deltaP);

            $rows[] = [
                'id'           => $tx->id,
                'date'         => $tx->date ?: $tx->created_at,
                'category'     => $tx->category,
                'note'         => $tx->note,
                'description'  => $tx->description,
                'reference'    => $tx->reference,
                'site'         => $tx->site ?? 'PPF',
                'cashier_name' => $tx->user ? strtoupper($tx->user->name) : 'UNKNOWN',
                'type'         => $tx->type,
                'amount'       => $amt,
                'opening_bal'  => $openBal,
                'closing_bal'  => $closeBal,
            ];
        }

        $cashierModel = $computed['cashierModel'];
        $cashierName  = $cashierModel ? strtoupper($cashierModel->name) : 'ALL CASHIERS';
        $summary      = $computed['summary'];
        $siteInput    = $this->cleanFilterParam($request->input('site'));
        $catInput     = $this->cleanFilterParam($request->input('category'));

        $data = [
            'reportId'         => rand(1000, 9999),
            'generatedOn'      => Carbon::now('Asia/Kolkata')->format('d M Y, h:i:s A'),
            'fromDate'         => $computed['fromDateDisplay'],
            'toDate'           => $computed['toDateDisplay'],
            'dateRange'        => $computed['window']['dateRange'],
            'cashierName'      => $cashierName,
            'cashierId'        => $cashierModel?->id ?? 'ALL',
            'site'             => ($siteInput !== '' && strtolower($siteInput) !== 'all') ? strtoupper($siteInput) : 'ALL',
            'category'         => ($catInput !== '' && strtolower($catInput) !== 'all') ? strtoupper(str_replace('_', ' ', $catInput)) : 'ALL',
            'statusFilter'     => $summary['statusFilter'],
            'searchTerm'       => $summary['searchTerm'],
            'hasOpeningBalance'=> $summary['hasOpeningBalance'],
            'hasDisplayFilter' => $summary['hasDisplayFilter'],
            'rows'             => $rows,
            'openingBalance'   => $summary['openingBalance'],
            'closingBalance'   => $summary['closingBalance'],
            'sumIn'            => $summary['totalIn'],
            'sumOut'           => $summary['totalOut'],
            'periodNet'        => $summary['balance'],
            'filteredIn'       => $summary['filteredIn'],
            'filteredOut'      => $summary['filteredOut'],
            'filteredNet'      => $summary['filteredNet'],
            'byCashier'        => $summary['byCashier']->toArray(),
            'totalRecords'     => count($rows),
            'transactions'     => $computed['displayTxs'],
            'pageData'         => [
                'transactions' => $computed['displayTxs'],
                'summary'      => $summary,
            ],
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.cashier_overview_pdf', $data);
        $pdf->setPaper('A4', 'portrait');
        $filename = 'PPF CASHIER REPORT.pdf';
        return $pdf->download($filename);
    }

    public function cashierOverviewPdf(Request $request)
    {
        return $this->overviewPdf($request);
    }

    // ── NOTIFICATION HISTORY ───────────────────────────────────────────────
    public function notificationHistory()
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if (!$user) {
            $sessionUser = session('auth_user');
            if ($sessionUser) $user = User::find($sessionUser['id']);
        }

        $notifications = collect();
        if ($user) {
            if (in_array($user->role, ['ADMIN', 'SUB_ADMIN'])) {
                // Admin views all system notification records in DB
                $rawNotifs = \Illuminate\Support\Facades\DB::table('notifications')
                    ->orderByDesc('created_at')
                    ->get();

                $notifications = $rawNotifs->map(function ($n) {
                    $data = json_decode($n->data ?? '{}', true) ?: [];
                    $notifiableUser = User::find($n->notifiable_id);
                    $targetName = $notifiableUser ? $notifiableUser->name : 'User #' . $n->notifiable_id;
                    return (object)[
                        'id'          => $n->id,
                        'title'       => ($data['title'] ?? 'Notification') . ' → (' . $targetName . ')',
                        'message'     => $data['message'] ?? '',
                        'type'        => $data['type'] ?? 'info',
                        'url'         => $data['url'] ?? null,
                        'is_read'     => !is_null($n->read_at),
                        'read_at'     => $n->read_at ? Carbon::parse($n->read_at) : null,
                        'created_at'  => Carbon::parse($n->created_at),
                        'notif_class' => 'Sent to ' . $targetName,
                    ];
                });
            } else {
                $notifications = $user->notifications()
                    ->orderByDesc('created_at')
                    ->get()
                    ->map(function ($n) {
                        return (object)[
                            'id'         => $n->id,
                            'title'      => $n->data['title'] ?? 'Notification',
                            'message'    => $n->data['message'] ?? '',
                            'type'       => $n->data['type'] ?? 'info',
                            'url'        => $n->data['url'] ?? null,
                            'is_read'    => !is_null($n->read_at),
                            'read_at'    => $n->read_at,
                            'created_at' => $n->created_at,
                            'notif_class' => class_basename($n->type),
                        ];
                    });
            }
        }

        $pageData = [
            'notifications' => $notifications,
            'unreadCount'   => $notifications->where('is_read', false)->count(),
            'totalCount'    => $notifications->count(),
        ];

        return view('admin.notifications', compact('pageData'));
    }

    public function destroyNotification($id)
    {
        $deleted = \Illuminate\Support\Facades\DB::table('notifications')
            ->where('id', (string)$id)
            ->orWhere('id', (int)$id)
            ->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'deleted' => $deleted,
                'message' => 'Notification removed successfully.'
            ]);
        }

        return back()->with('success', 'Notification removed successfully.');
    }

    public function clearNotifications(Request $request)
    {
        $deleted = \Illuminate\Support\Facades\DB::table('notifications')->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'deleted' => $deleted,
                'message' => 'All notifications cleared successfully.'
            ]);
        }

        return back()->with('success', 'All notifications cleared successfully.');
    }

    // ── ADMIN: DOWNLOAD ANY CASHIER'S PDF ──────────────────────────────────
    public function downloadCashierPdf(Request $request, $userId)
    {
        $cashier = User::findOrFail($userId);
        $controller = new \App\Http\Controllers\CashierController();
        return $controller->generateCashierPdf($request, (int) $userId, $cashier->name);
    }

    // ── LOCATIONS / WAREHOUSE MASTER ──────────────────────────────────────────
    public function locations()
    {
        $locations = Location::withCount(['stocks', 'dispatchLocations'])->orderBy('name')->paginate(20);
        return view('admin.locations', compact('locations'));
    }

    public function getLocationsApi()
    {
        if (Location::count() === 0) {
            $defaults = ['Main Warehouse', 'Warehouse A', 'Warehouse B', 'Rack 1', 'Cold Room'];
            foreach ($defaults as $d) {
                Location::firstOrCreate(['name' => $d]);
            }
        }
        $locations = Location::orderBy('name')->get(['id', 'name', 'description']);
        return response()->json(['success' => true, 'locations' => $locations]);
    }

    public function storeLocationApi(Request $request)
    {
        $rawId = $request->input('location_id') ?? $request->input('id');
        $locationId = (!empty($rawId) && is_numeric($rawId)) ? (int) $rawId : null;
        $name = trim((string) $request->input('name'));
        $description = $request->has('description') ? trim((string) $request->input('description')) : null;

        $request->merge([
            'name' => $name,
            'description' => $description,
            'location_id' => $locationId,
        ]);

        $request->validate([
            'name' => 'required|string|max:255|unique:locations,name,' . ($locationId ?: 'NULL') . ',id',
            'description' => 'nullable|string|max:500',
        ]);

        if ($locationId) {
            $location = Location::findOrFail($locationId);
            $location->update([
                'name' => $name,
                'description' => $description,
            ]);
            return response()->json(['success' => true, 'message' => 'Location updated successfully!', 'location' => $location]);
        }

        $location = Location::create([
            'name' => $name,
            'description' => $description,
        ]);

        return response()->json(['success' => true, 'message' => 'Location added successfully!', 'location' => $location]);
    }

    public function destroyLocationApi($id)
    {
        $loc = Location::withCount(['stocks', 'dispatchLocations'])->findOrFail($id);

        if (in_array(strtoupper(trim($loc->name)), ['MAIN WAREHOUSE', 'DEFAULT', 'COLD STORAGE'], true)) {
            return response()->json([
                'success' => false,
                'message' => "Fixed system location ({$loc->name}) cannot be deleted!"
            ], 403);
        }

        $usageCount = ($loc->stocks_count ?? 0) + ($loc->dispatch_locations_count ?? 0);
        if ($usageCount > 0) {
            return response()->json([
                'success' => false,
                'message' => "Cannot delete location \"{$loc->name}\": it is currently in use across {$usageCount} " . (\Illuminate\Support\Str::plural('record', $usageCount)) . "!"
            ], 422);
        }

        $loc->delete();

        return response()->json([
            'success' => true,
            'message' => 'Location "' . $loc->name . '" deleted successfully!'
        ]);
    }

    public function stockLocationsBreakdownApi(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'stage' => 'nullable|string',
            'grade' => 'nullable|string',
        ]);

        $locations = Location::orderBy('name')->get();
        $rawGrade = strtoupper(trim((string)$request->grade));
        $grade = (!empty($rawGrade) && $rawGrade !== 'ALL') ? (in_array($rawGrade, ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL'], true) ? 'NONE' : $rawGrade) : null;

        $rawStage = strtoupper(trim((string)$request->stage));
        $stage = (!empty($rawStage) && $rawStage !== 'ALL') ? $rawStage : null;
        $stagesList = null;
        if ($stage) {
            $stagesList = match($stage) {
                'FG', 'FINISHED' => ['FINISHED', 'FG'],
                'PKG', 'PM', 'PACKAGING' => ['PACKAGING', 'PKG', 'PM'],
                'SEMI' => ['SEMI'],
                'RAW' => ['RAW'],
                default => [$stage],
            };
        }

        $stockCountsQuery = DB::table('stocks')
            ->where('stocks.product_id', $request->product_id);
            
        if ($stagesList) {
            $stockCountsQuery->whereIn('stocks.stage', $stagesList);
        }

        if ($grade) {
            $stockCountsQuery->where(function($q) use ($grade) {
                if ($grade === 'NONE') {
                    $q->where('grade', 'NONE')->orWhereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'NULL']);
                } else {
                    $q->where('grade', $grade);
                }
            });
        }

        $stockCounts = $stockCountsQuery
            ->whereNotNull('stocks.location_id')
            ->groupBy('stocks.location_id')
            ->selectRaw("stocks.location_id, SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as quantity")
            ->pluck('quantity', 'location_id')
            ->toArray();

        $unassignedStockQuery = DB::table('stocks')
            ->where('stocks.product_id', $request->product_id);

        if ($stagesList) {
            $unassignedStockQuery->whereIn('stocks.stage', $stagesList);
        }

        if ($grade) {
            $unassignedStockQuery->where(function($q) use ($grade) {
                if ($grade === 'NONE') {
                    $q->where('grade', 'NONE')->orWhereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                } else {
                    $q->where('grade', $grade);
                }
            });
        }

        $unassignedStock = (float) $unassignedStockQuery
            ->whereNull('stocks.location_id')
            ->selectRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as quantity")
            ->value('quantity');

        $mainLoc = $locations->first(fn($l) => in_array(strtoupper(trim($l->name)), ['MAIN WAREHOUSE', 'DEFAULT', 'GENERAL', 'WAREHOUSE', 'MAIN']));
        if (!$mainLoc && $locations->isNotEmpty()) {
            $mainLoc = $locations->first();
        }

        $breakdown = $locations->map(function($loc) use ($stockCounts, $unassignedStock, $mainLoc) {
            $qty = (float) ($stockCounts[$loc->id] ?? 0);
            if ($mainLoc && $loc->id === $mainLoc->id && $unassignedStock != 0) {
                $qty += $unassignedStock;
            }
            return [
                'location_id' => $loc->id,
                'name' => $loc->name,
                'quantity' => max(0, $qty),
            ];
        })->sort(function ($a, $b) {
            if (abs($b['quantity'] - $a['quantity']) > 0.000001) {
                return $b['quantity'] <=> $a['quantity'];
            }
            return strcasecmp($a['name'], $b['name']);
        })->values();

        return response()->json(['success' => true, 'breakdown' => $breakdown]);
    }

    public function transferStockLocationsApi(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'stage' => 'required|string',
            'grade' => 'nullable|string',
            'from_location' => 'nullable|string', // If null/unspecified, deducts from null location_id stock
            'to_location' => 'required|string',
            'quantity' => 'required|numeric|min:0.001',
        ]);

        $qty = (float) $request->quantity;

        // Resolve locations
        $allLocations = Location::orderBy('name')->get(['id', 'name']);
        $primaryLoc = $allLocations->first(fn($l) => in_array(strtoupper(trim($l->name)), ['MAIN WAREHOUSE', 'DEFAULT', 'GENERAL', 'WAREHOUSE', 'MAIN']))
            ?: $allLocations->first();

        $hasExplicitFrom = $request->filled('from_location');
        $fromLocationName = $hasExplicitFrom ? trim((string) $request->from_location) : ($primaryLoc?->name ?: 'Main Warehouse');
        $fromLocationId = $hasExplicitFrom ? Location::firstOrCreate(['name' => $fromLocationName])->id : null;

        $toLocationName = trim((string) $request->to_location);
        $toLocationId = Location::firstOrCreate(['name' => $toLocationName])->id;

        if ($fromLocationId !== null && $fromLocationId === $toLocationId) {
            return response()->json(['success' => false, 'message' => 'Source and destination locations must be different.'], 422);
        }

        $rawStage = strtoupper(trim((string)$request->stage));
        $stage = match($rawStage) {
            'FG', 'FINISHED' => 'FINISHED',
            'PKG', 'PM', 'PACKAGING' => 'PACKAGING',
            'SEMI' => 'SEMI',
            'RAW' => 'RAW',
            default => $rawStage ?: 'FINISHED',
        };
        $stagesList = match($stage) {
            'FINISHED' => ['FINISHED', 'FG'],
            'PACKAGING' => ['PACKAGING', 'PKG', 'PM'],
            'SEMI' => ['SEMI'],
            'RAW' => ['RAW'],
            default => [$stage],
        };

        $rawGrade = strtoupper(trim((string)($request->grade ?? '')));
        $grade = in_array($rawGrade, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true) ? 'NONE' : $rawGrade;

        $gradeFilter = function ($q) use ($grade) {
            if ($grade === 'NONE') {
                $q->where('grade', 'NONE')->orWhereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
            } else {
                $q->where(DB::raw("UPPER(TRIM(grade))"), $grade);
            }
        };

        $isPrimaryFrom = $primaryLoc && $fromLocationId !== null && ((int) $primaryLoc->id === (int) $fromLocationId);
        $now = now();

        $transferError = null;
        DB::transaction(function () use ($request, $fromLocationId, $toLocationId, $toLocationName, $fromLocationName, $hasExplicitFrom, $isPrimaryFrom, $qty, $stage, $stagesList, $grade, $gradeFilter, $now, &$transferError) {
            $userId = session('auth_user')['id'] ?? null;

            $assignedAvail = $fromLocationId !== null
                ? (float) (DB::table('stocks')
                    ->where('product_id', $request->product_id)
                    ->whereIn('stage', $stagesList)
                    ->where($gradeFilter)
                    ->where('location_id', $fromLocationId)
                    ->selectRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as net")
                    ->value('net') ?? 0)
                : 0.0;

            $unassignedAvail = (!$hasExplicitFrom || $isPrimaryFrom)
                ? (float) (DB::table('stocks')
                    ->where('product_id', $request->product_id)
                    ->whereIn('stage', $stagesList)
                    ->where($gradeFilter)
                    ->whereNull('location_id')
                    ->selectRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as net")
                    ->value('net') ?? 0)
                : 0.0;

            $available = $hasExplicitFrom
                ? (max(0, $assignedAvail) + ($isPrimaryFrom ? max(0, $unassignedAvail) : 0))
                : max(0, $unassignedAvail);

            if ($qty > $available + 0.0001) {
                $transferError = "Insufficient stock at source location. Available: " . round($available, 3) . " kg";
                return;
            }

            if ($hasExplicitFrom) {
                $deductAssigned = min($qty, max(0, $assignedAvail));
                $deductUnassigned = $qty - $deductAssigned;

                if ($deductAssigned > 0.0001) {
                    Stock::create([
                        'product_id' => $request->product_id,
                        'user_id' => $userId,
                        'stage' => $stage,
                        'grade' => $grade,
                        'location_id' => $fromLocationId,
                        'quantity' => $deductAssigned,
                        'transaction_type' => 'OUT',
                        'date' => $now,
                        'notes' => 'Transfer: Moved to location "' . $toLocationName . '"',
                    ]);
                }

                if ($deductUnassigned > 0.0001) {
                    Stock::create([
                        'product_id' => $request->product_id,
                        'user_id' => $userId,
                        'stage' => $stage,
                        'grade' => $grade,
                        'location_id' => null,
                        'quantity' => $deductUnassigned,
                        'transaction_type' => 'OUT',
                        'date' => $now,
                        'notes' => 'Transfer: Moved to location "' . $toLocationName . '"',
                    ]);
                }
            } else {
                Stock::create([
                    'product_id' => $request->product_id,
                    'user_id' => $userId,
                    'stage' => $stage,
                    'grade' => $grade,
                    'location_id' => null,
                    'quantity' => $qty,
                    'transaction_type' => 'OUT',
                    'date' => $now,
                    'notes' => 'Transfer: Moved to location "' . $toLocationName . '"',
                ]);
            }

            Stock::create([
                'product_id' => $request->product_id,
                'user_id' => $userId,
                'stage' => $stage,
                'grade' => $grade,
                'location_id' => $toLocationId,
                'quantity' => $qty,
                'transaction_type' => 'IN',
                'date' => $now,
                'notes' => 'Transfer: Received from location "' . ($hasExplicitFrom ? $fromLocationName : 'Unspecified') . '"',
            ]);
        });

        if ($transferError !== null) {
            return response()->json(['success' => false, 'message' => $transferError], 422);
        }

        return response()->json(['success' => true, 'message' => 'Stock transferred successfully!']);
    }

    public function productStockHistory(Request $request, $productId = null, $stage = null)
    {
        $productId = $request->route('productId') ?? $productId;
        $stage = $request->route('stage') ?? $stage;
        $grade = $request->query('grade', 'NONE');
        $product = Product::findOrFail($productId);
        
        $stageList = match(strtoupper(trim($stage))) {
            'FINISHED', 'FG' => ['FINISHED', 'FG'],
            'PACKAGING', 'PKG', 'PM' => ['PACKAGING', 'PKG', 'PM'],
            default => [strtoupper(trim($stage))]
        };
        $normGrade = in_array(strtoupper(trim((string)$grade)), ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true) ? 'NONE' : strtoupper(trim((string)$grade));

        $allLogs = Stock::with(['user:id,name', 'location:id,name'])
            ->where('product_id', $productId)
            ->whereIn('stage', $stageList)
            ->where(function($q) use ($normGrade) {
                if ($normGrade === 'NONE') {
                    $q->whereIn(DB::raw("UPPER(TRIM(COALESCE(grade, '')))"), ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                } else {
                    $q->where(DB::raw("UPPER(TRIM(grade))"), $normGrade);
                }
            })
            ->orderByRaw('COALESCE(date, created_at) asc')
            ->orderBy('id', 'asc')
            ->get();
            
        $balance = 0;
        foreach($allLogs as $log) {
            $balance += ($log->transaction_type === 'IN') ? $log->quantity : -$log->quantity;
            $log->running_balance = $balance;
        }
        
        $perPage = 25;
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
        
        $allLogs = $allLogs->reverse()->values();
        $items = $allLogs->slice(($page - 1) * $perPage, $perPage);
        $stockLogs = new \Illuminate\Pagination\LengthAwarePaginator(
            $items, 
            $allLogs->count(), 
            $perPage, 
            $page, 
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]
        );
        $stockLogs->appends($request->all());

        $currentTotal = $balance;

        return view('shared.product-history', compact('product', 'stage', 'grade', 'stockLogs', 'currentTotal'));
    }

    public function updateStockNote(Request $request, $id)
    {
        $request->validate([
            'notes' => 'nullable|string|max:1000',
        ]);

        $stock = Stock::findOrFail($id);
        $stock->notes = trim($request->notes ?? '');
        $stock->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Note updated successfully!',
                'notes'   => $stock->notes,
            ]);
        }

        return redirect()->back()->with('success', 'Note updated successfully!');
    }
}
