@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')
<style>
.highlight-expected-delivery {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 800;
  font-size: 0.82rem;
  color: #0284c7 !important;
  background: rgba(2, 132, 199, 0.12);
  border: 1px solid rgba(2, 132, 199, 0.35);
  padding: 2px 8px;
  border-radius: 6px;
  letter-spacing: 0.3px;
  text-transform: uppercase;
  flex-wrap: wrap;
}
html.dark-mode .highlight-expected-delivery,
.dark-mode .highlight-expected-delivery {
  color: #38bdf8 !important;
  background: rgba(14, 165, 233, 0.18);
  border-color: rgba(56, 189, 248, 0.45);
}
.highlight-dispatch-date {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 800;
  font-size: 0.82rem;
  color: #16a34a !important;
  background: rgba(22, 163, 74, 0.12);
  border: 1px solid rgba(22, 163, 74, 0.35);
  padding: 2px 8px;
  border-radius: 6px;
  letter-spacing: 0.3px;
  text-transform: uppercase;
  flex-wrap: wrap;
}
html.dark-mode .highlight-dispatch-date,
.dark-mode .highlight-dispatch-date {
  color: #4ade80 !important;
  background: rgba(34, 197, 94, 0.18);
  border-color: rgba(74, 222, 128, 0.45);
}

/* Sales History Smart Search & Select2 Styles */
.sales-search-item {
  border-bottom: 1px solid #f1f5f9;
  transition: background 0.12s ease;
}
.sales-search-item:hover,
.sales-search-item.active-item {
  background: rgba(216, 138, 0, 0.08) !important;
  border-left: 3px solid var(--primary, #D88A00) !important;
}
.sales-filters-grid .select2-container {
  width: 100% !important;
}
.sales-filters-grid .select2-container--default .select2-selection--single {
  height: 43px !important;
  border-radius: 8px !important;
  border: 1px solid var(--border-soft, #DDCFAF) !important;
  background: var(--input-bg, #ffffff) !important;
  display: flex !important;
  align-items: center !important;
}
.sales-filters-grid .select2-container--default .select2-selection--single .select2-selection__rendered {
  color: var(--text-main, #333) !important;
  font-weight: 600 !important;
  font-size: 0.9rem !important;
  padding-left: 10px !important;
  padding-right: 36px !important;
  line-height: 41px !important;
}
.sales-filters-grid .select2-container--default .select2-selection--single .select2-selection__arrow {
  height: 41px !important;
  right: 6px !important;
}
.sales-filters-grid .select2-container--default .select2-selection--single .select2-selection__clear {
  color: #dc2626 !important;
  font-size: 1.15rem !important;
  margin-right: 6px !important;
}
html.dark-mode #sales-smart-search {
  background: rgba(255, 255, 255, 0.05) !important;
  border-color: rgba(255, 255, 255, 0.16) !important;
  color: #ffffff !important;
}
html.dark-mode #sales-smart-search::placeholder {
  color: #9ca3af !important;
}
html.dark-mode #sales-smart-search-results {
  background: #1f2937 !important;
  border-color: #374151 !important;
  box-shadow: 0 14px 30px rgba(0, 0, 0, 0.55) !important;
}
html.dark-mode .sales-search-item {
  border-bottom-color: rgba(255, 255, 255, 0.08) !important;
}
html.dark-mode .sales-search-item:hover,
html.dark-mode .sales-search-item.active-item {
  background: rgba(255, 255, 255, 0.09) !important;
}
html.dark-mode .sales-search-item .ss-company {
  color: #f9fafb !important;
}
html.dark-mode .sales-search-item .ss-items {
  background: rgba(255, 255, 255, 0.06) !important;
  color: #cbd5e1 !important;
}
html.dark-mode .sales-filters-grid .select2-container--default .select2-selection--single {
  background: rgba(255, 255, 255, 0.05) !important;
  border-color: rgba(255, 255, 255, 0.16) !important;
}
html.dark-mode .sales-filters-grid .select2-container--default .select2-selection--single .select2-selection__rendered {
  color: #f3f4f6 !important;
}
@media (max-width: 768px) {
  .sales-filters-grid {
    grid-template-columns: 1fr !important;
    gap: 8px !important;
  }
  .sales-smart-search-bar-row {
    flex-wrap: wrap !important;
  }
  .sales-smart-search-actions {
    width: 100%;
    display: flex;
    gap: 8px;
  }
  .sales-smart-search-actions .btn {
    flex: 1;
    justify-content: center;
  }
}
</style>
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
  $statusFilter = request('status', '');
  $dueFilter = request('due', '');

  $todayFormatted = now()->format('d-m-Y');

  $timeline = collect($pageData['orders'] ?? [])->map(fn($o) => array_merge($o, ['_type' => 'ORDER']));

  if ($dueFilter === 'today') {
    $timeline = $timeline->filter(function($item) use ($todayFormatted) {
      $oStatus = strtoupper($item['status'] ?? '');
      $dStatus = strtoupper(str_replace('_', ' ', $item['dispatchStatus'] ?? 'PENDING'));
      $isDone = in_array($dStatus, ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'FULLY_DISPATCHED', 'DISPATCHED', 'CLOSED']) ||
                $oStatus === 'CLOSED' ||
                ((float)($item['totalQty'] ?? 0) > 0 && (float)($item['remainingQty'] ?? 0) <= 0.001);
      if ($isDone || $oStatus === 'CANCELLED') {
        return false;
      }
      return ($item['dueDate'] ?? '') === $todayFormatted;
    });
  }

  if ($companyId) {
    $timeline = $timeline->filter(function($item) use ($companyId) {
      return (string)($item['companyId'] ?? '') === (string)$companyId;
    });
  }

  if ($statusFilter) {
    $timeline = $timeline->filter(function($item) use ($statusFilter) {
      $oStatus = strtoupper($item['status'] ?? '');
      $dStatus = strtoupper(str_replace('_', ' ', $item['dispatchStatus'] ?? 'PENDING'));
      $isDone = in_array($dStatus, ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'FULLY_DISPATCHED', 'DISPATCHED', 'CLOSED']) ||
                $oStatus === 'CLOSED' ||
                ((float)($item['totalQty'] ?? 0) > 0 && (float)($item['remainingQty'] ?? 0) <= 0.001);
      $isPartial = in_array($dStatus, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED', 'PARTIAL PENDING', 'PARTIAL_PENDING', 'PARTIAL_DISPATCH'])
                   || ((float)($item['dispatchedQty'] ?? 0) > 0 && !$isDone);
      
      if ($statusFilter === 'CANCELLED') {
        return $oStatus === 'CANCELLED';
      }
      if ($statusFilter === 'PENDING') {
        return ($oStatus !== 'CANCELLED') && !$isDone && !$isPartial;
      }
      if ($statusFilter === 'PARTIAL' || $statusFilter === 'PARTIAL_PENDING' || $statusFilter === 'PARTIAL_DISPATCH') {
        return ($oStatus !== 'CANCELLED') && $isPartial && !$isDone;
      }
      if ($statusFilter === 'DONE' || in_array($statusFilter, ['FULLY_DISPATCHED', 'FULLY DISPATCHED', 'FULLY_DISPATCH', 'FULLY DISPATCH'])) {
        return ($oStatus !== 'CANCELLED') && $isDone;
      }
      return $dStatus === $statusFilter;
    });
  }

  if (trim((string) $q) !== '') {
    $normalizedQ = preg_replace('/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/i', '$1#$2', strtolower(trim((string) $q)));
    $tokens = array_values(array_filter(preg_split('/\s+/', (string) $normalizedQ)));
    $timeline = $timeline->filter(function($item) use ($tokens) {
      $itemsText = collect($item['items'] ?? [])->map(function($i) {
        return trim(
          ($i['productName'] ?? '') . ' ' .
          ($i['rawProductName'] ?? '') . ' ' .
          ($i['grade'] ?? '')
        );
      })->implode(' ');
      $logsText = collect($item['dispatchLogs'] ?? [])->map(function($dl) {
        $dlId = (string) ($dl['id'] ?? '');
        return trim(
          "dsp#{$dlId} dsp-{$dlId} #{$dlId} " .
          ($dl['dispatchId'] ?? '') . ' ' .
          ($dl['lrNo'] ?? '') . ' ' .
          ($dl['driverNo'] ?? '') . ' ' .
          ($dl['dispatchedBy'] ?? '')
        );
      })->implode(' ');
      $ordId = (string) ($item['id'] ?? '');
      $haystack = strtolower(
        "order#{$ordId} ord#{$ordId} #{$ordId} {$ordId} " .
        ($item['companyName'] ?? '') . ' ' .
        ($item['createdBy'] ?? '') . ' ' .
        ($item['transportName'] ?? '') . ' ' .
        ($item['total'] ?? '') . ' ' .
        ($item['dispatchDate'] ?? '') . ' ' .
        ($item['dueDate'] ?? '') . ' ' .
        ($item['notes'] ?? '') . ' ' .
        $itemsText . ' ' .
        $logsText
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

  if ($dateRange && $dateRange !== 'all') {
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
      $timeline = $timeline->filter(function($item) use ($start, $end) {
        $date = \Carbon\Carbon::parse($item['date']);
        return $date->greaterThanOrEqualTo($start) && $date->lessThanOrEqualTo($end);
      });
    }
  }

  // Priority Sorting: Due Today (0) -> Overdue (1: 1 day, 2 days...) -> Upcoming (2: 1 day, 2 days...) -> Active No Due Date (3) -> Done (4) -> Cancelled (5)
  $todayKolkata = now()->timezone('Asia/Kolkata')->startOfDay();

  $timeline = $timeline->sortBy(function($item) use ($todayKolkata) {
    $orderStatus = strtoupper(trim(str_replace('_', ' ', (string)($item['status'] ?? ''))));
    $dispatchStatus = strtoupper(trim(str_replace('_', ' ', (string)($item['dispatchStatus'] ?? 'PENDING'))));
    $isDone = in_array($dispatchStatus, ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'FULLY_DISPATCHED', 'DISPATCHED', 'CLOSED']) ||
              $orderStatus === 'CLOSED' ||
              ((float)($item['totalQty'] ?? 0) > 0 && (float)($item['remainingQty'] ?? 0) <= 0.001);

    // Cancelled -> Group 5 (Bottom)
    if ($orderStatus === 'CANCELLED') {
      return sprintf('5_%012d_%010d', 999999999999 - strtotime($item['date'] ?? 'now'), 9999999999 - (int)($item['id'] ?? 0));
    }

    // Fully Dispatched / Completed -> Group 4 (Sorted by dispatch date, newest first)
    if ($isDone) {
      $dispTime = !empty($item['rawDispatchDate']) ? strtotime($item['rawDispatchDate']) : strtotime($item['date'] ?? 'now');
      return sprintf('4_%012d_%010d', 999999999999 - $dispTime, 9999999999 - (int)($item['id'] ?? 0));
    }

    $rawDue = $item['rawDueDate'] ?? (!empty($item['dueDate']) && $item['dueDate'] !== 'Not Specified' ? \Carbon\Carbon::parse($item['dueDate'], 'Asia/Kolkata')->format('Y-m-d') : null);
    $diffDays = null;
    if ($rawDue) {
      $dueObj = \Carbon\Carbon::parse($rawDue, 'Asia/Kolkata')->startOfDay();
      $diffDays = (int) $todayKolkata->diffInDays($dueObj, false);
    }

    if ($diffDays !== null) {
      if ($diffDays === 0) {
        // Due today -> Top priority (Group 0)
        return sprintf('0_%010d', 9999999999 - (int)($item['id'] ?? 0));
      } elseif ($diffDays < 0) {
        // Overdue -> Group 1 (most recent overdue first: 1 day overdue, 2 days overdue...)
        return sprintf('1_%06d_%010d', abs($diffDays), 9999999999 - (int)($item['id'] ?? 0));
      } else {
        // Upcoming -> Group 2 (closest due date first: 1 day left, 2 days left, 3 days left...)
        return sprintf('2_%06d_%010d', $diffDays, 9999999999 - (int)($item['id'] ?? 0));
      }
    }

    // Active with no due date -> Group 3
    return sprintf('3_%010d', 9999999999 - (int)($item['id'] ?? 0));
  })->values();

  $page = request('page', 1);
  $perPage = 15;
  $total = $timeline->count();
  $totalPages = ceil($total / $perPage);
  $paginated = $timeline->slice(($page - 1) * $perPage, $perPage);
  $paginatedArray = $paginated->values()->toArray();
@endphp

@php
  $salesActionPrefix = str_starts_with(strtolower(request()->segment(1) ?? ''), 'sales')
      ? request()->segment(1)
      : (request()->segment(1) ?: 'sales') . '/sales';
@endphp
<div class="flex-between mb-1" style="flex-wrap:wrap; gap:10px; align-items:center;">
  <h2 style="margin:0;">📈 Sales Orders History</h2>
  <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
    @if(empty($isReadOnly))
    <a class="btn btn-sm" href="{{ url($salesActionPrefix . '/action') }}" style="width:auto; padding:0.5rem 1rem; text-decoration:none;">+ Create New Order</a>
    @endif
    @php $pdfUrl = route('history.pdf', ['user_slug' => request()->segment(1) ?: 'sales', 'panel' => 'sales']) . '?range=' . urlencode((string)$dateRange) . '&start=' . urlencode((string)$startDate) . '&end=' . urlencode((string)$endDate) . '&company_id=' . urlencode((string)$companyId) . '&status=' . urlencode((string)$statusFilter) . '&q=' . urlencode((string)$q) . '&due=' . urlencode((string)$dueFilter); @endphp
    <button id="export-pdf-btn" class="btn btn-sm btn-secondary" style="width:auto; padding:0.5rem 1rem;"
      onclick="app.exportHistoryPdf(this, '{{ $pdfUrl }}')">📄 Export PDF</button>
    @if(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN']) && empty($isReadOnly))
      <button type="button" class="btn btn-sm" onclick="confirmClearSalesHistory()" style="width:auto; padding:0.5rem 1rem; background:#dc2626; color:#fff; border:none; border-radius:6px; font-weight:700; cursor:pointer;" title="Permanently clear all sales orders and dispatch records">
        🗑️ Clear All Sales History
      </button>
    @endif
  </div>
</div>

<!-- Quick Filter Buttons -->
<div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-bottom:0.8rem;">
  <a href="{{ request()->fullUrlWithQuery(['due' => null, 'status' => null, 'page' => 1]) }}" 
     style="padding:6px 14px; border-radius:20px; font-size:0.8rem; font-weight:600; text-decoration:none; display:inline-flex; align-items:center; gap:6px; {{ empty($statusFilter) ? 'background:var(--primary, #D88A00); color:#fff;' : 'background:rgba(255,255,255,0.06); border:1px solid var(--border-soft, rgba(0,0,0,0.1)); color:var(--text-main);' }}">
    All Orders
  </a>
  <a href="{{ request()->fullUrlWithQuery(['status' => 'PENDING', 'due' => null, 'page' => 1]) }}" 
     style="padding:6px 14px; border-radius:20px; font-size:0.8rem; font-weight:600; text-decoration:none; display:inline-flex; align-items:center; gap:6px; {{ $statusFilter === 'PENDING' ? 'background:#3b82f6; color:#fff;' : 'background:rgba(255,255,255,0.06); border:1px solid var(--border-soft, rgba(0,0,0,0.1)); color:var(--text-main);' }}">
    ⏳ Pending
  </a>
  <a href="{{ request()->fullUrlWithQuery(['status' => 'PARTIAL', 'due' => null, 'page' => 1]) }}" 
     style="padding:6px 14px; border-radius:20px; font-size:0.8rem; font-weight:600; text-decoration:none; display:inline-flex; align-items:center; gap:6px; {{ $statusFilter === 'PARTIAL' ? 'background:#f59e0b; color:#fff;' : 'background:rgba(255,255,255,0.06); border:1px solid var(--border-soft, rgba(0,0,0,0.1)); color:var(--text-main);' }}">
    📦 Partial
  </a>
  <a href="{{ request()->fullUrlWithQuery(['status' => 'DONE', 'due' => null, 'page' => 1]) }}" 
     style="padding:6px 14px; border-radius:20px; font-size:0.8rem; font-weight:600; text-decoration:none; display:inline-flex; align-items:center; gap:6px; {{ in_array($statusFilter, ['DONE', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'FULLY_DISPATCH', 'FULLY DISPATCH']) ? 'background:#16a34a; color:#fff;' : 'background:rgba(255,255,255,0.06); border:1px solid var(--border-soft, rgba(0,0,0,0.1)); color:var(--text-main);' }}">
    ✅ Fully Dispatched
  </a>
</div>

@php
  $hasActiveSalesFilters = trim((string) $q) !== '' || !empty($companyId) || ($dateRange && $dateRange !== 'all') || trim((string) $statusFilter) !== '' || trim((string) $dueFilter) !== '';
@endphp
<form id="sales-history-filter-form" method="GET" action="" style="margin-bottom:1.2rem; display:flex; flex-direction:column; gap:10px;">
  @if($dueFilter)
    <input type="hidden" name="due" value="{{ $dueFilter }}">
  @endif

  <!-- 3 Filter Boxes in 1 Line -->
  <div class="sales-filters-grid" style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:10px; align-items:center;">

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
      <select name="company_id" id="sales-history-company-select" style="width:100%; padding:0.65rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600;">
        <option value="">ALL COMPANIES</option>
        @foreach($pageData['companies'] ?? [] as $comp)
          <option value="{{ $comp['id'] }}" {{ (string)$companyId === (string)$comp['id'] ? 'selected' : '' }}>
            {{ strtoupper($comp['name']) }}
          </option>
        @endforeach
      </select>
    </div>

    <!-- 3rd: Status Filter -->
    <div>
      <select name="status" id="sales-history-status-select" onchange="this.form.submit()" style="width:100%; height:43px; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600;">
        <option value="">ALL STATUS</option>
        <option value="PENDING" {{ $statusFilter === 'PENDING' ? 'selected' : '' }}>PENDING</option>
        <option value="PARTIAL" {{ $statusFilter === 'PARTIAL' || $statusFilter === 'PARTIAL_PENDING' || $statusFilter === 'PARTIAL_DISPATCH' ? 'selected' : '' }}>PARTIAL</option>
        <option value="DONE" {{ in_array($statusFilter, ['DONE', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'FULLY_DISPATCH', 'FULLY DISPATCH']) ? 'selected' : '' }}>FULLY DISPATCHED</option>
        <option value="CANCELLED" {{ $statusFilter === 'CANCELLED' ? 'selected' : '' }}>CANCELLED</option>
      </select>
    </div>
  </div>

  @if($dateRange === 'custom')
    <div style="display:flex; gap:10px; align-items:center;">
      <input type="date" name="start" value="{{ $startDate }}" onchange="this.form.submit()"
        style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
      <input type="date" name="end" value="{{ $endDate }}" onchange="this.form.submit()"
        style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
    </div>
  @endif

  <!-- Smart Search Bar -->
  <div class="form-group" style="margin-bottom:0;" id="sales-smart-search-group">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:4px;">
      <label for="sales-smart-search" style="margin:0; font-size:0.78rem; font-weight:700; color:var(--text-main, #374151); display:inline-flex; align-items:center; gap:5px;">
        <span style="color:var(--primary, #D88A00);">🔍</span>
        <span>Smart Search</span>
      </label>
      <span style="font-size:0.73rem; color:var(--text-muted, #64748b); font-weight:500;">Type Customer, Order #, DSP #, LR No., Transporter, Amount, or Item</span>
    </div>
    <div class="sales-smart-search-bar-row" style="display:flex; gap:8px; align-items:stretch;">
      <div style="position:relative; flex:1;" id="sales-smart-search-container">
        <div style="position:relative; display:flex; align-items:center;">
          <svg style="position:absolute; left:12px; width:17px; height:17px; color:#9ca3af; pointer-events:none;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
          </svg>
          <input type="text"
                 name="q"
                 id="sales-smart-search"
                 placeholder="🔍 Smart search customer, Order #ID, items, LR no., transporter, amount..."
                 value="{{ $q }}"
                 autocomplete="off"
                 oninput="onSalesSmartSearchInput(this.value)"
                 onfocus="onSalesSmartSearchFocus()"
                 onkeydown="onSalesSmartSearchKeydown(event)"
                 style="padding:0.68rem 2.3rem 0.68rem 2.35rem; font-size:0.9rem; width:100%; border-radius:8px; border:1.5px solid var(--border-soft, #d1d5db); background:var(--input-bg, #ffffff); color:var(--text-main, #111827); font-weight:600; outline:none;">
          <button type="button"
                  id="sales-smart-search-clear"
                  onclick="clearSalesSmartSearch()"
                  style="display:{{ trim((string)$q) !== '' ? 'block' : 'none' }}; position:absolute; right:9px; background:none; border:none; color:#9ca3af; font-size:1.25rem; cursor:pointer; padding:0 4px; line-height:1;"
                  title="Clear smart search">&times;</button>
        </div>
        <div id="sales-smart-search-results"
             style="display:none; position:absolute; top:calc(100% + 4px); left:0; right:0; max-height:340px; overflow-y:auto; background:#ffffff; border:1.5px solid #cbd5e1; border-radius:10px; box-shadow:0 12px 28px rgba(0,0,0,0.16); z-index:1060; padding:4px 0;"></div>
      </div>
      <div class="sales-smart-search-actions" style="display:flex; gap:8px; align-items:stretch;">
        <button type="submit" class="btn btn-sm" style="width:auto; padding:0 1.05rem; font-size:0.85rem; font-weight:700; display:inline-flex; align-items:center; gap:5px; white-space:nowrap;">
          🔍 Search
        </button>
        @if($hasActiveSalesFilters)
          <a href="{{ url()->current() }}" class="btn btn-sm btn-secondary" style="width:auto; padding:0 0.9rem; font-size:0.84rem; text-decoration:none; display:inline-flex; align-items:center; gap:4px; white-space:nowrap;" title="Clear all filters">
            🔄 Reset
          </a>
        @endif
      </div>
    </div>
  </div>
</form>

<div style="display:flex; flex-direction:column; gap:10px;">
  @forelse($paginated as $idx => $item)
    @php
      $oStatus = strtoupper(str_replace('_', ' ', $item['status'] ?? ''));
      $ds = strtoupper(str_replace('_', ' ', $item['dispatchStatus'] ?? 'PENDING'));
      $isDone = in_array($ds, ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'FULLY_DISPATCHED', 'DISPATCHED', 'CLOSED']) ||
                $oStatus === 'CLOSED' ||
                ((float)($item['totalQty'] ?? 0) > 0 && (float)($item['remainingQty'] ?? 0) <= 0.001);
      $isPartial = in_array($ds, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED', 'PARTIAL PENDING', 'PARTIAL_PENDING', 'PARTIAL_DISPATCH'])
                   || ((float)($item['dispatchedQty'] ?? 0) > 0 && !$isDone);
      $canCancel = $oStatus !== 'CANCELLED' && $oStatus !== 'CLOSED' && !$isDone && !$isPartial;
      $canEdit = $oStatus !== 'CANCELLED' && $oStatus !== 'CLOSED' && !$isDone;

      if ($oStatus === 'CANCELLED') {
        $statusText = 'CANCELLED';
        $badgeClass = 'badge-danger';
        $customBadgeStyle = 'background:#dc2626; color:#fff;';
      } elseif ($isDone) {
        $statusText = 'FULLY DISPATCHED';
        $badgeClass = 'badge-done';
        $customBadgeStyle = 'background:#16a34a; color:#fff;';
      } elseif ($isPartial) {
        $statusText = 'PARTIAL';
        $badgeClass = 'badge-pending';
        $customBadgeStyle = 'background:#f59e0b; color:#fff;';
      } else {
        $statusText = 'PENDING';
        $badgeClass = 'badge-pending';
        $customBadgeStyle = 'background:#3b82f6; color:#fff;';
      }
    @endphp

    <div class="card sales-history-card" style="margin-bottom:0; padding:0; overflow:hidden; border-radius:12px; border:1px solid var(--border-soft, #e5e7eb); background:var(--bg-card, #ffffff); box-shadow:0 1px 3px rgba(0,0,0,0.04); transition:all 0.2s ease;">
      <!-- Header -->
      <div onclick="toggleHistoryAccordion('sales-acc-{{ $item['id'] }}', this)" style="cursor:pointer; padding:1.1rem; display:flex; justify-content:space-between; align-items:center; user-select:none; gap:10px;">
        <div style="flex:1; min-width:0;">
          <div style="font-weight:600; font-size:1rem; color:var(--text-main); line-height:1.3; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
            #{{ strtoupper((string)$item['id']) }} — {{ $item['companyName'] ?? 'N/A' }}
          </div>
          <div style="margin-top:6px; font-size:0.8rem; color:var(--text-muted); display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
            <span class="badge badge-open" style="font-size:0.6rem;">ORDER</span>
            <span>•</span>
            <span>{{ \Carbon\Carbon::parse($item['date'])->format('d-m-Y') }}</span>
            @if(!empty($item['dueDate']))
              @php
                $rawDue = $item['rawDueDate'] ?? (!empty($item['dueDate']) && $item['dueDate'] !== 'Not Specified' ? \Carbon\Carbon::parse($item['dueDate'])->format('Y-m-d') : null);
                $historyDueBadge = '';
                if ($rawDue && !$isDone && $oStatus !== 'CANCELLED') {
                  $todayKolkata = now()->timezone('Asia/Kolkata')->startOfDay();
                  $diffDays = (int) $todayKolkata->diffInDays(\Carbon\Carbon::parse($rawDue, 'Asia/Kolkata')->startOfDay(), false);
                  if ($diffDays < 0) {
                    $days = abs($diffDays);
                    $historyDueBadge = '<span style="font-size:0.72rem; padding:2px 7px; border-radius:4px; font-weight:700; background:#fef2f2; border:1px solid #fecaca; color:#dc2626; margin-left:4px;">' . $days . ' ' . ($days === 1 ? 'day' : 'days') . ' overdue</span>';
                  } elseif ($diffDays === 0) {
                    $historyDueBadge = '<span style="font-size:0.72rem; padding:2px 7px; border-radius:4px; font-weight:700; background:#fffbeb; border:1px solid #fde68a; color:#b45309; margin-left:4px;">Due today</span>';
                  } else {
                    $historyDueBadge = '<span style="font-size:0.72rem; padding:2px 7px; border-radius:4px; font-weight:700; background:#ecfdf5; border:1px solid #a7f3d0; color:#047857; margin-left:4px;">' . $diffDays . ' ' . ($diffDays === 1 ? 'day' : 'days') . ' left</span>';
                  }
                }
              @endphp
              <span>•</span>
              <span class="highlight-expected-delivery">EXPECTED DELIVERY DATE: <strong style="color:var(--text-main, #111827); font-weight:800; margin-left:3px;">{{ $item['dueDate'] }}</strong>{!! $historyDueBadge !!}</span>
            @endif
            @if(!empty($item['dispatchDate']))
              <span>•</span>
              <span class="highlight-dispatch-date">DISPATCH DATE: <strong style="color:var(--text-main, #111827); font-weight:800; margin-left:3px;">{{ $item['dispatchDate'] }}</strong>@if(!empty($item['dispatchLogs']) && count($item['dispatchLogs']) > 1)<span style="font-size:0.7rem; color:var(--text-muted); font-weight:600; margin-left:3px;">(Latest)</span>@endif</span>
            @endif
            @if(!empty($item['lrCopies']) && count($item['lrCopies']) > 0)
              <span>•</span>
              <span class="badge badge-done" style="font-size:0.65rem; background:#16a34a; color:#ffffff !important; padding:2px 6px; border-radius:4px; font-weight:700;">LR UPLOADED</span>
            @elseif(in_array(strtoupper(str_replace('_', ' ', $item['dispatchStatus'] ?? '')), ['DONE', 'PARTIAL', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED', 'PARTIAL PENDING', 'PARTIAL_PENDING', 'FULLY DISPATCHED']))
              <span>•</span>
              <span class="badge badge-pending" style="font-size:0.65rem; background:#dc2626; color:#ffffff !important; padding:2px 6px; border-radius:4px; font-weight:700;">LR PENDING</span>
            @endif
          </div>
        </div>

        <!-- Dispatch Status in True Center -->
        <div style="flex:1; display:flex; justify-content:center; align-items:center;">
          <span class="badge {{ $badgeClass }}" style="{{ $customBadgeStyle }} font-size:0.75rem; padding:4px 12px; border-radius:12px; font-weight:700; white-space:nowrap;">
            {{ $statusText }}
          </span>
        </div>

        <!-- Right Side: Total Amount + Edit Order + Chevron -->
        <div style="flex:1; display:flex; align-items:center; justify-content:flex-end; gap:12px; text-align:right;">
          <div style="font-weight:bold; color:var(--primary, #D88A00); font-size:1.15rem; white-space:nowrap;">₹{{ number_format($item['total'], 2) }}</div>
          @if($canEdit && empty($isReadOnly))
            <a class="btn btn-sm" href="{{ url($salesActionPrefix . '/action?edit=' . $item['id']) }}" onclick="event.stopPropagation()" style="background:var(--warning, #FFA500); color:#000; padding:0.35rem 0.8rem; font-weight:bold; font-size:0.75rem; border-radius:6px; width:auto; text-decoration:none; display:inline-flex; align-items:center; gap:4px; white-space:nowrap;">✏️ Edit Order</a>
          @endif
          <div class="acc-chevron" style="transition:transform 0.25s ease; color:var(--text-muted); display:flex; align-items:center;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
          </div>
        </div>
      </div>

      <!-- Expanded Details -->
      <div id="sales-acc-{{ $item['id'] }}" class="sales-accordion-content" style="display:none; padding:1.2rem; border-top:1px solid var(--glass-border, rgba(255,255,255,0.06)); background:rgba(0,0,0,0.02);">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px, 1fr)); gap:1rem; margin-bottom:1rem;">
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Company</div>
            <div style="font-weight:600; font-size:0.9rem;">{{ $item['companyName'] ?? 'N/A' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Transport</div>
            <div style="font-weight:600; font-size:0.9rem;">{{ $item['transporter']['name'] ?? ($item['transportName'] ?? 'N/A') }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Sales By</div>
            <div style="font-weight:600; font-size:0.9rem; color:var(--primary-light, #F4B400);">{{ $item['createdBy'] ?? 'System' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Date & Time</div>
            <div style="font-size:0.85rem; font-weight:500;">{{ \Carbon\Carbon::parse($item['date'])->timezone('Asia/Kolkata')->format('d-m-Y, h:i A') }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Expected Delivery Date</div>
            <div style="font-size:0.85rem; font-weight:700; color:var(--text-main, #111827);">{{ $item['dueDate'] ?? 'N/A' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Dispatch Date</div>
            <div style="font-size:0.85rem; font-weight:700; color:{{ !empty($item['dispatchDate']) ? '#16a34a' : 'var(--text-muted)' }};">
              {{ $item['dispatchDateTime'] ?? ($item['dispatchDate'] ?? 'Not Dispatched') }}
            </div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Total Amount</div>
            <div style="font-weight:700; font-size:1.15rem; color:var(--primary, #D88A00);">₹{{ number_format($item['total'] ?? 0, 2) }}</div>
          </div>
        </div>

        @if(!empty($item['notes']))
          <div style="margin-bottom:1rem; padding:0.8rem 1rem; background:rgba(0,0,0,0.03); border-radius:8px; border:1px solid var(--border-soft, rgba(0,0,0,0.08)); width:100%; box-sizing:border-box; word-break:break-word; overflow-wrap:anywhere;">
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:4px;">Notes / Instructions</div>
            <div style="font-size:0.88rem; color:var(--text-main); word-break:break-word; overflow-wrap:anywhere; white-space:pre-wrap; line-height:1.5;">{{ $item['notes'] }}</div>
          </div>
        @endif

        @if(!empty($item['dispatchLogs']) && count($item['dispatchLogs']) > 1)
          <div style="margin-bottom:1rem; padding:0.75rem 1rem; background:rgba(37,99,235,0.05); border:1px solid rgba(37,99,235,0.2); border-radius:8px;">
            <div style="font-size:0.78rem; font-weight:700; color:#2563eb; text-transform:uppercase; margin-bottom:6px;">
              📦 Dispatch History ({{ count($item['dispatchLogs']) }} Rounds)
            </div>
            <div style="display:flex; flex-wrap:wrap; gap:8px;">
              @foreach($item['dispatchLogs'] as $dLog)
                <div style="font-size:0.8rem; background:var(--card-bg, rgba(255,255,255,0.05)); padding:4px 10px; border-radius:6px; border:1px solid var(--border-soft, rgba(0,0,0,0.1)); display:inline-flex; align-items:center; gap:6px;">
                  <span style="font-weight:700; color:#0284c7;">{{ $dLog['dispatchId'] }}</span>
                  <span style="color:var(--text-muted);">•</span>
                  <span style="font-weight:600; color:var(--text-main);">{{ $dLog['dateTime'] ?? $dLog['date'] }}</span>
                  @if(!empty($dLog['dispatchedBy']))
                    <span style="color:var(--text-muted); font-size:0.75rem;">by {{ $dLog['dispatchedBy'] }}</span>
                  @endif
                </div>
              @endforeach
            </div>
          </div>
        @endif

        <div class="table-container" style="margin-bottom:1rem; overflow-x:auto;">
          <table style="width:100%; font-size:0.85rem; border-collapse:collapse;">
            <thead>
              <tr style="border-bottom:1px solid rgba(255,255,255,0.08); text-align:left; color:var(--text-muted);">
                <th style="padding:6px;">Product</th>
                <th style="padding:6px;">Grade</th>
                <th style="padding:6px;">Total Qty</th>
                <th style="padding:6px; color:#16a34a;">Dispatched</th>
                <th style="padding:6px; color:#ef4444;">Pending</th>
                <th style="padding:6px; text-align:right;">Rate</th>
              </tr>
            </thead>
            <tbody>
              @forelse($item['items'] ?? [] as $prod)
                @php
                  $totQ = (float)($prod['quantity'] ?? 0);
                  $dispQ = (float)($prod['dispatchedQty'] ?? $prod['dispatched_qty'] ?? 0);
                  $pendQ = (float)($prod['remainingQty'] ?? max(0, $totQ - $dispQ));
                  $fmt = fn($v) => (floor($v) == $v ? number_format($v, 0) : number_format($v, 2)) . ' kg';
                @endphp
                <tr style="border-bottom:1px solid rgba(255,255,255,0.04);">
                  <td style="padding:8px 6px; font-weight:600;">{{ $prod['productName'] ?? 'Unknown' }}</td>
                  <td style="padding:8px 6px;">{{ $prod['grade'] ?: '—' }}</td>
                  <td style="padding:8px 6px; font-weight:600;">{{ $fmt($totQ) }}</td>
                  <td style="padding:8px 6px; color:#16a34a; font-weight:700;">{{ $fmt($dispQ) }}</td>
                  <td style="padding:8px 6px; color:#ef4444; font-weight:700;">{{ $fmt($pendQ) }}</td>
                  <td style="padding:8px 6px; text-align:right; font-weight:600;">₹{{ number_format($prod['price'] ?? 0, 2) }}</td>
                </tr>
              @empty
                <tr><td colspan="6" style="text-align:center; padding:8px; color:var(--text-muted);">No products</td></tr>
              @endforelse
              @if(!empty($item['items']) && count($item['items']) > 1)
                @php
                  $sumTot = (float) collect($item['items'])->sum('quantity');
                  $sumDisp = (float) collect($item['items'])->sum(fn($i) => $i['dispatchedQty'] ?? $i['dispatched_qty'] ?? 0);
                  $sumPend = (float) collect($item['items'])->sum(fn($i) => $i['remainingQty'] ?? max(0, ($i['quantity'] ?? 0) - ($i['dispatchedQty'] ?? 0)));
                @endphp
                <tr style="border-top:2px solid rgba(0,0,0,0.08); font-weight:bold; background:rgba(0,0,0,0.02);">
                  <td colspan="2" style="padding:8px 6px; text-transform:uppercase; font-size:0.8rem; color:var(--text-muted);">Total</td>
                  <td style="padding:8px 6px;">{{ $fmt($sumTot) }}</td>
                  <td style="padding:8px 6px; color:#16a34a;">{{ $fmt($sumDisp) }}</td>
                  <td style="padding:8px 6px; color:#ef4444;">{{ $fmt($sumPend) }}</td>
                  <td style="padding:8px 6px; text-align:right; color:var(--primary, #D88A00);">₹{{ number_format($item['total'] ?? 0, 2) }}</td>
                </tr>
              @endif
            </tbody>
          </table>
        </div>

        @if(!empty($item['lrCopies']) && count($item['lrCopies']) > 0)
          <div style="margin-bottom:1rem; padding:1rem; background:rgba(46,204,113,0.04); border-radius:10px; border:1px solid rgba(46,204,113,0.3); box-sizing:border-box;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; flex-wrap:wrap; gap:8px;">
              <div style="color:#2ecc71; font-size:0.82rem; text-transform:uppercase; font-weight:700; display:flex; align-items:center; gap:8px;">
                <span>📦 Dispatched Lorry Receipt (LR) Copies</span>
                <span class="badge badge-done" style="font-size:0.65rem; background:#16a34a; color:#ffffff !important; padding:2px 8px; border-radius:10px; font-weight:700;">LR UPLOADED</span>
                <span style="font-size:0.72rem; color:var(--text-muted); font-weight:600;">({{ count($item['lrCopies']) }} {{ count($item['lrCopies']) === 1 ? 'Copy' : 'Copies' }})</span>
              </div>
              @if(count($item['lrCopies']) > 1)
                <a href="{{ url(request()->segment(1) . '/dispatch/download-multiple-lr?order_id=' . $item['id']) }}" download onclick="event.stopPropagation()" class="btn btn-sm" style="padding:0.35rem 0.85rem; font-size:0.75rem; background:#0284c7 !important; color:#ffffff !important; text-decoration:none; display:inline-flex; align-items:center; gap:5px; font-weight:700; border-radius:6px; border:none; box-shadow:0 1px 3px rgba(0,0,0,0.15);" title="Download all {{ count($item['lrCopies']) }} LR copies as ZIP">
                  📥 Download All ({{ count($item['lrCopies']) }}) LRs (ZIP)
                </a>
              @endif
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:12px;">
              @foreach($item['lrCopies'] as $lr)
                @php
                  $lrDlUrl = $lr['downloadUrl'] ?? url(request()->segment(1) . '/dispatch/download-lr/' . $lr['id']);
                  $lrFallback = $lr['fallbackUrl'] ?? $lr['url'];
                  $salesLrIsPdf = !empty($lr['isPdf']);
                  $salesLrFileName = $lr['fileName'] ?? ($salesLrIsPdf ? 'LR_Copy.pdf' : 'LR_Copy.jpg');
                @endphp
                <div style="background:rgba(0,0,0,0.22); border:1px solid rgba(46,204,113,0.25); border-radius:8px; padding:10px; display:flex; flex-direction:column; gap:6px; box-sizing:border-box;">
                  <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.75rem;">
                    <span style="font-weight:700; color:#2ecc71;">{{ $lr['dispatchId'] }}</span>
                    @if(!empty($lr['lrNo']))
                      <span style="font-size:0.7rem; color:var(--text-muted); font-weight:600;">LR: {{ $lr['lrNo'] }}</span>
                    @endif
                  </div>
                  @if($salesLrIsPdf)
                    <div style="position:relative; width:100%; height:110px; border-radius:6px; overflow:hidden; background:rgba(220,38,38,0.12); border:1px solid rgba(248,113,113,0.35); cursor:pointer; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:4px;" onclick="app.viewLrCopy('{{ $lr['url'] }}', '{{ $lrDlUrl }}', true, '{{ addslashes($salesLrFileName) }}')">
                      <span style="font-size:2rem; line-height:1;">📄</span>
                      <span style="font-size:0.75rem; font-weight:700; color:#fca5a5;">PDF LR Document</span>
                      <span style="position:absolute; bottom:4px; right:4px; background:rgba(0,0,0,0.7); color:#fff; font-size:0.65rem; padding:2px 6px; border-radius:4px; pointer-events:none;">👁️ View PDF</span>
                    </div>
                  @else
                    <div style="position:relative; width:100%; height:110px; border-radius:6px; overflow:hidden; background:rgba(0,0,0,0.3); cursor:pointer;" onclick="app.viewLrCopy('{{ $lr['url'] }}', '{{ $lrDlUrl }}', false)">
                      <img src="{{ $lr['url'] }}" data-fallback="{{ $lrFallback }}" onerror="if(this.dataset.fallback && this.src !== this.dataset.fallback){ this.src = this.dataset.fallback; }" alt="{{ $lr['dispatchId'] }}" style="width:100%; height:100%; object-fit:contain; border-radius:6px; transition:transform 0.2s;" onmouseover="this.style.transform='scale(1.04)'" onmouseout="this.style.transform='scale(1)'">
                      <span style="position:absolute; bottom:4px; right:4px; background:rgba(0,0,0,0.7); color:#fff; font-size:0.65rem; padding:2px 6px; border-radius:4px; pointer-events:none;">🔍 View</span>
                    </div>
                  @endif
                  <div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;">
                    {{ $lr['dispatchId'] }} · {{ $lr['date'] }}
                  </div>
                  <div style="display:flex; gap:6px; margin-top:2px;">
                    <button type="button" onclick="app.viewLrCopy('{{ $lr['url'] }}', '{{ $lrDlUrl }}', {{ $salesLrIsPdf ? 'true' : 'false' }}, '{{ addslashes($salesLrFileName) }}')" class="btn btn-sm" style="flex:1; padding:0.35rem 0.5rem; font-size:0.75rem; background:#f59e0b !important; color:#0f172a !important; font-weight:700; border-radius:5px; border:none; cursor:pointer;">
                      {{ $salesLrIsPdf ? '👁️ View PDF' : '🔍 View' }}
                    </button>
                    <a href="{{ $lrDlUrl }}" download onclick="event.stopPropagation()" class="btn btn-sm" style="flex:1; padding:0.35rem 0.5rem; font-size:0.75rem; background:#059669 !important; color:#ffffff !important; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-weight:600; border-radius:5px; border:none;" title="Download {{ $lr['dispatchId'] }} LR Copy">
                      📥 Download
                    </a>
                  </div>
                </div>
              @endforeach
            </div>
          </div>
        @elseif(in_array(strtoupper(str_replace('_', ' ', $item['dispatchStatus'] ?? '')), ['DONE', 'PARTIAL', 'PARTIAL DISPATCH', 'FULLY DISPATCHED']))
          <div style="margin-bottom:1rem; padding:0.6rem 1rem; background:rgba(220,38,38,0.04); border-radius:8px; border:1px dashed rgba(220,38,38,0.3); display:flex; justify-content:space-between; align-items:center;">
            <div style="font-size:0.8rem; color:#ef4444; font-weight:600;">
              📦 Lorry Receipt (LR) Copy Pending
              @if(!empty($item['dispatchDate']))
                <span style="color:var(--text-muted); font-weight:normal; margin-left:6px;">(Dispatched: {{ $item['dispatchDateTime'] ?? $item['dispatchDate'] }})</span>
              @endif
            </div>
            <span class="badge badge-pending" style="font-size:0.65rem; background:#dc2626; color:#ffffff !important; padding:2px 8px; border-radius:10px; font-weight:700;">LR PENDING</span>
          </div>
        @endif

        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:0.8rem;">
          @if(empty($isReadOnly))
            @if($canEdit)
              <a class="btn btn-sm" href="{{ url($salesActionPrefix . '/action?edit=' . $item['id']) }}" style="width:auto; padding:0.45rem 1rem; font-size:0.82rem; text-decoration:none; display:inline-flex; align-items:center; gap:5px; background:var(--warning, #FFA500); color:#000; font-weight:700; border-radius:6px;">
                ✏️ Edit Order
              </a>
            @endif
            @if($canCancel)
              <button class="btn btn-sm" onclick="app.cancelSalesOrder({{ $item['id'] }})" style="width:auto; padding:0.45rem 1rem; font-size:0.82rem; background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:#ef4444; display:inline-flex; align-items:center; gap:5px; cursor:pointer; border-radius:6px;">
                🚫 Cancel Order
              </button>
            @endif
            @if($isDone)
              <button type="button" class="btn btn-sm" disabled style="width:auto; padding:0.45rem 1rem; font-size:0.82rem; background:rgba(156,163,175,0.12); border:1px solid rgba(156,163,175,0.3); color:#9ca3af; display:inline-flex; align-items:center; gap:5px; font-weight:700; cursor:not-allowed; border-radius:6px; opacity:0.65;" title="Cannot delete order: This order has already been fully dispatched.">
                🗑️ Delete Order
              </button>
            @elseif(!$isPartial)
              <button type="button" class="btn btn-sm" onclick="app.deleteSalesOrder({{ $item['id'] }})" style="width:auto; padding:0.45rem 1rem; font-size:0.82rem; background:rgba(220,38,38,0.12); border:1px solid rgba(220,38,38,0.35); color:#dc2626; display:inline-flex; align-items:center; gap:5px; font-weight:700; cursor:pointer; border-radius:6px;" title="Permanently delete this order from Sales and Dispatch">
                🗑️ Delete Order
              </button>
            @endif
          @endif
          <a class="btn btn-sm btn-secondary" href="{{ url((request()->segment(1) === 'sales' ? 'sales' : request()->segment(1) . '/sales') . '/order/pdf/' . $item['id']) }}" target="_blank" style="width:auto; padding:0.45rem 1rem; font-size:0.82rem; text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
            📄 Download PDF
          </a>
          @if(!empty($item['lrCopies']) && count($item['lrCopies']) === 1)
            <a href="{{ url(request()->segment(1) . '/dispatch/download-lr/' . $item['lrCopies'][0]['id']) }}" download class="btn btn-sm" style="width:auto; padding:0.45rem 1rem; font-size:0.82rem; text-decoration:none; display:inline-flex; align-items:center; gap:5px; background:#059669 !important; color:#fff !important; font-weight:600; border-radius:6px;" title="Download LR Copy">
              📥 Download LR
            </a>
          @elseif(!empty($item['lrCopies']) && count($item['lrCopies']) > 1)
            <a href="{{ url(request()->segment(1) . '/dispatch/download-multiple-lr?order_id=' . $item['id']) }}" download class="btn btn-sm" style="width:auto; padding:0.45rem 1rem; font-size:0.82rem; text-decoration:none; display:inline-flex; align-items:center; gap:5px; background:#0284c7 !important; color:#fff !important; font-weight:600; border-radius:6px;" title="Download all {{ count($item['lrCopies']) }} LR copies as ZIP">
              📥 Download All ({{ count($item['lrCopies']) }}) LRs
            </a>
          @endif
        </div>
      </div>
    </div>
  @empty
    <div class="card" style="padding:2rem; text-align:center; color:var(--text-muted);">
      No sales orders found for this period.
    </div>
  @endforelse
</div>

@if($totalPages > 1)
  <div style="display:flex; justify-content:center; gap:8px; margin-top:1.5rem;">
    @if($page > 1)
      <a class="btn btn-sm btn-secondary" href="{{ request()->fullUrlWithQuery(['page' => $page - 1]) }}" style="width:auto; text-decoration:none;">&laquo; Prev</a>
    @endif
    <span style="align-self:center; color:var(--text-muted);">Page {{ $page }} of {{ $totalPages }}</span>
    @if($page < $totalPages)
      <a class="btn btn-sm btn-secondary" href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}" style="width:auto; text-decoration:none;">Next &raquo;</a>
    @endif
  </div>
@endif

<script>
  let salesSmartSelectedIndex = -1;

  function escapeSalesHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function normalizeSalesSearchQuery(query) {
    return String(query || '')
      .toLowerCase()
      .trim()
      .replace(/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/g, '$1#$2');
  }

  function buildSalesSearchHaystack(o) {
    const itemsText = (o.items || []).map(i =>
      [i.productName, i.rawProductName, i.grade].filter(Boolean).join(' ')
    ).join(' ');
    const logsText = (o.dispatchLogs || []).map(dl => {
      const dlId = String(dl.id ?? '');
      return [`dsp#${dlId}`, `dsp-${dlId}`, `#${dlId}`, dl.dispatchId, dl.lrNo, dl.driverNo, dl.dispatchedBy].filter(Boolean).join(' ');
    }).join(' ');
    const ordId = String(o.id ?? '');
    return [
      `order#${ordId}`, `ord#${ordId}`, `#${ordId}`, ordId,
      o.companyName, o.createdBy, o.transportName,
      o.total, o.dispatchDate, o.dueDate, o.notes,
      itemsText, logsText
    ].filter(Boolean).join(' ').toLowerCase();
  }

  function getSalesSmartMatches(query) {
    const allOrders = Array.isArray(window.serverPageData && window.serverPageData.orders)
      ? window.serverPageData.orders
      : Object.values((window.serverPageData && window.serverPageData.orders) || {});

    const activeCompany = document.getElementById('sales-history-company-select')?.value || '';
    const norm = normalizeSalesSearchQuery(query);
    const tokens = norm ? norm.split(/\s+/).filter(Boolean) : [];

    const scoped = activeCompany
      ? allOrders.filter(o => String(o.companyId ?? '') === String(activeCompany))
      : allOrders;

    const matched = scoped.filter(o => {
      if (!tokens.length) return true;
      const haystack = buildSalesSearchHaystack(o);
      return tokens.every(tok => {
        const cleanTok = tok.replace(/^#+/, '');
        return haystack.includes(tok) || (cleanTok && haystack.includes(cleanTok));
      });
    });

    if (!tokens.length) {
      return matched.slice(0, 15);
    }

    matched.sort((a, b) => {
      const firstClean = tokens[0].replace(/^#+/, '');
      const aExact = (String(a.id || '') === firstClean) ? 1 : 0;
      const bExact = (String(b.id || '') === firstClean) ? 1 : 0;
      if (aExact !== bExact) return bExact - aExact;
      return new Date(b.date || 0) - new Date(a.date || 0);
    });

    return matched.slice(0, 20);
  }

  function renderSalesSmartResults(query) {
    const container = document.getElementById('sales-smart-search-results');
    if (!container) return;

    const matches = getSalesSmartMatches(query);
    salesSmartSelectedIndex = -1;

    if (!matches.length) {
      container.innerHTML = `
        <div style="padding:14px; text-align:center; color:#64748b; font-size:0.84rem;">
          <div>🔍 No sales orders match "<strong>${escapeSalesHtml(query)}</strong>"</div>
          <div style="font-size:0.74rem; margin-top:4px; color:#94a3b8;">Try Order #ID, Customer name, Transporter, LR No., Amount, or Item.</div>
        </div>
      `;
      container.style.display = 'block';
      return;
    }

    const html = matches.map((o, idx) => {
      const oSt = String(o.status || '').toUpperCase().replace(/_/g, ' ').trim();
      const dSt = String(o.dispatchStatus || 'PENDING').toUpperCase().replace(/_/g, ' ').trim();
      const isDone = ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'DISPATCHED', 'CLOSED'].includes(dSt)
        || oSt === 'CLOSED'
        || (Number(o.totalQty || 0) > 0 && Number(o.remainingQty || 0) <= 0.001);
      const isPartial = !isDone && (['PARTIAL', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED', 'PARTIAL PENDING'].includes(dSt) || Number(o.dispatchedQty || 0) > 0);
      let stBadge = '';
      if (oSt === 'CANCELLED') {
        stBadge = '<span style="background:#dc2626; color:#fff; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">CANCELLED</span>';
      } else if (isDone) {
        stBadge = '<span style="background:#16a34a; color:#fff; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">FULLY DISPATCHED</span>';
      } else if (isPartial) {
        stBadge = '<span style="background:#f59e0b; color:#fff; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">PARTIAL</span>';
      } else {
        stBadge = '<span style="background:#3b82f6; color:#fff; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">PENDING</span>';
      }

      const lrCount = Array.isArray(o.lrCopies) ? o.lrCopies.length : 0;
      const lrBadge = lrCount > 0
        ? `<span style="background:#dcfce7; color:#15803d; font-size:0.65rem; font-weight:700; padding:2px 7px; border-radius:4px;">LR (${lrCount})</span>`
        : '';

      const itemsSummary = (o.items || []).map(i => {
        const nm = String(i.productName || i.rawProductName || 'Item');
        const qty = Number(i.quantity || 0);
        return `${nm} (${qty} kg)`;
      }).join(', ');
      const lrNos = (o.dispatchLogs || []).map(dl => dl.lrNo).filter(Boolean).join(', ');
      const amtStr = Number(o.total || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

      return `
        <div class="sales-search-item" data-idx="${idx}" data-order-id="${o.id}"
             onclick="selectSalesSmartItem(${o.id})"
             style="padding:9px 13px; cursor:pointer;">
          <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
              <strong style="color:var(--primary, #D88A00); font-size:0.88rem;">Order #${escapeSalesHtml(o.id)}</strong>
              <span class="ss-company" style="font-weight:700; color:#111827; font-size:0.88rem;">• ${escapeSalesHtml(o.companyName || 'Customer')}</span>
            </div>
            <div style="display:flex; gap:5px; align-items:center;">
              <span style="font-weight:800; color:var(--primary, #D88A00); font-size:0.82rem;">₹${amtStr}</span>
              ${stBadge}
              ${lrBadge}
            </div>
          </div>
          <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.75rem; color:#64748b; flex-wrap:wrap; gap:6px; margin-top:3px;">
            <div>
              <span>🚚 ${escapeSalesHtml(o.transportName || 'N/A')}</span>
              ${lrNos ? `<span style="margin:0 4px;">|</span><span>LR: <strong>${escapeSalesHtml(lrNos)}</strong></span>` : ''}
              <span style="margin:0 4px;">|</span>
              <span>By: <strong>${escapeSalesHtml(o.createdBy || 'System')}</strong></span>
            </div>
            <span style="font-weight:600;">${o.dueDate ? 'Due: ' + escapeSalesHtml(o.dueDate) : (o.dispatchDate ? 'Disp: ' + escapeSalesHtml(o.dispatchDate) : '')}</span>
          </div>
          ${itemsSummary ? `
            <div class="ss-items" style="font-size:0.73rem; color:#475569; margin-top:4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; background:#f8fafc; padding:3px 7px; border-radius:4px;">
              📦 ${escapeSalesHtml(itemsSummary)}
            </div>
          ` : ''}
        </div>
      `;
    }).join('');

    container.innerHTML = html;
    container.style.display = 'block';
  }

  function onSalesSmartSearchInput(val) {
    const clearBtn = document.getElementById('sales-smart-search-clear');
    if (clearBtn) {
      clearBtn.style.display = val && String(val).trim() !== '' ? 'block' : 'none';
    }
    renderSalesSmartResults(val);
  }

  function onSalesSmartSearchFocus() {
    const inp = document.getElementById('sales-smart-search');
    renderSalesSmartResults(inp ? inp.value : '');
  }

  function onSalesSmartSearchKeydown(e) {
    const container = document.getElementById('sales-smart-search-results');
    const isVisible = container && container.style.display !== 'none';
    const items = isVisible ? container.querySelectorAll('.sales-search-item') : [];

    if (e.key === 'ArrowDown' && items.length) {
      e.preventDefault();
      salesSmartSelectedIndex = (salesSmartSelectedIndex + 1) % items.length;
      items.forEach((el, i) => {
        el.classList.toggle('active-item', i === salesSmartSelectedIndex);
        if (i === salesSmartSelectedIndex) el.scrollIntoView({ block: 'nearest' });
      });
    } else if (e.key === 'ArrowUp' && items.length) {
      e.preventDefault();
      salesSmartSelectedIndex = (salesSmartSelectedIndex - 1 + items.length) % items.length;
      items.forEach((el, i) => {
        el.classList.toggle('active-item', i === salesSmartSelectedIndex);
        if (i === salesSmartSelectedIndex) el.scrollIntoView({ block: 'nearest' });
      });
    } else if (e.key === 'Enter' && items.length && salesSmartSelectedIndex >= 0) {
      e.preventDefault();
      const target = items[salesSmartSelectedIndex];
      const orderId = target ? target.getAttribute('data-order-id') : null;
      if (orderId) selectSalesSmartItem(orderId);
    } else if (e.key === 'Escape' && container) {
      container.style.display = 'none';
    }
  }

  function selectSalesSmartItem(orderId) {
    if (!orderId) return;
    const inp = document.getElementById('sales-smart-search');
    const statusSel = document.getElementById('sales-history-status-select');
    const form = document.getElementById('sales-history-filter-form');
    if (inp) inp.value = 'Order #' + orderId;
    if (statusSel) statusSel.value = '';
    const results = document.getElementById('sales-smart-search-results');
    if (results) results.style.display = 'none';
    if (form) form.submit();
  }

  function clearSalesSmartSearch() {
    const inp = document.getElementById('sales-smart-search');
    const form = document.getElementById('sales-history-filter-form');
    const hadQuery = @json(trim((string)$q) !== '');
    if (inp) inp.value = '';
    const clearBtn = document.getElementById('sales-smart-search-clear');
    if (clearBtn) clearBtn.style.display = 'none';
    const results = document.getElementById('sales-smart-search-results');
    if (results) results.style.display = 'none';
    if (hadQuery && form) {
      form.submit();
    } else if (inp) {
      inp.focus();
    }
  }

  function initSalesHistoryCompanySelect2() {
    const el = document.getElementById('sales-history-company-select');
    if (!el) return;
    if (typeof window.jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') {
      setTimeout(initSalesHistoryCompanySelect2, 60);
      return;
    }
    const $sel = jQuery(el);
    if ($sel.hasClass('select2-hidden-accessible')) {
      try { $sel.select2('destroy'); } catch (e) {}
    }
    $sel.select2({
      width: '100%',
      placeholder: 'ALL COMPANIES',
      allowClear: true
    });
    $sel.off('change.salesHistComp').on('change.salesHistComp', function() {
      if (this.form) this.form.submit();
    });
    $sel.off('select2:open.salesHistCompFocus').on('select2:open.salesHistCompFocus', function() {
      setTimeout(() => {
        const f = document.querySelector('.select2-container--open .select2-search__field');
        if (f) f.focus();
      }, 20);
    });
  }

  document.addEventListener('click', (e) => {
    const wrap = document.getElementById('sales-smart-search-container');
    const results = document.getElementById('sales-smart-search-results');
    if (wrap && results && !wrap.contains(e.target)) {
      results.style.display = 'none';
    }
  });

  document.addEventListener('DOMContentLoaded', () => {
    window._historyLogs = @json($paginatedArray);
    window.serverPageData = @json($pageData);
    initSalesHistoryCompanySelect2();

    const hasSearchQuery = @json(trim((string)$q) !== '' || !empty($companyId));
    if (hasSearchQuery) {
      const accordions = document.querySelectorAll('.sales-history-card [id^="sales-acc-"]');
      if (accordions.length === 1) {
        const onlyAcc = accordions[0];
        onlyAcc.style.display = 'block';
        const card = onlyAcc.closest('.sales-history-card');
        const chevron = card ? card.querySelector('.acc-chevron') : null;
        if (chevron) chevron.style.transform = 'rotate(180deg)';
      }
    }
  });

  function toggleHistoryAccordion(id, headerEl) {
    const content = document.getElementById(id);
    if (!content) return;
    const chevron = headerEl.querySelector('.acc-chevron');
    const isHidden = content.style.display === 'none' || !content.style.display;
    
    if (isHidden) {
      content.style.display = 'block';
      if (chevron) chevron.style.transform = 'rotate(180deg)';
    } else {
      content.style.display = 'none';
      if (chevron) chevron.style.transform = 'rotate(0deg)';
    }
  }

  function confirmClearSalesHistory() {
    if (window.isReadOnly) {
      if (typeof Swal !== 'undefined') Swal.fire('View-Only Mode', 'You have View-Only permission. Clearing history is disabled.', 'warning');
      return;
    }
    if (!confirm('Are you sure you want to permanently delete ALL sales orders and dispatch history? This will wipe all orders and dispatches from both Sales History and Dispatch History. Users, companies, and products will remain 100% intact.')) {
      return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '{{ url(request()->segment(1) . "/sales/history/clear") }}';
    const csrf = document.createElement('input');
    csrf.type = 'hidden';
    csrf.name = '_token';
    csrf.value = '{{ csrf_token() }}';
    form.appendChild(csrf);
    document.body.appendChild(form);
    form.submit();
  }

  window.app = window.app || {};
  app.deleteSalesOrder = function(id) {
    if (window.isReadOnly) {
      if (typeof Swal !== 'undefined') Swal.fire('View-Only Mode', 'You have View-Only permission. Deleting orders is disabled.', 'warning');
      return;
    }
    const orderData = (window._historyLogs || []).find(o => String(o.id) === String(id));
    if (orderData) {
      const ds = String(orderData.dispatchStatus || '').toUpperCase().replace(/_/g, ' ');
      const isDone = ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'DISPATCHED'].includes(ds) ||
                     (Number(orderData.totalQty || 0) > 0 && Number(orderData.remainingQty || 0) <= 0);
      if (isDone) {
        if (typeof Swal !== 'undefined') {
          Swal.fire('Cannot Delete', 'This order has already been fully dispatched and cannot be deleted.', 'warning');
        } else {
          alert('Cannot delete order: This order has already been fully dispatched.');
        }
        return;
      }
    }
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
    const doDelete = () => {
      const seg1 = '{{ request()->segment(1) }}';
      const basePrefix = (seg1 === 'sales') ? '/sales' : '/' + seg1 + '/sales';
      const deleteUrl = basePrefix + '/order/' + id + '/delete';

      fetch(deleteUrl, {
        method: 'POST',
        headers: { 
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': token,
          'Accept': 'application/json'
        },
        body: JSON.stringify({ _token: token, _method: 'DELETE' })
      })
      .then(r => r.json())
      .then(d => {
        if (d.success) {
          if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'success', title: 'Deleted', text: d.message, timer: 1500, showConfirmButton: false });
          } else {
            alert(d.message);
          }
          setTimeout(() => location.reload(), 800);
        } else {
          if (typeof Swal !== 'undefined') {
            Swal.fire('Error', d.message || 'Could not delete order.', 'error');
          } else {
            alert(d.message || 'Could not delete order.');
          }
        }
      })
      .catch(err => {
        if (typeof Swal !== 'undefined') {
          Swal.fire('Error', 'Network error: ' + err.message, 'error');
        } else {
          alert('Network error: ' + err.message);
        }
      });
    };

    if (typeof Swal !== 'undefined') {
      Swal.fire({
        title: 'Delete Order Completely?',
        text: `Are you sure you want to permanently delete Order #${id}? This will completely delete the order from Sales, Dispatch, and all related records!`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, Delete Order',
        cancelButtonText: 'No, Keep Order',
        confirmButtonColor: '#dc2626'
      }).then(result => {
        if (result.isConfirmed) {
          doDelete();
        }
      });
    } else {
      if (confirm(`Are you sure you want to permanently delete Order #${id}? This will completely delete the order from Sales, Dispatch, and all related records!`)) {
        doDelete();
      }
    }
  };
</script>
@endsection