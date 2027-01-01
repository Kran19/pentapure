@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')
@php
  $mainTab = request('main_tab', 'orders'); // 'orders' or 'stock'
  $orderTab = request('tab', 'pending');     // 'pending' or 'completed'
  $stockSubTab = request('stock_stage', 'all'); // 'all', 'raw', 'semi', 'finished', 'packaging'
  $dispatchFilter = request('dispatch_filter', 'all');
  $q = request('q', '');

  $pendingOrdersList = collect($pageData['pendingOrders'] ?? [])->filter(fn($o) => strtoupper(trim((string)($o['status'] ?? ''))) !== 'CANCELLED');
  $completedOrdersList = collect($pageData['completedOrders'] ?? [])->filter(fn($o) => strtoupper(trim((string)($o['status'] ?? ''))) !== 'CANCELLED');

  if ($dispatchFilter === 'done') {
    $pendingOrdersList = collect([]);
  } elseif ($dispatchFilter === 'ready_dispatch') {
    $pendingOrdersList = $pendingOrdersList->filter(fn($o) => ($o['readiness'] ?? '') === 'READY_DISPATCH');
    $completedOrdersList = collect([]);
  } elseif (in_array($dispatchFilter, ['ready_partial', 'partial_dispatch', 'partial_pending'])) {
    $pendingOrdersList = $pendingOrdersList->filter(fn($o) => in_array($o['readiness'] ?? '', ['READY_PARTIAL', 'PARTIAL_DISPATCH']));
    $completedOrdersList = collect([]);
  } elseif (in_array($dispatchFilter, ['not_ready', 'not_dispatch'])) {
    $pendingOrdersList = $pendingOrdersList->filter(fn($o) => in_array($o['readiness'] ?? '', ['NOT_READY', 'NOT_DISPATCH']));
    $completedOrdersList = collect([]);
  } elseif ($dispatchFilter === 'pending') {
    $pendingOrdersList = $pendingOrdersList->filter(fn($o) => (float)$o['dispatchedQty'] == 0);
    $completedOrdersList = collect([]);
  }

  // Sort pending orders: Due Today on top!
  $today = now()->timezone('Asia/Kolkata')->startOfDay();
  $pendingOrdersList = $pendingOrdersList->sortBy(function($o) use ($today) {
    $rawDueDate = $o['rawDueDate'] ?? (!empty($o['dueDate']) && $o['dueDate'] !== 'Not Specified' ? \Carbon\Carbon::parse($o['dueDate'], 'Asia/Kolkata')->format('Y-m-d') : null);
    if ($rawDueDate) {
      $dueObj = \Carbon\Carbon::parse($rawDueDate, 'Asia/Kolkata')->startOfDay();
      $diffDays = (int) $today->diffInDays($dueObj, false);
      if ($diffDays === 0) {
        // Due today -> Top priority (Group 0)
        return sprintf('0_%010d', 9999999999 - (int)($o['id'] ?? 0));
      } elseif ($diffDays < 0) {
        // Overdue -> Group 1 (most recent overdue first: 1 day overdue, 2 days overdue...)
        return sprintf('1_%06d_%010d', abs($diffDays), 9999999999 - (int)($o['id'] ?? 0));
      } else {
        // Upcoming -> Group 2 (closest due date first: 1 day left, 2 days left...)
        return sprintf('2_%06d_%010d', $diffDays, 9999999999 - (int)($o['id'] ?? 0));
      }
    }
    // No due date -> Group 3
    return sprintf('3_%010d', 9999999999 - (int)($o['id'] ?? 0));
  })->values();

  // Stock items list with stage
  $rawList = collect($pageData['rawStock'] ?? [])->map(fn($s) => (object)array_merge((array)$s, ['stage' => 'RAW']));
  $semiList = collect($pageData['semiStock'] ?? [])->map(fn($s) => (object)array_merge((array)$s, ['stage' => 'SEMI']));
  $finishedList = collect($pageData['finishedStock'] ?? [])->map(fn($s) => (object)array_merge((array)$s, ['stage' => 'FINISHED']));
  $packagingList = collect($pageData['packagingStock'] ?? [])->map(fn($s) => (object)array_merge((array)$s, ['stage' => 'PACKAGING']));
  $allStockList = $rawList->concat($semiList)->concat($finishedList)->concat($packagingList);
  $totalStockItemsCount = $allStockList->count();

  $authUserRole = strtoupper(session('auth_user')['role'] ?? auth()->user()->role ?? '');
  // Do NOT show rate to DISPATCH user (or when accessing the dispatch portal)
  $isDispatchRoute = str_contains(strtolower(request()->path()), 'dispatch');
  $isDispatchUser = in_array($authUserRole, ['DISPATCH', 'DISPATCH_USER', 'DISPATCHER', 'DISPATCH_MANAGER']);
  $showRate = in_array($authUserRole, ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']) && !$isDispatchRoute && !$isDispatchUser;
@endphp

<style>
  .main-nav-tab {
    padding: 0.65rem 1.4rem;
    font-size: 0.95rem;
    font-weight: 700;
    border-radius: 8px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    transition: all 0.2s ease;
    border: 1px solid transparent;
  }
  .main-nav-tab.active {
    background: var(--primary, #D88A00) !important;
    color: #ffffff !important;
    box-shadow: 0 4px 10px rgba(216, 138, 0, 0.35);
  }
  .main-nav-tab:not(.active) {
    background: rgba(255, 255, 255, 0.05);
    color: var(--text-muted, #9ca3af);
    border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.08));
  }
  .main-nav-tab:not(.active):hover {
    background: rgba(255, 255, 255, 0.1);
    color: var(--text-main, #ffffff);
  }

  .stock-subtab-btn {
    padding: 0.45rem 1rem;
    font-size: 0.82rem;
    font-weight: 600;
    border-radius: 20px;
    text-decoration: none;
    border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.1));
    background: rgba(255, 255, 255, 0.03);
    color: var(--text-muted, #9ca3af);
    cursor: pointer;
    transition: all 0.15s ease;
    display: inline-flex;
    align-items: center;
    gap: 5px;
  }
  .stock-subtab-btn.active {
    background: var(--primary, #D88A00) !important;
    color: #ffffff !important;
    border-color: var(--primary, #D88A00) !important;
    font-weight: 700;
  }
  .stock-subtab-btn:hover:not(.active) {
    background: rgba(255, 255, 255, 0.08);
    color: var(--text-main, #ffffff);
  }

  .stock-grid-card {
    background: var(--card-bg, rgba(255, 255, 255, 0.03));
    border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.08));
    border-radius: 10px;
    padding: 0.9rem 1rem;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: transform 0.15s ease, border-color 0.15s ease;
  }
  .stock-grid-card:hover {
    transform: translateY(-2px);
    border-color: rgba(255, 255, 255, 0.2);
  }

  @media (max-width: 768px) {
    .dispatch-item-badges {
      grid-template-columns: repeat(2, 1fr) !important;
      width: 100% !important;
    }
  }

  .highlight-expected-delivery {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-weight: 800;
    font-size: 0.86rem;
    color: #0284c7 !important;
    background: rgba(2, 132, 199, 0.12);
    border: 1px solid rgba(2, 132, 199, 0.35);
    padding: 3px 10px;
    border-radius: 6px;
    letter-spacing: 0.3px;
    text-transform: uppercase;
  }
  html.dark-mode .highlight-expected-delivery {
    color: #38bdf8 !important;
    background: rgba(14, 165, 233, 0.18);
    border-color: rgba(56, 189, 248, 0.45);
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

  .dispatch-search-box {
    transition: all 0.2s ease;
  }
  .dispatch-search-box:focus-within {
    border-color: var(--primary, #D88A00) !important;
    box-shadow: 0 0 0 3px rgba(216, 138, 0, 0.25) !important;
  }
  html.dark-mode .dispatch-search-box {
    background: rgba(255, 255, 255, 0.04) !important;
    border-color: rgba(255, 255, 255, 0.12) !important;
  }
  html.dark-mode #dispatch-orders-search {
    background: transparent !important;
    color: #ffffff !important;
  }
  html.dark-mode #dispatch-orders-search::placeholder {
    color: #9ca3af !important;
  }
  html.dark-mode #dispatch-orders-empty-search {
    background: rgba(255, 255, 255, 0.03) !important;
    border-color: rgba(255, 255, 255, 0.1) !important;
  }
  html.dark-mode .home-card-product-statuses > div[style*="background:#f8fafc"] {
    background: rgba(255, 255, 255, 0.04) !important;
    border-color: rgba(255, 255, 255, 0.1) !important;
  }
  html.dark-mode .home-card-product-statuses span[style*="color:#111827"] {
    color: #f8fafc !important;
  }
  html.dark-mode .home-card-product-statuses span[style*="color:#475569"] {
    color: #cbd5e1 !important;
  }
</style>

<div class="flex-between mb-1" style="flex-wrap:wrap; gap:10px; align-items:center;">
  <h2 style="margin:0;">Dispatches Dashboard</h2>
  <div>
    @php
      $rawPath = trim(request()->path(), '/');
      if (str_starts_with($rawPath, 'public/')) {
        $rawPath = substr($rawPath, 7);
      }
      $pathSegments = explode('/', $rawPath);
      $roleSlug = $pathSegments[0] ?? 'dispatch';
      $dispatchActionBase = str_starts_with($roleSlug, 'dispatch') 
        ? $roleSlug . '/action' 
        : $roleSlug . '/dispatch/action';
      $dispatchActionUrl = url($dispatchActionBase);
    @endphp
    <a class="btn btn-sm" href="{{ $dispatchActionUrl }}" style="width:auto; padding:0.5rem 1rem; text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
      <span>🚀</span> <span>Create Dispatch</span>
    </a>
  </div>
</div>

<!-- Main Tabs Navigation -->
<div class="tabs main-tabs" style="display:flex; gap:10px; margin-top:1rem; margin-bottom:1.5rem; border-bottom:1px solid var(--glass-border, rgba(255, 255, 255, 0.08)); padding-bottom:12px; flex-wrap:wrap;">
  <button type="button" id="tab-btn-orders" class="main-nav-tab {{ $mainTab === 'orders' ? 'active' : '' }}" onclick="switchMainTab('orders')">
    <span>📦 Order Details</span>
    <span class="badge" style="background:rgba(0,0,0,0.25); color:#fff; font-size:0.75rem; padding:2px 8px; border-radius:10px;">{{ count($pageData['pendingOrders'] ?? []) }}</span>
  </button>
  <button type="button" id="tab-btn-stock" class="main-nav-tab {{ $mainTab === 'stock' ? 'active' : '' }}" onclick="switchMainTab('stock')">
    <span>📊 Stock Quantities</span>
    <span class="badge" style="background:rgba(0,0,0,0.25); color:#fff; font-size:0.75rem; padding:2px 8px; border-radius:10px;">{{ $totalStockItemsCount }}</span>
  </button>
</div>

<!-- ========================================== -->
<!-- 1. ORDER DETAILS TAB CONTENT               -->
<!-- ========================================== -->
<div id="content-main-orders" style="{{ $mainTab === 'orders' ? 'display:block;' : 'display:none;' }}">
  <!-- Orders Sub-filters (Pending / Completed and Scenarios) -->
  <div class="tabs" style="margin-bottom:1rem; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
    <div style="display:flex; gap:8px;">
      <a class="tab-btn {{ $orderTab==='pending'?'active':'' }}" href="?main_tab=orders&tab=pending&dispatch_filter={{ $dispatchFilter }}{{ $q ? '&q='.urlencode($q) : '' }}" style="text-decoration:none;">
        Pending Orders ({{ $pendingOrdersList->count() }})
      </a>
      <a class="tab-btn {{ $orderTab==='completed'?'active':'' }}" href="?main_tab=orders&tab=completed&dispatch_filter={{ $dispatchFilter }}{{ $q ? '&q='.urlencode($q) : '' }}" style="text-decoration:none;">
        Completed Orders ({{ $completedOrdersList->count() }})
      </a>
    </div>

    @if($orderTab === 'pending')
      <form method="GET" action="" style="display:flex; align-items:center; gap:8px; margin:0;">
        <input type="hidden" name="main_tab" value="orders">
        <input type="hidden" name="tab" value="pending">
        <input type="hidden" name="q" id="hidden-dispatch-filter-q" value="{{ $q }}">
        <select name="dispatch_filter" onchange="this.form.submit()" style="padding:0.4rem 0.8rem; font-size:0.8rem; border-radius:6px; border:1px solid rgba(255,255,255,0.2); background:#1f2937; color:#fff; cursor:pointer;">
          <option value="all" {{ $dispatchFilter === 'all' ? 'selected' : '' }}>All Scenarios</option>
          <option value="ready_dispatch" {{ $dispatchFilter === 'ready_dispatch' ? 'selected' : '' }}>Ready to Dispatch</option>
          <option value="ready_partial" {{ in_array($dispatchFilter, ['ready_partial', 'partial_dispatch', 'partial_pending']) ? 'selected' : '' }}>Ready to Partial Dispatch</option>
          <option value="not_ready" {{ in_array($dispatchFilter, ['not_ready', 'not_dispatch']) ? 'selected' : '' }}>Not Ready</option>
          <option value="done" {{ $dispatchFilter === 'done' ? 'selected' : '' }}>Fully Dispatched (Completed)</option>
        </select>
      </form>
    @endif
  </div>

  <!-- Orders Search Bar -->
  <div class="card mb-2 dispatch-search-box" style="background:#ffffff; border:1.5px solid #d1d5db; padding:0.6rem 0.9rem; border-radius:10px; box-shadow:0 1px 3px rgba(0,0,0,0.04); margin-bottom:1rem;">
    <div style="position:relative; display:flex; align-items:center;">
      <svg style="position:absolute; left:10px; width:18px; height:18px; color:#9ca3af; pointer-events:none;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <circle cx="11" cy="11" r="8"></circle>
        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
      </svg>
      <input type="text" id="dispatch-orders-search"
             placeholder="🔍 Search orders by #ID, customer, transporter, sales person, or product..."
             value="{{ $q }}"
             oninput="filterDispatchOrders(this.value)"
             autocomplete="off"
             style="width:100%; padding:0.55rem 2.4rem 0.55rem 2.3rem; font-size:0.9rem; border-radius:6px; border:none; background:transparent; color:#111827; outline:none; font-weight:500;">
      <button type="button" id="dispatch-orders-search-clear" onclick="clearDispatchOrdersSearch()" style="display:{{ $q ? 'block' : 'none' }}; position:absolute; right:8px; background:none; border:none; color:#9ca3af; font-size:1.25rem; cursor:pointer; padding:0 4px; line-height:1;" title="Clear search">
        &times;
      </button>
    </div>
    <div id="dispatch-orders-search-feedback" style="display:none; margin-top:6px; padding-top:6px; border-top:1px solid rgba(0,0,0,0.06); font-size:0.78rem; color:#64748b; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
      <span id="dispatch-orders-match-count"></span>
      <button type="button" onclick="clearDispatchOrdersSearch()" style="background:none; border:none; color:var(--primary, #D88A00); font-weight:700; cursor:pointer; font-size:0.76rem; padding:0;">✕ Clear Filter</button>
    </div>
  </div>

  <!-- Orders List -->
  <div style="display:flex; flex-direction:column; gap:12px;">
    @if($orderTab === 'pending')
      @forelse($pendingOrdersList as $o)
        @php
          $totalQty = (float)$o['totalQty'];
          $dispatchedQty = (float)$o['dispatchedQty'];
          $pct = $totalQty > 0 ? round(($dispatchedQty / $totalQty) * 100) : 0;
          
          $readiness = $o['readiness'] ?? 'NOT_READY';
          $rawSt = strtoupper(trim((string)($o['dispatchStatus'] ?? 'PENDING')));

          if ($readiness === 'READY_DISPATCH') {
            $readinessLabel = 'READY TO DISPATCH';
            $readinessBg = '#16a34a';
            $readinessFg = '#ffffff';
            $progressColor = '#16a34a';
          } elseif ($readiness === 'READY_PARTIAL') {
            $readinessLabel = 'READY TO PARTIAL DISPATCH';
            $readinessBg = '#f59e0b';
            $readinessFg = '#ffffff';
            $progressColor = '#f59e0b';
          } elseif ($readiness === 'DONE') {
            $readinessLabel = 'COMPLETED';
            $readinessBg = '#16a34a';
            $readinessFg = '#ffffff';
            $progressColor = '#16a34a';
          } else {
            $readinessLabel = 'NOT READY';
            $readinessBg = '#dc2626';
            $readinessFg = '#ffffff';
            $progressColor = '#dc2626';
          }

          if (in_array($rawSt, ['PARTIAL_PENDING', 'PARTIAL PENDING', 'PARTIAL', 'PARTIAL_DISPATCH', 'PARTIAL DISPATCH']) || ($dispatchedQty > 0 && $dispatchedQty < $totalQty)) {
            $statusBadgeLabel = 'PARTIAL';
            $statusBadgeBg = '#f59e0b';
            $statusBadgeFg = '#ffffff';
          } else {
            $statusBadgeLabel = 'PENDING';
            $statusBadgeBg = '#ef4444';
            $statusBadgeFg = '#ffffff';
          }

          $rawDueDate = $o['rawDueDate'] ?? (!empty($o['dueDate']) && $o['dueDate'] !== 'Not Specified' ? \Carbon\Carbon::parse($o['dueDate'], 'Asia/Kolkata')->format('Y-m-d') : null);
          $dueDaysBadge = '';
          $isDueToday = false;
          if ($rawDueDate) {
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
          }

          $pendingItemsSearch = collect($o['items'] ?? [])->map(function($it) {
              return ($it['rawProductName'] ?? '') . ' ' . ($it['productName'] ?? '') . ' ' . ($it['grade'] ?? '') . ' ' . ($it['productType'] ?? '') . ' ' . ($it['itemDispatchStatus'] ?? '');
          })->implode(' ');
          $pendingSearchTokens = strtolower(implode(' ', array_filter([
              $o['id'],
              '#' . $o['id'],
              $o['companyName'] ?? '',
              $o['transporterName'] ?? '',
              $o['salesPerson'] ?? '',
              $o['dueDate'] ?? '',
              $o['rawDueDate'] ?? '',
              $o['notes'] ?? '',
              $o['lrTypeLabel'] ?? '',
              $statusBadgeLabel ?? '',
              $readinessLabel ?? '',
              $pendingItemsSearch
          ])));
          $homePdfUrl = !empty($o['latestDispatchLogId'])
              ? url($roleSlug . '/dispatch/pdf/' . $o['latestDispatchLogId'])
              : url($roleSlug . '/order/pdf/' . $o['id']);
        @endphp
        <div class="card dispatch-order-card dispatch-home-order-card" data-order-id="{{ $o['id'] }}" data-search="{{ $pendingSearchTokens }}" style="border-left: 4px solid {{ $progressColor }}; background:#ffffff; box-shadow:0 2px 10px rgba(0,0,0,0.04); transition: transform 0.2s; margin-bottom: 0; padding:0; overflow:hidden; border-radius:12px; border:1px solid #e2e8f0; {{ $isDueToday ? 'box-shadow: 0 4px 14px rgba(216, 138, 0, 0.15); border-color: rgba(216, 138, 0, 0.4);' : '' }}">
          <!-- Clickable Header Row -->
          <div onclick="toggleHomeAccordion('home-acc-{{ $o['id'] }}', this)" style="cursor:pointer; padding:1.1rem; user-select:none; {{ $isDueToday ? 'background: linear-gradient(to right, rgba(254, 243, 199, 0.25), transparent);' : '' }}">
            <div class="flex-between mb-1" style="align-items:flex-start; gap:10px;">
              <div>
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                  <span style="font-weight:bold; font-size:1.1rem; color:var(--text-main, #111827);">Order #{{ strtoupper((string)$o['id']) }}</span>
                  <span class="badge" style="font-size:0.65rem; background:{{ $statusBadgeBg }}; color:{{ $statusBadgeFg }}; padding:3px 8px; border-radius:4px; font-weight:700;">{{ $statusBadgeLabel }}</span>
                  @if($isDueToday)
                    <span class="badge" style="font-size:0.68rem; background:#fef3c7; color:#92400e; border:1px solid #fcd34d; padding:2px 8px; border-radius:4px; font-weight:800; display:inline-flex; align-items:center; gap:3px;">
                      ⚡ DUE TODAY
                    </span>
                  @endif
                </div>
                
                <!-- Expected Delivery Date & Sales Person Highlights -->
                <div style="font-size:0.83rem; color:var(--text-muted, #64748b); margin-top:6px; display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                  <span class="highlight-expected-delivery">
                    EXPECTED DELIVERY DATE: {{ !empty($o['dueDate']) && $o['dueDate'] !== 'Not Specified' ? strtoupper($o['dueDate']) : 'NOT SPECIFIED' }}{!! $dueDaysBadge !!}
                  </span>
                  <span>•</span>
                  <span><strong>Sales By:</strong> <span style="color:var(--primary, #D88A00); font-weight:600;">{{ $o['salesPerson'] ?? 'N/A' }}</span></span>
                </div>
              </div>
              <div style="display:flex; align-items:center; gap:10px;">
                <a class="btn btn-sm" href="{{ $dispatchActionUrl }}?order_id={{ $o['id'] }}" onclick="event.stopPropagation(); localStorage.setItem('auto_dispatch_id', '{{ $o['id'] }}');" style="width:auto; text-decoration:none; background:{{ $readinessBg }}; color:{{ $readinessFg }}; font-weight:700; padding:4px 12px; border-radius:6px; font-size:0.8rem; box-shadow:0 2px 4px rgba(0,0,0,0.1); white-space:nowrap;">
                  {{ $readinessLabel }}
                </a>
                <div class="acc-chevron" style="transition:transform 0.25s ease; color:var(--text-muted, #64748b); display:flex; align-items:center;">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="6 9 12 15 18 9"></polyline>
                  </svg>
                </div>
              </div>
            </div>

            <div style="font-size:0.85rem; color:var(--text-muted, #4b5563); line-height:1.5;">
              <strong>Customer:</strong> {{ $o['companyName'] ?? 'N/A' }} <br>
              <strong>Transport:</strong> {{ $o['transporterName'] ?? 'N/A' }}
              @if(!empty($o['lrTypeLabel']))
                <br><strong>LR Copy:</strong> <span class="badge" style="font-size:0.7rem; background:#fffbeb; color:#92400e !important; border:1px solid #f59e0b; padding:1px 7px; border-radius:4px; font-weight:800;">🚚 {{ $o['lrTypeLabel'] }}</span>
              @endif
              @include('partials.sales_note_box', ['note' => $o['notes'] ?? '', 'label' => 'Sales Note', 'compact' => true, 'marginTop' => '8px'])
            </div>

            <div style="margin-top:12px;">
              <div style="display:flex; justify-content:space-between; font-size:0.75rem; margin-bottom:4px;">
                <span style="color:var(--text-muted, #64748b);">Dispatch Progress</span>
                <span style="color:{{ $progressColor }}; font-weight:bold;">{{ number_format($dispatchedQty, 2) }}/{{ number_format($totalQty, 2) }} kg ({{ $pct }}%)</span>
              </div>
              <div style="background:#e2e8f0; border-radius:6px; height:6px; overflow:hidden;">
                <div style="background:{{ $progressColor }}; height:100%; width:{{ $pct }}%; border-radius:6px; transition:width 0.3s;"></div>
              </div>
            </div>

            @if(!empty($o['items']) && count($o['items']) > 0)
              <div class="home-card-product-statuses" style="margin-top:10px; padding-top:10px; border-top:1px dashed #e2e8f0; display:flex; flex-direction:column; gap:6px;">
                <div style="font-size:0.7rem; font-weight:800; color:var(--text-muted, #64748b); text-transform:uppercase; letter-spacing:0.4px;">Product Dispatch Status</div>
                @foreach($o['items'] as $cardItem)
                  @php
                    $cRawName = $cardItem['rawProductName'] ?? $cardItem['productName'] ?? 'Unknown';
                    $cPName = trim(preg_replace('/\s*\((FG|SEMI|RAW|FINISHED|PM|PKG)\)$/i', '', $cRawName));
                    $cGName = ($cardItem['grade'] && $cardItem['grade'] !== 'NONE' && $cardItem['grade'] !== 'N/A') ? trim($cardItem['grade']) : '';
                    if ($cGName) {
                      $cPName = trim(preg_replace('/\s+' . preg_quote($cGName, '/') . '$/i', '', $cPName));
                    }
                    $cRawType = strtoupper((string)($cardItem['productType'] ?? 'FINISHED'));
                    $cTName = ($cRawType === 'FINISHED' || $cRawType === 'FG') ? 'FG' : ($cRawType === 'SEMI' ? 'SEMI' : ($cRawType === 'RAW' ? 'RAW' : ($cRawType === 'PACKAGING' ? 'PM' : $cRawType)));
                    $cTot = (float)($cardItem['quantity'] ?? 0);
                    $cDisp = (float)($cardItem['dispatchedQty'] ?? 0);
                    $cRem = (float)($cardItem['remainingQty'] ?? max(0, $cTot - $cDisp));
                    $cFmt = fn($val) => (floor($val) == $val ? number_format($val, 0) : number_format($val, 2)) . ' kg';
                    if ($cTot > 0 && $cRem <= 0.001) {
                      $cItemStLabel = 'DISPATCHED';
                      $cItemStBg = '#16a34a';
                    } elseif ($cDisp > 0.001) {
                      $cItemStLabel = 'PARTIAL DISPATCH';
                      $cItemStBg = '#f59e0b';
                    } else {
                      $cItemStLabel = 'NOT DISPATCHED';
                      $cItemStBg = '#ef4444';
                    }
                  @endphp
                  <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:5px 10px; font-size:0.8rem;">
                    <div style="display:flex; align-items:center; gap:5px; flex-wrap:wrap;">
                      <span style="font-weight:700; color:#111827;">{{ $cPName }}</span>
                      @if($cGName)
                        <strong style="font-weight:800; color:var(--primary, #D88A00);">{{ $cGName }}</strong>
                      @endif
                      <span style="color:#64748b; font-size:0.72rem; font-weight:700;">({{ $cTName }})</span>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                      <span style="font-size:0.75rem; color:#475569; font-weight:700;">
                        {{ $cFmt($cDisp) }} / {{ $cFmt($cTot) }}
                      </span>
                      <span class="badge product-dispatch-status-badge" style="background:{{ $cItemStBg }}; color:#ffffff !important; font-size:0.66rem; font-weight:800; padding:2px 8px; border-radius:4px; letter-spacing:0.3px; white-space:nowrap;">
                        {{ $cItemStLabel }}
                      </span>
                    </div>
                  </div>
                @endforeach
              </div>
            @endif
          </div>

          <!-- Expandable Products List Drawer -->
          <div id="home-acc-{{ $o['id'] }}" class="home-accordion-content" style="display:none; padding:1.2rem; border-top:1px solid #e2e8f0; background:#ffffff;">
            <!-- Key Details Bar -->
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px; margin-bottom:12px; padding:10px; background:#f8fafc; border-radius:8px; border:1px solid #e2e8f0;">
              <div style="background:rgba(2, 132, 199, 0.08); padding:8px 12px; border-radius:8px; border:1px solid rgba(2, 132, 199, 0.25);">
                <div style="font-size:0.72rem; color:#0284c7; text-transform:uppercase; font-weight:800; letter-spacing:0.3px;">Expected Delivery Date</div>
                <div style="font-size:1.05rem; font-weight:800; color:#0284c7; margin-top:2px;">{{ !empty($o['dueDate']) && $o['dueDate'] !== 'Not Specified' ? strtoupper($o['dueDate']) : 'NOT SPECIFIED' }}</div>
              </div>
              <div>
                <div style="font-size:0.72rem; color:var(--text-muted, #64748b); text-transform:uppercase; font-weight:600;">Sales By</div>
                <div style="font-size:0.95rem; font-weight:600; color:var(--text-main, #111827);">{{ $o['salesPerson'] ?? 'N/A' }}</div>
              </div>
              <div>
                <div style="font-size:0.72rem; color:var(--text-muted, #64748b); text-transform:uppercase; font-weight:600;">Order Date</div>
                <div style="font-size:0.95rem; font-weight:500; color:var(--text-main, #111827);">{{ \Carbon\Carbon::parse($o['date'])->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
              </div>
              <div>
                <div style="font-size:0.72rem; color:var(--text-muted, #64748b); text-transform:uppercase; font-weight:600;">Total Quantity</div>
                <div style="font-size:0.95rem; font-weight:700; color:var(--primary, #D88A00);">{{ number_format($totalQty, 2) }} kg</div>
              </div>
            </div>

            @if(!empty($o['items']) && count($o['items']) > 0)
              <div style="background:#ffffff; border-radius:8px; padding:12px; border:1px solid #e2e8f0; border-left:4px solid var(--primary, #D88A00); box-shadow:0 1px 4px rgba(0,0,0,0.03);">
                <div style="color:var(--text-muted, #64748b); font-size:0.75rem; text-transform:uppercase; margin-bottom:8px; font-weight:bold;">Order Items & Dispatch Status</div>
                @foreach($o['items'] as $item)
                  @php
                    $rawName = $item['rawProductName'] ?? $item['productName'] ?? 'Unknown';
                    $pName = trim(preg_replace('/\s*\((FG|SEMI|RAW|FINISHED|PM|PKG)\)$/i', '', $rawName));
                    $gName = ($item['grade'] && $item['grade'] !== 'NONE' && $item['grade'] !== 'N/A') ? trim($item['grade']) : '';
                    if ($gName) {
                      $pName = trim(preg_replace('/\s+' . preg_quote($gName, '/') . '$/i', '', $pName));
                    }
                    $rawType = strtoupper((string)($item['productType'] ?? 'FINISHED'));
                    $tName = ($rawType === 'FINISHED' || $rawType === 'FG') ? 'FG' : ($rawType === 'SEMI' ? 'SEMI' : ($rawType === 'RAW' ? 'RAW' : ($rawType === 'PACKAGING' ? 'PM' : $rawType)));
                    $tot = (float)($item['quantity'] ?? 0);
                    $disp = (float)($item['dispatchedQty'] ?? 0);
                    $rem = (float)($item['remainingQty'] ?? 0);
                    $fmtQty = fn($val) => (floor($val) == $val ? number_format($val, 0) : number_format($val, 2)) . ' kg';
                    if ($tot > 0 && $rem <= 0.001) {
                      $itemStLabel = 'DISPATCHED';
                      $itemStBg = '#16a34a';
                    } elseif ($disp > 0.001) {
                      $itemStLabel = 'PARTIAL DISPATCH';
                      $itemStBg = '#f59e0b';
                    } else {
                      $itemStLabel = 'NOT DISPATCHED';
                      $itemStBg = '#ef4444';
                    }
                  @endphp
                  <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid #f1f5f9; font-size:0.88rem; flex-wrap:wrap; gap:12px;">
                    <div style="flex:1; min-width:200px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                      <span style="font-weight:600; color:var(--text-main, #111827);">{{ $pName }}</span>
                      @if($gName)
                        <strong style="font-weight:800; color:var(--primary, #D88A00);">{{ $gName }}</strong>
                      @endif
                      <span style="color:var(--text-muted, #64748b); font-size:0.78rem; font-weight:700;">({{ $tName }})</span>
                      <span class="badge" style="background:{{ $itemStBg }}; color:#ffffff !important; font-size:0.65rem; font-weight:800; padding:2px 7px; border-radius:4px; letter-spacing:0.3px;">{{ $itemStLabel }}</span>
                    </div>
                    @php
                      $avail = (float)($item['availStock'] ?? 0);
                      if ($avail >= $rem && $rem > 0) {
                        $stockBadgeBg = 'rgba(22,163,74,0.12)';
                        $stockBadgeBorder = 'rgba(22,163,74,0.3)';
                        $stockBadgeColor = '#16a34a';
                      } elseif ($avail > 0) {
                        $stockBadgeBg = 'rgba(245,158,11,0.12)';
                        $stockBadgeBorder = 'rgba(245,158,11,0.3)';
                        $stockBadgeColor = '#d97706';
                      } else {
                        $stockBadgeBg = 'rgba(239,68,68,0.12)';
                        $stockBadgeBorder = 'rgba(239,68,68,0.3)';
                        $stockBadgeColor = '#dc2626';
                      }
                    @endphp
                    <div class="dispatch-item-badges" style="display:grid; grid-template-columns:120px 125px 125px 125px; gap:8px; align-items:center; flex-shrink:0;">
                      <span style="background:#f1f5f9; padding:4px 8px; border-radius:6px; border:1px solid #e2e8f0; font-weight:600; color:#1e293b; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                        <span style="color:#64748b; font-size:0.72rem; font-weight:700;">ORDER:</span>
                        <strong style="color:var(--primary, #D88A00);">{{ $fmtQty($tot) }}</strong>
                      </span>
                      <span style="background:rgba(22,163,74,0.12); padding:4px 8px; border-radius:6px; border:1px solid rgba(22,163,74,0.3); font-weight:700; color:#16a34a; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                        <span style="font-size:0.72rem;">DISPATCHED:</span>
                        <strong>{{ $fmtQty($disp) }}</strong>
                      </span>
                      <span style="background:rgba(239,68,68,0.12); padding:4px 8px; border-radius:6px; border:1px solid rgba(239,68,68,0.3); font-weight:700; color:#ef4444; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                        <span style="font-size:0.72rem;">PENDING:</span>
                        <strong>{{ $fmtQty($rem) }}</strong>
                      </span>
                      <span style="background:{{ $stockBadgeBg }}; padding:4px 8px; border-radius:6px; border:1px solid {{ $stockBadgeBorder }}; font-weight:700; color:{{ $stockBadgeColor }}; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                        <span style="font-size:0.72rem;">STOCK:</span>
                        <strong>{{ $fmtQty($avail) }}</strong>
                      </span>
                    </div>
                  </div>
                @endforeach
              </div>
            @else
              <div style="font-size:0.8rem; color:var(--text-muted);">No items details found for this order.</div>
            @endif

            <div style="display:flex; gap:10px; margin-top:12px; justify-content:flex-end; flex-wrap:wrap;">
              <a class="btn btn-sm btn-secondary" href="{{ $homePdfUrl }}" target="_blank" onclick="event.stopPropagation();" style="width:auto; padding:0.4rem 1rem; font-size:0.8rem; text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
                📄 Download PDF
              </a>
              <a class="btn btn-sm" href="{{ $dispatchActionUrl }}?order_id={{ $o['id'] }}" onclick="localStorage.setItem('auto_dispatch_id', '{{ $o['id'] }}');" style="width:auto; padding:0.4rem 1rem; font-size:0.8rem; text-decoration:none;">
                📦 Open in Dispatch Action &rarr;
              </a>
            </div>
          </div>
        </div>
      @empty
        <div class="card" style="padding:2.5rem; text-align:center; color:var(--text-muted); border-radius:12px;">
          <div style="font-size:1.8rem; margin-bottom:6px;">✨</div>
          <div style="font-weight:600; font-size:1rem; color:var(--text-main);">No pending dispatches found.</div>
          <div style="font-size:0.82rem; margin-top:4px;">All scheduled orders are up to date!</div>
        </div>
      @endforelse
    @else
      @forelse($completedOrdersList as $o)
        @php
          $compItemsSearch = collect($o['items'] ?? [])->map(function($it) {
              return ($it['rawProductName'] ?? '') . ' ' . ($it['productName'] ?? '') . ' ' . ($it['grade'] ?? '') . ' ' . ($it['productType'] ?? '') . ' ' . ($it['itemDispatchStatus'] ?? '');
          })->implode(' ');
          $compSearchTokens = strtolower(implode(' ', array_filter([
              $o['id'],
              '#' . $o['id'],
              $o['companyName'] ?? '',
              $o['transporterName'] ?? '',
              $o['salesPerson'] ?? '',
              $o['dueDate'] ?? '',
              $o['rawDueDate'] ?? '',
              $o['notes'] ?? '',
              $o['lrTypeLabel'] ?? '',
              'COMPLETED',
              'DISPATCHED',
              $compItemsSearch
          ])));
          $compPdfUrl = !empty($o['latestDispatchLogId'])
              ? url($roleSlug . '/dispatch/pdf/' . $o['latestDispatchLogId'])
              : url($roleSlug . '/order/pdf/' . $o['id']);
        @endphp
        <div class="card dispatch-order-card dispatch-home-order-card dispatch-completed-card" data-order-id="{{ $o['id'] }}" data-search="{{ $compSearchTokens }}" style="border-left: 4px solid var(--secondary, #16a34a); background:#ffffff; margin-bottom: 0; padding:0; overflow:hidden; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 2px 10px rgba(0,0,0,0.04);">
          <div onclick="toggleHomeAccordion('home-acc-comp-{{ $o['id'] }}', this)" style="cursor:pointer; padding:1.1rem; user-select:none;">
            <div class="flex-between mb-1" style="align-items:flex-start; gap:10px;">
              <div>
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                  <span style="font-weight:bold; font-size:1.1rem; color:var(--text-main, #111827);">Order #{{ strtoupper((string)$o['id']) }}</span>
                  <span class="badge badge-done" style="font-size:0.7rem; padding:4px 8px; background:#16a34a; color:#fff; font-weight:700;">COMPLETED</span>
                </div>
                <!-- Expected Delivery Date & Sales Person Highlights -->
                <div style="font-size:0.83rem; color:var(--text-muted); margin-top:6px; display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                  <span class="highlight-expected-delivery">
                    EXPECTED DELIVERY DATE: {{ !empty($o['dueDate']) && $o['dueDate'] !== 'Not Specified' ? strtoupper($o['dueDate']) : 'NOT SPECIFIED' }}
                  </span>
                  <span>•</span>
                  <span><strong>Sales By:</strong> <span style="color:var(--primary, #D88A00); font-weight:600;">{{ $o['salesPerson'] ?? 'N/A' }}</span></span>
                </div>
              </div>
              <div style="display:flex; align-items:center; gap:10px;">
                <a class="btn btn-sm btn-secondary" href="{{ $compPdfUrl }}" target="_blank" onclick="event.stopPropagation();" style="width:auto; padding:4px 10px; font-size:0.76rem; text-decoration:none; white-space:nowrap;">
                  📄 PDF
                </a>
                <div class="acc-chevron" style="transition:transform 0.25s ease; color:var(--text-muted); display:flex; align-items:center;">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="6 9 12 15 18 9"></polyline>
                  </svg>
                </div>
              </div>
            </div>
            <div style="font-size:0.85rem; color:var(--text-muted); line-height:1.5;">
              <strong>Customer:</strong> {{ $o['companyName'] ?? 'N/A' }} <br>
              <strong>Transport:</strong> {{ $o['transporterName'] ?? 'N/A' }} <br>
              <strong>Date Closed:</strong> {{ \Carbon\Carbon::parse($o['date'])->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
              @if(!empty($o['lrTypeLabel']))
                <br><strong>LR Copy:</strong> <span class="badge" style="font-size:0.7rem; background:#fffbeb; color:#92400e !important; border:1px solid #f59e0b; padding:1px 7px; border-radius:4px; font-weight:800;">🚚 {{ $o['lrTypeLabel'] }}</span>
              @endif
              <br>
              @include('partials.sales_note_box', ['note' => $o['notes'] ?? '', 'label' => 'Sales Note', 'compact' => true, 'marginTop' => '8px'])
            </div>

            @if(!empty($o['items']) && count($o['items']) > 0)
              <div class="home-card-product-statuses" style="margin-top:10px; padding-top:10px; border-top:1px dashed #e2e8f0; display:flex; flex-direction:column; gap:6px;">
                <div style="font-size:0.7rem; font-weight:800; color:var(--text-muted, #64748b); text-transform:uppercase; letter-spacing:0.4px;">Product Dispatch Status</div>
                @foreach($o['items'] as $cardItem)
                  @php
                    $cRawName = $cardItem['rawProductName'] ?? $cardItem['productName'] ?? 'Unknown';
                    $cPName = trim(preg_replace('/\s*\((FG|SEMI|RAW|FINISHED|PM|PKG)\)$/i', '', $cRawName));
                    $cGName = ($cardItem['grade'] && $cardItem['grade'] !== 'NONE' && $cardItem['grade'] !== 'N/A') ? trim($cardItem['grade']) : '';
                    if ($cGName) {
                      $cPName = trim(preg_replace('/\s+' . preg_quote($cGName, '/') . '$/i', '', $cPName));
                    }
                    $cRawType = strtoupper((string)($cardItem['productType'] ?? 'FINISHED'));
                    $cTName = ($cRawType === 'FINISHED' || $cRawType === 'FG') ? 'FG' : ($cRawType === 'SEMI' ? 'SEMI' : ($cRawType === 'RAW' ? 'RAW' : ($cRawType === 'PACKAGING' ? 'PM' : $cRawType)));
                    $cTot = (float)($cardItem['quantity'] ?? 0);
                    $cDisp = (float)($cardItem['dispatchedQty'] ?? 0);
                    $cRem = (float)($cardItem['remainingQty'] ?? max(0, $cTot - $cDisp));
                    $cFmt = fn($val) => (floor($val) == $val ? number_format($val, 0) : number_format($val, 2)) . ' kg';
                    if ($cTot > 0 && $cRem <= 0.001) {
                      $cItemStLabel = 'DISPATCHED';
                      $cItemStBg = '#16a34a';
                    } elseif ($cDisp > 0.001) {
                      $cItemStLabel = 'PARTIAL DISPATCH';
                      $cItemStBg = '#f59e0b';
                    } else {
                      $cItemStLabel = 'NOT DISPATCHED';
                      $cItemStBg = '#ef4444';
                    }
                  @endphp
                  <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:5px 10px; font-size:0.8rem;">
                    <div style="display:flex; align-items:center; gap:5px; flex-wrap:wrap;">
                      <span style="font-weight:700; color:#111827;">{{ $cPName }}</span>
                      @if($cGName)
                        <strong style="font-weight:800; color:var(--primary, #D88A00);">{{ $cGName }}</strong>
                      @endif
                      <span style="color:#64748b; font-size:0.72rem; font-weight:700;">({{ $cTName }})</span>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                      <span style="font-size:0.75rem; color:#475569; font-weight:700;">
                        {{ $cFmt($cDisp) }} / {{ $cFmt($cTot) }}
                      </span>
                      <span class="badge product-dispatch-status-badge" style="background:{{ $cItemStBg }}; color:#ffffff !important; font-size:0.66rem; font-weight:800; padding:2px 8px; border-radius:4px; letter-spacing:0.3px; white-space:nowrap;">
                        {{ $cItemStLabel }}
                      </span>
                    </div>
                  </div>
                @endforeach
              </div>
            @endif
          </div>

          <div id="home-acc-comp-{{ $o['id'] }}" class="home-accordion-content" style="display:none; padding:1.2rem; border-top:1px solid #e2e8f0; background:#ffffff;">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px; margin-bottom:12px; padding:10px; background:#f8fafc; border-radius:8px; border:1px solid #e2e8f0;">
              <div style="background:rgba(2, 132, 199, 0.08); padding:8px 12px; border-radius:8px; border:1px solid rgba(2, 132, 199, 0.25);">
                <div style="font-size:0.72rem; color:#0284c7; text-transform:uppercase; font-weight:800; letter-spacing:0.3px;">Expected Delivery Date</div>
                <div style="font-size:1.05rem; font-weight:800; color:#0284c7; margin-top:2px;">{{ !empty($o['dueDate']) && $o['dueDate'] !== 'Not Specified' ? strtoupper($o['dueDate']) : 'NOT SPECIFIED' }}</div>
              </div>
              <div>
                <div style="font-size:0.72rem; color:var(--text-muted); text-transform:uppercase; font-weight:600;">Sales By</div>
                <div style="font-size:0.95rem; font-weight:600; color:var(--primary, #D88A00);">{{ $o['salesPerson'] ?? 'N/A' }}</div>
              </div>
              <div>
                <div style="font-size:0.72rem; color:var(--text-muted); text-transform:uppercase; font-weight:600;">Order Date</div>
                <div style="font-size:0.95rem; font-weight:500; color:var(--text-main, #111827);">{{ \Carbon\Carbon::parse($o['date'])->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
              </div>
            </div>

            @if(!empty($o['items']) && count($o['items']) > 0)
              <div style="background:#ffffff; border-radius:8px; padding:12px; border:1px solid #e2e8f0; border-left:4px solid var(--secondary, #16a34a); box-shadow:0 1px 4px rgba(0,0,0,0.03);">
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; margin-bottom:8px; font-weight:bold;">Order Items Summary</div>
                @foreach($o['items'] as $item)
                  @php
                    $rawName = $item['rawProductName'] ?? $item['productName'] ?? 'Unknown';
                    $pName = trim(preg_replace('/\s*\((FG|SEMI|RAW|FINISHED|PM|PKG)\)$/i', '', $rawName));
                    $gName = ($item['grade'] && $item['grade'] !== 'NONE' && $item['grade'] !== 'N/A') ? trim($item['grade']) : '';
                    if ($gName) {
                      $pName = trim(preg_replace('/\s+' . preg_quote($gName, '/') . '$/i', '', $pName));
                    }
                    $rawType = strtoupper((string)($item['productType'] ?? 'FINISHED'));
                    $tName = ($rawType === 'FINISHED' || $rawType === 'FG') ? 'FG' : ($rawType === 'SEMI' ? 'SEMI' : ($rawType === 'RAW' ? 'RAW' : ($rawType === 'PACKAGING' ? 'PM' : $rawType)));
                    $tot = (float)($item['quantity'] ?? 0);
                    $disp = (float)($item['dispatchedQty'] ?? 0);
                    $rem = (float)($item['remainingQty'] ?? 0);
                    $rate = (float)($item['price'] ?? $item['rate'] ?? 0);
                    $fmtQty = fn($val) => (floor($val) == $val ? number_format($val, 0) : number_format($val, 2)) . ' kg';
                    $fmtRate = fn($val) => '₹' . (floor($val) == $val ? number_format($val, 0) : number_format($val, 2));
                    if ($tot > 0 && $rem <= 0.001) {
                      $compItemStLabel = 'DISPATCHED';
                      $compItemStBg = '#16a34a';
                    } elseif ($disp > 0.001) {
                      $compItemStLabel = 'PARTIAL DISPATCH';
                      $compItemStBg = '#f59e0b';
                    } else {
                      $compItemStLabel = 'NOT DISPATCHED';
                      $compItemStBg = '#ef4444';
                    }
                  @endphp
                  <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid #f1f5f9; font-size:0.88rem; flex-wrap:wrap; gap:12px;">
                    <div style="flex:1; min-width:200px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                      <span style="font-weight:600; color:var(--text-main, #111827);">{{ $pName }}</span>
                      @if($gName)
                        <strong style="font-weight:800; color:var(--primary, #D88A00);">{{ $gName }}</strong>
                      @endif
                      <span style="color:var(--text-muted, #64748b); font-size:0.78rem; font-weight:700;">({{ $tName }})</span>
                      <span class="badge" style="background:{{ $compItemStBg }}; color:#ffffff !important; font-size:0.65rem; font-weight:800; padding:2px 7px; border-radius:4px; letter-spacing:0.3px;">{{ $compItemStLabel }}</span>
                    </div>
                    <div class="dispatch-item-badges" style="display:grid; grid-template-columns:{{ $showRate ? '130px 140px 140px 120px' : '130px 140px 140px' }}; gap:8px; align-items:center; flex-shrink:0;">
                      <span style="background:#f1f5f9; padding:4px 8px; border-radius:6px; border:1px solid #e2e8f0; font-weight:600; color:#1e293b; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                        <span style="color:#64748b; font-size:0.72rem; font-weight:700;">ORDER:</span>
                        <strong style="color:var(--primary, #D88A00);">{{ $fmtQty($tot) }}</strong>
                      </span>
                      <span style="background:rgba(22,163,74,0.12); padding:4px 8px; border-radius:6px; border:1px solid rgba(22,163,74,0.3); font-weight:700; color:#16a34a; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                        <span style="font-size:0.72rem;">DISPATCHED:</span>
                        <strong>{{ $fmtQty($disp) }}</strong>
                      </span>
                      <span style="background:rgba(239,68,68,0.12); padding:4px 8px; border-radius:6px; border:1px solid rgba(239,68,68,0.3); font-weight:700; color:#ef4444; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                        <span style="font-size:0.72rem;">PENDING:</span>
                        <strong>{{ $fmtQty($rem) }}</strong>
                      </span>
                      @if($showRate)
                      <span style="background:rgba(59,130,246,0.12); padding:4px 8px; border-radius:6px; border:1px solid rgba(59,130,246,0.3); font-weight:700; color:#1d4ed8; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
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
        <div class="card" style="padding:2.5rem; text-align:center; color:var(--text-muted); border-radius:12px;">
          No completed dispatches found.
        </div>
      @endforelse
    @endif

    <!-- Empty Search State Container -->
    <div id="dispatch-orders-empty-search" style="display:none; padding:2.5rem 1.5rem; text-align:center; color:var(--text-muted); background:#ffffff; border:1.5px dashed #cbd5e1; border-radius:12px; margin-top:4px;">
      <div style="font-size:2rem; margin-bottom:8px;">🔍</div>
      <div style="font-weight:700; font-size:1.05rem; color:var(--text-main, #111827);">No orders matching your search</div>
      <div style="font-size:0.85rem; margin-top:4px; color:#64748b;">Try searching with a different order #, customer, transporter, or material name.</div>
      <button type="button" class="btn btn-sm" onclick="clearDispatchOrdersSearch()" style="margin-top:14px; width:auto; padding:0.45rem 1.2rem; display:inline-flex; align-items:center; gap:5px;">
        <span>✕</span> <span>Clear Search Filter</span>
      </button>
    </div>
  </div>
</div>

<!-- ========================================== -->
<!-- 2. STOCK QUANTITIES TAB CONTENT            -->
<!-- ========================================== -->
<div id="content-main-stock" style="{{ $mainTab === 'stock' ? 'display:block;' : 'display:none;' }}">
  <!-- Stock Sub-Tabs & Instant Search Filter -->
  <div class="card mb-2" style="background:rgba(255,255,255,0.02); border:1px solid var(--glass-border, rgba(255,255,255,0.06)); padding:1rem; border-radius:12px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
      <!-- Sub-tabs: All, Raw, Semi, Finished, Packaging -->
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <button type="button" class="stock-subtab-btn {{ $stockSubTab === 'all' ? 'active' : '' }}" onclick="filterStockStage('ALL', this)">
          <span>🌐 All</span>
          <span style="opacity:0.85;">({{ $totalStockItemsCount }})</span>
        </button>
        <button type="button" class="stock-subtab-btn {{ $stockSubTab === 'raw' ? 'active' : '' }}" onclick="filterStockStage('RAW', this)">
          <span>🌿 Raw Material</span>
          <span style="opacity:0.85;">({{ $rawList->count() }})</span>
        </button>
        <button type="button" class="stock-subtab-btn {{ $stockSubTab === 'semi' ? 'active' : '' }}" onclick="filterStockStage('SEMI', this)">
          <span>⚗️ Semi-Finished</span>
          <span style="opacity:0.85;">({{ $semiList->count() }})</span>
        </button>
        <button type="button" class="stock-subtab-btn {{ $stockSubTab === 'finished' ? 'active' : '' }}" onclick="filterStockStage('FINISHED', this)">
          <span>✅ FG (Finished)</span>
          <span style="opacity:0.85;">({{ $finishedList->count() }})</span>
        </button>
        <button type="button" class="stock-subtab-btn {{ $stockSubTab === 'packaging' ? 'active' : '' }}" onclick="filterStockStage('PACKAGING', this)">
          <span>📦 PM (Packaging)</span>
          <span style="opacity:0.85;">({{ $packagingList->count() }})</span>
        </button>
      </div>

      <!-- Live Search Box -->
      <div style="min-width:240px; flex:1; max-width:380px;">
        <input type="text" id="dispatch-stock-search" placeholder="🔍 Search product or grade..." oninput="filterStockList()" style="width:100%; padding:0.5rem 0.9rem; font-size:0.85rem; border-radius:8px; border:1px solid var(--border-soft, rgba(255,255,255,0.15)); background:var(--input-bg, rgba(255,255,255,0.05)); color:var(--text-main, #ffffff);">
      </div>
    </div>
  </div>

  <!-- Stock Items Grid -->
  <div id="dispatch-stock-container" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:12px;">
    @forelse($allStockList as $s)
      @php
        $stageBadgeColor = match($s->stage) {
          'RAW' => '#f59e0b',
          'SEMI' => '#3b82f6',
          'FINISHED' => '#10b981',
          'PACKAGING' => '#0284c7',
          default => '#8b5cf6',
        };
        $stageLabel = match($s->stage) {
          'RAW' => 'RAW',
          'SEMI' => 'SEMI',
          'FINISHED' => 'FG',
          'PACKAGING' => 'PM',
          default => $s->stage,
        };
        $hasGrade = !empty($s->grade) && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A']);
      @endphp
      <div class="stock-grid-card stock-item-card" data-stage="{{ $s->stage }}" data-name="{{ strtolower($s->name . ' ' . ($s->grade ?? '') . ' ' . $stageLabel) }}">
        <div>
          <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; margin-bottom:6px;">
            <span class="badge" style="background:{{ $stageBadgeColor }}; color:#ffffff; font-size:0.7rem; padding:2px 8px; border-radius:6px; font-weight:700;">
              {{ $stageLabel }}
            </span>
            @if($hasGrade)
              <span class="badge" style="background:rgba(255,255,255,0.08); color:var(--primary-light, #F4B400); font-size:0.72rem; border:1px solid rgba(255,255,255,0.12); padding:2px 6px; border-radius:4px; font-weight:700;">
                {{ $s->grade }}
              </span>
            @endif
          </div>
          <div style="font-weight:700; font-size:0.95rem; color:var(--text-main, #ffffff); line-height:1.3; margin-bottom:8px;">
            {{ $s->name }}
          </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:flex-end; padding-top:8px; border-top:1px solid rgba(255,255,255,0.06); margin-top:6px;">
          <span style="font-size:0.75rem; color:var(--text-muted);">Available Qty:</span>
          <div style="text-align:right;">
            <span style="font-size:1.15rem; font-weight:800; color:var(--primary, #D88A00);">
              {{ number_format((float)$s->quantity, 2) }}
            </span>
            <span style="font-size:0.75rem; color:var(--text-muted); font-weight:600; margin-left:2px;">
              {{ $s->unit ?? 'kg' }}
            </span>
          </div>
        </div>
      </div>
    @empty
      <div style="grid-column:1/-1; padding:3rem; text-align:center; color:var(--text-muted); background:rgba(255,255,255,0.02); border-radius:12px;">
        No stock quantities available.
      </div>
    @endforelse
  </div>

  <div id="dispatch-stock-empty" style="display:none; padding:3rem; text-align:center; color:var(--text-muted); background:rgba(255,255,255,0.02); border-radius:12px; margin-top:10px;">
    No stock items match your search or filter.
  </div>
</div>

<script>
  let activeStockStage = 'ALL';

  function switchMainTab(tab) {
    const ordersBtn = document.getElementById('tab-btn-orders');
    const stockBtn = document.getElementById('tab-btn-stock');
    const ordersContent = document.getElementById('content-main-orders');
    const stockContent = document.getElementById('content-main-stock');

    if (tab === 'stock') {
      ordersBtn.classList.remove('active');
      stockBtn.classList.add('active');
      ordersContent.style.display = 'none';
      stockContent.style.display = 'block';
    } else {
      stockBtn.classList.remove('active');
      ordersBtn.classList.add('active');
      stockContent.style.display = 'none';
      ordersContent.style.display = 'block';
    }

    // Update query param in browser history without reload
    const url = new URL(window.location);
    url.searchParams.set('main_tab', tab);
    window.history.replaceState({}, '', url);
  }

  function filterStockStage(stage, btnEl) {
    activeStockStage = stage;
    document.querySelectorAll('.stock-subtab-btn').forEach(btn => btn.classList.remove('active'));
    if (btnEl) btnEl.classList.add('active');
    filterStockList();
  }

  function filterStockList() {
    const searchInput = document.getElementById('dispatch-stock-search');
    const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
    const cards = document.querySelectorAll('.stock-item-card');
    let visibleCount = 0;

    cards.forEach(card => {
      const cardStage = card.getAttribute('data-stage') || '';
      const cardName = card.getAttribute('data-name') || '';

      const matchesStage = (activeStockStage === 'ALL' || cardStage === activeStockStage);
      const matchesSearch = (!query || cardName.includes(query));

      if (matchesStage && matchesSearch) {
        card.style.display = 'flex';
        visibleCount++;
      } else {
        card.style.display = 'none';
      }
    });

    const emptyBox = document.getElementById('dispatch-stock-empty');
    if (emptyBox) {
      emptyBox.style.display = visibleCount === 0 ? 'block' : 'none';
    }
  }

  function toggleHomeAccordion(contentId, headerEl) {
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

  function filterDispatchOrders(query) {
    const input = document.getElementById('dispatch-orders-search');
    const clearBtn = document.getElementById('dispatch-orders-search-clear');
    const feedback = document.getElementById('dispatch-orders-search-feedback');
    const countEl = document.getElementById('dispatch-orders-match-count');
    const emptyState = document.getElementById('dispatch-orders-empty-search');
    const hiddenQ = document.getElementById('hidden-dispatch-filter-q');
    const cards = document.querySelectorAll('.dispatch-home-order-card');

    const q = (query || '').toLowerCase().trim();

    if (clearBtn) {
      clearBtn.style.display = q ? 'block' : 'none';
    }
    if (hiddenQ) {
      hiddenQ.value = query || '';
    }

    // Update query param in browser history without full page reload
    try {
      const url = new URL(window.location);
      if (q) {
        url.searchParams.set('q', query);
      } else {
        url.searchParams.delete('q');
      }
      window.history.replaceState({}, '', url);
    } catch(e) {}

    const tokens = q ? q.split(/\s+/).filter(Boolean) : [];
    let visibleCount = 0;
    const totalCards = cards.length;

    cards.forEach(card => {
      if (!tokens.length) {
        card.style.display = 'block';
        visibleCount++;
        return;
      }

      const searchData = card.getAttribute('data-search') || '';
      const matchesAll = tokens.every(token => searchData.includes(token));
      if (matchesAll) {
        card.style.display = 'block';
        visibleCount++;
      } else {
        card.style.display = 'none';
      }
    });

    if (feedback && countEl) {
      if (tokens.length > 0) {
        feedback.style.display = 'flex';
        countEl.textContent = `Showing ${visibleCount} of ${totalCards} orders matching "${query}"`;
      } else {
        feedback.style.display = 'none';
      }
    }

    if (emptyState) {
      emptyState.style.display = (tokens.length > 0 && visibleCount === 0 && totalCards > 0) ? 'block' : 'none';
    }
  }

  function clearDispatchOrdersSearch() {
    const input = document.getElementById('dispatch-orders-search');
    if (input) {
      input.value = '';
      input.focus();
    }
    filterDispatchOrders('');
  }

  document.addEventListener('DOMContentLoaded', () => {
    const searchInp = document.getElementById('dispatch-orders-search');
    if (searchInp && searchInp.value) {
      filterDispatchOrders(searchInp.value);
    }
  });
</script>
@endsection
