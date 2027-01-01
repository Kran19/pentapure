<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashierController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\FinishedController;
use App\Http\Controllers\HistoryPdfController;
use App\Http\Controllers\RawController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SemiController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\VaultHubController;
use Illuminate\Support\Facades\Route;

// ── Root Redirect ──────────────────────────────────────────────────────────
Route::get('/', fn () => redirect('/login'));
Route::get('/sub_admin', fn () => redirect('/sub_admin/home'));
Route::get('/multi_user', fn () => redirect('/multi_user/home'));
Route::get('/admin', fn () => redirect('/admin/home'));
Route::get('/stock_manager', fn () => redirect('/stock_manager/home'));
Route::get('/dispatch', fn () => redirect('/dispatch/home'));
Route::get('/sales', fn () => redirect('/sales/home'));
Route::get('/cashier', fn () => redirect('/cashier/home'));
Route::get('/attendance', fn () => redirect('/attendance/dashboard'));
Route::get('/vault_hub', fn () => redirect('/vault_hub/home'));
Route::get('/vault', fn () => redirect('/vault_hub/home'));
Route::get('/css/vault.css', [VaultHubController::class, 'stylesheet'])->name('vault.stylesheet');
Route::get('/login', [\App\Http\Controllers\AuthController::class, 'showLogin'])->name('global.login');
Route::post('/login', [\App\Http\Controllers\AuthController::class, 'login'])->name('global.login.post');
Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name('logout');
Route::match(['get', 'post'], '/global/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name('global.logout');

try {
    $users = \App\Models\User::where('status', 'ACTIVE')->whereNotIn('role', ['RAW', 'SEMI', 'FINISHED'])->orderBy('role')->orderBy('id')->get();
    $roleCounts = [];
    foreach ($users as $u) {
        $r = strtolower($u->role);
        if (!isset($roleCounts[$r])) {
            $roleCounts[$r] = 1;
            $u->login_slug = $r;
        } else {
            $roleCounts[$r]++;
            $u->login_slug = $r . $roleCounts[$r];
        }
    }
} catch (\Exception $e) {
    $users = collect();
}

$defaultRoleSlugs = [
    'ADMIN' => array_merge(['admin'], array_map(fn($i) => "admin{$i}", range(2, 50))),
    'RAW' => array_merge(['raw'], array_map(fn($i) => "raw{$i}", range(2, 50))),
    'SEMI' => array_merge(['semi'], array_map(fn($i) => "semi{$i}", range(2, 50))),
    'FINISHED' => array_merge(['finished'], array_map(fn($i) => "finished{$i}", range(2, 50))),
    'CASHIER' => array_merge(['cashier'], array_map(fn($i) => "cashier{$i}", range(2, 50))),
    'SALES' => array_merge(['sales'], array_map(fn($i) => "sales{$i}", range(2, 50))),
    'DISPATCH' => array_merge(['dispatch'], array_map(fn($i) => "dispatch{$i}", range(2, 50))),
    'ATTENDANCE' => array_merge(['attendance'], array_map(fn($i) => "attendance{$i}", range(2, 50))),
    'SUB_ADMIN' => array_merge(['sub_admin'], array_map(fn($i) => "sub_admin{$i}", range(2, 50))),
    'MULTI_USER' => array_merge(['multi_user'], array_map(fn($i) => "multi_user{$i}", range(2, 50))),
    'STOCK_MANAGER' => array_merge(['stock_manager'], array_map(fn($i) => "stock_manager{$i}", range(2, 50))),
    'VAULT_HUB' => array_merge(['vault_hub'], array_map(fn($i) => "vault_hub{$i}", range(2, 50))),
];

$roleSlugs = $defaultRoleSlugs;
if (!$users->isEmpty()) {
    foreach ($users as $u) {
        if (!isset($roleSlugs[$u->role])) {
            $roleSlugs[$u->role] = [];
        }
        if (!in_array($u->login_slug, $roleSlugs[$u->role])) {
            $roleSlugs[$u->role][] = $u->login_slug;
        }
    }
}

Route::match(['get', 'post'], '/api/notifications', [\App\Http\Controllers\NotificationController::class, 'index']);
Route::match(['get', 'post'], '/api/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead']);
Route::match(['get', 'post'], '/api/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead']);

// ── Shared Routes (Under {user_slug} prefix) ──────────────────────────────

// ─── Global Direct Fallback PDF Routes ─────────────────────────────
Route::middleware('auth.role:ADMIN,SUB_ADMIN,MULTI_USER,RAW,SEMI,FINISHED,SALES,DISPATCH,CASHIER,ATTENDANCE,STOCK_MANAGER,VAULT_HUB')->group(function() {
    Route::get('/history/{panel}/pdf', [\App\Http\Controllers\HistoryPdfController::class, 'download']);
    Route::get('/dispatch/history/pdf', fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/dispatch/report/pdf', fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/dispatch/history/dispatch/pdf', fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/dispatch/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/dispatch/dispatch/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/order/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'salesOrderPdf']);
    Route::get('/order/{id}/pdf', [\App\Http\Controllers\HistoryPdfController::class, 'salesOrderPdf']);
    Route::get('/sales/order/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'salesOrderPdf']);
    Route::get('/cashier/history/pdf', [\App\Http\Controllers\CashierController::class, 'downloadPdf']);
    Route::get('/history/pdf', [\App\Http\Controllers\CashierController::class, 'downloadPdf']);
    Route::get('/history/cashier/pdf', [\App\Http\Controllers\CashierController::class, 'downloadPdf']);
    Route::get('/cashier/bill/{id}/view', [\App\Http\Controllers\CashierController::class, 'viewBill'])->name('cashier.bill.view');
    Route::get('/bill/{id}/view', [\App\Http\Controllers\CashierController::class, 'viewBill'])->name('bill.view');
    Route::post('/cashier/auto-recover-bills', [\App\Http\Controllers\CashierController::class, 'autoRecoverBills']);
    Route::post('/admin/cashier/auto-recover-bills', [\App\Http\Controllers\CashierController::class, 'autoRecoverBills']);
    Route::post('/{user_slug}/cashier/auto-recover-bills', [\App\Http\Controllers\CashierController::class, 'autoRecoverBills']);
    Route::post('/cashier/restore-bill-archive', [\App\Http\Controllers\CashierController::class, 'restoreBillArchive']);
    Route::post('/admin/cashier/restore-bill-archive', [\App\Http\Controllers\CashierController::class, 'restoreBillArchive']);
    Route::post('/{user_slug}/cashier/restore-bill-archive', [\App\Http\Controllers\CashierController::class, 'restoreBillArchive']);
    Route::post('/restore-bill-archive', [\App\Http\Controllers\CashierController::class, 'restoreBillArchive']);
    Route::post('/{user_slug}/restore-bill-archive', [\App\Http\Controllers\CashierController::class, 'restoreBillArchive']);
    Route::get('/api/notifications', [\App\Http\Controllers\NotificationController::class, 'index']);
    Route::post('/api/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead']);
    Route::post('/api/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead']);
    Route::get('/api/locations', [\App\Http\Controllers\AdminController::class, 'getLocationsApi']);
    Route::get('/api/stock/locations', [\App\Http\Controllers\AdminController::class, 'stockLocationsBreakdownApi']);
    Route::post('/api/stock/locations/transfer', [\App\Http\Controllers\AdminController::class, 'transferStockLocationsApi']);
    Route::get('/api/dispatch/order-details/{id}', [\App\Http\Controllers\DispatchController::class, 'getOrderDetails']);
    Route::get('/order-details/{id}', [\App\Http\Controllers\DispatchController::class, 'getOrderDetails']);
    Route::get('/dispatch/order-details/{id}', [\App\Http\Controllers\DispatchController::class, 'getOrderDetails']);
    Route::get('/dispatch/api/dispatch/order-details/{id}', [\App\Http\Controllers\DispatchController::class, 'getOrderDetails']);
    Route::post('/dispatch/update/{id}', [\App\Http\Controllers\DispatchController::class, 'updateDispatch']);
    Route::post('/dispatch/revert/{id}', [\App\Http\Controllers\DispatchController::class, 'revertDispatch']);
    Route::post('/revert/{id}', [\App\Http\Controllers\DispatchController::class, 'revertDispatch']);
    Route::post('/dispatch/update-lr', [\App\Http\Controllers\DispatchController::class, 'updateLR']);
    Route::post('/update-lr', [\App\Http\Controllers\DispatchController::class, 'updateLR']);
    Route::post('/admin/logs/clear', [\App\Http\Controllers\AdminController::class, 'clearLogs']);
    Route::post('/admin/attendance/clear', [\App\Http\Controllers\AttendanceController::class, 'clearAllAttendanceData']);
    Route::post('/attendance/clear', [\App\Http\Controllers\AttendanceController::class, 'clearAllAttendanceData']);
    Route::post('/admin/sales/clear', [\App\Http\Controllers\SalesController::class, 'clearHistory']);
    Route::post('/admin/dispatch/clear', [\App\Http\Controllers\SalesController::class, 'clearHistory']);
    Route::post('/sales/history/clear', [\App\Http\Controllers\SalesController::class, 'clearHistory']);
    Route::post('/dispatch/history/clear', [\App\Http\Controllers\DispatchController::class, 'clearHistory']);
    Route::post('/admin/cashier/clear', [\App\Http\Controllers\CashierController::class, 'clearLedger']);
    Route::post('/cashier/ledger/clear', [\App\Http\Controllers\CashierController::class, 'clearLedger']);
    Route::post('/cashier/history/clear', [\App\Http\Controllers\CashierController::class, 'clearLedger']);
    Route::post('/admin/stock/clear', [\App\Http\Controllers\AdminController::class, 'clearStock']);
    Route::post('/stock/clear', [\App\Http\Controllers\AdminController::class, 'clearStock']);
    Route::post('/stock_manager/history/clear', [\App\Http\Controllers\StockManagerController::class, 'clearHistory']);
    Route::delete('/stock_manager/history/{id}', [\App\Http\Controllers\StockManagerController::class, 'destroyHistory']);
    Route::delete('/sales/order/{id}', [\App\Http\Controllers\SalesController::class, 'destroyOrder']);
    Route::match(['post', 'delete'], '/sales/order/{id}/delete', [\App\Http\Controllers\SalesController::class, 'destroyOrder']);
    Route::delete('/order/{id}', [\App\Http\Controllers\SalesController::class, 'destroyOrder']);
    Route::match(['post', 'delete'], '/order/{id}/delete', [\App\Http\Controllers\SalesController::class, 'destroyOrder']);
});
Route::prefix('{user_slug}')->middleware('auth.role:ADMIN,SUB_ADMIN,MULTI_USER,RAW,SEMI,FINISHED,SALES,DISPATCH,CASHIER,ATTENDANCE,STOCK_MANAGER,VAULT_HUB')->group(function() {
    Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout']);
    Route::get('/bill/{id}/view', [\App\Http\Controllers\CashierController::class, 'viewBill']);
    Route::get('/cashier/bill/{id}/view', [\App\Http\Controllers\CashierController::class, 'viewBill']);
    Route::get('/api/notifications', [\App\Http\Controllers\NotificationController::class, 'index']);
    Route::post('/api/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead']);
    Route::post('/api/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead']);

    Route::get('/api/locations', [\App\Http\Controllers\AdminController::class, 'getLocationsApi']);
    Route::get('/api/stock/locations', [\App\Http\Controllers\AdminController::class, 'stockLocationsBreakdownApi']);
    Route::post('/api/stock/locations/transfer', [\App\Http\Controllers\AdminController::class, 'transferStockLocationsApi']);
    Route::get('/api/dispatch/order-details/{id}', [\App\Http\Controllers\DispatchController::class, 'getOrderDetails']);
    Route::get('/order-details/{id}', [\App\Http\Controllers\DispatchController::class, 'getOrderDetails']);
    Route::get('/dispatch/order-details/{id}', [\App\Http\Controllers\DispatchController::class, 'getOrderDetails']);
    Route::get('/dispatch/api/dispatch/order-details/{id}', [\App\Http\Controllers\DispatchController::class, 'getOrderDetails']);
    Route::post('/dispatch/update-lr', [\App\Http\Controllers\DispatchController::class, 'updateLR']);
    Route::post('/update-lr', [\App\Http\Controllers\DispatchController::class, 'updateLR']);

    Route::get('/product/{productId}/{stage}/history', [\App\Http\Controllers\AdminController::class, 'productStockHistory'])
        ->name('product.stock.history');
        
    Route::get('/stock/live', [\App\Http\Controllers\AdminController::class, 'liveStockApi']);
    Route::post('/stock/adjust', [\App\Http\Controllers\AdminController::class, 'adjustStock']);
    Route::post('/stock/delete', [\App\Http\Controllers\AdminController::class, 'deleteStock']);
    Route::post('/stock/bulk-add', [\App\Http\Controllers\AdminController::class, 'bulkAddStock']);
    Route::post('/stock/limit', [\App\Http\Controllers\AdminController::class, 'setStockLimit']);
    Route::post('/stock/rate', [\App\Http\Controllers\AdminController::class, 'updateProductRate']);
    Route::post('/stock/pdf', [\App\Http\Controllers\AdminController::class, 'downloadStockPdf']);
    Route::post('/po/approve', [\App\Http\Controllers\AdminController::class, 'approvePO']);
    Route::post('/po/order', [\App\Http\Controllers\AdminController::class, 'orderPO']);
    Route::post('/po/reject', [\App\Http\Controllers\AdminController::class, 'rejectPO']);
    Route::post('/po/receive', [\App\Http\Controllers\AdminController::class, 'receivePO']);
    Route::delete('/po/{id}', [\App\Http\Controllers\AdminController::class, 'destroyPO']);
    
    Route::get('/history/all-sheets/pdf', [\App\Http\Controllers\AttendanceController::class, 'allWorkerMonthlySalaryPdf']);
    Route::get('/history/{panel}/pdf', [\App\Http\Controllers\HistoryPdfController::class, 'download'])
        ->name('history.pdf');
    Route::get('/dispatch/history/pdf', fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/dispatch/report/pdf', fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/dispatch/history/dispatch/pdf', fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/dispatch/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'dispatchNotePdf'])
        ->name('dispatch.note.pdf');
    Route::get('/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/order/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'salesOrderPdf'])
        ->name('order.pdf');
    Route::get('/order/{id}/pdf', [\App\Http\Controllers\HistoryPdfController::class, 'salesOrderPdf']);

    Route::get('/debug-notifications', function() {
        return view('admin.debug_notifications');
    });
    Route::get('/debug-check-sub', function() {
        $user = session('auth_user') ? \App\Models\User::find(session('auth_user')['id']) : auth()->user();
        if (!$user) return response()->json(['exists' => false]);
        $subs = $user->pushSubscriptions;
        return response()->json([
            'exists' => $subs->count() > 0,
            'count' => $subs->count(),
            'endpoint' => $subs->first() ? $subs->first()->endpoint : null
        ]);
    });
    
    Route::post('/admin/notifications/send', [\App\Http\Controllers\AdminController::class, 'sendNotification'])->middleware('auth.role:ADMIN');
});

// === RAW ROUTES ===
foreach ($roleSlugs['RAW'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:RAW,SUB_ADMIN,MULTI_USER,STOCK_MANAGER')->controller(RawController::class)->group(function () use ($slug) {

    Route::get('/home',    'home')->name($slug.'.home');
    Route::get('/action',  'action')->name($slug.'.action');
    Route::post('/action', 'storeInward')->name($slug.'.action.store');
    Route::post('/transfer-to-semi', 'transferToSemi')->name($slug.'.transfer_to_semi');
    Route::get('/po',      'po')->name($slug.'.po');
    Route::post('/po',     'storePO');
    Route::get('/history', 'history')->name($slug.'.history');
    Route::get('/profile', 'profile')->name($slug.'.profile');
    });
}

// === SEMI ROUTES ===
foreach ($roleSlugs['SEMI'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:SEMI,SUB_ADMIN,MULTI_USER,STOCK_MANAGER')->controller(SemiController::class)->group(function () use ($slug) {

    Route::get('/home',    'home')->name($slug.'.home');
    Route::get('/action',  'action')->name($slug.'.action');
    Route::get('/po',      'po')->name($slug.'.po');
    Route::post('/po',     [RawController::class, 'storePO']);
    Route::post('/action', 'storeProduction');
    Route::post('/transfer-to-semi', [RawController::class, 'transferToSemi'])->name($slug.'.transfer_to_semi');
    Route::get('/history', 'history')->name($slug.'.history');
    Route::get('/profile', 'profile')->name($slug.'.profile');
    });
}

// === FINISHED ROUTES ===
foreach ($roleSlugs['FINISHED'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:FINISHED,SUB_ADMIN,MULTI_USER,STOCK_MANAGER')->controller(FinishedController::class)->group(function () use ($slug) {

    Route::get('/home',    'home')->name($slug.'.home');
    Route::get('/action',  'action')->name($slug.'.action');
    Route::get('/po',      'po')->name($slug.'.po');
    Route::post('/po',     [RawController::class, 'storePO']);
    Route::post('/action', 'storeProduction');
    Route::post('/quick-product', [AdminController::class, 'storeProduct']);
    Route::post('/transfer-to-semi', [RawController::class, 'transferToSemi'])->name($slug.'.transfer_to_semi');
    Route::get('/history', 'history')->name($slug.'.history');
    Route::get('/profile', 'profile')->name($slug.'.profile');
    });
}

// === SALES ROUTES ===
foreach ($roleSlugs['SALES'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:SALES,SUB_ADMIN,MULTI_USER,STOCK_MANAGER')->controller(SalesController::class)->group(function () use ($slug) {

    Route::get('/home',          'home')->name($slug.'.home');
    Route::get('/action',        'action')->name($slug.'.action');
    Route::post('/action',       'storeOrder')->name($slug.'.action.store');
    Route::post('/order',        'storeOrder');
    Route::post('/sales/order',  'storeOrder');
    Route::post('/order/{id}',   'updateOrder');
    Route::post('/sales/order/{id}', 'updateOrder');
    Route::post('/order/{id}/cancel', 'cancelOrder');
    Route::delete('/order/{id}', 'destroyOrder');
    Route::match(['post', 'delete'], '/order/{id}/delete', 'destroyOrder');
    Route::delete('/sales/order/{id}', 'destroyOrder');
    Route::match(['post', 'delete'], '/sales/order/{id}/delete', 'destroyOrder');
    Route::post('/company',      'storeCompany');
    Route::post('/sales/company', 'storeCompany');
    Route::post('/company/{id}', 'updateCompany');
    Route::post('/sales/company/{id}', 'updateCompany');
    Route::delete('/company/{id}', 'destroyCompany');
    Route::delete('/sales/company/{id}', 'destroyCompany');
    Route::post('/transport',    'storeTransporter');
    Route::post('/sales/transport', 'storeTransporter');
    Route::post('/transport/{id}', 'updateTransporter');
    Route::post('/sales/transport/{id}', 'updateTransporter');
    Route::delete('/transport/{id}', 'destroyTransporter');
    Route::delete('/sales/transport/{id}', 'destroyTransporter');
    Route::get('/history',       'history')->name($slug.'.history');
    Route::get('/profile',       'profile')->name($slug.'.profile');
    Route::get('/download-lr/{id}', [\App\Http\Controllers\DispatchController::class, 'downloadLR'])->name($slug.'.download_lr');
    Route::get('/sales/download-lr/{id}', [\App\Http\Controllers\DispatchController::class, 'downloadLR']);
    Route::get('/dispatch/download-lr/{id}', [\App\Http\Controllers\DispatchController::class, 'downloadLR']);
    Route::get('/download-multiple-lr', [\App\Http\Controllers\DispatchController::class, 'downloadMultipleLR'])->name($slug.'.download_multiple_lr');
    Route::get('/sales/download-multiple-lr', [\App\Http\Controllers\DispatchController::class, 'downloadMultipleLR']);
    Route::get('/dispatch/download-multiple-lr', [\App\Http\Controllers\DispatchController::class, 'downloadMultipleLR']);
    Route::get('/order/pdf/{id}', [HistoryPdfController::class, 'salesOrderPdf'])->name($slug.'.order.pdf');
    Route::get('/sales/order/pdf/{id}', [HistoryPdfController::class, 'salesOrderPdf']);
    Route::get('/pdf/{id}', [HistoryPdfController::class, 'salesOrderPdf']);
    Route::get('/dispatch/pdf/{id}', [HistoryPdfController::class, 'dispatchNotePdf']);
    });
}

// === DISPATCH ROUTES ===
foreach ($roleSlugs['DISPATCH'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:DISPATCH,SUB_ADMIN,MULTI_USER,STOCK_MANAGER')->controller(DispatchController::class)->group(function () use ($slug) {

    Route::get('/',         fn() => redirect("/{$slug}/home"));
    Route::get('/home',     'home')->name($slug.'.home');
    Route::get('/action',   'action')->name($slug.'.action');
    Route::post('/action',  'storeDispatch');
    Route::get('/order-details/{id}', 'getOrderDetails');
    Route::get('/dispatch/order-details/{id}', 'getOrderDetails');
    Route::get('/api/dispatch/order-details/{id}', 'getOrderDetails');
    Route::post('/update-lr', 'updateLR');
    Route::post('/dispatch/update-lr', 'updateLR');
    Route::post('/revert/{id}', 'revertDispatch');
    Route::post('/dispatch/revert/{id}', 'revertDispatch');
    Route::post('/update/{id}', 'updateDispatch');
    Route::post('/dispatch/update/{id}', 'updateDispatch');
    Route::get('/download-lr/{id}', 'downloadLR')->name($slug.'.download_lr');
    Route::get('/dispatch/download-lr/{id}', 'downloadLR');
    Route::get('/download-multiple-lr', 'downloadMultipleLR')->name($slug.'.download_multiple_lr');
    Route::post('/download-multiple-lr', 'downloadMultipleLR');
    Route::get('/dispatch/download-multiple-lr', 'downloadMultipleLR');
    Route::post('/dispatch/download-multiple-lr', 'downloadMultipleLR');
    Route::get('/history',  'history')->name($slug.'.history');
    Route::get('/history/pdf', fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/report',   'report')->name($slug.'.report');
    Route::get('/report/pdf', fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/profile',  'profile')->name($slug.'.profile');
    Route::get('/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'dispatchNotePdf'])->name($slug.'.pdf');
    Route::get('/dispatch/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/order/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'salesOrderPdf']);
    Route::get('/sales/order/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'salesOrderPdf']);
    Route::get('/dispatch/order/pdf/{id}', [\App\Http\Controllers\HistoryPdfController::class, 'salesOrderPdf']);
    });
}

// === CASHIER ROUTES ===
foreach ($roleSlugs['CASHIER'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:ADMIN,CASHIER,SUB_ADMIN,MULTI_USER,STOCK_MANAGER')->controller(CashierController::class)->group(function () use ($slug) {

    Route::get('/',                    fn() => redirect("/{$slug}/home"));
    Route::get('/home',                'home')->name($slug.'.home');
    Route::get('/action',              'action')->name($slug.'.action');
    Route::post('/action',             'storeTransaction');
    Route::get('/history',             'history')->name($slug.'.history');
    Route::get('/history/pdf',         'downloadPdf')->name($slug.'.pdf');
    Route::get('/ledger',              'ledger')->name($slug.'.ledger');
    Route::get('/profile',             'profile')->name($slug.'.profile');
    // Bill management
    Route::post('/bill/upload',        'uploadBill')->name($slug.'.bill.upload');
    Route::get('/bill/{id}/view',       'viewBill')->name($slug.'.bill.view');
    Route::get('/categories',          [\App\Http\Controllers\AdminController::class, 'categories'])->name($slug.'.categories');
    Route::post('/categories',         [\App\Http\Controllers\AdminController::class, 'storeCategory']);
    Route::post('/categories/toggle',  [\App\Http\Controllers\AdminController::class, 'toggleCategoryStatus']);
    Route::delete('/categories/{id}',  [\App\Http\Controllers\AdminController::class, 'destroyCategory']);
    Route::delete('/bill/{id}',        'destroyBill')->name($slug.'.bill.destroy');
    // Transaction management
    Route::put('/action/{id}',         'updateTransaction')->name($slug.'.action.update');
    Route::delete('/action/{id}',      'destroyTransaction')->name($slug.'.action.destroy');
    // Products, Grades, Locations (if permissioned for Cashier)
    Route::get('/products',           [\App\Http\Controllers\AdminController::class, 'products'])->name($slug.'.products');
    Route::get('/products/pdf',       [\App\Http\Controllers\AdminController::class, 'productsPdf'])->name($slug.'.products.pdf');
    Route::post('/products',          [\App\Http\Controllers\AdminController::class, 'storeProduct']);
    Route::post('/products/toggle/{id}', [\App\Http\Controllers\AdminController::class, 'toggleProductStatus']);
    Route::delete('/products/{id}',   [\App\Http\Controllers\AdminController::class, 'destroyProduct']);
    Route::get('/grades',             [\App\Http\Controllers\AdminController::class, 'grades'])->name($slug.'.grades');
    Route::post('/grades',            [\App\Http\Controllers\AdminController::class, 'storeGrade']);
    Route::delete('/grades/{id}',     [\App\Http\Controllers\AdminController::class, 'destroyGrade']);
    Route::get('/locations',          [\App\Http\Controllers\AdminController::class, 'locations'])->name($slug.'.locations');
    Route::post('/locations',         [\App\Http\Controllers\AdminController::class, 'storeLocationApi']);
    Route::delete('/locations/{id}',  [\App\Http\Controllers\AdminController::class, 'destroyLocationApi']);
    Route::get('/stock',              [\App\Http\Controllers\AdminController::class, 'stock'])->name($slug.'.stock');
    });
}

// === STOCK MANAGER ROUTES ===
foreach ($roleSlugs['STOCK_MANAGER'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:STOCK_MANAGER,SUB_ADMIN,MULTI_USER,ADMIN')->controller(\App\Http\Controllers\StockManagerController::class)->group(function () use ($slug) {
        Route::get('/',            fn() => redirect("/{$slug}/home"));
        Route::get('/home',        'home')->name($slug.'.home');
        Route::get('/action',      'action')->name($slug.'.action');
        Route::post('/action',     'storeInward')->name($slug.'.action.store');
        Route::post('/outward',    'storeOutward')->name($slug.'.action.outward');
        Route::get('/stock-manager/action',   'action');
        Route::post('/stock-manager/action',  'storeInward');
        Route::post('/stock-manager/outward', 'storeOutward');
        Route::get('/stock_manager/action',   'action');
        Route::post('/stock_manager/action',  'storeInward');
        Route::post('/stock_manager/outward', 'storeOutward');
        Route::get('/stock',       'stock')->name($slug.'.stock');
        Route::get('/admin/stock', [\App\Http\Controllers\AdminController::class, 'stock'])->name($slug.'.admin.stock');
        Route::post('/stock/pdf',  [\App\Http\Controllers\AdminController::class, 'downloadStockPdf'])->name($slug.'.stock.pdf');
        Route::match(['get', 'post'], '/stock/csv', [\App\Http\Controllers\AdminController::class, 'downloadStockCsv'])->name($slug.'.stock.csv');
        Route::get('/stock/live',   [\App\Http\Controllers\AdminController::class, 'liveStockApi'])->name($slug.'.stock.live');
        Route::post('/stock/limit', [\App\Http\Controllers\AdminController::class, 'setStockLimit'])->name($slug.'.stock.limit');
        Route::post('/stock/adjust', [\App\Http\Controllers\AdminController::class, 'adjustStock'])->name($slug.'.stock.adjust');
        Route::post('/stock/delete', [\App\Http\Controllers\AdminController::class, 'deleteStock'])->name($slug.'.stock.delete');
        Route::get('/po',          'po')->name($slug.'.po');
        Route::post('/po',         'storePO')->name($slug.'.po.store');
        Route::post('/po/receive', 'receivePO')->name($slug.'.po.receive');
        Route::post('/po/{id}',    'updatePO')->name($slug.'.po.update');
        Route::delete('/po/{id}',  'destroyPO')->name($slug.'.po.destroy');
        Route::get('/history',          'history')->name($slug.'.history');
        Route::delete('/history/{id}',  'destroyHistory')->name($slug.'.history.destroy');
        Route::post('/history/clear',   'clearHistory')->name($slug.'.history.clear');
        Route::post('/stock/note/{id}', 'updateNote')->name($slug.'.stock.note.update');
        Route::get('/profile',     'profile')->name($slug.'.profile');
        Route::get('/users',       [AdminController::class, 'users'])->name($slug.'.users');
        Route::post('/users',      [AdminController::class, 'storeUser']);
        Route::post('/users/toggle', [AdminController::class, 'toggleUserStatus']);
        Route::delete('/users/{id}', [AdminController::class, 'destroyUser']);
        Route::post('/branches/rename', [AdminController::class, 'renameBranch']);

        // Additional permissioned routes (Products, Grades, Locations, Categories, Dispatch Activity, Cashier Overview)
        Route::get('/products',           [AdminController::class, 'products'])->name($slug.'.products');
        Route::get('/products/pdf',       [AdminController::class, 'productsPdf'])->name($slug.'.products.pdf');
        Route::post('/products',          [AdminController::class, 'storeProduct']);
        Route::post('/products/toggle/{id}', [AdminController::class, 'toggleProductStatus']);
        Route::delete('/products/{id}',   [AdminController::class, 'destroyProduct']);
        Route::get('/grades',             [AdminController::class, 'grades'])->name($slug.'.grades');
        Route::post('/grades',            [AdminController::class, 'storeGrade']);
        Route::delete('/grades/{id}',     [AdminController::class, 'destroyGrade']);
        Route::get('/locations',          [AdminController::class, 'locations'])->name($slug.'.locations');
        Route::post('/locations',         [AdminController::class, 'storeLocationApi']);
        Route::delete('/locations/{id}',  [AdminController::class, 'destroyLocationApi']);
        Route::get('/categories',         [AdminController::class, 'categories'])->name($slug.'.categories');
        Route::post('/categories',        [AdminController::class, 'storeCategory']);
        Route::post('/categories/toggle', [AdminController::class, 'toggleCategoryStatus']);
        Route::delete('/categories/{id}',    [AdminController::class, 'destroyCategory']);
        Route::get('/dispatch-activity',     [AdminController::class, 'dispatchActivity'])->name($slug.'.dispatch.activity');
        Route::match(['get', 'post'], '/dispatch-activity/pdf', [AdminController::class, 'dispatchActivityPdf'])->name($slug.'.dispatch.pdf');
        Route::get('/cashier-overview',       [AdminController::class, 'cashierOverview'])->name($slug.'.cashier_overview');
        Route::match(['get', 'post'], '/cashier-overview/pdf',   [AdminController::class, 'overviewPdf'])->name($slug.'.cashier_overview.pdf');
    });
}

// === ADMIN / SUB_ADMIN / MULTI_USER ROUTES ===
$adminSlugs = array_merge(
    $roleSlugs['ADMIN'] ?? [],
    $roleSlugs['SUB_ADMIN'] ?? [],
    $roleSlugs['MULTI_USER'] ?? []
);
foreach ($adminSlugs as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:ADMIN,SUB_ADMIN,MULTI_USER')->controller(AdminController::class)->group(function () use ($slug, $roleSlugs) {

    Route::get('/',                   fn() => redirect("/{$slug}/home"));
    Route::get('/dashboard',          'dashboard')->name($slug.'.dashboard');
    $isSubAdminSlug = in_array($slug, $roleSlugs['SUB_ADMIN'] ?? [])
        || in_array($slug, $roleSlugs['MULTI_USER'] ?? [])
        || str_starts_with($slug, 'sub_admin')
        || str_starts_with($slug, 'multi_user');
    if ($isSubAdminSlug) {
        Route::get('/home',           [\App\Http\Controllers\StockManagerController::class, 'home'])->name($slug.'.home');
    } else {
        Route::get('/home',           'dashboard')->name($slug.'.home');
    }
    Route::get('/users',              'users')->name($slug.'.users');
    Route::post('/users',             'storeUser');
    Route::post('/users/toggle',      'toggleUserStatus');
    Route::post('/branches/rename',   'renameBranch');

    // Locations admin management
    Route::get('/locations',          'locations')->name($slug.'.locations');
    Route::post('/locations',         'storeLocationApi');
    Route::delete('/locations/{id}',  'destroyLocationApi');
    Route::delete('/users/{id}',      'destroyUser');
    Route::get('/products',           'products')->name($slug.'.products');
    Route::get('/products/pdf',       'productsPdf')->name($slug.'.products.pdf');
    Route::post('/products',          'storeProduct');
    Route::post('/products/toggle/{id}', 'toggleProductStatus');
    Route::delete('/products/{id}',   'destroyProduct');
    Route::get('/stock',              'stock')->name($slug.'.stock');
    Route::post('/stock/adjust',      'adjustStock');
    Route::post('/stock/limit',       'setStockLimit');
    Route::post('/stock/rate',        'updateProductRate');
    Route::post('/stock/clear',       'clearStock')->name($slug.'.stock.clear');
    Route::post('/admin/stock/clear', 'clearStock')->name($slug.'.admin.stock.clear');
    Route::post('/stock/pdf',         'downloadStockPdf')->name($slug.'.stock.pdf');
    Route::match(['get', 'post'], '/stock/csv', 'downloadStockCsv')->name($slug.'.stock.csv');
    Route::post('/stock/note/{id}',   'updateStockNote')->name($slug.'.stock.note.update');
    Route::get('/po',                 'po')->name($slug.'.po');
    Route::post('/po/approve',        'approvePO');
    Route::post('/po/order',          'orderPO');
    Route::post('/po/reject',         'rejectPO');
    Route::post('/po/receive',        'receivePO');
    Route::delete('/po/{id}',         'destroyPO');
    Route::get('/logs',               'logs')->name($slug.'.logs');
    Route::post('/logs/clear',        'clearLogs')->name($slug.'.logs.clear');
    Route::get('/cashier-logs',       'cashierActivityLogs')->name($slug.'.cashier.logs');
    Route::get('/grades',             'grades')->name($slug.'.grades');
    Route::post('/grades',            'storeGrade');
    Route::delete('/grades/{id}',     'destroyGrade');
    Route::get('/notifications',             'notificationHistory')->name($slug.'.notifications');
    Route::match(['delete', 'post'], '/notifications/clear', 'clearNotifications')->name($slug.'.notifications.clear');
    Route::match(['delete', 'post'], '/notifications/{id}',  'destroyNotification')->name($slug.'.notifications.destroy');

    // Categories (Cashier expense categories)
    Route::get('/categories',        'categories')->name($slug.'.categories');
    Route::post('/categories',       'storeCategory');
    Route::post('/categories/toggle','toggleCategoryStatus');
    Route::delete('/categories/{id}','destroyCategory');

    // Dispatch Activity
    Route::get('/dispatch-activity', 'dispatchActivity')->name($slug.'.dispatch.activity');
    Route::match(['get', 'post'], '/dispatch-activity/pdf', 'dispatchActivityPdf')->name($slug.'.dispatch.pdf');
    Route::post('/dispatch/update-lr', [DispatchController::class, 'updateLR']);
    Route::post('/update-lr',          [DispatchController::class, 'updateLR']);

    // ── CASHIER OVERVIEW ───────────────────────────────────────────────────
    Route::get('/cashier-overview',   'cashierOverview')->name($slug.'.cashier_overview');
    Route::match(['get', 'post'], '/cashier-overview/pdf', 'overviewPdf')->name($slug.'.cashier_overview.pdf');

    // ── BUILT-IN COMPANY VAULT (Admin 1-Page Vault Management + 6-Page Portal) ──
    Route::get('/vault-management',                      [VaultHubController::class, 'adminManagement'])->name($slug.'.vault_management');
    Route::get('/company-vault',                         fn () => redirect("/{$slug}/vault-management"))->name($slug.'.company_vault');
    Route::get('/vault-hub',                             fn () => redirect("/{$slug}/vault-hub/home"));
    Route::get('/vault-hub/home',                        [VaultHubController::class, 'home'])->name($slug.'.vault_hub.home');
    Route::get('/vault-hub/dashboard',                   [VaultHubController::class, 'home'])->name($slug.'.vault_hub.dashboard');
    Route::get('/vault-hub/certificates',                [VaultHubController::class, 'certificates'])->name($slug.'.vault_hub.certificates');
    Route::get('/vault-hub/insurance',                   [VaultHubController::class, 'insurance'])->name($slug.'.vault_hub.insurance');
    Route::get('/vault-hub/other-documents',             [VaultHubController::class, 'otherDocuments'])->name($slug.'.vault_hub.other_documents');
    Route::get('/vault-hub/notifications',               [VaultHubController::class, 'notifications'])->name($slug.'.vault_hub.notifications');
    Route::post('/vault-hub/notifications/{id}/read',    [VaultHubController::class, 'markNotificationRead'])->name($slug.'.vault_hub.notifications.read');
    Route::post('/vault-hub/notifications/read-all',     [VaultHubController::class, 'markAllNotificationsRead'])->name($slug.'.vault_hub.notifications.read_all');
    Route::get('/vault-hub/activity-log',                [VaultHubController::class, 'activityLog'])->name($slug.'.vault_hub.activity_log');
    Route::post('/vault-hub/upload',                     [VaultHubController::class, 'storeDocument'])->name($slug.'.vault_hub.upload');
    Route::post('/vault-hub/action',                     [VaultHubController::class, 'storeDocument'])->name($slug.'.vault_hub.action.store');
    Route::post('/vault-hub/document',                   [VaultHubController::class, 'storeDocument']);
    Route::get('/vault-hub/document/{id}',               [VaultHubController::class, 'showDocument'])->name($slug.'.vault_hub.document.show');
    Route::post('/vault-hub/document/{id}/version',      [VaultHubController::class, 'updateVersion'])->name($slug.'.vault_hub.document.version');
    Route::post('/vault-hub/document/{id}/edit',         [VaultHubController::class, 'editDocument'])->name($slug.'.vault_hub.document.edit');
    Route::post('/vault-hub/document/{id}/media',        [VaultHubController::class, 'addMedia'])->name($slug.'.vault_hub.document.media');
    Route::post('/vault-hub/document/{id}',              [VaultHubController::class, 'updateVersion'])->name($slug.'.vault_hub.document.update');
    Route::post('/vault-hub/document/{id}/renew',        [VaultHubController::class, 'renewDocument'])->name($slug.'.vault_hub.document.renew');
    Route::post('/vault-hub/document/{id}/stop',         [VaultHubController::class, 'stopDocument'])->name($slug.'.vault_hub.document.stop');
    Route::post('/vault-hub/document/{id}/resume',       [VaultHubController::class, 'resumeDocument'])->name($slug.'.vault_hub.document.resume');
    Route::delete('/vault-hub/document/{id}',            [VaultHubController::class, 'destroyDocument'])->name($slug.'.vault_hub.document.destroy');
    Route::get('/vault-hub/document/{id}/file',          [VaultHubController::class, 'streamFile'])->name($slug.'.vault_hub.document.file');
    Route::get('/vault-hub/version/{id}/file',           [VaultHubController::class, 'streamVersionFile'])->name($slug.'.vault_hub.version.file');
    Route::get('/vault-hub/file/{id}',                   [VaultHubController::class, 'streamAttachmentFile'])->name($slug.'.vault_hub.file.stream');
    Route::get('/vault-hub/renewal/{id}/file',           [VaultHubController::class, 'streamRenewalFile'])->name($slug.'.vault_hub.renewal.file');
    Route::get('/vault-hub/documents',                   [VaultHubController::class, 'documents'])->name($slug.'.vault_hub.documents');
    Route::get('/vault-hub/reminders',                   [VaultHubController::class, 'reminders'])->name($slug.'.vault_hub.reminders');
    Route::post('/vault-hub/reminders/send',             [VaultHubController::class, 'sendDueReminders'])->name($slug.'.vault_hub.reminders.send');
    Route::get('/cashier-logs',       'cashierActivityLogs')->name($slug.'.cashier.logs');

    // Admin Attendance sub-pages (read + full access)

    Route::get('/attendance/dashboard',   [AttendanceController::class, 'home'])->name($slug.'.attendance.dashboard');
    Route::get('/attendance/departments', [AttendanceController::class, 'departments'])->name($slug.'.attendance.departments');
    Route::post('/attendance/departments',[AttendanceController::class, 'storeDepartment']);
    Route::post('/attendance/departments/{id}/toggle-status', [AttendanceController::class, 'toggleDepartmentStatus'])->name($slug.'.attendance.departments.toggle_status');
    Route::delete('/attendance/departments/{id}', [AttendanceController::class, 'destroyDepartment']);
    Route::get('/attendance/workers',     [AttendanceController::class, 'workers'])->name($slug.'.attendance.workers');
    Route::post('/attendance/workers',    [AttendanceController::class, 'storeWorker']);
    Route::post('/attendance/workers/{id}/toggle-status', [AttendanceController::class, 'toggleWorkerStatus'])->name($slug.'.attendance.workers.toggle_status');
    Route::delete('/attendance/workers/{id}', [AttendanceController::class, 'destroyWorker']);
    Route::get('/attendance/daily',       [AttendanceController::class, 'daily'])->name($slug.'.attendance.daily');
    Route::post('/attendance/daily',      [AttendanceController::class, 'storeDailyAttendance']);
    Route::get('/attendance/daily/pdf',   [AttendanceController::class, 'downloadDailyPdf'])->name($slug.'.attendance.daily.pdf');
    Route::match(['delete', 'post'], '/attendance/daily/delete', [AttendanceController::class, 'destroyAttendanceDate'])->name($slug.'.attendance.daily.delete');
    Route::post('/attendance/clear',      [AttendanceController::class, 'clearAttendanceData'])->name($slug.'.attendance.clear');
    Route::get('/attendance/reports',     [AttendanceController::class, 'reports'])->name($slug.'.attendance.reports');
    Route::get('/attendance/reports/summary/pdf', [AttendanceController::class, 'monthlySummaryPdf'])->name($slug.'.attendance.reports.summary.pdf');
    Route::get('/attendance/reports/all-sheets/pdf', [AttendanceController::class, 'allWorkerMonthlySalaryPdf'])->name($slug.'.attendance.reports.all-sheets.pdf');
    Route::get('/attendance/reports/worker/{id}', [AttendanceController::class, 'workerReport'])->name($slug.'.attendance.reports.worker');
    Route::post('/attendance/reports/worker/{id}/adjust', [AttendanceController::class, 'updateMonthlyAdjustment'])->name($slug.'.attendance.reports.worker.adjust');
    Route::post('/attendance/reports/worker/{id}/toggle-paid', [AttendanceController::class, 'togglePaymentStatus'])->name($slug.'.attendance.reports.worker.toggle-paid');
    Route::get('/attendance/reports/worker/{id}/pdf', [AttendanceController::class, 'workerMonthlySalaryPdf'])->name($slug.'.attendance.reports.worker.pdf');

    Route::get('/attendance/history',     [AttendanceController::class, 'reports'])->name($slug.'.attendance.history');
    Route::get('/attendance/history/all-sheets/pdf', [AttendanceController::class, 'allWorkerMonthlySalaryPdf'])->name($slug.'.attendance.history.all-sheets.pdf');
    Route::get('/attendance/history/worker/{id}', [AttendanceController::class, 'workerReport'])->name($slug.'.attendance.history.worker');
    Route::post('/attendance/history/worker/{id}/adjust', [AttendanceController::class, 'updateMonthlyAdjustment'])->name($slug.'.attendance.history.worker.adjust');
    Route::post('/attendance/history/worker/{id}/toggle-paid', [AttendanceController::class, 'togglePaymentStatus'])->name($slug.'.attendance.history.worker.toggle-paid');
    Route::get('/attendance/history/worker/{id}/pdf', [AttendanceController::class, 'workerMonthlySalaryPdf'])->name($slug.'.attendance.history.worker.pdf');
    Route::get('/cashier/action',        [CashierController::class, 'action'])->name($slug.'.cashier.action');
    Route::post('/cashier/action',       [CashierController::class, 'storeTransaction']);
    Route::put('/cashier/action/{id}',   [CashierController::class, 'updateTransaction'])->name($slug.'.cashier.action.update');
    Route::delete('/cashier/action/{id}',[CashierController::class, 'destroyTransaction'])->name($slug.'.cashier.action.destroy');
    Route::put('/action/{id}',           [CashierController::class, 'updateTransaction']);
    Route::delete('/action/{id}',        [CashierController::class, 'destroyTransaction']);
    Route::get('/cashier/history',       [CashierController::class, 'history'])->name($slug.'.cashier.history');
    Route::get('/cashier/history/pdf',   [CashierController::class, 'downloadPdf'])->name($slug.'.cashier.history.pdf');
    Route::get('/cashier/ledger',        [CashierController::class, 'ledger'])->name($slug.'.cashier.ledger');
    Route::get('/cashier/categories',    'categories')->name($slug.'.cashier.categories');
    Route::post('/cashier/categories',   'storeCategory');
    Route::post('/cashier/categories/toggle', 'toggleCategoryStatus');
    Route::delete('/cashier/categories/{id}', 'destroyCategory');
    Route::post('/cashier/ledger/clear', [CashierController::class, 'clearLedger'])->name($slug.'.cashier.ledger.clear');
    Route::post('/cashier/history/clear',[CashierController::class, 'clearLedger'])->name($slug.'.cashier.history.clear');
    Route::delete('/bill/{id}',          [CashierController::class, 'destroyBill'])->name($slug.'.bill.destroy');
    Route::post('/bill/upload',          [CashierController::class, 'uploadBill'])->name($slug.'.bill.upload');

    Route::get('/sales/home',            [SalesController::class, 'home'])->name($slug.'.sales.home');
    Route::get('/sales/action',          [SalesController::class, 'action'])->name($slug.'.sales.action');
    Route::post('/sales/action',         [SalesController::class, 'storeOrder']);
    Route::post('/sales/order',          [SalesController::class, 'storeOrder']);
    Route::post('/sales/order/{id}',     [SalesController::class, 'updateOrder']);
    Route::post('/order/{id}',           [SalesController::class, 'updateOrder']);
    Route::post('/sales/order/{id}/cancel', [SalesController::class, 'cancelOrder']);
    Route::post('/order/{id}/cancel',    [SalesController::class, 'cancelOrder']);
    Route::delete('/sales/order/{id}',   [SalesController::class, 'destroyOrder']);
    Route::match(['post', 'delete'], '/sales/order/{id}/delete', [SalesController::class, 'destroyOrder']);
    Route::delete('/order/{id}',         [SalesController::class, 'destroyOrder']);
    Route::match(['post', 'delete'], '/order/{id}/delete',    [SalesController::class, 'destroyOrder']);
    Route::post('/sales/company',        [SalesController::class, 'storeCompany']);
    Route::post('/sales/company/{id}',   [SalesController::class, 'updateCompany']);
    Route::delete('/sales/company/{id}', [SalesController::class, 'destroyCompany']);
    Route::delete('/company/{id}',       [SalesController::class, 'destroyCompany']);
    Route::post('/sales/transport',      [SalesController::class, 'storeTransporter']);
    Route::post('/sales/transport/{id}', [SalesController::class, 'updateTransporter']);
    Route::delete('/sales/transport/{id}', [SalesController::class, 'destroyTransporter']);
    Route::delete('/transport/{id}',     [SalesController::class, 'destroyTransporter']);
    Route::get('/sales/history',         [SalesController::class, 'history'])->name($slug.'.sales.history');
    Route::post('/sales/history/clear',  [SalesController::class, 'clearHistory'])->name($slug.'.sales.history.clear');
    Route::get('/sales/download-lr/{id}', [DispatchController::class, 'downloadLR'])->name($slug.'.sales.download_lr');
    Route::get('/sales/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR'])->name($slug.'.sales.download_multiple_lr');
    Route::get('/sales/order/pdf/{id}',  [HistoryPdfController::class, 'salesOrderPdf'])->name($slug.'.sales.order.pdf');
    Route::get('/order/pdf/{id}',        [HistoryPdfController::class, 'salesOrderPdf']);

    Route::get('/dispatch/home',         [DispatchController::class, 'home'])->name($slug.'.dispatch.home');
    Route::get('/dispatch/action',       [DispatchController::class, 'action'])->name($slug.'.dispatch.action');
    Route::post('/dispatch/action',      [DispatchController::class, 'storeDispatch']);
    Route::get('/dispatch/order-details/{id}', [DispatchController::class, 'getOrderDetails']);
    Route::get('/dispatch/history',      [DispatchController::class, 'history'])->name($slug.'.dispatch.history');
    Route::post('/dispatch/history/clear', [DispatchController::class, 'clearHistory'])->name($slug.'.dispatch.history.clear');
    Route::post('/dispatch/update/{id}', [DispatchController::class, 'updateDispatch']);
    Route::post('/dispatch/revert/{id}', [DispatchController::class, 'revertDispatch']);
    Route::post('/dispatch/update-lr',   [DispatchController::class, 'updateLR']);
    Route::post('/update-lr',            [DispatchController::class, 'updateLR']);
    Route::post('/dispatch/auto-recover-lr', [DispatchController::class, 'autoRecoverLrs']);
    Route::post('/auto-recover-lr',      [DispatchController::class, 'autoRecoverLrs']);
    Route::get('/dispatch/view-lr/{id}',     [DispatchController::class, 'viewLR'])->name($slug.'.dispatch.view_lr');
    Route::get('/view-lr/{id}',              [DispatchController::class, 'viewLR']);
    Route::get('/dispatch/download-lr/{id}', [DispatchController::class, 'downloadLR'])->name($slug.'.dispatch.download_lr');
    Route::get('/download-lr/{id}',          [DispatchController::class, 'downloadLR']);
    Route::get('/dispatch/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR'])->name($slug.'.dispatch.download_multiple_lr');
    Route::post('/dispatch/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::get('/download-multiple-lr',          [DispatchController::class, 'downloadMultipleLR']);
    Route::post('/download-multiple-lr',         [DispatchController::class, 'downloadMultipleLR']);
    Route::get('/dispatch/report',       [DispatchController::class, 'report'])->name($slug.'.dispatch.report');
    Route::get('/dispatch/report/pdf',   fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'))->name($slug.'.dispatch.report.pdf');
    Route::get('/dispatch/history/pdf',  fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'))->name($slug.'.dispatch.history.pdf');
    Route::get('/history/dispatch/pdf',  fn(\Illuminate\Http\Request $r) => app(\App\Http\Controllers\HistoryPdfController::class)->download($r, 'DISPATCH'));
    Route::get('/dispatch/order/pdf/{id}', [HistoryPdfController::class, 'salesOrderPdf']);
    Route::get('/dispatch/pdf/{id}',     [HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/pdf/{id}',              [HistoryPdfController::class, 'dispatchNotePdf'])->name($slug.'.pdf');

    // Stock Manager routes for Admin & Sub-Admin (direct and sub-panel aliases)
    Route::get('/action',                [\App\Http\Controllers\StockManagerController::class, 'action'])->name($slug.'.action');
    Route::post('/action',               [\App\Http\Controllers\StockManagerController::class, 'storeInward'])->name($slug.'.action.store');
    Route::post('/outward',              [\App\Http\Controllers\StockManagerController::class, 'storeOutward'])->name($slug.'.action.outward');
    Route::get('/history',               [\App\Http\Controllers\StockManagerController::class, 'history']);
    Route::delete('/history/{id}',       [\App\Http\Controllers\StockManagerController::class, 'destroyHistory'])->name($slug.'.history.destroy');
    Route::post('/history/clear',        [\App\Http\Controllers\StockManagerController::class, 'clearHistory'])->name($slug.'.history.clear');
    Route::post('/po',                   [\App\Http\Controllers\StockManagerController::class, 'storePO']);
    Route::post('/po/{id}',              [\App\Http\Controllers\StockManagerController::class, 'updatePO']);

    Route::get('/stock-manager/home',    [\App\Http\Controllers\StockManagerController::class, 'home'])->name($slug.'.stock_manager.home');
    Route::get('/stock-manager/action',  [\App\Http\Controllers\StockManagerController::class, 'action'])->name($slug.'.stock_manager.action');
    Route::post('/stock-manager/action', [\App\Http\Controllers\StockManagerController::class, 'storeInward']);
    Route::post('/stock-manager/outward',[\App\Http\Controllers\StockManagerController::class, 'storeOutward']);
    Route::get('/stock-manager/stock',   [\App\Http\Controllers\StockManagerController::class, 'stock'])->name($slug.'.stock_manager.stock');
    Route::get('/stock-manager/stock/live', [AdminController::class, 'liveStockApi']);
    Route::post('/stock-manager/stock/adjust', [AdminController::class, 'adjustStock']);
    Route::post('/stock-manager/stock/delete', [AdminController::class, 'deleteStock']);
    Route::post('/stock-manager/stock/bulk-add', [AdminController::class, 'bulkAddStock']);
    Route::post('/stock-manager/stock/limit', [AdminController::class, 'setStockLimit']);
    Route::post('/stock-manager/stock/rate', [AdminController::class, 'updateProductRate']);
    Route::post('/stock-manager/stock/note/{id}', [\App\Http\Controllers\StockManagerController::class, 'updateNote']);
    Route::post('/stock-manager/stock/clear', [AdminController::class, 'clearStock']);
    Route::post('/stock-manager/stock/pdf', [AdminController::class, 'downloadStockPdf'])->name($slug.'.stock_manager.stock.pdf');
    Route::match(['get', 'post'], '/stock-manager/stock/csv', [AdminController::class, 'downloadStockCsv'])->name($slug.'.stock_manager.stock.csv');
    Route::get('/stock-manager/po',      [\App\Http\Controllers\StockManagerController::class, 'po'])->name($slug.'.stock_manager.po');
    Route::post('/stock-manager/po',     [\App\Http\Controllers\StockManagerController::class, 'storePO']);
    Route::post('/stock-manager/po/receive', [\App\Http\Controllers\StockManagerController::class, 'receivePO']);
    Route::post('/stock-manager/po/{id}',[\App\Http\Controllers\StockManagerController::class, 'updatePO']);
    Route::delete('/stock-manager/po/{id}', [\App\Http\Controllers\StockManagerController::class, 'destroyPO']);
    Route::get('/stock-manager/history', [\App\Http\Controllers\StockManagerController::class, 'history'])->name($slug.'.stock_manager.history');
    Route::delete('/stock-manager/history/{id}', [\App\Http\Controllers\StockManagerController::class, 'destroyHistory']);
    Route::post('/stock-manager/history/clear',   [\App\Http\Controllers\StockManagerController::class, 'clearHistory']);
    Route::get('/stock-manager/products', [AdminController::class, 'products'])->name($slug.'.stock_manager.products');
    Route::get('/stock-manager/products/pdf', [AdminController::class, 'productsPdf']);
    Route::post('/stock-manager/products', [AdminController::class, 'storeProduct']);
    Route::post('/stock-manager/products/toggle/{id}', [AdminController::class, 'toggleProductStatus']);
    Route::delete('/stock-manager/products/{id}', [AdminController::class, 'destroyProduct']);
    Route::get('/stock-manager/grades',   [AdminController::class, 'grades'])->name($slug.'.stock_manager.grades');
    Route::post('/stock-manager/grades',  [AdminController::class, 'storeGrade']);
    Route::delete('/stock-manager/grades/{id}', [AdminController::class, 'destroyGrade']);
    Route::get('/stock-manager/locations',[AdminController::class, 'locations'])->name($slug.'.stock_manager.locations');
    Route::post('/stock-manager/locations', [AdminController::class, 'storeLocationApi']);
    Route::delete('/stock-manager/locations/{id}', [AdminController::class, 'destroyLocationApi']);

    // Underscore aliases for Stock Manager routes (/stock_manager/*)
    Route::get('/stock_manager/home',    [\App\Http\Controllers\StockManagerController::class, 'home']);
    Route::get('/stock_manager/action',  [\App\Http\Controllers\StockManagerController::class, 'action']);
    Route::post('/stock_manager/action', [\App\Http\Controllers\StockManagerController::class, 'storeInward']);
    Route::post('/stock_manager/outward',[\App\Http\Controllers\StockManagerController::class, 'storeOutward']);
    Route::get('/stock_manager/stock',   [\App\Http\Controllers\StockManagerController::class, 'stock']);
    Route::get('/stock_manager/stock/live', [AdminController::class, 'liveStockApi']);
    Route::post('/stock_manager/stock/adjust', [AdminController::class, 'adjustStock']);
    Route::post('/stock_manager/stock/delete', [AdminController::class, 'deleteStock']);
    Route::post('/stock_manager/stock/bulk-add', [AdminController::class, 'bulkAddStock']);
    Route::post('/stock_manager/stock/limit', [AdminController::class, 'setStockLimit']);
    Route::post('/stock_manager/stock/rate', [AdminController::class, 'updateProductRate']);
    Route::post('/stock_manager/stock/note/{id}', [\App\Http\Controllers\StockManagerController::class, 'updateNote']);
    Route::post('/stock_manager/stock/clear', [AdminController::class, 'clearStock']);
    Route::post('/stock_manager/stock/pdf', [AdminController::class, 'downloadStockPdf']);
    Route::match(['get', 'post'], '/stock_manager/stock/csv', [AdminController::class, 'downloadStockCsv']);
    Route::get('/stock_manager/po',      [\App\Http\Controllers\StockManagerController::class, 'po']);
    Route::post('/stock_manager/po',     [\App\Http\Controllers\StockManagerController::class, 'storePO']);
    Route::post('/stock_manager/po/receive', [\App\Http\Controllers\StockManagerController::class, 'receivePO']);
    Route::post('/stock_manager/po/{id}',[\App\Http\Controllers\StockManagerController::class, 'updatePO']);
    Route::delete('/stock_manager/po/{id}', [\App\Http\Controllers\StockManagerController::class, 'destroyPO']);
    Route::get('/stock_manager/history', [\App\Http\Controllers\StockManagerController::class, 'history']);
    Route::delete('/stock_manager/history/{id}', [\App\Http\Controllers\StockManagerController::class, 'destroyHistory']);
    Route::post('/stock_manager/history/clear',   [\App\Http\Controllers\StockManagerController::class, 'clearHistory']);
    Route::get('/stock_manager/products', [AdminController::class, 'products']);
    Route::get('/stock_manager/products/pdf', [AdminController::class, 'productsPdf']);
    Route::post('/stock_manager/products', [AdminController::class, 'storeProduct']);
    Route::post('/stock_manager/products/toggle/{id}', [AdminController::class, 'toggleProductStatus']);
    Route::delete('/stock_manager/products/{id}', [AdminController::class, 'destroyProduct']);
    Route::get('/stock_manager/grades',   [AdminController::class, 'grades']);
    Route::post('/stock_manager/grades',  [AdminController::class, 'storeGrade']);
    Route::delete('/stock_manager/grades/{id}', [AdminController::class, 'destroyGrade']);
    Route::get('/stock_manager/locations',[AdminController::class, 'locations']);
    Route::post('/stock_manager/locations', [AdminController::class, 'storeLocationApi']);
    Route::delete('/stock_manager/locations/{id}', [AdminController::class, 'destroyLocationApi']);
    });

    // Admin can also generate any cashier's PDF
    Route::get("/{$slug}/cashier/{userId}/pdf", [AdminController::class, 'downloadCashierPdf'])
        ->middleware('auth.role:ADMIN')
        ->name($slug.'.cashier.pdf');

    // Shared Bill View (Admin & Cashier)
    Route::get("/{$slug}/cashier/bill/{id}/view", [CashierController::class, 'viewBill'])
        ->middleware('auth.role:ADMIN,CASHIER,SUB_ADMIN,MULTI_USER')
        ->name($slug.'.cashier.bill.view');
    Route::get("/{$slug}/bill/{id}/view", [CashierController::class, 'viewBill'])
        ->middleware('auth.role:ADMIN,CASHIER,SUB_ADMIN,MULTI_USER')
        ->name($slug.'.bill.view');
}

// === ATTENDANCE ROUTES ===
foreach ($roleSlugs['ATTENDANCE'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:ATTENDANCE,SUB_ADMIN,MULTI_USER,STOCK_MANAGER,ADMIN')->controller(AttendanceController::class)->group(function () use ($slug) {

    Route::get('/',                   fn() => redirect("/{$slug}/dashboard"));
    Route::get('/home',               'home')->name($slug.'.home');
    Route::get('/departments',        'departments')->name($slug.'.departments');
    Route::post('/departments',       'storeDepartment');
    Route::post('/departments/{id}/toggle-status', 'toggleDepartmentStatus');
    Route::delete('/departments/{id}','destroyDepartment');

    Route::get('/workers',            'workers')->name($slug.'.workers');
    Route::post('/workers',           'storeWorker');
    Route::post('/workers/{id}/toggle-status', 'toggleWorkerStatus');
    Route::delete('/workers/{id}',    'destroyWorker');

    Route::get('/daily',              'daily')->name($slug.'.daily');
    Route::post('/daily',             'storeDailyAttendance');
    Route::get('/daily/pdf',          'downloadDailyPdf')->name($slug.'.daily.pdf');
    Route::get('/attendance/daily/pdf', 'downloadDailyPdf')->name($slug.'.attendance.daily.pdf');
    Route::match(['delete', 'post'], '/daily/delete', 'destroyAttendanceDate')->name($slug.'.daily.delete');
    Route::post('/clear',             'clearAttendanceData')->name($slug.'.clear');
    Route::get('/team',               'team')->name($slug.'.team');

    // JSON APIs for SPA views
    Route::get('/api/workers',        'workersJson');
    Route::get('/api/departments',    'departmentsJson');
    Route::get('/api/daily',          'dailyJson');

    Route::get('/reports',            'reports')->name($slug.'.reports');
    Route::get('/reports/summary/pdf', 'monthlySummaryPdf');
    Route::get('/reports/all-sheets/pdf',    'allWorkerMonthlySalaryPdf');
    Route::get('/reports/worker/{id}','workerReport');
    Route::post('/reports/worker/{id}/adjust','updateMonthlyAdjustment');
    Route::post('/reports/worker/{id}/toggle-paid','togglePaymentStatus');
    Route::get('/reports/worker/{id}/pdf','workerMonthlySalaryPdf');

    Route::get('/history',            'reports')->name($slug.'.history');
    Route::get('/history/all-sheets/pdf',    'allWorkerMonthlySalaryPdf');
    Route::get('/history/worker/{id}','workerReport');
    Route::post('/history/worker/{id}/adjust','updateMonthlyAdjustment');
    Route::post('/history/worker/{id}/toggle-paid','togglePaymentStatus');
    Route::get('/history/worker/{id}/pdf','workerMonthlySalaryPdf');

    // Standard mobile nav aliases
    Route::get('/action',             'daily')->name($slug.'.action');
    Route::post('/action',            'storeDailyAttendance');
    Route::get('/profile',            'profile')->name($slug.'.profile');
    });
}

// === VAULT HUB (COMPANY VAULT) ROUTES ===
foreach ($roleSlugs['VAULT_HUB'] ?? [] as $slug) {
    Route::prefix($slug)->group(function () use ($slug) {
        Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name($slug.'.logout');
    });

    Route::prefix($slug)->middleware('auth.role:VAULT_HUB,SUB_ADMIN,MULTI_USER,ADMIN')->controller(VaultHubController::class)->group(function () use ($slug) {
        Route::get('/',                           fn () => redirect("/{$slug}/home"));
        Route::get('/home',                       'home')->name($slug.'.home');
        Route::get('/dashboard',                  'home')->name($slug.'.dashboard');
        Route::get('/certificates',               'certificates')->name($slug.'.certificates');
        Route::get('/insurance',                  'insurance')->name($slug.'.insurance');
        Route::get('/other-documents',            'otherDocuments')->name($slug.'.other_documents');
        Route::get('/notifications',              'notifications')->name($slug.'.notifications');
        Route::post('/notifications/{id}/read',   'markNotificationRead')->name($slug.'.notifications.read');
        Route::post('/notifications/read-all',    'markAllNotificationsRead')->name($slug.'.notifications.read_all');
        Route::get('/activity-log',               'activityLog')->name($slug.'.activity_log');
        Route::post('/upload',                    'storeDocument')->name($slug.'.upload');
        Route::post('/action',                    'storeDocument')->name($slug.'.action.store');
        Route::post('/document',                  'storeDocument');
        Route::get('/document/{id}',              'showDocument')->name($slug.'.document.show');
        Route::post('/document/{id}/version',     'updateVersion')->name($slug.'.document.version');
        Route::post('/document/{id}/edit',        'editDocument')->name($slug.'.document.edit');
        Route::post('/document/{id}/media',       'addMedia')->name($slug.'.document.media');
        Route::post('/document/{id}',             'updateVersion')->name($slug.'.document.update');
        Route::post('/document/{id}/renew',       'renewDocument')->name($slug.'.document.renew');
        Route::post('/document/{id}/stop',        'stopDocument')->name($slug.'.document.stop');
        Route::post('/document/{id}/resume',      'resumeDocument')->name($slug.'.document.resume');
        Route::delete('/document/{id}',           'destroyDocument')->name($slug.'.document.destroy');
        Route::get('/document/{id}/file',         'streamFile')->name($slug.'.document.file');
        Route::get('/version/{id}/file',          'streamVersionFile')->name($slug.'.version.file');
        Route::get('/file/{id}',                  'streamAttachmentFile')->name($slug.'.file.stream');
        Route::get('/renewal/{id}/file',          'streamRenewalFile')->name($slug.'.renewal.file');
        Route::get('/documents',                  'documents')->name($slug.'.documents');
        Route::get('/reminders',                  'reminders')->name($slug.'.reminders');
        Route::post('/reminders/send',            'sendDueReminders')->name($slug.'.reminders.send');
    });
}

// ── Global Catch-all Bill View Routes ──────────────────────────────────────
Route::middleware('auth.role:ADMIN,RAW,SEMI,FINISHED,SALES,DISPATCH,CASHIER,ATTENDANCE,SUB_ADMIN,MULTI_USER,STOCK_MANAGER')->group(function() {
    Route::get('/cashier/bill/{id}/view', [\App\Http\Controllers\CashierController::class, 'viewBill']);
    Route::get('/bill/{id}/view', [\App\Http\Controllers\CashierController::class, 'viewBill']);
    Route::get('/{user_slug}/bill/{id}/view', [\App\Http\Controllers\CashierController::class, 'viewBill']);
    Route::get('/{user_slug}/cashier/bill/{id}/view', [\App\Http\Controllers\CashierController::class, 'viewBill']);
    Route::get('/view-lr/{id}', [DispatchController::class, 'viewLR']);
    Route::get('/sales/view-lr/{id}', [DispatchController::class, 'viewLR']);
    Route::get('/dispatch/view-lr/{id}', [DispatchController::class, 'viewLR']);
    Route::get('/{user_slug}/view-lr/{id}', [DispatchController::class, 'viewLR']);
    Route::get('/{user_slug}/sales/view-lr/{id}', [DispatchController::class, 'viewLR']);
    Route::get('/{user_slug}/dispatch/view-lr/{id}', [DispatchController::class, 'viewLR']);
    Route::post('/update-lr', [DispatchController::class, 'updateLR']);
    Route::post('/dispatch/update-lr', [DispatchController::class, 'updateLR']);
    Route::post('/{user_slug}/update-lr', [DispatchController::class, 'updateLR']);
    Route::post('/{user_slug}/dispatch/update-lr', [DispatchController::class, 'updateLR']);
    Route::post('/restore-lr-archive', [DispatchController::class, 'restoreLrArchive']);
    Route::post('/dispatch/restore-lr-archive', [DispatchController::class, 'restoreLrArchive']);
    Route::post('/{user_slug}/restore-lr-archive', [DispatchController::class, 'restoreLrArchive']);
    Route::post('/{user_slug}/dispatch/restore-lr-archive', [DispatchController::class, 'restoreLrArchive']);
    Route::post('/clear-missing-lr/{id}', [DispatchController::class, 'clearMissingLR']);
    Route::post('/dispatch/clear-missing-lr/{id}', [DispatchController::class, 'clearMissingLR']);
    Route::post('/{user_slug}/clear-missing-lr/{id}', [DispatchController::class, 'clearMissingLR']);
    Route::post('/{user_slug}/dispatch/clear-missing-lr/{id}', [DispatchController::class, 'clearMissingLR']);
    Route::post('/auto-recover-lr', [DispatchController::class, 'autoRecoverLrs']);
    Route::post('/dispatch/auto-recover-lr', [DispatchController::class, 'autoRecoverLrs']);
    Route::post('/{user_slug}/auto-recover-lr', [DispatchController::class, 'autoRecoverLrs']);
    Route::post('/{user_slug}/dispatch/auto-recover-lr', [DispatchController::class, 'autoRecoverLrs']);
    Route::get('/download-lr/{id}', [DispatchController::class, 'downloadLR']);
    Route::get('/sales/download-lr/{id}', [DispatchController::class, 'downloadLR']);
    Route::get('/dispatch/download-lr/{id}', [DispatchController::class, 'downloadLR']);
    Route::get('/{user_slug}/download-lr/{id}', [DispatchController::class, 'downloadLR']);
    Route::get('/{user_slug}/sales/download-lr/{id}', [DispatchController::class, 'downloadLR']);
    Route::get('/{user_slug}/dispatch/download-lr/{id}', [DispatchController::class, 'downloadLR']);
    Route::get('/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::post('/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::get('/sales/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::post('/sales/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::get('/dispatch/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::post('/dispatch/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::get('/{user_slug}/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::get('/{user_slug}/sales/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::post('/{user_slug}/sales/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::get('/{user_slug}/dispatch/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::post('/{user_slug}/dispatch/download-multiple-lr', [DispatchController::class, 'downloadMultipleLR']);
    Route::get('/{user_slug}/pdf/{id}', [HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/{user_slug}/dispatch/pdf/{id}', [HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/pdf/{id}', [HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/dispatch/pdf/{id}', [HistoryPdfController::class, 'dispatchNotePdf']);
    Route::get('/attendance/attendance/daily/pdf', [\App\Http\Controllers\AttendanceController::class, 'downloadDailyPdf']);
    Route::get('/attendance/daily/pdf', [\App\Http\Controllers\AttendanceController::class, 'downloadDailyPdf']);
    Route::get('/{user_slug}/attendance/daily/pdf', [\App\Http\Controllers\AttendanceController::class, 'downloadDailyPdf']);
});
