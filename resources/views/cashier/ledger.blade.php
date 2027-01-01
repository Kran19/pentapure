@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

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
  $authUser = session('auth_user') ?? [];
  $currentUserId = (int)($authUser['id'] ?? 0);
  $visibleTeamMembers = array_values(array_filter($pageData['teamMembers'] ?? [], function($tm) use ($currentUserId) {
    return (int)($tm['id'] ?? 0) !== $currentUserId;
  }));
  $hasTeamMembers = count($visibleTeamMembers) > 0;

  $q = request('q', '');
  $specificDate = request('specific_date', '');
  $dateRange = request('range', 'all');
  $startDate = request('start', '');
  $endDate = request('end', '');
  $activeTab = request('tab', 'personal'); // personal, team, daily
  if (!$hasTeamMembers && $activeTab === 'team') {
    $activeTab = 'personal';
  }
  $teamMember = request('team_member', 'all'); // 'all' or specific user ID / name

  $sourceData = $activeTab === 'team' ? ($pageData['teamTransactions'] ?? []) : ($pageData['transactions'] ?? []);
  $filtered = collect($sourceData);

  if ($activeTab === 'team' && $teamMember && $teamMember !== 'all') {
    $filtered = $filtered->filter(function($t) use ($teamMember) {
      return (string)($t['user_id'] ?? '') === (string)$teamMember 
          || strtolower($t['cashier_name'] ?? '') === strtolower($teamMember);
    });
  }

  if ($specificDate) {
    $filtered = $filtered->filter(function($t) use ($specificDate) {
      $localDate = \Carbon\Carbon::parse($t['date'])->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d');
      return $localDate === $specificDate;
    });
  }

  if ($q) {
    $filtered = $filtered->filter(function($t) use ($q) {
      $query = strtolower($q);
      $dateStr = \Carbon\Carbon::parse($t['date'])->timezone('Asia/Kolkata')->format('d M Y');
      $details = ($t['note'] ?? '') . ' ' . ($t['description'] ?? '') . ' ' . ($t['reference'] ?? '') . ' ' . ($t['cashier_name'] ?? '') . ' ' . ($t['site'] ?? '') . ' ' . ($t['user_branch'] ?? '') . ' ' . ($t['type'] ?? '') . ' ' . $dateStr;
      return str_contains(strtolower($details), $query) || str_contains((string)$t['amount'], $query);
    });
  }

  if (!$specificDate && $dateRange && $dateRange !== 'all') {
    $now = \Carbon\Carbon::now('Asia/Kolkata');
    $start = null;
    $end = \Carbon\Carbon::now('Asia/Kolkata')->endOfDay();

    if ($dateRange === 'today') {
      $start = \Carbon\Carbon::today('Asia/Kolkata');
    } elseif ($dateRange === 'this_week') {
      $start = \Carbon\Carbon::now('Asia/Kolkata')->startOfWeek();
    } elseif ($dateRange === 'last_week') {
      $start = \Carbon\Carbon::now('Asia/Kolkata')->subWeek()->startOfWeek();
      $end = \Carbon\Carbon::now('Asia/Kolkata')->subWeek()->endOfWeek();
    } elseif ($dateRange === 'this_month') {
      $start = \Carbon\Carbon::now('Asia/Kolkata')->startOfMonth();
    } elseif ($dateRange === 'last_month') {
      $start = \Carbon\Carbon::now('Asia/Kolkata')->subMonth()->startOfMonth();
      $end = \Carbon\Carbon::now('Asia/Kolkata')->subMonth()->endOfMonth();
    } elseif ($dateRange === 'custom') {
      if ($startDate) $start = \Carbon\Carbon::parse($startDate, 'Asia/Kolkata')->startOfDay();
      if ($endDate) $end = \Carbon\Carbon::parse($endDate, 'Asia/Kolkata')->endOfDay();
    }

    if ($start || $end) {
      $filtered = $filtered->filter(function($item) use ($start, $end) {
        $date = \Carbon\Carbon::parse($item['date'])->timezone('Asia/Kolkata');
        if ($start && $date->lessThan($start)) return false;
        if ($end && $date->greaterThan($end)) return false;
        return true;
      });
    }
  }

  // Build running balance map (per selected team member when filtering team_member, else server authoritative)
  $balMap = [];
  if ($activeTab === 'team' && $teamMember && $teamMember !== 'all') {
    $chronoMember = collect($sourceData)->filter(function($t) use ($teamMember) {
      return (string)($t['user_id'] ?? '') === (string)$teamMember
          || strtolower($t['cashier_name'] ?? '') === strtolower($teamMember);
    })->sort(function($a, $b) {
      $tA = strtotime($a['date']);
      $tB = strtotime($b['date']);
      return ($tA === $tB) ? (($a['id'] ?? 0) <=> ($b['id'] ?? 0)) : ($tA <=> $tB);
    })->values();
    $mBal = 0.0;
    foreach ($chronoMember as $item) {
      $mBal += (($item['type'] ?? 'OUT') === 'IN') ? (float)($item['amount'] ?? 0) : -(float)($item['amount'] ?? 0);
      $balMap[$item['id']] = $mBal;
    }
  } else {
    foreach ($sourceData as $item) {
      if (isset($item['balance']) && $item['balance'] !== null) {
        $balMap[$item['id']] = (float)$item['balance'];
      }
    }
  }

  // Fallback if balance wasn't pre-populated: compute strictly in chronological order with ID tie-breaker
  if (empty($balMap)) {
    $chronoAll = collect($sourceData)->sort(function($a, $b) {
      $tA = strtotime($a['date']);
      $tB = strtotime($b['date']);
      if ($tA === $tB) {
        return ($a['id'] ?? 0) <=> ($b['id'] ?? 0);
      }
      return $tA <=> $tB;
    })->values();
    $runningBal = 0.0;
    foreach ($chronoAll as $item) {
      if (($item['type'] ?? 'OUT') === 'IN') {
        $runningBal += (float)($item['amount'] ?? 0);
      } else {
        $runningBal -= (float)($item['amount'] ?? 0);
      }
      $balMap[$item['id']] = $runningBal;
    }
  }

  // Sort filtered transactions newest first with ID tie-breaker
  $filtered = $filtered->sort(function($a, $b) {
    $tA = strtotime($a['date']);
    $tB = strtotime($b['date']);
    if ($tA === $tB) {
      return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
    }
    return $tB <=> $tA;
  })->values();

  $perPageParam = request('per_page', '20');
  $perPage = ($perPageParam === 'all') ? 999999 : (int)$perPageParam;
  if ($perPage <= 0) $perPage = 20;
  $page = (int)request('page', 1);
  if ($page <= 0) $page = 1;
  $total = $filtered->count();
  $totalPages = $perPage >= 999999 ? 1 : max(1, (int)ceil($total / $perPage));
  if ($page > $totalPages && $totalPages > 0) $page = $totalPages;
  $paginated = ($perPageParam === 'all') ? $filtered : $filtered->slice(($page - 1) * $perPage, $perPage);
  $paginatedArray = $paginated->values()->toArray();

  $summary = [
    'totalIn'  => $filtered->where('type', 'IN')->sum('amount'),
    'totalOut' => $filtered->where('type', 'OUT')->sum('amount'),
    'balance'  => $filtered->where('type', 'IN')->sum('amount') - $filtered->where('type', 'OUT')->sum('amount'),
  ];
@endphp

@php
  $currentBranch = $pageData['userBranch'] ?? ($authUser['branch'] ?? (session('auth_user.branch') ?? ''));
@endphp

<div class="flex-between mb-1" style="flex-wrap:wrap; gap:10px; align-items:center;">
  <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
    <h2 style="margin:0;">💰 Account Ledger</h2>
    @if(!empty($currentBranch))
      <span class="badge" id="ledger-branch-badge" style="background:var(--primary, #2563eb); color:white; font-size:0.85rem; font-weight:700; padding:4px 12px; border-radius:20px; display:inline-flex; align-items:center; gap:6px; letter-spacing:0.5px; box-shadow:0 2px 4px rgba(37,99,235,0.2);">
        🏢 BRANCH: {{ strtoupper($currentBranch) }}
      </span>
    @endif
    @if(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']) && empty($isReadOnly))
      <button type="button" class="btn btn-sm" onclick="confirmClearLedgerData()" style="width:auto; padding:0.5rem 1.1rem; background:#dc2626; color:#fff; border:none; border-radius:6px; font-weight:700; cursor:pointer;" title="Permanently clear all cashier ledger transactions, bills, and logs">
        🗑️ Clear All Ledger Data
      </button>
    @endif
    @if(empty($isReadOnly))
    <button type="button" class="btn btn-sm" onclick="recoverOldBillsPrompt()" style="width:auto; padding:0.5rem 1rem; background:#2563eb; color:#fff; border:none; border-radius:6px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:0.4rem;" title="Scan server disk and recover old bill images">
      🔄 Recover Bills
    </button>
    @endif
    <button id="header-export-pdf-btn" class="btn btn-sm" style="width:auto; padding:0.5rem 1.1rem; display:flex; align-items:center; gap:0.4rem; font-weight:600;" onclick="const q = (document.getElementById('ledger-search-input')?.value || '').trim(); if (q) { exportSearchPdfDirect(); } else { app.downloadCashierPdf(); }">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span class="export-pdf-label">Export PDF</span>
    </button>
  </div>
</div>

<!-- Summary Cards -->
<div id="ledger-summary-cards" style="display:{{ $activeTab === 'daily' ? 'none' : 'grid' }}; grid-template-columns:1fr 1fr 1fr; gap:10px; margin-bottom:1.2rem;">
  <div class="card" style="padding:12px; text-align:center; margin-bottom:0;">
    <div style="color:var(--text-muted); font-size:0.75rem; margin-bottom:4px; text-transform:uppercase;">Total IN</div>
    <div id="kpi-total-in" style="color:#16a34a; font-weight:700; font-size:1.1rem;">₹{{ number_format($summary['totalIn'], 2) }}</div>
  </div>
  <div class="card" style="padding:12px; text-align:center; margin-bottom:0;">
    <div style="color:var(--text-muted); font-size:0.75rem; margin-bottom:4px; text-transform:uppercase;">Total OUT</div>
    <div id="kpi-total-out" style="color:#dc2626; font-weight:700; font-size:1.1rem;">₹{{ number_format($summary['totalOut'], 2) }}</div>
  </div>
  <div class="card" style="padding:12px; text-align:center; margin-bottom:0;">
    <div style="color:var(--text-muted); font-size:0.75rem; margin-bottom:4px; text-transform:uppercase;">Balance</div>
    <div id="kpi-balance" style="color:{{ $summary['balance'] >= 0 ? '#16a34a' : '#dc2626' }}; font-weight:700; font-size:1.1rem;">
      ₹{{ number_format($summary['balance'], 2) }}
    </div>
  </div>
</div>

<!-- Filters Form -->
<form id="ledger-filter-form" method="GET" action="{{ url()->current() }}" onsubmit="event.preventDefault(); applyLedgerFilters(true);" style="margin-bottom:1.2rem;">
  <div class="form-group" style="display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin-bottom:1rem;">
    
    <!-- Ledger Type (Personal / Team) -->
    <select name="tab" id="ledger-tab-select" onchange="onLedgerTabChange(this.value)" style="width:auto; flex:1; min-width:160px; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600;">
      <option value="personal" {{ $activeTab==='personal'?'selected':'' }}>PERSONAL LEDGER{{ !empty($currentBranch) ? ' (' . strtoupper($currentBranch) . ')' : '' }}</option>
      @if($hasTeamMembers)
        <option value="team" {{ $activeTab==='team'?'selected':'' }}>TEAM LEDGER</option>
      @endif
    </select>

    <!-- Team Member Selector (Shown when tab === 'team') -->
    <select id="team-member-select" name="team_member" onchange="applyLedgerFilters(true)" style="display:{{ ($activeTab === 'team' && $hasTeamMembers) ? 'block' : 'none' }}; width:auto; flex:1; min-width:160px; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600;">
      <option value="all" {{ $teamMember === 'all' ? 'selected' : '' }}>ALL TEAM MEMBERS</option>
      @foreach($visibleTeamMembers as $tm)
        <option value="{{ $tm['id'] }}" data-branch="{{ $tm['branch'] ?? '' }}" {{ ((string)$teamMember === (string)$tm['id'] || strtolower($teamMember) === strtolower($tm['name'])) ? 'selected' : '' }}>
          {{ strtoupper($tm['name']) }}{{ !empty($tm['branch']) ? ' (' . strtoupper($tm['branch']) . ')' : '' }}
        </option>
      @endforeach
    </select>

    <!-- Specific Date -->
    <input type="date" name="specific_date" id="ledger-specific-date" value="{{ request('specific_date') }}" onchange="onLedgerSpecificDateChange()" style="width:auto; flex:1; min-width:140px; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);" title="Search by specific date">

    <!-- Date Range -->
    <select name="range" id="ledger-range-select" onchange="onLedgerRangeChange(this.value);" style="width:auto; flex:1; min-width:140px; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
      <option value="today" {{ $dateRange==='today'?'selected':'' }}>Today</option>
      <option value="this_week" {{ $dateRange==='this_week'?'selected':'' }}>This Week</option>
      <option value="last_week" {{ $dateRange==='last_week'?'selected':'' }}>Last Week</option>
      <option value="this_month" {{ $dateRange==='this_month'?'selected':'' }}>This Month</option>
      <option value="last_month" {{ $dateRange==='last_month'?'selected':'' }}>Last Month</option>
      <option value="custom" {{ $dateRange==='custom'?'selected':'' }}>Custom Range</option>
      <option value="all" {{ $dateRange==='all'?'selected':'' }}>All Time</option>
    </select>
    
    <div id="custom-dates-container" style="display:{{ $dateRange === 'custom' ? 'flex' : 'none' }}; gap:8px;">
      <input type="date" name="start" id="ledger-start-date" value="{{ $startDate ?? '' }}" onchange="applyLedgerFilters(true)" style="width:auto; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
      <input type="date" name="end" id="ledger-end-date" value="{{ $endDate ?? '' }}" onchange="applyLedgerFilters(true)" style="width:auto; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
    </div>
  </div>

  <!-- Filter buttons & Page Size -->
  <div id="table-filter-external-container" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem; flex-wrap:wrap; gap:10px;">
    <div style="display:flex; gap:10px; align-items:center;">
      <button type="button" onclick="applyLedgerFilters(true)" class="btn btn-sm" style="padding:0.4rem 1rem; font-weight:600;">Apply</button>
      <button type="button" onclick="resetLedgerFilters()" class="btn btn-secondary btn-sm" style="padding:0.4rem 1rem; font-weight:600;">Reset</button>
    </div>
    <div style="display:flex; align-items:center; gap:8px;">
      <label for="ledger-page-size" style="font-size:0.82rem; font-weight:600; color:var(--text-muted); text-transform:uppercase;">Show:</label>
      <select id="ledger-page-size" onchange="onLedgerPageSizeChange(this.value)" style="padding:5px 10px; font-weight:600; border-radius:6px; border:1px solid var(--border-soft, #DDCFAF); background:#ffffff; color:#2a2a2a; font-size:0.85rem; cursor:pointer;">
        <option value="10" {{ $perPageParam === '10' ? 'selected' : '' }}>Show 10</option>
        <option value="15" {{ $perPageParam === '15' ? 'selected' : '' }}>Show 15</option>
        <option value="20" {{ $perPageParam === '20' ? 'selected' : '' }}>Show 20</option>
        <option value="50" {{ $perPageParam === '50' ? 'selected' : '' }}>Show 50</option>
        <option value="100" {{ $perPageParam === '100' ? 'selected' : '' }}>Show 100</option>
        <option value="all" {{ $perPageParam === 'all' ? 'selected' : '' }}>Show All</option>
      </select>
    </div>
  </div>

  <div id="ledger-search-container" class="form-group" style="display:{{ $activeTab === 'daily' ? 'none' : 'flex' }}; gap:10px; margin-bottom:1rem; align-items:center; flex-wrap:wrap;">
    <div style="flex:1; min-width:240px; display:flex; align-items:center;">
      <input type="text" name="q" id="ledger-search-input" placeholder="Search details or amount..." value="{{ $q }}" oninput="applyLedgerFilters(true); syncSearchExportButton();" style="width:100%; padding:0.65rem 0.9rem; font-size:0.9rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
    </div>
    <button type="button" id="btn-export-search-pdf" class="btn btn-sm" onclick="exportSearchPdfDirect()" style="display:none; padding:0.65rem 1.1rem; font-weight:700; white-space:nowrap; background:#f59e0b; color:#000; border:none; border-radius:8px; align-items:center; gap:6px; cursor:pointer; box-shadow:0 1px 3px rgba(0,0,0,0.12);" title="Export searched transactions to PDF">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span id="btn-export-search-pdf-label">Export Search PDF</span>
    </button>
    <div id="team-visibility-btn-wrapper" style="display:{{ ($activeTab === 'team' && $hasTeamMembers) ? 'block' : 'none' }};">
      <button type="button" class="btn btn-sm" style="background:rgba(59,130,246,0.1); color:#60a5fa; border:1px solid rgba(59,130,246,0.3); padding:0.65rem 12px; border-radius:8px; display:flex; align-items:center; gap:6px; white-space:nowrap; height:100%;" onclick="showVisibilityInfo()">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
        <span>Visibility Info</span>
      </button>
    </div>
  </div>
</form>

<!-- Transaction Table -->
<div class="card" style="padding:0; overflow:hidden; border-radius:12px;">
  <!-- Top Horizontal Scrollbar for easy scrolling from top of table -->
  <div id="ledger-top-scroll" class="ledger-top-scroll" style="overflow-x:auto; overflow-y:hidden; height:10px; background:#f8fafc; border-bottom:1px solid var(--border-soft, #DDCFAF); display:none;">
    <div id="ledger-top-scroll-dummy" style="height:1px;"></div>
  </div>

  <div id="ledger-table-container" class="table-container ledger-table-container" style="overflow-x:auto; overflow-y:hidden; width:100%; -webkit-overflow-scrolling:touch;">
    <!-- Standard Transaction Table -->
    <table id="ledger-tx-table" class="ledger-table no-filter" data-filterable="false" style="display:{{ $activeTab === 'daily' ? 'none' : 'table' }}; font-size:0.85rem; width:100%; min-width:1050px; border-collapse:collapse;">
      <thead>
        <tr style="background:rgba(0,0,0,0.05); border-bottom:1px solid var(--border-soft, #DDCFAF);">
          <th style="padding:12px; text-align:left; width:125px; min-width:125px;">Date</th>
          <th style="padding:12px; text-align:center; width:80px; min-width:80px;">Type</th>
          <th style="padding:12px; text-align:left;">Details</th>
          <th style="padding:12px; text-align:right; width:130px; min-width:130px;">Amount</th>
          <th style="padding:12px; text-align:right; width:130px; min-width:130px;">Balance</th>
          <th style="padding:12px; text-align:center; width:100px; min-width:100px;">Bills</th>
          <th style="padding:12px; text-align:center; width:125px; min-width:125px;">Action</th>
        </tr>
      </thead>
      <tbody id="ledger-tx-tbody">
        @forelse($paginated as $t)
          <tr style="border-bottom:1px solid var(--border-soft, #DDCFAF);">
            <td style="padding:12px; font-size:0.75rem; white-space:nowrap;">
              {{ \Carbon\Carbon::parse($t['date'])->timezone('Asia/Kolkata')->format('d M Y') }}<br>
              <span style="color:var(--text-muted);">{{ \Carbon\Carbon::parse($t['date'])->timezone('Asia/Kolkata')->format('h:i A') }}</span>
            </td>
            <td style="padding:12px; text-align:center;">
              <span style="display:inline-block; min-width:55px; text-align:center; padding:4px 8px; border-radius:4px; font-weight:bold; background: #d3d3d3de; color:{{ $t['type'] === 'IN' ? '#2ecc71' : 'red' }};">
                {{ $t['type'] }}
              </span>
            </td>
            <td style="padding:12px;">
              <div style="font-weight:600; line-height:1.4; white-space:normal; word-break:break-word;">{!! \App\Http\Controllers\CashierController::formatCashBookTextHtml($t['note'] ?: 'Cash ' . $t['type'], 50) !!}</div>
              @if($t['description'])
                <div style="font-size:0.72rem; color:var(--text-muted); line-height:1.4; white-space:normal; word-break:break-word;">{!! \App\Http\Controllers\CashierController::formatCashBookTextHtml($t['description'], 50) !!}</div>
              @endif
              @if($t['reference'])
                <div style="font-size:0.72rem; color:var(--text-muted); line-height:1.4;">{!! \App\Http\Controllers\CashierController::formatCashBookTextHtml('Ref: ' . $t['reference'], 50) !!}</div>
              @endif
              @php
                $rowBranch = $t['site'] ?: ($t['user_branch'] ?? '');
              @endphp
              @if(!empty($rowBranch))
                <div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px; font-weight:600;">📍 {{ strtoupper($rowBranch) }}</div>
              @endif
              @if($activeTab === 'team' && isset($t['cashier_name']))
                <div style="font-size:0.75rem; color:var(--primary-dark, #b45309); font-weight:700; margin-top:4px;">👤 {{ $t['cashier_name'] }}</div>
              @endif
            </td>
            <td style="padding:12px; font-weight:bold; color:{{ $t['type'] === 'IN' ? '#16a34a' : '#dc2626' }}; text-align:right; white-space:nowrap;">
              {{ $t['type'] === 'IN' ? '+' : '-' }}₹{{ number_format($t['amount'], 2) }}
            </td>
            @php $cBal = $balMap[$t['id']] ?? ($t['balance'] ?? 0); @endphp
            <td style="padding:12px; font-weight:bold; color:{{ $cBal >= 0 ? '#16a34a' : '#dc2626' }}; text-align:right; white-space:nowrap;">
              ₹{{ number_format($cBal, 2) }}
            </td>
            <td style="padding:12px; text-align:center; min-width:80px;">
              @if(!empty($t['bills']))
                <div style="display:flex; flex-wrap:wrap; justify-content:center; align-items:center; gap:4px;">
                  @foreach($t['bills'] as $b)
                    @php
                      $bFileType = strtolower((string)($b['file_type'] ?? ''));
                      $bName = $b['original_name'] ?? 'Bill';
                      $isImg = in_array($bFileType, ['image', 'img', 'photo', 'picture']) || preg_match('/\.(png|jpe?g|webp|gif|svg)$/i', $bName);
                      $isPdf = ($bFileType === 'pdf') || str_ends_with(strtolower($bName), '.pdf');
                      $seg1 = request()->segment(1);
                      $viewUrl = ($seg1 === 'cashier' || empty($seg1))
                          ? url('/cashier/bill/' . $b['id'] . '/view')
                          : url($seg1 . '/cashier/bill/' . $b['id'] . '/view');
                      $fallbackUrl = !empty($b['url']) ? $b['url'] : '';
                    @endphp
                    @if($isImg)
                      <div style="position:relative; width:36px; height:36px; border-radius:6px; overflow:hidden; border:1px solid #cbd5e1; box-shadow:0 1px 2px rgba(0,0,0,0.1); cursor:pointer; background:#f8fafc;"
                           title="Click to view {{ $bName }}"
                           onclick="app.viewBill({{ $b['id'] }}, 'image')">
                        <img src="{{ $viewUrl }}"
                             alt="{{ $bName }}"
                             loading="lazy"
                             style="width:100%; height:100%; object-fit:cover; display:block;"
                             onerror="if(this.dataset.triedFallback !== '1' && '{{ $fallbackUrl }}'){ this.dataset.triedFallback='1'; this.src='{{ $fallbackUrl }}'; } else { this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex'; }" />
                        <div style="display:none; width:100%; height:100%; align-items:center; justify-content:center; font-size:1rem; background:#f1f5f9; color:#64748b;">
                          🖼️
                        </div>
                      </div>
                    @elseif($isPdf)
                      <button type="button" onclick="app.viewBill({{ $b['id'] }}, 'pdf')" title="View {{ $bName }}" style="background:#fee2e2; color:#b91c1c; border:1px solid #fca5a5; border-radius:4px; padding:3px 6px; font-size:0.75rem; font-weight:600; cursor:pointer; line-height:1.2;">
                        📄 PDF
                      </button>
                    @else
                      <button type="button" onclick="app.viewBill({{ $b['id'] }}, '{{ $bFileType }}')" title="View {{ $bName }}" style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; border-radius:4px; padding:3px 6px; font-size:0.75rem; font-weight:600; cursor:pointer; line-height:1.2;">
                        📎 Doc
                      </button>
                    @endif
                  @endforeach
                </div>
              @else
                <span style="color:var(--text-muted); font-size:0.75rem;">No Bills</span>
              @endif
            </td>
            <td style="padding:12px; text-align:center;">
              @if(empty($isReadOnly))
              <div style="display:flex; justify-content:center; gap:6px;">
                <button class="btn btn-sm" onclick="app.uploadBillPrompt({{ $t['id'] }})" title="Attach Bill" style="padding:4px 8px; font-size:0.75rem;">📎</button>
                <button class="btn btn-sm btn-secondary" onclick="app.editTransaction({{ $t['id'] }})" title="Edit" style="padding:4px 8px; font-size:0.75rem;">✏️</button>
                <button class="btn btn-sm btn-danger" onclick="app.deleteTransaction({{ $t['id'] }})" title="Delete" style="padding:4px 8px; font-size:0.75rem;">🗑️</button>
              </div>
              @else
                <span style="font-size:0.75rem; color:var(--text-muted); font-weight:600;">View Only</span>
              @endif
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="7" style="padding:2.5rem; text-align:center; color:var(--text-muted);">
              No transactions found matching criteria.
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>

    <!-- Daily Summary Table -->
    <table id="ledger-daily-table" class="ledger-table no-filter" data-filterable="false" style="display:{{ $activeTab === 'daily' ? 'table' : 'none' }}; font-size:0.85rem; width:100%; min-width:650px; border-collapse:collapse;">
      <thead>
        <tr style="background:rgba(0,0,0,0.05); border-bottom:1px solid var(--border-soft, #DDCFAF);">
          <th style="padding:12px; text-align:left; min-width:150px;">Date</th>
          <th style="padding:12px; text-align:right; min-width:150px;">Total IN</th>
          <th style="padding:12px; text-align:right; min-width:150px;">Total OUT</th>
          <th style="padding:12px; text-align:right; min-width:150px;">Net Balance</th>
        </tr>
      </thead>
      <tbody>
        @forelse($pageData['dailyData'] ?? [] as $d)
          <tr style="border-bottom:1px solid var(--border-soft, #DDCFAF);">
            <td style="padding:12px; font-weight:600;">{{ \Carbon\Carbon::parse($d['date'])->format('d M Y') }}</td>
            <td style="padding:12px; text-align:right; color:#16a34a; font-weight:600;">+₹{{ number_format($d['in'], 2) }}</td>
            <td style="padding:12px; text-align:right; color:#dc2626; font-weight:600;">-₹{{ number_format($d['out'], 2) }}</td>
            <td style="padding:12px; text-align:right; font-weight:bold; color:{{ $d['balance'] >= 0 ? '#16a34a' : '#dc2626' }}">
              {{ $d['balance'] >= 0 ? '+' : '' }}₹{{ number_format($d['balance'], 2) }}
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="4" style="padding:2rem; text-align:center; color:var(--text-muted);">No daily data available.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  <!-- Pagination Footer -->
  <div id="ledger-pagination-footer" class="table-pagination-footer flex-between" style="display:{{ $activeTab === 'daily' ? 'none' : 'flex' }}; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; padding:0.85rem 1.2rem; background:rgba(0,0,0,0.02); border-top:1px solid var(--border-soft, #DDCFAF); font-size:0.85rem; color:var(--text-muted);">
    <div id="ledger-pagination-info" style="font-weight:500;">
      Showing {{ $total > 0 ? (($page - 1) * $perPage + 1) : 0 }} to {{ min($page * $perPage, $total) }} of {{ $total }} entries
    </div>
    <div id="ledger-pagination-controls" style="display:flex; align-items:center; gap:4px; flex-wrap:wrap;">
      <button type="button" class="btn btn-sm btn-secondary pag-prev" onclick="changeLedgerPage({{ $page - 1 }})" {{ $page <= 1 ? 'disabled' : '' }} style="padding:4px 10px; font-size:0.8rem; font-weight:600;{{ $page <= 1 ? ' opacity:0.5; cursor:not-allowed;' : '' }}">Prev</button>
      @for($p = 1; $p <= $totalPages; $p++)
        @if($totalPages > 7 && abs($p - $page) > 2 && $p !== 1 && $p !== $totalPages)
          @if($p === 2 && $page > 4) <span style="padding:0 4px; color:var(--text-muted);">...</span> @endif
          @if($p === $totalPages - 1 && $page < $totalPages - 3) <span style="padding:0 4px; color:var(--text-muted);">...</span> @endif
          @continue
        @endif
        @php $isActive = ($p === $page); @endphp
        <button type="button" class="btn btn-sm pag-page" onclick="changeLedgerPage({{ $p }})" style="padding:4px 10px; font-size:0.8rem; border-radius:6px; min-width:32px; {{ $isActive ? 'background:var(--primary, #d97706); color:#ffffff; font-weight:bold; border:1px solid var(--primary, #d97706);' : 'background:rgba(0,0,0,0.05); color:var(--text-main, #333); border:1px solid var(--border-soft, #DDCFAF);' }}">
          {{ $p }}
        </button>
      @endfor
      <button type="button" class="btn btn-sm btn-secondary pag-next" onclick="changeLedgerPage({{ $page + 1 }})" {{ $page >= $totalPages ? 'disabled' : '' }} style="padding:4px 10px; font-size:0.8rem; font-weight:600;{{ $page >= $totalPages ? ' opacity:0.5; cursor:not-allowed;' : '' }}">Next</button>
    </div>
  </div>
</div>

<script>
  window.serverPageData = @json($pageData);
  window.lastLedgerFiltered = [];
  let ledgerCurrentPage = {{ (int)$page }};

  function getIstYmd(dInput) {
    if (!dInput) return '';
    const d = (dInput instanceof Date) ? dInput : new Date(dInput);
    if (isNaN(d.getTime())) return '';
    try {
      return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Kolkata',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit'
      }).format(d);
    } catch (e) {
      const yyyy = d.getFullYear();
      const mm = String(d.getMonth() + 1).padStart(2, '0');
      const dd = String(d.getDate()).padStart(2, '0');
      return `${yyyy}-${mm}-${dd}`;
    }
  }

  function addDaysToYmd(ymd, deltaDays) {
    if (!ymd) return '';
    const parts = ymd.split('-').map(Number);
    if (parts.length !== 3 || parts.some(isNaN)) return '';
    const dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + deltaDays));
    return dt.toISOString().slice(0, 10);
  }

  function formatIstTime(dStr) {
    if (!dStr) return '';
    const dt = new Date(dStr);
    if (isNaN(dt.getTime())) return '';
    try {
      return new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Kolkata',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true
      }).format(dt);
    } catch (e) {
      let hours = dt.getHours();
      const minutes = String(dt.getMinutes()).padStart(2, '0');
      const ampm = hours >= 12 ? 'PM' : 'AM';
      hours = hours % 12;
      hours = hours ? hours : 12;
      return String(hours).padStart(2, '0') + ':' + minutes + ' ' + ampm;
    }
  }

  function onLedgerSpecificDateChange() {
    const specificEl = document.getElementById('ledger-specific-date');
    const rangeEl = document.getElementById('ledger-range-select');
    if (specificEl && specificEl.value && rangeEl && rangeEl.value !== 'all') {
      rangeEl.value = 'all';
      toggleCustomDates('all');
    }
    applyLedgerFilters(true);
  }

  function getLedgerRangeBoundsYmd(rangeVal, startDate, endDate) {
    const todayYmd = getIstYmd(new Date());
    let startYmd = '';
    let endYmd = todayYmd;

    if (rangeVal === 'today') {
      startYmd = todayYmd;
      endYmd = todayYmd;
    } else if (rangeVal === 'this_week') {
      const p = todayYmd.split('-').map(Number);
      const dow = new Date(Date.UTC(p[0], p[1] - 1, p[2])).getUTCDay();
      const mondayOffset = dow === 0 ? -6 : (1 - dow);
      startYmd = addDaysToYmd(todayYmd, mondayOffset);
    } else if (rangeVal === 'last_week') {
      const p = todayYmd.split('-').map(Number);
      const dow = new Date(Date.UTC(p[0], p[1] - 1, p[2])).getUTCDay();
      const mondayOffset = dow === 0 ? -6 : (1 - dow);
      const thisMonday = addDaysToYmd(todayYmd, mondayOffset);
      startYmd = addDaysToYmd(thisMonday, -7);
      endYmd = addDaysToYmd(thisMonday, -1);
    } else if (rangeVal === 'this_month') {
      startYmd = todayYmd.slice(0, 7) + '-01';
    } else if (rangeVal === 'last_month') {
      const p = todayYmd.split('-').map(Number);
      const firstLastMonth = new Date(Date.UTC(p[0], p[1] - 2, 1));
      const lastDayLastMonth = new Date(Date.UTC(p[0], p[1] - 1, 0));
      startYmd = firstLastMonth.toISOString().slice(0, 10);
      endYmd = lastDayLastMonth.toISOString().slice(0, 10);
    } else if (rangeVal === 'custom') {
      startYmd = startDate || '';
      endYmd = endDate || '';
    }
    return { startYmd, endYmd };
  }

  function onLedgerRangeChange(val) {
    const specificEl = document.getElementById('ledger-specific-date');
    if (val && val !== 'all' && specificEl && specificEl.value) {
      specificEl.value = '';
    }
    toggleCustomDates(val);
    applyLedgerFilters(true);
  }

  function escapeLedgerHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatCashBookText50(text, maxChars = 50) {
    const raw = String(text ?? '').replace(/\r\n?/g, '\n').trim();
    if (!raw) return '';
    const lines = [];
    raw.split('\n').forEach(paragraph => {
      const para = paragraph.trim();
      if (!para) return;
      if (Array.from(para).length <= maxChars) {
        lines.push(para);
        return;
      }
      const words = para.split(/\s+/).filter(Boolean);
      let current = '';
      words.forEach(word => {
        let wChars = Array.from(word);
        while (wChars.length > maxChars) {
          if (current) {
            lines.push(current);
            current = '';
          }
          lines.push(wChars.slice(0, maxChars).join(''));
          wChars = wChars.slice(maxChars);
        }
        const rem = wChars.join('');
        if (!rem) return;
        if (!current) {
          current = rem;
        } else if (Array.from(current + ' ' + rem).length <= maxChars) {
          current += ' ' + rem;
        } else {
          lines.push(current);
          current = rem;
        }
      });
      if (current) lines.push(current);
    });
    return lines.map(escapeLedgerHtml).join('<br>');
  }

  function toggleCustomDates(val) {
    const container = document.getElementById('custom-dates-container');
    if (container) {
      container.style.display = (val === 'custom') ? 'flex' : 'none';
    }
    if (val === 'custom') {
      const startEl = document.getElementById('ledger-start-date');
      if (startEl && !startEl.value) {
        let eDate = window.serverPageData?.earliestDate;
        if (!eDate) {
          const tabVal = document.getElementById('ledger-tab-select')?.value || 'personal';
          const txs = (tabVal === 'team')
            ? (window.serverPageData?.teamTransactions || [])
            : (window.serverPageData?.transactions || []);
          if (txs && txs.length > 0) {
            const validDates = txs.map(t => {
              const dStr = t.date || t.created_at;
              return dStr ? dStr.split('T')[0] : null;
            }).filter(Boolean);
            if (validDates.length > 0) {
              validDates.sort();
              eDate = validDates[0];
            }
          }
        }
        if (eDate) {
          startEl.value = eDate;
        }
      }
    }
  }

  function onLedgerTabChange(tabVal) {
    ledgerCurrentPage = 1;
    const memberSelect = document.getElementById('team-member-select');
    const visBtn = document.getElementById('team-visibility-btn-wrapper');
    const summaryCards = document.getElementById('ledger-summary-cards');
    const searchContainer = document.getElementById('ledger-search-container');
    const txTable = document.getElementById('ledger-tx-table');
    const dailyTable = document.getElementById('ledger-daily-table');
    const paginationFooter = document.getElementById('ledger-pagination-footer');

    const currentUserId = {{ (int)($authUser['id'] ?? session('auth_user')['id'] ?? 0) }};
    const teamMembers = (window.serverPageData?.teamMembers || []).filter(m => Number(m.id) !== currentUserId);
    const hasTeam = teamMembers.length > 0;

    if (tabVal === 'team' && hasTeam) {
      if (memberSelect) memberSelect.style.display = 'block';
      if (visBtn) visBtn.style.display = 'block';
      if (summaryCards) summaryCards.style.display = 'grid';
      if (searchContainer) searchContainer.style.display = 'flex';
      if (txTable) txTable.style.display = 'table';
      if (dailyTable) dailyTable.style.display = 'none';
      if (paginationFooter) paginationFooter.style.display = 'flex';
    } else if (tabVal === 'personal' || (tabVal === 'team' && !hasTeam)) {
      if (memberSelect) memberSelect.style.display = 'none';
      if (visBtn) visBtn.style.display = 'none';
      if (summaryCards) summaryCards.style.display = 'grid';
      if (searchContainer) searchContainer.style.display = 'flex';
      if (txTable) txTable.style.display = 'table';
      if (dailyTable) dailyTable.style.display = 'none';
      if (paginationFooter) paginationFooter.style.display = 'flex';
    } else if (tabVal === 'daily') {
      if (memberSelect) memberSelect.style.display = 'none';
      if (visBtn) visBtn.style.display = 'none';
      if (summaryCards) summaryCards.style.display = 'none';
      if (searchContainer) searchContainer.style.display = 'none';
      if (txTable) txTable.style.display = 'none';
      if (dailyTable) dailyTable.style.display = 'table';
      if (paginationFooter) paginationFooter.style.display = 'none';
    }

    applyLedgerFilters(false);
    setTimeout(syncLedgerScrollbars, 50);
  }

  function applyLedgerFilters(resetPage = false) {
    if (resetPage) {
      ledgerCurrentPage = 1;
    }

    const tabVal = document.getElementById('ledger-tab-select').value;
    const paginationFooter = document.getElementById('ledger-pagination-footer');
    if (paginationFooter) {
      paginationFooter.style.display = (tabVal === 'daily') ? 'none' : 'flex';
    }
    if (tabVal === 'daily') return;

    const memberSelect = document.getElementById('team-member-select');
    const selectedMember = memberSelect ? memberSelect.value : 'all';
    const specificDate = document.getElementById('ledger-specific-date').value;
    const rangeVal = document.getElementById('ledger-range-select').value;
    const startDate = document.getElementById('ledger-start-date').value;
    const endDate = document.getElementById('ledger-end-date').value;
    const q = (document.getElementById('ledger-search-input').value || '').trim().toLowerCase();

    // Dynamic branch badge update
    const branchBadge = document.getElementById('ledger-branch-badge');
    if (branchBadge) {
      const userBranch = window.serverPageData?.userBranch || '';
      if (tabVal === 'personal') {
        if (userBranch) {
          branchBadge.style.display = 'inline-flex';
          branchBadge.innerHTML = `🏢 BRANCH: ${userBranch.toUpperCase()}`;
        } else {
          branchBadge.style.display = 'none';
        }
      } else if (tabVal === 'team') {
        if (selectedMember && selectedMember !== 'all') {
          const teamMembers = window.serverPageData?.teamMembers || [];
          const tm = teamMembers.find(m => String(m.id) === String(selectedMember) || m.name.toLowerCase() === selectedMember.toLowerCase());
          if (tm && tm.branch) {
            branchBadge.style.display = 'inline-flex';
            branchBadge.innerHTML = `🏢 BRANCH: ${tm.branch.toUpperCase()}`;
          } else if (userBranch) {
            branchBadge.style.display = 'inline-flex';
            branchBadge.innerHTML = `🏢 BRANCH: ${userBranch.toUpperCase()}`;
          }
        } else {
          if (userBranch) {
            branchBadge.style.display = 'inline-flex';
            branchBadge.innerHTML = `🏢 BRANCH: ${userBranch.toUpperCase()} (TEAM)`;
          }
        }
      }
    }

    // Pick source dataset
    const source = (tabVal === 'team') 
      ? (window.serverPageData?.teamTransactions || []) 
      : (window.serverPageData?.transactions || []);

    let filtered = [...source];

    // 1. Team member filter
    if (tabVal === 'team' && selectedMember && selectedMember !== 'all') {
      filtered = filtered.filter(t => {
        return String(t.user_id) === String(selectedMember) 
            || (t.cashier_name && t.cashier_name.toLowerCase() === selectedMember.toLowerCase());
      });
    }

    // 3. Specific Date filter (IST YYYY-MM-DD exact match)
    if (specificDate) {
      filtered = filtered.filter(t => getIstYmd(t.date) === specificDate);
    }

    // 4. Date Range filter (IST YYYY-MM-DD bounds when specificDate is not overriding)
    if (!specificDate && rangeVal && rangeVal !== 'all') {
      const { startYmd, endYmd } = getLedgerRangeBoundsYmd(rangeVal, startDate, endDate);
      if (startYmd || endYmd) {
        filtered = filtered.filter(t => {
          const ymd = getIstYmd(t.date);
          if (!ymd) return false;
          if (startYmd && ymd < startYmd) return false;
          if (endYmd && ymd > endYmd) return false;
          return true;
        });
      }
    }

    // 5. Search filter
    if (q) {
      filtered = filtered.filter(t => {
        const dateStr = formatDate(t.date);
        const combined = `${t.note || ''} ${t.description || ''} ${t.reference || ''} ${t.cashier_name || ''} ${t.site || ''} ${t.user_branch || ''} ${t.type || ''} ${dateStr} ${t.amount || ''}`.toLowerCase();
        return combined.includes(q);
      });
    }

    window.lastLedgerFiltered = filtered;

    // Compute running balance per item
    const balanceMap = {};

    if (tabVal === 'team' && selectedMember && selectedMember !== 'all') {
      // Recompute specifically for selected team member in chronological order with ID tie-breaker
      const memberTxs = source.filter(t => String(t.user_id) === String(selectedMember) || (t.cashier_name && t.cashier_name.toLowerCase() === selectedMember.toLowerCase()));
      const chronoMember = [...memberTxs].sort((a, b) => {
        const diff = new Date(a.date) - new Date(b.date);
        if (diff !== 0) return diff;
        return Number(a.id) - Number(b.id);
      });
      let mRunning = 0;
      chronoMember.forEach(item => {
        const amt = Number(item.amount) || 0;
        if (item.type === 'IN') mRunning += amt;
        else mRunning -= amt;
        balanceMap[item.id] = mRunning;
      });
    } else {
      // Use authoritative pre-computed balance from server
      source.forEach(item => {
        if (item.balance !== undefined && item.balance !== null) {
          balanceMap[item.id] = Number(item.balance);
        }
      });

      // Fallback if needed
      if (Object.keys(balanceMap).length === 0) {
        const chronoAll = [...source].sort((a, b) => {
          const diff = new Date(a.date) - new Date(b.date);
          if (diff !== 0) return diff;
          return Number(a.id) - Number(b.id);
        });
        let r = 0;
        chronoAll.forEach(item => {
          const amt = Number(item.amount) || 0;
          if (item.type === 'IN') r += amt;
          else r -= amt;
          balanceMap[item.id] = r;
        });
      }
    }

    // Sort by date desc with ID tie-breaker
    filtered.sort((a, b) => {
      const diff = new Date(b.date) - new Date(a.date);
      if (diff !== 0) return diff;
      return Number(b.id) - Number(a.id);
    });

    // Update KPI summary cards
    let totalIn = 0;
    let totalOut = 0;
    filtered.forEach(t => {
      const amt = Number(t.amount) || 0;
      if (t.type === 'IN') totalIn += amt;
      else if (t.type === 'OUT') totalOut += amt;
    });
    const balance = totalIn - totalOut;

    const inEl = document.getElementById('kpi-total-in');
    const outEl = document.getElementById('kpi-total-out');
    const balEl = document.getElementById('kpi-balance');

    if (inEl) inEl.innerText = '₹' + totalIn.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    if (outEl) outEl.innerText = '₹' + totalOut.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    if (balEl) {
      balEl.innerText = '₹' + balance.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      balEl.style.color = (balance >= 0) ? '#16a34a' : '#dc2626';
    }

    // Render Table Rows with proper pagination
    const tbody = document.getElementById('ledger-tx-tbody');
    if (!tbody) return;

    const total = filtered.length;
    const pageSizeSelect = document.getElementById('ledger-page-size');
    const pageSizeVal = pageSizeSelect ? pageSizeSelect.value : '20';
    const pageSize = (pageSizeVal === 'all') ? total : (parseInt(pageSizeVal, 10) || 20);
    const totalPages = (pageSize <= 0 || pageSize >= total) ? 1 : Math.ceil(total / pageSize);

    if (ledgerCurrentPage > totalPages && totalPages > 0) ledgerCurrentPage = totalPages;
    if (ledgerCurrentPage < 1) ledgerCurrentPage = 1;

    const startIdx = (pageSizeVal === 'all' || total === 0) ? 0 : (ledgerCurrentPage - 1) * pageSize;
    const endIdx = (pageSizeVal === 'all') ? total : Math.min(startIdx + pageSize, total);
    const pageItems = filtered.slice(startIdx, endIdx);

    if (total === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="7" style="padding:2.5rem; text-align:center; color:var(--text-muted);">
            No transactions found matching criteria.
          </td>
        </tr>
      `;
      renderLedgerPagination(0, 0, 0, 1);
      syncLedgerScrollbars();
      syncLedgerUrlParams(tabVal, selectedMember, specificDate, rangeVal, startDate, endDate, q, pageSizeVal);
      syncSearchExportButton();
      return;
    }

    tbody.innerHTML = pageItems.map(t => {
      const dateFormatted = formatDate(t.date);
      const timeFormatted = formatIstTime(t.date);

      const amtFormatted = (t.type === 'IN' ? '+' : '-') + '₹' + Number(t.amount).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const amtColor = (t.type === 'IN') ? '#16a34a' : '#dc2626';

      const typeBadge = `<span style="display:inline-block; min-width:55px; text-align:center; padding:4px 8px; border-radius:4px; font-weight:bold; background: #d3d3d3de; color:${t.type === 'IN' ? '#2ecc71' : 'red'};">${t.type}</span>`;

      const rowBal = balanceMap[t.id] !== undefined ? balanceMap[t.id] : (Number(t.balance) || 0);
      const rowBalFormatted = '₹' + Number(rowBal).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const rowBalColor = rowBal >= 0 ? '#16a34a' : '#dc2626';

      let billsHtml = '<span style="color:var(--text-muted); font-size:0.75rem;">No Bills</span>';
      if (t.bills && t.bills.length > 0) {
        const seg = '{{ request()->segment(1) }}';
        billsHtml = `
          <div style="display:flex; flex-wrap:wrap; justify-content:center; align-items:center; gap:4px;">
            ${t.bills.map(b => {
              const bFileType = String(b.file_type || '').toLowerCase();
              const isImg = bFileType.includes('image') || bFileType.includes('png') || bFileType.includes('jpg') || bFileType.includes('jpeg') || bFileType.includes('webp') || (b.original_name && /\.(png|jpe?g|webp|gif|svg)$/i.test(b.original_name));
              const isPdf = bFileType === 'pdf' || (b.original_name && b.original_name.toLowerCase().endsWith('.pdf'));
              const viewUrl = (seg === 'cashier' || !seg) ? `/cashier/bill/${b.id}/view` : `/${seg}/cashier/bill/${b.id}/view`;
              const fallbackUrl = b.url || '';
              if (isImg) {
                return `
                <div style="position:relative; width:36px; height:36px; border-radius:6px; overflow:hidden; border:1px solid #cbd5e1; box-shadow:0 1px 2px rgba(0,0,0,0.1); cursor:pointer; background:#f8fafc;"
                     title="Click to view ${b.original_name || 'Bill'}"
                     onclick="app.viewBill(${b.id}, 'image')">
                  <img src="${viewUrl}"
                       alt="${b.original_name || 'Bill'}"
                       loading="lazy"
                       style="width:100%; height:100%; object-fit:cover; display:block;"
                       onerror="if(this.dataset.triedFallback !== '1' && '${fallbackUrl}'){ this.dataset.triedFallback='1'; this.src='${fallbackUrl}'; } else { this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex'; }" />
                  <div style="display:none; width:100%; height:100%; align-items:center; justify-content:center; font-size:1rem; background:#f1f5f9; color:#64748b;">
                    🖼️
                  </div>
                </div>
                `;
              } else if (isPdf) {
                return `
                <button type="button" onclick="app.viewBill(${b.id}, 'pdf')" title="View ${b.original_name || 'Bill'}" style="background:#fee2e2; color:#b91c1c; border:1px solid #fca5a5; border-radius:4px; padding:3px 6px; font-size:0.75rem; font-weight:600; cursor:pointer; line-height:1.2;">
                  📄 PDF
                </button>
                `;
              } else {
                return `
                <button type="button" onclick="app.viewBill(${b.id}, '${bFileType}')" title="View ${b.original_name || 'Bill'}" style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; border-radius:4px; padding:3px 6px; font-size:0.75rem; font-weight:600; cursor:pointer; line-height:1.2;">
                  📎 Doc
                </button>
                `;
              }
            }).join('')}
          </div>
        `;
      }

      return `
        <tr style="border-bottom:1px solid var(--border-soft, #DDCFAF);">
          <td style="padding:12px; font-size:0.75rem; white-space:nowrap;">
            ${dateFormatted}<br>
            <span style="color:var(--text-muted);">${timeFormatted}</span>
          </td>
          <td style="padding:12px; text-align:center;">
            ${typeBadge}
          </td>
          <td style="padding:12px;">
            <div style="font-weight:600; line-height:1.4; white-space:normal; word-break:break-word;">${formatCashBookText50(t.note || ('Cash ' + t.type), 50)}</div>
            ${t.description ? `<div style="font-size:0.72rem; color:var(--text-muted); line-height:1.4; white-space:normal; word-break:break-word;">${formatCashBookText50(t.description, 50)}</div>` : ''}
            ${t.reference ? `<div style="font-size:0.72rem; color:var(--text-muted); line-height:1.4;">${formatCashBookText50('Ref: ' + t.reference, 50)}</div>` : ''}
            ${(t.site || t.user_branch) ? `<div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px; font-weight:600;">📍 ${escapeLedgerHtml((t.site || t.user_branch).toUpperCase())}</div>` : ''}
            ${(tabVal === 'team' && t.cashier_name) ? `<div style="font-size:0.75rem; color:var(--primary-dark, #b45309); font-weight:700; margin-top:4px;">👤 ${escapeLedgerHtml(t.cashier_name)}</div>` : ''}
          </td>
          <td style="padding:12px; font-weight:bold; color:${amtColor}; text-align:right; white-space:nowrap;">
            ${amtFormatted}
          </td>
          <td style="padding:12px; font-weight:bold; color:${rowBalColor}; text-align:right; white-space:nowrap;">
            ${rowBalFormatted}
          </td>
          <td style="padding:12px; text-align:center; min-width:80px;">
            ${billsHtml}
          </td>
          <td style="padding:12px; text-align:center;">
            ${window.isReadOnly
              ? `<span style="font-size:0.75rem; color:var(--text-muted); font-weight:600;">View Only</span>`
              : `<div style="display:flex; justify-content:center; gap:6px;">
                  <button class="btn btn-sm" onclick="app.uploadBillPrompt(${t.id})" title="Attach Bill" style="padding:4px 8px; font-size:0.75rem;">📎</button>
                  <button class="btn btn-sm btn-secondary" onclick="app.editTransaction(${t.id})" title="Edit" style="padding:4px 8px; font-size:0.75rem;">✏️</button>
                  <button class="btn btn-sm btn-danger" onclick="app.deleteTransaction(${t.id})" title="Delete" style="padding:4px 8px; font-size:0.75rem;">🗑️</button>
                </div>`
            }
          </td>
        </tr>
      `;
    }).join('');

    renderLedgerPagination(total, startIdx, endIdx, totalPages);
    syncLedgerScrollbars();
    syncLedgerUrlParams(tabVal, selectedMember, specificDate, rangeVal, startDate, endDate, q, pageSizeVal);
    syncSearchExportButton();
  }

  function syncLedgerUrlParams(tabVal, selectedMember, specificDate, rangeVal, startDate, endDate, q, pageSizeVal) {
    const params = new URLSearchParams();
    if (tabVal && tabVal !== 'personal') params.set('tab', tabVal);
    if (tabVal === 'team' && selectedMember && selectedMember !== 'all') params.set('team_member', selectedMember);
    if (specificDate) params.set('specific_date', specificDate);
    if (!specificDate && rangeVal && rangeVal !== 'all') params.set('range', rangeVal);
    if (!specificDate && rangeVal === 'custom') {
      if (startDate) params.set('start', startDate);
      if (endDate) params.set('end', endDate);
    }
    if (q) params.set('q', q);
    if (ledgerCurrentPage > 1) params.set('page', ledgerCurrentPage);
    if (pageSizeVal && pageSizeVal !== '20') params.set('per_page', pageSizeVal);

    const newUrl = window.location.pathname + (params.toString() ? ('?' + params.toString()) : '');
    window.history.replaceState({}, '', newUrl);
  }

  function syncSearchExportButton() {
    const q = (document.getElementById('ledger-search-input')?.value || '').trim();
    const searchExportBtn = document.getElementById('btn-export-search-pdf');
    const searchExportBtnLabel = document.getElementById('btn-export-search-pdf-label');
    const headerPdfBtn = document.getElementById('header-export-pdf-btn');
    if (searchExportBtn) {
      if (q) {
        searchExportBtn.style.display = 'inline-flex';
        if (searchExportBtnLabel) {
          searchExportBtnLabel.innerText = `Export Search PDF ("${q.length > 12 ? q.slice(0, 12) + '...' : q}")`;
        }
      } else {
        searchExportBtn.style.display = 'none';
      }
    }
    if (headerPdfBtn) {
      const labelSpan = headerPdfBtn.querySelector('.export-pdf-label');
      if (labelSpan) {
        labelSpan.innerText = q ? `Export Searched PDF` : `Export PDF`;
      }
    }
  }

  function exportSearchPdfDirect() {
    const q = (document.getElementById('ledger-search-input')?.value || '').trim();
    if (!q) {
      if (typeof app?.downloadCashierPdf === 'function') {
        app.downloadCashierPdf();
      }
      return;
    }

    const tabVal = document.getElementById('ledger-tab-select')?.value || 'personal';
    const memberSelect = document.getElementById('team-member-select');
    const selectedMember = memberSelect ? memberSelect.value : 'all';
    const rangeVal = document.getElementById('ledger-range-select')?.value || 'all';
    const specificDate = document.getElementById('ledger-specific-date')?.value || '';
    const startDate = document.getElementById('ledger-start-date')?.value || '';
    const endDate = document.getElementById('ledger-end-date')?.value || '';

    // Collect matching transaction IDs currently filtered on screen
    let txIds = '';
    if (Array.isArray(window.lastLedgerFiltered) && window.lastLedgerFiltered.length > 0) {
      txIds = window.lastLedgerFiltered.map(t => t.id).filter(Boolean).join(',');
    }

    const params = new URLSearchParams();
    params.set('q', q);
    params.set('tab', tabVal);
    if (tabVal === 'team' && selectedMember && selectedMember !== 'all') {
      params.set('cashier_id', selectedMember);
      params.set('team_member', selectedMember);
    }
    if (specificDate) {
      params.set('specific_date', specificDate);
    } else if (rangeVal && rangeVal !== 'all') {
      params.set('range', rangeVal);
      const { startYmd, endYmd } = getLedgerRangeBoundsYmd(rangeVal, startDate, endDate);
      if (startYmd) params.set('from', startYmd);
      if (endYmd) params.set('to', endYmd);
    }
    // Only search results table, no heavy bill attachment pages
    params.set('include_bills', 'no');
    if (txIds) params.set('tx_ids', txIds);

    const baseUrl = (typeof app?.getBaseUrl === 'function') ? app.getBaseUrl() : window.location.origin;
    const slug = (typeof app?.getCurrentSlug === 'function') ? app.getCurrentSlug('cashier') : 'cashier';
    const isCashierSubpath = (slug === 'admin' || slug.startsWith('admin') || slug.startsWith('sub_admin') || slug.startsWith('multi_user'));
    const exportUrl = isCashierSubpath
      ? `${baseUrl}/${slug}/cashier/history/pdf?${params.toString()}`
      : `${baseUrl}/${slug}/history/pdf?${params.toString()}`;

    const btn = document.getElementById('btn-export-search-pdf') || document.getElementById('header-export-pdf-btn');
    if (typeof app?.toast === 'function') {
      app.toast(`Downloading searched results for "${q}"... ⏳`, 'info');
    }

    if (typeof window.downloadPdfAsync === 'function') {
      window.downloadPdfAsync(exportUrl, {}, btn);
    } else {
      window.location.href = exportUrl;
    }
  }

  function changeLedgerPage(newPage) {
    const parsedPage = parseInt(newPage, 10);
    ledgerCurrentPage = (!isNaN(parsedPage) && parsedPage >= 1) ? parsedPage : 1;
    applyLedgerFilters(false);
    const container = document.getElementById('ledger-table-container');
    if (container) {
      container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }

  function onLedgerPageSizeChange(newSize) {
    ledgerCurrentPage = 1;
    applyLedgerFilters(false);
  }

  function renderLedgerPagination(total, startIdx, endIdx, totalPages) {
    const footer = document.getElementById('ledger-pagination-footer');
    const infoEl = document.getElementById('ledger-pagination-info');
    const controlsEl = document.getElementById('ledger-pagination-controls');
    if (!footer || !infoEl || !controlsEl) return;

    const tabVal = document.getElementById('ledger-tab-select')?.value || 'personal';
    if (tabVal === 'daily') {
      footer.style.display = 'none';
      return;
    }
    footer.style.display = 'flex';

    if (total === 0) {
      infoEl.textContent = 'Showing 0 to 0 of 0 entries';
      controlsEl.innerHTML = '';
      return;
    }

    const showingFrom = startIdx + 1;
    const showingTo = endIdx;
    infoEl.textContent = `Showing ${showingFrom} to ${showingTo} of ${total} entries`;

    let html = '';
    const prevDisabled = ledgerCurrentPage <= 1;
    html += `<button type="button" class="btn btn-sm btn-secondary pag-prev" onclick="changeLedgerPage(${ledgerCurrentPage - 1})" ${prevDisabled ? 'disabled' : ''} style="padding:4px 10px; font-size:0.8rem; font-weight:600;${prevDisabled ? ' opacity:0.5; cursor:not-allowed;' : ''}">Prev</button>`;

    for (let p = 1; p <= totalPages; p++) {
      if (totalPages > 7 && Math.abs(p - ledgerCurrentPage) > 2 && p !== 1 && p !== totalPages) {
        if (p === 2 && ledgerCurrentPage > 4) html += `<span style="padding:0 4px; color:var(--text-muted);">...</span>`;
        if (p === totalPages - 1 && ledgerCurrentPage < totalPages - 3) html += `<span style="padding:0 4px; color:var(--text-muted);">...</span>`;
        continue;
      }
      const isActive = p === ledgerCurrentPage;
      const btnStyle = isActive
        ? 'background:var(--primary, #d97706); color:#ffffff; font-weight:bold; border:1px solid var(--primary, #d97706);'
        : 'background:rgba(0,0,0,0.05); color:var(--text-main, #333); border:1px solid var(--border-soft, #DDCFAF);';
      html += `<button type="button" class="btn btn-sm pag-page" onclick="changeLedgerPage(${p})" style="padding:4px 10px; font-size:0.8rem; border-radius:6px; min-width:32px; ${btnStyle}">${p}</button>`;
    }

    const nextDisabled = ledgerCurrentPage >= totalPages;
    html += `<button type="button" class="btn btn-sm btn-secondary pag-next" onclick="changeLedgerPage(${ledgerCurrentPage + 1})" ${nextDisabled ? 'disabled' : ''} style="padding:4px 10px; font-size:0.8rem; font-weight:600;${nextDisabled ? ' opacity:0.5; cursor:not-allowed;' : ''}">Next</button>`;

    const controlsSig = `${total}|${totalPages}|${ledgerCurrentPage}`;
    if (controlsEl.dataset.sig !== controlsSig || !controlsEl.hasChildNodes()) {
      controlsEl.innerHTML = html;
      controlsEl.dataset.sig = controlsSig;
    }
  }

  function resetLedgerFilters() {
    document.getElementById('ledger-tab-select').value = 'personal';
    const memberSelect = document.getElementById('team-member-select');
    if (memberSelect) memberSelect.value = 'all';
    document.getElementById('ledger-specific-date').value = '';
    document.getElementById('ledger-range-select').value = 'all';
    document.getElementById('ledger-start-date').value = '';
    document.getElementById('ledger-end-date').value = '';
    document.getElementById('ledger-search-input').value = '';
    const pageSizeSelect = document.getElementById('ledger-page-size');
    if (pageSizeSelect) pageSizeSelect.value = '20';
    ledgerCurrentPage = 1;
    toggleCustomDates('all');
    onLedgerTabChange('personal');
  }

  function formatDate(dStr) {
    if (!dStr) return '';
    const ymd = getIstYmd(dStr);
    if (!ymd) return '';
    const parts = ymd.split('-');
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const mIdx = parseInt(parts[1], 10) - 1;
    return parts[2] + ' ' + (months[mIdx] || '') + ' ' + parts[0];
  }

  function computeLedgerSyncDigest(pd) {
    if (!pd) return '';
    try {
      return JSON.stringify({
        t: pd.transactions || [],
        m: pd.teamTransactions || [],
        tm: pd.teamMembers || [],
        ub: pd.userBranch || ''
      });
    } catch (e) {
      return String(Date.now());
    }
  }

  // Background live sync every 4 seconds so newly added users & entries appear automatically
  function startLedgerAutoSync() {
    window._lastLedgerSyncDigest = computeLedgerSyncDigest(window.serverPageData);
    setInterval(() => {
      if (document.hidden) return;
      if (document.querySelector('.swal2-container')) return;

      fetch(window.location.pathname + '?sync=1', {
        headers: { 'Accept': 'application/json' }
      })
      .then(r => r.json())
      .then(data => {
        if (!data || !data.success || !data.pageData) return;

        const newPageData = data.pageData;
        const newDigest = computeLedgerSyncDigest(newPageData);
        if (newDigest && newDigest === window._lastLedgerSyncDigest) {
          return;
        }
        window._lastLedgerSyncDigest = newDigest;
        window.serverPageData = newPageData;

        // Check and update team member options in select dropdown
        const memberSelect = document.getElementById('team-member-select');
        const tabSelect = document.getElementById('ledger-tab-select');
        const currentUserId = {{ (int)($authUser['id'] ?? session('auth_user')['id'] ?? 0) }};
        const newMembers = (newPageData.teamMembers || []).filter(m => Number(m.id) !== currentUserId);
        const hasTeam = newMembers.length > 0;

        if (tabSelect) {
          const teamOption = Array.from(tabSelect.options).find(o => o.value === 'team');
          if (hasTeam && !teamOption) {
            const opt = document.createElement('option');
            opt.value = 'team';
            opt.text = 'TEAM LEDGER';
            tabSelect.appendChild(opt);
          } else if (!hasTeam && teamOption) {
            teamOption.remove();
            if (tabSelect.value === 'team') {
              tabSelect.value = 'personal';
              onLedgerTabChange('personal');
            }
          }
        }

        if (memberSelect) {
          if (!hasTeam) {
            memberSelect.style.display = 'none';
          } else {
            const currentVal = memberSelect.value;
            const currentOptions = Array.from(memberSelect.options).map(o => String(o.value));
            
            let needsUpdate = (newMembers.length + 1 !== currentOptions.length);
            if (!needsUpdate) {
              needsUpdate = newMembers.some(m => !currentOptions.includes(String(m.id)));
            }

            if (needsUpdate) {
              let html = `<option value="all" ${currentVal === 'all' ? 'selected' : ''}>ALL TEAM MEMBERS</option>`;
              newMembers.forEach(tm => {
                const isSelected = (String(currentVal) === String(tm.id) || currentVal.toLowerCase() === tm.name.toLowerCase());
                const branchSuffix = tm.branch ? ` (${escapeLedgerHtml(tm.branch.toUpperCase())})` : '';
                html += `<option value="${tm.id}" data-branch="${escapeLedgerHtml(tm.branch || '')}" ${isSelected ? 'selected' : ''}>${escapeLedgerHtml(tm.name.toUpperCase())}${branchSuffix}</option>`;
              });
              memberSelect.innerHTML = html;
            }
          }
        }

        // Live update the table and KPI cards with newest data without resetting current page
        applyLedgerFilters(false);
      })
      .catch(() => {});
    }, 4000);
  }

  function initLedgerScrollSync() {
    const topScroll = document.getElementById('ledger-top-scroll');
    const container = document.getElementById('ledger-table-container');
    if (!topScroll || !container || topScroll.dataset.syncInit) return;
    topScroll.dataset.syncInit = 'true';

    let isSyncingTop = false;
    let isSyncingBottom = false;

    topScroll.addEventListener('scroll', () => {
      if (isSyncingBottom) {
        isSyncingBottom = false;
        return;
      }
      isSyncingTop = true;
      container.scrollLeft = topScroll.scrollLeft;
    }, { passive: true });

    container.addEventListener('scroll', () => {
      if (isSyncingTop) {
        isSyncingTop = false;
        return;
      }
      isSyncingBottom = true;
      topScroll.scrollLeft = container.scrollLeft;
    }, { passive: true });
  }

  function syncLedgerScrollbars() {
    initLedgerScrollSync();
    const topScroll = document.getElementById('ledger-top-scroll');
    const topDummy = document.getElementById('ledger-top-scroll-dummy');
    const container = document.getElementById('ledger-table-container');
    if (!topScroll || !topDummy || !container) return;

    const tabVal = document.getElementById('ledger-tab-select')?.value || 'personal';
    const activeTable = (tabVal === 'daily') 
      ? document.getElementById('ledger-daily-table') 
      : document.getElementById('ledger-tx-table');

    if (!activeTable) return;

    const scrollWidth = activeTable.scrollWidth || activeTable.offsetWidth;
    const clientWidth = container.clientWidth;

    if (scrollWidth > clientWidth + 2) {
      topDummy.style.width = scrollWidth + 'px';
      topScroll.style.display = 'block';
      topScroll.scrollLeft = container.scrollLeft;
    } else {
      topScroll.style.display = 'none';
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    initLedgerScrollSync();
    syncLedgerScrollbars();
    syncSearchExportButton();
    startLedgerAutoSync();
  });
  window.addEventListener('resize', syncLedgerScrollbars);

  // Initialize immediately in case DOM is already ready
  initLedgerScrollSync();
  syncSearchExportButton();
  setTimeout(syncLedgerScrollbars, 100);

  function showVisibilityInfo() {
    const allowed = @json($pageData['allowedCashiers'] ?? []);
    const disallowed = @json($pageData['disallowedCashiers'] ?? []);
    
    let html = '<div style="text-align:left; font-size:0.85rem;">';
    html += '<h4 style="margin-top:0; color:#4ade80;">Allowed Cashiers (Visible):</h4>';
    if (allowed.length > 0) {
      html += '<ul>' + allowed.map(c => `<li>${c}</li>`).join('') + '</ul>';
    } else {
      html += '<p style="color:#888;">None configured</p>';
    }
    
    html += '<h4 style="margin-top:10px; color:#f87171;">Disallowed Cashiers (Hidden):</h4>';
    if (disallowed.length > 0) {
      html += '<ul>' + disallowed.map(c => `<li>${c}</li>`).join('') + '</ul>';
    } else {
      html += '<p style="color:#888;">None</p>';
    }
    html += '</div>';

    Swal.fire({
      title: 'Team Visibility Info',
      html: html,
      confirmButtonText: 'Close',
      confirmButtonColor: '#f59e0b',
    });
  }

  function recoverOldBillsPrompt() {
    if (window.isReadOnly) {
      if (typeof Swal !== 'undefined') Swal.fire('View-Only Mode', 'You have View-Only permission for Cashier Ledger.', 'warning');
      return;
    }
    Swal.fire({
      title: 'Scan & Recover Bill Images?',
      html: 'This will search server directories, backups, and storage locations for your uploaded bill images and restore them automatically.<br><br>Do you want to proceed?',
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Yes, Scan & Recover',
      cancelButtonText: 'Cancel',
      confirmButtonColor: '#2563eb'
    }).then((result) => {
      if (result.isConfirmed) {
        Swal.fire({
          title: 'Scanning Server Disk...',
          text: 'Searching for bill image files...',
          allowOutsideClick: false,
          didOpen: () => {
            Swal.showLoading();
          }
        });

        const seg = '{{ request()->segment(1) }}';
        const url = (seg === 'cashier' || !seg)
          ? '{{ url("/cashier/auto-recover-bills") }}'
          : '{{ url(request()->segment(1) . "/cashier/auto-recover-bills") }}';
        fetch(url, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
          }
        })
        .then(res => res.json())
        .then(data => {
          if (!data.success) {
            Swal.fire({
              icon: 'error',
              title: 'Failed',
              text: data.message || 'Error occurred while recovering bills.'
            });
            return;
          }

          if (data.recovered > 0) {
            Swal.fire({
              icon: 'success',
              title: 'Recovery Successful!',
              html: `<b>${data.recovered}</b> bill image(s) were restored to storage!<br><br>The page will now reload to display them.`,
              confirmButtonText: 'Great!'
            }).then(() => {
              location.reload();
            });
          } else if (data.stillMissing > 0) {
            Swal.fire({
              icon: 'info',
              title: 'Restore Missing Bills from Backup',
              html: `
                <div style="text-align:left; font-size:0.85rem; line-height:1.5;">
                  <p>Database has <b>${data.total}</b> bill records (<b>${data.alreadyOk || 0}</b> verified), and <b>${data.stillMissing}</b> image file(s) are not yet on server disk or in DB backup.</p>
                  <hr style="border:0; border-top:1px solid #e2e8f0; margin:10px 0;">
                  <b>Zero-Data-Loss Restore from Hostinger File Backups:</b>
                  <ol style="margin:5px 0 10px 18px; padding:0;">
                    <li>Log in to <b>Hostinger hPanel</b> &rarr; <b>pentapureadmin.in</b></li>
                    <li>Go to <b>Files</b> &rarr; <b>Backups</b> &rarr; <b>File Backups</b> (do <b>NOT</b> restore Database Backup!)</li>
                    <li>Select the latest date before the files disappeared and download/restore ONLY <code>pentapure/storage/app/public/bills</code></li>
                    <li>After restoring (or uploading the backup ZIP in Admin Cashier Overview &rarr; <b>Restore Bill Backup</b>), click <b>Recover Bills</b> to sync permanently!</li>
                  </ol>
                </div>
              `,
              confirmButtonText: 'Got It',
              confirmButtonColor: '#2563eb',
              width: '550px'
            });
          } else {
            Swal.fire({
              icon: 'success',
              title: 'All Good!',
              text: data.message || 'All bill images are present on disk.',
              confirmButtonColor: '#2563eb'
            });
          }
        })
        .catch(err => {
          Swal.fire({
            icon: 'error',
            title: 'Server Error',
            text: 'Could not communicate with server: ' + err.message
          });
        });
      }
    });
  }

  function confirmClearLedgerData() {
    if (window.isReadOnly) {
      if (typeof Swal !== 'undefined') Swal.fire('View-Only Mode', 'You have View-Only permission for Cashier Ledger.', 'warning');
      return;
    }
    if (!confirm('Are you sure you want to permanently clear ALL cashier ledger transactions, bills, and logs? This will wipe all transaction history. Users and categories will remain 100% intact.')) {
      return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '{{ url(request()->segment(1) . "/cashier/ledger/clear") }}';
    const csrf = document.createElement('input');
    csrf.type = 'hidden';
    csrf.name = '_token';
    csrf.value = '{{ csrf_token() }}';
    form.appendChild(csrf);
    document.body.appendChild(form);
    form.submit();
  }
</script>
@endsection