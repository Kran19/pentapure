@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')
@php
  $q = request('q', '');
  $dateRange = request('range', 'all');
  $startDate = request('start', '');
  $endDate = request('end', '');
  $companyId = request('company_id', '');
  $statusFilter = strtoupper(trim((string)request('status', 'ALL')));
  if (!$statusFilter || $statusFilter === '') $statusFilter = 'ALL';

  $filtered = collect($pageData['orders'] ?? [])->filter(fn($o) => strtoupper(trim((string)($o['status'] ?? ''))) !== 'CANCELLED');

  // 1. Company Filter
  if ($companyId) {
    $filtered = $filtered->filter(function($o) use ($companyId) {
      return (string)($o['companyId'] ?? '') === (string)$companyId;
    });
  }

  // 2. Search Query Filter
  if ($q) {
    $filtered = $filtered->filter(function($o) use ($q) {
      $query = strtolower($q);
      $hasProduct = collect($o['items'] ?? [])->contains(function($item) use ($query) {
        return str_contains(strtolower($item['productName'] ?? ''), $query) ||
               str_contains(strtolower($item['rawProductName'] ?? ''), $query);
      });
      return str_contains(strtolower($o['companyName'] ?? ''), $query) ||
             str_contains(strtolower($o['salesPerson'] ?? ''), $query) ||
             str_contains(strtolower($o['transportName'] ?? ''), $query) ||
             str_contains(strtolower((string)$o['id']), $query) ||
             str_contains(strtolower((string)($o['orderId'] ?? '')), $query) ||
             $hasProduct;
    });
  }

  // 3. Date Range Filter
  if ($dateRange && $dateRange !== 'all') {
    $now = \Carbon\Carbon::now();
    $start = null;
    $end = \Carbon\Carbon::now();

    if ($dateRange === 'today') {
      $start = \Carbon\Carbon::today();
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
  $baseOrders = $filtered;
  $statusCounts = [
    'ALL' => $baseOrders->count(),
    'PENDING' => $baseOrders->filter(function($o) {
      $st = strtoupper(trim(str_replace('_', ' ', (string)($o['dispatchStatus'] ?? $o['status'] ?? ''))));
      return in_array($st, ['PENDING', 'OPEN', 'UNASSIGNED']) && (float)($o['dispatchedQty'] ?? 0) == 0;
    })->count(),
    'PARTIAL' => $baseOrders->filter(function($o) {
      $st = strtoupper(trim(str_replace('_', ' ', (string)($o['dispatchStatus'] ?? $o['status'] ?? ''))));
      $isPart = in_array($st, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIAL PENDING']);
      $qtyPart = ((float)($o['dispatchedQty'] ?? 0) > 0 && (float)($o['remainingQty'] ?? 0) > 0);
      $notDone = !in_array($st, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED']) && !((float)($o['totalQty'] ?? 0) > 0 && (float)($o['remainingQty'] ?? 0) <= 0);
      return $notDone && ($isPart || $qtyPart);
    })->count(),
    'FULLY_DISPATCH' => $baseOrders->filter(function($o) {
      $st = strtoupper(trim(str_replace('_', ' ', (string)($o['dispatchStatus'] ?? $o['status'] ?? ''))));
      $isDone = in_array($st, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED']);
      $qtyDone = ((float)($o['totalQty'] ?? 0) > 0 && (float)($o['remainingQty'] ?? 0) <= 0);
      return $isDone || $qtyDone;
    })->count(),
  ];

  // 4. Status Filter
  if ($statusFilter && $statusFilter !== 'ALL') {
    $filtered = $baseOrders->filter(function($o) use ($statusFilter) {
      $st = strtoupper(trim(str_replace('_', ' ', (string)($o['dispatchStatus'] ?? $o['status'] ?? ''))));
      $target = strtoupper(trim(str_replace('_', ' ', $statusFilter)));
      
      if (in_array($target, ['FULLY DISPATCHED', 'FULLY DISPATCH', 'DONE'])) {
        return in_array($st, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED', 'FULLY_DISPATCHED']) ||
               ((float)($o['totalQty'] ?? 0) > 0 && (float)($o['remainingQty'] ?? 0) <= 0.001);
      }
      if ($target === 'PARTIAL') {
        $notDone = !in_array($st, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED', 'FULLY_DISPATCHED']) && !((float)($o['totalQty'] ?? 0) > 0 && (float)($o['remainingQty'] ?? 0) <= 0.001);
        return $notDone && (in_array($st, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIAL PENDING']) || ((float)($o['dispatchedQty'] ?? 0) > 0 && (float)($o['remainingQty'] ?? 0) > 0));
      }
      if ($target === 'PENDING') {
        return in_array($st, ['PENDING', 'OPEN', 'UNASSIGNED']) && (float)($o['dispatchedQty'] ?? 0) == 0;
      }
      return str_contains($st, $target);
    });
  }

  // 5. Step-by-Step Priority Sorting: Due Today (0) -> Overdue (1) -> Upcoming (2) -> Active No Due Date (3) -> Done (4) -> Cancelled (5)
  $today = now()->timezone('Asia/Kolkata')->startOfDay();
  $filtered = $filtered->sortBy(function($d) use ($today) {
    $st = strtoupper(trim(str_replace('_', ' ', (string)($d['dispatchStatus'] ?? $d['status'] ?? ''))));
    $isDone = in_array($st, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED', 'FULLY_DISPATCHED']) ||
              ((float)($d['totalQty'] ?? 0) > 0 && (float)($d['remainingQty'] ?? 0) <= 0.001);

    $rawDueDate = $d['rawDueDate'] ?? (!empty($d['dueDate']) && $d['dueDate'] !== 'Not Specified' ? \Carbon\Carbon::parse($d['dueDate'], 'Asia/Kolkata')->format('Y-m-d') : null);
    $diffDays = null;
    if ($rawDueDate) {
      $dueObj = \Carbon\Carbon::parse($rawDueDate, 'Asia/Kolkata')->startOfDay();
      $diffDays = (int) $today->diffInDays($dueObj, false);
    }

    if (!$isDone && $diffDays !== null && $diffDays === 0) {
      // Due today -> Top priority (Group 0)
      return sprintf('0_%010d', 9999999999 - (int)($d['id'] ?? 0));
    } elseif (!$isDone && $diffDays !== null && $diffDays < 0) {
      // Overdue -> Group 1 (most recent overdue first: 1 day overdue, 2 days overdue...)
      return sprintf('1_%06d_%010d', abs($diffDays), 9999999999 - (int)($d['id'] ?? 0));
    } elseif (!$isDone && $diffDays !== null && $diffDays > 0) {
      // Upcoming -> Group 2 (closest due date first: 1 day left, 2 days left...)
      return sprintf('2_%06d_%010d', $diffDays, 9999999999 - (int)($d['id'] ?? 0));
    } elseif (!$isDone) {
      // Active with no due date -> Group 3
      return sprintf('3_%010d', 9999999999 - (int)($d['id'] ?? 0));
    } elseif ($isDone) {
      // Completed -> Group 4 (Sorted by dispatch date, newest first: 3rd Nov on top, 2nd Nov below, etc.)
      $dispTime = 0;
      if (!empty($d['rawDispatchDate'])) {
        $dispTime = strtotime($d['rawDispatchDate']);
      } elseif (!empty($d['dispatchLogs']) && count($d['dispatchLogs']) > 0 && !empty($d['dispatchLogs'][0]['rawDate'])) {
        $dispTime = strtotime($d['dispatchLogs'][0]['rawDate']);
      } elseif (!empty($d['dispatchDate'])) {
        try {
          $dispTime = \Carbon\Carbon::parse($d['dispatchDate'], 'Asia/Kolkata')->timestamp;
        } catch (\Throwable $e) {
          $dispTime = strtotime($d['dispatchDate']);
        }
      } else {
        $dispTime = strtotime($d['date'] ?? 'now');
      }
      return sprintf('4_%012d_%010d', 999999999999 - $dispTime, 9999999999 - (int)($d['id'] ?? 0));
    } else {
      // Cancelled -> Group 5
      return sprintf('5_%012d_%010d', 999999999999 - strtotime($d['date']), 9999999999 - (int)($d['id'] ?? 0));
    }
  })->values();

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
@endphp

@php
  $userSlug = in_array(request()->segment(1), ['admin', 'sub_admin', 'multi_user', 'dispatch', 'sales', 'stock_manager']) || str_starts_with((string) request()->segment(1), 'sub_admin') || str_starts_with((string) request()->segment(1), 'multi_user')
    ? request()->segment(1)
    : (session('auth_user')['login_slug'] ?? strtolower(session('auth_user')['role'] ?? 'dispatch'));
  $pdfUrl = route('history.pdf', ['user_slug' => $userSlug, 'panel' => 'dispatch']) . '?range=' . $dateRange . '&start=' . $startDate . '&end=' . $endDate . '&company_id=' . $companyId . '&status=' . $statusFilter . '&q=' . $q;

  $authUserRole = strtoupper(session('auth_user')['role'] ?? auth()->user()->role ?? '');
  // Do NOT show rate to DISPATCH user (or when accessing the dispatch portal)
  $isDispatchRoute = str_contains(strtolower(request()->path()), 'dispatch');
  $isDispatchUser = in_array($authUserRole, ['DISPATCH', 'DISPATCH_USER', 'DISPATCHER', 'DISPATCH_MANAGER']);
  $showRate = in_array($authUserRole, ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']) && !$isDispatchRoute && !$isDispatchUser;
@endphp
<style>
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

@media (max-width: 768px) {
  .dispatch-item-badges {
    grid-template-columns: repeat(2, 1fr) !important;
    width: 100% !important;
  }
  .status-tabs-wrapper {
    width: 100%;
    justify-content: center;
  }
}

.highlight-due-date {
  color: #dc2626 !important;
  font-weight: 800 !important;
  background: #fef2f2;
  padding: 2px 8px;
  border-radius: 4px;
  border: 1px solid #fecaca;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  letter-spacing: 0.3px;
}
.highlight-due-date * {
  color: #dc2626 !important;
}
.dark-mode .highlight-due-date {
  color: #f87171 !important;
  background: rgba(220, 38, 38, 0.18);
  border-color: rgba(248, 113, 113, 0.45);
}
.dark-mode .highlight-due-date * {
  color: #f87171 !important;
}

.highlight-expected-delivery {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 800;
  font-size: 0.84rem;
  color: #0284c7 !important;
  background: rgba(2, 132, 199, 0.12);
  border: 1px solid rgba(2, 132, 199, 0.35);
  padding: 3px 10px;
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
  font-size: 0.84rem;
  color: #16a34a !important;
  background: rgba(22, 163, 74, 0.12);
  border: 1px solid rgba(22, 163, 74, 0.35);
  padding: 3px 10px;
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

.due-days-badge {
  display: inline-block;
  font-size: 0.72rem;
  padding: 2px 7px;
  border-radius: 4px;
  font-weight: 700;
  margin-left: 6px;
  letter-spacing: normal;
  text-transform: none;
}
.due-days-badge.overdue {
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #dc2626 !important;
}
.due-days-badge.today {
  background: #fffbeb;
  border: 1px solid #fde68a;
  color: #b45309 !important;
}
.due-days-badge.upcoming {
  background: #ecfdf5;
  border: 1px solid #a7f3d0;
  color: #047857 !important;
}
.due-days-badge.done {
  background: #f0fdf4;
  border: 1px solid #bbf7d0;
  color: #16a34a !important;
}
</style>
<div class="flex-between mb-1" style="flex-wrap:wrap; gap:10px; align-items:center;">
  <h2 style="margin:0;">📋 Order Report</h2>
  <button id="export-pdf-btn" class="btn btn-sm btn-secondary" style="width:auto; padding:0.5rem 1rem;"
    onclick="app.exportHistoryPdf(this, '{{ $pdfUrl }}')">📄 Export PDF</button>
</div>

<form method="GET" action="" style="margin-bottom:1rem; display:flex; flex-direction:column; gap:10px;">
  <input type="hidden" name="status" value="{{ $statusFilter }}">

  <!-- 2 Filter Boxes in 1 Line: Date Range & Company Name -->
  <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px; align-items:center;">
    
    <!-- 1st: Date Range Filter -->
    <div>
      <select name="range" onchange="this.form.submit()" style="width:100%; padding:0.65rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600;">
        <option value="all" {{ $dateRange==='all'?'selected':'' }}>UP TO DATE</option>
        <option value="custom" {{ $dateRange==='custom'?'selected':'' }}>CUSTOM RANGE</option>
      </select>
    </div>

    <!-- 2nd: Company Name Filter -->
    <div>
      <select name="company_id" onchange="this.form.submit()" style="width:100%; padding:0.65rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600;">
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
    <div style="display:flex; gap:10px; align-items:center;">
      <input type="date" name="start" value="{{ $startDate }}" onchange="this.form.submit()"
        style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
      <input type="date" name="end" value="{{ $endDate }}" onchange="this.form.submit()"
        style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
    </div>
  @endif

  <!-- Search Input Bar -->
  <div class="form-group" style="margin-bottom:0;">
    <input type="text" name="q" placeholder="SEARCH CUSTOMER, SALESPERSON, TRANSPORTER OR ORDER ID..." value="{{ $q }}" onchange="this.form.submit()" style="padding:0.65rem 0.9rem; font-size:0.9rem; width:100%; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
  </div>
</form>

<!-- Status Tabs Filter Bar (matching screenshot: ALL, PENDING, PARTIAL, FULLY DISPATCHED) -->
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:1.2rem;">
  <div class="status-tabs-wrapper">
    <!-- All -->
    <a href="{{ request()->fullUrlWithQuery(['status' => 'ALL', 'page' => 1]) }}"
       class="status-tab-btn {{ in_array($statusFilter, ['', 'ALL']) ? 'active-all' : '' }}" title="Show All Orders">
      ALL <span class="tab-badge">{{ $statusCounts['ALL'] ?? 0 }}</span>
    </a>
    <!-- Pending -->
    <a href="{{ request()->fullUrlWithQuery(['status' => 'PENDING', 'page' => 1]) }}"
       class="status-tab-btn {{ $statusFilter === 'PENDING' ? 'active-pending' : '' }}" title="Filter Pending Orders">
      PENDING <span class="tab-badge">{{ $statusCounts['PENDING'] ?? 0 }}</span>
    </a>
    <!-- Partial -->
    <a href="{{ request()->fullUrlWithQuery(['status' => 'PARTIAL', 'page' => 1]) }}"
       class="status-tab-btn {{ in_array($statusFilter, ['PARTIAL', 'PARTIAL_PENDING', 'PARTIAL_DISPATCH']) ? 'active-partial' : '' }}" title="Filter Partial Orders">
      PARTIAL <span class="tab-badge">{{ $statusCounts['PARTIAL'] ?? 0 }}</span>
    </a>
    <!-- Fully Dispatched -->
    <a href="{{ request()->fullUrlWithQuery(['status' => 'FULLY_DISPATCHED', 'page' => 1]) }}"
       class="status-tab-btn {{ in_array($statusFilter, ['FULLY_DISPATCH', 'FULLY_DISPATCHED', 'DONE']) ? 'active-done' : '' }}" title="Filter Fully Dispatched Orders">
      FULLY DISPATCHED <span class="tab-badge">{{ $statusCounts['FULLY_DISPATCH'] ?? 0 }}</span>
    </a>
  </div>

  <div style="font-size:0.85rem; color:var(--text-muted); font-weight:600;">
    Showing <strong>{{ $total > 0 ? $startRecord : 0 }}</strong> to <strong>{{ $endRecord }}</strong> of <strong>{{ $total }}</strong> {{ $total == 1 ? 'order' : 'orders' }}
  </div>
</div>

<div style="display:flex; flex-direction:column; gap:10px;">
  @forelse($paginated as $idx => $d)
    @php
      $rawSt = strtoupper(trim((string)($d['dispatchStatus'] ?? $d['status'] ?? 'PENDING')));
      $statusBadge = '';
      if (in_array($rawSt, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED'])) {
        $statusBadge = '<span class="badge badge-done" style="font-size:0.65rem; background:#16a34a; color:#ffffff !important; padding:2px 6px; border-radius:4px; font-weight:700;">FULLY DISPATCHED</span>';
      } elseif (in_array($rawSt, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIAL PENDING'])) {
        $statusBadge = '<span class="badge" style="font-size:0.65rem; background:#f59e0b; color:#ffffff !important; padding:2px 6px; border-radius:4px; font-weight:700;">PARTIAL</span>';
      } else {
        $statusBadge = '<span class="badge badge-pending" style="font-size:0.65rem; background:#ef4444; color:#ffffff !important; padding:2px 6px; border-radius:4px; font-weight:700;">PENDING</span>';
      }

      $dueDate = !empty($d['dueDate']) && $d['dueDate'] !== 'N/A' && $d['dueDate'] !== '—' && $d['dueDate'] !== 'Not Specified' ? $d['dueDate'] : null;
      $rawDueDate = $d['rawDueDate'] ?? ($dueDate ? \Carbon\Carbon::parse($dueDate, 'Asia/Kolkata')->format('Y-m-d') : null);
      $diffDays = null;
      $dueDaysBadge = '';
      $isDueToday = false;
      if ($rawDueDate) {
          $isDone = in_array($rawSt, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED', 'FULLY_DISPATCHED']);
          if (!$isDone) {
              $diffDays = (int) now()->timezone('Asia/Kolkata')->startOfDay()->diffInDays(\Carbon\Carbon::parse($rawDueDate, 'Asia/Kolkata')->startOfDay(), false);
              if ($diffDays < 0) {
                  $days = abs($diffDays);
                  $dueDaysBadge = '<span class="due-days-badge overdue">' . $days . ' ' . ($days === 1 ? 'day' : 'days') . ' overdue</span>';
              } elseif ($diffDays === 0) {
                  $isDueToday = true;
                  $dueDaysBadge = '<span class="due-days-badge today">Due today</span>';
              } else {
                  $dueDaysBadge = '<span class="due-days-badge upcoming">' . $diffDays . ' ' . ($diffDays === 1 ? 'day' : 'days') . ' left</span>';
              }
          } else {
              $dueDaysBadge = '<span class="due-days-badge done">Dispatched</span>';
          }
      }
    @endphp
    <div class="card dispatch-history-card" style="margin-bottom:0; padding:0; overflow:hidden; border-radius:12px; border:1px solid var(--border-soft, #e5e7eb); background:var(--bg-card, #ffffff); box-shadow:0 1px 3px rgba(0,0,0,0.04); transition:all 0.2s ease; {{ $isDueToday ? 'box-shadow: 0 4px 14px rgba(216, 138, 0, 0.15); border-color: rgba(216, 138, 0, 0.4);' : '' }}">
      <!-- Clickable Header Row -->
      <div onclick="toggleReportAccordion('rep-acc-{{ $d['id'] }}', this)" style="cursor:pointer; padding:1.1rem; display:flex; justify-content:space-between; align-items:center; user-select:none; {{ $isDueToday ? 'background: linear-gradient(to right, rgba(254, 243, 199, 0.25), transparent);' : '' }}">
        <div style="flex:1; padding-right:15px;">
          <div style="font-weight:600; font-size:1rem; color:var(--text-main); line-height:1.3; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <span>Order #{{ strtoupper((string)($d['orderId'] ?? $d['id'])) }} - {{ $d['companyName'] ?? 'N/A' }}</span>
            @if($isDueToday)
              <span class="badge" style="font-size:0.68rem; background:#fef3c7; color:#92400e; border:1px solid #fcd34d; padding:2px 8px; border-radius:4px; font-weight:800; display:inline-flex; align-items:center; gap:3px;">
                ⚡ DUE TODAY
              </span>
            @endif
          </div>
          <div style="margin-top:6px; font-size:0.8rem; color:var(--text-muted); display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
            {!! $statusBadge !!}
            <span>•</span>
            <span>Sales By: <strong style="color:var(--text-main, #111827);">{{ $d['salesPerson'] ?? 'N/A' }}</strong></span>
            <span>•</span>
            <span>Transporter: {{ $d['transportName'] ?? 'N/A' }}</span>
            <span>•</span>
            <span>Ordered: {{ \Carbon\Carbon::parse($d['date'])->timezone('Asia/Kolkata')->format('d-m-Y, h:i A') }}</span>
            <span>•</span>
            <span class="highlight-expected-delivery">EXPECTED DELIVERY DATE: {{ $dueDate ? strtoupper($dueDate) : 'NOT SPECIFIED' }}{!! $dueDaysBadge !!}</span>
            @if(!empty($d['dispatchDate']))
              <span>•</span>
              <span class="highlight-dispatch-date">
                DISPATCH DATE: <strong style="color:var(--text-main, #111827); font-weight:800; margin-left:3px;">{{ $d['dispatchDate'] }}</strong>
                @if(!empty($d['dispatchLogs']) && count($d['dispatchLogs']) > 1)
                  <span style="font-size:0.7rem; color:var(--text-muted); font-weight:600; margin-left:2px;">(Latest)</span>
                @endif
              </span>
            @endif
          </div>
        </div>
        <div style="display:flex; align-items:center; gap:10px; text-align:right; flex-wrap:nowrap;">
          <div style="display:flex; flex-direction:column; gap:5px; align-items:flex-end;">
            @if($showRate)
            <div style="font-weight:700; font-size:1.1rem; color:var(--primary, #D88A00);">₹{{ number_format($d['orderTotal'] ?? 0, 2) }}</div>
            @endif
            <a href="{{ url(request()->segment(1) . '/sales/order/pdf/' . ($d['orderId'] ?? $d['id'])) }}" target="_blank" onclick="event.stopPropagation()" class="btn btn-sm" style="width:auto; padding:0.3rem 0.75rem; font-size:0.75rem; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-weight:600; background:var(--primary, #D88A00); color:#000; white-space:nowrap;">
              📄 Order PDF
            </a>
          </div>
          <div class="acc-chevron" style="transition:transform 0.25s ease; color:var(--text-muted); display:flex; align-items:center;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
          </div>
        </div>
      </div>

      <!-- Expandable Details Dropdown / Collapsible -->
      <div id="rep-acc-{{ $d['id'] }}" class="rep-accordion-content" style="display:none; padding:1.2rem; border-top:1px solid #f3f4f6; background:#ffffff;">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px, 1fr)); gap:1rem; margin-bottom:1rem;">
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Order ID</div>
            <div style="font-weight:700;">#{{ strtoupper((string)($d['orderId'] ?? $d['id'])) }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Date & Time</div>
            <div style="font-size:0.85rem; font-weight:500;">{{ \Carbon\Carbon::parse($d['date'])->timezone('Asia/Kolkata')->format('d-m-Y, h:i:s A') }}</div>
          </div>
          <div style="background:rgba(2, 132, 199, 0.08); padding:8px 12px; border-radius:8px; border:1px solid rgba(2, 132, 199, 0.25);">
            <div style="color:#0284c7 !important; font-size:0.72rem; text-transform:uppercase; font-weight:800; letter-spacing:0.3px;">Expected Delivery Date</div>
            <div style="font-size:1.05rem; font-weight:800; color:#0284c7 !important; margin-top:2px;">{{ !empty($d['dueDate']) && $d['dueDate'] !== '—' && $d['dueDate'] !== 'N/A' ? strtoupper($d['dueDate']) : 'NOT SPECIFIED' }}</div>
            @if($dueDaysBadge)
              <div style="margin-top:4px;">{!! $dueDaysBadge !!}</div>
            @endif
          </div>
          <div style="background:rgba(22, 163, 74, 0.08); padding:8px 12px; border-radius:8px; border:1px solid rgba(22, 163, 74, 0.25);">
            <div style="color:#16a34a !important; font-size:0.72rem; text-transform:uppercase; font-weight:800; letter-spacing:0.3px;">Dispatch Date</div>
            <div style="font-size:1.05rem; font-weight:800; color:{{ !empty($d['dispatchDate']) ? '#16a34a !important' : 'var(--text-muted)' }}; margin-top:2px;">
              {{ $d['dispatchDateTime'] ?? ($d['dispatchDate'] ?? 'Not Dispatched') }}
            </div>
            @if(!empty($d['dispatchLogs']) && count($d['dispatchLogs']) > 1)
              <div style="font-size:0.72rem; color:var(--text-muted); font-weight:600; margin-top:4px;">
                Latest of {{ count($d['dispatchLogs']) }} rounds
              </div>
            @endif
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Company</div>
            <div style="font-weight:600; font-size:0.9rem;">{{ $d['companyName'] ?? 'N/A' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Sales By</div>
            <div style="font-weight:600; font-size:0.9rem; color:var(--text-main, #111827);">{{ $d['salesPerson'] ?? 'N/A' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Transport</div>
            <div style="font-weight:600; font-size:0.9rem;">{{ $d['transportName'] ?? 'N/A' }}</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Total Order Qty</div>
            <div style="font-weight:700; font-size:0.95rem;">{{ number_format($d['totalQty'] ?? 0, 3) }} kg</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Dispatched Qty</div>
            <div style="font-weight:700; font-size:0.95rem; color:#16a34a;">{{ number_format($d['dispatchedQty'] ?? 0, 3) }} kg</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Remaining Qty</div>
            <div style="font-weight:700; font-size:0.95rem; color:#ef4444;">{{ number_format($d['remainingQty'] ?? 0, 3) }} kg</div>
          </div>
          @if($showRate)
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Amount</div>
            <div style="font-weight:700; font-size:0.95rem; color:var(--primary, #D88A00);">₹{{ number_format($d['orderTotal'] ?? 0, 2) }}</div>
          </div>
          @endif
          @if(!empty($d['lrTypeLabel']))
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">LR Copy</div>
            <div><span class="badge" style="font-size:0.72rem; background:#fffbeb; color:#92400e !important; border:1px solid #f59e0b; padding:3px 8px; border-radius:5px; font-weight:800;">🚚 {{ $d['lrTypeLabel'] }}</span></div>
          </div>
          @endif
        </div>

        <!-- Sales Note / Special Instructions -->
        @include('partials.sales_note_box', ['note' => $d['notes'] ?? '', 'label' => 'Sales Note / Instructions', 'marginBottom' => '1rem'])

        @if(!empty($d['dispatchLogs']) && count($d['dispatchLogs']) > 1)
          <div style="margin-bottom:1rem; padding:0.75rem 1rem; background:rgba(37,99,235,0.05); border:1px solid rgba(37,99,235,0.2); border-radius:8px;">
            <div style="font-size:0.78rem; font-weight:700; color:#2563eb; text-transform:uppercase; margin-bottom:6px;">
              📦 Dispatch History ({{ count($d['dispatchLogs']) }} Rounds)
            </div>
            <div style="display:flex; flex-wrap:wrap; gap:8px;">
              @foreach($d['dispatchLogs'] as $dLog)
                <div style="font-size:0.8rem; background:var(--card-bg, rgba(255,255,255,0.05)); padding:4px 10px; border-radius:6px; border:1px solid var(--border-soft, rgba(0,0,0,0.1)); display:inline-flex; align-items:center; gap:6px;">
                  <span style="font-weight:700; color:#0284c7;">{{ $dLog['dispatchId'] }}</span>
                  <span style="color:var(--text-muted);">•</span>
                  <span style="font-weight:600; color:var(--text-main);">{{ $dLog['dateTime'] ?? $dLog['date'] }}</span>
                  @if(!empty($dLog['dispatchedBy']))
                    <span style="color:var(--text-muted); font-size:0.75rem;">by {{ $dLog['dispatchedBy'] }}</span>
                  @endif
                  @if(!empty($dLog['lrTypeLabel']))
                    <span style="background:#fffbeb; color:#92400e; border:1px solid #f59e0b; font-size:0.7rem; font-weight:800; padding:1px 6px; border-radius:4px;">🚚 {{ $dLog['lrTypeLabel'] }}</span>
                  @endif
                </div>
              @endforeach
            </div>
          </div>
        @endif

        @if(!empty($d['items']) && count($d['items']) > 0)
          <div style="margin-bottom:1rem; background:#ffffff; border:1px solid #e5e7eb; border-radius:8px; padding:12px; border-left:3px solid var(--primary, #D88A00); box-shadow:0 1px 3px rgba(0,0,0,0.04);">
            <div style="color:#6b7280; font-size:0.75rem; text-transform:uppercase; margin-bottom:8px; font-weight:bold;">Ordered Items List</div>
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
                $tot = (float)($item['quantity'] ?? 0);
                $disp = (float)($item['dispatchedQty'] ?? 0);
                $rem = (float)($item['remainingQty'] ?? 0);
                $rate = (float)($item['price'] ?? $item['rate'] ?? 0);
                $fmtQty = fn($val) => (floor($val) == $val ? number_format($val, 0) : number_format($val, 2)) . ' kg';
                $fmtRate = fn($val) => '₹' . (floor($val) == $val ? number_format($val, 0) : number_format($val, 2));
                if ($tot > 0 && $rem <= 0.001) {
                  $repItemStLabel = 'DISPATCHED';
                  $repItemStBg = '#16a34a';
                } elseif ($disp > 0.001) {
                  $repItemStLabel = 'PARTIAL DISPATCH';
                  $repItemStBg = '#f59e0b';
                } else {
                  $repItemStLabel = 'NOT DISPATCHED';
                  $repItemStBg = '#ef4444';
                }
              @endphp
              <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid #f3f4f6; font-size:0.88rem; flex-wrap:wrap; gap:12px;">
                <div style="flex:1; min-width:200px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                  <span style="font-weight:600; color:#111827;">{{ $pName }}</span>
                  @if($gName)
                    <strong style="font-weight:800; color:var(--primary, #D88A00);">{{ $gName }}</strong>
                  @endif
                  <span style="color:#6b7280; font-size:0.78rem; font-weight:700;">({{ $tName }})</span>
                  <span class="badge" style="background:{{ $repItemStBg }}; color:#ffffff !important; font-size:0.65rem; font-weight:800; padding:2px 7px; border-radius:4px; letter-spacing:0.3px;">{{ $repItemStLabel }}</span>
                </div>
                <div class="dispatch-item-badges" style="display:grid; grid-template-columns:{{ $showRate ? '130px 140px 140px 120px' : '130px 140px 140px' }}; gap:8px; align-items:center; flex-shrink:0;">
                  <span style="background:#f9fafb; padding:4px 8px; border-radius:6px; border:1px solid #e5e7eb; font-weight:600; color:#111827; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                    <span style="color:#6b7280; font-size:0.72rem; font-weight:700;">ORDER:</span>
                    <strong style="color:var(--primary, #D88A00);">{{ $fmtQty($tot) }}</strong>
                  </span>
                  <span style="background:rgba(22,163,74,0.12); padding:4px 8px; border-radius:6px; border:1px solid rgba(22,163,74,0.3); font-weight:700; color:#15803d; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                    <span style="font-size:0.72rem;">DISPATCHED:</span>
                    <strong>{{ $fmtQty($disp) }}</strong>
                  </span>
                  <span style="background:rgba(239,68,68,0.12); padding:4px 8px; border-radius:6px; border:1px solid rgba(239,68,68,0.3); font-weight:700; color:#b91c1c; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                    <span style="font-size:0.72rem;">PENDING:</span>
                    <strong>{{ $fmtQty($rem) }}</strong>
                  </span>
                  @if($showRate)
                  <span style="background:rgba(59,130,246,0.08); padding:4px 8px; border-radius:6px; border:1px solid rgba(59,130,246,0.25); font-weight:700; color:#1d4ed8; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                    <span style="color:#64748b; font-size:0.72rem; font-weight:700;">RATE:</span>
                    <strong style="color:#1e40af;">{{ $fmtRate($rate) }}</strong>
                  </span>
                  @endif
                </div>
              </div>
            @endforeach
          </div>
        @endif
      </div>
    </div>
  @empty
    <div class="card" style="padding:2rem; text-align:center; color:var(--text-muted);">
      No orders found matching the filter criteria.
    </div>
  @endforelse
</div>

@if($total > 0)
  <div class="pagination-wrapper" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-top:2rem; padding:1rem 1.2rem; background:#ffffff; border:1px solid #e5e7eb; border-radius:10px; box-shadow:0 1px 3px rgba(0,0,0,0.04);">
    <div style="display:flex; align-items:center; gap:10px; font-size:0.85rem; color:#4b5563;">
      <span>Showing <strong>{{ $startRecord }}</strong> to <strong>{{ $endRecord }}</strong> of <strong>{{ $total }}</strong> {{ $total == 1 ? 'order' : 'orders' }}</span>
      <span style="color:#d1d5db;">|</span>
      <label for="report_per_page_select" style="margin:0; font-weight:600; color:#6b7280;">Per page:</label>
      <select id="report_per_page_select" onchange="window.location.href=this.value" style="padding:4px 8px; border-radius:6px; border:1px solid #d1d5db; background:#f9fafb; font-size:0.82rem; font-weight:600; color:#374151; cursor:pointer;">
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
  function toggleReportAccordion(contentId, headerEl) {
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
</script>
@endsection
