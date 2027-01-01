@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')

<div style="padding:0.25rem 0 1rem 0;">
  <div style="display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; margin-bottom:1.5rem;">
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
      <h2 style="margin:0;">📦 Live Stock Overview</h2>
      <span class="live-status-pill" id="sm-live-sync-indicator" title="Auto-refreshing stock data every 5 seconds" style="cursor:pointer; font-size:0.75rem; background:#ecfdf5; color:#047857; border:1px solid #a7f3d0; padding:3px 10px; border-radius:12px; font-weight:700; display:inline-flex; align-items:center; gap:5px;" onclick="fetchLiveStock(true)">
        <span style="display:inline-block; width:6px; height:6px; border-radius:50%; background:#10b981;"></span> Auto-Refresh ON (5s)
      </span>
      <button type="button" class="btn btn-sm btn-secondary" onclick="fetchLiveStock(true)" title="Refresh stock now" style="padding:0.25rem 0.65rem; font-size:0.75rem; font-weight:600; display:inline-flex; align-items:center; gap:5px; border-radius:5px; height:26px; line-height:1; cursor:pointer;">
        <svg id="sm-refresh-spin-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M23 4v6h-6"></path><path d="M1 20v-6h6"></path><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
        Refresh Now
      </button>
    </div>
    <div style="display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap;">
      <button class="btn btn-secondary" onclick="adminExportStockCsv()" style="width:auto; padding:0.65rem 1.2rem; background:#10b981 !important; color:#ffffff !important; border-color:#059669 !important; font-weight:700 !important; display:inline-flex; align-items:center; gap:6px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
        Export CSV
      </button>
      <button class="btn btn-secondary" onclick="adminExportStockPdf()" style="width:auto; padding:0.65rem 1.2rem; border-color:#DDCFAF !important;">📄 Generate PDF Report</button>
    </div>
  </div>

  @php
    $typeFilter = request('type') ? strtoupper(request('type')) : null;

    $sortStockByLow = function($collection) {
        return $collection->unique(fn($s) => ($s->productId ?? $s->product_id ?? '') . '_' . ($s->grade ?? '') . '_' . ($s->stage ?? ''))
            ->sort(function($a, $b) {
            $alertA = (float) ($a->alert_limit ?? $a->threshold ?? 0);
            $qtyA = (float) ($a->quantity ?? 0);
            $isLowA = $alertA > 0 && $qtyA <= $alertA;
            $prioA = $isLowA ? 0 : 1;

            $alertB = (float) ($b->alert_limit ?? $b->threshold ?? 0);
            $qtyB = (float) ($b->quantity ?? 0);
            $isLowB = $alertB > 0 && $qtyB <= $alertB;
            $prioB = $isLowB ? 0 : 1;

            if ($prioA !== $prioB) {
                return $prioA <=> $prioB;
            }

            $cmp = strcasecmp(trim($a->name ?? ''), trim($b->name ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcasecmp(trim($a->grade ?? ''), trim($b->grade ?? ''));
        })->values();
    };

    $isStockItemLow = function($s) {
        $alert = (float) ($s->alert_limit ?? $s->threshold ?? 0);
        return $alert > 0 && (float)($s->quantity ?? 0) <= $alert;
    };

    $getStockAlertLimit = function($s) {
        return (float) ($s->alert_limit ?? $s->threshold ?? 0);
    };

    $rawItems       = $sortStockByLow(collect($pageData['allStock'])->where('stage', 'RAW'));
    $semiItems      = $sortStockByLow(collect($pageData['allStock'])->where('stage', 'SEMI'));
    $finishedItems  = $sortStockByLow(collect($pageData['allStock'])->filter(fn($s) => in_array($s->stage, ['FINISHED', 'FG'])));
    $packagingItems = $sortStockByLow(collect($pageData['allStock'])->filter(fn($s) => in_array($s->stage, ['PACKAGING', 'PKG', 'PM'])));
    $adminAllGrades = \App\Models\Grade::orderBy('id')->get();
  @endphp
  <script>
    const adminAllGrades = {!! json_encode($adminAllGrades) !!};
  </script>
  <style>
    @keyframes spinRefresh { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
    .is-spinning { animation: spinRefresh 0.8s linear infinite !important; }
    /* Low Stock Styling */
    tbody tr.low-stock-row,
    tbody tr.low-stock-row:hover,
    tbody tr.low-stock-row td,
    tbody tr.low-stock-row:hover td {
        background-color: #dc3545 !important;
        color: #ffffff !important;
    }
    
    tbody tr.low-stock-row td,
    tbody tr.low-stock-row td *,
    tbody tr.low-stock-row td span,
    tbody tr.low-stock-row td div,
    tbody tr.low-stock-row td strong,
    tbody tr.low-stock-row td a,
    tbody tr.low-stock-row td.location-col,
    tbody tr.low-stock-row button {
        color: #ffffff !important;
    }
    
    tbody tr.low-stock-row td.location-col {
        text-decoration: underline !important;
    }
    
    tbody tr.low-stock-row button.btn-icon svg {
        stroke: #ffffff !important;
        fill: none !important;
    }
    
    tbody tr.low-stock-row .btn.btn-sm {
        background-color: rgba(255, 255, 255, 0.25) !important;
        color: #ffffff !important;
        border-color: transparent !important;
    }
    
    tbody tr.low-stock-row .btn.btn-sm:hover {
        background-color: rgba(255, 255, 255, 0.4) !important;
    }

    .low-qty-badge {
        background: #991b1b !important;
        color: #ffffff !important;
        padding: 3px 8px !important;
        border-radius: 6px !important;
        font-weight: 800 !important;
        border: 1px solid rgba(255, 255, 255, 0.45) !important;
        display: inline-flex !important;
        align-items: center !important;
        gap: 4px !important;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2) !important;
    }

    /* Hide spin arrows on number inputs globally in this context */
    input[type=number].no-spinners::-webkit-outer-spin-button,
    input[type=number].no-spinners::-webkit-inner-spin-button {
      -webkit-appearance: none;
      margin: 0;
    }
    input[type=number].no-spinners {
      -moz-appearance: textfield;
    }
    
    /* Fix Select2 visibility inside white-orange-card and make it compact - single line product names */
    .select2-container .select2-selection--single .select2-selection__rendered {
        color: #333333 !important;
        font-weight: 600;
        font-size: 0.8rem;
        line-height: 1.6rem !important;
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
    }
    .select2-container--default .select2-selection--single {
        background-color: #f9fafb !important;
        border: 1px solid #d1d5db !important;
        height: 1.8rem !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 1.6rem !important;
    }
    .select2-dropdown {
        min-width: 100% !important;
        width: max-content !important;
        max-width: 92vw !important;
    }
    .select2-container--default .select2-results__option {
        white-space: nowrap !important;
        word-break: keep-all !important;
        overflow: visible !important;
    }
    .select2-results__options {
        overflow-x: auto !important;
    }
    /* Stock Table Uniform Column Alignment & Responsive Layout */
    .table-container table {
      width: 100% !important;
      min-width: 950px !important;
      table-layout: fixed !important;
      border-collapse: collapse !important;
    }
    .table-container table th,
    .table-container table td {
      padding: 0.65rem 0.5rem !important;
      vertical-align: middle !important;
      box-sizing: border-box !important;
    }
    .table-container table th:nth-child(1),
    .table-container table td:nth-child(1) {
      width: 44% !important;
      min-width: 380px !important;
      max-width: 0 !important;
      text-align: left !important;
      padding-left: 0.75rem !important;
      padding-right: 0.75rem !important;
      word-wrap: break-word !important;
      overflow-wrap: break-word !important;
    }
    .table-container table th:nth-child(2),
    .table-container table td:nth-child(2) {
      width: 14% !important;
      min-width: 105px !important;
      text-align: right !important;
      white-space: nowrap !important;
      padding-left: 0.5rem !important;
      padding-right: 0.75rem !important;
    }
    .table-container table th:nth-child(3),
    .table-container table td:nth-child(3) {
      width: 8% !important;
      min-width: 55px !important;
      text-align: left !important;
      padding-left: 0.5rem !important;
    }
    .table-container table th:nth-child(4),
    .table-container table td:nth-child(4) {
      width: 14% !important;
      min-width: 105px !important;
      text-align: right !important;
      white-space: nowrap !important;
      padding-right: 0.75rem !important;
    }
    .table-container table th:nth-child(5),
    .table-container table td:nth-child(5) {
      width: 20% !important;
      min-width: 165px !important;
      text-align: center !important;
      white-space: nowrap !important;
      padding: 0.65rem 0.5rem !important;
    }

    /* Prevent any text overlap in tables while keeping clean responsive flow */
    table td:first-child,
    table th:first-child {
      max-width: 0 !important;
      overflow: hidden !important;
    }
    .table-container table td:first-child > div,
    table td:first-child div {
      white-space: normal !important;
      word-break: break-word !important;
      overflow-wrap: break-word !important;
      line-height: 1.35 !important;
      max-width: 100% !important;
      display: block !important;
    }
    .table-container table td.location-col {
      cursor: pointer;
      white-space: nowrap !important;
      overflow: hidden !important;
      text-overflow: ellipsis !important;
    }

    /* Segmented Navigation & Low Stock Bar */
    .stock-nav-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      flex-wrap: wrap;
      margin-bottom: 1rem;
      width: 100%;
    }
    .stock-tabs-container {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 5px;
      background: var(--bg-hover, #f1f5f9);
      border: 1px solid var(--border-soft, #e2e8f0);
      border-radius: 12px;
      max-width: 100%;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      scrollbar-width: none;
      box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.03);
    }
    .stock-tabs-container::-webkit-scrollbar { display: none; }

    .stock-tab {
      display: inline-flex !important;
      align-items: center !important;
      gap: 7px !important;
      padding: 7px 15px !important;
      font-size: 0.82rem !important;
      font-weight: 700 !important;
      color: var(--text-secondary, #475569) !important;
      background: transparent !important;
      border-radius: 8px !important;
      text-decoration: none !important;
      white-space: nowrap !important;
      width: auto !important;
      flex: 0 0 auto !important;
      border: 1px solid transparent !important;
      cursor: pointer !important;
      transition: all 0.15s ease !important;
      user-select: none !important;
    }
    .stock-tab .stock-tab-label {
      color: inherit !important;
      font-weight: 700 !important;
      font-size: 0.85rem !important;
    }
    .stock-tab:hover {
      background: #ffffff !important;
      color: var(--text-main, #0f172a) !important;
      box-shadow: 0 1px 3px rgba(0,0,0,0.06) !important;
    }
    .stock-tab:hover .stock-tab-label {
      color: var(--text-main, #0f172a) !important;
    }
    .stock-tab .stock-tab-badge {
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      padding: 1px 7px !important;
      border-radius: 999px !important;
      font-size: 0.72rem !important;
      font-weight: 700 !important;
      background: #ffffff !important;
      color: #64748b !important;
      border: 1px solid #cbd5e1 !important;
      line-height: 1.25 !important;
    }

    /* Active Tab Themes - Explicit White Font & Label */
    .stock-tab.active,
    .stock-tab.active:hover,
    .stock-tab.active:focus,
    .stock-tab.active:visited {
      color: #ffffff !important;
    }
    .stock-tab.active .stock-tab-label,
    .stock-tab.active:hover .stock-tab-label,
    .stock-tab.active:focus .stock-tab-label,
    .stock-tab.active:visited .stock-tab-label {
      color: #ffffff !important;
    }
    .stock-tab.active .stock-tab-badge,
    .stock-tab.active:hover .stock-tab-badge {
      background: rgba(255, 255, 255, 0.25) !important;
      color: #ffffff !important;
      border-color: rgba(255, 255, 255, 0.35) !important;
    }
    .stock-tab.active.is-all,
    .stock-tab.active.is-all:hover,
    .stock-tab.active.is-all:focus {
      background: #1e293b !important;
      color: #ffffff !important;
      box-shadow: 0 2px 6px rgba(30, 41, 59, 0.35) !important;
    }
    .stock-tab.active.is-raw,
    .stock-tab.active.is-raw:hover,
    .stock-tab.active.is-raw:focus {
      background: #059669 !important;
      color: #ffffff !important;
      box-shadow: 0 2px 8px rgba(5, 150, 105, 0.35) !important;
    }
    .stock-tab.active.is-semi,
    .stock-tab.active.is-semi:hover,
    .stock-tab.active.is-semi:focus {
      background: #d97706 !important;
      color: #ffffff !important;
      box-shadow: 0 2px 8px rgba(217, 119, 6, 0.35) !important;
    }
    .stock-tab.active.is-fg,
    .stock-tab.active.is-fg:hover,
    .stock-tab.active.is-fg:focus {
      background: #2563eb !important;
      color: #ffffff !important;
      box-shadow: 0 2px 8px rgba(37, 99, 235, 0.4) !important;
    }
    .stock-tab.active.is-pkg,
    .stock-tab.active.is-pkg:hover,
    .stock-tab.active.is-pkg:focus {
      background: #0284c7 !important;
      color: #ffffff !important;
      box-shadow: 0 2px 8px rgba(2, 132, 199, 0.35) !important;
    }

    .stock-quick-actions {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .stock-low-toggle-btn {
      display: inline-flex !important;
      align-items: center !important;
      gap: 7px !important;
      padding: 0.55rem 1rem !important;
      font-size: 0.82rem !important;
      font-weight: 700 !important;
      border-radius: 8px !important;
      border: 1.5px solid #dc2626 !important;
      background: #ffffff !important;
      color: #dc2626 !important;
      cursor: pointer !important;
      width: auto !important;
      flex: 0 0 auto !important;
      white-space: nowrap !important;
      transition: all 0.15s ease !important;
      box-shadow: 0 1px 3px rgba(220, 38, 38, 0.08) !important;
      user-select: none !important;
    }
    .stock-low-toggle-btn:hover {
      background: #fef2f2 !important;
      border-color: #b91c1c !important;
      color: #b91c1c !important;
    }
    .stock-low-toggle-btn.is-active {
      background: #dc2626 !important;
      color: #ffffff !important;
      border-color: #b91c1c !important;
      box-shadow: 0 2px 8px rgba(220, 38, 38, 0.35) !important;
    }
    .stock-low-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: #dc2626;
      color: #ffffff;
      font-size: 0.7rem;
      font-weight: 800;
      padding: 1px 7px;
      border-radius: 999px;
      min-width: 18px;
    }
    .stock-low-toggle-btn.is-active .stock-low-badge {
      background: #ffffff;
      color: #dc2626;
    }
  </style>

  @php
    $activeSlugSeg = (request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1)) ?: 'stock_manager';
    $smSeg2 = (request()->segment(1) === 'public' ? request()->segment(3) : request()->segment(2));
    $isSmPanelUrl = in_array($smSeg2, ['stock-manager', 'stock_manager'], true);
    $stockTabsBaseUrl = $isSmPanelUrl
        ? url($activeSlugSeg . '/' . $smSeg2 . '/stock')
        : route($activeSlugSeg . '.stock');
  @endphp

  <!-- Modern Segmented Navigation & Filter Toolbar -->
  <div class="stock-nav-bar">
    <div class="stock-tabs-container">
      <a href="{{ $stockTabsBaseUrl }}" class="stock-tab {{ !$typeFilter ? 'active is-all' : '' }}">
        <span class="stock-tab-icon">🌐</span>
        <span class="stock-tab-label">ALL</span>
        <span class="stock-tab-badge">{{ count($pageData['allStock']) }}</span>
      </a>
      <a href="{{ $stockTabsBaseUrl }}?type=raw" class="stock-tab {{ $typeFilter === 'RAW' ? 'active is-raw' : '' }}">
        <span class="stock-tab-icon">🌿</span>
        <span class="stock-tab-label">RAW</span>
        <span class="stock-tab-badge">{{ $rawItems->count() }}</span>
      </a>
      <a href="{{ $stockTabsBaseUrl }}?type=semi" class="stock-tab {{ $typeFilter === 'SEMI' ? 'active is-semi' : '' }}">
        <span class="stock-tab-icon">⚗️</span>
        <span class="stock-tab-label">SEMI</span>
        <span class="stock-tab-badge">{{ $semiItems->count() }}</span>
      </a>
      <a href="{{ $stockTabsBaseUrl }}?type=finished" class="stock-tab {{ ($typeFilter === 'FINISHED' || $typeFilter === 'FG') ? 'active is-fg' : '' }}">
        <span class="stock-tab-icon">✅</span>
        <span class="stock-tab-label">FG</span>
        <span class="stock-tab-badge">{{ $finishedItems->count() }}</span>
      </a>
      <a href="{{ $stockTabsBaseUrl }}?type=packaging" class="stock-tab {{ ($typeFilter === 'PACKAGING' || $typeFilter === 'PKG' || $typeFilter === 'PM') ? 'active is-pkg' : '' }}">
        <span class="stock-tab-icon">📦</span>
        <span class="stock-tab-label">PM</span>
        <span class="stock-tab-badge">{{ $packagingItems->count() }}</span>
      </a>
    </div>

    @php
      $relevantForLow = match($typeFilter) {
        'RAW' => $rawItems,
        'SEMI' => $semiItems,
        'FINISHED', 'FG' => $finishedItems,
        'PACKAGING', 'PKG', 'PM' => $packagingItems,
        default => $rawItems->concat($semiItems)->concat($finishedItems)->concat($packagingItems)
      };
      $currentLowStockCount = $relevantForLow->filter($isStockItemLow)->count();
    @endphp

    <div class="stock-quick-actions">
      <!-- Low Stock Only Quick Filter Toggle -->
      <button type="button" id="toggle-low-stock-btn" onclick="toggleLowStockOnly()" class="stock-low-toggle-btn" title="Filter to only products that need replenishment">
        <span class="low-stock-icon">⚠</span>
        <span id="toggle-low-stock-label">Show Low Stock Only</span>
        @if($currentLowStockCount > 0)
          <span class="stock-low-badge" id="stock-low-badge-count">{{ $currentLowStockCount }}</span>
        @endif
      </button>
    </div>
  </div>

  <!-- Common Product Instant Search Bar -->
  <div class="card" style="padding:0.85rem 1.2rem; margin-bottom:1.5rem; background:var(--bg-card); border:1px solid var(--border-soft); border-radius:10px;">
    <div style="display:flex; align-items:center; gap:0.75rem;">
      <span style="font-size:1.1rem; color:var(--text-muted);">🔍</span>
      <input type="text" id="global-product-search" placeholder="Search product name across RAW, SEMI, FG, and PACKAGING stock..." oninput="onGlobalProductSearch(this.value)" style="width:100%; padding:0.6rem 0.9rem; border-radius:8px; font-size:0.9rem; border:1px solid var(--border-soft); background:var(--bg-hover); color:var(--text-main); outline:none;">
    </div>
  </div>

  @if(!$typeFilter || $typeFilter === 'RAW')
  <!-- RAW Stock -->
  <div class="card" style="padding:1.2rem; margin-bottom:1rem;">
    @php
      $rawLowCount = $rawItems->filter($isStockItemLow)->count();
    @endphp
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem; padding-bottom:0.75rem; border-bottom:1px solid var(--border-soft);">
      <div class="card-title" style="color:var(--primary-light); margin:0;">🌿 Raw Material Stock ({{ $rawItems->count() }} items)</div>
      @if($rawLowCount > 0)
        <div style="display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:0.78rem; font-weight:700; background:#dc2626; color:#ffffff; box-shadow:0 2px 6px rgba(220, 38, 38, 0.25);">
          <span>⚠</span>
          <span><strong>{{ $rawLowCount }}</strong> Low Stock Ranked on Top</span>
        </div>
      @endif
    </div>
    @if($rawItems->isEmpty())
      <p class="text-muted text-center">No raw stock recorded yet.</p>
    @else
    <div class="table-container">
      <table>
        <thead><tr><th>Product</th><th>Qty</th><th>Unit</th><th>min_qty</th><th>Location</th><th data-sortable="false">Action</th></tr></thead>
        <tbody id="raw-stock-tbody">
          @foreach($rawItems as $s)
          @php 
            $alertLimit = $getStockAlertLimit($s);
            $qty = (float) ($s->quantity ?? 0);
            $isLow = $isStockItemLow($s);
          @endphp
          <tr @if($isLow) class="low-stock-row" title="Low Stock! min_qty is {{ number_format($alertLimit, 2) }}" @endif>
            <td style="font-weight:400;">
              <div style="font-weight:normal; color:var(--text-color);" title="{{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_{{ $s->grade }}@endif (RAW)">
                {{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_<strong>{{ $s->grade }}</strong>@endif <span style='font-weight:bold;'>(RAW)</span>
              </div>
            </td>
            <td style="font-weight:bold;">
              @if($isLow)
                <span class="low-qty-badge"><span>⚠</span> {{ number_format($qty, 2) }}</span>
              @else
                <span style="color:var(--secondary);">{{ number_format($qty, 2) }}</span>
              @endif
            </td>
            <td>{{ $s->unit }}</td>
            <td style="font-weight:bold; color:var(--text-color);">
              {{ number_format($alertLimit, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit read-only-hide" data-grade="{{ $s->grade }}" data-name="{{ $s->name }}" onclick="adminSetLimit('{{ $s->productId }}', '{{ $s->stage }}', this.getAttribute('data-grade'), '{{ $alertLimit }}', this.getAttribute('data-name'))" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              @endif
            </td>
            <td class="location-col" data-product="{{ $s->productId }}" data-grade="{{ $s->grade }}" data-stage="RAW" data-qty="{{ $qty }}" style="cursor:pointer; text-decoration:underline; color:var(--primary-light);" onclick="showLocationBreakdown(this)">
              @if((float)($s->quantity ?? 0) <= 0)
                📍 <span style="font-size:0.75rem; color:#6b7280;">Not Set</span>
              @else
                📍 View Locations
              @endif
            </td>
            <td>
              @if(!empty($isReadOnly))
                <span style="font-size:0.75rem; color:var(--text-muted); font-style:italic;">View Only</span>
              @else
                <button type="button" class="btn-icon edit read-only-hide" data-grade="{{ $s->grade }}" data-name="{{ $s->name }}" data-qty="{{ $qty }}" onclick="adminAdjustStock('{{ $s->productId }}', '{{ $s->stage }}', this.getAttribute('data-grade'), this.getAttribute('data-name'), parseFloat(this.getAttribute('data-qty') || 0))" title="Adjust Stock">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
              @endif
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @endif
  </div>
  @endif

  @if(!$typeFilter || $typeFilter === 'SEMI')
  <!-- SEMI Stock -->
  <div class="card" style="padding:1.2rem; margin-bottom:1rem;">
    @php
      $semiLowCount = $semiItems->filter($isStockItemLow)->count();
    @endphp
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem; padding-bottom:0.75rem; border-bottom:1px solid var(--border-soft);">
      <div class="card-title" style="color:var(--warning); margin:0;">⚗️ Semi-Finished Stock ({{ $semiItems->count() }} items)</div>
      @if($semiLowCount > 0)
        <div style="display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:0.78rem; font-weight:700; background:#dc2626; color:#ffffff; box-shadow:0 2px 6px rgba(220, 38, 38, 0.25);">
          <span>⚠</span>
          <span><strong>{{ $semiLowCount }}</strong> Low Stock Ranked on Top</span>
        </div>
      @endif
    </div>
    @if($semiItems->isEmpty())
      <p class="text-muted text-center">No semi stock recorded yet.</p>
    @else
    <div class="table-container">
      <table>
        <thead><tr><th>Product</th><th>Qty</th><th>Unit</th><th>min_qty</th><th>Location</th><th data-sortable="false">Action</th></tr></thead>
        <tbody id="semi-stock-tbody">
          @foreach($semiItems as $s)
          @php 
            $alertLimit = $getStockAlertLimit($s);
            $qty = (float) ($s->quantity ?? 0);
            $isLow = $isStockItemLow($s);
          @endphp
          <tr @if($isLow) class="low-stock-row" title="Low Stock! min_qty is {{ number_format($alertLimit, 2) }}" @endif>
            <td style="font-weight:400;">
              <div style="font-weight:normal; color:var(--text-color);" title="{{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_{{ $s->grade }}@endif (SEMI)">
                {{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_<strong>{{ $s->grade }}</strong>@endif <span style='font-weight:bold;'>(SEMI)</span>
              </div>
            </td>
            <td style="font-weight:bold;">
              @if($isLow)
                <span class="low-qty-badge"><span>⚠</span> {{ number_format($qty, 2) }}</span>
              @else
                <span style="color:var(--warning);">{{ number_format($qty, 2) }}</span>
              @endif
            </td>
            <td>{{ $s->unit }}</td>
            <td style="font-weight:bold; color:var(--text-color);">
              {{ number_format($alertLimit, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit read-only-hide" data-grade="{{ $s->grade }}" data-name="{{ $s->name }}" onclick="adminSetLimit('{{ $s->productId }}', '{{ $s->stage }}', this.getAttribute('data-grade'), '{{ $alertLimit }}', this.getAttribute('data-name'))" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              @endif
            </td>
            <td class="location-col" data-product="{{ $s->productId }}" data-grade="{{ $s->grade }}" data-stage="SEMI" data-qty="{{ $qty }}" style="cursor:pointer; text-decoration:underline; color:var(--primary-light);" onclick="showLocationBreakdown(this)">
              @if((float)($s->quantity ?? 0) <= 0)
                📍 <span style="font-size:0.75rem; color:#6b7280;">Not Set</span>
              @else
                📍 View Locations
              @endif
            </td>
            <td>
              @if(!empty($isReadOnly))
                <span style="font-size:0.75rem; color:var(--text-muted); font-style:italic;">View Only</span>
              @else
                <button type="button" class="btn-icon edit read-only-hide" data-grade="{{ $s->grade }}" data-name="{{ $s->name }}" data-qty="{{ $qty }}" onclick="adminAdjustStock('{{ $s->productId }}', '{{ $s->stage }}', this.getAttribute('data-grade'), this.getAttribute('data-name'), parseFloat(this.getAttribute('data-qty') || 0))" title="Adjust Stock">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
              @endif
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @endif
  </div>
  @endif

  @if(!$typeFilter || $typeFilter === 'FINISHED' || $typeFilter === 'FG')
  <!-- Finished Stock -->
  <div class="card" style="padding:1.2rem;">
    @php
      $finishedLowCount = $finishedItems->filter($isStockItemLow)->count();
    @endphp
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem; padding-bottom:0.75rem; border-bottom:1px solid var(--border-soft);">
      <div class="card-title" style="color:var(--secondary); margin:0;">✅ FG Stock ({{ $finishedItems->count() }} items)</div>
      @if($finishedLowCount > 0)
        <div style="display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:0.78rem; font-weight:700; background:#dc2626; color:#ffffff; box-shadow:0 2px 6px rgba(220, 38, 38, 0.25);">
          <span>⚠</span>
          <span><strong>{{ $finishedLowCount }}</strong> Low Stock Ranked on Top</span>
        </div>
      @endif
    </div>
    @if($finishedItems->isEmpty())
      <p class="text-muted text-center">No finished stock recorded yet.</p>
    @else
    <div class="table-container">
      <table>
        <thead><tr><th>Product</th><th>Total Qty</th><th>Unit</th><th>min_qty</th><th>Location</th><th data-sortable="false">Action</th></tr></thead>
        <tbody id="finished-stock-tbody">
          @foreach($finishedItems as $s)
          @php 
            $alertLimit = $getStockAlertLimit($s);
            $qty = (float) ($s->quantity ?? 0);
            $isLow = $isStockItemLow($s);
          @endphp
          <tr @if($isLow) class="low-stock-row" title="Low Stock! min_qty is {{ number_format($alertLimit, 2) }}" @endif>
            <td style="font-weight:400;">
              <div style="font-weight:normal; color:var(--text-color);" title="{{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_{{ $s->grade }}@endif (FG)">
                {{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_<strong>{{ $s->grade }}</strong>@endif <span style="font-weight:bold;">(FG)</span>
              </div>
            </td>
            <td style="font-weight:bold;">
              @if($isLow)
                <span class="low-qty-badge"><span>⚠</span> {{ number_format($qty, 2) }}</span>
              @else
                <span style="color:var(--secondary);">{{ number_format($qty, 2) }}</span>
              @endif
            </td>
            <td>{{ $s->unit }}</td>
            <td style="font-weight:bold; color:var(--text-color);">
              {{ number_format($alertLimit, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit read-only-hide" data-grade="{{ $s->grade }}" data-name="{{ $s->name }}" onclick="adminSetLimit('{{ $s->productId }}', '{{ $s->stage }}', this.getAttribute('data-grade'), '{{ $alertLimit }}', this.getAttribute('data-name'))" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              @endif
            </td>
            <td class="location-col" data-product="{{ $s->productId }}" data-grade="{{ $s->grade }}" data-stage="FINISHED" data-qty="{{ $qty }}" style="cursor:pointer; text-decoration:underline; color:var(--primary-light);" onclick="showLocationBreakdown(this)">
              @if((float)($s->quantity ?? 0) <= 0)
                📍 <span style="font-size:0.75rem; color:#6b7280;">Not Set</span>
              @else
                📍 View Locations
              @endif
            </td>
            <td>
              @if(!empty($isReadOnly))
                <span style="font-size:0.75rem; color:var(--text-muted); font-style:italic;">View Only</span>
              @else
                <button type="button" class="btn-icon edit read-only-hide" data-grade="{{ $s->grade }}" data-name="{{ $s->name }}" data-qty="{{ $qty }}" onclick="adminAdjustStock('{{ $s->productId }}', '{{ $s->stage }}', this.getAttribute('data-grade'), this.getAttribute('data-name'), parseFloat(this.getAttribute('data-qty') || 0))" title="Adjust Stock">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
              @endif
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @endif
  </div>
  @endif

  @if(!$typeFilter || $typeFilter === 'PACKAGING' || $typeFilter === 'PKG' || $typeFilter === 'PM')
  <!-- PACKAGING Stock -->
  <div class="card" style="padding:1.2rem; margin-bottom:1rem;">
    @php
      $packagingLowCount = $packagingItems->filter($isStockItemLow)->count();
    @endphp
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem; padding-bottom:0.75rem; border-bottom:1px solid var(--border-soft);">
      <div class="card-title" style="color:#0284c7; margin:0;">📦 PM Stock (Packaging Material) ({{ $packagingItems->count() }} items)</div>
      @if($packagingLowCount > 0)
        <div style="display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:0.78rem; font-weight:700; background:#dc2626; color:#ffffff; box-shadow:0 2px 6px rgba(220, 38, 38, 0.25);">
          <span>⚠</span>
          <span><strong>{{ $packagingLowCount }}</strong> Low Stock Ranked on Top</span>
        </div>
      @endif
    </div>
    @if($packagingItems->isEmpty())
      <p class="text-muted text-center">No packaging stock recorded yet.</p>
    @else
    <div class="table-container">
      <table>
        <thead><tr><th>Product</th><th>Total Qty</th><th>Unit</th><th>min_qty</th><th>Location</th><th data-sortable="false">Action</th></tr></thead>
        <tbody id="packaging-stock-tbody">
          @foreach($packagingItems as $s)
          @php 
            $alertLimit = $getStockAlertLimit($s);
            $qty = (float) ($s->quantity ?? 0);
            $isLow = $isStockItemLow($s);
          @endphp
          <tr @if($isLow) class="low-stock-row" title="Low Stock! min_qty is {{ number_format($alertLimit, 2) }}" @endif>
            <td style="font-weight:400;">
              <div style="font-weight:normal; color:var(--text-color);" title="{{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_{{ $s->grade }}@endif (PM)">
                {{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_<strong>{{ $s->grade }}</strong>@endif <span style="font-weight:bold;">(PM)</span>
              </div>
            </td>
            <td style="font-weight:bold;">
              @if($isLow)
                <span class="low-qty-badge"><span>⚠</span> {{ number_format($qty, 2) }}</span>
              @else
                <span style="color:#0284c7;">{{ number_format($qty, 2) }}</span>
              @endif
            </td>
            <td>{{ $s->unit }}</td>
            <td style="font-weight:bold; color:var(--text-color);">
              {{ number_format($alertLimit, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit read-only-hide" data-grade="{{ $s->grade }}" data-name="{{ $s->name }}" onclick="adminSetLimit('{{ $s->productId }}', '{{ $s->stage }}', this.getAttribute('data-grade'), '{{ $alertLimit }}', this.getAttribute('data-name'))" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              @endif
            </td>
            <td class="location-col" data-product="{{ $s->productId }}" data-grade="{{ $s->grade }}" data-stage="PACKAGING" data-qty="{{ $qty }}" style="cursor:pointer; text-decoration:underline; color:var(--primary-light);" onclick="showLocationBreakdown(this)">
              @if((float)($s->quantity ?? 0) <= 0)
                📍 <span style="font-size:0.75rem; color:#6b7280;">Not Set</span>
              @else
                📍 View Locations
              @endif
            </td>
            <td>
              @if(!empty($isReadOnly))
                <span style="font-size:0.75rem; color:var(--text-muted); font-style:italic;">View Only</span>
              @else
                <button type="button" class="btn-icon edit read-only-hide" data-grade="{{ $s->grade }}" data-name="{{ $s->name }}" data-qty="{{ $qty }}" onclick="adminAdjustStock('{{ $s->productId }}', '{{ $s->stage }}', this.getAttribute('data-grade'), this.getAttribute('data-name'), parseFloat(this.getAttribute('data-qty') || 0))" title="Adjust Stock">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
              @endif
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @endif
  </div>
  @endif
</div>

<script>
window.isReadOnly = {{ !empty($isReadOnly) ? 'true' : 'false' }};
const csrfToken = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
const adminStockProducts = @json($pageData['allProducts']);
let adminCurrentStock = @json($pageData['allStock']);
const adminStockLogsByKey = @json($pageData['stockLogsByKey']);
let locationMappings = @json($pageData['locationMappings'] ?? (object)[]);

function buildLiveStockRenderSignature(stockList, mappings) {
  const itemsPart = (Array.isArray(stockList) ? stockList : []).map(s => [
    s.productId ?? s.product_id ?? '',
    s.stage ?? '',
    s.grade ?? '',
    s.name ?? '',
    s.unit ?? '',
    Number(s.quantity || 0).toFixed(4),
    Number(s.rate || 0).toFixed(2),
    Number((s.alert_limit !== null && s.alert_limit !== undefined) ? s.alert_limit : (s.threshold || 0)).toFixed(3),
  ].join('|')).join(';');
  const mapObj = mappings && typeof mappings === 'object' ? mappings : {};
  const mapPart = Object.keys(mapObj).sort().map(k => {
    const locs = mapObj[k] && typeof mapObj[k] === 'object' ? mapObj[k] : {};
    const vals = Object.keys(locs).sort().map(lk => `${lk}:${Number(locs[lk] || 0).toFixed(4)}`).join(',');
    return `${k}=${vals}`;
  }).join(';');
  return itemsPart + '||' + mapPart;
}
let lastLiveStockSignature = buildLiveStockRenderSignature(adminCurrentStock, locationMappings);

window.isStockItemAlreadyExists = function(productId, stage, grade) {
  const normStage = (stage === 'FG' ? 'FINISHED' : (stage === 'PKG' || stage === 'PM' ? 'PACKAGING' : stage));
  const normGrade = (!grade || ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL'].includes(String(grade).trim().toUpperCase())) ? 'NONE' : String(grade).trim().toUpperCase();
  
  return (adminCurrentStock || []).some(s => {
    if (String(s.productId) !== String(productId)) return false;
    const sStage = (s.stage === 'FG' ? 'FINISHED' : (s.stage === 'PKG' || s.stage === 'PM' ? 'PACKAGING' : s.stage));
    if (normStage !== 'ALL' && sStage !== normStage) return false;
    const sGrade = (!s.grade || ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL'].includes(String(s.grade).trim().toUpperCase())) ? 'NONE' : String(s.grade).trim().toUpperCase();
    return sGrade === normGrade;
  });
};

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;'
  }[char]));
}

function adminAddStock() {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Stock creation is disabled.', 'warning');
  }
  Swal.fire({
    title: 'Add Stock',
    html: `
      <div style="text-align:left;">
        <label style="font-size:0.82rem; font-weight:600; color:#6b7280;">Stock Type</label>
        <select id="add-stock-stage" onchange="onStockStageChange()" style="width:100%; padding:0.65rem; margin:0.35rem 0 0.85rem; border-radius:8px; background:#fff; border:1px solid #d1d5db; color:#333;">
          <option value="RAW">RAW</option>
          <option value="SEMI">SEMI</option>
          <option value="FINISHED">FINISHED</option>
          <option value="PACKAGING">PACKAGING</option>
        </select>

        <label style="font-size:0.82rem; font-weight:600; color:#6b7280;">Product</label>
        <select id="add-stock-product" onchange="onStockProductChange()" style="width:100%; padding:0.65rem; margin:0.35rem 0 0.85rem; border-radius:8px; background:#fff; border:1px solid #d1d5db; color:#333;">
          <!-- Populated dynamically -->
        </select>

        <label style="font-size:0.82rem; font-weight:600; color:#6b7280;">Grade</label>
        <div id="add-stock-grade-container">
          <!-- Populated dynamically -->
        </div>

        <label style="font-size:0.82rem; font-weight:600; color:#6b7280; margin-top:0.85rem; display:block;">Quantity</label>
        <input id="add-stock-qty" type="number" min="0.001" step="0.001" placeholder="e.g. 200" style="width:100%; padding:0.65rem; margin:0.35rem 0 0.85rem; border-radius:8px; background:#fff; border:1px solid #d1d5db; color:#333;">

        <label style="font-size:0.82rem; font-weight:600; color:#6b7280;">Note</label>
        <textarea id="add-stock-note" rows="2" placeholder="Optional details" style="width:100%; padding:0.65rem; margin-top:0.35rem; border-radius:8px; background:#fff; border:1px solid #d1d5db; color:#333; resize:vertical;"></textarea>
      </div>
    `,
    background: '#ffffff',
    color: '#333333',
    showCancelButton: true,
    confirmButtonText: 'Add Stock',
    confirmButtonColor: '#f59e0b',
    cancelButtonColor: '#9ca3af',
    didOpen: () => {
      window.onStockStageChange = function() {
        const stage = document.getElementById('add-stock-stage').value;
        const productSelect = document.getElementById('add-stock-product');
        const targetType = (stage === 'FG' ? 'FINISHED' : stage);
        const filteredProducts = adminStockProducts.filter(p => (p.type === targetType || (targetType === 'FINISHED' && p.type === 'FG')) && p.is_active);
        filteredProducts.sort((a, b) => (a.name || '').trim().localeCompare((b.name || '').trim(), undefined, { sensitivity: 'base' }));
        
        productSelect.innerHTML = filteredProducts.map(p => {
          let t = stage.toLowerCase() === 'finished' ? 'fg' : stage.toLowerCase();
          if (p.grades && p.grades.length > 0) {
            return p.grades.map(g => {
                let isDef = !g.name || ['NONE', 'N/A', 'NA', 'N / A'].includes(g.name.trim().toUpperCase());
                let gradeText = !isDef ? `_${escapeHtml(g.name)}` : '';
                return `<option value="${p.id}|${g.name}" data-unit="${escapeHtml(p.unit || 'kg')}">${escapeHtml(p.name)}${gradeText} (${t})</option>`;
            }).join('');
          } else {
            return `<option value="${p.id}|NONE" data-unit="${escapeHtml(p.unit || 'kg')}">${escapeHtml(p.name)} (${t})</option>`;
          }
        }).join('');
        
        onStockProductChange();
      };

      window.onStockProductChange = function() {
        const gradeContainer = document.getElementById('add-stock-grade-container');
        if (gradeContainer) {
            gradeContainer.innerHTML = '';
            gradeContainer.style.display = 'none';
        }
      };

      onStockStageChange();
    },
    preConfirm: () => {
      const val = document.getElementById('add-stock-product').value;
      const [productId, gradeVal] = val ? val.split('|') : ['', 'NONE'];
      const stage = document.getElementById('add-stock-stage').value;
      let grade = gradeVal || 'NONE';
      const quantity = parseFloat(document.getElementById('add-stock-qty').value);
      const reason = document.getElementById('add-stock-note').value.trim();

      if (!productId) {
        Swal.showValidationMessage('Please select a product.');
        return false;
      }
      if (isNaN(quantity) || quantity <= 0) {
        Swal.showValidationMessage('Please enter a quantity greater than 0.');
        return false;
      }
      return { product_id: productId, stage, grade, quantity, adjust_type: 'add', reason };
    }
  }).then(result => {
    if (!result.isConfirmed) return;
    fetch(window.baseUrl + '/' + window.userSlug + '/stock/adjust', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken
      },
      body: JSON.stringify(result.value)
    })
    .then(async r => {
      const data = await r.json().catch(() => null);
      if (!r.ok || !data) {
        if (r.status === 419) throw new Error('Session expired. Please refresh the page.');
        throw new Error(data?.message || data?.error || `Server returned status ${r.status}`);
      }
      return data;
    })
    .then(d => {
      if (d.success) {
        Swal.fire({
          icon: 'success',
          title: 'Stock Added!',
          text: d.message || 'Stock added successfully.',
          timer: 1000,
          showConfirmButton: false,
          background: '#ffffff',
          color: '#333333'
        });
        fetchLiveStock();
        setTimeout(() => location.reload(), 1000);
      } else {
        Swal.fire('Error', d.message || 'Could not add stock.', 'error');
      }
    })
    .catch(e => {
      Swal.fire('Error', 'Failed to communicate with server: ' + e.message, 'error');
    });
  });
}

async function adminAdjustStock(productId, stage, grade, productName = '', currentQty = 0) {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Stock adjustment is disabled.', 'warning');
  }
  const stageLabel = { RAW: '🌿 Raw', SEMI: '⚗️ Semi-Finished', FINISHED: '✅ FG', PACKAGING: '📦 PM' }[stage] || stage;
  const isDefGrade = !grade || ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'].includes(String(grade).trim().toUpperCase());
  const displayGrade = !isDefGrade ? ` &nbsp;·&nbsp; Grade: <strong style="color:#333;">${escapeHtml(grade)}</strong>` : '';

  let allLocations = window._swalAllLocations || [];
  if (!allLocations || allLocations.length === 0) {
    try {
      const locRes = await fetch(window.baseUrl + '/' + window.userSlug + '/api/locations');
      const locData = await locRes.json();
      if (locData.success) {
        allLocations = locData.locations;
        window._swalAllLocations = allLocations;
      }
    } catch (e) {
      console.error('Failed to load locations', e);
    }
  }

  if (!allLocations || allLocations.length === 0) {
    allLocations = [{ name: 'Main Warehouse' }];
  }

  const locMap = Object.assign({}, findLocationMap(productId, stage, grade));

  const namesSet = new Set();
  const allLocNames = [];
  (allLocations || []).forEach(l => {
    const n = (l.name || '').trim();
    if (n && !namesSet.has(n.toLowerCase())) {
      namesSet.add(n.toLowerCase());
      allLocNames.push(n);
    }
  });
  for (const k of Object.keys(locMap)) {
    const n = k.trim();
    if (n && !namesSet.has(n.toLowerCase())) {
      namesSet.add(n.toLowerCase());
      allLocNames.push(n);
    }
  }
  const getLocAvailForSort = (locName) => {
    const target = locName.trim().toLowerCase();
    for (const [k, v] of Object.entries(locMap)) {
      if (k.trim().toLowerCase() === target) {
        return parseFloat(v) || 0;
      }
    }
    return 0;
  };
  allLocNames.sort((a, b) => {
    const diff = getLocAvailForSort(b) - getLocAvailForSort(a);
    if (Math.abs(diff) > 0.000001) return diff;
    return a.localeCompare(b, undefined, { sensitivity: 'base' });
  });

  const totalCurrent = parseFloat(currentQty) || 0;
  window._swalProductId = productId;
  window._swalStage = stage;
  window._swalGrade = grade;
  window._swalCurrentQty = totalCurrent;

  let totalAvailInBreakdown = Object.values(locMap).reduce((s, v) => s + (parseFloat(v) || 0), 0);
  if (totalAvailInBreakdown <= 0.0001 && totalCurrent > 0 && allLocNames.length > 0) {
    locMap[allLocNames[0]] = totalCurrent;
  }

  Swal.fire({
    title: 'Adjust Stock',
    html: `
      <div style="text-align:left; font-size:0.9rem; margin-bottom:1rem; color:#6b7280; background:var(--bg-sidebar, #FFF8EA); border:1px solid var(--border-soft, #ECE4CF); border-radius:8px; padding:10px 12px;">
        <strong style="color:var(--primary); font-size:1.05rem;">${escapeHtml(productName)} (${stage})</strong><br>
        <span style="font-size:0.85rem;">${stageLabel}${displayGrade}</span>
        <div style="margin-top:4px; font-size:0.85rem; color:#333;">Total Current Stock: <strong id="swal-sm-total-badge" style="color:var(--secondary);">${totalCurrent.toFixed(2)} kg</strong></div>
      </div>

      <label style="display:block;text-align:left;font-size:0.82rem;font-weight:600;color:#6b7280;margin-bottom:0.35rem;">
        Adjustment Type
      </label>
      <select id="swal-sm-adj-type" onchange="onSwalSmAdjTypeChange()" style="
        width:100%; padding:0.65rem 0.8rem; border-radius:8px;
        background:#fff; border:1px solid #d1d5db; color:#333;
        font-size:0.95rem; margin-bottom:1rem; outline:none; font-weight:600;
      ">
        <option value="set">🎯 Set — Override to exact quantity</option>
        <option value="add" selected>➕ Add — Increase current stock</option>
        <option value="subtract">➖ Subtract — Decrease current stock</option>
      </select>

      <div style="margin-bottom:1rem;">
        <label id="swal-sm-loc-title" style="display:block; text-align:left; font-size:0.82rem; font-weight:700; color:#374151; margin-bottom:0.4rem; text-transform:uppercase;">
          Storage Locations &amp; Quantity (KG) *
        </label>
        <div style="border:1px solid #d1d5db; border-radius:8px; overflow:hidden; background:#ffffff; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
          <div style="background:#f9fafb; border-bottom:1px solid #e5e7eb; padding:0.45rem 0.8rem; display:flex; justify-content:space-between; align-items:center;">
            <span style="font-size:0.75rem; font-weight:700; color:#4b5563; text-transform:uppercase; letter-spacing:0.5px;">LOCATION NAME</span>
            <span style="font-size:0.75rem; font-weight:700; color:#4b5563; text-transform:uppercase; letter-spacing:0.5px; padding-right:1.2rem;">QTY</span>
          </div>
          <div id="swal-sm-locations-table" style="max-height:220px; overflow-y:auto; padding:0.35rem 0.5rem;">
            ${allLocNames.map(locName => {
              const key = locName.trim().toLowerCase();
              let avail = 0;
              for (const [k, v] of Object.entries(locMap)) {
                if (k.trim().toLowerCase() === key) {
                  avail = parseFloat(v) || 0;
                  break;
                }
              }
              return `
                <div class="swal-loc-row" style="display:flex; justify-content:space-between; align-items:center; padding:0.45rem 0.5rem; margin-bottom:0.25rem; border-radius:6px; transition:all 0.15s ease;">
                  <div style="text-align:left; flex:1; padding-right:10px;">
                    <div class="swal-loc-name" style="font-weight:700; font-size:0.88rem; color:#1f2937; letter-spacing:0.3px;">
                      ${escapeHtml(locName.toUpperCase())}
                    </div>
                    <div style="font-size:0.75rem; color:#6b7280; font-weight:500;">
                      Current: <strong style="color:#374151;">${avail.toFixed(2)} kg</strong>
                    </div>
                  </div>
                  <div>
                    <input type="number" min="0" step="0.001" class="form-control form-control-sm inner-qty-input no-spinners"
                      data-loc="${escapeHtml(locName)}"
                      data-avail="${avail}"
                      placeholder="0.00"
                      value=""
                      oninput="onSwalSmLocInput(this)"
                      onfocus="this.select(); onSwalSmLocFocus(this)"
                      onblur="onSwalSmLocBlur(this)"
                      style="width:90px; height:2.2rem; text-align:center; padding:0.2rem 0.4rem; font-size:0.95rem; font-weight:700; border:1.5px solid #d1d5db; border-radius:6px; background:#ffffff; color:#111827; outline:none; transition:all 0.15s ease;">
                  </div>
                </div>
              `;
            }).join('')}
          </div>
          <div style="background:#f9fafb; border-top:1px solid #e5e7eb; padding:0.45rem 0.8rem; display:flex; justify-content:space-between; align-items:center; font-size:0.82rem; font-weight:600;">
            <span style="color:#6b7280;">Total To Adjust: <strong id="swal-sm-entered-qty" style="color:#111827;">0.00 kg</strong></span>
            <span style="color:#6b7280;">Updated Total: <strong id="swal-sm-new-total" style="color:var(--primary, #d88a00);">${totalCurrent.toFixed(2)} kg</strong></span>
          </div>
        </div>
      </div>

      <label style="display:block;text-align:left;font-size:0.82rem;font-weight:600;color:#6b7280;margin-bottom:0.35rem;">
        Reason / Note <span style="font-weight:400;">(optional)</span>
      </label>
      <textarea id="swal-reason" rows="2" placeholder="e.g. Physical count correction, spillage, etc." style="
        width:100%; padding:0.65rem 0.8rem; border-radius:8px;
        background:#fff; border:1px solid #d1d5db; color:#333;
        font-size:0.9rem; resize:vertical; outline:none; box-sizing:border-box; margin-bottom:1.5rem;
      "></textarea>
    `,
    background: '#ffffff',
    color: '#333333',
    showCancelButton: true,
    confirmButtonText: 'Apply Adjustment',
    cancelButtonText: 'Cancel',
    confirmButtonColor: '#f59e0b',
    cancelButtonColor: '#9ca3af',
    focusConfirm: false,
    width: '600px',
    customClass: {
      popup: 'swal-stock-popup',
      confirmButton: 'swal-confirm-btn',
      cancelButton: 'swal-cancel-btn',
    },
    preConfirm: () => {
      const type = document.getElementById('swal-sm-adj-type').value;
      const reason = document.getElementById('swal-reason').value.trim();
      const locInputs = document.querySelectorAll('#swal-sm-locations-table .inner-qty-input');
      const splits = [];
      let totalQtyEntered = 0;
      let hasAnyChange = false;

      for (const inp of locInputs) {
        const loc = inp.getAttribute('data-loc');
        const avail = parseFloat(inp.getAttribute('data-avail') || 0);
        const rawVal = inp.value.trim();
        const val = parseFloat(rawVal) || 0;

        if (type === 'set') {
          splits.push({ location: loc, quantity: val });
          totalQtyEntered += val;
          if (rawVal !== '' && Math.abs(val - avail) > 0.0001) {
            hasAnyChange = true;
          }
        } else if (val > 0) {
          splits.push({ location: loc, quantity: val });
          totalQtyEntered += val;
          hasAnyChange = true;
        }
      }

      if (type === 'subtract') {
        const totalAvailAll = Math.max(
          Array.from(locInputs).reduce((s, el) => s + parseFloat(el.getAttribute('data-avail') || 0), 0),
          window._swalCurrentQty || 0
        );
        if (totalQtyEntered > totalAvailAll) {
          Swal.showValidationMessage(`⚠️ Cannot subtract ${totalQtyEntered.toFixed(2)} kg — only ${totalAvailAll.toFixed(2)} kg available in total.`);
          return false;
        }
      }

      if (type === 'set' && !hasAnyChange) {
        Swal.showValidationMessage('⚠️ No changes were made to any location quantity.');
        return false;
      }
      if (type !== 'set' && splits.length === 0) {
        Swal.showValidationMessage(`⚠️ Please enter a quantity to ${type} in at least one storage location.`);
        return false;
      }

      const firstMasterLoc = allLocNames.length > 0 ? allLocNames[0] : (splits[0]?.location || '');

      return {
        type,
        reason,
        splits,
        mainQty: totalQtyEntered,
        location: splits[0]?.location || firstMasterLoc
      };
    }
  }).then(result => {
    if (!result.isConfirmed) return;

    const { type, reason, splits, mainQty, location } = result.value;

    Swal.fire({
      title: 'Applying…',
      text: 'Updating stock record.',
      allowOutsideClick: false,
      background: '#ffffff',
      color: '#333333',
      didOpen: () => Swal.showLoading()
    });

    fetch(window.baseUrl + '/' + window.userSlug + '/stock/adjust', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken
      },
      body: JSON.stringify({
        product_id: productId,
        stage,
        grade,
        quantity: mainQty,
        adjust_type: type,
        location,
        reason,
        location_splits: splits
      })
    })
    .then(async r => {
      const data = await r.json().catch(() => null);
      if (!r.ok || !data) {
        if (r.status === 419) throw new Error('Session expired. Please refresh the page.');
        throw new Error(data?.message || data?.error || `Server returned status ${r.status}`);
      }
      return data;
    })
    .then(d => {
      if (d.success) {
        Swal.fire({
          icon: 'success',
          title: 'Stock Updated',
          text: d.message || 'Adjustment applied successfully.',
          background: '#ffffff',
          color: '#333333',
          confirmButtonColor: '#f59e0b',
          timer: 1500,
          showConfirmButton: false
        }).then(() => fetchLiveStock());
      } else {
        Swal.fire({
          icon: 'error',
          title: 'Failed',
          text: d.message || 'Something went wrong.',
          background: '#ffffff',
          color: '#333333',
          confirmButtonColor: '#f59e0b',
        });
      }
    })
    .catch(e => {
      Swal.fire({
        icon: 'error',
        title: 'Error',
        text: 'Failed to communicate with server: ' + e.message,
        background: '#ffffff',
        color: '#333333',
        confirmButtonColor: '#f59e0b',
      });
    });
  });
}

function onSwalSmLocFocus(input) {
  const row = input.closest('.swal-loc-row');
  if (row) {
    row.style.background = '#fffbeb';
    const nameEl = row.querySelector('.swal-loc-name');
    if (nameEl) nameEl.style.color = '#b45309';
  }
  input.style.borderColor = '#f59e0b';
  input.style.boxShadow = '0 0 0 3px rgba(245, 158, 11, 0.18)';
}

function onSwalSmLocBlur(input) {
  const row = input.closest('.swal-loc-row');
  const val = parseFloat(input.value) || 0;
  const avail = parseFloat(input.getAttribute('data-avail') || 0);
  const type = document.getElementById('swal-sm-adj-type')?.value || 'add';

  const isHighlighted = (type === 'set') ? (Math.abs(val - avail) > 0.0001) : (val > 0);

  if (row) {
    if (isHighlighted) {
      row.style.background = '#fffbeb';
      const nameEl = row.querySelector('.swal-loc-name');
      if (nameEl) nameEl.style.color = '#b45309';
      input.style.borderColor = '#f59e0b';
    } else {
      row.style.background = 'transparent';
      const nameEl = row.querySelector('.swal-loc-name');
      if (nameEl) nameEl.style.color = '#1f2937';
      input.style.borderColor = '#d1d5db';
    }
  }
  input.style.boxShadow = 'none';
}

function onSwalSmLocInput(input) {
  const row = input.closest('.swal-loc-row');
  const val = parseFloat(input.value) || 0;
  const avail = parseFloat(input.getAttribute('data-avail') || 0);
  const type = document.getElementById('swal-sm-adj-type')?.value || 'add';

  const isHighlighted = (type === 'set') ? (Math.abs(val - avail) > 0.0001) : (val > 0);

  if (row) {
    if (isHighlighted) {
      row.style.background = '#fffbeb';
      const nameEl = row.querySelector('.swal-loc-name');
      if (nameEl) nameEl.style.color = '#b45309';
      input.style.borderColor = '#f59e0b';
    } else {
      row.style.background = 'transparent';
      const nameEl = row.querySelector('.swal-loc-name');
      if (nameEl) nameEl.style.color = '#1f2937';
      input.style.borderColor = '#d1d5db';
    }
  }

  recalcSwalSmTotals();
}

function onSwalSmAdjTypeChange() {
  const type = document.getElementById('swal-sm-adj-type')?.value || 'add';
  const titleLabel = document.getElementById('swal-sm-loc-title');
  if (titleLabel) {
    if (type === 'set') {
      titleLabel.textContent = 'Storage Locations — Set Exact Quantity (KG) *';
    } else if (type === 'add') {
      titleLabel.textContent = 'Storage Locations — Quantity To Add (KG) *';
    } else {
      titleLabel.textContent = 'Storage Locations — Quantity To Subtract (KG) *';
    }
  }

  const inputs = document.querySelectorAll('#swal-sm-locations-table .inner-qty-input');
  inputs.forEach(inp => {
    const avail = parseFloat(inp.getAttribute('data-avail') || 0);
    if (type === 'set') {
      inp.value = avail > 0 ? avail : '';
    } else {
      inp.value = '';
    }
    onSwalSmLocBlur(inp);
  });

  recalcSwalSmTotals();
}

function recalcSwalSmTotals() {
  const typeSelect = document.getElementById('swal-sm-adj-type');
  const badge = document.getElementById('swal-sm-total-badge');
  const totalEnteredEl = document.getElementById('swal-sm-entered-qty');
  const newTotalEl = document.getElementById('swal-sm-new-total');
  if (!typeSelect) return;

  const type = typeSelect.value;
  const inputs = document.querySelectorAll('#swal-sm-locations-table .inner-qty-input');

  let inputsAvailSum = 0;
  inputs.forEach(inp => {
    inputsAvailSum += parseFloat(inp.getAttribute('data-avail') || 0);
  });
  const fallbackQty = (window._swalCurrentQty !== undefined) ? window._swalCurrentQty : 0;
  const totalExistingAvail = Math.max(inputsAvailSum, fallbackQty);

  let sumEntered = 0;
  let setSum = 0;

  inputs.forEach(inp => {
    const q = parseFloat(inp.value) || 0;
    if (q > 0) sumEntered += q;
    setSum += q;
  });

  let newTotal = totalExistingAvail;
  if (type === 'set') {
    newTotal = setSum;
    if (totalEnteredEl) totalEnteredEl.textContent = setSum.toFixed(2) + ' kg';
  } else if (type === 'add') {
    newTotal = totalExistingAvail + sumEntered;
    if (totalEnteredEl) totalEnteredEl.textContent = sumEntered.toFixed(2) + ' kg';
  } else { // subtract
    newTotal = Math.max(0, totalExistingAvail - sumEntered);
    if (totalEnteredEl) totalEnteredEl.textContent = sumEntered.toFixed(2) + ' kg';
  }

  if (newTotalEl) newTotalEl.textContent = `${newTotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 3 })} kg`;
  if (badge) {
    badge.innerText = `${newTotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 3 })} kg`;
  }
}

function adminUpdateRate(productId, currentRate, name) {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Editing rate is disabled.', 'warning');
  }
  Swal.fire({
    title: 'Edit Rate',
    html: `
      <div style="text-align:left; font-size:0.9rem; margin-bottom:1rem; color:#6b7280;">
        <strong style="color:#333;">${escapeHtml(name)}</strong>
      </div>
      <label style="display:block;text-align:left;font-size:0.82rem;font-weight:600;color:#6b7280;margin-bottom:0.35rem;">
        New Rate (₹)
      </label>
      <input id="swal-rate-val" type="number" min="0" step="0.01" value="${escapeHtml(currentRate)}" style="width:100%; padding:0.65rem; border-radius:8px; border:1px solid #d1d5db; background:#fff; color:#333;">
    `,
    background: '#ffffff',
    color: '#333333',
    showCancelButton: true,
    confirmButtonText: 'Save',
    confirmButtonColor: '#f59e0b',
    cancelButtonColor: '#9ca3af',
    preConfirm: () => {
      const val = document.getElementById('swal-rate-val').value;
      if (!val || parseFloat(val) < 0) {
        Swal.showValidationMessage('Enter a valid rate');
        return false;
      }
      return val;
    }
  }).then((result) => {
    if (result.isConfirmed) {
      fetch(window.baseUrl + '/' + window.userSlug + '/stock/rate', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
          product_id: productId,
          rate: result.value
        })
      })
      .then(async res => {
        const data = await res.json().catch(() => null);
        if (!res.ok || !data) {
          if (res.status === 419) throw new Error('Session expired. Please refresh the page.');
          throw new Error(data?.message || data?.error || `Server returned status ${res.status}`);
        }
        return data;
      })
      .then(data => {
        if (data.success) {
          Swal.fire({ 
            icon: 'success', 
            title: 'Updated!', 
            text: data.message,
            background: '#ffffff',
            color: '#333333',
            confirmButtonColor: '#f59e0b',
            timer: 1500, 
            showConfirmButton: false 
          }).then(() => fetchLiveStock());
        } else {
          Swal.fire({ 
            icon: 'error', 
            title: 'Error', 
            text: data.message || data.error || 'Failed to update rate',
            background: '#ffffff',
            color: '#333333',
            confirmButtonColor: '#f59e0b',
          });
        }
      })
      .catch(err => {
        console.error(err);
        Swal.fire({ 
          icon: 'error', 
          title: 'Error', 
          text: err.message || 'Network error',
          background: '#ffffff',
          color: '#333333',
          confirmButtonColor: '#f59e0b',
        });
      });
    }
  });
}

function adminSetLimit(productId, stage, grade, currentLimit, productName = '') {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Setting alert limit is disabled.', 'warning');
  }
  const stageLabel = { RAW: '🌿 Raw', SEMI: '⚗️ Semi-Finished', FINISHED: '✅ FG', PACKAGING: '📦 PM' }[stage] || stage;
  const isDefGrade = !grade || ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'].includes(String(grade).trim().toUpperCase());
  const displayGrade = !isDefGrade ? ` &nbsp;·&nbsp; Grade: <strong style="color:#333;">${escapeHtml(grade)}</strong>` : '';

  Swal.fire({
    title: 'Set Alert Limit',
    html: `
      <div style="text-align:left; font-size:0.9rem; margin-bottom:1rem; color:#6b7280;">
        <strong style="color:var(--primary); font-size:1.05rem;">${escapeHtml(productName)} (${escapeHtml(stage)})</strong><br>
        <span style="font-size:0.85rem;">${stageLabel}${displayGrade}</span>
      </div>

      <label style="display:block;text-align:left;font-size:0.82rem;font-weight:600;color:#6b7280;margin-bottom:0.35rem;">
        Alert Limit (kg)
      </label>
      <input id="swal-limit-qty" type="number" min="0" step="0.01" value="${escapeHtml(currentLimit)}" style="
        width:100%; padding:0.65rem 0.8rem; border-radius:8px;
        background:#fff; border:1px solid #d1d5db; color:#333;
        font-size:1rem; margin-bottom:1rem; outline:none; box-sizing:border-box;
      ">
      <p style="text-align:left; font-size:0.8rem; color:#6b7280;">Set to 0 to disable alerts for this item.</p>
    `,
    background: '#ffffff',
    color: '#333333',
    showCancelButton: true,
    confirmButtonText: 'Save Limit',
    cancelButtonText: 'Cancel',
    confirmButtonColor: '#f59e0b',
    cancelButtonColor: '#9ca3af',
    focusConfirm: false,
    width: '460px',
    customClass: {
      popup: 'swal-stock-popup',
      confirmButton: 'swal-confirm-btn',
      cancelButton: 'swal-cancel-btn',
    },
    preConfirm: () => {
      const limit = parseFloat(document.getElementById('swal-limit-qty').value);
      if (isNaN(limit) || limit < 0) {
        Swal.showValidationMessage('⚠️ Please enter a valid limit (≥ 0).');
        return false;
      }
      return limit;
    }
  }).then(result => {
    if (!result.isConfirmed) return;

    fetch(window.baseUrl + '/' + window.userSlug + '/stock/limit', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken
      },
      body: JSON.stringify({
        product_id: productId,
        stage,
        grade,
        alert_limit: result.value
      })
    })
    .then(async r => {
      const data = await r.json().catch(() => null);
      if (!r.ok || !data) {
        if (r.status === 419) throw new Error('Session expired. Please refresh the page.');
        throw new Error(data?.message || data?.error || `Server returned status ${r.status}`);
      }
      return data;
    })
    .then(d => {
      if (d.success) {
        Swal.fire({
          icon: 'success',
          title: 'Limit Saved',
          text: d.message,
          background: '#ffffff',
          color: '#333333',
          confirmButtonColor: '#f59e0b',
          timer: 1500,
          showConfirmButton: false
        }).then(() => fetchLiveStock());
      } else {
        Swal.fire({
          icon: 'error',
          title: 'Failed',
          text: d.message || 'Something went wrong.',
          background: '#ffffff',
          color: '#333333',
          confirmButtonColor: '#f59e0b',
        });
      }
    })
    .catch(err => {
      console.error('Set limit error:', err);
      Swal.fire({
        icon: 'error',
        title: 'Failed',
        text: err.message || 'Failed to communicate with server.',
        background: '#ffffff',
        color: '#333333',
        confirmButtonColor: '#f59e0b',
      });
    });
  });
}

function fetchLiveStock(isManual = false) {
  const spinIcon = document.getElementById('sm-refresh-spin-icon');
  if (spinIcon) spinIcon.classList.add('is-spinning');
  const indicator = document.getElementById('sm-live-sync-indicator');

  return fetch(window.baseUrl + '/' + window.userSlug + '/stock/live?_t=' + new Date().getTime(), {
    headers: { 
      'Accept': 'application/json',
      'Cache-Control': 'no-cache' 
    }
  })
  .then(res => res.json())
  .then(data => {
    if (data.success && data.data) {
      if (data.locationMappings) {
        locationMappings = data.locationMappings;
      }
      adminCurrentStock = data.data;
      const nextSignature = buildLiveStockRenderSignature(data.data, locationMappings);
      if (isManual || nextSignature !== lastLiveStockSignature) {
        lastLiveStockSignature = nextSignature;
        updateStockTables(data.data);
      }

      if (indicator) {
        const timeStr = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        indicator.innerHTML = `<span style="display:inline-block; width:6px; height:6px; border-radius:50%; background:#10b981;"></span> Auto-Refresh ON (${timeStr})`;
      }
      if (isManual && window.Swal) {
        const toast = Swal.mixin({
          toast: true,
          position: 'top-end',
          showConfirmButton: false,
          timer: 1500,
          background: '#ffffff',
          color: '#333333'
        });
        toast.fire({ icon: 'success', title: 'Stock data refreshed' });
      }
    }
  })
  .catch(err => console.error('Auto-refresh polling error:', err))
  .finally(() => {
    if (spinIcon) spinIcon.classList.remove('is-spinning');
  });
}

// Background live sync every 5 seconds so newly added entries appear automatically
setInterval(() => {
  if (document.hidden) return;
  if (document.querySelector('.swal2-container')) return;
  fetchLiveStock();
}, 5000);

// Instant auto-refresh when user switches back to this tab
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) {
    fetchLiveStock();
  }
});

function updateStockTables(stockData) {
  const mainContentEl = document.querySelector('.main-content');
  const prevMainScrollTop = mainContentEl ? mainContentEl.scrollTop : 0;
  const prevWindowX = window.scrollX;
  const prevWindowY = window.scrollY;
  const containerScrolls = Array.from(document.querySelectorAll('.table-container')).map(el => ({ el, left: el.scrollLeft }));

  const stages = { 'RAW': 'raw-stock-tbody', 'SEMI': 'semi-stock-tbody', 'FINISHED': 'finished-stock-tbody', 'PACKAGING': 'packaging-stock-tbody' };
  
  // Group data by stage
  const grouped = { 'RAW': [], 'SEMI': [], 'FINISHED': [], 'PACKAGING': [] };
  stockData.forEach(s => {
    if (grouped[s.stage]) grouped[s.stage].push(s);
  });

  for (const [stage, tbodyId] of Object.entries(stages)) {
    const tbody = document.getElementById(tbodyId);
    if (!tbody) continue;

    const items = grouped[stage];
    
    // Sort items so low stock always appears at the top
    items.sort((a, b) => {
      const limitA = (a.alert_limit !== null && a.alert_limit !== undefined) ? parseFloat(a.alert_limit) : (parseFloat(a.threshold) || 0);
      const qtyA = parseFloat(a.quantity) || 0;
      const isLowA = (limitA > 0 && qtyA <= limitA) ? 0 : 1;

      const limitB = (b.alert_limit !== null && b.alert_limit !== undefined) ? parseFloat(b.alert_limit) : (parseFloat(b.threshold) || 0);
      const qtyB = parseFloat(b.quantity) || 0;
      const isLowB = (limitB > 0 && qtyB <= limitB) ? 0 : 1;

      if (isLowA !== isLowB) return isLowA - isLowB;
      const nameCmp = (a.name || '').trim().localeCompare((b.name || '').trim(), undefined, { sensitivity: 'base' });
      if (nameCmp !== 0) return nameCmp;
      return (a.grade || '').trim().localeCompare((b.grade || '').trim(), undefined, { sensitivity: 'base' });
    });

    if (items.length === 0) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted">No stock recorded yet.</td></tr>`;
      continue;
    }

    let html = '';
    items.forEach(s => {
      const limit = (s.alert_limit !== null && s.alert_limit !== undefined) ? (parseFloat(s.alert_limit) || 0) : (parseFloat(s.threshold) || 0);
      const qty = parseFloat(s.quantity) || 0;
      const isLow = limit > 0 && qty <= limit;
      const rowClass = isLow ? 'low-stock-row' : '';
      const titleAttr = isLow ? `title="Low Stock! min_qty is ${limit.toFixed(2)}"` : '';

      const formattedQty = qty.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
      
      let qtyColor = 'var(--text-color)';
      if (stage === 'RAW') qtyColor = 'var(--secondary)';
      if (stage === 'SEMI') qtyColor = 'var(--warning)';
      if (stage === 'FINISHED') qtyColor = 'var(--secondary)';
      if (stage === 'PACKAGING') qtyColor = '#0284c7';

      const qtyContent = isLow
        ? `<span class="low-qty-badge"><span>⚠</span> ${formattedQty}</span>`
        : `<span style="color:${qtyColor};">${formattedQty}</span>`;

      html += `
        <tr class="${rowClass}" ${titleAttr}>
          <td>
            <div style="font-weight:normal; color:var(--text-color);" title="${escapeHtml(s.name)}${(s.grade && !['NONE', 'N/A', 'NA', 'N / A'].includes(String(s.grade).trim().toUpperCase())) ? '_' + escapeHtml(s.grade) : ''} (${s.stage === 'FINISHED' || s.stage === 'FG' ? 'FG' : (s.stage === 'PACKAGING' || s.stage === 'PKG' ? 'PM' : s.stage)})">
              ${escapeHtml(s.name)}${(s.grade && !['NONE', 'N/A', 'NA', 'N / A'].includes(String(s.grade).trim().toUpperCase())) ? '_<strong>' + escapeHtml(s.grade) + '</strong>' : ''} <span style="font-weight:bold;">(${s.stage === 'FINISHED' || s.stage === 'FG' ? 'FG' : (s.stage === 'PACKAGING' || s.stage === 'PKG' ? 'PM' : s.stage)})</span>
            </div>
          </td>
          <td style="font-weight:bold;">${qtyContent}</td>
          <td>${escapeHtml(s.unit || '')}</td>
          <td style="font-weight:bold; color:var(--text-color);">
            ${limit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}
            ${!window.isReadOnly ? `
            <button class="btn-icon edit read-only-hide" data-grade="${escapeHtml(s.grade)}" data-name="${escapeHtml(s.name)}" onclick="adminSetLimit('${s.productId}', '${escapeHtml(s.stage)}', this.getAttribute('data-grade'), '${limit}', this.getAttribute('data-name'))" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
            </button>` : ''}
          </td>
          <td class="location-col" data-product="${s.productId}" data-grade="${escapeHtml(s.grade)}" data-stage="${stage}" data-qty="${qty}" style="cursor:pointer; text-decoration:underline; color:var(--primary-light);" onclick="showLocationBreakdown(this)">${(parseFloat(s.quantity) <= 0) ? '📍 <span style="font-size:0.75rem; color:#6b7280;">Not Set</span>' : '📍 View Locations'}</td>
          <td>
            ${window.isReadOnly
              ? `<span style="font-size:0.75rem; color:var(--text-muted); font-style:italic;">View Only</span>`
              : `<button type="button" class="btn-icon edit read-only-hide" data-grade="${escapeHtml(s.grade)}" data-name="${escapeHtml(s.name)}" data-qty="${qty}" onclick="adminAdjustStock('${s.productId}', '${escapeHtml(s.stage)}', this.getAttribute('data-grade'), this.getAttribute('data-name'), parseFloat(this.getAttribute('data-qty') || 0))" title="Adjust Stock">
                   <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                 </button>`}
          </td>
        </tr>
      `;
    });
    tbody.innerHTML = html;
  }
  updateAllLocationLabels();
  applyStockRowFilters(false, true);
  if (window.TableSorterManager && typeof window.TableSorterManager.reapply === 'function') {
    window.TableSorterManager.reapply(document);
  }
  if (window.TableFilterManager && typeof window.TableFilterManager.refresh === 'function') {
    window.TableFilterManager.refresh(document, false);
  }
  containerScrolls.forEach(({ el, left }) => {
    if (el && el.scrollLeft !== left) el.scrollLeft = left;
  });
  if (mainContentEl && mainContentEl.scrollTop !== prevMainScrollTop) {
    mainContentEl.scrollTop = prevMainScrollTop;
  }
  if (window.scrollX !== prevWindowX || window.scrollY !== prevWindowY) {
    window.scrollTo(prevWindowX, prevWindowY);
  }
}

let lowStockOnlyActive = false;
function toggleLowStockOnly() {
  lowStockOnlyActive = !lowStockOnlyActive;
  const btn = document.getElementById('toggle-low-stock-btn');
  const label = document.getElementById('toggle-low-stock-label');
  if (btn && label) {
    if (lowStockOnlyActive) {
      btn.classList.add('is-active');
      btn.style.background = '#dc2626';
      btn.style.color = '#ffffff';
      btn.style.borderColor = '#b91c1c';
      label.textContent = 'Showing Low Stock (Click for All)';
    } else {
      btn.classList.remove('is-active');
      btn.style.background = '#ffffff';
      btn.style.color = '#dc2626';
      btn.style.borderColor = '#dc2626';
      label.textContent = 'Show Low Stock Only';
    }
  }
  applyLowStockFilter();
}

function applyStockRowFilters(resetPage = true, skipRefresh = false) {
  const searchInput = document.getElementById('global-product-search');
  const val = searchInput ? searchInput.value : '';
  const q = (val || '').trim().toUpperCase();
  const tokens = q.split(/\s+/).filter(Boolean);
  const hasTableFilter = !!(window.TableFilterManager && typeof window.TableFilterManager.isAttached === 'function');

  ['raw-stock-tbody', 'semi-stock-tbody', 'finished-stock-tbody', 'packaging-stock-tbody'].forEach(tbodyId => {
    const tbody = document.getElementById(tbodyId);
    if (!tbody) return;
    const table = tbody.closest('table');
    const managedByPagination = !!(hasTableFilter && table && window.TableFilterManager.isAttached(table));

    tbody.querySelectorAll('tr').forEach(tr => {
      if (!tr.children || tr.children.length <= 1 || tr.querySelector('td[colspan]')) return;
      const hiddenByLow = lowStockOnlyActive && !tr.classList.contains('low-stock-row');
      const text = (tr.children[0]?.textContent || tr.children[0]?.innerText || '').toUpperCase();
      const hiddenBySearch = tokens.length > 0 && !tokens.every(token => text.indexOf(token) > -1);
      const shouldHide = hiddenByLow || hiddenBySearch;

      tr.dataset.externalFilterHidden = shouldHide ? '1' : '0';
      if (!managedByPagination) {
        tr.style.display = shouldHide ? 'none' : '';
      }
    });

    if (!skipRefresh && managedByPagination && table) {
      window.TableFilterManager.refresh(table, resetPage);
    }
  });
}

function applyLowStockFilter() {
  applyStockRowFilters(true, false);
}

function onGlobalProductSearch(val) {
  applyStockRowFilters(true, false);
}

document.addEventListener('table:reset', (event) => {
  const tbl = event.target;
  const tbodyId = tbl?.tBodies?.[0]?.id;
  if (['raw-stock-tbody', 'semi-stock-tbody', 'finished-stock-tbody', 'packaging-stock-tbody'].includes(tbodyId)) {
    if (Array.isArray(adminCurrentStock)) {
      updateStockTables(adminCurrentStock);
    }
  }
});

function getStoredLocationMappings() {
  return locationMappings || {};
}

function findLocationMap(productId, stage, grade) {
  const mappings = getStoredLocationMappings();
  const rawStage = String(stage || '').trim().toUpperCase();
  const normStage = (rawStage === 'FG' ? 'FINISHED' : ((rawStage === 'PKG' || rawStage === 'PM') ? 'PACKAGING' : rawStage));
  const rawGrade = String(grade || '').trim().toUpperCase();
  const normGrade = (!rawGrade || ['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'].includes(rawGrade)) ? 'NONE' : rawGrade;

  return mappings[`${productId}_${normGrade}_${normStage}`]
    || mappings[`${productId}__${normStage}`]
    || mappings[`${productId}_${grade}_${stage}`]
    || {};
}

function parseStockNumber(value) {
  const cleaned = String(value || '').replace(/,/g, '');
  const match = cleaned.match(/-?\d+(?:\.\d+)?/);
  return match ? parseFloat(match[0]) : 0;
}

function getAvailableStockForLocationCell(el) {
  const attrQty = el.getAttribute('data-qty');
  if (attrQty !== null && attrQty !== '') {
    const parsed = parseFloat(attrQty);
    if (!isNaN(parsed)) return parsed;
  }
  const row = el.closest('tr');
  return row ? parseStockNumber(row.children[1]?.textContent) : 0;
}

function updateAllLocationLabels() {
  document.querySelectorAll('.location-col').forEach(td => {
    const currentQty = getAvailableStockForLocationCell(td);
    const pId = td.getAttribute('data-product');
    const grade = td.getAttribute('data-grade') || 'NONE';
    const stage = td.getAttribute('data-stage');
    const locMap = findLocationMap(pId, stage, grade);
    const count = Object.keys(locMap).length;
    if(currentQty <= 0 || count === 0) {
      td.innerHTML = `📍 <span style="font-size:0.75rem; color:#6b7280;">Not Set</span>`;
    } else if(count === 1) {
      td.innerHTML = `📍 <span style="font-weight:600; color:var(--secondary);">${escapeHtml(Object.keys(locMap)[0])}</span>`;
    } else {
      td.innerHTML = `📍 <span class="badge badge-info" style="cursor:pointer; font-size:0.75rem;">${count} Locations</span>`;
    }
  });
}

window._swalAllLocations = [];
window._swalCurrentLocMap = {};

window.onTransferFromChange = function(fromSelectEl) {
  const selectedFrom = (fromSelectEl ? fromSelectEl.value : '').trim().toLowerCase();
  const toSelect = document.getElementById('swal-transfer-to');
  if (!toSelect) return;
  
  const currentToVal = (toSelect.value || '').trim().toLowerCase();
  
  let toHtml = '<option value="" disabled selected>To Location</option>';
  (window._swalAllLocations || []).forEach(loc => {
    const locName = (loc.name || '').trim();
    if (locName && locName.toLowerCase() !== selectedFrom) {
      let qty = 0;
      if (window._swalCurrentLocMap) {
        for (const [k, v] of Object.entries(window._swalCurrentLocMap)) {
          if (k.trim().toLowerCase() === locName.toLowerCase()) {
            qty = v;
            break;
          }
        }
      }
      const isSelected = (locName.toLowerCase() === currentToVal) ? 'selected' : '';
      toHtml += `<option value="${escapeHtml(locName)}" ${isSelected}>${escapeHtml(locName)} (${qty.toFixed(2)} kg)</option>`;
    }
  });
  toSelect.innerHTML = toHtml;
  
  if (currentToVal && currentToVal === selectedFrom) {
    toSelect.value = '';
  }
};

async function showLocationBreakdown(el) {
  const pId = el.getAttribute('data-product');
  const grade = el.getAttribute('data-grade') || 'NONE';
  const stage = el.getAttribute('data-stage');
  const key = `${pId}_${grade}_${stage}`;

  const row = el.closest('tr');
  const prodDetail = row && row.cells[0] ? row.cells[0].innerText.trim() : '';

  // Fetch available locations from DB
  let allLocations = [];
  try {
    const locRes = await fetch(window.baseUrl + '/' + window.userSlug + '/api/locations');
    const locData = await locRes.json();
    if (locData.success && locData.locations) {
      allLocations = locData.locations;
    }
  } catch (e) {
    console.error('Failed to load locations', e);
  }

  if (!allLocations || allLocations.length === 0) {
    allLocations = [{ id: 1, name: 'Main Warehouse' }];
  }
  
  const totalStockQty = getAvailableStockForLocationCell(el);

  if (totalStockQty <= 0) {
    Swal.fire({
      title: '📍 Stock Storage Locations',
      html: `
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem; font-size:0.85rem; color:#333; background:var(--bg-sidebar, #FFF8EA); border:1px solid var(--border-soft, #ECE4CF); border-radius:8px; padding:10px 14px; flex-wrap:wrap; gap:0.5rem;">
          <div style="text-align:left;">
            <span style="color:#6b7280; font-size:0.75rem; display:block; text-transform:uppercase; font-weight:600;">Product</span>
            <strong style="color:var(--text-color); font-size:0.95rem;">${escapeHtml(prodDetail)}</strong>
          </div>
          <div style="text-align:right;">
            <span style="color:#6b7280; font-size:0.75rem; display:block; text-transform:uppercase; font-weight:600;">Total Stock</span>
            <strong style="color:var(--secondary); font-size:0.95rem;">0.00 kg</strong>
          </div>
        </div>
        <p style="text-align:center; color:#6b7280; margin: 1.5rem 0;">📍 <span style="font-size:0.85rem; font-weight:600;">Not Set</span> (Quantity is 0.00)</p>
      `,
      confirmButtonText: 'Close',
      confirmButtonColor: 'var(--primary, #0284c7)'
    });
    return;
  }

  const locMap = findLocationMap(pId, stage, grade);

  window._swalAllLocations = allLocations;
  window._swalCurrentLocMap = locMap;

  let locationsListHtml = Object.entries(locMap).map(([loc, qty]) => `
    <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f9fafb; border-radius:8px; margin-bottom:6px;">
      <span style="font-weight:600; color:#333;">📍 ${escapeHtml(loc)}</span>
      <span style="font-weight:bold; color:var(--secondary);">${qty.toFixed(2)} kg</span>
    </div>
  `).join('') || '<p style="text-align:center; color:#6b7280; margin: 1rem 0;">No locations linked yet.</p>';

  const fromEntries = Object.entries(locMap).filter(([loc, qty]) => qty > 0);

  let transferHtml = '';
  if (fromEntries.length > 0 && !window.isReadOnly) {
    const defaultFromLoc = fromEntries[0][0];
    const defaultFromLower = defaultFromLoc.trim().toLowerCase();

    let initialToOptionsHtml = allLocations
      .filter(loc => (loc.name || '').trim().toLowerCase() !== defaultFromLower)
      .map(loc => {
        const locName = (loc.name || '').trim();
        let qty = 0;
        for (const [k, v] of Object.entries(locMap)) {
          if (k.trim().toLowerCase() === locName.toLowerCase()) {
            qty = v;
            break;
          }
        }
        return `<option value="${escapeHtml(locName)}">${escapeHtml(locName)} (${qty.toFixed(2)} kg)</option>`;
      }).join('');

    transferHtml = `
      <div style="border-top:1px dashed var(--border-soft); padding-top:1rem; margin-top:1rem; text-align:left;">
        <label style="display:block; font-size:0.8rem; color:#6b7280; margin-bottom:0.5rem;">Transfer Stock</label>
        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
          <select id="swal-transfer-from" onchange="onTransferFromChange(this)" style="flex:1; min-width:100px; padding:0.45rem; background:#ffffff; border:1px solid #d1d5db; color:#333333; border-radius:6px; font-size:0.8rem;">
            ${fromEntries.map(([loc, qty], idx) => `<option value="${escapeHtml(loc)}" ${idx === 0 ? 'selected' : ''}>${escapeHtml(loc)} (${qty.toFixed(2)} kg)</option>`).join('')}
          </select>
          <span style="color:#6b7280; font-size:0.8rem;">➡</span>
          <select id="swal-transfer-to" style="flex:1; min-width:100px; padding:0.45rem; background:#ffffff; border:1px solid #d1d5db; color:#333333; border-radius:6px; font-size:0.8rem;">
            <option value="" disabled selected>To Location</option>
            ${initialToOptionsHtml}
          </select>
          <input type="number" id="swal-transfer-qty" min="0.001" step="0.001" placeholder="Qty (kg)" style="width:80px; padding:0.45rem; background:#ffffff; border:1px solid #d1d5db; color:#333333; border-radius:6px; font-size:0.8rem;">
          <button type="button" class="btn btn-sm" data-product="${escapeHtml(pId)}" data-stage="${escapeHtml(stage)}" data-grade="${escapeHtml(grade)}" onclick="transferLocationMapping(this.getAttribute('data-product'), this.getAttribute('data-stage'), this.getAttribute('data-grade'), this)" style="padding:0.45rem 0.8rem;">Transfer</button>
        </div>
      </div>
    `;
  }

  Swal.fire({
    title: '📍 Stock Storage Locations',
    html: `
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem; font-size:0.85rem; color:#333; background:var(--bg-sidebar, #FFF8EA); border:1px solid var(--border-soft, #ECE4CF); border-radius:8px; padding:10px 14px; flex-wrap:wrap; gap:0.5rem;">
        <div style="text-align:left;">
          <span style="color:#6b7280; font-size:0.75rem; display:block; text-transform:uppercase; font-weight:600;">Product</span>
          <strong style="color:var(--text-color); font-size:0.95rem;">${escapeHtml(prodDetail)}</strong>
        </div>
        <div style="text-align:right;">
          <span style="color:#6b7280; font-size:0.75rem; display:block; text-transform:uppercase; font-weight:600;">Total Stock</span>
          <strong style="color:var(--secondary); font-size:0.95rem;">${totalStockQty.toFixed(2)} kg</strong>
        </div>
      </div>
      <div style="margin-bottom:1rem; max-height:200px; overflow-y:auto;">
        ${locationsListHtml}
      </div>
      ${transferHtml}
    `,
    showConfirmButton: false,
    showCancelButton: true,
    cancelButtonText: 'Close',
    customClass: {
      popup: 'swal-stock-popup'
    }
  });
}

window.addLocationMapping = async function(productId, stage, grade, remainingQty, buttonEl) {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Stock transfer is disabled.', 'warning');
  }
  const toLocation = document.getElementById('swal-loc-select').value;
  const quantity = parseFloat(document.getElementById('swal-loc-qty').value);
  if(!toLocation || isNaN(quantity) || quantity <= 0) {
    Swal.showValidationMessage('Please select location and enter positive quantity');
    return;
  }
  if(quantity > remainingQty) {
    Swal.showValidationMessage(`Quantity cannot exceed remaining stock (${remainingQty.toFixed(2)} kg).`);
    return;
  }

  try {
    if (buttonEl) buttonEl.disabled = true;
    const res = await fetch(window.baseUrl + '/' + window.userSlug + '/api/stock/locations/transfer', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken
      },
      body: JSON.stringify({
        product_id: productId,
        stage: stage,
        grade: grade,
        from_location: null,
        to_location: toLocation,
        quantity: quantity
      })
    });
    const data = await res.json().catch(() => null);
    if (res.ok && data && data.success) {
      Swal.fire({
        icon: 'success',
        title: 'Saved',
        background: '#ffffff',
        color: '#333333',
        timer: 1000,
        showConfirmButton: false
      }).then(() => {
        fetchLiveStock();
      });
    } else {
      const msg = res.status === 419
        ? 'Session expired. Please refresh the page.'
        : (data?.message || `Failed to save mapping (status ${res.status})`);
      Swal.showValidationMessage(msg);
    }
  } catch(e) {
    Swal.showValidationMessage('Network error: ' + e.message);
  } finally {
    if (buttonEl) buttonEl.disabled = false;
  }
}

window.transferLocationMapping = async function(productId, stage, grade, buttonEl) {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Stock transfer is disabled.', 'warning');
  }
  const fromLocation = document.getElementById('swal-transfer-from').value;
  const toLocation = document.getElementById('swal-transfer-to').value;
  const quantity = parseFloat(document.getElementById('swal-transfer-qty').value);
  
  if(!fromLocation || !toLocation || isNaN(quantity) || quantity <= 0) {
    Swal.showValidationMessage('Please select both locations and enter a positive quantity.');
    return;
  }
  if(fromLocation === toLocation) {
    Swal.showValidationMessage('From and To locations must be different.');
    return;
  }

  try {
    if (buttonEl) buttonEl.disabled = true;
    const res = await fetch(window.baseUrl + '/' + window.userSlug + '/api/stock/locations/transfer', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken
      },
      body: JSON.stringify({
        product_id: productId,
        stage: stage,
        grade: grade,
        from_location: fromLocation,
        to_location: toLocation,
        quantity: quantity
      })
    });
    const data = await res.json().catch(() => null);
    if (res.ok && data && data.success) {
      Swal.fire({
        icon: 'success',
        title: 'Transferred',
        background: '#ffffff',
        color: '#333333',
        timer: 1000,
        showConfirmButton: false
      }).then(() => {
        fetchLiveStock();
      });
    } else {
      const msg = res.status === 419
        ? 'Session expired. Please refresh the page.'
        : (data?.message || `Failed to transfer stock (status ${res.status})`);
      Swal.showValidationMessage(msg);
    }
  } catch(e) {
    Swal.showValidationMessage('Network error: ' + e.message);
  } finally {
    if (buttonEl) buttonEl.disabled = false;
  }
}

@php
  $smExportSlug = (request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1)) ?: 'stock_manager';
  $smExportSeg2 = (request()->segment(1) === 'public' ? request()->segment(3) : request()->segment(2));
  $isSmRoute = ($smExportSeg2 === 'stock-manager' || $smExportSeg2 === 'stock_manager');
  $stockPdfExportUrl = $isSmRoute
      ? url($smExportSlug . '/' . $smExportSeg2 . '/stock/pdf')
      : route($smExportSlug . '.stock.pdf');
  $stockCsvExportUrl = $isSmRoute
      ? url($smExportSlug . '/' . $smExportSeg2 . '/stock/csv')
      : route($smExportSlug . '.stock.csv');
@endphp

function adminExportStockPdf() {
  Swal.fire({
    title: '📄 EXPORT LIVE STOCK PDF',
    html: `
      <div style="text-align:left; font-size:0.95rem; color:#333;">
        <p style="margin-bottom:12px; color:#6b7280;">Select the stock panels to include in the PDF report:</p>
        <div style="display:flex; flex-direction:column; gap:10px; margin-bottom:16px;">
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#333333 !important;">
            <input type="checkbox" id="export-stage-raw" checked style="width:20px; height:20px; cursor:pointer;"> 🌿 Raw Material Stock
          </label>
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#333333 !important;">
            <input type="checkbox" id="export-stage-semi" checked style="width:20px; height:20px; cursor:pointer;"> ⚗️ Semi-Finished Stock
          </label>
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#333333 !important;">
            <input type="checkbox" id="export-stage-finished" checked style="width:20px; height:20px; cursor:pointer;"> ✅ FG Stock
          </label>
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#333333 !important;">
            <input type="checkbox" id="export-stage-packaging" checked style="width:20px; height:20px; cursor:pointer;"> 📦 Packaging Materials
          </label>
        </div>
        
        <div style="margin-bottom:10px;">
          <label class="field-label">
            DATE <span style="font-weight:400; text-transform:none; color:#94a3b8 !important; -webkit-text-fill-color:#94a3b8 !important;">(OPTIONAL)</span>
          </label>
          <input type="date" id="export-date" style="width: 100%;">
        </div>
        <p style="margin-top:8px; font-size:0.82rem; color:#94a3b8 !important; -webkit-text-fill-color:#94a3b8 !important; font-style:italic;">Leave empty to generate live stock report for today.</p>
      </div>
    `,
    background: '#ffffff',
    color: '#333333',
    showCancelButton: true,
    confirmButtonText: 'GENERATE REPORT',
    cancelButtonText: 'CANCEL',
    confirmButtonColor: '#f59e0b',
    cancelButtonColor: '#9ca3af',
    customClass: {
      popup: 'swal-stock-popup',
      title: 'swal-stock-title',
      confirmButton: 'swal-confirm-btn-primary',
      cancelButton: 'swal-cancel-btn-secondary'
    },
    preConfirm: () => {
      const raw = document.getElementById('export-stage-raw').checked;
      const semi = document.getElementById('export-stage-semi').checked;
      const finished = document.getElementById('export-stage-finished').checked;
      const packaging = document.getElementById('export-stage-packaging')?.checked;
      const selectedDate = document.getElementById('export-date').value;
      
      const stages = [];
      if (raw) stages.push('RAW');
      if (semi) stages.push('SEMI');
      if (finished) stages.push('FINISHED');
      if (packaging) stages.push('PACKAGING');
      
      if (stages.length === 0) {
        Swal.showValidationMessage('Please select at least one stock panel.');
        return false;
      }

      return { stages, selectedDate };
    }
  }).then(result => {
    if (!result.isConfirmed) return;
    
    const { stages, selectedDate } = result.value;
    const btn = document.querySelector('button[onclick="adminExportStockPdf()"]');
    
    window.downloadPdfAsync('{{ $stockPdfExportUrl }}', {
      stages: stages.join(','),
      date: selectedDate,
      panel: 'stock_manager',
      source: 'stock_manager',
      hide_rates: 1,
      is_stock_manager: 1
    }, btn);
  });
}

function adminExportStockCsv() {
  Swal.fire({
    title: '📊 EXPORT STOCK REPORT (CSV)',
    html: `
      <div style="text-align:left; font-size:0.95rem; color:#333;">
        <p style="margin-bottom:12px; color:#6b7280;">Select the stock panels to export to CSV (Excel compatible):</p>
        <div style="display:flex; flex-direction:column; gap:10px; margin-bottom:16px;">
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#333333 !important;">
            <input type="checkbox" id="export-csv-stage-raw" checked style="width:20px; height:20px; cursor:pointer;"> 🌿 Raw Material Stock
          </label>
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#333333 !important;">
            <input type="checkbox" id="export-csv-stage-semi" checked style="width:20px; height:20px; cursor:pointer;"> ⚗️ Semi-Finished Stock
          </label>
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#333333 !important;">
            <input type="checkbox" id="export-csv-stage-finished" checked style="width:20px; height:20px; cursor:pointer;"> ✅ FG Stock
          </label>
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#333333 !important;">
            <input type="checkbox" id="export-csv-stage-packaging" checked style="width:20px; height:20px; cursor:pointer;"> 📦 Packaging Materials
          </label>
        </div>
        
        <div style="margin-bottom:10px;">
          <label class="field-label" style="font-weight:600; font-size:0.8rem; color:#475569; display:block; margin-bottom:4px;">
            DATE <span style="font-weight:400; text-transform:none; color:#94a3b8 !important;">(OPTIONAL)</span>
          </label>
          <input type="date" id="export-csv-date" style="width: 100%; padding:0.4rem 0.6rem; border:1px solid #cbd5e1; border-radius:6px;">
        </div>
        <p style="margin-top:8px; font-size:0.82rem; color:#94a3b8 !important; font-style:italic;">Leave empty to export live stock report for today.</p>
      </div>
    `,
    background: '#ffffff',
    color: '#333333',
    showCancelButton: true,
    confirmButtonText: 'DOWNLOAD CSV',
    cancelButtonText: 'CANCEL',
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#9ca3af',
    customClass: {
      popup: 'swal-stock-popup',
      title: 'swal-stock-title',
      confirmButton: 'swal-confirm-btn-primary',
      cancelButton: 'swal-cancel-btn-secondary'
    },
    preConfirm: () => {
      const raw = document.getElementById('export-csv-stage-raw').checked;
      const semi = document.getElementById('export-csv-stage-semi').checked;
      const finished = document.getElementById('export-csv-stage-finished').checked;
      const packaging = document.getElementById('export-csv-stage-packaging').checked;
      const selectedDate = document.getElementById('export-csv-date').value;
      
      const stages = [];
      if (raw) stages.push('RAW');
      if (semi) stages.push('SEMI');
      if (finished) stages.push('FINISHED');
      if (packaging) stages.push('PACKAGING');
      
      if (stages.length === 0) {
        Swal.showValidationMessage('Please select at least one stock panel.');
        return false;
      }

      return { stages, selectedDate };
    }
  }).then(result => {
    if (!result.isConfirmed) return;
    
    const { stages, selectedDate } = result.value;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '{{ $stockCsvExportUrl }}';
    
    const csrf = document.createElement('input');
    csrf.type = 'hidden';
    csrf.name = '_token';
    csrf.value = '{{ csrf_token() }}';
    form.appendChild(csrf);
    
    const stageInput = document.createElement('input');
    stageInput.type = 'hidden';
    stageInput.name = 'stages';
    stageInput.value = stages.join(',');
    form.appendChild(stageInput);
    
    if (selectedDate) {
      const dateInput = document.createElement('input');
      dateInput.type = 'hidden';
      dateInput.name = 'date';
      dateInput.value = selectedDate;
      form.appendChild(dateInput);
    }

    const panelInput = document.createElement('input');
    panelInput.type = 'hidden';
    panelInput.name = 'panel';
    panelInput.value = 'stock_manager';
    form.appendChild(panelInput);

    const hideRatesInput = document.createElement('input');
    hideRatesInput.type = 'hidden';
    hideRatesInput.name = 'hide_rates';
    hideRatesInput.value = '1';
    form.appendChild(hideRatesInput);

    const isSmInput = document.createElement('input');
    isSmInput.type = 'hidden';
    isSmInput.name = 'is_stock_manager';
    isSmInput.value = '1';
    form.appendChild(isSmInput);
    
    document.body.appendChild(form);
    form.submit();
    setTimeout(() => {
      if (document.body.contains(form)) {
        document.body.removeChild(form);
      }
    }, 1000);
  });
}

window.onBsStageChange = function(element) {
  const row = element.closest('.bulk-stock-row');
  const stage = row.querySelector('.bs-stage').value;
  const productSelect = row.querySelector('.bs-product');
  
  const targetType = stage; // 'RAW', 'SEMI', or 'FINISHED'
  const filteredProducts = adminStockProducts.filter(p => p.type === targetType && p.is_active);
  filteredProducts.sort((a, b) => (a.name || '').trim().localeCompare((b.name || '').trim(), undefined, { sensitivity: 'base' }));
  
  // Empty the select and add a blank option for the placeholder
  $(productSelect).empty();
  
  // Add a disabled placeholder option for standard select
  const placeholderOpt = new Option('SELECT PRODUCT...', '', false, false);
  placeholderOpt.disabled = true;
  placeholderOpt.selected = true;
  $(productSelect).append(placeholderOpt);
  
  // Append new options dynamically
  filteredProducts.forEach(p => {
    let t = targetType === 'FINISHED' ? 'FG' : targetType;
    if (p.grades && p.grades.length > 0) {
      p.grades.forEach(g => {
        const val = `${p.id}|${g.name}`;
        const isDef = !g.name || ['NONE', 'N/A', 'NA', 'N / A'].includes(g.name.trim().toUpperCase());
        const gradeText = !isDef ? `_${g.name}` : '';
        const text = `${p.name}${gradeText}(${t})`;
        const opt = new Option(text, val, false, false);
        opt.setAttribute('data-unit', p.unit || 'kg');
        $(productSelect).append(opt);
      });
    } else {
      const val = `${p.id}|NONE`;
      const text = `${p.name}(${t})`;
      const opt = new Option(text, val, false, false);
      opt.setAttribute('data-unit', p.unit || 'kg');
      $(productSelect).append(opt);
    }
  });
  
  $(productSelect).off('change').on('change', function() {
    onBsProductChange(this);
  });
  
  onBsProductChange(productSelect);
};

window.onBsProductChange = function(element) {
  if (!element) return;
  const row = element.closest('.bulk-stock-row');
  const val = element.value;
  if (!val) return;
  const [productId, gradeName] = val.split('|');
  const prod = (typeof adminStockProducts !== 'undefined' ? adminStockProducts : []).find(p => String(p.id) === String(productId));
  const prodName = prod ? prod.name : 'This product';

  // Prevention: Check if duplicate in another row
  const allRows = document.querySelectorAll('.bulk-stock-row');
  let duplicateCount = 0;
  allRows.forEach(r => {
    const sel = r.querySelector('.bs-product');
    if (sel && sel.value === val) {
      duplicateCount++;
    }
  });

  if (duplicateCount > 1) {
    Swal.fire({
      icon: 'warning',
      title: 'Duplicate Product in Rows',
      html: `<strong>${escapeHtml(prodName)}</strong> is already selected in another row!<br><br>Multiple entries of the same product cannot be added. Please enter the total quantity in one row.`,
      confirmButtonColor: '#f59e0b'
    });
    $(element).val('').trigger('change');
    return;
  }
};

window.toggleStockFormCard = function() {
  const card = document.getElementById('stock-form-card');
  if (card) {
    card.style.display = card.style.display === 'none' ? 'block' : 'none';
    if (card.style.display === 'block') {
      card.scrollIntoView({ behavior: 'smooth' });
    }
  }
};

window.adminSaveBulkStock = function() {
  const btn = document.getElementById('btn-save-stock-card');
  const rows = document.querySelectorAll('.bulk-stock-row');
  
  if (rows.length === 0) {
    Swal.fire('Error', 'No products to add.', 'error');
    return;
  }
  
  const items = [];
  let hasError = false;
  
  rows.forEach(row => {
    const val = row.querySelector('.bs-product').value;
    const [productId, gradeVal] = val ? val.split('|') : ['', 'NONE'];
    let stage = row.querySelector('.bs-stage').value;
    if (stage === 'ALL') {
      const prod = (typeof adminStockProducts !== 'undefined' ? adminStockProducts : []).find(p => String(p.id) === String(productId));
      stage = prod ? ((prod.type === 'FG' || prod.type === 'FINISHED') ? 'FINISHED' : ((prod.type === 'PKG' || prod.type === 'PM' || prod.type === 'PACKAGING') ? 'PACKAGING' : prod.type)) : 'RAW';
    } else if (stage === 'FG') {
      stage = 'FINISHED';
    } else if (stage === 'PKG' || stage === 'PM') {
      stage = 'PACKAGING';
    }
    let grade = gradeVal || 'NONE';
    const alertLimit = parseFloat(row.querySelector('.bs-min-qty').value);
    const rate = parseFloat(row.querySelector('.bs-rate') ? row.querySelector('.bs-rate').value : NaN);
    const note = row.querySelector('.bs-note').value.trim();
    const locInputs = row.querySelectorAll('.loc-qty-input');
    const locations = [];
    locInputs.forEach(input => {
      const qty = parseFloat(input.value) || 0;
      if (qty > 0) {
        locations.push({ name: input.getAttribute('data-loc'), qty: qty });
      }
    });
    
    if (locations.length > 0) {
      items.push({
        product_id: productId,
        stage: stage,
        grade: grade,
        alert_limit: isNaN(alertLimit) ? null : alertLimit,
        rate: isNaN(rate) ? null : rate,
        note: note,
        locations: locations
      });
    } else {
      hasError = true;
    }
  });
  
  if (hasError && items.length === 0) {
    Swal.fire('Error', 'Please fill in product, quantity (>0) and at least one location for all rows.', 'error');
    return;
  }

  // Duplicate product prevention across rows in the batch
  const seenRowKeys = new Set();
  for (const item of items) {
    const prod = (typeof adminStockProducts !== 'undefined' ? adminStockProducts : []).find(p => String(p.id) === String(item.product_id));
    const prodName = prod ? prod.name : `Product #${item.product_id}`;
    const rowKey = `${item.product_id}_${item.grade}`;
    if (seenRowKeys.has(rowKey)) {
      Swal.fire('Duplicate Product', `"${prodName}" is selected in multiple rows. Each product can only be added once per batch.`, 'error');
      return;
    }
    seenRowKeys.add(rowKey);
  }
  
  btn.disabled = true;
  btn.textContent = 'Saving...';
  
  fetch(window.baseUrl + '/' + window.userSlug + '/stock/bulk-add', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': csrfToken,
      'Accept': 'application/json'
    },
    body: JSON.stringify({ items })
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      document.querySelectorAll('.loc-qty-input').forEach(inp => inp.value = '0');
      document.querySelector('.bs-loc-qty').value = '';
      const btnText = document.querySelector('.loc-dropdown-text');
      if (btnText) btnText.innerHTML = '📍 Select Locations <span style="float:right;">▼</span>';

      fetchLiveStock();

      Swal.fire({
        icon: 'success',
        title: 'Stock Saved!',
        text: 'Stock entries added successfully.',
        timer: 1000,
        showConfirmButton: false,
        background: '#ffffff',
        color: '#333333'
      });

      sessionStorage.setItem('keepStockFormOpen', 'true');
      setTimeout(() => location.reload(), 900);
    } else {
      Swal.fire('Error', data.message || 'Something went wrong.', 'error');
    }
  })
  .catch(err => {
    console.error(err);
    Swal.fire('Error', 'Server error while saving.', 'error');
  })
  .finally(() => {
    btn.disabled = false;
    btn.textContent = 'Save Stock';
  });
};

document.addEventListener('input', function(e) {
  if (e.target.classList.contains('loc-qty-input')) {
    const row = e.target.closest('.bulk-stock-row');
    if (!row) return;
    
    const inputs = row.querySelectorAll('.loc-qty-input');
    let total = 0;
    let selectedLocs = [];
    
    inputs.forEach(input => {
      const val = parseFloat(input.value) || 0;
      if (val > 0) {
        total += val;
        selectedLocs.push(input.getAttribute('data-loc'));
      }
    });
    
    const totalInput = row.querySelector('.bs-loc-qty');
    if (totalInput) {
      totalInput.value = total > 0 ? total : '';
    }
    
    const btnText = row.querySelector('.loc-dropdown-text');
    if (btnText) {
      if (selectedLocs.length === 0) {
        btnText.textContent = 'Main Warehouse';
      } else if (selectedLocs.length === 1) {
        btnText.textContent = selectedLocs[0];
      } else {
        btnText.textContent = selectedLocs.length + ' Locations';
      }
    }
  }
});

document.addEventListener('click', function(e) {
  if (!e.target.closest('.custom-location-dropdown')) {
    document.querySelectorAll('.custom-location-dropdown .dropdown-menu').forEach(menu => {
      menu.style.display = 'none';
    });
  }
});

document.addEventListener('DOMContentLoaded', () => {
  const stageSelect = document.querySelector('#single-stock-row .bs-stage');
  if (stageSelect) {
    onBsStageChange(stageSelect);
  }
  updateAllLocationLabels();
});

function addStockRow() {
    const wrapper = document.getElementById('stock-rows-wrapper');
    const firstRow = wrapper.querySelector('.bulk-stock-row');
    const newRow = firstRow.cloneNode(true);
    
    newRow.querySelectorAll('input').forEach(inp => {
        if (inp.type === 'number' || inp.type === 'text') inp.value = '';
    });
    newRow.querySelectorAll('.loc-qty-input').forEach(inp => inp.value = '0');
    
    const dropdownText = newRow.querySelector('.loc-dropdown-text');
    if (dropdownText) dropdownText.textContent = 'Main Warehouse';
    
    const select2Span = newRow.querySelector('.select2-container');
    if (select2Span) select2Span.remove();
    
    const bsProduct = newRow.querySelector('.bs-product');
    if (bsProduct) {
        bsProduct.classList.remove('select2-hidden-accessible');
        bsProduct.removeAttribute('data-select2-id');
        bsProduct.removeAttribute('tabindex');
        bsProduct.removeAttribute('aria-hidden');
    }
    
    newRow.querySelectorAll('select').forEach(sel => {
        sel.selectedIndex = 0;
        sel.removeAttribute('data-select2-id');
    });
    
    const gradeWrapper = newRow.querySelector('.bs-grade-wrapper');
    if (gradeWrapper) gradeWrapper.style.display = 'none';

    let actionsDiv = newRow.querySelector('.row-actions');
    if (!actionsDiv) {
        actionsDiv = document.createElement('div');
        actionsDiv.className = 'row-actions form-group';
        actionsDiv.style.cssText = 'margin:0; display:flex; align-items:flex-end; padding-bottom: 0.1rem;';
        newRow.firstElementChild.appendChild(actionsDiv);
    }
    actionsDiv.innerHTML = `<button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.bulk-stock-row').remove()" style="height: 2rem; padding: 0 0.5rem; background: #dc3545; color: white; border: none; font-weight: bold; line-height: 1;" title="Remove row">✖</button>`;

    newRow.style.borderTop = '1px dashed #d1d5db';
    newRow.style.paddingTop = '1rem';
    newRow.style.marginTop = '1rem';
    newRow.removeAttribute('id');

    wrapper.appendChild(newRow);
    
    const stageSelect = newRow.querySelector('.bs-stage');
    if (typeof onBsStageChange === 'function') {
        onBsStageChange(stageSelect);
    }
}

document.addEventListener('DOMContentLoaded', function() {
  const urlParams = new URLSearchParams(window.location.search);
  if (urlParams.get('low_stock') === '1' || urlParams.get('filter') === 'low') {
    toggleLowStockOnly();
  }

  if (sessionStorage.getItem('keepStockFormOpen') === 'true') {
    const el = document.getElementById('bulk-stock-container');
    if (el) el.style.display = 'block';
    sessionStorage.removeItem('keepStockFormOpen');
  }
});
</script>

<style>
.loc-qty-input::-webkit-outer-spin-button,
.loc-qty-input::-webkit-inner-spin-button {
  -webkit-appearance: none;
  margin: 0;
}
.loc-qty-input {
  -moz-appearance: textfield;
}

.swal-stock-popup,
.swal2-popup.swal-stock-popup {
  background-color: #ffffff !important;
  border: 1px solid #e5e7eb !important;
  border-radius: 16px !important;
  box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5), 0 8px 10px -6px rgba(0, 0, 0, 0.5) !important;
  padding: 1.5rem !important;
}

.swal-stock-popup .swal2-title,
.swal-stock-title,
.swal2-title {
  color: #333333 !important;
  -webkit-text-fill-color: #333333 !important;
  font-weight: 700 !important;
  font-size: 1.35rem !important;
  margin-bottom: 1rem !important;
}

.swal-stock-popup .swal2-html-container,
.swal-stock-popup .swal2-html-container p,
.swal-stock-popup .swal2-html-container div {
  color: #333333 !important;
  -webkit-text-fill-color: #333333 !important;
}

.swal-stock-popup label,
.swal-stock-popup label span,
.swal-stock-popup .export-option-card,
.swal-stock-popup .export-option-card span {
  color: #333333 !important;
  -webkit-text-fill-color: #333333 !important;
  font-size: 0.95rem !important;
  font-weight: 700 !important;
}

.swal-stock-popup .export-option-card {
  display: flex !important;
  align-items: center !important;
  gap: 12px !important;
  cursor: pointer !important;
  background-color: #f9fafb !important;
  border: 1.5px solid #d1d5db !important;
  padding: 12px 16px !important;
  border-radius: 10px !important;
  margin-bottom: 8px !important;
  transition: all 0.2s ease !important;
}

.swal-stock-popup .export-option-card:hover {
  background-color: #f3f4f6 !important;
  border-color: #f59e0b !important;
}

.swal-stock-popup .export-option-card input[type="checkbox"] {
  width: 20px !important;
  height: 20px !important;
  accent-color: #f59e0b !important;
  cursor: pointer !important;
}

.swal-stock-popup .field-label {
  color: #4b5563 !important;
  -webkit-text-fill-color: #4b5563 !important;
  font-size: 0.85rem !important;
  font-weight: 700 !important;
  text-transform: uppercase !important;
  letter-spacing: 0.5px !important;
  margin-bottom: 0.4rem !important;
  display: block !important;
}

.swal-stock-popup input[type="date"],
.swal-stock-popup input[type="text"],
.swal-stock-popup input[type="number"],
.swal-stock-popup select,
.swal-stock-popup textarea {
  background-color: #f9fafb !important;
  border: 1.5px solid #d1d5db !important;
  color: #333333 !important;
  -webkit-text-fill-color: #333333 !important;
  color-scheme: light !important;
  font-size: 0.95rem !important;
  font-weight: 600 !important;
  padding: 0.65rem 0.8rem !important;
  border-radius: 8px !important;
  width: 100% !important;
  box-sizing: border-box !important;
}

.swal-stock-popup input[type="date"]:focus,
.swal-stock-popup input[type="text"]:focus,
.swal-stock-popup input[type="number"]:focus,
.swal-stock-popup select:focus,
.swal-stock-popup textarea:focus {
  border-color: #f59e0b !important;
  box-shadow: 0 0 0 3px rgba(245,158,11,0.25) !important;
  outline: none !important;
}

.swal-stock-popup input[type="date"]::-webkit-calendar-picker-indicator {
  filter: brightness(0) opacity(0.7) !important;
  cursor: pointer !important;
}

.swal2-validation-message {
  background-color: #fee2e2 !important;
  color: #991b1b !important;
  -webkit-text-fill-color: #991b1b !important;
  border: 1px solid #f87171 !important;
  border-radius: 8px !important;
  margin-top: 1rem !important;
}

.swal-confirm-btn-primary {
  background-color: #f59e0b !important;
  color: #000000 !important;
  -webkit-text-fill-color: #000000 !important;
  font-weight: 700 !important;
  border-radius: 8px !important;
  padding: 0.65rem 1.4rem !important;
  border: none !important;
}

.swal-confirm-btn-primary:hover {
  background-color: #d97706 !important;
}

.swal-cancel-btn-secondary {
  background-color: #e5e7eb !important;
  color: #374151 !important;
  -webkit-text-fill-color: #374151 !important;
  font-weight: 600 !important;
  border-radius: 8px !important;
  padding: 0.65rem 1.4rem !important;
  border: none !important;
}

.swal-cancel-btn-secondary:hover {
  background-color: #d1d5db !important;
}

tr.low-stock-no-hover:hover {
  background-color: inherit !important;
  color: inherit !important;
}

.white-orange-card {
    background-color: #ffffff !important;
    border: 1px solid #e5e7eb !important;
    border-radius: 12px !important;
    box-shadow: 0 4px 6px rgba(0,0,0,0.05) !important;
}
.white-orange-card .card-title,
.white-orange-card h4 {
    color: #333333 !important;
    font-weight: 700 !important;
}
.white-orange-card label {
    color: #4b5563 !important;
    font-weight: 600 !important;
}
.white-orange-card input,
.white-orange-card select,
.white-orange-card textarea {
    background-color: #f9fafb !important;
    border: 1px solid #d1d5db !important;
    color: #333333 !important;
    -webkit-text-fill-color: #333333 !important;
}
.white-orange-card input::placeholder,
.white-orange-card textarea::placeholder {
    color: #9ca3af !important;
    -webkit-text-fill-color: #9ca3af !important;
}
.white-orange-card .btn-primary,
.white-orange-card button[type="submit"] {
    background-color: #f59e0b !important;
    color: #ffffff !important;
    -webkit-text-fill-color: #ffffff !important;
    border: none !important;
}
.white-orange-card .btn-secondary,
.white-orange-card button[type="button"] {
    background-color: #e5e7eb !important;
    color: #374151 !important;
    -webkit-text-fill-color: #374151 !important;
    border: none !important;
}
.white-orange-card span {
    color: #333333 !important;
}

.swal-stock-popup * {
    color: #333333 !important;
    -webkit-text-fill-color: #333333 !important;
}
.swal-stock-popup input,
.swal-stock-popup select,
.swal-stock-popup textarea,
.swal-stock-popup option {
    background-color: #ffffff !important;
    color: #333333 !important;
    -webkit-text-fill-color: #333333 !important;
}
.swal-stock-popup input::placeholder,
.swal-stock-popup textarea::placeholder {
    color: #9ca3af !important;
    -webkit-text-fill-color: #9ca3af !important;
}
.swal-stock-popup .swal-cancel-btn-secondary,
.swal-stock-popup .swal-cancel-btn {
    background-color: #e5e7eb !important;
    color: #374151 !important;
    -webkit-text-fill-color: #374151 !important;
}
.swal-stock-popup .swal-confirm-btn-primary,
.swal-stock-popup .swal-confirm-btn,
.swal-stock-popup .swal2-confirm {
    background-color: #f59e0b !important;
    color: #ffffff !important;
    -webkit-text-fill-color: #ffffff !important;
}
</style>
@endsection
