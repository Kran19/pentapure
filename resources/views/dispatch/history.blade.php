@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')
@if(session('success'))
  <div style="background:#dcfce7; border:1px solid #86efac; color:#166534; padding:0.8rem 1.2rem; border-radius:8px; margin-bottom:1rem; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
    <span>✓ {{ session('success') }}</span>
    <button type="button" onclick="this.parentElement.remove()" style="background:none; border:none; color:#166534; font-size:1.1rem; cursor:pointer;">&times;</button>
  </div>
@endif
@if(session('error'))
  <div style="background:#fee2e2; border:1px solid #fca5a5; color:#991b1b; padding:0.8rem 1.2rem; border-radius:8px; margin-bottom:1rem; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
    <span>⚠️ {{ session('error') }}</span>
    <button type="button" onclick="this.parentElement.remove()" style="background:none; border:none; color:#991b1b; font-size:1.1rem; cursor:pointer;">&times;</button>
  </div>
@endif
@php
  $q = request('q', '');
  $dateRange = request('range', 'all');
  $startDate = request('start', '');
  $endDate = request('end', '');
  $companyId = request('company_id', '');
  $statusFilter = strtoupper(trim((string)request('status', 'ALL')));
  if (!$statusFilter || $statusFilter === '') $statusFilter = 'ALL';

  $filtered = collect($pageData['dispatchLogs'] ?? [])->filter(fn($d) => strtoupper(trim((string)($d['status'] ?? ''))) !== 'CANCELLED');

  // 1. Company Filter
  if ($companyId) {
    $filtered = $filtered->filter(function($d) use ($companyId) {
      return (string)($d['companyId'] ?? '') === (string)$companyId;
    });
  }

  // 2. Smart Multi-Token Search Query Filter
  if (trim((string) $q) !== '') {
    $normalizedQ = preg_replace('/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/i', '$1#$2', strtolower(trim((string) $q)));
    $tokens = array_values(array_filter(preg_split('/\s+/', (string) $normalizedQ)));
    $filtered = $filtered->filter(function($d) use ($tokens) {
      $itemsText = collect($d['items'] ?? [])->map(function($item) {
        return trim(
          ($item['formattedName'] ?? '') . ' ' .
          ($item['productName'] ?? '') . ' ' .
          ($item['rawProductName'] ?? '') . ' ' .
          ($item['grade'] ?? '')
        );
      })->implode(' ');
      $ordId = (string) ($d['orderId'] ?? '');
      $dspId = (string) ($d['id'] ?? '');
      $haystack = strtolower(
        "order#{$ordId} ord#{$ordId} #{$ordId} {$ordId} " .
        "dsp#{$dspId} dsp-#{$dspId} #{$dspId} {$dspId} " .
        ($d['companyName'] ?? '') . ' ' .
        ($d['salesPerson'] ?? '') . ' ' .
        ($d['transportName'] ?? '') . ' ' .
        ($d['dispatchedBy'] ?? '') . ' ' .
        ($d['lrNo'] ?? '') . ' ' .
        ($d['driverNo'] ?? '') . ' ' .
        ($d['vehicleNo'] ?? '') . ' ' .
        ($d['notes'] ?? '') . ' ' .
        $itemsText
      );
      foreach ($tokens as $tok) {
        $cleanTok = ltrim($tok, '#');
        if ($tok !== '' && !str_contains($haystack, $tok) && ($cleanTok === '' || !str_contains($haystack, $cleanTok))) {
          return false;
        }
      }
      return true;
    });
  }

  // 3. Date Range Filter
  if ($dateRange && $dateRange !== 'all') {
    $now = \Carbon\Carbon::now();
    $start = null;
    $end = \Carbon\Carbon::now();

    if ($dateRange === 'today') {
      $start = \Carbon\Carbon::today();
      $end = \Carbon\Carbon::today()->endOfDay();
    } elseif ($dateRange === 'yesterday') {
      $start = \Carbon\Carbon::yesterday()->startOfDay();
      $end = \Carbon\Carbon::yesterday()->endOfDay();
    } elseif ($dateRange === 'this_week') {
      $start = \Carbon\Carbon::now()->startOfWeek();
    } elseif ($dateRange === 'last_week') {
      $start = \Carbon\Carbon::now()->subWeek()->startOfWeek();
      $end = \Carbon\Carbon::now()->subWeek()->endOfWeek();
    } elseif ($dateRange === 'this_month') {
      $start = \Carbon\Carbon::now()->startOfMonth();
    } elseif ($dateRange === 'last_month') {
      $start = \Carbon\Carbon::now()->subMonth()->startOfMonth();
      $end = \Carbon\Carbon::now()->subMonth()->endOfMonth();
    } elseif ($dateRange === 'custom' && $startDate && $endDate) {
      $start = \Carbon\Carbon::parse($startDate)->startOfDay();
      $end = \Carbon\Carbon::parse($endDate)->endOfDay();
    }

    if ($start) {
      $filtered = $filtered->filter(function($item) use ($start, $end) {
        $date = \Carbon\Carbon::parse($item['date']);
        return $date->greaterThanOrEqualTo($start) && $date->lessThanOrEqualTo($end);
      });
    }
  }

  // Base list before applying status filter to calculate counts for tabs
  $baseLogs = $filtered;
  $statusCounts = [
    'ALL' => $baseLogs->count(),
    'PARTIAL' => $baseLogs->filter(function($d) {
      $st = strtoupper(trim(str_replace('_', ' ', (string)($d['dispatchStatus'] ?? $d['status'] ?? ''))));
      return in_array($st, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIAL PENDING']);
    })->count(),
    'FULLY_DISPATCH' => $baseLogs->filter(function($d) {
      $st = strtoupper(trim(str_replace('_', ' ', (string)($d['dispatchStatus'] ?? $d['status'] ?? ''))));
      return in_array($st, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED']);
    })->count(),
  ];

  // 4. Status Filter: when PENDING is requested, map to PARTIAL
  if ($statusFilter && $statusFilter !== 'ALL') {
    $filtered = $baseLogs->filter(function($d) use ($statusFilter) {
      $st = strtoupper(trim((string)($d['dispatchStatus'] ?? $d['status'] ?? '')));
      $st = str_replace('_', ' ', $st);
      $target = strtoupper(trim(str_replace('_', ' ', $statusFilter)));
      
      if (in_array($target, ['FULLY DISPATCHED', 'FULLY DISPATCH', 'DONE'])) {
        return in_array($st, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED']);
      }
      if ($target === 'PARTIAL' || $target === 'PARTIAL DISPATCH' || $target === 'PARTIAL PENDING' || $target === 'PENDING') {
        return in_array($st, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIAL PENDING']);
      }
      return str_contains($st, $target);
    });
  }

  // 5. Step-by-Step Priority Sorting: PENDING (1) -> PARTIAL PENDING (2) -> PARTIAL DISPATCH (3) -> FULLY DISPATCHED (4)
  $filtered = $filtered->sortBy(function($d) {
    $st = strtoupper(trim(str_replace('_', ' ', (string)($d['dispatchStatus'] ?? $d['status'] ?? ''))));
    $priority = 99;
    if (in_array($st, ['PENDING', 'OPEN', 'UNASSIGNED'])) {
      $priority = 1;
    } elseif ($st === 'PARTIAL PENDING') {
      $priority = 2;
    } elseif (in_array($st, ['PARTIAL', 'PARTIAL DISPATCH'])) {
      $priority = 3;
    } elseif (in_array($st, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED'])) {
      $priority = 4;
    } elseif ($st === 'CANCELLED') {
      $priority = 5;
    }
    return sprintf('%02d_%012d', $priority, 999999999999 - strtotime($d['date']));
  });

  $page = max(1, (int) request('page', 1));
  $perPage = max(5, min(200, (int) request('per_page', 15)));
  $total = $filtered->count();
  $totalPages = max(1, (int) ceil($total / $perPage));
  if ($page > $totalPages && $totalPages > 0) {
      $page = $totalPages;
  }
  $paginated = $filtered->slice(($page - 1) * $perPage, $perPage);
  $paginatedArray = $paginated->values()->toArray();
  $startRecord = $total > 0 ? (($page - 1) * $perPage + 1) : 0;
  $endRecord = min($page * $perPage, $total);
  $fmtQty = fn($val) => (floor($val) == $val ? number_format($val, 0) : number_format($val, 2)) . ' kg';
@endphp

@php
  $userSlug = in_array(request()->segment(1), ['admin', 'sub_admin', 'dispatch', 'sales', 'stock_manager'])
    ? request()->segment(1)
    : (session('auth_user')['login_slug'] ?? strtolower(session('auth_user')['role'] ?? 'dispatch'));
  $pdfUrl = route('history.pdf', ['user_slug' => $userSlug, 'panel' => 'dispatch']) . '?range=' . $dateRange . '&start=' . $startDate . '&end=' . $endDate . '&company_id=' . $companyId . '&status=' . ($statusFilter === 'ALL' ? '' : $statusFilter) . '&q=' . $q;

  $authUserRole = strtoupper(session('auth_user')['role'] ?? auth()->user()->role ?? '');
  $isDispatchRoute = str_contains(strtolower(request()->path()), 'dispatch');
  $isDispatchUser = in_array($authUserRole, ['DISPATCH', 'DISPATCH_USER', 'DISPATCHER', 'DISPATCH_MANAGER']);
  $showRate = in_array($authUserRole, ['ADMIN', 'SUB_ADMIN']) && !$isDispatchRoute && !$isDispatchUser;
@endphp
<style>
/* Dispatch Item Badges */
.dispatch-item-badges {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}

.dispatch-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 5px 10px;
  border-radius: 6px;
  font-size: 0.78rem;
  font-weight: 700;
  box-sizing: border-box;
  white-space: nowrap;
  line-height: 1.3;
}

.dispatch-badge .badge-lbl {
  font-size: 0.72rem;
  font-weight: 700;
  opacity: 0.85;
}

.dispatch-badge.badge-order {
  background: #f9fafb;
  border: 1px solid #e5e7eb;
  color: #111827;
}
.dispatch-badge.badge-order strong {
  color: var(--primary, #D88A00);
  font-weight: 800;
}

.dispatch-badge.badge-prev {
  background: rgba(217, 119, 6, 0.1);
  border: 1px solid rgba(217, 119, 6, 0.3);
  color: #b45309;
}

.dispatch-badge.badge-disp {
  background: rgba(22, 163, 74, 0.12);
  border: 1px solid rgba(22, 163, 74, 0.3);
  color: #15803d;
}

.dispatch-badge.badge-rem {
  background: rgba(239, 68, 68, 0.12);
  border: 1px solid rgba(239, 68, 68, 0.3);
  color: #b91c1c;
}

@media (max-width: 992px) {
  .dispatch-item-row {
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 8px !important;
  }
  .dispatch-item-name {
    width: 100% !important;
    min-width: 0 !important;
  }
  .dispatch-item-badges-wrap {
    width: 100% !important;
  }
  .dispatch-item-badges {
    display: grid !important;
    grid-template-columns: repeat(2, 1fr) !important;
    width: 100% !important;
    gap: 6px !important;
  }
  .dispatch-badge {
    width: 100% !important;
    padding: 6px 8px !important;
  }
}

@media (max-width: 640px) {
  .dispatch-filters-grid {
    grid-template-columns: 1fr !important;
    gap: 8px !important;
  }
  .dispatch-custom-range-row {
    flex-direction: column !important;
    gap: 8px !important;
  }
  .disp-card-header {
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 12px !important;
    padding: 1rem 0.85rem !important;
  }
  .disp-card-header-main {
    padding-right: 0 !important;
  }
  .disp-card-header-actions {
    justify-content: space-between !important;
    width: 100% !important;
    padding-top: 10px !important;
    border-top: 1px dashed #e5e7eb !important;
  }
  .disp-card-header-actions > div:first-child {
    flex-direction: row !important;
    flex-wrap: wrap !important;
    flex: 1 !important;
  }
  .disp-card-header-actions > div:first-child .btn {
    flex: 1 1 auto !important;
  }
  #lr-batch-bar {
    width: calc(100% - 24px) !important;
    padding: 10px 14px !important;
    border-radius: 16px !important;
    gap: 8px !important;
    justify-content: space-between !important;
    bottom: 12px !important;
  }
  #lr-batch-bar button {
    padding: 6px 10px !important;
    font-size: 0.75rem !important;
  }
}

@media (max-width: 480px) {
  .dispatch-item-badges {
    grid-template-columns: 1fr 1fr !important;
    gap: 5px !important;
  }
  .dispatch-badge {
    font-size: 0.72rem !important;
    padding: 5px 6px !important;
    flex-direction: column !important;
    gap: 2px !important;
    text-align: center !important;
  }
  .dispatch-badge .badge-lbl {
    font-size: 0.65rem !important;
  }
}

.status-tabs-wrapper {
  display: inline-flex;
  align-items: center;
  background: #ffffff;
  padding: 4px;
  border-radius: 10px;
  border: 1px solid #e5e7eb;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
  gap: 4px;
  flex-wrap: wrap;
}
.status-tab-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0.45rem 0.85rem;
  border-radius: 7px;
  font-size: 0.82rem;
  font-weight: 700;
  text-decoration: none;
  color: #475569;
  transition: all 0.2s ease;
  white-space: nowrap;
  text-transform: uppercase;
}
.status-tab-btn:hover:not(.active-all):not(.active-pending):not(.active-partial):not(.active-done) {
  color: #111827;
  background: #f1f5f9;
}
.status-tab-btn .tab-badge {
  font-size: 0.72rem;
  font-weight: 700;
  padding: 1px 7px;
  border-radius: 10px;
  background: #f1f5f9;
  border: 1px solid #e2e8f0;
  color: #475569;
}

/* Active Tab Styles */
.status-tab-btn.active-all {
  background: var(--primary, #D88A00);
  color: #000000 !important;
  font-weight: 800;
}
.status-tab-btn.active-all .tab-badge {
  background: rgba(0, 0, 0, 0.2);
  border-color: transparent;
  color: #000000;
}

.status-tab-btn.active-pending {
  background: #ef4444;
  color: #ffffff !important;
  font-weight: 800;
}
.status-tab-btn.active-pending .tab-badge {
  background: rgba(0, 0, 0, 0.22);
  border-color: transparent;
  color: #ffffff;
}

.status-tab-btn.active-partial {
  background: #f59e0b;
  color: #ffffff !important;
  font-weight: 800;
}
.status-tab-btn.active-partial .tab-badge {
  background: rgba(0, 0, 0, 0.22);
  border-color: transparent;
  color: #ffffff;
}

.status-tab-btn.active-done {
  background: #16a34a;
  color: #ffffff !important;
  font-weight: 800;
}
.status-tab-btn.active-done .tab-badge {
  background: rgba(0, 0, 0, 0.22);
  border-color: transparent;
  color: #ffffff;
}

/* Dispatch History Smart Search & Select2 Styles */
.history-search-item {
  border-bottom: 1px solid #f1f5f9;
  transition: background 0.12s ease;
}
.history-search-item:hover,
.history-search-item.active-item {
  background: rgba(216, 138, 0, 0.08) !important;
  border-left: 3px solid var(--primary, #D88A00) !important;
}
.dispatch-filters-grid .select2-container {
  width: 100% !important;
}
.dispatch-filters-grid .select2-container--default .select2-selection--single {
  height: 43px !important;
  border-radius: 8px !important;
  border: 1px solid var(--border-soft, #DDCFAF) !important;
  background: var(--input-bg, #ffffff) !important;
  display: flex !important;
  align-items: center !important;
}
.dispatch-filters-grid .select2-container--default .select2-selection--single .select2-selection__rendered {
  color: var(--text-main, #333) !important;
  font-weight: 600 !important;
  font-size: 0.9rem !important;
  padding-left: 10px !important;
  padding-right: 36px !important;
  line-height: 41px !important;
}
.dispatch-filters-grid .select2-container--default .select2-selection--single .select2-selection__arrow {
  height: 41px !important;
  right: 6px !important;
}
.dispatch-filters-grid .select2-container--default .select2-selection--single .select2-selection__clear {
  color: #dc2626 !important;
  font-size: 1.15rem !important;
  margin-right: 6px !important;
}
html.dark-mode #history-smart-search {
  background: rgba(255, 255, 255, 0.05) !important;
  border-color: rgba(255, 255, 255, 0.16) !important;
  color: #ffffff !important;
}
html.dark-mode #history-smart-search::placeholder {
  color: #9ca3af !important;
}
html.dark-mode #history-smart-search-results {
  background: #1f2937 !important;
  border-color: #374151 !important;
  box-shadow: 0 14px 30px rgba(0, 0, 0, 0.55) !important;
}
html.dark-mode .history-search-item {
  border-bottom-color: rgba(255, 255, 255, 0.08) !important;
}
html.dark-mode .history-search-item:hover,
html.dark-mode .history-search-item.active-item {
  background: rgba(255, 255, 255, 0.09) !important;
}
html.dark-mode .history-search-item .hs-company {
  color: #f9fafb !important;
}
html.dark-mode .history-search-item .hs-items {
  background: rgba(255, 255, 255, 0.06) !important;
  color: #cbd5e1 !important;
}
html.dark-mode .dispatch-filters-grid .select2-container--default .select2-selection--single {
  background: rgba(255, 255, 255, 0.05) !important;
  border-color: rgba(255, 255, 255, 0.16) !important;
}
html.dark-mode .dispatch-filters-grid .select2-container--default .select2-selection--single .select2-selection__rendered {
  color: #f3f4f6 !important;
}
@media (max-width: 640px) {
  .history-smart-search-bar-row {
    flex-wrap: wrap !important;
  }
  .history-smart-search-actions {
    width: 100%;
    display: flex;
    gap: 8px;
  }
  .history-smart-search-actions .btn {
    flex: 1;
    justify-content: center;
  }
}
.dispatch-history-card {
  border: 1.5px solid #000000 !important;
}
</style>
@php
  $missingLrCount = collect($pageData['dispatchLogs'] ?? [])->filter(fn($row) => empty($row['hasPhysicalLr']) && !empty($row['hasRecordLr']))->count();
@endphp
<div class="flex-between mb-1" style="flex-wrap:wrap; gap:10px; align-items:center;">
  <h2 style="margin:0;">📦 Dispatch History</h2>
  <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
    @if($missingLrCount > 0 && empty($isReadOnly))
      <input type="file" id="bulk-restore-lr-input" accept=".zip,.jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" multiple style="display:none;" onchange="restoreLrArchiveUpload(event)">
      <button type="button" class="btn btn-sm" style="width:auto; padding:0.5rem 1rem; background:#0284c7; color:#fff; font-weight:700; border:none; border-radius:6px; cursor:pointer;" onclick="document.getElementById('bulk-restore-lr-input').click()" title="Upload lr_images .zip or LR photo/PDF files from backup to restore missing historical LRs automatically">
        🔄 Restore Old LRs ({{ $missingLrCount }})
      </button>
    @endif
    <button type="button" class="btn btn-sm" style="width:auto; padding:0.5rem 1rem; background:#059669; color:#fff; font-weight:600; border:none; border-radius:6px; cursor:pointer;" onclick="app.toggleSelectAllLR()">
      ☑️ Select All LR
    </button>
    <button id="export-pdf-btn" class="btn btn-sm btn-secondary" style="width:auto; padding:0.5rem 1rem;"
      onclick="app.exportHistoryPdf(this, '{{ $pdfUrl }}')">📄 Export PDF</button>
    @if((session('auth_user')['role'] ?? '') === 'ADMIN' && !str_contains(request()->path(), 'sub_admin'))
      <button type="button" class="btn btn-sm" onclick="confirmClearDispatchHistory()" style="width:auto; padding:0.5rem 1rem; background:#dc2626; color:#fff; border:none; border-radius:6px; font-weight:700; cursor:pointer;" title="Permanently clear all dispatch logs and sales orders">
        🗑️ Clear All Dispatch History
      </button>
    @endif
  </div>
</div>

@php
  $hasActiveHistoryFilters = trim((string) $q) !== '' || !empty($companyId) || ($dateRange && $dateRange !== 'all') || ($statusFilter && $statusFilter !== 'ALL');
@endphp
<form id="dispatch-history-filter-form" method="GET" action="" style="margin-bottom:1rem; display:flex; flex-direction:column; gap:10px;">
  <input type="hidden" name="status" id="history-status-input" value="{{ $statusFilter }}">

  <!-- 2 Filter Boxes in 1 Line: Date Range & Company Smart Search -->
  <div class="dispatch-filters-grid" style="display:grid; grid-template-columns: 1fr 1fr; gap:10px; align-items:center;">

    <!-- 1st: Date Range Filter -->
    <div>
      <select name="range" onchange="this.form.submit()" style="width:100%; height:43px; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600;">
        <option value="all" {{ $dateRange==='all'?'selected':'' }}>UP TO DATE</option>
        <option value="today" {{ $dateRange==='today'?'selected':'' }}>TODAY</option>
        <option value="yesterday" {{ $dateRange==='yesterday'?'selected':'' }}>YESTERDAY</option>
        <option value="this_week" {{ $dateRange==='this_week'?'selected':'' }}>THIS WEEK</option>
        <option value="last_week" {{ $dateRange==='last_week'?'selected':'' }}>LAST WEEK</option>
        <option value="this_month" {{ $dateRange==='this_month'?'selected':'' }}>THIS MONTH</option>
        <option value="last_month" {{ $dateRange==='last_month'?'selected':'' }}>LAST MONTH</option>
        <option value="custom" {{ $dateRange==='custom'?'selected':'' }}>CUSTOM RANGE</option>
      </select>
    </div>

    <!-- 2nd: Company Name Filter with Select2 Smart Search -->
    <div>
      <select name="company_id" id="history-company-select" style="width:100%; padding:0.65rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600;">
        <option value="">ALL COMPANIES</option>
        @foreach($pageData['companies'] ?? [] as $comp)
          <option value="{{ $comp['id'] }}" {{ (string)$companyId === (string)$comp['id'] ? 'selected' : '' }}>
            {{ strtoupper($comp['name']) }}
          </option>
        @endforeach
      </select>
    </div>
  </div>

  @if($dateRange === 'custom')
    <div class="dispatch-custom-range-row" style="display:flex; gap:10px; align-items:center;">
      <input type="date" name="start" value="{{ $startDate }}" onchange="this.form.submit()"
        style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
      <input type="date" name="end" value="{{ $endDate }}" onchange="this.form.submit()"
        style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
    </div>
  @endif

  <!-- Smart Search Bar -->
  <div class="form-group" style="margin-bottom:0;" id="history-smart-search-group">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:4px;">
      <label for="history-smart-search" style="margin:0; font-size:0.78rem; font-weight:700; color:var(--text-main, #374151); display:inline-flex; align-items:center; gap:5px;">
        <span style="color:var(--primary, #D88A00);">🔍</span>
        <span>Smart Search</span>
      </label>
      <span style="font-size:0.73rem; color:var(--text-muted, #64748b); font-weight:500;">Type Customer, Order #, DSP #, LR No., Transporter, Vehicle, or Item</span>
    </div>
    <div class="history-smart-search-bar-row" style="display:flex; gap:8px; align-items:stretch;">
      <div style="position:relative; flex:1;" id="history-smart-search-container">
        <div style="position:relative; display:flex; align-items:center;">
          <svg style="position:absolute; left:12px; width:17px; height:17px; color:#9ca3af; pointer-events:none;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
          </svg>
          <input type="text"
                 name="q"
                 id="history-smart-search"
                 placeholder="🔍 Smart search customer, Order #ID, DSP #ID, LR no., transporter, items..."
                 value="{{ $q }}"
                 autocomplete="off"
                 oninput="onHistorySmartSearchInput(this.value)"
                 onfocus="onHistorySmartSearchFocus()"
                 onkeydown="onHistorySmartSearchKeydown(event)"
                 style="padding:0.68rem 2.3rem 0.68rem 2.35rem; font-size:0.9rem; width:100%; border-radius:8px; border:1.5px solid var(--border-soft, #d1d5db); background:var(--input-bg, #ffffff); color:var(--text-main, #111827); font-weight:600; outline:none;">
          <button type="button"
                  id="history-smart-search-clear"
                  onclick="clearHistorySmartSearch()"
                  style="display:{{ trim((string)$q) !== '' ? 'block' : 'none' }}; position:absolute; right:9px; background:none; border:none; color:#9ca3af; font-size:1.25rem; cursor:pointer; padding:0 4px; line-height:1;"
                  title="Clear smart search">&times;</button>
        </div>
        <div id="history-smart-search-results"
             style="display:none; position:absolute; top:calc(100% + 4px); left:0; right:0; max-height:340px; overflow-y:auto; background:#ffffff; border:1.5px solid #cbd5e1; border-radius:10px; box-shadow:0 12px 28px rgba(0,0,0,0.16); z-index:1060; padding:4px 0;"></div>
      </div>
      <div class="history-smart-search-actions" style="display:flex; gap:8px; align-items:stretch;">
        <button type="submit" class="btn btn-sm" style="width:auto; padding:0 1.05rem; font-size:0.85rem; font-weight:700; display:inline-flex; align-items:center; gap:5px; white-space:nowrap;">
          🔍 Search
        </button>
        @if($hasActiveHistoryFilters)
          <a href="{{ url()->current() }}" class="btn btn-sm btn-secondary" style="width:auto; padding:0 0.9rem; font-size:0.84rem; text-decoration:none; display:inline-flex; align-items:center; gap:4px; white-space:nowrap;" title="Clear all filters">
            🔄 Reset
          </a>
        @endif
      </div>
    </div>
  </div>
</form>

<!-- Status Tabs Filter Bar (ALL, PARTIAL, FULLY DISPATCHED) -->
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:1.2rem;">
  <div class="status-tabs-wrapper">
    <!-- All -->
    <a href="{{ request()->fullUrlWithQuery(['status' => 'ALL', 'page' => 1]) }}"
       class="status-tab-btn {{ in_array($statusFilter, ['', 'ALL']) ? 'active-all' : '' }}" title="Show All Dispatches">
      ALL <span class="tab-badge">{{ $statusCounts['ALL'] ?? 0 }}</span>
    </a>
    <!-- Partial -->
    <a href="{{ request()->fullUrlWithQuery(['status' => 'PARTIAL', 'page' => 1]) }}"
       class="status-tab-btn {{ in_array($statusFilter, ['PARTIAL', 'PARTIAL_PENDING', 'PARTIAL_DISPATCH', 'PENDING']) ? 'active-partial' : '' }}" title="Filter Partial Dispatches">
      PARTIAL <span class="tab-badge">{{ $statusCounts['PARTIAL'] ?? 0 }}</span>
    </a>
    <!-- Fully Dispatched -->
    <a href="{{ request()->fullUrlWithQuery(['status' => 'FULLY_DISPATCHED', 'page' => 1]) }}"
       class="status-tab-btn {{ in_array($statusFilter, ['FULLY_DISPATCH', 'FULLY_DISPATCHED', 'DONE']) ? 'active-done' : '' }}" title="Filter Fully Dispatched Orders">
      FULLY DISPATCHED <span class="tab-badge">{{ $statusCounts['FULLY_DISPATCH'] ?? 0 }}</span>
    </a>
  </div>

  <div style="font-size:0.85rem; color:var(--text-muted); font-weight:600;">
    Showing <strong>{{ $total > 0 ? $startRecord : 0 }}</strong> to <strong>{{ $endRecord }}</strong> of <strong>{{ $total }}</strong> {{ $total == 1 ? 'record' : 'records' }}
  </div>
</div>

<div style="display:flex; flex-direction:column; gap:10px;">
  @forelse($paginated as $idx => $d)
    @php
      $hasPhysicalLr = !empty($d['hasPhysicalLr']);
      $hasMissingLrFile = !$hasPhysicalLr && !empty($d['hasRecordLr']);
      $lrUploaded = $hasPhysicalLr;
      if ($hasPhysicalLr) {
        $lrStatus = '<span class="badge badge-done" style="font-size:0.65rem;">LR UPLOADED</span>';
      } elseif ($hasMissingLrFile) {
        $lrStatus = '<span class="badge" style="font-size:0.65rem; background:#d97706 !important; color:#ffffff !important; font-weight:700; padding:3px 8px; border-radius:4px;">LR FILE MISSING</span>';
      } else {
        $lrStatus = '<span class="badge" style="font-size:0.65rem; background:#dc2626 !important; color:#ffffff !important; font-weight:700; padding:3px 8px; border-radius:4px;">LR PENDING</span>';
      }

      $rawSt = strtoupper(trim((string)($d['dispatchStatus'] ?? $d['status'] ?? 'PENDING')));
      if (in_array($rawSt, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED'])) {
        $statusBadge = '<span class="badge badge-done" style="font-size:0.65rem; background:#16a34a; color:#ffffff !important; padding:3px 8px; border-radius:4px; font-weight:700;">FULLY DISPATCHED</span>';
      } elseif (in_array($rawSt, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIAL PENDING'])) {
        $statusBadge = '<span class="badge" style="font-size:0.65rem; background:#f59e0b; color:#ffffff !important; padding:3px 8px; border-radius:4px; font-weight:700;">PARTIAL</span>';
      } else {
        $statusBadge = '<span class="badge badge-pending" style="font-size:0.65rem; background:#ef4444; color:#ffffff !important; padding:3px 8px; border-radius:4px; font-weight:700;">PENDING</span>';
      }
    @endphp
    <div class="card dispatch-history-card" style="margin-bottom:0; padding:0; overflow:hidden; border-radius:12px; border:1.5px solid #000000; background:#ffffff; box-shadow:0 1px 3px rgba(0,0,0,0.04); transition:all 0.2s ease;">
      <!-- Clickable Header Row -->
      <div onclick="toggleHistoryAccordion('disp-acc-{{ $d['id'] }}', this)" class="disp-card-header" style="cursor:pointer; padding:1.1rem; display:flex; justify-content:space-between; align-items:center; user-select:none; background:#ffffff;">
        <div class="disp-card-header-main" style="display:flex; align-items:center; flex:1; padding-right:15px;">
          <div onclick="event.stopPropagation()" style="display:inline-flex; align-items:center; margin-right:12px; flex-shrink:0;">
            @if($lrUploaded)
              <input type="checkbox" class="lr-select-check" data-id="{{ $d['id'] }}" data-order-id="{{ $d['orderId'] }}" data-has-lr="1" onclick="app.updateLRSelection();" style="width:18px; height:18px; cursor:pointer; accent-color:#059669;" title="Select to download LR copy">
            @else
              <input type="checkbox" disabled style="width:18px; height:18px; opacity:0.25; cursor:not-allowed;" title="LR copy not uploaded yet">
            @endif
          </div>
          <div style="flex:1;">
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; line-height:1.3;">
              <span style="font-weight:700; font-size:1.05rem; color:var(--text-main, #111827);">
                Order #{{ strtoupper((string)$d['orderId']) }}
              </span>
              <span class="badge" style="background:#0284c7; color:#ffffff !important; font-weight:700; font-size:0.75rem; padding:2px 8px; border-radius:6px; letter-spacing:0.3px;">
                DSP #{{ $d['id'] }}
              </span>
              <span style="color:#9ca3af; font-weight:600;">-</span>
              <span style="font-weight:600; font-size:1rem; color:var(--text-main, #111827);">
                {{ $d['companyName'] ?? 'N/A' }}
              </span>
            </div>
            <div style="margin-top:6px; font-size:0.8rem; color:var(--text-muted); display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
              {!! $statusBadge !!}
              <span>•</span>
              {!! $lrStatus !!}
              <span>•</span>
              <span>Dispatch ID: <strong style="color:var(--text-main, #111827);">#{{ $d['id'] }}</strong></span>
              <span>•</span>
              <span>Dispatch Date: <strong style="color:var(--text-main, #111827);">{{ \Carbon\Carbon::parse($d['date'])->timezone('Asia/Kolkata')->format('d-m-Y, h:i A') }}</strong></span>
              <span>•</span>
              <span>Sales By: <strong style="color:var(--text-main, #111827);">{{ $d['salesPerson'] ?? 'N/A' }}</strong></span>
              <span>•</span>
              <span>Transporter: {{ $d['transportName'] ?? 'N/A' }}</span>
              @if(!empty($d['totalPrevDispatchedQty']) && $d['totalPrevDispatchedQty'] > 0)
                <span>•</span>
                <span>Prev. Dispatched: <strong style="color:#d97706;">{{ $fmtQty($d['totalPrevDispatchedQty']) }}</strong></span>
              @endif
            </div>
          </div>
        </div>
        <div class="disp-card-header-actions" style="display:flex; align-items:center; gap:10px; text-align:right; flex-wrap:nowrap;">
          <div style="display:flex; flex-direction:column; gap:5px; align-items:stretch;">
            <a href="{{ url($userSlug . '/pdf/' . $d['id']) }}" target="_blank" onclick="event.stopPropagation()" class="btn btn-sm" style="width:100%; padding:0.3rem 0.75rem; font-size:0.75rem; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-weight:600; background:var(--primary, #D88A00); color:#000; white-space:nowrap;">
              📄 Download PDF
            </a>
            @if(empty($isReadOnly))
            <button type="button" class="btn btn-sm btn-secondary" onclick="event.stopPropagation(); app.revertDispatch({{ $d['id'] }})" style="width:100%; padding:0.3rem 0.75rem; font-size:0.75rem; border-color:#ef4444 !important; color:#ef4444 !important; display:inline-flex; align-items:center; justify-content:center; gap:4px; white-space:nowrap;">
              ↩ Revert Dispatch
            </button>
            @endif
          </div>
          <div class="acc-chevron" style="transition:transform 0.25s ease; color:var(--text-muted); display:flex; align-items:center;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
          </div>
        </div>
      </div>

      <!-- Expandable Details Dropdown / Collapsible -->
      <div id="disp-acc-{{ $d['id'] }}" class="disp-accordion-content" style="display:none; padding:1.2rem; border-top:1px solid #f3f4f6; background:#ffffff;">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px, 1fr)); gap:1rem; margin-bottom:1rem;">
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Dispatch ID</div>
            <div style="font-weight:700; color:#0284c7; font-size:1rem;">#{{ $d['id'] }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Dispatch Date</div>
            <div style="font-size:0.85rem; font-weight:600; color:var(--text-main, #111827);">{{ \Carbon\Carbon::parse($d['date'])->timezone('Asia/Kolkata')->format('d-m-Y, h:i:s A') }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Order</div>
            <div style="font-weight:700; color:var(--text-main, #111827);">#{{ strtoupper((string)$d['orderId']) }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Company</div>
            <div style="font-weight:600; font-size:0.9rem; color:var(--text-main, #111827);">{{ $d['companyName'] ?? 'N/A' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Sales By</div>
            <div style="font-weight:600; font-size:0.9rem; color:var(--text-main, #111827);">{{ $d['salesPerson'] ?? 'N/A' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Transport</div>
            <div style="font-weight:600; font-size:0.9rem; color:var(--text-main, #111827);">{{ $d['transportName'] ?? 'N/A' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Dispatched By</div>
            <div style="font-weight:500; font-size:0.85rem; color:var(--text-main, #111827);">{{ $d['dispatchedBy'] ?? 'System' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Prev. Dispatched</div>
            <div style="font-weight:700; font-size:0.95rem; color:#d97706;">{{ $fmtQty($d['totalPrevDispatchedQty'] ?? 0) }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">This Dispatch Qty</div>
            <div style="font-weight:700; font-size:0.95rem; color:#15803d;">{{ $fmtQty($d['totalCurrentDispatchedQty'] ?? 0) }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Pending Qty</div>
            <div style="font-weight:700; font-size:0.95rem; color:#b91c1c;">{{ $fmtQty($d['totalRemainingQty'] ?? 0) }}</div>
          </div>
          @if($showRate)
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Order Value</div>
            <div style="font-weight:700; font-size:1.1rem; color:var(--primary, #D88A00);">₹{{ number_format($d['orderTotal'] ?? 0, 2) }}</div>
          </div>
          @endif
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">LR Status</div>
            <div>{!! $lrStatus !!}</div>
          </div>
        </div>

        <!-- Sales Note / Special Instructions -->
        @include('partials.sales_note_box', ['note' => array_key_exists('orderNotes', $d) ? $d['orderNotes'] : ($d['notes'] ?? ''), 'label' => 'Sales Note / Instructions', 'marginBottom' => '1rem'])

        @if(!empty($d['items']) && count($d['items']) > 0)
          <div style="margin-bottom:1rem; background:#ffffff; border:1px solid #e5e7eb; border-radius:8px; padding:12px; border-left:3px solid var(--primary, #D88A00); box-shadow:0 1px 3px rgba(0,0,0,0.04);">
            <div style="color:#6b7280; font-size:0.75rem; text-transform:uppercase; margin-bottom:8px; font-weight:bold;">{{ !empty($d['isOrderOnly']) ? 'Items Pending Dispatch' : 'Items Dispatched in this Round' }}</div>
            @foreach($d['items'] as $item)
              @php
                $rawName = $item['rawProductName'] ?? $item['productName'] ?? 'Unknown';
                $pName = trim(preg_replace('/\s*\((FG|SEMI|RAW|FINISHED)\)$/i', '', $rawName));
                $gName = ($item['grade'] && $item['grade'] !== 'NONE' && $item['grade'] !== 'N/A') ? trim($item['grade']) : '';
                if ($gName) {
                  $pName = trim(preg_replace('/\s+' . preg_quote($gName, '/') . '$/i', '', $pName));
                }
                $rawType = strtoupper((string)($item['productType'] ?? 'FINISHED'));
                $tName = ($rawType === 'FINISHED' || $rawType === 'FG') ? 'FG' : ($rawType === 'SEMI' ? 'SEMI' : ($rawType === 'RAW' ? 'RAW' : $rawType));
                $tot = (float)($item['totalQty'] ?? 0);
                $prev = (float)($item['prevDispatchedQty'] ?? 0);
                $disp = (float)($item['dispatchedQty'] ?? 0);
                $rem = (float)($item['remainingQty'] ?? 0);
                if ($tot > 0 && $rem <= 0.001) {
                  $histItemStLabel = 'DISPATCHED';
                  $histItemStBg = '#16a34a';
                } elseif (($prev + $disp) > 0.001) {
                  $histItemStLabel = 'PARTIAL DISPATCH';
                  $histItemStBg = '#f59e0b';
                } else {
                  $histItemStLabel = 'NOT DISPATCHED';
                  $histItemStBg = '#ef4444';
                }
              @endphp
              <div class="dispatch-item-row" style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid #f3f4f6; font-size:0.88rem; flex-wrap:wrap; gap:12px;">
                <div class="dispatch-item-name" style="flex:1; min-width:200px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                  <span style="font-weight:600; color:#111827;">{{ $pName }}</span>
                  @if($gName)
                    <strong style="font-weight:800; color:var(--primary, #D88A00);">{{ $gName }}</strong>
                  @endif
                  <span style="color:#6b7280; font-size:0.78rem; font-weight:700;">({{ $tName }})</span>
                  <span class="badge" style="background:{{ $histItemStBg }}; color:#ffffff !important; font-size:0.65rem; font-weight:800; padding:2px 7px; border-radius:4px; letter-spacing:0.3px;">{{ $histItemStLabel }}</span>
                </div>
                <div class="dispatch-item-badges-wrap" style="display:flex; align-items:center;">
                  <div class="dispatch-item-badges">
                    <span class="dispatch-badge badge-order">
                      <span class="badge-lbl" style="color:#6b7280;">ORDER:</span>
                      <strong style="color:var(--primary, #D88A00);">{{ $fmtQty($tot) }}</strong>
                    </span>
                    <span class="dispatch-badge badge-prev" title="Previously dispatched before this round">
                      <span class="badge-lbl">PREV. DISPATCH:</span>
                      <strong>{{ $fmtQty($prev) }}</strong>
                    </span>
                    <span class="dispatch-badge badge-disp" title="Dispatched in this round">
                      <span class="badge-lbl">DISPATCHED:</span>
                      <strong>{{ $fmtQty($disp) }}</strong>
                    </span>
                    <span class="dispatch-badge badge-rem" title="Remaining pending quantity">
                      <span class="badge-lbl">PENDING:</span>
                      <strong>{{ $fmtQty($rem) }}</strong>
                    </span>
                  </div>
                </div>
              </div>
            @endforeach
          </div>
        @endif

        @if(!empty($d['isOrderOnly']))
          <div style="margin-bottom:1rem; padding:1.2rem; background:rgba(239,68,68,0.06); border:1px dashed rgba(239,68,68,0.3); border-radius:10px; text-align:center;">
            <div style="color:#ef4444; font-weight:700; font-size:0.88rem; margin-bottom:8px;">Dispatch &amp; LR Copy Pending (Order not yet dispatched)</div>
            @if(empty($isReadOnly))
              <a href="{{ url(request()->segment(1) . '/dispatch/action?order_id=' . $d['orderId']) }}" class="btn btn-sm" style="font-size:0.82rem; padding:0.5rem 1rem; background:#059669; color:#fff !important; text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-weight:700; border-radius:6px;">
                📦 Dispatch Order Now
              </a>
            @endif
          </div>
        @elseif($hasPhysicalLr)
          @php
            $dispSlug = request()->segment(1) ?: 'dispatch';
            $effLogId = $d['effectiveLrLogId'] ?? $d['id'];
            $lrVer = $d['lrVersion'] ?? 1;
            $lrStreamUrl = $d['lrViewUrl'] ?? (url($dispSlug . '/dispatch/view-lr/' . $effLogId) . '?v=' . $lrVer);
            $lrDownloadUrl = url($dispSlug . '/dispatch/download-lr/' . $effLogId);
            $lrIsPdf = !empty($d['lrIsPdf']);
            $lrFileName = $d['lrFileName'] ?? ($lrIsPdf ? 'LR_Copy.pdf' : 'LR_Copy.jpg');
          @endphp
          <div style="margin-bottom:1rem;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem; flex-wrap:wrap; gap:6px;">
              <span style="color:var(--text-muted, #6b7280); font-size:0.75rem; text-transform:uppercase; font-weight:700;">
                {{ $lrIsPdf ? '📄' : '📷' }} Particular LR Copy for Order #{{ strtoupper((string)$d['orderId']) }}
                @if(!empty($d['isOrderLrCopy']))
                  <span style="color:#0284c7; font-weight:600; font-size:0.7rem;">(From Order's Dispatch #{{ $effLogId }})</span>
                @else
                  <span style="color:#15803d; font-weight:600; font-size:0.7rem;">(Dispatch #{{ $d['id'] }})</span>
                @endif
              </span>
              <a href="{{ $lrDownloadUrl }}" download class="btn btn-sm" style="font-size:0.75rem; padding:0.25rem 0.65rem; background:#059669; color:#fff !important; text-decoration:none; display:inline-flex; align-items:center; gap:4px; font-weight:600; border-radius:4px;">
                📥 Download LR Copy
              </a>
            </div>
            <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:10px; padding:12px; text-align:center; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
              @if($lrIsPdf)
                <div onclick="app.viewLrCopy('{{ $lrStreamUrl }}', '{{ $lrDownloadUrl }}', true, '{{ addslashes($lrFileName) }}')"
                     style="display:flex; flex-direction:column; align-items:center; justify-content:center; gap:8px; padding:1.35rem 1rem; border-radius:8px; background:#fef2f2; border:1.5px solid #fecaca; cursor:pointer;"
                     title="Click to view PDF LR Copy for Order #{{ $d['orderId'] }}">
                  <span style="font-size:2.3rem; line-height:1;">📄</span>
                  <span style="font-weight:800; color:#b91c1c; font-size:0.95rem;">PDF LR Document Attached</span>
                  <span style="font-size:0.78rem; color:#64748b; word-break:break-all;">{{ $lrFileName }}</span>
                  <span style="display:inline-flex; align-items:center; gap:4px; background:#f59e0b; color:#0f172a; font-weight:700; font-size:0.75rem; padding:4px 12px; border-radius:6px; margin-top:2px;">👁️ Preview PDF</span>
                </div>
              @else
                <img src="{{ $lrStreamUrl }}"
                     data-fallback="{{ $d['lrImage'] }}"
                     onerror="if(this.dataset.fallback && this.src !== this.dataset.fallback){ this.src = this.dataset.fallback; } else { this.style.display='none'; const fb = this.nextElementSibling; if(fb) fb.style.display='block'; }"
                     style="max-width:100%; width:auto; border-radius:6px; max-height:300px; object-fit:contain; cursor:pointer; background:#ffffff; display:inline-block;"
                     onclick="app.viewLrCopy(this.src, '{{ $lrDownloadUrl }}', false)"
                     title="Click to view full image for Order #{{ $d['orderId'] }}">
                <div style="display:none; padding:1.2rem; background:#fff1f2; border:1px dashed #f43f5e; border-radius:8px; margin:4px 0;">
                  <div style="color:#e11d48; font-weight:700; font-size:0.85rem; margin-bottom:4px;">⚠️ LR Copy File Not Found on Server Disk</div>
                  <div style="color:#64748b; font-size:0.78rem;">The database has an LR record, but the file is missing. Please click &quot;Change/Update This Order's LR&quot; below to re-upload.</div>
                </div>
              @endif
            </div>
            <div style="margin-top:8px; display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
              <button type="button" onclick="app.viewLrCopy('{{ $lrStreamUrl }}', '{{ $lrDownloadUrl }}', {{ $lrIsPdf ? 'true' : 'false' }}, '{{ addslashes($lrFileName) }}')" class="btn btn-sm" style="font-size:0.78rem; padding:0.45rem 0.8rem; background:#f59e0b; color:#0f172a !important; font-weight:700; border:none; border-radius:6px; cursor:pointer;">
                {{ $lrIsPdf ? '👁️ View PDF' : '🔍 View LR' }}
              </button>
              <a href="{{ $lrDownloadUrl }}" download class="btn btn-sm" style="font-size:0.78rem; padding:0.45rem 0.8rem; background:#059669; color:#fff !important; text-decoration:none; display:inline-flex; align-items:center; gap:4px; font-weight:600; border-radius:6px;">
                📥 Download LR
              </a>
              @if(empty($isReadOnly))
              <button type="button" class="btn btn-sm btn-media-camera" style="font-size:0.78rem; padding:0.45rem 0.8rem;" onclick="document.getElementById('late-lr-cam-{{ $d['id'] }}').click()">📷 Camera</button>
              <button type="button" class="btn btn-sm btn-media-gallery" style="font-size:0.78rem; padding:0.45rem 0.8rem;" onclick="document.getElementById('late-lr-input-{{ $d['id'] }}').click()">📁 Change/Update Photo / PDF</button>
              @endif
            </div>
          </div>
        @elseif($hasMissingLrFile)
          <div style="margin-bottom:1rem; padding:1.2rem; background:#fffbeb; border:1px dashed #f59e0b; border-radius:10px; text-align:center;">
            <div style="color:#b45309; font-weight:700; font-size:0.88rem; margin-bottom:4px;">📷 Upload LR Copy for Order #{{ strtoupper((string)$d['orderId']) }}</div>
            <div style="color:#64748b; font-size:0.78rem; margin-bottom:10px;">This pre-migration LR file is not yet in storage. Upload it below (or use <strong>Restore Old LRs</strong> at the top with a backup ZIP) to save it permanently.</div>
            @if(empty($isReadOnly))
            <div style="display:flex; justify-content:center; gap:8px; flex-wrap:wrap; align-items:center;">
              <button type="button" class="btn btn-sm btn-media-camera" style="font-size:0.82rem; padding:0.5rem 0.9rem;" onclick="document.getElementById('late-lr-cam-{{ $d['id'] }}').click()">📷 Camera</button>
              <button type="button" class="btn btn-sm btn-media-gallery" style="font-size:0.82rem; padding:0.5rem 0.9rem;" onclick="document.getElementById('late-lr-input-{{ $d['id'] }}').click()">📁 Upload This Order's LR</button>
              <button type="button" class="btn btn-sm btn-secondary" style="font-size:0.78rem; padding:0.45rem 0.8rem; color:#64748b; border-color:#cbd5e1;" onclick="clearMissingLrRecord({{ $d['id'] }}, '{{ $d['orderId'] }}')" title="Reset status to LR Pending if old LR photo is unavailable">↺ Mark LR Pending</button>
            </div>
            @endif
          </div>
        @else
          <div style="margin-bottom:1rem; padding:1.2rem; background:rgba(220,38,38,0.06); border:1px dashed rgba(220,38,38,0.3); border-radius:10px; text-align:center;">
            <div style="color:#ef4444; font-weight:700; font-size:0.88rem; margin-bottom:8px;">LR Copy Pending for Order #{{ strtoupper((string)$d['orderId']) }}</div>
            @if(empty($isReadOnly))
            <div style="display:flex; justify-content:center; gap:8px; flex-wrap:wrap;">
              <button type="button" class="btn btn-sm btn-media-camera" style="font-size:0.82rem; padding:0.5rem 0.9rem;" onclick="document.getElementById('late-lr-cam-{{ $d['id'] }}').click()">📷 Camera</button>
              <button type="button" class="btn btn-sm btn-media-gallery" style="font-size:0.82rem; padding:0.5rem 0.9rem;" onclick="document.getElementById('late-lr-input-{{ $d['id'] }}').click()">📁 Upload This Order's LR Now</button>
            </div>
            @endif
          </div>
        @endif

        @if(!empty($d['orderLrCopies']) && count($d['orderLrCopies']) > 1)
          <div style="margin-bottom:1rem; padding:1rem; background:#f0f9ff; border-radius:10px; border:1px solid #bae6fd;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
              <div style="font-size:0.82rem; font-weight:700; color:#0369a1; display:flex; align-items:center; gap:6px;">
                <span>📦 All LR Copies for Order #{{ strtoupper((string)$d['orderId']) }}</span>
                <span class="badge" style="background:#0284c7; color:#fff; font-size:0.7rem; padding:2px 8px; border-radius:10px;">{{ count($d['orderLrCopies']) }} Copies</span>
              </div>
              <a href="{{ url((request()->segment(1) ?: 'dispatch') . '/dispatch/download-multiple-lr?order_id=' . $d['orderId']) }}" download class="btn btn-sm" style="padding:0.35rem 0.85rem; font-size:0.75rem; background:#0284c7; color:#fff !important; text-decoration:none; display:inline-flex; align-items:center; gap:4px; font-weight:700; border-radius:6px;">
                📥 Download All ({{ count($d['orderLrCopies']) }}) LRs (ZIP)
              </a>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(180px, 1fr)); gap:10px;">
              @foreach($d['orderLrCopies'] as $olr)
                @php
                  $olrDlUrl = $olr['downloadUrl'] ?? url((request()->segment(1) ?: 'dispatch') . '/dispatch/download-lr/' . $olr['logId']);
                  $olrViewUrl = $olr['viewUrl'] ?? $olr['url'];
                  $olrIsPdf = !empty($olr['isPdf']);
                  $olrFileName = $olr['fileName'] ?? ($olrIsPdf ? 'LR_Copy.pdf' : 'LR_Copy.jpg');
                @endphp
                <div style="background:#ffffff; border:1px solid {{ $olr['isCurrent'] ? '#0284c7' : '#e5e7eb' }}; border-radius:8px; padding:8px; display:flex; flex-direction:column; gap:6px; box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                  <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.72rem;">
                    <span style="font-weight:700; color:#111827;">Dispatch #{{ $olr['logId'] }}</span>
                    @if($olr['isCurrent'])
                      <span style="color:#0284c7; font-weight:700; font-size:0.65rem;">(CURRENT)</span>
                    @endif
                  </div>
                  @if($olrIsPdf)
                    <div onclick="app.viewLrCopy('{{ $olrViewUrl }}', '{{ $olrDlUrl }}', true, '{{ addslashes($olrFileName) }}')" style="width:100%; height:90px; border-radius:6px; cursor:pointer; background:#fef2f2; border:1px solid #fecaca; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:4px; color:#b91c1c;">
                      <span style="font-size:1.7rem; line-height:1;">📄</span>
                      <span style="font-size:0.7rem; font-weight:800;">PDF LR</span>
                    </div>
                  @else
                    <img src="{{ $olrViewUrl }}" data-fallback="{{ $olr['url'] }}" onerror="if(this.dataset.fallback && this.src !== this.dataset.fallback){ this.src = this.dataset.fallback; }" style="width:100%; height:90px; object-fit:contain; border-radius:6px; cursor:pointer; background:#ffffff; border:1px solid #f3f4f6;" onclick="app.viewLrCopy(this.src, '{{ $olrDlUrl }}', false)">
                  @endif
                  <div style="font-size:0.7rem; color:#6b7280; display:flex; justify-content:space-between; flex-wrap:wrap;">
                    <span>{{ $olr['date'] }}</span>
                    @if(!empty($olr['lrNo']))
                      <span style="font-weight:600; color:#111827;">LR: {{ $olr['lrNo'] }}</span>
                    @endif
                  </div>
                  <div style="display:flex; gap:4px; margin-top:2px;">
                    <button type="button" onclick="app.viewLrCopy('{{ $olrViewUrl }}', '{{ $olrDlUrl }}', {{ $olrIsPdf ? 'true' : 'false' }}, '{{ addslashes($olrFileName) }}')" class="btn btn-sm" style="flex:1; padding:0.25rem; font-size:0.72rem; background:#f59e0b; color:#0f172a !important; font-weight:700; border:none; border-radius:4px; cursor:pointer;">
                      {{ $olrIsPdf ? '👁️ PDF' : '🔍 View' }}
                    </button>
                    <a href="{{ $olrDlUrl }}" download class="btn btn-sm" style="flex:1; padding:0.25rem; font-size:0.72rem; background:#059669; color:#fff !important; text-decoration:none; display:flex; align-items:center; justify-content:center; gap:3px; font-weight:600; border-radius:4px;">
                      📥 Download
                    </a>
                  </div>
                </div>
              @endforeach
            </div>
          </div>
        @endif
        @if(empty($d['isOrderOnly']))
          <input type="file" id="late-lr-cam-{{ $d['id'] }}" accept="image/*" capture="environment" style="display:none;" onchange="app.handleLateLRUpload(event, {{ $d['id'] }}, {{ $idx }})">
          <input type="file" id="late-lr-input-{{ $d['id'] }}" accept="image/jpeg,image/jpg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf" style="display:none;" onchange="app.handleLateLRUpload(event, {{ $d['id'] }}, {{ $idx }})">
        @endif
      </div>
    </div>
  @empty
    <div class="card" style="padding:2rem; text-align:center; color:var(--text-muted);">
      No historical dispatch logs found.
    </div>
  @endforelse
</div>

@if($total > 0)
  <div class="pagination-wrapper" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-top:2rem; padding:1rem 1.2rem; background:#ffffff; border:1px solid #e5e7eb; border-radius:10px; box-shadow:0 1px 3px rgba(0,0,0,0.04);">
    <div style="display:flex; align-items:center; gap:10px; font-size:0.85rem; color:#4b5563;">
      <span>Showing <strong>{{ $startRecord }}</strong> to <strong>{{ $endRecord }}</strong> of <strong>{{ $total }}</strong> {{ $total == 1 ? 'record' : 'records' }}</span>
      <span style="color:#d1d5db;">|</span>
      <label for="history_per_page_select" style="margin:0; font-weight:600; color:#6b7280;">Per page:</label>
      <select id="history_per_page_select" onchange="window.location.href=this.value" style="padding:4px 8px; border-radius:6px; border:1px solid #d1d5db; background:#f9fafb; font-size:0.82rem; font-weight:600; color:#374151; cursor:pointer;">
        @foreach([10, 15, 25, 50, 100] as $pp)
          <option value="{{ request()->fullUrlWithQuery(['per_page' => $pp, 'page' => 1]) }}" {{ $perPage == $pp ? 'selected' : '' }}>{{ $pp }}</option>
        @endforeach
      </select>
    </div>

    @if($totalPages > 1)
      <div style="display:flex; align-items:center; gap:5px; flex-wrap:wrap;">
        {{-- First Page --}}
        @if($page > 1)
          <a href="{{ request()->fullUrlWithQuery(['page' => 1]) }}" class="pagination-btn" title="First Page" style="padding:5px 9px; border-radius:6px; border:1px solid #d1d5db; background:#ffffff; color:#374151; font-size:0.82rem; font-weight:600; text-decoration:none; display:inline-flex; align-items:center;">&laquo;</a>
          <a href="{{ request()->fullUrlWithQuery(['page' => $page - 1]) }}" class="pagination-btn" title="Previous Page" style="padding:5px 10px; border-radius:6px; border:1px solid #d1d5db; background:#ffffff; color:#374151; font-size:0.82rem; font-weight:600; text-decoration:none; display:inline-flex; align-items:center; gap:3px;">&lsaquo; Prev</a>
        @else
          <span class="pagination-btn disabled" style="padding:5px 9px; border-radius:6px; border:1px solid #e5e7eb; background:#f9fafb; color:#9ca3af; font-size:0.82rem; cursor:not-allowed;">&laquo;</span>
          <span class="pagination-btn disabled" style="padding:5px 10px; border-radius:6px; border:1px solid #e5e7eb; background:#f9fafb; color:#9ca3af; font-size:0.82rem; cursor:not-allowed;">&lsaquo; Prev</span>
        @endif

        {{-- Page Numbers --}}
        @php
          $startPage = max(1, $page - 2);
          $endPage = min($totalPages, $page + 2);
          if ($page <= 3) {
            $endPage = min(5, $totalPages);
          }
          if ($page >= $totalPages - 2) {
            $startPage = max(1, $totalPages - 4);
          }
        @endphp

        @if($startPage > 1)
          <a href="{{ request()->fullUrlWithQuery(['page' => 1]) }}" class="pagination-btn" style="padding:5px 10px; border-radius:6px; border:1px solid #d1d5db; background:#ffffff; color:#374151; font-size:0.82rem; font-weight:600; text-decoration:none;">1</a>
          @if($startPage > 2)
            <span style="padding:5px 4px; color:#9ca3af; font-size:0.82rem;">...</span>
          @endif
        @endif

        @for($p = $startPage; $p <= $endPage; $p++)
          @if($p == $page)
            <span class="pagination-btn active" style="padding:5px 11px; border-radius:6px; border:1px solid var(--primary, #D88A00); background:var(--primary, #D88A00); color:#000000; font-size:0.82rem; font-weight:800;">{{ $p }}</span>
          @else
            <a href="{{ request()->fullUrlWithQuery(['page' => $p]) }}" class="pagination-btn" style="padding:5px 10px; border-radius:6px; border:1px solid #d1d5db; background:#ffffff; color:#374151; font-size:0.82rem; font-weight:600; text-decoration:none;">{{ $p }}</a>
          @endif
        @endfor

        @if($endPage < $totalPages)
          @if($endPage < $totalPages - 1)
            <span style="padding:5px 4px; color:#9ca3af; font-size:0.82rem;">...</span>
          @endif
          <a href="{{ request()->fullUrlWithQuery(['page' => $totalPages]) }}" class="pagination-btn" style="padding:5px 10px; border-radius:6px; border:1px solid #d1d5db; background:#ffffff; color:#374151; font-size:0.82rem; font-weight:600; text-decoration:none;">{{ $totalPages }}</a>
        @endif

        {{-- Next / Last Page --}}
        @if($page < $totalPages)
          <a href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}" class="pagination-btn" title="Next Page" style="padding:5px 10px; border-radius:6px; border:1px solid #d1d5db; background:#ffffff; color:#374151; font-size:0.82rem; font-weight:600; text-decoration:none; display:inline-flex; align-items:center; gap:3px;">Next &rsaquo;</a>
          <a href="{{ request()->fullUrlWithQuery(['page' => $totalPages]) }}" class="pagination-btn" title="Last Page" style="padding:5px 9px; border-radius:6px; border:1px solid #d1d5db; background:#ffffff; color:#374151; font-size:0.82rem; font-weight:600; text-decoration:none; display:inline-flex; align-items:center;">&raquo;</a>
        @else
          <span class="pagination-btn disabled" style="padding:5px 10px; border-radius:6px; border:1px solid #e5e7eb; background:#f9fafb; color:#9ca3af; font-size:0.82rem; cursor:not-allowed;">Next &rsaquo;</span>
          <span class="pagination-btn disabled" style="padding:5px 9px; border-radius:6px; border:1px solid #e5e7eb; background:#f9fafb; color:#9ca3af; font-size:0.82rem; cursor:not-allowed;">&raquo;</span>
        @endif
      </div>
    @endif
  </div>
@endif

<script>
  let historySmartSelectedIndex = -1;

  function escapeHistoryHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function normalizeHistorySearchQuery(query) {
    return String(query || '')
      .toLowerCase()
      .trim()
      .replace(/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/g, '$1#$2');
  }

  function buildHistorySearchHaystack(d) {
    const itemsText = (d.items || []).map(i =>
      [i.formattedName, i.productName, i.rawProductName, i.grade].filter(Boolean).join(' ')
    ).join(' ');
    const ordId = String(d.orderId ?? '');
    const dspId = String(d.id ?? '');
    return [
      `order#${ordId}`, `ord#${ordId}`, `#${ordId}`, ordId,
      `dsp#${dspId}`, `dsp-${dspId}`, `#${dspId}`, dspId,
      d.companyName, d.salesPerson, d.transportName, d.dispatchedBy,
      d.lrNo, d.driverNo, d.vehicleNo, d.notes, itemsText
    ].filter(Boolean).join(' ').toLowerCase();
  }

  function getHistorySmartMatches(query) {
    const allLogs = Array.isArray(window.serverPageData && window.serverPageData.dispatchLogs)
      ? window.serverPageData.dispatchLogs
      : Object.values((window.serverPageData && window.serverPageData.dispatchLogs) || {});

    const activeCompany = document.getElementById('history-company-select')?.value || '';
    const norm = normalizeHistorySearchQuery(query);
    const tokens = norm ? norm.split(/\s+/).filter(Boolean) : [];

    const nonCancelled = allLogs.filter(d => String(d.status || '').toUpperCase().trim() !== 'CANCELLED');
    const scoped = activeCompany
      ? nonCancelled.filter(d => String(d.companyId ?? '') === String(activeCompany))
      : nonCancelled;

    const matched = scoped.filter(d => {
      if (!tokens.length) return true;
      const haystack = buildHistorySearchHaystack(d);
      return tokens.every(tok => {
        const cleanTok = tok.replace(/^#+/, '');
        return haystack.includes(tok) || (cleanTok && haystack.includes(cleanTok));
      });
    });

    if (!tokens.length) {
      return matched.slice(0, 15);
    }

    // Rank direct ID / LR / company prefix matches first
    matched.sort((a, b) => {
      const aId = String(a.id || '');
      const bId = String(b.id || '');
      const aOrd = String(a.orderId || '');
      const bOrd = String(b.orderId || '');
      const firstClean = tokens[0].replace(/^#+/, '');
      const aExact = (aId === firstClean || aOrd === firstClean || String(a.lrNo || '').toLowerCase() === firstClean) ? 1 : 0;
      const bExact = (bId === firstClean || bOrd === firstClean || String(b.lrNo || '').toLowerCase() === firstClean) ? 1 : 0;
      if (aExact !== bExact) return bExact - aExact;
      return new Date(b.date || 0) - new Date(a.date || 0);
    });

    return matched.slice(0, 20);
  }

  function renderHistorySmartResults(query) {
    const container = document.getElementById('history-smart-search-results');
    if (!container) return;

    const matches = getHistorySmartMatches(query);
    historySmartSelectedIndex = -1;

    if (!matches.length) {
      container.innerHTML = `
        <div style="padding:14px; text-align:center; color:#64748b; font-size:0.84rem;">
          <div>🔍 No dispatches match "<strong>${escapeHistoryHtml(query)}</strong>"</div>
          <div style="font-size:0.74rem; margin-top:4px; color:#94a3b8;">Try Order #ID, DSP #ID, Customer, LR No., Transporter, or Item name.</div>
        </div>
      `;
      container.style.display = 'block';
      return;
    }

    const html = matches.map((d, idx) => {
      const rawSt = String(d.dispatchStatus || d.status || 'PENDING').toUpperCase().replace(/_/g, ' ').trim();
      const stBadge = ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED'].includes(rawSt)
        ? '<span style="background:#16a34a; color:#fff; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">FULLY DISPATCHED</span>'
        : '<span style="background:#f59e0b; color:#fff; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">PARTIAL</span>';
      const lrBadge = d.hasPhysicalLr
        ? '<span style="background:#dcfce7; color:#15803d; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">LR UPLOADED</span>'
        : (d.hasRecordLr
          ? '<span style="background:#fef3c7; color:#b45309; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">LR MISSING</span>'
          : '<span style="background:#fee2e2; color:#b91c1c; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">LR PENDING</span>');

      const itemsSummary = (d.items || []).map(i => {
        const nm = String(i.formattedName || i.productName || 'Item');
        const qty = Number(i.dispatchedQty || 0);
        return `${nm} (${qty} kg)`;
      }).join(', ');

      return `
        <div class="history-search-item" data-idx="${idx}" data-dispatch-id="${d.id}"
             onclick="selectHistorySmartItem(${d.id})"
             style="padding:9px 13px; cursor:pointer;">
          <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
              <strong style="color:#0284c7; font-size:0.86rem;">DSP #${escapeHistoryHtml(d.id)}</strong>
              <span style="color:var(--primary, #D88A00); font-weight:700; font-size:0.84rem;">Order #${escapeHistoryHtml(d.orderId)}</span>
              <span class="hs-company" style="font-weight:700; color:#111827; font-size:0.88rem;">• ${escapeHistoryHtml(d.companyName || 'Customer')}</span>
            </div>
            <div style="display:flex; gap:5px; align-items:center;">
              ${stBadge}
              ${lrBadge}
            </div>
          </div>
          <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.75rem; color:#64748b; flex-wrap:wrap; gap:6px; margin-top:3px;">
            <div>
              <span>🚚 ${escapeHistoryHtml(d.transportName || 'N/A')}</span>
              ${d.lrNo ? `<span style="margin:0 4px;">|</span><span>LR: <strong>${escapeHistoryHtml(d.lrNo)}</strong></span>` : ''}
              <span style="margin:0 4px;">|</span>
              <span>Sales: <strong>${escapeHistoryHtml(d.salesPerson || 'N/A')}</strong></span>
            </div>
            <span style="font-weight:600;">${escapeHistoryHtml(d.dispatchDate || '')}</span>
          </div>
          ${itemsSummary ? `
            <div class="hs-items" style="font-size:0.73rem; color:#475569; margin-top:4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; background:#f8fafc; padding:3px 7px; border-radius:4px;">
              📦 ${escapeHistoryHtml(itemsSummary)}
            </div>
          ` : ''}
        </div>
      `;
    }).join('');

    container.innerHTML = html;
    container.style.display = 'block';
  }

  function onHistorySmartSearchInput(val) {
    const clearBtn = document.getElementById('history-smart-search-clear');
    if (clearBtn) {
      clearBtn.style.display = val && String(val).trim() !== '' ? 'block' : 'none';
    }
    renderHistorySmartResults(val);
  }

  function onHistorySmartSearchFocus() {
    const inp = document.getElementById('history-smart-search');
    renderHistorySmartResults(inp ? inp.value : '');
  }

  function onHistorySmartSearchKeydown(e) {
    const container = document.getElementById('history-smart-search-results');
    const isVisible = container && container.style.display !== 'none';
    const items = isVisible ? container.querySelectorAll('.history-search-item') : [];

    if (e.key === 'ArrowDown' && items.length) {
      e.preventDefault();
      historySmartSelectedIndex = (historySmartSelectedIndex + 1) % items.length;
      items.forEach((el, i) => {
        el.classList.toggle('active-item', i === historySmartSelectedIndex);
        if (i === historySmartSelectedIndex) el.scrollIntoView({ block: 'nearest' });
      });
    } else if (e.key === 'ArrowUp' && items.length) {
      e.preventDefault();
      historySmartSelectedIndex = (historySmartSelectedIndex - 1 + items.length) % items.length;
      items.forEach((el, i) => {
        el.classList.toggle('active-item', i === historySmartSelectedIndex);
        if (i === historySmartSelectedIndex) el.scrollIntoView({ block: 'nearest' });
      });
    } else if (e.key === 'Enter' && items.length && historySmartSelectedIndex >= 0) {
      e.preventDefault();
      const target = items[historySmartSelectedIndex];
      const dspId = target ? target.getAttribute('data-dispatch-id') : null;
      if (dspId) selectHistorySmartItem(dspId);
    } else if (e.key === 'Escape' && container) {
      container.style.display = 'none';
    }
  }

  function selectHistorySmartItem(dspId) {
    if (!dspId) return;
    const inp = document.getElementById('history-smart-search');
    const statusInp = document.getElementById('history-status-input');
    const form = document.getElementById('dispatch-history-filter-form');
    if (inp) inp.value = 'DSP #' + dspId;
    if (statusInp) statusInp.value = 'ALL';
    const results = document.getElementById('history-smart-search-results');
    if (results) results.style.display = 'none';
    if (form) form.submit();
  }

  function clearHistorySmartSearch() {
    const inp = document.getElementById('history-smart-search');
    const form = document.getElementById('dispatch-history-filter-form');
    const hadQuery = @json(trim((string)$q) !== '');
    if (inp) inp.value = '';
    const clearBtn = document.getElementById('history-smart-search-clear');
    if (clearBtn) clearBtn.style.display = 'none';
    const results = document.getElementById('history-smart-search-results');
    if (results) results.style.display = 'none';
    if (hadQuery && form) {
      form.submit();
    } else if (inp) {
      inp.focus();
    }
  }

  function initHistoryCompanySelect2() {
    const el = document.getElementById('history-company-select');
    if (!el) return;
    if (typeof window.jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') {
      setTimeout(initHistoryCompanySelect2, 60);
      return;
    }
    const $sel = jQuery(el);
    if ($sel.hasClass('select2-hidden-accessible')) {
      try { $sel.select2('destroy'); } catch (e) {}
    }
    $sel.select2({
      width: '100%',
      placeholder: 'ALL COMPANIES (TYPE TO SEARCH...)',
      allowClear: true
    });
    $sel.off('change.histComp').on('change.histComp', function() {
      if (this.form) this.form.submit();
    });
    $sel.off('select2:open.histCompFocus').on('select2:open.histCompFocus', function() {
      setTimeout(() => {
        const f = document.querySelector('.select2-container--open .select2-search__field');
        if (f) f.focus();
      }, 20);
    });
  }

  document.addEventListener('click', (e) => {
    const wrap = document.getElementById('history-smart-search-container');
    const results = document.getElementById('history-smart-search-results');
    if (wrap && results && !wrap.contains(e.target)) {
      results.style.display = 'none';
    }
  });

  document.addEventListener('DOMContentLoaded', () => {
    initHistoryCompanySelect2();
    const hasSearchQuery = @json(trim((string)$q) !== '' || !empty($companyId));
    if (hasSearchQuery) {
      const accordions = document.querySelectorAll('.disp-accordion-content');
      if (accordions.length === 1) {
        const onlyAcc = accordions[0];
        onlyAcc.style.display = 'block';
        const card = onlyAcc.closest('.dispatch-history-card');
        const chevron = card ? card.querySelector('.acc-chevron') : null;
        if (chevron) chevron.style.transform = 'rotate(180deg)';
      }
    }
  });

  function toggleHistoryAccordion(contentId, headerEl) {
    const content = document.getElementById(contentId);
    if (!content) return;
    const chevron = headerEl.querySelector('.acc-chevron');
    const isHidden = content.style.display === 'none' || content.style.display === '';
    
    if (isHidden) {
      content.style.display = 'block';
      if (chevron) chevron.style.transform = 'rotate(180deg)';
    } else {
      content.style.display = 'none';
      if (chevron) chevron.style.transform = 'rotate(0deg)';
    }
  }

  function confirmClearDispatchHistory() {
    if (!confirm('Are you sure you want to permanently delete ALL sales orders and dispatch history? This will wipe all orders and dispatches from both Dispatch History and Sales History. Users, companies, and products will remain 100% intact.')) {
      return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '{{ url(request()->segment(1) . "/dispatch/history/clear") }}';
    const csrf = document.createElement('input');
    csrf.type = 'hidden';
    csrf.name = '_token';
    csrf.value = '{{ csrf_token() }}';
    form.appendChild(csrf);
    document.body.appendChild(form);
    form.submit();
  }

  async function restoreLrArchiveUpload(event) {
    const files = event.target.files;
    if (!files || files.length === 0) return;

    const formData = new FormData();
    for (let i = 0; i < files.length; i++) {
      formData.append('files[]', files[i]);
    }

    if (window.app && app.toast) {
      app.toast('Restoring LR files to server & database...', 'info');
    }

    try {
      const resp = await fetch('{{ url((request()->segment(1) ?: "dispatch") . "/dispatch/restore-lr-archive") }}', {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: formData
      });
      const data = await resp.json();
      if (resp.ok && data && data.success) {
        if (window.app && app.toast) app.toast(data.message || 'LR files restored!');
        setTimeout(() => window.location.reload(), 700);
      } else {
        if (window.app && app.toast) app.toast((data && data.message) ? data.message : 'Failed to restore LR files.', 'error');
      }
    } catch (err) {
      if (window.app && app.toast) app.toast('Network error while uploading backup files.', 'error');
    } finally {
      event.target.value = '';
    }
  }

  async function clearMissingLrRecord(logId, orderId) {
    if (!confirm('Reset Order #' + orderId + ' status cleanly to LR PENDING?')) return;
    try {
      const resp = await fetch('{{ url((request()->segment(1) ?: "dispatch") . "/dispatch/clear-missing-lr") }}/' + logId, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({})
      });
      const data = await resp.json();
      if (resp.ok && data && data.success) {
        if (window.app && app.toast) app.toast(data.message || 'Updated to LR Pending.');
        setTimeout(() => window.location.reload(), 500);
      } else {
        if (window.app && app.toast) app.toast((data && data.message) ? data.message : 'Could not update LR status.', 'error');
      }
    } catch (err) {
      if (window.app && app.toast) app.toast('Network error.', 'error');
    }
  }
</script>
<!-- Floating Batch Download Bar for Multiple Selected LRs -->
<div id="lr-batch-bar" style="display:none; position:fixed; bottom:24px; left:50%; transform:translateX(-50%); z-index:9999; background:linear-gradient(135deg, #0f172a, #1e293b); color:#ffffff; padding:12px 24px; border-radius:50px; box-shadow:0 12px 35px rgba(0,0,0,0.55); align-items:center; gap:14px; border:1.5px solid rgba(255,255,255,0.15); backdrop-filter:blur(10px);">
  <div style="display:flex; align-items:center; gap:8px;">
    <span style="display:inline-block; width:10px; height:10px; border-radius:50%; background:#10b981; box-shadow:0 0 8px #10b981;"></span>
    <span id="lr-batch-count" style="font-weight:700; font-size:0.88rem; letter-spacing:0.3px;">0 Selected</span>
  </div>
  <div style="height:20px; width:1px; background:rgba(255,255,255,0.2);"></div>
  <button type="button" class="btn btn-sm" onclick="app.downloadSelectedLRs('zip')" style="background:#059669; color:#fff; font-weight:700; border-radius:30px; padding:6px 16px; border:none; display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-size:0.82rem;" title="Download all selected LR copies in a single ZIP file">
    📥 Download (ZIP)
  </button>
  <button type="button" class="btn btn-sm" onclick="app.downloadSelectedLRs('files')" style="background:#2563eb; color:#fff; font-weight:600; border-radius:30px; padding:6px 14px; border:none; display:inline-flex; align-items:center; gap:5px; cursor:pointer; font-size:0.82rem;" title="Download files individually">
    📥 Download Files (2-3)
  </button>
  <button type="button" onclick="app.clearLRSelection()" style="background:transparent; color:#94a3b8; border:none; cursor:pointer; font-size:0.85rem; padding:4px 8px; font-weight:600;" title="Clear Selection">
    ✕ Clear
  </button>
</div>
@endsection