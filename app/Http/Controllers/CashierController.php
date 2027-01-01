<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionBill;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CashierController extends Controller
{
    private function authUser(): array { return session('auth_user'); }

    /**
     * Split Cash Book particulars/notes into UTF-8 safe lines of at most $maxChars characters each.
     */
    public static function wrapCashBookLines(?string $text, int $maxChars = 50): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", trim((string) ($text ?? '')));
        if ($raw === '') {
            return [];
        }

        $maxChars = max(1, $maxChars);
        $lines = [];
        foreach (explode("\n", $raw) as $paragraph) {
            $trimmedPara = trim($paragraph);
            if ($trimmedPara === '') {
                continue;
            }
            if (mb_strlen($trimmedPara, 'UTF-8') <= $maxChars) {
                $lines[] = $trimmedPara;
                continue;
            }

            $words = preg_split('/\s+/u', $trimmedPara, -1, PREG_SPLIT_NO_EMPTY);
            $current = '';
            foreach ($words as $word) {
                while (mb_strlen($word, 'UTF-8') > $maxChars) {
                    if ($current !== '') {
                        $lines[] = $current;
                        $current = '';
                    }
                    $lines[] = mb_substr($word, 0, $maxChars, 'UTF-8');
                    $word = mb_substr($word, $maxChars, null, 'UTF-8');
                }
                if ($word === '') {
                    continue;
                }
                if ($current === '') {
                    $current = $word;
                } elseif (mb_strlen($current . ' ' . $word, 'UTF-8') <= $maxChars) {
                    $current .= ' ' . $word;
                } else {
                    $lines[] = $current;
                    $current = $word;
                }
            }
            if ($current !== '') {
                $lines[] = $current;
            }
        }

        return $lines;
    }

    /**
     * Render Cash Book text wrapped at $maxChars characters per line with HTML escaping and <br> breaks.
     */
    public static function formatCashBookTextHtml(?string $text, int $maxChars = 50, bool $uppercase = false): string
    {
        $lines = self::wrapCashBookLines($text, $maxChars);
        if (empty($lines)) {
            return '';
        }

        $escaped = array_map(function ($line) use ($uppercase) {
            $val = $uppercase ? mb_strtoupper($line, 'UTF-8') : $line;
            return e($val);
        }, $lines);

        return implode('<br>', $escaped);
    }

    // ── HOME ──────────────────────────────────────────────────────────────
    public function home()
    {
        $user = $this->authUser();
        $userModel = User::find($user['id']);
        $userBranch = $userModel ? ($userModel->branch ?? '') : ($user['branch'] ?? '');

        $txQuery = Transaction::with(['bills', 'user']);
        if (!empty($userBranch)) {
            $txQuery->where(function($q) use ($user, $userBranch) {
                $q->where('site', $userBranch)
                  ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($userBranch))])
                  ->orWhere('user_id', $user['id']);
            });
        } elseif (in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
            // Admin / Sub-Admin / Multi User see all company cashier transactions
        } else {
            $txQuery->where('user_id', $user['id']);
        }
        $txs = $txQuery->orderByRaw('COALESCE(date, created_at) DESC')->orderByDesc('id')->get();
        $balance = $txs->sum(fn($t) => $t->type === 'IN' ? $t->amount : -$t->amount);

        $pageData = [
            'balance'      => $balance,
            'transactions' => $txs->map(fn($t) => $this->txToArray($t)),
        ];
        return view('cashier.home', compact('pageData'));
    }

    // ── ACTION FORM ────────────────────────────────────────────────────────
    public function action()
    {
        $categories = Category::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $defaultValue = $categories->map(function ($c) {
            return [
                'id'    => $c->id,
                'value' => strtolower(preg_replace('/[^a-z0-9]+/i', '_', trim($c->name))),
                'label' => $c->name
            ];
        });

        return view('cashier.action', [
            'pageData' => ['categories' => $defaultValue->values()],
        ]);
    }

    // ── STORE TRANSACTION ──────────────────────────────────────────────────
    public function storeTransaction(Request $request)
    {
        $request->validate([
            'transactions' => 'required|array|min:1',
            'transactions.*.type' => 'required|in:IN,OUT,EXPENSE,INCOME,expense,income,out,in',
            'transactions.*.amount' => 'required|numeric|min:0.01',
            'transactions.*.category' => 'nullable|string',
            'transactions.*.note' => 'nullable|string',
            'transactions.*.reference' => 'nullable|string',
            'transactions.*.date' => 'nullable|date',
        ]);

        $userArray = $this->authUser();
        $userModel = User::find($userArray['id']);

        \DB::transaction(function() use ($request, $userArray, $userModel) {
            foreach ($request->transactions as $idx => $tData) {
                $rawType = strtoupper($tData['type'] ?? 'OUT');
                $normalizedType = ($rawType === 'EXPENSE' || $rawType === 'OUT') ? 'OUT' : 'IN';
                if (!empty($tData['date'])) {
                    $parsed = \Carbon\Carbon::parse($tData['date'], 'Asia/Kolkata');
                    $txDate = $parsed->isToday() ? now()->timezone('Asia/Kolkata') : $parsed->copy()->setTime(23, 59, 0);
                } else {
                    $txDate = now()->timezone('Asia/Kolkata');
                }

                $tx = Transaction::create([
                    'user_id'     => $userArray['id'],
                    'type'        => $normalizedType,
                    'amount'      => $tData['amount'],
                    'category'    => $tData['category'] ?? 'general',
                    'note'        => $tData['note'] ?? null,
                    'reference'   => $tData['reference'] ?? null,
                    'site'        => $userModel ? $userModel->branch : null,
                    'date'        => $txDate,
                    'created_at'  => $txDate,
                ]);

                // Handle optional bill file on creation via index
                if ($request->hasFile("bills.{$idx}")) {
                    $this->saveBillFile($request->file("bills.{$idx}"), $tx->id, 0);
                }
            }
        });

        return response()->json(['success' => true, 'message' => 'All transactions saved successfully!']);
    }

    public function updateTransaction(Request $request, $id)
    {
        $request->validate([
            'type'      => 'nullable|in:IN,OUT',
            'amount'    => 'required|numeric|min:0.01',
            'category'  => 'nullable|string',
            'note'      => 'nullable|string',
            'reference' => 'nullable|string',
            'date'      => 'nullable|date',
        ]);

        $user = $this->authUser();
        $tx = Transaction::where('id', $id)->first();
        if (!$tx) {
            return response()->json(['success' => false, 'message' => 'Transaction not found.'], 404);
        }

        $userModel = User::find($user['id']);
        $visibleIds = $userModel ? ($userModel->visible_cashiers ?? []) : [];
        if (is_string($visibleIds)) {
            $visibleIds = json_decode($visibleIds, true) ?? [];
        }
        $visibleIds = array_map('intval', $visibleIds);

        $isAllowed = in_array($user['role'], ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']) || 
                     ((int)$tx->user_id === (int)$user['id']) || 
                     in_array((int)$tx->user_id, $visibleIds);

        if (!$isAllowed) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to edit this transaction.'], 403);
        }

        $oldData = $tx->toArray();

        \DB::transaction(function() use ($request, $tx, $user, $oldData) {
            $updatePayload = [
                'type'      => $request->type ? $request->type : $tx->type,
                'amount'    => $request->amount,
                'category'  => $request->has('category') ? $request->category : $tx->category,
                'note'      => $request->note,
                'reference' => $request->reference,
            ];
            if ($request->filled('date')) {
                $parsedDate = \Carbon\Carbon::parse($request->date, 'Asia/Kolkata');
                $txDate = $parsedDate->isToday() ? now()->timezone('Asia/Kolkata') : $parsedDate->copy()->setTime(23, 59, 0);
                $updatePayload['date'] = $txDate;
                $updatePayload['created_at'] = $txDate;
            }
            $tx->update($updatePayload);

            \App\Models\TransactionLog::create([
                'transaction_id' => $tx->id,
                'user_id'        => $user['id'],
                'action'         => 'EDITED',
                'old_data'       => $oldData,
                'new_data'       => $tx->toArray(),
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Transaction updated!']);
    }

    public function destroyTransaction($id)
    {
        $user = $this->authUser();
        $tx = Transaction::where('id', $id)->first();
        if (!$tx) {
            return response()->json(['success' => false, 'message' => 'Transaction not found.'], 404);
        }

        $userModel = User::find($user['id']);
        $visibleIds = $userModel ? ($userModel->visible_cashiers ?? []) : [];
        if (is_string($visibleIds)) {
            $visibleIds = json_decode($visibleIds, true) ?? [];
        }
        $visibleIds = array_map('intval', $visibleIds);

        $isAllowed = in_array($user['role'], ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']) || 
                     ((int)$tx->user_id === (int)$user['id']) || 
                     in_array((int)$tx->user_id, $visibleIds);

        if (!$isAllowed) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to delete this transaction.'], 403);
        }

        $oldData = $tx->toArray();

        \DB::transaction(function() use ($tx, $user, $oldData) {
            foreach ($tx->bills as $bill) {
                if ($bill->file_path && file_exists(storage_path('app/public/' . $bill->file_path))) {
                    @unlink(storage_path('app/public/' . $bill->file_path));
                }
            }

            $tx->delete();

            \App\Models\TransactionLog::create([
                'transaction_id' => null,
                'user_id'        => $user['id'],
                'action'         => 'DELETED',
                'old_data'       => $oldData,
                'new_data'       => null,
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Transaction deleted!']);
    }

    // ── UPLOAD BILL ────────────────────────────────────────────────────────
    public function uploadBill(Request $request)
    {
        $request->validate([
            'transaction_id' => 'required|exists:transactions,id',
            'bill_file'      => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ]);

        $user = $this->authUser();
        $tx = Transaction::where('id', $request->transaction_id)->firstOrFail();

        $userModel = User::find($user['id']);
        $visibleIds = $userModel ? ($userModel->visible_cashiers ?? []) : [];
        if (is_string($visibleIds)) {
            $visibleIds = json_decode($visibleIds, true) ?? [];
        }
        $visibleIds = array_map('intval', $visibleIds);

        $isAllowed = in_array($user['role'], ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']) || 
                     ((int)$tx->user_id === (int)$user['id']) || 
                     in_array((int)$tx->user_id, $visibleIds);

        if (!$isAllowed) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to attach bill to this transaction.'], 403);
        }

        $sortOrder = TransactionBill::where('transaction_id', $tx->id)->max('sort_order') + 1;
        $bill = $this->saveBillFile($request->file('bill_file'), $tx->id, $sortOrder);

        return response()->json([
            'success' => true,
            'message' => 'Bill uploaded!',
            'bill' => [
                'id'            => $bill->id,
                'original_name' => $bill->original_name,
                'file_type'     => $bill->file_type,
                'url'           => $bill->url,
            ]
        ]);
    }

    // ── DELETE BILL ────────────────────────────────────────────────────────
    public function destroyBill($id)
    {
        $bill = TransactionBill::with('transaction')->findOrFail($id);

        $user = $this->authUser();
        $userModel = User::find($user['id']);
        $visibleIds = $userModel ? ($userModel->visible_cashiers ?? []) : [];
        if (is_string($visibleIds)) {
            $visibleIds = json_decode($visibleIds, true) ?? [];
        }
        $visibleIds = array_map('intval', $visibleIds);

        $isAllowed = in_array($user['role'], ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']) || 
                     ((int)$bill->transaction->user_id === (int)$user['id']) || 
                     in_array((int)$bill->transaction->user_id, $visibleIds);

        if (!$isAllowed) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to delete this bill.'], 403);
        }

        if ($bill->file_path && file_exists(storage_path('app/public/' . $bill->file_path))) {
            @unlink(storage_path('app/public/' . $bill->file_path));
        }
        Storage::delete($bill->file_path);
        TransactionBill::deleteDbBackup($bill->file_path, $bill->id);
        $bill->delete();

        return response()->json(['success' => true, 'message' => 'Bill deleted.']);
    }

    // ── VIEW / STREAM BILL ─────────────────────────────────────────────────
    public function viewBill($param1 = null, $param2 = null)
    {
        // Handle optional route parameter prefix like {user_slug} or direct ID
        $id = request()->route('id');
        if (!$id) {
            if ($param2 !== null && !is_object($param2) && is_numeric($param2)) {
                $id = $param2;
            } elseif ($param1 !== null && !is_object($param1) && is_numeric($param1)) {
                $id = $param1;
            } else {
                $id = ($param2 !== null && !is_object($param2)) ? $param2 : $param1;
            }
        }
        if (!$id) {
            $id = request('bill_id') ?? request('id');
        }

        // 1. Try finding bill by TransactionBill ID first, then fallback to Transaction ID
        $bill = TransactionBill::with('transaction')->find($id);

        if (!$bill) {
            $bill = TransactionBill::with('transaction')->where('transaction_id', $id)->latest()->first();
        }

        if (!$bill) {
            return response("
                <div style='font-family:sans-serif; text-align:center; padding:60px 20px; background:#0f172a; color:#fff; min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center;'>
                    <div style='font-size:3.5rem; margin-bottom:1rem;'>📄</div>
                    <h2 style='color:#ef4444; margin:0 0 10px 0;'>Bill Record Not Found</h2>
                    <p style='color:#94a3b8; max-width:450px; line-height:1.5; font-size:0.95rem;'>
                        No bill record associated with ID <strong>#{$id}</strong> was found in the database.
                    </p>
                </div>
            ", 404)->header('Content-Type', 'text/html');
        }

        $user = $this->authUser();
        if (!$user) {
            return redirect('/login')->with('error', 'Please log in to view bills.');
        }

        $userModel = User::find($user['id']);
        $visibleIds = $userModel ? ($userModel->visible_cashiers ?? []) : [];
        if (is_string($visibleIds)) {
            $visibleIds = json_decode($visibleIds, true) ?? [];
        }
        $visibleIds = array_map('intval', $visibleIds);

        $role = strtoupper((string) ($user['role'] ?? ''));
        $isAllowed = ($role === 'ADMIN')
            || ($bill->transaction && (int)$bill->transaction->user_id === (int)$user['id'])
            || ($bill->transaction && in_array((int)$bill->transaction->user_id, $visibleIds));

        if (!$isAllowed && in_array($role, ['SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER'], true)) {
            $uPerms = $userModel?->permissions ?? ($user['permissions'] ?? []);
            if (is_string($uPerms)) {
                $uPerms = json_decode($uPerms, true) ?: [];
            }
            $norm = array_map(fn ($p) => strtolower(trim((string) $p)), is_array($uPerms) ? $uPerms : []);
            foreach (['can_manage', 'cashier_action', 'view_cashier_action', 'edit_cashier_action', 'cashier_history', 'view_cashier_history', 'edit_cashier_history', 'cashier_ledger', 'view_cashier_ledger', 'edit_cashier_ledger', 'admin_cashier_overview', 'view_admin_cashier_overview', 'edit_admin_cashier_overview'] as $k) {
                if (in_array($k, $norm, true)) {
                    $isAllowed = true;
                    break;
                }
            }
        }

        if (!$isAllowed) {
            abort(403, 'Unauthorized to view this bill.');
        }

        // Search for file on disk across possible storage locations (auto-heals from MySQL backup if missing)
        $path = TransactionBill::resolveDiskPath($bill->file_path, $bill->id, $bill->transaction_id);
        if (!$path && !empty($bill->absolute_path) && @file_exists($bill->absolute_path) && @is_file($bill->absolute_path)) {
            $path = $bill->absolute_path;
        }

        if (!$path) {
            $cleanPath = TransactionBill::normalizeRelativePath($bill->file_path);
            $possiblePaths = [
                Storage::disk('public')->path($cleanPath),
                storage_path('app/public/' . $cleanPath),
                storage_path('app/bills_vault/' . $cleanPath),
                storage_path('app/' . $cleanPath),
                public_path('storage/' . $cleanPath),
                public_path($cleanPath),
                base_path($cleanPath),
                Storage::disk('public')->path($bill->file_path),
                storage_path('app/public/' . $bill->file_path),
                storage_path('app/' . $bill->file_path),
                public_path('storage/' . $bill->file_path),
                public_path($bill->file_path),
            ];

            foreach ($possiblePaths as $p) {
                if ($p && @file_exists($p) && @is_file($p) && @filesize($p) > 0) {
                    $path = realpath($p) ?: $p;
                    break;
                }
            }
        }

        if (!$path) {
            // Stream directly from MySQL transaction_bill_backups even when server disk is read-only / non-writable
            $dbPayload = TransactionBill::findDbBackupPayload($bill->file_path, $bill->id, $bill->transaction_id);
            if ($dbPayload && !empty($dbPayload['bytes'])) {
                $disposition = request('download') ? 'attachment' : 'inline';
                $dlName = $bill->original_name ?: $dbPayload['file_name'];
                return response($dbPayload['bytes'], 200, [
                    'Content-Type'           => $dbPayload['mime'],
                    'Content-Disposition'    => $disposition . '; filename="' . addslashes($dlName) . '"',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control'          => 'private, no-cache, must-revalidate',
                ]);
            }

            $isImage = $bill->isImage();
            if ($isImage && !request('download')) {
                // Return an SVG placeholder so <img> tags don't get broken HTML parse errors
                $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="120" viewBox="0 0 160 120" fill="none"><rect width="160" height="120" rx="8" fill="#f8fafc" stroke="#cbd5e1" stroke-width="2"/><path d="M50 75L70 50L85 68L98 52L115 75H50Z" fill="#94a3b8"/><circle cx="65" cy="40" r="8" fill="#cbd5e1"/><text x="80" y="96" font-family="sans-serif" font-size="11" fill="#ef4444" text-anchor="middle" font-weight="bold">Image Missing</text></svg>';
                return response($svg, 200)->header('Content-Type', 'image/svg+xml');
            }

            $name = e($bill->original_name ?? 'Bill Document');
            $filePath = e($bill->file_path);
            return response("
                <div style='font-family:sans-serif; text-align:center; padding:60px 20px; background:#0f172a; color:#fff; min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center;'>
                    <div style='font-size:3.5rem; margin-bottom:1rem;'>⚠️</div>
                    <h2 style='color:#f59e0b; margin:0 0 10px 0;'>Bill File Missing on Storage</h2>
                    <p style='color:#94a3b8; max-width:500px; line-height:1.5; font-size:0.95rem;'>
                        The database record for <strong>{$name}</strong> exists, but the physical file is missing from server disk storage.<br>
                        <span style='color:#64748b; font-size:0.8rem; display:block; margin-top:12px; background:#1e293b; padding:8px 12px; border-radius:6px;'>Expected path: {$filePath}</span>
                    </p>
                </div>
            ", 404)->header('Content-Type', 'text/html');
        }

        // Determine real MIME type
        $mime = null;
        if ($path && file_exists($path)) {
            $mime = @mime_content_type($path);
        }
        if (!$mime || $mime === 'application/octet-stream') {
            $mime = $bill->mime_type;
        }
        if (!$mime || $mime === 'application/octet-stream') {
            $ext = strtolower(pathinfo($bill->original_name ?: ($bill->file_path ?: ''), PATHINFO_EXTENSION));
            $mimeMap = [
                'jpg'  => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png'  => 'image/png',
                'webp' => 'image/webp',
                'gif'  => 'image/gif',
                'svg'  => 'image/svg+xml',
                'bmp'  => 'image/bmp',
                'pdf'  => 'application/pdf',
            ];
            $mime = $mimeMap[$ext] ?? 'application/octet-stream';
        }

        $disposition = request('download') ? 'attachment' : 'inline';
        $fileName = $bill->original_name ?: basename($path);

        return response()->file($path, [
            'Content-Type'           => $mime,
            'Content-Disposition'    => $disposition . '; filename="' . addslashes($fileName) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Auto-recover old bill images from MySQL transaction_bill_backups, bill vaults, and deep server directories.
     */
    public function autoRecoverBills()
    {
        $user = $this->authUser();
        if (!in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'CASHIER'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }
        if (!empty($user['is_view_only'])) {
            return response()->json(['success' => false, 'message' => 'View-only users cannot recover or modify bill files.'], 403);
        }

        TransactionBill::resetBillResolutionCaches();

        $bills = TransactionBill::orderBy('id')->get();
        $total = $bills->count();

        if ($total === 0) {
            return response()->json([
                'success'           => true,
                'recovered'         => 0,
                'healedFromDb'      => 0,
                'recoveredFromDisk' => 0,
                'backedUpToDb'      => 0,
                'alreadyOk'         => 0,
                'stillMissing'      => 0,
                'total'             => 0,
                'recoveredList'     => [],
                'missingList'       => [],
                'message'           => 'No bill records exist in the database to recover.',
            ]);
        }

        $extraSearchRoots = [];
        foreach (TransactionBill::dynamicServerBaseRoots() as $root) {
            $extraSearchRoots[] = $root . '/bills';
            $extraSearchRoots[] = $root . '/storage/bills';
            $extraSearchRoots[] = $root . '/storage/app/public/bills';
            $extraSearchRoots[] = $root . '/storage/app/bills_vault';
            $extraSearchRoots[] = $root . '/public_html/storage/bills';
            $extraSearchRoots[] = $root . '/public_html/bills';
            $extraSearchRoots[] = $root . '/pentapure/storage/app/public/bills';
            $extraSearchRoots[] = $root . '/pentapure/storage/app/bills_vault';
            $extraSearchRoots[] = $root . '/_fleet_vault/bills_backup';
            $extraSearchRoots[] = $root . '/backups';
            $extraSearchRoots[] = $root . '/backup';
            $extraSearchRoots[] = $root . '/.snapshot';
            $extraSearchRoots[] = $root . '/.trash';
            foreach (@glob($root . '/domains/*/public_html/storage/bills', GLOB_ONLYDIR) ?: [] as $dSub) {
                $extraSearchRoots[] = $dSub;
            }
            foreach (@glob($root . '/domains/*/public_html/bills', GLOB_ONLYDIR) ?: [] as $dSub) {
                $extraSearchRoots[] = $dSub;
            }
        }

        // Build deep BFS lookup index across all server roots & backup directories (up to depth 6)
        $deepRelMap = [];
        $deepPairMap = [];
        $deepBaseMap = [];
        $queue = [];
        foreach (array_values(array_unique(array_filter($extraSearchRoots))) as $rDir) {
            $norm = rtrim(str_replace('\\', '/', $rDir), '/');
            if ($norm !== '' && @is_dir($norm) && @is_readable($norm)) {
                $queue[] = [$norm, 0];
            }
        }
        $visited = [];
        $skipDirs = ['.', '..', 'vendor', 'node_modules', '.git', 'framework', 'logs', 'sessions', 'cache', 'views', 'lr_images', 'lr_vault', 'company_vault'];
        while (!empty($queue)) {
            [$curDir, $depth] = array_shift($queue);
            $realDir = @realpath($curDir) ?: $curDir;
            if (isset($visited[$realDir])) {
                continue;
            }
            $visited[$realDir] = true;

            $entries = @scandir($curDir);
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $full = $curDir . DIRECTORY_SEPARATOR . $entry;
                if (@is_dir($full)) {
                    if ($depth < 6 && !in_array(strtolower($entry), $skipDirs, true)) {
                        $queue[] = [$full, $depth + 1];
                    }
                    continue;
                }
                if (@is_file($full) && @filesize($full) >= 10) {
                    $resolvedFull = @realpath($full) ?: $full;
                    $normFull = str_replace('\\', '/', $resolvedFull);
                    $lowerBase = strtolower($entry);
                    if (!isset($deepBaseMap[$lowerBase])) {
                        $deepBaseMap[$lowerBase] = $resolvedFull;
                    }
                    if (preg_match('#(?:^|/)(bills/[^/]+/[^/]+|bills/[^/]+)$#i', $normFull, $m)) {
                        $relKey = strtolower($m[1]);
                        if (!isset($deepRelMap[$relKey])) {
                            $deepRelMap[$relKey] = $resolvedFull;
                        }
                    }
                    $parentKey = strtolower(basename(dirname($resolvedFull)) . '/' . $entry);
                    if (!isset($deepPairMap[$parentKey])) {
                        $deepPairMap[$parentKey] = $resolvedFull;
                    }
                }
            }
        }

        $recovered = 0;
        $healedFromDb = 0;
        $recoveredFromDisk = 0;
        $backedUpToDb = 0;
        $alreadyOk = 0;
        $stillMissing = 0;
        $recoveredList = [];
        $missingList = [];

        foreach ($bills as $bill) {
            $expectedRel = TransactionBill::normalizeRelativePath($bill->file_path);
            if ($expectedRel === '') {
                continue;
            }

            $basename = basename($expectedRel);
            $primaryDest = null;
            try {
                $primaryDest = Storage::disk('public')->path($expectedRel);
            } catch (\Throwable $ignored) {
                $primaryDest = storage_path('app/public/' . $expectedRel);
            }
            $directDest = storage_path('app/public/' . $expectedRel);

            $hadPrimaryOnDisk = ($primaryDest && @is_file($primaryDest) && @filesize($primaryDest) >= 10)
                || (@is_file($directDest) && @filesize($directDest) >= 10);

            if ($hadPrimaryOnDisk) {
                $srcPath = ($primaryDest && @is_file($primaryDest) && @filesize($primaryDest) >= 10) ? $primaryDest : $directDest;
                $rawBytes = @file_get_contents($srcPath);
                if ($rawBytes !== false && strlen($rawBytes) >= 10) {
                    TransactionBill::writeBinaryToBillDirectories($expectedRel, $rawBytes);
                    if (TransactionBill::storeDbBackup($expectedRel, $rawBytes, $bill->id, $bill->transaction_id, $bill->mime_type)) {
                        $backedUpToDb++;
                    }
                }
                $alreadyOk++;
                continue;
            }

            // 1. Self-heal from MySQL transaction_bill_backups first
            $healedPath = TransactionBill::selfHealFromDb($expectedRel, $bill->id, $bill->transaction_id);
            if ($healedPath && @is_file($healedPath) && @filesize($healedPath) >= 10) {
                $recovered++;
                $healedFromDb++;
                $recoveredList[] = $basename;
                continue;
            }

            // 2. Locate in bills_vault / _fleet_vault / web roots / deep Hostinger backup directories
            $foundSource = TransactionBill::findExistingDiskFileOnly($expectedRel, $bill->transaction_id);
            if (!$foundSource) {
                $foundSource = $deepRelMap[strtolower($expectedRel)]
                    ?? $deepPairMap[strtolower($bill->transaction_id . '/' . $basename)]
                    ?? $deepBaseMap[strtolower($basename)]
                    ?? null;
            }

            if ($foundSource && @is_file($foundSource) && @filesize($foundSource) >= 10) {
                $rawBytes = @file_get_contents($foundSource);
                if ($rawBytes !== false && strlen($rawBytes) >= 10 && TransactionBill::writeBinaryToBillDirectories($expectedRel, $rawBytes) > 0) {
                    if (TransactionBill::storeDbBackup($expectedRel, $rawBytes, $bill->id, $bill->transaction_id, $bill->mime_type)) {
                        $backedUpToDb++;
                    }
                    $recovered++;
                    $recoveredFromDisk++;
                    $recoveredList[] = $basename;
                    continue;
                }
            }

            $stillMissing++;
            $missingList[] = [
                'id'    => $bill->id,
                'name'  => $bill->original_name ?: $basename,
                'file'  => $basename,
                'path'  => $expectedRel,
                'tx_id' => $bill->transaction_id,
            ];
        }

        // Safely create storage symlinks ONLY when missing (never overwrite a real directory!)
        foreach ([base_path('../public_html'), base_path('../domains/pentapureadmin.in/public_html')] as $webRoot) {
            $linkPath = $webRoot . '/storage';
            if (@is_dir($webRoot) && !@file_exists($linkPath) && !@is_link($linkPath)) {
                @symlink(storage_path('app/public'), $linkPath);
            }
        }

        $msg = $recovered > 0
            ? "Successfully recovered {$recovered} bill image(s) ({$healedFromDb} from MySQL backup, {$recoveredFromDisk} from server disk) and synced to permanent storage & database!"
            : ($stillMissing > 0
                ? "Scan complete: {$alreadyOk} bill(s) verified, {$stillMissing} file(s) are missing from server disk & DB backups. Upload your Hostinger bills backup ZIP using 'Restore Bill Backup' to restore them with zero data loss."
                : "All {$alreadyOk} bill image(s) are present and permanently backed up in storage & database.");

        return response()->json([
            'success'           => true,
            'recovered'         => $recovered,
            'healedFromDb'      => $healedFromDb,
            'recoveredFromDisk' => $recoveredFromDisk,
            'backedUpToDb'      => $backedUpToDb,
            'alreadyOk'         => $alreadyOk,
            'stillMissing'      => $stillMissing,
            'total'             => $total,
            'recoveredList'     => $recoveredList,
            'missingList'       => $missingList,
            'message'           => $msg,
        ]);
    }

    /**
     * Bulk restore historical cashier bill images/PDFs from an uploaded Hostinger .zip backup or multiple files.
     */
    public function restoreBillArchive(Request $request)
    {
        $user = $this->authUser();
        if (!in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'CASHIER'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }
        if (!empty($user['is_view_only'])) {
            return response()->json(['success' => false, 'message' => 'View-only users cannot restore bill files.'], 403);
        }

        $uploadedFiles = [];
        if ($request->hasFile('files')) {
            $rawFiles = $request->file('files');
            $uploadedFiles = is_array($rawFiles) ? $rawFiles : [$rawFiles];
        }
        if ($request->hasFile('archive')) {
            $uploadedFiles[] = $request->file('archive');
        }

        if (empty($uploadedFiles)) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a .zip backup or bill image/PDF files to restore.',
            ], 422);
        }

        // Index all DB bill records by normalized rel path, txId/basename, basename, and original_name
        $billsByRel = [];
        $billsByTxBase = [];
        $billsByBase = [];
        $missingBillsByOrigName = [];

        foreach (TransactionBill::orderBy('id')->get() as $bill) {
            $rel = TransactionBill::normalizeRelativePath($bill->file_path);
            if ($rel === '') {
                continue;
            }
            $base = basename($rel);
            $billsByRel[strtolower($rel)][] = $bill;
            if ($bill->transaction_id && $base !== '') {
                $billsByTxBase[strtolower($bill->transaction_id . '/' . $base)][] = $bill;
            }
            if ($base !== '') {
                $billsByBase[strtolower($base)][] = $bill;
            }
            if (!empty($bill->original_name) && !TransactionBill::findExistingDiskFileOnly($rel, $bill->transaction_id)) {
                $missingBillsByOrigName[strtolower(basename(str_replace('\\', '/', $bill->original_name)))][] = $bill;
            }
        }

        $restoredBillIds = [];
        $matchedTxIds = [];
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'pdf'];

        $processEntry = function (string $entryName, string $bytes) use (
            &$restoredBillIds,
            &$matchedTxIds,
            $billsByRel,
            $billsByTxBase,
            $billsByBase,
            $missingBillsByOrigName,
            $allowedExts
        ) {
            $normEntry = ltrim(str_replace('\\', '/', $entryName), '/');
            $base = basename($normEntry);
            $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            if ($base === '' || str_starts_with($base, '.') || !in_array($ext, $allowedExts, true)) {
                return;
            }

            $detected = TransactionBill::detectBillMimeAndExtension($bytes);
            if (!$detected) {
                return;
            }

            $matchedBills = [];
            if (preg_match('#(?:^|/)(bills/[^/]+/[^/]+|bills/[^/]+)$#i', $normEntry, $m)) {
                $relKey = strtolower($m[1]);
                if (!empty($billsByRel[$relKey])) {
                    $matchedBills = $billsByRel[$relKey];
                }
            }
            if (empty($matchedBills)) {
                $parentName = basename(dirname($normEntry));
                if (ctype_digit($parentName)) {
                    $txBaseKey = strtolower($parentName . '/' . $base);
                    if (!empty($billsByTxBase[$txBaseKey])) {
                        $matchedBills = $billsByTxBase[$txBaseKey];
                    }
                }
            }
            if (empty($matchedBills) && !empty($billsByBase[strtolower($base)])) {
                $matchedBills = $billsByBase[strtolower($base)];
            }
            if (empty($matchedBills) && !empty($missingBillsByOrigName[strtolower($base)])) {
                $matchedBills = $missingBillsByOrigName[strtolower($base)];
            }

            if (empty($matchedBills)) {
                return;
            }

            foreach ($matchedBills as $bill) {
                $targetRel = TransactionBill::normalizeRelativePath($bill->file_path);
                if ($targetRel === '') {
                    continue;
                }
                if (TransactionBill::writeBinaryToBillDirectories($targetRel, $bytes) > 0) {
                    TransactionBill::storeDbBackup($targetRel, $bytes, $bill->id, $bill->transaction_id, $detected['mime']);
                    $restoredBillIds[$bill->id] = true;
                    if ($bill->transaction_id) {
                        $matchedTxIds[$bill->transaction_id] = '#' . $bill->transaction_id;
                    }
                }
            }
        };

        foreach ($uploadedFiles as $uFile) {
            if (!$uFile || !$uFile->isValid()) {
                continue;
            }
            $origName = $uFile->getClientOriginalName();
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if ($ext === 'zip' && class_exists('ZipArchive')) {
                $zip = new \ZipArchive();
                if ($zip->open($uFile->getRealPath()) === true) {
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $stat = $zip->statIndex($i);
                        if (!$stat || empty($stat['name']) || str_ends_with($stat['name'], '/')) {
                            continue;
                        }
                        if (str_contains($stat['name'], '__MACOSX/')) {
                            continue;
                        }
                        $content = $zip->getFromIndex($i);
                        if ($content !== false && strlen($content) >= 10) {
                            $processEntry($stat['name'], $content);
                        }
                    }
                    $zip->close();
                }
            } else {
                $bytes = @file_get_contents($uFile->getRealPath());
                if ($bytes !== false && strlen($bytes) >= 10) {
                    $processEntry($origName, $bytes);
                }
            }
        }

        TransactionBill::resetBillResolutionCaches();

        $restoredCount = count($restoredBillIds);
        $matchedTransactions = array_values($matchedTxIds);

        if ($restoredCount === 0) {
            return response()->json([
                'success' => false,
                'message' => 'No matching bill image or PDF files were found in the uploaded selection.',
            ], 422);
        }

        $txNote = !empty($matchedTransactions)
            ? (' Matched Transactions: ' . implode(', ', array_slice($matchedTransactions, 0, 15)) . (count($matchedTransactions) > 15 ? '…' : '') . '.')
            : '';

        return response()->json([
            'success'              => true,
            'restored_count'       => $restoredCount,
            'matched_transactions' => $matchedTransactions,
            'message'              => "Restored {$restoredCount} bill file(s) permanently to storage, vault, and database!{$txNote}",
        ]);
    }

    // ── HISTORY ────────────────────────────────────────────────────────────
    public function history()
    {
        $user = $this->authUser();
        $userModel = User::find($user['id']);
        $userBranch = $userModel ? ($userModel->branch ?? '') : ($user['branch'] ?? '');

        $txQuery = Transaction::with(['bills', 'user']);
        $requestedUserId = request('user_id') ?: request('cashier_id');
        if ($requestedUserId) {
            $txQuery->where('user_id', $requestedUserId);
        } elseif (!empty($userBranch)) {
            $txQuery->where(function($q) use ($user, $userBranch) {
                $q->where('site', $userBranch)
                  ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($userBranch))])
                  ->orWhere('user_id', $user['id']);
            });
        } elseif (in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
            // Admin or Sub-Admin can view all cashier transactions
        } else {
            $txQuery->where('user_id', $user['id']);
        }
        $txs = $txQuery->orderByRaw('COALESCE(date, created_at) DESC')
            ->orderByDesc('id')
            ->get()
            ->map(fn($t) => $this->txToArray($t));

        $pageData = ['transactions' => $txs];
        return view('cashier.history', compact('pageData'));
    }

    // ── LEDGER ─────────────────────────────────────────────────────────────
    public function ledger(Request $request = null)
    {
        $user = $this->authUser();
        $userModel = User::find($user['id']);
        $userBranch = $userModel ? ($userModel->branch ?? '') : ($user['branch'] ?? '');

        $txQuery = Transaction::with(['bills', 'user']);
        if (!empty($userBranch)) {
            $txQuery->where(function($q) use ($user, $userBranch) {
                $q->where('site', $userBranch)
                  ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($userBranch))])
                  ->orWhere('user_id', $user['id']);
            });
        } elseif (in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
            // Admin / Sub-Admin / Multi User see all company cashier ledger data
        } else {
            $txQuery->where('user_id', $user['id']);
        }
        // Fetch transactions in strictly chronological order to accurately compute running balance
        $txs = $txQuery->orderByRaw('COALESCE(date, created_at) ASC')->orderBy('id', 'asc')->get();

        $running = 0.0;
        foreach ($txs as $tx) {
            if ($tx->type === 'IN') {
                $running += (float)$tx->amount;
            } else {
                $running -= (float)$tx->amount;
            }
            $tx->running_balance = $running;
        }

        $summary = [
            'totalIn'  => (float)$txs->where('type', 'IN')->sum('amount'),
            'totalOut' => (float)$txs->where('type', 'OUT')->sum('amount'),
            'balance'  => (float)($txs->where('type', 'IN')->sum('amount') - $txs->where('type', 'OUT')->sum('amount')),
        ];

        $isAdmin = in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']);
        $visibleIds = $userModel ? ($userModel->visible_cashiers ?? []) : [];
        if (is_string($visibleIds)) {
            $visibleIds = json_decode($visibleIds, true) ?? [];
        }
        $visibleIds = array_values(array_filter(array_map('intval', (array)$visibleIds)));

        // Fetch all active cashiers in the company
        $allCashiers = User::where('role', 'CASHIER')->where('status', 'ACTIVE')->orderBy('name')->get();
        $allowedCashiers = [];
        $disallowedCashiers = [];
        $teamMembers = [];
        $addedUserIds = [];

        // Always include current logged-in user in allowed IDs for team ledger calculation
        if ($userModel) {
            $allowedCashiers[] = $userModel->name;
            $addedUserIds[] = $userModel->id;
        }

        foreach ($allCashiers as $c) {
            if ($userModel && (int)$c->id === (int)$userModel->id) {
                continue;
            }
            if (in_array($c->id, $addedUserIds)) {
                continue;
            }
            if ($isAdmin || in_array((int)$c->id, $visibleIds)) {
                $allowedCashiers[] = $c->name;
                $teamMembers[] = [
                    'id'     => $c->id,
                    'name'   => strtoupper($c->name),
                    'branch' => $c->branch ?? '',
                ];
                $addedUserIds[] = $c->id;
            } else {
                $disallowedCashiers[] = $c->name;
            }
        }

        $allowedIds = $addedUserIds;

        // Team Ledger (Includes all allowed active team cashiers + logged in user transactions + branch transactions)
        if (empty($allowedIds)) {
            $teamTxs = collect([]);
        } else {
            $teamTxs = Transaction::with(['bills', 'user'])
                ->where(function($q) use ($allowedIds, $userBranch) {
                    $q->whereIn('user_id', $allowedIds);
                    if (!empty($userBranch)) {
                        $q->orWhere('site', $userBranch)
                          ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($userBranch))]);
                    }
                })
                ->where(function($q) {
                    $q->whereNull('user_id')
                      ->orWhereHas('user', function($uq) {
                          $uq->where('status', 'ACTIVE');
                      });
                })
                ->orderByRaw('COALESCE(date, created_at) ASC')
                ->orderBy('id', 'asc')
                ->get();

            $teamRunning = 0.0;
            foreach ($teamTxs as $ttx) {
                if ($ttx->type === 'IN') {
                    $teamRunning += (float)$ttx->amount;
                } else {
                    $teamRunning -= (float)$ttx->amount;
                }
                $ttx->running_balance = $teamRunning;
            }
        }
            
        $teamSummary = [
            'totalIn'  => (float)$teamTxs->where('type', 'IN')->sum('amount'),
            'totalOut' => (float)$teamTxs->where('type', 'OUT')->sum('amount'),
            'balance'  => (float)($teamTxs->where('type', 'IN')->sum('amount') - $teamTxs->where('type', 'OUT')->sum('amount')),
        ];

        // Day Wise Balance
        $dailyData = $txs->groupBy(function($t) {
            return Carbon::parse($t->date ?: $t->created_at)->format('Y-m-d');
        })->map(function($group, $date) {
            $in = $group->where('type', 'IN')->sum('amount');
            $out = $group->where('type', 'OUT')->sum('amount');
            return [
                'date' => $date,
                'in' => $in,
                'out' => $out,
                'balance' => $in - $out,
            ];
        })->values()->sortByDesc('date')->toArray();

        // Build unique categories list from DB Category model and existing transactions
        $dbCats = \App\Models\Category::where('is_active', true)->orderBy('name')->pluck('name')->toArray();
        $txCats = Transaction::distinct()->pluck('category')->filter()->toArray();
        $allCatNames = collect(array_merge($dbCats, $txCats))
            ->map(fn($c) => trim($c))
            ->unique(fn($c) => preg_replace('/[^a-z0-9]/', '', strtolower($c)))
            ->filter()
            ->sort()
            ->values();

        $categories = $allCatNames->map(fn($c) => [
            'label' => strtoupper($c),
            'value' => str_replace(' ', '_', strtolower($c)),
        ])->values()->toArray();

        $minDate = Transaction::min('date') ?: Transaction::min('created_at');
        $earliestDate = $minDate ? Carbon::parse($minDate)->format('Y-m-d') : now()->subMonth()->format('Y-m-d');

        $currentUserModel = User::find($user['id']);
        $currentUserBranch = $currentUserModel ? ($currentUserModel->branch ?? '') : ($user['branch'] ?? '');

        if (!empty($currentUserBranch)) {
            // Show only that branch which admin defined in user
            $allSites = [$currentUserBranch];
        } else {
            $userBranches = User::whereNotNull('branch')->where('branch', '!=', '')->distinct()->pluck('branch')->toArray();
            $txSites = Transaction::whereNotNull('site')->where('site', '!=', '')->distinct()->pluck('site')->toArray();
            $allSites = collect(array_merge($userBranches, $txSites))->filter()->unique()->sort()->values()->toArray();
        }

        // Reverse strictly to newest first for display
        $txsDesc = $txs->reverse()->values();
        $teamTxsDesc = $teamTxs->reverse()->values();

        $pageData = [
            'transactions' => $txsDesc->map(fn($t) => $this->txToArray($t))->values()->toArray(),
            'summary'      => $summary,
            'teamTransactions' => $teamTxsDesc->map(fn($t) => array_merge($this->txToArray($t), ['cashier_name' => strtoupper($t->user?->name ?? 'Unknown')]))->values()->toArray(),
            'teamSummary'  => $teamSummary,
            'teamMembers'  => $teamMembers,
            'dailyData'    => $dailyData,
            'allowedCashiers' => $allowedCashiers,
            'disallowedCashiers' => $disallowedCashiers,
            'categories'   => $categories,
            'earliestDate' => $earliestDate,
            'sites'        => $allSites,
            'userBranch'   => $currentUserBranch,
        ];

        $req = $request ?: request();
        if ($req->wantsJson() || $req->has('sync')) {
            return response()->json([
                'success' => true,
                'pageData' => $pageData,
            ]);
        }

        return view('cashier.ledger', compact('pageData'));
    }

    // ─── DOWNLOAD PDF (Enhanced) ──────────────────────────────────────────────
    public function downloadPdf(Request $request)
    {
        @ini_set('memory_limit', '1024M');
        if (!app()->runningInConsole()) {
            @set_time_limit(300);
        }

        $user = $this->authUser();
        $cashierId = $request->cashier_id;
        $isAdmin = in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']);
        $userModel = User::find($user['id']);
        $visibleIds = $userModel ? ($userModel->visible_cashiers ?? []) : [];
        if (is_string($visibleIds)) $visibleIds = json_decode($visibleIds, true) ?? [];
        $visibleIds = array_values(array_filter(array_map('intval', (array)$visibleIds)));
        
        // Normalize specific_date / date to from and to if not explicitly passed
        if ($request->filled('specific_date') && !$request->filled('from')) {
            $request->merge(['from' => $request->specific_date, 'to' => $request->specific_date]);
        } elseif ($request->filled('date') && !$request->filled('from')) {
            $request->merge(['from' => $request->date, 'to' => $request->date]);
        }

        if ($cashierId && $cashierId !== 'all') {
            $targetId = (int)$cashierId;
            if (!$isAdmin && $targetId !== (int)$user['id'] && !in_array($targetId, $visibleIds)) {
                abort(403, 'Unauthorized to download this cashier ledger.');
            }
            $targetUser = User::find($targetId);
            $targetName = $targetUser ? strtoupper($targetUser->name) : $user['name'];
            if (!$request->filled('site') && $targetUser && !empty($targetUser->branch)) {
                $request->merge(['site' => $targetUser->branch]);
            }
            return $this->generateCashierPdf($request, $targetId, $targetName);
        }

        if ($request->tab === 'team' || $request->team === 'all' || $cashierId === 'all') {
            $allOther = User::where('role', 'CASHIER')->where('status', 'ACTIVE')->get();
            $allowedIds = [$user['id']];
            foreach ($allOther as $c) {
                if ($isAdmin || in_array((int)$c->id, $visibleIds)) {
                    if (!in_array($c->id, $allowedIds)) {
                        $allowedIds[] = $c->id;
                    }
                }
            }
            return $this->generateCashierPdf($request, 0, 'TEAM LEDGER', $allowedIds);
        }

        // If Admin or Sub-Admin is downloading personal tab without specifying a specific cashier_id,
        // include all active cashiers so the generated PDF matches their ledger view
        if ($isAdmin && (!$cashierId || $cashierId === 'all')) {
            $allOther = User::where('role', 'CASHIER')->where('status', 'ACTIVE')->get();
            $allowedIds = [$user['id']];
            foreach ($allOther as $c) {
                if (!in_array($c->id, $allowedIds)) {
                    $allowedIds[] = $c->id;
                }
            }
            return $this->generateCashierPdf($request, 0, 'CASHIER STATEMENT', $allowedIds);
        }

        if (!$request->filled('site') && $userModel && !empty($userModel->branch)) {
            $request->merge(['site' => $userModel->branch]);
        }
        return $this->generateCashierPdf($request, $user['id'], $user['name']);
    }

    // ─── PROFILE ────────────────────────────────────────────────────────────
    public function profile()
    {
        return view('cashier.profile');
    }

    // ══════════════════════════════════════════════════════════════════════════
    // SHARED PDF GENERATION (used by cashier & admin)
    // ══════════════════════════════════════════════════════════════════════════
    public function generateCashierPdf(Request $request, int $userId, string $cashierName, $teamUserIds = null)
    {
        @ini_set('memory_limit', '1024M');
        if (!app()->runningInConsole()) {
            @set_time_limit(300);
        }

        if ($request->filled('specific_date') && !$request->filled('from')) {
            $from = Carbon::parse($request->specific_date)->startOfDay();
            $to   = Carbon::parse($request->specific_date)->endOfDay();
        } elseif ($request->filled('date') && !$request->filled('from')) {
            $from = Carbon::parse($request->date)->startOfDay();
            $to   = Carbon::parse($request->date)->endOfDay();
        } else {
            $from = $request->from ? Carbon::parse($request->from)->startOfDay() : null;
            $to   = $request->to   ? Carbon::parse($request->to)->endOfDay()     : null;
        }

        $targetUserModel = $userId > 0 ? \App\Models\User::find($userId) : null;
        $userBranch = $targetUserModel ? $targetUserModel->branch : null;

        $selectedSite = $request->site;
        if (empty($selectedSite) && !empty($userBranch)) {
            $selectedSite = $userBranch;
        }

        if ($teamUserIds !== null && is_array($teamUserIds)) {
            $query = Transaction::with(['bills', 'user'])->where(function($q) use ($teamUserIds, $userBranch) {
                $q->whereIn('user_id', $teamUserIds);
                if (!empty($userBranch)) {
                    $q->orWhere('site', $userBranch)
                      ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($userBranch))]);
                }
            })->orderByRaw('COALESCE(date, created_at) ASC')->orderBy('id', 'asc');
        } else {
            $query = Transaction::with(['bills', 'user'])->where(function($q) use ($userId, $userBranch) {
                if (!empty($userBranch)) {
                    $q->where('site', $userBranch)
                      ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($userBranch))])
                      ->orWhere('user_id', $userId);
                } else {
                    $q->where('user_id', $userId);
                }
            })->orderByRaw('COALESCE(date, created_at) ASC')->orderBy('id', 'asc');
        }

        if ($from && $to) {
            $query->where(function($dq) use ($from, $to) {
                $dq->where(function($sub) use ($from, $to) {
                    $sub->where(\DB::raw("COALESCE(date, created_at)"), '>=', $from)
                        ->where(\DB::raw("COALESCE(date, created_at)"), '<=', $to);
                })->orWhere(function($subDate) use ($from, $to) {
                    $subDate->whereDate(\DB::raw("COALESCE(date, created_at)"), '>=', $from->format('Y-m-d'))
                            ->whereDate(\DB::raw("COALESCE(date, created_at)"), '<=', $to->format('Y-m-d'));
                });
            });
        } elseif ($from) {
            $query->where(\DB::raw("COALESCE(date, created_at)"), '>=', $from);
        } elseif ($to) {
            $query->where(\DB::raw("COALESCE(date, created_at)"), '<=', $to);
        }

        if ($request->category && $request->category !== 'all') {
            $query->where('category', $request->category);
        }
        if ($selectedSite && $selectedSite !== 'all') {
            if ($userBranch && strtolower(trim($selectedSite)) === strtolower(trim($userBranch))) {
                $query->where(function($q) use ($selectedSite, $userId) {
                    $q->where('site', $selectedSite)
                      ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($selectedSite))])
                      ->orWhere(function($sub) use ($userId, $selectedSite) {
                          $sub->where('user_id', $userId)
                              ->where(function($s) use ($selectedSite) {
                                  $s->whereNull('site')
                                    ->orWhere('site', '')
                                    ->orWhere('site', $selectedSite)
                                    ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($selectedSite))]);
                              });
                      });
                });
            } else {
                $query->where(function($q) use ($selectedSite) {
                    $q->where('site', $selectedSite)
                      ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($selectedSite))]);
                });
            }
        }

        // Search Filter (Search Details, Note, Description, Reference, Amount, Date, Cashier Name)
        if ($request->filled('tx_ids')) {
            $txIds = array_values(array_filter(array_map('intval', explode(',', (string)$request->tx_ids))));
            if (!empty($txIds)) {
                $query->whereIn('id', $txIds);
            }
        } elseif ($request->filled('q')) {
            $searchTerm = trim((string) $request->q);
            $isSqlite = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite';
            $query->where(function($sq) use ($searchTerm, $isSqlite) {
                $sq->where('note', 'LIKE', "%{$searchTerm}%")
                   ->orWhere('description', 'LIKE', "%{$searchTerm}%")
                   ->orWhere('reference', 'LIKE', "%{$searchTerm}%")
                   ->orWhere('site', 'LIKE', "%{$searchTerm}%")
                   ->orWhere('category', 'LIKE', "%{$searchTerm}%")
                   ->orWhere('amount', 'LIKE', "%{$searchTerm}%");

                if ($isSqlite) {
                    $sq->orWhereRaw("strftime('%d-%m-%Y', date) LIKE ?", ["%{$searchTerm}%"])
                       ->orWhereRaw("strftime('%Y-%m-%d', date) LIKE ?", ["%{$searchTerm}%"]);
                } else {
                    $sq->orWhereRaw("DATE_FORMAT(COALESCE(date, created_at), '%d-%m-%Y') LIKE ?", ["%{$searchTerm}%"])
                       ->orWhereRaw("DATE_FORMAT(COALESCE(date, created_at), '%Y-%m-%d') LIKE ?", ["%{$searchTerm}%"]);
                }

                $sq->orWhereHas('user', function($uq) use ($searchTerm) {
                    $uq->where('name', 'LIKE', "%{$searchTerm}%");
                });
            });
        }

        $txs = $query->get();

        // Opening balance = sum of all transactions BEFORE the from date
        $openingBalance = $request->has('opening_balance') && $request->opening_balance !== ''
            ? (float) $request->opening_balance
            : 0.0;

        if ($from && !($request->has('opening_balance') && $request->opening_balance !== '')) {
            $prevQuery = ($teamUserIds !== null && is_array($teamUserIds))
                ? Transaction::whereIn('user_id', $teamUserIds)
                : Transaction::where(function($q) use ($userId, $userBranch) {
                    if (!empty($userBranch)) {
                        $q->where('site', $userBranch)
                          ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($userBranch))])
                          ->orWhere('user_id', $userId);
                    } else {
                        $q->where('user_id', $userId);
                    }
                });
            if ($selectedSite && $selectedSite !== 'all') {
                if ($userBranch && strtolower(trim($selectedSite)) === strtolower(trim($userBranch))) {
                    $prevQuery->where(function($q) use ($selectedSite, $userId) {
                        $q->where('site', $selectedSite)
                          ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($selectedSite))])
                          ->orWhere('user_id', $userId);
                    });
                } else {
                    $prevQuery->where(function($q) use ($selectedSite) {
                        $q->where('site', $selectedSite)
                          ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($selectedSite))]);
                    });
                }
            }
            $prevTxs = $prevQuery->where(\DB::raw("COALESCE(date, created_at)"), '<', $from)->get();
            $openingBalance = (float) $prevTxs->sum(fn($t) => $t->type === 'IN' ? $t->amount : -$t->amount);
        }

        // Build transaction rows with running balance and process bills
        $balanceMap = [];
        $isSearchExport = ($request->filled('q') || $request->filled('tx_ids'));

        if ($isSearchExport) {
            // Compute true running balance for each transaction so search results display their actual balance
            $chronQuery = ($teamUserIds !== null && is_array($teamUserIds))
                ? Transaction::whereIn('user_id', $teamUserIds)
                : Transaction::where(function($q) use ($userId, $userBranch) {
                    if (!empty($userBranch)) {
                        $q->where('site', $userBranch)
                          ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($userBranch))])
                          ->orWhere('user_id', $userId);
                    } else {
                        $q->where('user_id', $userId);
                    }
                });
            if ($selectedSite && $selectedSite !== 'all') {
                $chronQuery->where(function($q) use ($selectedSite) {
                    $q->where('site', $selectedSite)
                      ->orWhereRaw('LOWER(site) = ?', [strtolower(trim($selectedSite))]);
                });
            }
            $allChron = $chronQuery->orderByRaw('COALESCE(date, created_at) ASC')
                                   ->orderBy('id', 'asc')
                                   ->select(['id', 'type', 'amount'])
                                   ->get();
            $accum = 0.0;
            foreach ($allChron as $ac) {
                if ($ac->type === 'IN') {
                    $accum += (float)$ac->amount;
                } else {
                    $accum -= (float)$ac->amount;
                }
                $balanceMap[$ac->id] = $accum;
            }
        }

        $runningBalance = $openingBalance;
        $rows = [];
        $billPages = [];
        $billSeq = 1;

        foreach ($txs as $tx) {
            $openBal = $runningBalance;
            if ($tx->type === 'IN') {
                $runningBalance += $tx->amount;
            } else {
                $runningBalance -= $tx->amount;
            }
            $rowClosingBal = $isSearchExport && isset($balanceMap[$tx->id]) ? $balanceMap[$tx->id] : $runningBalance;

            $txDateObj = !empty($tx->date)
                ? ($tx->date instanceof \DateTimeInterface ? $tx->date : \Carbon\Carbon::parse($tx->date))
                : ($tx->created_at instanceof \DateTimeInterface ? $tx->created_at : ($tx->created_at ? \Carbon\Carbon::parse($tx->created_at) : now()));

            $formattedTxDate = $txDateObj->format('d M Y');
            $formattedAmount = ($tx->type === 'OUT' ? '-' : '+') . 'Rs. ' . number_format($tx->amount, 2);
            $catLabel = ucwords(str_replace('_', ' ', $tx->category ?? 'General'));

            $txBillsData = [];
            foreach ($tx->bills as $b) {
                $bPath = $b->absolute_path;
                $isImg = $b->isImage();

                $billInfo = [
                    'id'            => $b->id,
                    'file_type'     => $isImg ? 'image' : ($b->isPdf() ? 'pdf' : $b->file_type),
                    'is_image'      => $isImg,
                    'is_pdf'        => $b->isPdf(),
                    'original_name' => $b->original_name,
                    'absolute_path' => $bPath,
                    'base64_data'   => null,
                    'mime_type'     => $b->mime_type,
                    'tx_id'         => $tx->id,
                    'tx_date'       => $formattedTxDate,
                    'tx_cat'        => $catLabel,
                    'tx_amount'     => $formattedAmount,
                    'tx_note'       => $tx->note ?? ($tx->description ?? ''),
                    'seq'           => $billSeq++,
                ];

                $txBillsData[] = $billInfo;
                $billPages[] = $billInfo;
            }

            $rows[] = [
                'id'          => $tx->id,
                'date'        => $txDateObj,
                'category'    => strtoupper((string)($tx->category ?? '')),
                'note'        => strtoupper((string)($tx->note ?? '')),
                'description' => strtoupper((string)($tx->description ?? '')),
                'reference'   => strtoupper((string)($tx->reference ?? '')),
                'site'        => strtoupper((string)($tx->site ?? 'PPF')),
                'cashier_name'=> strtoupper((string)($tx->user?->name ?? 'UNKNOWN')),
                'type'        => $tx->type,
                'amount'      => (float) $tx->amount,
                'opening_bal' => $openBal,
                'closing_bal' => $rowClosingBal,
                'bills'       => $txBillsData,
            ];
        }

        $sumIn  = $txs->where('type', 'IN')->sum('amount');
        $sumOut = $txs->where('type', 'OUT')->sum('amount');

        $includeBills = $request->include_bills !== 'no';
        $showBalance = $request->show_balance !== 'no';

        $effectiveSite = ($selectedSite && $selectedSite !== 'all') ? $selectedSite : ($userBranch ?: 'ALL');

        $firstTxDate = $txs->first()?->date ? Carbon::parse($txs->first()->date) : ($txs->first()?->created_at ? Carbon::parse($txs->first()->created_at) : null);
        $lastTxDate  = $txs->last()?->date  ? Carbon::parse($txs->last()->date)  : ($txs->last()?->created_at  ? Carbon::parse($txs->last()->created_at)  : null);

        $formattedFromDate = $from ? $from->format('d M Y') : ($firstTxDate ? $firstTxDate->format('d M Y') : ($to ? $to->format('d M Y') : now()->format('d M Y')));
        $formattedToDate   = $to   ? $to->format('d M Y')   : ($lastTxDate  ? $lastTxDate->format('d M Y')  : now()->format('d M Y'));

        $data = [
            'reportId'       => $userId * 100 + rand(1, 99),
            'generatedOn'    => now()->timezone('Asia/Kolkata')->format('d M Y, h:i:s A'),
            'from'           => $from,
            'to'             => $to,
            'fromDate'       => $from ? $from->format('Y-m-d') : ($firstTxDate ? $firstTxDate->format('Y-m-d') : ($to ? $to->format('Y-m-d') : now()->format('Y-m-d'))),
            'toDate'         => $to   ? $to->format('Y-m-d')   : ($lastTxDate  ? $lastTxDate->format('Y-m-d')  : now()->format('Y-m-d')),
            'cashierName'    => strtoupper((string)$cashierName),
            'cashierId'      => $userId,
            'accountName'    => 'FOODS AND SPICES',
            'site'           => strtoupper((string)$effectiveSite),
            'category'       => strtoupper((string)($request->category && $request->category !== 'all' ? str_replace('_',' ',$request->category) : 'ALL')),
            'rows'           => $rows,
            'openingBalance' => $openingBalance,
            'closingBalance' => $runningBalance,
            'sumIn'          => $sumIn,
            'sumOut'         => $sumOut,
            'totalRecords'   => count($rows),
            'includeBills'   => $includeBills,
            'showBalance'    => $showBalance,
            'billPages'      => $billPages,
            'searchQuery'    => $request->filled('q') ? trim($request->q) : '',
        ];

        $branchName = $effectiveSite !== 'ALL'
            ? strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', $effectiveSite))
            : ($userBranch ? strtoupper(str_replace(' ', '_', $userBranch)) : 'ALL_BRANCHES');

        if (empty($from) && empty($to)) {
            $dateRangeStr = 'ALL_RECORDS';
        } elseif ($from && $to && $from->format('Y-m-d') !== $to->format('Y-m-d')) {
            $dateRangeStr = $formattedFromDate . 'TO' . $formattedToDate;
        } else {
            $dateRangeStr = $formattedFromDate;
        }

        $searchPrefix = '';
        if ($request->filled('q')) {
            $cleanQ = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', trim($request->q)));
            $searchPrefix = '_SEARCH_' . substr($cleanQ, 0, 20);
        }

        $filename = strtoupper('PPF_' . $branchName . $searchPrefix . '_' . $dateRangeStr) . '.pdf';

        // 1. Generate the main statement HTML with embedded receipt thumbnails via DomPDF
        $mainPdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.cashier-statement', $data);
        $mainPdf->setPaper('A4', 'portrait');
        $mainPdfContent = $mainPdf->output();

        // If bills are not requested, or there are no attachments to merge, return DomPDF directly
        if (!$includeBills || empty($billPages)) {
            return response($mainPdfContent, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        }

        // 2. Merge bill attachments using FPDI with fallback
        try {
            $merged = $this->mergePdfWithBills($mainPdfContent, $billPages);

            return response($merged, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('PDF bill merging failed: ' . $e->getMessage(), ['exception' => $e]);
            // Graceful fallback to statement PDF so download never crashes with 500
            return response($mainPdfContent, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        }
    }

    // ── FPDI MERGER ────────────────────────────────────────────────────────
    private function mergePdfWithBills(string $mainPdfContent, array $billPages): string
    {
        // Write main PDF to a temp file
        $tmpMain = tempnam(sys_get_temp_dir(), 'ppure_main_') . '.pdf';
        file_put_contents($tmpMain, $mainPdfContent);

        $tempFilesToClean = [$tmpMain];

        try {
            // Use FPDI to merge
            $fpdi = new \setasign\Fpdi\Fpdi();
            $fpdi->SetAutoPageBreak(false);

            // Import all pages of the main PDF (Portrait A4: 210mm x 297mm)
            $mainPageCount = $fpdi->setSourceFile($tmpMain);
            for ($i = 1; $i <= $mainPageCount; $i++) {
                $tpl = $fpdi->importPage($i);
                $fpdi->AddPage('P', 'A4');
                $fpdi->useTemplate($tpl, 0, 0, 210, 297);
            }

            // Now add each bill as a new page
            $billNum = 1;
            foreach ($billPages as $bill) {
                $absPath = TransactionBill::resolveDiskPath($bill['absolute_path'] ?? '') ?: ($bill['absolute_path'] ?? '');
                if (empty($absPath) || !file_exists($absPath)) {
                    $billNum++;
                    continue;
                }

                // Check if the file is actually a direct image (even if extension or file_type is .pdf)
                $isImage = false;
                $size = @getimagesize($absPath);
                if ($size && !empty($size[0]) && !empty($size[1])) {
                    $isImage = true;
                }

                if ($isImage || $bill['file_type'] !== 'pdf') {
                    // Image bill (JPEG, PNG, WEBP, or renamed image)
                    $this->renderImageOnFpdi($fpdi, $absPath, $bill, $billNum, count($billPages), $tempFilesToClean);
                } else {
                    // PDF Document
                    $imported = false;

                    // 1. Try direct FPDI import
                    try {
                        $billPageCount = $fpdi->setSourceFile($absPath);
                        for ($p = 1; $p <= $billPageCount; $p++) {
                            $tpl = $fpdi->importPage($p);
                            $fpdi->AddPage('P', 'A4');
                            $this->fpdiAddBillHeader($fpdi, $bill, $billNum, count($billPages));
                            $fpdi->useTemplate($tpl, 5, 30, 200, 250);
                        }
                        $imported = true;
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("Direct FPDI import failed for bill ID " . ($bill['id'] ?? 'unknown') . ": " . $e->getMessage());
                    }

                    // 2. Try converting PDF 1.5+ to PDF 1.4 using qpdf or gs if available
                    if (!$imported) {
                        $convertedPdf = $this->tryConvertPdfToV14($absPath);
                        if ($convertedPdf && file_exists($convertedPdf)) {
                            $tempFilesToClean[] = $convertedPdf;
                            try {
                                $billPageCount = $fpdi->setSourceFile($convertedPdf);
                                for ($p = 1; $p <= $billPageCount; $p++) {
                                    $tpl = $fpdi->importPage($p);
                                    $fpdi->AddPage('P', 'A4');
                                    $this->fpdiAddBillHeader($fpdi, $bill, $billNum, count($billPages));
                                    $fpdi->useTemplate($tpl, 5, 30, 200, 250);
                                }
                                $imported = true;
                            } catch (\Throwable $e) {
                                \Illuminate\Support\Facades\Log::warning("FPDI import of converted PDF failed: " . $e->getMessage());
                            }
                        }
                    }

                    // 3. Try Imagick extension if installed
                    if (!$imported && extension_loaded('imagick')) {
                        try {
                            $im = new \Imagick();
                            $im->setResolution(150, 150);
                            $im->readImage($absPath);
                            foreach ($im as $page) {
                                $page->setImageFormat('jpeg');
                                $tmpJpg = tempnam(sys_get_temp_dir(), 'ppure_im_') . '.jpg';
                                $page->writeImage($tmpJpg);
                                $tempFilesToClean[] = $tmpJpg;
                                $this->renderImageOnFpdi($fpdi, $tmpJpg, $bill, $billNum, count($billPages), $tempFilesToClean);
                            }
                            $imported = true;
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning("Imagick PDF render failed: " . $e->getMessage());
                        }
                    }

                    // 4. Try extracting embedded images from PDF stream (e.g. mobile scan / WhatsApp image saved as PDF)
                    if (!$imported) {
                        $extractedImages = $this->extractImagesFromPdf($absPath);
                        if (!empty($extractedImages)) {
                            foreach ($extractedImages as $imgFile) {
                                $tempFilesToClean[] = $imgFile;
                                $this->renderImageOnFpdi($fpdi, $imgFile, $bill, $billNum, count($billPages), $tempFilesToClean);
                            }
                            $imported = true;
                        }
                    }

                    // 5. Fallback page if file cannot be parsed or merged
                    if (!$imported) {
                        try {
                            $fpdi->AddPage('P', 'A4');
                            $this->fpdiAddBillHeader($fpdi, $bill, $billNum, count($billPages));
                            $fpdi->SetFont('Helvetica', '', 10);
                            $fpdi->SetXY(15, 60);
                            $fpdi->Cell(180, 10, 'Attachment could not be rendered: ' . ($bill['original_name'] ?? 'PDF Document'), 0, 1, 'L');
                            $fpdi->SetFont('Helvetica', '', 8);
                            $fpdi->SetXY(15, 70);
                            $fpdi->SetTextColor(100, 100, 100);
                            $fpdi->Cell(180, 8, 'Note: The PDF format or version is not supported for direct merging.', 0, 1, 'L');
                            $fpdi->SetTextColor(0, 0, 0);
                        } catch (\Throwable $ignored) {}
                    }
                }
                $billNum++;
            }

            return $fpdi->Output('', 'S');
        } finally {
            foreach ($tempFilesToClean as $tf) {
                if (file_exists($tf)) {
                    @unlink($tf);
                }
            }
        }
    }

    private function renderImageOnFpdi(\setasign\Fpdi\Fpdi $fpdi, string $imgPath, array $bill, int $billNum, int $totalBills, array &$tempFilesToClean): void
    {
        $fpdi->AddPage('P', 'A4');
        $this->fpdiAddBillHeader($fpdi, $bill, $billNum, $totalBills);

        try {
            $ext = strtoupper(pathinfo($imgPath, PATHINFO_EXTENSION));
            if ($ext === 'JPG') $ext = 'JPEG';

            $size = @getimagesize($imgPath);
            if ($size && !empty($size['mime'])) {
                if ($size['mime'] === 'image/jpeg') $ext = 'JPEG';
                elseif ($size['mime'] === 'image/png') $ext = 'PNG';
                elseif ($size['mime'] === 'image/gif') $ext = 'GIF';
                elseif ($size['mime'] === 'image/webp') $ext = 'WEBP';
                elseif ($size['mime'] === 'image/bmp') $ext = 'BMP';
            }

            // Convert WEBP/BMP/AVIF/GIF to temporary JPEG if GD is available
            if ((in_array($ext, ['WEBP', 'BMP', 'AVIF', 'GIF']) || !in_array($ext, ['JPEG', 'PNG'])) && extension_loaded('gd')) {
                $imgData = @file_get_contents($imgPath);
                if ($imgData) {
                    $im = @imagecreatefromstring($imgData);
                    if ($im) {
                        $tmpJpg = tempnam(sys_get_temp_dir(), 'ppure_bill_img_') . '.jpg';
                        imagejpeg($im, $tmpJpg, 90);
                        imagedestroy($im);
                        $tempFilesToClean[] = $tmpJpg;
                        $imgPath = $tmpJpg;
                        $ext = 'JPEG';
                        $size = @getimagesize($imgPath);
                    }
                }
            }

            $imgW = ($size && $size[0] > 0) ? $size[0] : 210;
            $imgH = ($size && $size[1] > 0) ? $size[1] : 297;
            $maxW = 200;
            $maxH = 250;
            $ratio = min($maxW / $imgW, $maxH / $imgH);
            $drawW = $imgW * $ratio;
            $drawH = $imgH * $ratio;
            $x = (210 - $drawW) / 2;
            $fpdi->Image($imgPath, $x, 35, $drawW, $drawH, $ext);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Could not render image bill: " . $e->getMessage());
            $fpdi->SetFont('Helvetica', '', 10);
            $fpdi->SetXY(15, 60);
            $fpdi->Cell(180, 10, 'Could not load image: ' . ($bill['original_name'] ?? 'Bill attachment'));
        }
    }

    private function tryConvertPdfToV14(string $pdfPath): ?string
    {
        // 1. Try qpdf (fast, unwraps object streams into standard PDF 1.4)
        $tmpOutput = tempnam(sys_get_temp_dir(), 'ppure_qpdf_') . '.pdf';
        $cmd = 'qpdf --compatibility-level=1.4 ' . escapeshellarg($pdfPath) . ' ' . escapeshellarg($tmpOutput) . ' 2>&1';
        @exec($cmd, $out, $ret);
        if ($ret === 0 && file_exists($tmpOutput) && filesize($tmpOutput) > 500) {
            return $tmpOutput;
        }
        @unlink($tmpOutput);

        // 2. Try Ghostscript (gs / gswin64c)
        $gsBin = stripos(PHP_OS, 'WIN') !== false ? 'gswin64c' : 'gs';
        $tmpOutput = tempnam(sys_get_temp_dir(), 'ppure_gs_') . '.pdf';
        $cmd = $gsBin . ' -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dNOPAUSE -dQUIET -dBATCH -sOutputFile=' . escapeshellarg($tmpOutput) . ' ' . escapeshellarg($pdfPath) . ' 2>&1';
        @exec($cmd, $out, $ret);
        if ($ret === 0 && file_exists($tmpOutput) && filesize($tmpOutput) > 500) {
            return $tmpOutput;
        }
        @unlink($tmpOutput);

        return null;
    }

    private function extractImagesFromPdf(string $pdfPath): array
    {
        $content = @file_get_contents($pdfPath);
        if (!$content || strlen($content) < 100) {
            return [];
        }

        $extractedFiles = [];
        $offset = 0;
        $maxImages = 10;
        $found = 0;

        // Search for embedded JPEG streams (SOI \xFF\xD8\xFF to EOI \xFF\xD9)
        while ($found < $maxImages && ($start = strpos($content, "\xFF\xD8\xFF", $offset)) !== false) {
            $end = strpos($content, "\xFF\xD9", $start + 3);
            if ($end === false) {
                break;
            }

            $length = ($end + 2) - $start;
            if ($length > 2048) {
                $candidate = substr($content, $start, $length);
                $size = @getimagesizefromstring($candidate);
                if ($size && $size[0] >= 80 && $size[1] >= 80) {
                    $tmpJpg = tempnam(sys_get_temp_dir(), 'ppure_ext_') . '.jpg';
                    file_put_contents($tmpJpg, $candidate);
                    $extractedFiles[] = $tmpJpg;
                    $found++;
                    $offset = $end + 2;
                    continue;
                }
            }
            $offset = $start + 3;
        }

        if (!empty($extractedFiles)) {
            return $extractedFiles;
        }

        // Search in FlateDecode streams if direct scan found nothing
        if (preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $content, $matches)) {
            foreach ($matches[1] as $streamData) {
                if (strlen($streamData) < 200) continue;

                $decompressed = @gzuncompress($streamData);
                if (!$decompressed) {
                    $decompressed = @gzinflate($streamData);
                }

                if ($decompressed && strlen($decompressed) > 2000) {
                    $start = strpos($decompressed, "\xFF\xD8\xFF");
                    if ($start !== false) {
                        $end = strrpos($decompressed, "\xFF\xD9");
                        if ($end !== false && $end > $start) {
                            $candidate = substr($decompressed, $start, ($end + 2) - $start);
                            $size = @getimagesizefromstring($candidate);
                            if ($size && $size[0] >= 80 && $size[1] >= 80) {
                                $tmpJpg = tempnam(sys_get_temp_dir(), 'ppure_ext_') . '.jpg';
                                file_put_contents($tmpJpg, $candidate);
                                $extractedFiles[] = $tmpJpg;
                                if (count($extractedFiles) >= $maxImages) break;
                            }
                        }
                    }
                }
            }
        }

        return $extractedFiles;
    }

    private function fpdiAddBillHeader(\setasign\Fpdi\Fpdi $fpdi, array $bill, int $num, int $total): void
    {
        // Dark header bar
        $fpdi->SetFillColor(26, 39, 68);
        $fpdi->Rect(0, 0, 210, 24, 'F');

        $fpdi->SetFont('Helvetica', 'B', 11);
        $fpdi->SetTextColor(255, 255, 255);
        $fpdi->SetXY(5, 5);
        $fpdi->Cell(140, 6, strtoupper('PPF - Bill Attachment'));

        $fpdi->SetFont('Helvetica', '', 8);
        $fpdi->SetXY(5, 13);
        $fpdi->Cell(60, 5, strtoupper('Txn #' . $bill['tx_id'] . ' | ' . $bill['tx_date']));

        $rawAmount = (string)($bill['tx_amount'] ?? '');
        // Clean currency string to prevent Unicode/mojibake corruption in Helvetica (e.g. â,¹)
        $cleanAmount = str_replace(['â,¹', 'â‚¹', '₹'], 'Rs. ', $rawAmount);
        $cleanAmount = preg_replace('/Rs\.\s*/i', 'Rs. ', $cleanAmount);

        $fpdi->SetXY(75, 13);
        $fpdi->Cell(60, 5, 'AMOUNT: ' . $cleanAmount);

        // Bill number top-right
        $fpdi->SetFont('Helvetica', 'B', 9);
        $fpdi->SetXY(155, 8);
        $fpdi->Cell(50, 6, strtoupper('Bill ' . $num . ' of ' . $total), 0, 0, 'R');

        // Reset text color
        $fpdi->SetTextColor(0, 0, 0);
    }

    // ── HELPERS ────────────────────────────────────────────────────────────
    private function saveBillFile($file, int $txId, int $sortOrder): TransactionBill
    {
        $mime = $file->getMimeType();
        $type = str_starts_with($mime, 'image/') ? 'image' : 'pdf';
        $ext  = $file->getClientOriginalExtension();
        $name = $file->getClientOriginalName();
        $path = $file->storeAs("bills/{$txId}", uniqid() . '.' . $ext, 'public');

        $bill = TransactionBill::create([
            'transaction_id' => $txId,
            'file_path'      => $path,
            'file_type'      => $type,
            'original_name'  => $name,
            'mime_type'      => $mime,
            'file_size'      => $file->getSize(),
            'sort_order'     => $sortOrder,
        ]);

        // Automatically mirror into deploy-safe bills_vault + MySQL transaction_bill_backups for zero-data-loss self-healing
        $rawBytes = @file_get_contents($file->getRealPath());
        if ($rawBytes === false || strlen($rawBytes) < 10) {
            try {
                $diskPath = Storage::disk('public')->path($path);
                if (@is_file($diskPath)) {
                    $rawBytes = @file_get_contents($diskPath);
                }
            } catch (\Throwable $ignored) {}
        }
        if ($rawBytes !== false && strlen($rawBytes) >= 10) {
            TransactionBill::writeBinaryToBillDirectories($path, $rawBytes);
            TransactionBill::storeDbBackup($path, $rawBytes, $bill->id, $txId, $mime);
        }

        return $bill;
    }

    /**
     * @param Transaction|object $t
     */
    private function txToArray($t): array
    {
        return [
            'id'           => $t->id,
            'user_id'      => $t->user_id,
            'cashier_name' => strtoupper($t->user?->name ?? ($this->authUser()['name'] ?? 'Unknown')),
            'type'         => $t->type,
            'amount'       => $t->amount,
            'balance'      => isset($t->running_balance) ? (float)$t->running_balance : null,
            'category'     => $t->category,
            'note'         => $t->note,
            'reference'    => $t->reference,
            'site'         => $t->site ?: ($t->user?->branch ?? null),
            'user_branch'  => $t->user?->branch ?? null,
            'description'  => $t->description,
            'date'        => ($t->date ? \Carbon\Carbon::parse($t->date) : $t->created_at)->timezone('Asia/Kolkata')->toIso8601String(),
            'bills'       => $t->bills->map(fn($b) => [
                'id'            => $b->id,
                'original_name' => $b->original_name,
                'file_type'     => $b->file_type,
                'url'           => $b->url,
            ])->toArray(),
        ];
    }

    public function clearLedger(Request $request)
    {
        $user = $this->authUser();
        if (!in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized. Only Admin can clear cashier ledger data.'], 403);
            }
            abort(403, 'Unauthorized.');
        }

        try {
            Schema::disableForeignKeyConstraints();
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        } catch (\Throwable $e) {}

        $tables = [
            'transaction_bills',
            'transaction_logs',
            'transactions',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                try {
                    DB::table($table)->truncate();
                } catch (\Throwable $e) {
                    DB::table($table)->delete();
                }
            }
        }

        try {
            Schema::enableForeignKeyConstraints();
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        } catch (\Throwable $e) {}

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'All cashier ledger transactions, bills, and logs have been successfully cleared!'
            ]);
        }

        return redirect()->back()->with('success', 'All cashier ledger transactions, bills, and logs have been successfully cleared!');
    }
}
