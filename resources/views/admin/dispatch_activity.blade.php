@extends('layouts.admin')

@section('content')
@php
  $currentStatus = strtoupper(trim((string)($pageData['filters']['status'] ?? request('status', 'ALL'))));
  if (!$currentStatus) $currentStatus = 'ALL';
  $dateRange = request('range', $pageData['filters']['range'] ?? 'all');
  $startDate = request('start', request('date_from', $pageData['filters']['start'] ?? ''));
  $endDate = request('end', request('date_to', $pageData['filters']['end'] ?? ''));
  $companyId = request('company_id', $pageData['filters']['company_id'] ?? '');

  $pdfRoute = Route::has(request()->segment(1) . '.dispatch.pdf') 
    ? route(request()->segment(1) . '.dispatch.pdf') 
    : (Route::has('admin.dispatch.pdf') ? route('admin.dispatch.pdf') : url(request()->segment(1) . '/dispatch-activity/pdf'));

  $activityRoute = Route::has(request()->segment(1) . '.dispatch.activity') 
    ? route(request()->segment(1) . '.dispatch.activity') 
    : (Route::has('admin.dispatch.activity') ? route('admin.dispatch.activity') : url(request()->segment(1) . '/dispatch-activity'));
@endphp

<style>
.status-tab-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0.42rem 0.85rem;
  border-radius: 7px;
  font-size: 0.82rem;
  font-weight: 700;
  text-decoration: none;
  color: #4b5563;
  transition: all 0.2s ease;
  white-space: nowrap;
  text-transform: uppercase;
}
.status-tab-btn:hover {
  color: #111827;
  background: #f3f4f6;
}
.status-tab-btn .tab-badge {
  font-size: 0.72rem;
  font-weight: 700;
  padding: 1px 6px;
  border-radius: 10px;
  background: #f3f4f6;
  border: 1px solid #e5e7eb;
  color: #4b5563;
}

/* Active Tab Styles */
.status-tab-btn.active-all {
  background: var(--primary, #D88A00);
  color: #000000 !important;
  font-weight: 700;
}
.status-tab-btn.active-all .tab-badge {
  background: rgba(0, 0, 0, 0.18);
  border-color: transparent;
  color: #000000;
}

.status-tab-btn.active-pending {
  background: #ef4444;
  color: #ffffff !important;
  font-weight: 700;
}
.status-tab-btn.active-pending .tab-badge {
  background: rgba(0, 0, 0, 0.22);
  border-color: transparent;
  color: #ffffff;
}

.status-tab-btn.active-partial {
  background: #f59e0b;
  color: #ffffff !important;
  font-weight: 700;
}
.status-tab-btn.active-partial .tab-badge {
  background: rgba(0, 0, 0, 0.22);
  border-color: transparent;
  color: #ffffff;
}

.status-tab-btn.active-done {
  background: #16a34a;
  color: #ffffff !important;
  font-weight: 700;
}
.status-tab-btn.active-done .tab-badge {
  background: rgba(0, 0, 0, 0.22);
  border-color: transparent;
  color: #ffffff;
}

.status-tab-btn.active-cancelled {
  background: #dc2626;
  color: #ffffff !important;
  font-weight: 700;
}
.status-tab-btn.active-cancelled .tab-badge {
  background: rgba(0, 0, 0, 0.22);
  border-color: transparent;
  color: #ffffff;
}

@media (max-width: 768px) {
  .dispatch-item-badges {
    grid-template-columns: repeat(2, 1fr) !important;
    width: 100% !important;
  }
  .dispatch-filter-row {
    flex-direction: column !important;
    align-items: stretch !important;
  }
  .status-tabs-wrapper {
    justify-content: center !important;
    width: 100%;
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

/* Admin Dispatch Activity Smart Search & Select2 Styles */
#act-smart-search {
  padding-left: 2.35rem !important;
  padding-right: 2.3rem !important;
}
.act-filters-grid .select2-container {
  width: 100% !important;
}
.act-filters-grid .select2-container--default .select2-selection--single {
  height: 43px !important;
  border-radius: 8px !important;
  border: 1px solid var(--border-soft, #DDCFAF) !important;
  background: var(--input-bg, #ffffff) !important;
  display: flex !important;
  align-items: center !important;
}
.act-filters-grid .select2-container--default .select2-selection--single .select2-selection__rendered {
  color: var(--text-main, #333) !important;
  font-weight: 600 !important;
  font-size: 0.88rem !important;
  padding-left: 10px !important;
  padding-right: 36px !important;
  line-height: 41px !important;
}
.act-filters-grid .select2-container--default .select2-selection--single .select2-selection__arrow {
  height: 41px !important;
  right: 6px !important;
}
.act-filters-grid .select2-container--default .select2-selection--single .select2-selection__clear {
  color: #dc2626 !important;
  font-size: 1.15rem !important;
  margin-right: 6px !important;
}
html.dark-mode #act-smart-search {
  background: rgba(255, 255, 255, 0.05) !important;
  border-color: rgba(255, 255, 255, 0.16) !important;
  color: #ffffff !important;
}
html.dark-mode #act-smart-search::placeholder {
  color: #9ca3af !important;
}
html.dark-mode .act-filters-grid .select2-container--default .select2-selection--single {
  background: rgba(255, 255, 255, 0.05) !important;
  border-color: rgba(255, 255, 255, 0.16) !important;
}
html.dark-mode .act-filters-grid .select2-container--default .select2-selection--single .select2-selection__rendered {
  color: #f3f4f6 !important;
}
@media (max-width: 640px) {
  .act-filters-grid {
    grid-template-columns: 1fr !important;
    gap: 8px !important;
  }
  .act-smart-search-bar-row {
    flex-wrap: wrap !important;
  }
  .act-smart-search-actions {
    width: 100%;
    display: flex;
    gap: 8px;
  }
  .act-smart-search-actions .btn {
    flex: 1;
    justify-content: center;
    min-height: 40px;
    padding: 0.55rem 1rem !important;
  }
}
.dispatch-history-card {
  border: 1.5px solid #000000 !important;
}
.dispatch-history-card.dispatch-card-cancelled {
  border: 1.5px solid #000000 !important;
  border-left: 4px solid #dc2626 !important;
}
</style>

<div style="padding:1.5rem;">
  <!-- Title and PDF Export Bar -->
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.2rem; flex-wrap:wrap; gap:1rem;">
    <h2 style="margin:0;">🚚 Dispatch Order Activity</h2>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
      @if(empty($isReadOnly))
        <input type="file" id="act-bulk-restore-lr-input" accept=".zip,.jpg,.jpeg,.png,.webp,image/*" multiple style="display:none;" onchange="restoreActivityLrArchiveUpload(event)">
        <input type="file" id="act-single-lr-upload-input" accept="image/jpeg,image/jpg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf" style="display:none;" onchange="handleActivitySingleLrUpload(event)">
        <button type="button" class="btn btn-sm" onclick="autoRecoverActivityLrs(this)" style="width:auto; padding:0.6rem 1rem; background:#2563eb; color:#ffffff !important; border:none; border-radius:6px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:5px;" title="Scan server disk folders and database backups to recover all LR images">
          🔄 Auto-Recover LRs
        </button>
        <button type="button" class="btn btn-sm" onclick="document.getElementById('act-bulk-restore-lr-input').click()" style="width:auto; padding:0.6rem 1rem; background:#0284c7; color:#ffffff !important; border:none; border-radius:6px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:5px;" title="Upload Hostinger backup .zip or LR_*.jpg files to restore missing historical LRs">
          📦 Restore LR Backup
        </button>
      @endif
      <button type="button" class="btn" onclick="window.downloadPdfAsync('{{ $pdfRoute }}', {{ json_encode(request()->all()) }}, this)" style="width:auto; padding:0.6rem 1.2rem; background:var(--secondary); cursor:pointer;">
        📥 Download PDF Report
      </button>
    </div>
  </div>

  <!-- Filter Card with Date Range, Company Smart Search, Order Smart Search & Status Tabs -->
  <div class="card" style="padding:1.1rem 1.2rem; margin-bottom:1.5rem; background:var(--bg-card, #ffffff); border:1px solid var(--border-soft, #e5e7eb); border-radius:12px; box-shadow:0 1px 3px rgba(0,0,0,0.04);">
    <form id="act-filter-form" method="GET" action="{{ $activityRoute }}" style="display:flex; flex-direction:column; gap:10px; margin-bottom:12px;">
      <input type="hidden" name="status" id="act-status-input" value="{{ $currentStatus }}">

      <!-- 2 Dropdown Filters in 1 Line: Date Range & Company Name (Select2 Smart Search) -->
      <div class="act-filters-grid" style="display:grid; grid-template-columns: 1fr 1fr; gap:10px; align-items:center;">

        <!-- 1st: Date Range Filter -->
        <div>
          <select name="range" onchange="this.form.submit()" style="width:100%; height:43px; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, #ffffff); color:var(--text-main, #333); font-weight:600; font-size:0.88rem;">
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
          <select name="company_id" id="act-company-select" style="width:100%; padding:0.65rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, #ffffff); color:var(--text-main, #333); font-weight:600; font-size:0.88rem;">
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
          <input type="date" name="start" value="{{ $startDate }}" onchange="this.form.submit()" title="From Date"
            style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, #ffffff); color:var(--text-main, #333);">
          <input type="date" name="end" value="{{ $endDate }}" onchange="this.form.submit()" title="To Date"
            style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, #ffffff); color:var(--text-main, #333);">
        </div>
      @endif

      <!-- Smart Search Bar & Action Buttons -->
      <div style="display:flex; flex-direction:column; gap:4px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
          <label for="act-smart-search" style="margin:0; font-size:0.78rem; font-weight:700; color:var(--text-main, #374151); display:inline-flex; align-items:center; gap:5px;">
            <span style="color:var(--primary, #D88A00);">🔍</span>
            <span>Smart Search</span>
          </label>
          <span style="font-size:0.73rem; color:var(--text-muted, #64748b); font-weight:500;">Type Order #, DSP #, Customer, LR No., Vehicle, Transporter, Sales, or Item</span>
        </div>
        <div class="act-smart-search-bar-row" style="display:flex; gap:8px; align-items:stretch;">
          <div style="position:relative; flex:1;" id="act-smart-search-container">
            <div style="position:relative; display:flex; align-items:center;">
              <svg style="position:absolute; left:12px; width:17px; height:17px; color:#9ca3af; pointer-events:none;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
              </svg>
              <input type="text"
                     name="q"
                     id="act-smart-search"
                     placeholder="🔍 Smart search Order #ID, DSP #ID, Customer, LR no., transporter, items..."
                     value="{{ request('q') }}"
                     autocomplete="off"
                     oninput="onActSmartSearchInput(this.value)"
                     onkeydown="onActSmartSearchKeydown(event)"
                     style="width:100%; padding:0.65rem 2.3rem 0.65rem 2.35rem; font-size:0.9rem; border-radius:8px; border:1.5px solid var(--border-soft, #d1d5db); background:var(--input-bg, #ffffff); color:var(--text-main, #111827); font-weight:600; outline:none;">
              <button type="button"
                      id="act-smart-search-clear"
                      onclick="clearActSmartSearch()"
                      style="display:{{ trim((string)request('q')) !== '' ? 'block' : 'none' }}; position:absolute; right:9px; background:none; border:none; color:#9ca3af; font-size:1.25rem; cursor:pointer; padding:0 4px; line-height:1;"
                      title="Clear smart search">&times;</button>
            </div>
          </div>
          <div class="act-smart-search-actions" style="display:flex; gap:8px; align-items:stretch;">
            <button type="submit" class="btn" style="width:auto; padding:0 1.1rem; font-size:0.85rem; white-space:nowrap;">🔍 Filter</button>
            <a href="{{ $activityRoute }}" class="btn" style="width:auto; padding:0 1rem; font-size:0.85rem; background:#ffffff; border:1px solid #e5e7eb; color:var(--text-main, #111827); text-decoration:none; display:inline-flex; align-items:center; white-space:nowrap;">🔄 Reset</a>
          </div>
        </div>
        <div id="act-smart-search-feedback" style="display:none; font-size:0.78rem; color:var(--text-muted, #64748b); font-weight:600; padding-top:4px; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
          <span id="act-smart-search-feedback-text"></span>
          <button type="submit" id="act-smart-search-all-btn" style="display:none; background:none; border:none; color:var(--primary, #D88A00); font-weight:700; cursor:pointer; font-size:0.78rem; padding:0;">🔍 Search across all pages →</button>
        </div>
      </div>
    </form>

    <!-- Bottom Row: Status Tabs & Orders Count -->
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; border-top:1px solid #f1f5f9; padding-top:12px;">
      <div class="status-tabs-wrapper" style="display:inline-flex; align-items:center; background:#ffffff; padding:4px; border-radius:10px; border:1px solid #e5e7eb; box-shadow:0 1px 3px rgba(0,0,0,0.04); gap:4px; flex-wrap:wrap;">
        <!-- All -->
        <a href="{{ request()->fullUrlWithQuery(['status' => 'ALL', 'page' => 1]) }}"
           class="status-tab-btn {{ in_array($currentStatus, ['', 'ALL']) ? 'active-all' : '' }}" title="Show All Orders">
          ALL <span class="tab-badge">{{ $pageData['statusCounts']['ALL'] ?? 0 }}</span>
        </a>
        <!-- Pending -->
        <a href="{{ request()->fullUrlWithQuery(['status' => 'PENDING', 'page' => 1]) }}"
           class="status-tab-btn {{ $currentStatus === 'PENDING' ? 'active-pending' : '' }}" title="Filter Pending Orders">
          PENDING <span class="tab-badge">{{ $pageData['statusCounts']['PENDING'] ?? 0 }}</span>
        </a>
        <!-- Partial -->
        <a href="{{ request()->fullUrlWithQuery(['status' => 'PARTIAL', 'page' => 1]) }}"
           class="status-tab-btn {{ in_array($currentStatus, ['PARTIAL', 'PARTIAL_PENDING', 'PARTIAL_DISPATCH']) ? 'active-partial' : '' }}" title="Filter Partial Orders">
          PARTIAL <span class="tab-badge">{{ $pageData['statusCounts']['PARTIAL'] ?? 0 }}</span>
        </a>
        <!-- Fully Dispatched -->
        <a href="{{ request()->fullUrlWithQuery(['status' => 'FULLY_DISPATCH', 'page' => 1]) }}"
           class="status-tab-btn {{ in_array($currentStatus, ['FULLY_DISPATCH', 'FULLY_DISPATCHED', 'DONE']) ? 'active-done' : '' }}" title="Filter Fully Dispatched Orders">
          FULLY DISPATCHED <span class="tab-badge">{{ $pageData['statusCounts']['FULLY_DISPATCH'] ?? 0 }}</span>
        </a>
        <!-- Cancelled -->
        <a href="{{ request()->fullUrlWithQuery(['status' => 'CANCELLED', 'page' => 1]) }}"
           class="status-tab-btn {{ $currentStatus === 'CANCELLED' ? 'active-cancelled' : '' }}" title="Filter Cancelled Orders">
          CANCELLED <span class="tab-badge">{{ $pageData['statusCounts']['CANCELLED'] ?? 0 }}</span>
        </a>
      </div>

      <div style="font-size:0.85rem; color:var(--text-muted); font-weight:600;">
        Showing <strong>{{ $pageData['orders']->total() }}</strong> {{ $pageData['orders']->total() == 1 ? 'order' : 'orders' }}
      </div>
    </div>
  </div>

  <!-- Orders Card Accordion List -->
  @if($pageData['orders']->isEmpty())
    <div class="card" style="padding:3rem; text-align:center; color:var(--text-muted); border-radius:12px; background:var(--bg-card, #ffffff); border:1px solid var(--border-soft, #e5e7eb);">
      <p style="margin:0; font-size:1rem;">No orders found matching the selected filter criteria.</p>
    </div>
  @else
    <div style="display:flex; flex-direction:column; gap:10px;">
      @foreach($pageData['orders'] as $order)
        @php
          $orderDate = $order->date ? \Carbon\Carbon::parse($order->date) : $order->created_at;
          $rawSt = strtoupper(trim((string)($order->dispatch_status ?? $order->status ?? 'PENDING')));
          $isCancelled = strtoupper(trim((string)($order->status ?? ''))) === 'CANCELLED';
          
          $totalOrderQty = (float) $order->items->sum('quantity');
          $totalDispatchedQty = (float) $order->items->sum('dispatched_qty');
          $totalRemainingQty = max(0, $totalOrderQty - $totalDispatchedQty);

          $statusBadge = '';
          if ($isCancelled) {
            $statusBadge = '<span class="badge" style="font-size:0.72rem; background:#dc2626; color:#ffffff !important; padding:3px 9px; border-radius:5px; font-weight:700; letter-spacing:0.3px;">CANCELLED</span>';
          } elseif (in_array($rawSt, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED', 'FULLY_DISPATCHED']) || ($totalOrderQty > 0 && $totalRemainingQty <= 0)) {
            $statusBadge = '<span class="badge" style="font-size:0.72rem; background:#16a34a; color:#ffffff !important; padding:3px 9px; border-radius:5px; font-weight:700; letter-spacing:0.3px;">FULLY DISPATCHED</span>';
          } elseif (in_array($rawSt, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIAL PENDING', 'PARTIAL_PENDING', 'PARTIAL_DISPATCH', 'PARTIALLY DISPATCHED']) || ($totalDispatchedQty > 0 && $totalRemainingQty > 0)) {
            $statusBadge = '<span class="badge" style="font-size:0.72rem; background:#f59e0b; color:#ffffff !important; padding:3px 9px; border-radius:5px; font-weight:700; letter-spacing:0.3px;">PARTIAL</span>';
          } else {
            $statusBadge = '<span class="badge" style="font-size:0.72rem; background:#ef4444; color:#ffffff !important; padding:3px 9px; border-radius:5px; font-weight:700; letter-spacing:0.3px;">PENDING</span>';
          }

          $orderTotal = (float)($order->total ?: $order->items->sum(fn($i) => (float)$i->quantity * (float)$i->price));
          $companyName = strtoupper($order->company?->name ?? 'N/A');
          $salesPerson = strtoupper($order->creator?->name ?? 'N/A');
          $effectiveTransporter = $order->transporter;
          if (!$effectiveTransporter || in_array(strtoupper(trim($effectiveTransporter->name ?? '')), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
              $latestLogWithTrans = $order->dispatchLogs ? $order->dispatchLogs->sortByDesc('id')->first(fn($l) => $l->transporter && !in_array(strtoupper(trim($l->transporter->name ?? '')), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) : null;
              if ($latestLogWithTrans) {
                  $effectiveTransporter = $latestLogWithTrans->transporter;
              }
          }
          $transportName = strtoupper($effectiveTransporter?->name ?? 'N/A');

          $diffDays = null;
          $dueDaysBadge = '';
          $dueDateFormatted = $order->due_date ? \Carbon\Carbon::parse($order->due_date)->format('d M Y') : null;
          $isOrderDone = in_array($rawSt, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED', 'FULLY_DISPATCHED']) || ($totalOrderQty > 0 && $totalRemainingQty <= 0);

          if ($order->due_date) {
              if ($isCancelled) {
                  $dueDaysBadge = '<span class="due-days-badge" style="background:#fef2f2; border:1px solid #fecaca; color:#dc2626 !important;">Cancelled</span>';
              } elseif (!$isOrderDone) {
                  $diffDays = (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($order->due_date)->startOfDay(), false);
                  if ($diffDays < 0) {
                      $days = abs($diffDays);
                      $dueDaysBadge = '<span class="due-days-badge overdue">' . $days . ' ' . ($days === 1 ? 'day' : 'days') . ' overdue</span>';
                  } elseif ($diffDays === 0) {
                      $dueDaysBadge = '<span class="due-days-badge today">Due today</span>';
                  } else {
                      $dueDaysBadge = '<span class="due-days-badge upcoming">' . $diffDays . ' ' . ($diffDays === 1 ? 'day' : 'days') . ' left</span>';
                  }
              } else {
                  $dueDaysBadge = '<span class="due-days-badge done">Dispatched</span>';
              }
          }

          // Resolve dispatch date & logs
          $sortedLogs = $order->dispatchLogs ? $order->dispatchLogs->sortByDesc('created_at')->values() : collect();
          $latestDispatchLog = $sortedLogs->first() ?? $order->dispatchLog;
          $dispatchDate = null;
          $dispatchDateTime = null;

          if ($latestDispatchLog && $latestDispatchLog->created_at) {
              $dispatchDate = $latestDispatchLog->created_at->timezone('Asia/Kolkata')->format('d M Y');
              $dispatchDateTime = $latestDispatchLog->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A');
          } elseif ($latestDispatchLog && !empty($latestDispatchLog->date)) {
              $dCarbon = \Carbon\Carbon::parse($latestDispatchLog->date)->timezone('Asia/Kolkata');
              $dispatchDate = $dCarbon->format('d M Y');
              $dispatchDateTime = $dCarbon->format('d M Y, h:i A');
          } elseif ($isOrderDone || $totalDispatchedQty > 0) {
              $fallbackDate = $order->updated_at ?? $order->created_at;
              if ($fallbackDate) {
                  $dispatchDate = $fallbackDate->timezone('Asia/Kolkata')->format('d M Y');
                  $dispatchDateTime = $fallbackDate->timezone('Asia/Kolkata')->format('d M Y, h:i A');
              }
          }

          $actSlug = request()->segment(1) ?: 'admin';
          $orderLrInfo = $pageData['orderLrData'][$order->id]
              ?? \App\Http\Controllers\DispatchController::collectOrderLrCopies($order, $actSlug);
          $orderLrCopies = $orderLrInfo['lrCopies'] ?? [];
          $orderLrModes = $orderLrInfo['lrModes'] ?? [];
          $orderLrModeLabels = collect($orderLrModes)->pluck('lrTypeLabel')->filter()->unique()->values()->all();
          $orderMissingLogs = $orderLrInfo['missingLogs'] ?? [];
          $orderLrCount = count($orderLrCopies);
          $isOrderDispatchedForLr = !$isCancelled && (
              $isOrderDone
              || in_array($rawSt, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIAL PENDING', 'PARTIAL_PENDING', 'PARTIAL_DISPATCH', 'PARTIALLY DISPATCHED'], true)
              || $totalDispatchedQty > 0
              || $sortedLogs->isNotEmpty()
          );
          $isLrPending = ($orderLrCount === 0 && empty($orderMissingLogs) && empty($orderLrModeLabels) && $isOrderDispatchedForLr);
        @endphp

        <div class="card dispatch-history-card {{ $isCancelled ? 'dispatch-card-cancelled' : '' }}" style="margin-bottom:0; padding:0; overflow:hidden; border-radius:12px; border:1.5px solid #000000; background:{{ $isCancelled ? '#fffafb' : 'var(--bg-card, #ffffff)' }}; {{ $isCancelled ? 'border-left: 4px solid #dc2626;' : '' }} box-shadow:0 1px 3px rgba(0,0,0,0.04); transition:all 0.2s ease;" data-order-id="{{ $order->id }}">
          <!-- Clickable Header Row -->
          <div onclick="toggleReportAccordion('act-acc-{{ $order->id }}', this)" style="cursor:pointer; padding:1.1rem; display:flex; justify-content:space-between; align-items:center; user-select:none;">
            <div style="flex:1; padding-right:15px;">
              <div style="font-weight:600; font-size:1rem; color:var(--text-main); line-height:1.3; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <span>ORDER #{{ $order->id }} - {{ $companyName }}</span>
                @if($isCancelled)
                  <span class="badge" style="font-size:0.72rem; background:#dc2626; color:#ffffff !important; padding:2px 8px; border-radius:4px; font-weight:700; letter-spacing:0.3px; display:inline-flex; align-items:center; gap:4px;">
                    CANCELLED
                  </span>
                @endif
                @if($orderLrCount > 0)
                  <span class="badge" style="font-size:0.68rem; background:#0284c7; color:#ffffff !important; padding:2px 8px; border-radius:4px; font-weight:700; letter-spacing:0.3px;">
                    📷 {{ $orderLrCount }} {{ $orderLrCount === 1 ? 'LR' : 'LRs' }}
                  </span>
                @elseif(!empty($orderMissingLogs))
                  <span class="badge" style="font-size:0.68rem; background:#d97706; color:#ffffff !important; padding:2px 8px; border-radius:4px; font-weight:700; letter-spacing:0.3px;">
                    ⚠️ LR MISSING
                  </span>
                @endif
                @if(!empty($orderLrModeLabels))
                  <span class="badge" style="font-size:0.68rem; background:#fffbeb; color:#92400e !important; border:1px solid #f59e0b; padding:2px 8px; border-radius:4px; font-weight:800; letter-spacing:0.3px;">
                    🚚 {{ implode(', ', $orderLrModeLabels) }}
                  </span>
                @elseif($isLrPending)
                  <span class="badge" style="font-size:0.68rem; background:#dc2626 !important; color:#ffffff !important; padding:2px 8px; border-radius:4px; font-weight:700; letter-spacing:0.3px;">
                    LR PENDING
                  </span>
                @endif
              </div>
              <div style="margin-top:6px; font-size:0.8rem; color:var(--text-muted); display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                <span>SALES BY: <strong style="color:var(--text-main, #111827);">{{ $salesPerson }}</strong></span>
                <span>•</span>
                <span>TRANSPORTER: {{ $transportName }}</span>
                <span>•</span>
                <span>ORDERED: {{ $orderDate ? $orderDate->timezone('Asia/Kolkata')->format('d M Y, h:i A') : 'N/A' }}</span>
                <span>•</span>
                <span class="highlight-expected-delivery">EXPECTED DELIVERY DATE: {{ $dueDateFormatted ?: 'NOT SPECIFIED' }}{!! $dueDaysBadge !!}</span>
                @if(!empty($dispatchDate))
                  <span>•</span>
                  <span class="highlight-dispatch-date">
                    DISPATCH DATE: <strong style="color:var(--text-main, #111827); font-weight:800; margin-left:3px;">{{ $dispatchDate }}</strong>
                    @if($sortedLogs->count() > 1)
                      <span style="font-size:0.7rem; color:var(--text-muted); font-weight:600; margin-left:2px;">(Latest)</span>
                    @endif
                  </span>
                @endif
              </div>
            </div>
            <div style="display:flex; align-items:center; gap:12px; text-align:right; flex-wrap:nowrap;">
              <div style="display:flex; flex-direction:column; gap:5px; align-items:flex-end;">
                <div style="font-weight:700; font-size:1.1rem; color:var(--primary, #D88A00);">₹{{ number_format($orderTotal, 2) }}</div>
                {!! $statusBadge !!}
              </div>
              <div class="acc-chevron" style="transition:transform 0.25s ease; color:var(--text-muted); display:flex; align-items:center;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="6 9 12 15 18 9"></polyline>
                </svg>
              </div>
            </div>
          </div>

          <!-- Expandable Details Dropdown / Collapsible -->
          <div id="act-acc-{{ $order->id }}" class="act-accordion-content" style="display:none; padding:1.2rem; border-top:1px solid #f3f4f6; background:#ffffff;">
            @if($isCancelled)
              <div style="margin-bottom:1rem; padding:8px 12px; background:#fef2f2; border:1px solid #fecaca; border-radius:6px; color:#dc2626; font-size:0.85rem; font-weight:700; display:flex; align-items:center; gap:8px;">
                <span>⚠️ This order was cancelled in Sales.</span>
              </div>
            @endif
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px, 1fr)); gap:1rem; margin-bottom:1rem;">
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Order Status</div>
                @if($isCancelled)
                  <span class="badge" style="font-size:0.72rem; background:#dc2626; color:#ffffff !important; padding:2px 8px; border-radius:4px; font-weight:700;">CANCELLED</span>
                @else
                  <span style="font-weight:700; font-size:0.85rem; color:#16a34a;">ACTIVE ({{ $order->status ?: 'OPEN' }})</span>
                @endif
              </div>
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Order ID</div>
                <div style="display:flex; align-items:center; gap:8px;">
                  <span style="font-weight:700;">#{{ $order->id }}</span>
                  <a href="{{ url(request()->segment(1) . '/sales/order/pdf/' . $order->id) }}" target="_blank" onclick="event.stopPropagation()" class="btn btn-sm" style="width:auto; padding:0.2rem 0.55rem; font-size:0.72rem; text-decoration:none; display:inline-flex; align-items:center; gap:3px; font-weight:600; background:var(--primary, #D88A00); color:#000000; border-radius:4px;">
                    📄 Order PDF
                  </a>
                </div>
              </div>
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Date & Time</div>
                <div style="font-size:0.85rem; font-weight:500;">{{ $orderDate ? $orderDate->timezone('Asia/Kolkata')->format('d M Y, h:i:s A') : 'N/A' }}</div>
              </div>
              <div style="background:rgba(2, 132, 199, 0.08); padding:8px 12px; border-radius:8px; border:1px solid rgba(2, 132, 199, 0.25);">
                <div style="color:#0284c7 !important; font-size:0.72rem; text-transform:uppercase; font-weight:800; letter-spacing:0.3px;">Expected Delivery Date</div>
                <div style="font-size:1.05rem; font-weight:800; color:#0284c7 !important; margin-top:2px;">{{ $dueDateFormatted ?: 'NOT SPECIFIED' }}</div>
                @if($dueDaysBadge)
                  <div style="margin-top:4px;">{!! $dueDaysBadge !!}</div>
                @endif
              </div>
              <div style="background:rgba(22, 163, 74, 0.08); padding:8px 12px; border-radius:8px; border:1px solid rgba(22, 163, 74, 0.25);">
                <div style="color:#16a34a !important; font-size:0.72rem; text-transform:uppercase; font-weight:800; letter-spacing:0.3px;">Dispatch Date</div>
                <div style="font-size:1.05rem; font-weight:800; color:{{ !empty($dispatchDate) ? '#16a34a !important' : 'var(--text-muted)' }}; margin-top:2px;">
                  {{ $dispatchDateTime ?? ($dispatchDate ?? 'Not Dispatched') }}
                </div>
                @if($sortedLogs->count() > 1)
                  <div style="font-size:0.72rem; color:var(--text-muted); font-weight:600; margin-top:4px;">
                    Latest of {{ $sortedLogs->count() }} rounds
                  </div>
                @endif
              </div>
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Company</div>
                <div style="font-weight:600; font-size:0.9rem;">{{ $companyName }}</div>
              </div>
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Sales By</div>
                <div style="font-weight:600; font-size:0.9rem; color:var(--text-main, #111827);">{{ $salesPerson }}</div>
              </div>
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Transport</div>
                <div style="font-weight:600; font-size:0.9rem;">{{ $transportName }}</div>
              </div>
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Total Order Qty</div>
                <div style="font-weight:700; font-size:0.95rem;">{{ number_format($totalOrderQty, 3) }} kg</div>
              </div>
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Dispatched Qty</div>
                <div style="font-weight:700; font-size:0.95rem; color:#16a34a;">{{ number_format($totalDispatchedQty, 3) }} kg</div>
              </div>
              <div>
                <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; font-weight:600; margin-bottom:3px;">Remaining Qty</div>
                <div style="font-weight:700; font-size:0.95rem; color:#ef4444;">{{ number_format($totalRemainingQty, 3) }} kg</div>
              </div>
            </div>

            @if($sortedLogs->count() > 1)
              <div style="margin-bottom:1rem; padding:0.75rem 1rem; background:rgba(37,99,235,0.05); border:1px solid rgba(37,99,235,0.2); border-radius:8px;">
                <div style="font-size:0.78rem; font-weight:700; color:#2563eb; text-transform:uppercase; margin-bottom:6px;">
                  📦 Dispatch History ({{ $sortedLogs->count() }} Rounds)
                </div>
                <div style="display:flex; flex-wrap:wrap; gap:8px;">
                  @foreach($sortedLogs as $dLog)
                    @php
                      $hasThisRoundLr = collect($orderLrCopies)->contains(fn($c) => (int) ($c['logId'] ?? 0) === (int) $dLog->id);
                    @endphp
                    <div style="font-size:0.8rem; background:var(--card-bg, rgba(255,255,255,0.05)); padding:4px 10px; border-radius:6px; border:1px solid var(--border-soft, rgba(0,0,0,0.1)); display:inline-flex; align-items:center; gap:6px;">
                      <span style="font-weight:700; color:#0284c7;">DSP-{{ str_pad($dLog->id, 4, '0', STR_PAD_LEFT) }}</span>
                      <span style="color:var(--text-muted);">•</span>
                      <span style="font-weight:600; color:var(--text-main);">{{ $dLog->created_at ? $dLog->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') : ($dLog->date ? \Carbon\Carbon::parse($dLog->date)->format('d M Y') : 'N/A') }}</span>
                      @if($dLog->user)
                        <span style="color:var(--text-muted); font-size:0.75rem;">by {{ $dLog->user->name }}</span>
                      @endif
                      @if($hasThisRoundLr)
                        <span style="background:rgba(22,163,74,0.12); color:#15803d; font-size:0.7rem; font-weight:700; padding:1px 6px; border-radius:4px;">📷 LR</span>
                      @endif
                      @php $roundLrModeLbl = \App\Models\DispatchLog::lrTypeLabel($dLog->lr_type ?? null); @endphp
                      @if($roundLrModeLbl)
                        <span style="background:#fffbeb; color:#92400e; border:1px solid #f59e0b; font-size:0.7rem; font-weight:800; padding:1px 6px; border-radius:4px;">🚚 {{ $roundLrModeLbl }}</span>
                      @endif
                    </div>
                  @endforeach
                </div>
              </div>
            @endif

            <!-- Dispatch User Info & LR Copies (across ALL rounds) -->
            @php
              $lastLog = $latestDispatchLog ?? ($order->dispatchLog ?? $order->dispatchLogs?->last());
            @endphp
            @if($lastLog)
              <div style="margin-bottom:1rem; padding:8px 12px; background:#f9fafb; border:1px solid #f3f4f6; border-radius:6px; display:flex; align-items:center; gap:16px; font-size:0.82rem; flex-wrap:wrap;">
                @if($lastLog->user)
                  <span style="color:var(--text-muted);">Dispatched by: <strong style="color:var(--text-main);">{{ $lastLog->user->name }}</strong></span>
                @endif
                @if($lastLog->created_at)
                  <span style="color:var(--text-muted);">Dispatch Date & Time: <strong style="color:#16a34a;">{{ $lastLog->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</strong></span>
                @endif
                @if(!empty($lastLog->driver_no) && !in_array(strtoupper(trim($lastLog->driver_no)), ['N/A', 'NA', '—', '-'], true))
                  <span style="color:var(--text-muted);">Driver: <strong style="color:var(--text-main);">{{ $lastLog->driver_no }}</strong></span>
                @endif
                @php
                  $actDispVehicle = !empty($lastLog->vehicle_no) ? $lastLog->vehicle_no : ($lastLog->transporter?->vehicles ?? null);
                @endphp
                @if(!empty($actDispVehicle) && !in_array(strtoupper(trim($actDispVehicle)), ['N/A', 'NA', '—', '-'], true))
                  <span style="color:var(--text-muted);">Vehicle: <strong style="color:var(--text-main);">{{ $actDispVehicle }}</strong></span>
                @endif
                @if(!empty($orderLrModeLabels))
                  <span style="color:var(--text-muted);">LR Copy: <strong style="color:#92400e; background:#fffbeb; border:1px solid #f59e0b; padding:1px 7px; border-radius:4px;">🚚 {{ implode(', ', $orderLrModeLabels) }}</strong></span>
                @endif
                @if($orderLrCount > 0)
                  @php
                    $firstLrIsPdf = !empty($orderLrCopies[0]['isPdf']);
                  @endphp
                  <a href="javascript:void(0)" onclick="app.viewLrCopy('{{ $orderLrCopies[0]['viewUrl'] }}', '{{ $orderLrCopies[0]['downloadUrl'] }}', {{ $firstLrIsPdf ? 'true' : 'false' }}, '{{ addslashes($orderLrCopies[0]['fileName'] ?? 'LR_Copy') }}')" style="color:var(--primary, #D88A00); font-weight:700; text-decoration:none; display:inline-flex; align-items:center; gap:4px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    {{ $orderLrCount === 1 ? 'View LR Copy' : 'View LR Copy (' . $orderLrCount . ' Available)' }}
                  </a>
                @elseif(!empty($orderMissingLogs))
                  <span style="color:#d97706; font-weight:600; font-size:0.78rem;">⚠️ LR File Missing ({{ collect($orderMissingLogs)->pluck('dispatchId')->implode(', ') }})</span>
                @elseif($isLrPending)
                  <span class="badge" style="font-size:0.68rem; background:#dc2626 !important; color:#ffffff !important; padding:2px 8px; border-radius:4px; font-weight:700; letter-spacing:0.3px;">LR PENDING</span>
                @endif
              </div>
            @endif

            @if($orderLrCount > 0)
              <div style="margin-bottom:1rem; padding:1rem; background:#f0f9ff; border:1px solid #bae6fd; border-radius:8px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
                  <div style="font-size:0.82rem; font-weight:700; color:#0369a1; display:flex; align-items:center; gap:8px;">
                    <span>📷 Dispatched LR Copies for Order #{{ $order->id }}</span>
                    <span class="badge" style="background:#0284c7; color:#ffffff !important; font-size:0.7rem; padding:2px 8px; border-radius:10px;">{{ $orderLrCount }} {{ $orderLrCount === 1 ? 'Copy' : 'Copies' }}</span>
                  </div>
                  @if($orderLrCount > 1)
                    <a href="{{ url($actSlug . '/dispatch/download-multiple-lr?order_id=' . $order->id) }}" download onclick="event.stopPropagation()" class="btn btn-sm" style="padding:0.35rem 0.85rem; font-size:0.75rem; background:#0284c7; color:#ffffff !important; text-decoration:none; display:inline-flex; align-items:center; gap:5px; font-weight:700; border-radius:6px;">
                      📥 Download All ({{ $orderLrCount }}) LRs (ZIP)
                    </a>
                  @endif
                </div>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(185px, 1fr)); gap:10px;">
                  @foreach($orderLrCopies as $lr)
                    @php
                      $actLrIsPdf = !empty($lr['isPdf']);
                      $actLrName = $lr['fileName'] ?? ($actLrIsPdf ? 'LR_Copy.pdf' : 'LR_Copy.jpg');
                    @endphp
                    <div style="background:#ffffff; border:1px solid #dbeafe; border-radius:8px; padding:8px; display:flex; flex-direction:column; gap:6px; box-shadow:0 1px 2px rgba(0,0,0,0.04);">
                      <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.72rem; gap:4px;">
                        <span style="font-weight:700; color:#0284c7;">{{ $lr['dispatchId'] }}</span>
                        @if(!empty($lr['lrNo']))
                          <span style="font-weight:600; color:#334155;">LR: {{ $lr['lrNo'] }}</span>
                        @endif
                      </div>
                      <div style="position:relative; width:100%; height:105px; border-radius:6px; overflow:hidden; background:{{ $actLrIsPdf ? '#fef2f2' : '#f8fafc' }}; border:1px solid {{ $actLrIsPdf ? '#fecaca' : '#e2e8f0' }}; cursor:pointer;" onclick="app.viewLrCopy('{{ $lr['viewUrl'] }}', '{{ $lr['downloadUrl'] }}', {{ $actLrIsPdf ? 'true' : 'false' }}, '{{ addslashes($actLrName) }}')">
                        @if($actLrIsPdf)
                          <div style="width:100%; height:100%; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:4px; color:#b91c1c; padding:6px; text-align:center;">
                            <span style="font-size:1.9rem; line-height:1;">📄</span>
                            <span style="font-size:0.74rem; font-weight:800;">PDF LR Document</span>
                          </div>
                        @else
                          <img src="{{ $lr['viewUrl'] }}"
                               data-fallback="{{ $lr['url'] }}"
                               alt="{{ $lr['dispatchId'] }} LR Copy"
                               loading="lazy"
                               onerror="if(this.dataset.fallback && this.src !== this.dataset.fallback){ this.src = this.dataset.fallback; } else { this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex'; }"
                               style="width:100%; height:100%; object-fit:contain; display:block;">
                          <div style="display:none; width:100%; height:100%; align-items:center; justify-content:center; font-size:0.75rem; color:#dc2626; padding:6px; text-align:center;">Image failed to load</div>
                        @endif
                      </div>
                      <div style="font-size:0.7rem; color:#64748b; display:flex; justify-content:space-between; flex-wrap:wrap; gap:4px;">
                        <span>{{ $lr['date'] }}</span>
                        <span>{{ $lr['dispatchedBy'] }}</span>
                      </div>
                      <div style="display:flex; gap:6px; margin-top:2px;">
                        <button type="button" onclick="app.viewLrCopy('{{ $lr['viewUrl'] }}', '{{ $lr['downloadUrl'] }}', {{ $actLrIsPdf ? 'true' : 'false' }}, '{{ addslashes($actLrName) }}')" class="btn btn-sm" style="flex:1; padding:0.28rem 0.5rem; font-size:0.72rem; background:#f59e0b; color:#0f172a !important; font-weight:700; border:none; border-radius:4px; cursor:pointer;">
                          {{ $actLrIsPdf ? '👁️ View PDF' : '🔍 View' }}
                        </button>
                        <a href="{{ $lr['downloadUrl'] }}" download onclick="event.stopPropagation()" class="btn btn-sm" style="flex:1; padding:0.28rem 0.5rem; font-size:0.72rem; background:#059669; color:#ffffff !important; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:3px; font-weight:600; border-radius:4px;">
                          📥 Download
                        </a>
                      </div>
                    </div>
                  @endforeach
                </div>
              </div>
            @endif

            @if(!empty($orderLrModes))
              <div style="margin-bottom:1rem; padding:0.9rem 1rem; background:#fffbeb; border:1.5px solid #f59e0b; border-radius:8px;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                  <div style="font-size:0.82rem; font-weight:800; color:#92400e; display:flex; align-items:center; gap:8px;">
                    <span>🚚 LR Copy / Delivery Mode for Order #{{ $order->id }}</span>
                    <span class="badge" style="background:#F4B400; color:#111827 !important; font-size:0.72rem; padding:2px 8px; border-radius:6px; font-weight:800;">{{ implode(', ', $orderLrModeLabels) }}</span>
                  </div>
                </div>
                <div style="display:flex; flex-wrap:wrap; gap:8px;">
                  @foreach($orderLrModes as $lm)
                    <div style="background:#ffffff; border:1px solid #fcd34d; border-radius:6px; padding:6px 10px; font-size:0.78rem; display:inline-flex; align-items:center; gap:6px; font-weight:700;">
                      <span style="color:#0284c7;">{{ $lm['dispatchId'] }}</span>
                      <span>•</span>
                      <span style="color:#92400e;">{{ $lm['lrTypeLabel'] }}</span>
                      <span style="color:#64748b; font-weight:500; font-size:0.72rem;">({{ $lm['date'] }} · {{ $lm['dispatchedBy'] }})</span>
                    </div>
                  @endforeach
                </div>
                @if(empty($isReadOnly) && $lastLog)
                  <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center; margin-top:8px;">
                    @foreach(\App\Models\DispatchLog::LR_MODES as $mKey => $mLabel)
                      <button type="button" onclick="app.updateLateLRMode({{ $lastLog->id }}, '{{ $mKey }}', '{{ $mLabel }}')" class="btn btn-sm" style="width:auto; padding:0.32rem 0.65rem; font-size:0.72rem; font-weight:800; border-radius:5px; cursor:pointer; {{ \App\Models\DispatchLog::normalizeLrType($lastLog->lr_type ?? null) === $mKey ? 'background:#F4B400; color:#111827 !important; border:1.5px solid #b45309;' : 'background:#ffffff; color:#1e293b !important; border:1px solid #cbd5e1;' }}">{{ \App\Models\DispatchLog::lrModeIcon($mKey) }} {{ $mLabel }}</button>
                    @endforeach
                  </div>
                @endif
              </div>
            @endif

            @if($orderLrCount === 0 && !empty($orderMissingLogs))
              <div style="margin-bottom:1rem; padding:10px 14px; background:#fffbeb; border:1px dashed #f59e0b; border-radius:8px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <div style="font-size:0.8rem; color:#b45309;">
                  <strong>⚠️ LR File Missing on Disk:</strong>
                  @foreach($orderMissingLogs as $mIdx => $mLog)
                    <span>{{ $mIdx > 0 ? ', ' : '' }}{{ $mLog['dispatchId'] }}@if(!empty($mLog['fileName'])) ({{ $mLog['fileName'] }})@endif</span>
                  @endforeach
                </div>
                @if(empty($isReadOnly))
                  <div style="display:flex; gap:6px; flex-wrap:wrap;">
                    @foreach($orderMissingLogs as $mLog)
                      <button type="button" class="btn btn-sm" onclick="triggerActivityLrUpload({{ $mLog['logId'] }}, {{ $order->id }})" style="width:auto; padding:0.32rem 0.7rem; font-size:0.74rem; background:#d97706; color:#ffffff !important; border:none; border-radius:5px; font-weight:700; cursor:pointer;">
                        📁 Re-upload {{ $mLog['dispatchId'] }} LR
                      </button>
                    @endforeach
                    <button type="button" class="btn btn-sm" onclick="document.getElementById('act-bulk-restore-lr-input').click()" style="width:auto; padding:0.32rem 0.7rem; font-size:0.74rem; background:#0284c7; color:#ffffff !important; border:none; border-radius:5px; font-weight:700; cursor:pointer;">
                      📦 Restore Backup ZIP
                    </button>
                  </div>
                @endif
              </div>
            @endif

            <!-- Sales Note / Special Instructions -->
            @include('partials.sales_note_box', ['note' => $order->notes, 'label' => 'Sales Note / Instructions', 'marginBottom' => '1rem'])

            <!-- Ordered Items List -->
            @if($order->items && count($order->items) > 0)
              <div style="margin-bottom:0.5rem; background:#ffffff; border:1px solid #e5e7eb; border-radius:8px; padding:12px; border-left:3px solid var(--primary, #D88A00); box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                <div style="color:#6b7280; font-size:0.75rem; text-transform:uppercase; margin-bottom:8px; font-weight:bold;">Ordered Items List</div>
                @foreach($order->items as $item)
                  @php
                    $rawName = $item->product?->name ?? 'Unknown';
                    $pName = trim(preg_replace('/\s*\((FG|SEMI|RAW|FINISHED)\)$/i', '', $rawName));
                    $gName = ($item->grade && $item->grade !== 'NONE' && $item->grade !== 'N/A') ? trim($item->grade) : '';
                    if ($gName) {
                      $pName = trim(preg_replace('/\s+' . preg_quote($gName, '/') . '$/i', '', $pName));
                    }
                    $rawType = strtoupper((string)($item->product?->type ?? 'FINISHED'));
                    $tName = ($rawType === 'FINISHED' || $rawType === 'FG') ? 'FG' : ($rawType === 'SEMI' ? 'SEMI' : ($rawType === 'RAW' ? 'RAW' : $rawType));
                    $tot = (float)($item->quantity ?? 0);
                    $disp = (float)($item->dispatched_qty ?? 0);
                    $rem = max(0, (float)$item->remainingQty());
                    $rate = (float)($item->price > 0 ? $item->price : ($item->product?->rate ?? 0));
                    $fmtQty = fn($val) => (floor($val) == $val ? number_format($val, 0) : number_format($val, 2)) . ' kg';
                    $fmtRate = fn($val) => '₹' . (floor($val) == $val ? number_format($val, 0) : number_format($val, 2));
                  @endphp
                  <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid #f3f4f6; font-size:0.88rem; flex-wrap:wrap; gap:12px;">
                    <div style="flex:1; min-width:200px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                      <span style="font-weight:600; color:#111827;">{{ $pName }}</span>
                      @if($gName)
                        <strong style="font-weight:800; color:var(--primary, #D88A00);">{{ $gName }}</strong>
                      @endif
                      <span style="color:#6b7280; font-size:0.78rem; font-weight:700;">({{ $tName }})</span>
                    </div>
                    <div class="dispatch-item-badges" style="display:grid; grid-template-columns:130px 140px 140px 120px; gap:8px; align-items:center; flex-shrink:0;">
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
                      <span style="background:rgba(59,130,246,0.08); padding:4px 8px; border-radius:6px; border:1px solid rgba(59,130,246,0.25); font-weight:700; color:#1d4ed8; width:100%; box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; gap:4px; font-size:0.78rem; white-space:nowrap;">
                        <span style="color:#64748b; font-size:0.72rem; font-weight:700;">RATE:</span>
                        <strong style="color:#1e40af;">{{ $fmtRate($rate) }}</strong>
                      </span>
                    </div>
                  </div>
                @endforeach
              </div>
            @endif
          </div>
        </div>
      @endforeach
      <div id="act-smart-search-empty" class="card" style="display:none; padding:2rem; text-align:center; color:var(--text-muted); border-radius:12px; background:var(--bg-card, #ffffff); border:1px solid var(--border-soft, #e5e7eb);">
        <p id="act-smart-search-empty-text" style="margin:0 0 10px 0; font-size:0.95rem;">No matching orders on this page.</p>
        <button type="button" onclick="document.getElementById('act-filter-form')?.submit()" class="btn btn-sm" style="width:auto; padding:0.45rem 1rem; font-size:0.84rem;">🔍 Search All Orders</button>
      </div>
    </div>

    <!-- Pagination -->
    <div style="margin-top:1.5rem; display:flex; justify-content:center;">
      {{ $pageData['orders']->links() }}
    </div>
  @endif
</div>

<script>
  let actTargetUploadLogId = null;
  let actTargetUploadOrderId = null;

  function triggerActivityLrUpload(logId, orderId) {
    actTargetUploadLogId = logId;
    actTargetUploadOrderId = orderId;
    const inp = document.getElementById('act-single-lr-upload-input');
    if (inp) {
      inp.value = '';
      inp.click();
    }
  }

  function handleActivitySingleLrUpload(event) {
    const file = event.target.files && event.target.files[0];
    if (!file || !actTargetUploadLogId) return;

    const check = (window.app && app.validateLrFile)
      ? app.validateLrFile(file)
      : { valid: true, isPdf: file.type === 'application/pdf' || /\.pdf$/i.test(file.name) };
    if (!check.valid) {
      event.target.value = '';
      if (window.app && app.toast) app.toast(check.message || 'Unsupported LR file.', 'error');
      return;
    }

    const sendPayload = (dataUrl, isPdf = false) => {
      if (window.app && app.toast) app.toast(isPdf ? 'Uploading PDF LR copy...' : 'Uploading LR image...', 'info');
      fetch('{{ url((request()->segment(1) ?: "admin") . "/dispatch/update-lr") }}', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': '{{ csrf_token() }}',
          'Accept': 'application/json'
        },
        body: JSON.stringify({
          log_id: actTargetUploadLogId,
          order_id: actTargetUploadOrderId,
          lr_image: dataUrl
        })
      })
      .then(r => r.json())
      .then(res => {
        if (res && res.success) {
          if (window.app && app.toast) app.toast(res.message || 'LR uploaded!');
          setTimeout(() => location.reload(), 600);
        } else {
          if (window.app && app.toast) app.toast((res && res.message) || 'Failed to upload LR.', 'error');
        }
      })
      .catch(err => {
        if (window.app && app.toast) app.toast('Error uploading LR: ' + err.message, 'error');
      });
    };

    if (check.isPdf) {
      const reader = new FileReader();
      reader.onload = (e) => {
        const raw = (window.app && app.normalizeLrDataUrl) ? app.normalizeLrDataUrl(e.target.result, true) : e.target.result;
        sendPayload(raw, true);
      };
      reader.readAsDataURL(file);
      return;
    }

    if (window.ImageCropper) {
      window.ImageCropper.open({
        file: file,
        title: '✂️ Crop LR Copy (Order #' + actTargetUploadOrderId + ')',
        originalName: file.name,
        onDone: function(result) {
          sendPayload(result.dataUrl, false);
        }
      });
    } else {
      const reader = new FileReader();
      reader.onload = (e) => sendPayload(e.target.result, false);
      reader.readAsDataURL(file);
    }
  }

  async function autoRecoverActivityLrs(btn) {
    const orig = btn ? btn.innerHTML : '';
    if (btn) {
      btn.disabled = true;
      btn.innerHTML = '⏳ Scanning...';
    }
    try {
      const resp = await fetch('{{ url((request()->segment(1) ?: "admin") . "/dispatch/auto-recover-lr") }}', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': '{{ csrf_token() }}',
          'Accept': 'application/json'
        }
      });
      const data = await resp.json();
      if (resp.ok && data.success) {
        if (window.Swal) {
          Swal.fire({
            icon: data.recovered > 0 ? 'success' : 'info',
            title: data.recovered > 0 ? 'LR Images Recovered!' : 'LR Scan Complete',
            text: data.message
          }).then(() => {
            if (data.recovered > 0) location.reload();
          });
        } else {
          alert(data.message);
          if (data.recovered > 0) location.reload();
        }
      } else {
        alert((data && data.message) || 'Auto-recovery failed.');
      }
    } catch (e) {
      alert('Failed to scan server LR files: ' + e.message);
    } finally {
      if (btn) {
        btn.disabled = false;
        btn.innerHTML = orig;
      }
    }
  }

  async function restoreActivityLrArchiveUpload(event) {
    const files = event.target.files;
    if (!files || files.length === 0) return;
    const formData = new FormData();
    for (let i = 0; i < files.length; i++) {
      formData.append('files[]', files[i]);
    }
    try {
      if (window.app && app.toast) app.toast('Restoring LR files to server & database...', 'info');
      const resp = await fetch('{{ url((request()->segment(1) ?: "admin") . "/dispatch/restore-lr-archive") }}', {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': '{{ csrf_token() }}',
          'Accept': 'application/json'
        },
        body: formData
      });
      const data = await resp.json();
      if (resp.ok && data.success) {
        if (window.app && app.toast) app.toast(data.message || 'LR files restored!');
        setTimeout(() => location.reload(), 900);
      } else {
        if (window.app && app.toast) app.toast((data && data.message) || 'Failed to restore LR files.', 'error');
      }
    } catch (e) {
      if (window.app && app.toast) app.toast('Error restoring LR files: ' + e.message, 'error');
    } finally {
      event.target.value = '';
    }
  }

  const actSmartSearchOrders = @json($pageData['smartSearchOrders'] ?? []);
  const actSmartSearchIndexById = new Map(actSmartSearchOrders.map(o => [String(o.id), o]));

  function normalizeActSearchQuery(query) {
    return String(query || '')
      .toLowerCase()
      .trim()
      .replace(/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/g, '$1#$2');
  }

  function buildActSearchHaystack(o) {
    const itemsText = (o.items || []).map(i => i.name || '').join(' ');
    const dspText = (o.dspIds || []).map(id => `dsp#${id} dsp-${id} #${id}`).join(' ');
    const lrText = (o.lrNos || []).join(' ');
    const lrModesText = (o.lrModes || []).join(' ');
    const vehText = (o.vehicles || []).join(' ');
    const drvText = (o.drivers || []).join(' ');
    const ordId = String(o.id ?? '');
    return [
      `order#${ordId}`, `ord#${ordId}`, `#${ordId}`, ordId,
      o.company, o.transporter, o.salesBy, o.notes, o.dueDate,
      itemsText, dspText, lrText, lrModesText, vehText, drvText
    ].filter(Boolean).join(' ').toLowerCase();
  }

  function getActSmartMatches(query) {
    const activeCompany = document.getElementById('act-company-select')?.value || '';
    const norm = normalizeActSearchQuery(query);
    const tokens = norm ? norm.split(/\s+/).filter(Boolean) : [];

    const scoped = activeCompany
      ? actSmartSearchOrders.filter(o => String(o.companyId ?? '') === String(activeCompany))
      : actSmartSearchOrders;

    return scoped.filter(o => {
      if (!tokens.length) return true;
      const haystack = buildActSearchHaystack(o);
      return tokens.every(tok => {
        const cleanTok = tok.replace(/^#+/, '');
        return haystack.includes(tok) || (cleanTok && haystack.includes(cleanTok));
      });
    });
  }

  function filterActCardsInPlace(val) {
    const norm = normalizeActSearchQuery(val);
    const tokens = norm ? norm.split(/\s+/).filter(Boolean) : [];
    const cards = document.querySelectorAll('.dispatch-history-card[data-order-id]');
    const feedback = document.getElementById('act-smart-search-feedback');
    const feedbackText = document.getElementById('act-smart-search-feedback-text');
    const allBtn = document.getElementById('act-smart-search-all-btn');
    const emptyBox = document.getElementById('act-smart-search-empty');
    const emptyText = document.getElementById('act-smart-search-empty-text');

    if (!tokens.length) {
      cards.forEach(c => { c.style.display = ''; });
      if (feedback) feedback.style.display = 'none';
      if (emptyBox) emptyBox.style.display = 'none';
      return;
    }

    const allMatches = getActSmartMatches(val);
    const matchedIds = new Set(allMatches.map(o => String(o.id)));
    let visibleCount = 0;

    cards.forEach(card => {
      const oid = String(card.getAttribute('data-order-id') || '');
      let isMatch = false;
      if (actSmartSearchIndexById.has(oid)) {
        isMatch = matchedIds.has(oid);
      } else {
        const cardText = (card.textContent || '').toLowerCase();
        isMatch = tokens.every(tok => {
          const cleanTok = tok.replace(/^#+/, '');
          return cardText.includes(tok) || (cleanTok && cardText.includes(cleanTok));
        });
      }
      card.style.display = isMatch ? '' : 'none';
      if (isMatch) visibleCount++;
    });

    const hasMoreAcrossPages = allMatches.length > visibleCount;
    if (feedback && feedbackText) {
      feedback.style.display = 'flex';
      feedbackText.textContent = hasMoreAcrossPages
        ? `Showing ${visibleCount} on this page (${allMatches.length} matching orders found across all pages)`
        : `Showing ${visibleCount} of ${cards.length} orders on this page`;
      if (allBtn) {
        allBtn.style.display = (hasMoreAcrossPages || visibleCount === 0) ? 'inline-block' : 'none';
      }
    }

    if (emptyBox && emptyText) {
      if (visibleCount === 0 && cards.length > 0) {
        emptyBox.style.display = 'block';
        emptyText.textContent = allMatches.length > 0
          ? `No match on this page — ${allMatches.length} matching ${allMatches.length === 1 ? 'order' : 'orders'} found on other pages. Press Enter or click Search All Orders.`
          : `No orders on this page match "${val.trim()}". Press Enter or click Search All Orders to search all records.`;
      } else {
        emptyBox.style.display = 'none';
      }
    }
  }

  function onActSmartSearchInput(val) {
    const clearBtn = document.getElementById('act-smart-search-clear');
    if (clearBtn) {
      clearBtn.style.display = val && String(val).trim() !== '' ? 'block' : 'none';
    }
    filterActCardsInPlace(val);
  }

  function onActSmartSearchKeydown(e) {
    if (e.key === 'Escape') {
      const inp = document.getElementById('act-smart-search');
      if (inp && inp.value) {
        clearActSmartSearch();
      } else if (inp) {
        inp.blur();
      }
    }
  }

  function clearActSmartSearch() {
    const inp = document.getElementById('act-smart-search');
    const form = document.getElementById('act-filter-form');
    const hadQuery = @json(trim((string)request('q')) !== '');
    if (inp) inp.value = '';
    const clearBtn = document.getElementById('act-smart-search-clear');
    if (clearBtn) clearBtn.style.display = 'none';
    filterActCardsInPlace('');
    if (hadQuery && form) {
      form.submit();
    } else if (inp) {
      inp.focus();
    }
  }

  function initActCompanySelect2() {
    const el = document.getElementById('act-company-select');
    if (!el) return;
    if (typeof window.jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') {
      setTimeout(initActCompanySelect2, 60);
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
    $sel.off('change.actComp').on('change.actComp', function() {
      if (this.form) this.form.submit();
    });
    $sel.off('select2:open.actCompFocus').on('select2:open.actCompFocus', function() {
      setTimeout(() => {
        const f = document.querySelector('.select2-container--open .select2-search__field');
        if (f) f.focus();
      }, 20);
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initActCompanySelect2();
    const hasSearchQuery = @json(trim((string)request('q')) !== '' || !empty($companyId));
    if (hasSearchQuery) {
      const accordions = document.querySelectorAll('.report-accordion-content');
      if (accordions.length === 1) {
        const onlyAcc = accordions[0];
        onlyAcc.style.display = 'block';
        const card = onlyAcc.parentElement;
        const chevron = card ? card.querySelector('.acc-chevron') : null;
        if (chevron) chevron.style.transform = 'rotate(180deg)';
      }
    }
  });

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
