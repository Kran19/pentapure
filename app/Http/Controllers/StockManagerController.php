<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Stock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockManagerController extends Controller
{
    private function authUser(): array
    {
        return session('auth_user') ?? ['id' => null, 'name' => 'Stock Manager', 'role' => 'STOCK_MANAGER'];
    }

    private function normalizeGradeInput(?string $grade, bool $treatAllAsNull = false): ?string
    {
        $trimmed = trim((string) ($grade ?? ''));
        $upper = strtoupper($trimmed);

        if ($upper === 'ALL' || $upper === 'ALL GRADES') {
            return $treatAllAsNull ? null : 'NONE';
        }

        if (in_array($upper, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true)) {
            return 'NONE';
        }

        return $trimmed;
    }

    // ── HOME: Dashboard summary ────────────────────────────────────────────
    public function home()
    {
        $user = $this->authUser();
        $aggregatedStock = $this->getAggregatedLiveStock()
            ->unique(fn ($s) => ($s->productId ?? '') . '_' . ($s->grade ?? '') . '_' . ($s->stage ?? ''));

        $liveStock = $aggregatedStock
            ->filter(fn($item) => (float)$item->quantity > 0)
            ->map(fn($item) => [
                'productId' => $item->productId,
                'name'      => $item->name,
                'unit'      => $item->unit,
                'type'      => $item->type ?? null,
                'stage'     => $item->stage,
                'grade'     => $item->grade,
                'quantity'  => (float)$item->quantity,
            ])
            ->values()
            ->toArray();
        
        $totalItems = count($liveStock);
        $totalNetQty = array_sum(array_column($liveStock, 'quantity'));

        $todayStr = Carbon::now('Asia/Kolkata')->toDateString();

        $todayInward = Stock::whereRaw('DATE(COALESCE(date, created_at)) = ?', [$todayStr])
            ->where('transaction_type', 'IN')
            ->sum('quantity');

        $todayOutward = Stock::whereRaw('DATE(COALESCE(date, created_at)) = ?', [$todayStr])
            ->where('transaction_type', 'OUT')
            ->sum('quantity');

        $pendingPOs = PurchaseOrder::where('status', 'PENDING')->count();

        $isLowStockItem = function ($s): bool {
            $limit = (float) ($s->alert_limit ?? $s->threshold ?? 0);
            return $limit > 0 && (float) ($s->quantity ?? 0) <= $limit;
        };

        $lowRawCount       = $aggregatedStock->where('stage', 'RAW')->filter($isLowStockItem)->count();
        $lowSemiCount      = $aggregatedStock->where('stage', 'SEMI')->filter($isLowStockItem)->count();
        $lowFinishedCount  = $aggregatedStock->filter(fn ($s) => in_array($s->stage, ['FINISHED', 'FG'], true))->filter($isLowStockItem)->count();
        $lowPackagingCount = $aggregatedStock->filter(fn ($s) => in_array($s->stage, ['PACKAGING', 'PKG', 'PM'], true))->filter($isLowStockItem)->count();

        $pageData = compact('totalItems', 'totalNetQty', 'todayInward', 'todayOutward', 'pendingPOs', 'liveStock', 'lowRawCount', 'lowSemiCount', 'lowFinishedCount', 'lowPackagingCount');

        return view('stock_manager.home', compact('pageData'));
    }

    // ── ACTION: Stock Inward & Stock Outward Tabs ──────────────────────────
    public function action()
    {
        $user = $this->authUser();
        $products = Product::with('grades')->where('is_active', true)->orderBy('name', 'asc')->get();
        $liveStock = $this->getAllLiveStock();
        $locations = Location::orderBy('name')->pluck('name')->toArray();
        if (empty($locations)) {
            $locations = ['Main Warehouse', 'Warehouse A', 'Warehouse B', 'Rack 1', 'Cold Room'];
        }

        $purchaseOrders = PurchaseOrder::with('product')
            ->where('status', 'DONE')
            ->orderByDesc('created_at')
            ->get();

        $pageData = [
            'products' => $products,
            'liveStock' => $liveStock,
            'locations' => $locations,
            'purchaseOrders' => $purchaseOrders,
        ];

        return view('stock_manager.action', compact('pageData'));
    }

    /**
     * Resolve the effective Stock entry timestamp in Asia/Kolkata.
     * Supports live current-time mode as well as backdated date & time selection.
     */
    private function resolveEntryDateTime(Request $request): Carbon
    {
        $nowIst = Carbon::now('Asia/Kolkata');

        if ($request->boolean('is_live_time') || (!$request->filled('entry_date') && !$request->filled('entry_time'))) {
            return $nowIst->copy();
        }

        $dateStr = trim((string) ($request->input('entry_date') ?: $nowIst->format('Y-m-d')));
        $parsedDateOnly = Carbon::parse($dateStr, 'Asia/Kolkata')->startOfDay();

        if ($parsedDateOnly->gt($nowIst->copy()->startOfDay())) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'entry_date' => ['Entry date cannot be in the future.'],
            ]);
        }

        if ($request->filled('entry_time')) {
            $timeStr = trim((string) $request->input('entry_time'));
            if (strlen($timeStr) === 5) {
                $seconds = ($dateStr === $nowIst->format('Y-m-d') && $timeStr === $nowIst->format('H:i'))
                    ? $nowIst->format('s')
                    : '00';
                $timeStr .= ':' . $seconds;
            }
            $entryDateTime = Carbon::parse("{$dateStr} {$timeStr}", 'Asia/Kolkata');
        } else {
            $entryDateTime = $parsedDateOnly->isToday()
                ? $nowIst->copy()
                : Carbon::parse($dateStr, 'Asia/Kolkata')->setTime(23, 59, 0);
        }

        if ($entryDateTime->gt($nowIst->copy()->addMinutes(2))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'entry_time' => ['Entry date and time cannot be in the future.'],
            ]);
        }

        if ($entryDateTime->gt($nowIst)) {
            return $nowIst->copy();
        }

        return $entryDateTime;
    }

    // ── POST: Store Stock Inward ───────────────────────────────────────────
    public function storeInward(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity'   => 'nullable|numeric|min:0.001',
            'stage'      => 'nullable|string|in:RAW,SEMI,FINISHED,PACKAGING',
            'grade'      => 'nullable|string|max:50',
            'location'   => 'nullable|string',
            'notes'      => 'required|string|max:1000',
            'entry_date' => 'nullable|date',
            'entry_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'is_live_time' => 'nullable|boolean',
            'location_splits' => 'nullable|array',
            'location_splits.*.location' => 'required_with:location_splits|string',
            'location_splits.*.quantity' => 'required_with:location_splits|numeric|min:0.001',
        ], [
            'notes.required' => 'Notes is required. Please enter notes.',
        ]);

        if (trim((string) $request->input('notes', '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'notes' => ['Notes is required. Please enter notes.'],
            ]);
        }

        $entryDateTime = $this->resolveEntryDateTime($request);
        $recordedAt = Carbon::now('Asia/Kolkata');
        $hasRecordedAt = \Illuminate\Support\Facades\Schema::hasColumn('stocks', 'recorded_at');

        $user = $this->authUser();
        $product = Product::findOrFail($request->product_id);
        $stage = $request->stage ?: ($product->type ?: 'RAW');

        $locationSplits = $request->location_splits;
        if (empty($locationSplits) && $request->quantity) {
            $locationSplits = [
                ['location' => $request->location ?: 'Main Warehouse', 'quantity' => (float)$request->quantity]
            ];
        }

        if (empty($locationSplits)) {
            return response()->json(['success' => false, 'message' => 'Please select at least one location and enter a valid quantity.'], 422);
        }

        DB::transaction(function() use ($request, $user, $product, $stage, $locationSplits, $entryDateTime, $recordedAt, $hasRecordedAt) {
            $notes = trim($request->notes ?? '');
            
            $refType = $request->reference_type;
            if ($refType === 'PO' && $request->po_id) {
                $po = PurchaseOrder::find($request->po_id);
                if ($po) $notes .= ($notes ? ' | ' : '') . "PO Ref: #" . $po->id;
            } elseif ($refType === 'Other' && !empty($request->other_note)) {
                $notes .= ($notes ? ' | ' : '') . trim($request->other_note);
            }

            if ($notes === '') {
                $notes = 'INWARD BY STOCK MANAGER';
            }

            foreach ($locationSplits as $split) {
                $locName = trim($split['location'] ?? 'Main Warehouse');
                $qty = (float) ($split['quantity'] ?? 0);
                if ($qty <= 0) continue;

                $locationId = Location::firstOrCreate(['name' => $locName])->id;

                $stock = new Stock([
                    'product_id'       => $product->id,
                    'user_id'          => $user['id'],
                    'stage'            => $stage,
                    'grade'            => $this->normalizeGradeInput($request->grade),
                    'location_id'      => $locationId,
                    'quantity'         => $qty,
                    'transaction_type' => 'IN',
                    'date'             => $entryDateTime,
                    'notes'            => $notes,
                ]);
                if ($hasRecordedAt) {
                    $stock->recorded_at = $recordedAt;
                }
                $stock->created_at = $entryDateTime;
                $stock->updated_at = $recordedAt;
                $stock->save();
            }
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Stock inward recorded successfully!']);
        }

        return redirect()->back()->with('success', 'Stock inward recorded successfully!');
    }

    // ── POST: Store Stock Outward ──────────────────────────────────────────
    public function storeOutward(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity'   => 'nullable|numeric|min:0.001',
            'stage'      => 'nullable|string',
            'grade'      => 'nullable|string|max:50',
            'location'   => 'nullable|string',
            'notes'      => 'required|string|max:1000',
            'entry_date' => 'nullable|date',
            'entry_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'is_live_time' => 'nullable|boolean',
            'location_splits' => 'nullable|array',
            'location_splits.*.location' => 'required_with:location_splits|string',
            'location_splits.*.quantity' => 'required_with:location_splits|numeric|min:0.001',
        ], [
            'notes.required' => 'Notes is required. Please enter notes.',
        ]);

        if (trim((string) $request->input('notes', '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'notes' => ['Notes is required. Please enter notes.'],
            ]);
        }

        $entryDateTime = $this->resolveEntryDateTime($request);
        $recordedAt = Carbon::now('Asia/Kolkata');
        $hasRecordedAt = \Illuminate\Support\Facades\Schema::hasColumn('stocks', 'recorded_at');

        $user = $this->authUser();
        $product = Product::findOrFail($request->product_id);
        $stage = ($request->stage && in_array($request->stage, ['RAW', 'SEMI', 'FINISHED', 'PACKAGING'])) ? $request->stage : ($product->type ?: 'RAW');
        $grade = $this->normalizeGradeInput($request->grade, true);

        $locationSplits = $request->location_splits;
        if (empty($locationSplits) && $request->quantity) {
            $locationSplits = [
                ['location' => $request->location ?: 'Main Warehouse', 'quantity' => (float)$request->quantity]
            ];
        }

        if (empty($locationSplits)) {
            return response()->json(['success' => false, 'message' => 'Please select at least one location and enter a valid quantity.'], 422);
        }

        $totalQtyToOutward = array_sum(array_column($locationSplits, 'quantity'));

        // Check if enough stock exists overall
        $stockQuery = DB::table('stocks')
            ->where('stage', $stage)
            ->where('product_id', $request->product_id);

        if ($grade) {
            $stockQuery->where(function($q) use ($grade) {
                if (in_array(strtoupper(trim((string)$grade)), ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true)) {
                    $q->where('grade', 'NONE')->orWhereNull('grade')->orWhere('grade', '')->orWhereIn(DB::raw("UPPER(TRIM(grade))"), ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-']);
                } else {
                    $q->where('grade', $grade);
                }
            });
        }

        $netStock = (float) ($stockQuery
            ->selectRaw("SUM(CASE WHEN transaction_type = 'IN' THEN quantity ELSE -quantity END) as net")
            ->value('net') ?? 0);

        if ($netStock < $totalQtyToOutward) {
            return response()->json(['success' => false, 'message' => "Insufficient {$stage} stock. Total requested: {$totalQtyToOutward} kg, Available: {$netStock} kg"], 400);
        }

        DB::transaction(function() use ($request, $user, $stage, $grade, $locationSplits, $entryDateTime, $recordedAt, $hasRecordedAt) {
            $notes = trim($request->notes ?? '');
            if ($notes === '') {
                $notes = 'OUTWARD BY STOCK MANAGER';
            }

            foreach ($locationSplits as $split) {
                $locName = trim($split['location'] ?? 'Main Warehouse');
                $qty = (float) ($split['quantity'] ?? 0);
                if ($qty <= 0) continue;

                $locationId = Location::firstOrCreate(['name' => $locName])->id;

                $stock = new Stock([
                    'product_id'       => $request->product_id,
                    'user_id'          => $user['id'],
                    'stage'            => $stage,
                    'grade'            => $grade ?: 'NONE',
                    'location_id'      => $locationId,
                    'quantity'         => $qty,
                    'transaction_type' => 'OUT',
                    'date'             => $entryDateTime,
                    'notes'            => $notes,
                ]);
                if ($hasRecordedAt) {
                    $stock->recorded_at = $recordedAt;
                }
                $stock->created_at = $entryDateTime;
                $stock->updated_at = $recordedAt;
                $stock->save();
            }
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Stock outward recorded successfully!']);
        }

        return redirect()->back()->with('success', 'Stock outward recorded successfully!');
    }

    // ── LIVE STOCK: Admin-like Live Stock view ────────────────────────────
    public function stock()
    {
        $allStock = $this->getAggregatedLiveStock();

        $allProducts = Product::with('grades')
            ->orderBy('name', 'asc')
            ->get();

        $stockLogsByKey = Stock::with(['user:id,name', 'product:id,name,unit'])
            ->orderByRaw('COALESCE(date, created_at) DESC')
            ->orderByDesc('id')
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
                'date' => $log->date ? Carbon::parse($log->date)->timezone('Asia/Kolkata')->format('d M Y, h:i A') : optional($log->created_at)->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'created_at' => ($log->date ? Carbon::parse($log->date) : $log->created_at)?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ])->values());

        $allLocations = Location::orderBy('name')->get(['id', 'name']);
        $primaryLocName = $allLocations->first(fn($l) => in_array(strtoupper(trim($l->name)), ['MAIN WAREHOUSE', 'DEFAULT', 'GENERAL', 'WAREHOUSE', 'MAIN']))?->name ?: $allLocations->first()?->name;

        $locationMappings = $this->getLocationAndUnassignedMappings($primaryLocName, $allStock);

        $pageData = [
            'allStock' => $allStock,
            'allProducts' => $allProducts,
            'stockLogsByKey' => $stockLogsByKey,
            'locationMappings' => $locationMappings,
        ];

        $isReadOnly = view()->shared('isReadOnly') ?? false;

        return view('stock_manager.stock', compact('pageData', 'isReadOnly'));
    }

    /**
     * Helper to get aggregated live stock cleanly across all SQL modes.
     */
    protected function getAggregatedLiveStock(): \Illuminate\Support\Collection
    {
        $rawStockAgg = DB::table('stocks')
            ->selectRaw("
                stocks.product_id,
                stocks.stage,
                stocks.grade,
                SUM(CASE WHEN stocks.transaction_type = 'IN' THEN stocks.quantity ELSE -stocks.quantity END) as quantity
            ")
            ->groupBy('stocks.product_id', 'stocks.stage', 'stocks.grade')
            ->get();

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
        $hasLimitRate = \Illuminate\Support\Facades\Schema::hasColumn('stock_limits', 'rate');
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

        $allStock = collect();
        $dedupByKey = [];

        foreach ($stockAggMap as $key => $agg) {
            $product = $products->get($agg['product_id']);
            if (!$product) {
                continue;
            }

            $lim = $limitsMap[$key] ?? null;
            $limitRate = $hasLimitRate && $lim ? (float)($lim->rate ?? 0) : 0;
            $rate = $limitRate > 0 ? $limitRate : (float)($product->rate ?? 0);

            $alertLim = $lim ? (float)($lim->alert_limit ?? 0) : 0;
            $thresh = (float)($product->threshold ?? 0);
            $hasExplicitZeroLimit = $lim !== null && $alertLim <= 0 && (!isset($lim->rate) || $lim->rate === null);
            $alertLimit = ($lim !== null && ($alertLim > 0 || $hasExplicitZeroLimit)) ? $alertLim : $thresh;

            $normName = strtoupper(trim((string)$product->name));
            $dedupKey = "{$normName}_{$agg['stage']}_{$agg['grade']}";

            if (isset($dedupByKey[$dedupKey])) {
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
    protected function getLocationAndUnassignedMappings(?string $primaryLocName, ?\Illuminate\Support\Collection $allStock = null): array
    {
        if ($allStock === null) {
            $allStock = $this->getAggregatedLiveStock();
        }

        $rawLocationStock = DB::table('stocks')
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
            ")
            ->groupBy('stocks.product_id', 'norm_stage', 'norm_grade', 'locations.name')
            ->havingRaw("SUM(CASE WHEN stocks.transaction_type = 'IN' THEN stocks.quantity ELSE -stocks.quantity END) > 0")
            ->get();

        $rawUnassignedStock = DB::table('stocks')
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
            ")
            ->groupBy('stocks.product_id', 'norm_stage', 'norm_grade')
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
            $primaryIdByName = [];
            foreach ($allStock as $s) {
                $pId = $s->productId ?? $s->product_id ?? null;
                $normName = strtoupper(trim((string)($s->name ?? '')));
                $st = strtoupper(trim((string)($s->stage ?? '')));
                if (in_array($st, ['FG', 'FINISHED'])) $st = 'FINISHED';
                elseif (in_array($st, ['PKG', 'PM', 'PACKAGING'])) $st = 'PACKAGING';
                $normG = strtoupper(trim((string)($s->grade ?? '')));
                if (in_array($normG, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'])) $normG = 'NONE';
                if ($pId && $normName !== '') {
                    $primaryIdByName["{$normName}_{$st}_{$normG}"] = ['id' => $pId, 'grade' => $normG];
                }
            }

            if (!empty($primaryIdByName)) {
                $allProds = DB::table('products')->get(['id', 'name']);
                foreach ($allProds as $p) {
                    $pNorm = strtoupper(trim((string) $p->name));
                    foreach (['RAW', 'SEMI', 'FINISHED', 'PACKAGING'] as $st) {
                        foreach ($primaryIdByName as $nKey => $primaryInfo) {
                            $primaryId = $primaryInfo['id'];
                            $normG = $primaryInfo['grade'];
                            if ($nKey === "{$pNorm}_{$st}_{$normG}" && (int) $p->id !== (int) $primaryId) {
                                $srcK1 = "{$p->id}_{$normG}_{$st}";
                                $dstK1 = "{$primaryId}_{$normG}_{$st}";
                                if (!empty($locationMappings[$srcK1])) {
                                    foreach ($locationMappings[$srcK1] as $locName => $lQty) {
                                        $locationMappings[$dstK1][$locName] = ($locationMappings[$dstK1][$locName] ?? 0) + $lQty;
                                        $locationMappings["{$primaryId}__{$st}"][$locName] = ($locationMappings["{$primaryId}__{$st}"][$locName] ?? 0) + $lQty;
                                    }
                                }
                            }
                        }
                    }
                }
            }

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

    // ── PO: Purchase Orders Panel ──────────────────────────────────────────
    public function po()
    {
        $user = $this->authUser();
        $poQuery = PurchaseOrder::with(['user', 'product']);
        if (!in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
            $poQuery->where('user_id', $user['id']);
        }
        $pos = $poQuery->orderByDesc('created_at')->paginate(15);

        $products = Product::where('is_active', true)->orderBy('sort_order')->get();

        $pageData = [
            'purchaseOrders' => $pos,
            'products' => $products,
        ];

        return view('stock_manager.po', compact('pageData'));
    }

    // ── POST: Create Purchase Order Request ────────────────────────────────
    public function storePO(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity'   => 'required|numeric|min:0.001',
            'note'       => 'nullable|string',
        ]);

        $user = $this->authUser();

        PurchaseOrder::create([
            'user_id'    => $user['id'],
            'product_id' => $request->product_id,
            'quantity'   => $request->quantity,
            'note'       => $request->note,
            'status'     => 'PENDING',
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Purchase order request created successfully!']);
        }

        return redirect()->back()->with('success', 'Purchase order request created successfully!');
    }

    // ── POST: Update Purchase Order Request ────────────────────────────────
    public function updatePO(Request $request, $id)
    {
        $request->validate([
            'quantity' => 'required|numeric|min:0.001',
            'note'     => 'nullable|string',
        ]);

        $user = $this->authUser();
        $poQuery = PurchaseOrder::where('id', $id);
        if (!in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
            $poQuery->where('user_id', $user['id']);
        }
        $po = $poQuery->firstOrFail();

        $po->update([
            'quantity' => $request->quantity,
            'note'     => $request->note,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Purchase order updated successfully!']);
        }

        return redirect()->back()->with('success', 'Purchase order updated successfully!');
    }

    // ── POST: Mark Purchase Order as Received ──────────────────────────────
    public function receivePO(Request $request)
    {
        $request->validate([
            'po_id' => 'required|exists:purchase_orders,id',
            'date'  => 'nullable|date',
            'note'  => 'nullable|string',
        ]);

        $user = $this->authUser();
        DB::transaction(function() use ($request, $user) {
            $query = PurchaseOrder::where('id', $request->po_id);
            if (!in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
                $query->where('user_id', $user['id']);
            }
            $po = $query->firstOrFail();

            $po->status = 'RECEIVED';
            if ($request->filled('date')) {
                $po->date = Carbon::parse($request->date);
            } else {
                $po->date = now();
            }
            if ($request->filled('note')) {
                $po->note = $request->note;
            }
            $po->save();
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'PO marked as received!']);
        }

        return redirect()->back()->with('success', 'PO marked as received!');
    }

    // ── DELETE: Delete Purchase Order Request ──────────────────────────────
    public function destroyPO($id)
    {
        $user = $this->authUser();
        $poQuery = PurchaseOrder::where('id', $id);
        if (!in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'])) {
            $poQuery->where('user_id', $user['id']);
        }
        $po = $poQuery->firstOrFail();

        $po->delete();

        return response()->json(['success' => true, 'message' => 'Purchase order deleted successfully!']);
    }

    // ── HISTORY: Transaction History Logs ──────────────────────────────────
    public function history()
    {
        $stocks = Stock::with(['product', 'user', 'location'])
            ->orderByRaw('COALESCE(date, created_at) DESC')
            ->orderByDesc('id')
            ->paginate(30);

        $pageData = [
            'history' => $stocks,
        ];

        return view('stock_manager.history', compact('pageData'));
    }

    // ── POST: Update Stock Log Note ───────────────────────────────────────
    public function updateNote(Request $request, $id)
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

    // ── DELETE: Delete Single Stock History Entry ─────────────────────────
    public function destroyHistory($id)
    {
        $stock = Stock::findOrFail($id);
        $stock->delete();

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Stock history entry deleted successfully!',
            ]);
        }

        return redirect()->back()->with('success', 'Stock history entry deleted successfully!');
    }

    // ── POST: Clear All Stock History Entries ─────────────────────────────
    public function clearHistory(Request $request)
    {
        try {
            \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
            \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            Stock::truncate();
            \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
            \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        } catch (\Throwable $e) {
            Stock::query()->delete();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'All stock history has been cleared successfully!',
            ]);
        }

        return redirect()->back()->with('success', 'All stock history has been cleared successfully!');
    }

    // ── PROFILE: User Profile ──────────────────────────────────────────────
    public function profile()
    {
        $authUser = $this->authUser();
        return view('stock_manager.profile', compact('authUser'));
    }

    // ── HELPER: Fetch net live stock ───────────────────────────────────────
    private function getAllLiveStock(): array
    {
        return $this->getAggregatedLiveStock()
            ->filter(fn($item) => (float)$item->quantity > 0)
            ->map(fn($item) => [
                'productId' => $item->productId,
                'name'      => $item->name,
                'unit'      => $item->unit,
                'type'      => $item->type ?? null,
                'stage'     => $item->stage,
                'grade'     => $item->grade,
                'quantity'  => (float)$item->quantity,
            ])
            ->values()
            ->toArray();
    }
}
