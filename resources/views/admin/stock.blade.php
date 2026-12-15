@extends('layouts.admin')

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
  $typeFilter = request('type') ? strtoupper(request('type')) : null;

  $getStockAlertLimit = function($s) {
      return (float) ($s->alert_limit ?? $s->threshold ?? 0);
  };

  $isStockItemLow = function($s) use ($getStockAlertLimit) {
      $alert = $getStockAlertLimit($s);
      return $alert > 0 && (float) ($s->quantity ?? 0) <= $alert;
  };

  $sortStockByLowFirst = function($collection) use ($isStockItemLow) {
      return $collection->unique(fn($s) => ($s->productId ?? $s->product_id ?? '') . '_' . ($s->grade ?? '') . '_' . ($s->stage ?? ''))
          ->sort(function($a, $b) use ($isStockItemLow) {
              $prioA = $isStockItemLow($a) ? 0 : 1;
              $prioB = $isStockItemLow($b) ? 0 : 1;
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

  $rawItems       = $sortStockByLowFirst(collect($pageData['allStock'])->where('stage', 'RAW'));
  $semiItems      = $sortStockByLowFirst(collect($pageData['allStock'])->where('stage', 'SEMI'));
  $finishedItems  = $sortStockByLowFirst(collect($pageData['allStock'])->filter(fn($s) => in_array($s->stage, ['FINISHED', 'FG'])));
  $packagingItems = $sortStockByLowFirst(collect($pageData['allStock'])->filter(fn($s) => in_array($s->stage, ['PACKAGING', 'PKG', 'PM'])));
  $adminAllGrades = \App\Models\Grade::orderBy('id')->get();
@endphp

<div style="padding:0.25rem 0 1rem 0;">
  <!-- Modern Redesigned Stock Header -->
  <div class="stock-page-header">
    <div class="stock-header-left">
      <div class="stock-breadcrumb">
        <span>INVENTORY</span>
        <span class="stock-bc-sep">/</span>
        <span class="stock-bc-current">
          @if(!$typeFilter)
            ALL STAGES
          @elseif($typeFilter === 'FINISHED' || $typeFilter === 'FG')
            FINISHED GOODS (FG)
          @elseif($typeFilter === 'RAW')
            RAW MATERIALS (RAW)
          @elseif($typeFilter === 'SEMI')
            SEMI-FINISHED (SEMI)
          @elseif($typeFilter === 'PACKAGING' || $typeFilter === 'PKG' || $typeFilter === 'PM')
            PACKAGING MATERIAL (PM)
          @endif
        </span>
      </div>
      <div class="stock-header-title-wrap">
        <h2 class="stock-header-title">
          @if($typeFilter === 'FINISHED' || $typeFilter === 'FG')
            ✅ Finished Goods Stock
          @elseif($typeFilter === 'RAW')
            🌿 Raw Materials Stock
          @elseif($typeFilter === 'SEMI')
            ⚗️ Semi-Finished Stock
          @elseif($typeFilter === 'PACKAGING' || $typeFilter === 'PKG')
            📦 Packaging Materials Stock
          @else
            📦 Live Stock Overview
          @endif
        </h2>
        <span class="live-status-pill" id="live-sync-indicator" title="Auto-refreshing stock data every 5 seconds" style="cursor:pointer;" onclick="fetchLiveStock(true)">
          <span class="pulse-dot"></span> Auto-Refresh ON (5s)
        </span>
        <button type="button" class="btn btn-secondary" onclick="fetchLiveStock(true)" title="Refresh stock now" style="padding:0.25rem 0.65rem; font-size:0.75rem; font-weight:600; display:inline-flex; align-items:center; gap:5px; border-radius:5px; height:24px; line-height:1; vertical-align:middle; cursor:pointer;">
          <svg id="refresh-spin-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M23 4v6h-6"></path><path d="M1 20v-6h6"></path><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
          Refresh Now
        </button>
      </div>
    </div>
    <div class="stock-header-actions">
      <button type="button" class="btn btn-secondary stock-action-btn-secondary stock-btn-csv" onclick="adminExportStockCsv()" title="Export CSV report for stock" style="background:#10b981 !important; color:#ffffff !important; border-color:#059669 !important; font-weight:700 !important; display:inline-flex; align-items:center; gap:6px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
        Export CSV
      </button>
      <button type="button" class="btn btn-secondary stock-action-btn-secondary" onclick="adminExportStockPdf()" title="Export PDF report for selected stages">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
        Generate PDF Report
      </button>

      @if(empty($isReadOnly))
      <button type="button" class="btn stock-action-btn-primary" onclick="toggleStockFormCard()" title="Add or record incoming stock">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
        + Add Stock
      </button>
      @endif
    </div>
  </div>

  <!-- In-Page Add / Adjust Stock Card (Hidden by Default) -->
  @if(empty($isReadOnly))
  <div id="stock-form-card" class="card white-orange-card" style="display:none; position:relative !important; z-index:1000 !important; overflow:visible !important; margin-bottom:1.5rem; padding:1.2rem;">
    <div class="card-title" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem;">
      <span style="font-size:1.15rem; font-weight:700;">📦 Add Stock Entry</span>
      <button type="button" class="btn btn-sm btn-secondary" onclick="document.getElementById('stock-form-card').style.display='none'" style="width:auto; padding:0.3rem 0.8rem;">✕ Close</button>
    </div>

    <div id="stock-rows-wrapper" style="position:relative !important; z-index:50 !important; overflow:visible !important;">
        <div class="bulk-stock-row" id="single-stock-row" style="position:relative !important; overflow:visible !important; padding: 1rem; margin-bottom: 1rem; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px;">
        <div class="bulk-stock-fields" style="overflow:visible !important;">
            
            <div class="form-group bs-col-date">
                <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.1rem; color:#6b7280; display:block;">📅 Date *</label>
                <input type="date" class="form-control form-control-sm bs-date" value="{{ date('Y-m-d') }}" style="height:1.8rem; padding:0.1rem 0.4rem; font-size:0.8rem; font-weight:500; width:100%;">
            </div>

            <div class="form-group bs-col-stage">
                <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.1rem; color:#6b7280; display:block;">Stock Type *</label>
                <select class="form-control form-control-sm bs-stage" onchange="onBsStageChange(this)" style="height:1.8rem; padding:0.1rem 0.5rem; font-size:0.8rem; width:100%;">
                    <option value="ALL" selected>ALL</option>
                    <option value="RAW">RAW</option>
                    <option value="SEMI">SEMI</option>
                    <option value="FINISHED">FG</option>
                    <option value="PACKAGING">PACKAGING</option>
                </select>
            </div>
            
            <div class="form-group bs-col-product">
                <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.1rem; color:#6b7280; display:block;">Product *</label>
                <select class="form-control form-control-sm bs-product" onchange="onBsProductChange(this)" style="height:1.8rem; padding:0.1rem 0.5rem; font-size:0.8rem; font-weight:600; width:100%; border:1px solid #d1d5db; border-radius:6px; background:#fff; color:#333;">
                    <option value="" disabled selected>SELECT PRODUCT...</option>
                </select>
            </div>

            <div class="form-group bs-col-location" style="position:relative !important; z-index:100 !important; overflow:visible !important;">
                <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.1rem; color:#6b7280; display:block;">Storage Location *</label>
                <div class="custom-location-dropdown" style="width: 100%; position: relative !important; z-index:100 !important; overflow:visible !important;">
                    <button class="btn custom-location-btn" type="button" onclick="event.stopPropagation(); window.toggleLocDropdown(this);" style="width:100%; text-align:left; display:flex; justify-content:space-between; align-items:center; background:#ffffff !important; border:1px solid #d1d5db !important; border-radius:6px; height:1.8rem; padding: 0.1rem 0.5rem; font-size:0.8rem; font-weight:600; color:#111827 !important; cursor:pointer; transition: all 0.15s ease;">
                        <span class="loc-dropdown-text" style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">📍 Select Locations</span>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0; margin-left:4px;"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </button>
                    <div class="dropdown-menu shadow custom-location-menu" style="display:none; position:absolute; top:calc(100% + 4px); left:0; z-index:9999999 !important; min-width: 250px; max-height:240px; overflow-y:auto; background:#ffffff !important; border:1px solid #d1d5db; border-radius:8px; padding:0.5rem; box-shadow: 0 10px 25px rgba(0,0,0,0.2) !important;">
                        <div style="font-size:0.7rem; font-weight:700; color:#6b7280; text-transform:uppercase; letter-spacing:0.5px; padding:0.2rem 0.3rem 0.4rem; border-bottom:1px solid #f3f4f6; margin-bottom:0.4rem; display:flex; justify-content:space-between;">
                            <span>Location Name</span>
                            <span>Qty</span>
                        </div>
                        @php $allMasterLocs = \App\Models\Location::orderBy('name')->get(); @endphp
                        @forelse($allMasterLocs as $loc)
                        <div class="loc-item-row" style="margin-bottom:0.35rem; display:flex; justify-content:space-between; align-items:center; gap:0.5rem; padding:0.25rem 0.35rem; border-radius:6px; transition: background 0.15s ease;">
                            <span class="loc-name-text" style="font-size:0.78rem; font-weight:600; color:#1f2937; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="{{ $loc->name }}">{{ strtoupper($loc->name) }}</span>
                            <input type="number" min="0" step="0.001" class="form-control form-control-sm loc-qty-input no-spinners" data-loc="{{ $loc->name }}" placeholder="0.00" style="width: 75px; text-align:center; padding: 0.1rem 0.3rem; height:1.6rem; font-size:0.8rem; font-weight:600; border:1px solid #d1d5db; border-radius:4px; background:#ffffff !important; color:#111827 !important;" value="">
                        </div>
                        @empty
                        <div style="padding:0.4rem; font-size:0.8rem; color:#6b7280; text-align:center;">
                            No locations configured.<br>
                            <a href="{{ url('/admin/locations') }}" target="_blank" style="color:#f59e0b; font-weight:600;">+ Add Locations</a>
                        </div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="form-group bs-col-qty">
                <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.1rem; color:#6b7280; display:block;">Qty *</label>
                <input type="number" min="0.001" step="0.001" class="form-control form-control-sm bs-loc-qty no-spinners" placeholder="0.00" style="height:1.8rem; padding:0.1rem 0.5rem; font-size:0.8rem; font-weight:600; width:100%; border:1px solid #d1d5db; border-radius:6px; background:#fff; color:#111827;">
            </div>

            <div class="form-group bs-col-minqty">
                <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.1rem; color:#6b7280; display:block;">MIN.QTY</label>
                <input type="number" min="0" step="0.01" class="form-control form-control-sm bs-min-qty no-spinners" placeholder="0.00" style="height:1.8rem; padding:0.1rem 0.5rem; font-size:0.8rem; width:100%;">
            </div>

            <div class="form-group bs-col-rate">
                <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.1rem; color:#6b7280; display:block;">Rate</label>
                <input type="number" min="0" step="0.01" class="form-control form-control-sm bs-rate no-spinners" placeholder="0.00" style="height:1.8rem; padding:0.1rem 0.5rem; font-size:0.8rem; width:100%;">
            </div>

            <div class="form-group bs-col-note">
                <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.1rem; color:#6b7280; display:block;">Note</label>
                <input type="text" class="form-control form-control-sm bs-note" placeholder="Optional" style="height:1.8rem; padding:0.1rem 0.5rem; font-size:0.8rem; width:100%;">
            </div>

            <div class="row-actions form-group bs-col-actions" style="margin:0;"></div>
        </div>
    </div>
    </div> <!-- end wrapper -->

    <div style="display:flex; gap:1rem; margin-top:1.5rem; justify-content: space-between; align-items: center; position:relative; z-index:1;">
      <div>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addStockRow()" style="width:auto; padding:0.4rem 1rem; border: 1px solid var(--primary); color: var(--primary); background: transparent; font-weight: 600;">+ Add Another Product</button>
      </div>
      <div style="display:flex; gap:1rem;">
        <button class="btn" id="btn-save-stock-card" onclick="adminSaveBulkStock()" style="width:auto; padding:0.6rem 1.8rem;">Save Stock</button>
        <button class="btn btn-secondary" onclick="document.getElementById('stock-form-card').style.display='none'" style="width:auto; padding:0.6rem 1.5rem;">Cancel</button>
      </div>
    </div>
  </div>
  @endif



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

    /* Hide spin arrows on number inputs globally in this context */
    input[type=number].no-spinners::-webkit-outer-spin-button,
    input[type=number].no-spinners::-webkit-inner-spin-button {
      -webkit-appearance: none;
      margin: 0;
    }
    input[type=number].no-spinners {
      -moz-appearance: textfield;
    }
    
    /* Stock Table Uniform Column Alignment & Responsive Layout */
    .table-container table.stock-table {
      width: 100% !important;
      min-width: 1100px !important;
      table-layout: fixed !important;
      border-collapse: collapse !important;
    }
    .table-container table.stock-table th,
    .table-container table.stock-table td {
      padding: 0.65rem 0.5rem !important;
      vertical-align: middle !important;
      box-sizing: border-box !important;
    }
    .table-container table.stock-table th:nth-child(1),
    .table-container table.stock-table td:nth-child(1) {
      width: 36% !important;
      min-width: 380px !important;
      max-width: 0 !important;
      text-align: left !important;
      padding-left: 0.75rem !important;
      padding-right: 0.75rem !important;
      word-wrap: break-word !important;
      overflow-wrap: break-word !important;
    }
    .table-container table.stock-table th:nth-child(2),
    .table-container table.stock-table td:nth-child(2) {
      width: 12% !important;
      min-width: 110px !important;
      text-align: right !important;
      white-space: nowrap !important;
      padding-left: 0.5rem !important;
      padding-right: 0.75rem !important;
    }
    .table-container table.stock-table th:nth-child(3),
    .table-container table.stock-table td:nth-child(3) {
      width: 6% !important;
      min-width: 55px !important;
      text-align: left !important;
      padding-left: 0.5rem !important;
    }
    .table-container table.stock-table th:nth-child(4),
    .table-container table.stock-table td:nth-child(4) {
      width: 12% !important;
      min-width: 115px !important;
      text-align: right !important;
      white-space: nowrap !important;
      padding-right: 0.75rem !important;
    }
    .table-container table.stock-table th:nth-child(5),
    .table-container table.stock-table td:nth-child(5) {
      width: 11% !important;
      min-width: 105px !important;
      text-align: right !important;
      white-space: nowrap !important;
      padding-right: 0.75rem !important;
    }
    .table-container table.stock-table th:nth-child(6),
    .table-container table.stock-table td:nth-child(6) {
      width: 15% !important;
      min-width: 160px !important;
      text-align: center !important;
      white-space: nowrap !important;
      padding: 0.65rem 0.5rem !important;
    }
    .table-container table.stock-table th:nth-child(7),
    .table-container table.stock-table td:nth-child(7) {
      width: 8% !important;
      min-width: 85px !important;
      text-align: right !important;
      padding-right: 0.75rem !important;
    }

    .table-container table.stock-table td:nth-child(7) > div {
      justify-content: flex-end !important;
    }

    .btn-icon:disabled,
    .btn-icon.is-disabled {
      opacity: 0.35 !important;
      cursor: not-allowed !important;
      background: rgba(255, 255, 255, 0.03) !important;
      border-color: rgba(255, 255, 255, 0.08) !important;
      color: #6b7280 !important;
      pointer-events: auto !important;
    }
    .btn-icon:disabled:hover,
    .btn-icon.is-disabled:hover {
      background: rgba(255, 255, 255, 0.03) !important;
      border-color: rgba(255, 255, 255, 0.08) !important;
      color: #6b7280 !important;
    }

    tbody tr.low-stock-row button.btn-icon:disabled,
    tbody tr.low-stock-row button.btn-icon.is-disabled {
      opacity: 0.45 !important;
      color: rgba(255, 255, 255, 0.5) !important;
      background: rgba(0, 0, 0, 0.15) !important;
      cursor: not-allowed !important;
    }
    tbody tr.low-stock-row button.btn-icon:disabled svg,
    tbody tr.low-stock-row button.btn-icon.is-disabled svg {
      stroke: rgba(255, 255, 255, 0.5) !important;
    }

    /* Select2 Smart Search Custom Styling - Single Line Product Names */
    .bs-col-product {
      position: relative !important;
      min-width: 0 !important;
      width: 100% !important;
    }
    .bs-col-product .select2-container {
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      display: block !important;
    }
    .bs-col-product .select2-container .select2-selection--single {
      background-color: #ffffff !important;
      border: 1px solid #d1d5db !important;
      height: 1.8rem !important;
      min-height: 1.8rem !important;
      border-radius: 6px !important;
      display: flex !important;
      align-items: center !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      overflow: hidden !important;
      box-sizing: border-box !important;
      transition: border-color 0.15s ease, box-shadow 0.15s ease !important;
    }
    .bs-col-product .select2-container--default.select2-container--focus .select2-selection--single,
    .bs-col-product .select2-container--default.select2-container--open .select2-selection--single {
      border-color: #f59e0b !important;
      box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.2) !important;
      outline: none !important;
    }
    .bs-col-product .select2-container .select2-selection--single .select2-selection__rendered {
      color: #111827 !important;
      font-weight: 600 !important;
      font-size: 0.8rem !important;
      line-height: 1.8rem !important;
      padding-left: 0.5rem !important;
      padding-right: 1.5rem !important;
      white-space: nowrap !important;
      overflow: hidden !important;
      text-overflow: ellipsis !important;
      display: block !important;
      width: 100% !important;
      box-sizing: border-box !important;
    }
    .bs-col-product .select2-container--default .select2-selection--single .select2-selection__placeholder {
      color: #9ca3af !important;
      font-weight: 500 !important;
      font-size: 0.8rem !important;
      white-space: nowrap !important;
      overflow: hidden !important;
      text-overflow: ellipsis !important;
    }
    .bs-col-product .select2-container--default .select2-selection--single .select2-selection__arrow {
      height: 1.8rem !important;
      right: 6px !important;
      top: 0 !important;
      display: flex !important;
      align-items: center !important;
    }
    .bs-col-product .select2-container--default .select2-selection--single .select2-selection__arrow b {
      border-color: #6b7280 transparent transparent transparent !important;
      border-width: 5px 4px 0 4px !important;
    }
    .bs-col-product .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
      border-color: transparent transparent #6b7280 transparent !important;
      border-width: 0 4px 5px 4px !important;
    }

    /* Select2 Dropdown Styling */
    .bs-product-select2-dropdown.select2-dropdown,
    .select2-dropdown {
      border: 1px solid #d1d5db !important;
      border-radius: 8px !important;
      box-shadow: 0 12px 28px rgba(0, 0, 0, 0.18) !important;
      z-index: 999999 !important;
      background: #ffffff !important;
      overflow: hidden !important;
      box-sizing: border-box !important;
    }
    .bs-product-select2-dropdown.select2-dropdown {
      min-width: min(340px, calc(100vw - 24px)) !important;
      max-width: min(580px, calc(100vw - 24px)) !important;
    }
    .bs-product-select2-dropdown .select2-search--dropdown {
      padding: 8px !important;
      background: #f9fafb !important;
      border-bottom: 1px solid #e5e7eb !important;
    }
    .bs-product-select2-dropdown .select2-search--dropdown .select2-search__field {
      border: 1px solid #d1d5db !important;
      border-radius: 6px !important;
      padding: 0.4rem 0.65rem !important;
      font-size: 0.82rem !important;
      outline: none !important;
      background: #ffffff !important;
      color: #111827 !important;
      width: 100% !important;
      box-sizing: border-box !important;
      transition: border-color 0.15s ease, box-shadow 0.15s ease !important;
    }
    .bs-product-select2-dropdown .select2-search--dropdown .select2-search__field:focus {
      border-color: #f59e0b !important;
      box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.25) !important;
    }
    .bs-product-select2-dropdown .select2-results__options {
      max-height: 250px !important;
      overflow-y: auto !important;
      overflow-x: hidden !important;
      padding: 4px 0 !important;
    }
    .bs-product-select2-dropdown .select2-results__option {
      font-size: 0.82rem !important;
      padding: 0.5rem 0.75rem !important;
      color: #111827 !important;
      line-height: 1.35 !important;
      border-bottom: 1px solid #f3f4f6 !important;
      cursor: pointer !important;
      background-color: #ffffff !important;
      transition: background-color 0.1s ease, color 0.1s ease !important;
    }
    .bs-product-select2-dropdown .select2-results__option:last-child {
      border-bottom: none !important;
    }

    /* Selected state when not hovered */
    .bs-product-select2-dropdown .select2-results__option[aria-selected="true"] {
      background-color: #fef9c3 !important;
      border-left: 3px solid #eab308 !important;
    }
    .bs-product-select2-dropdown .select2-results__option[aria-selected="true"] .prod-name {
      color: #854d0e !important;
      font-weight: 700 !important;
    }

    /* Hovered / Highlighted state (always sharp and high contrast!) */
    .bs-product-select2-dropdown .select2-results__option--highlighted,
    .bs-product-select2-dropdown .select2-results__option--highlighted[aria-selected],
    .bs-product-select2-dropdown .select2-results__option--highlighted[aria-selected="true"],
    .bs-product-select2-dropdown .select2-results__option--highlighted[aria-selected="false"],
    .bs-product-select2-dropdown .select2-results__option:hover {
      background-color: #fef08a !important;
      color: #000000 !important;
      border-left: 3px solid #ca8a04 !important;
    }
    .bs-product-select2-dropdown .select2-results__option--highlighted .prod-name,
    .bs-product-select2-dropdown .select2-results__option:hover .prod-name {
      color: #000000 !important;
      font-weight: 700 !important;
      background: transparent !important;
    }
    .bs-product-select2-dropdown .select2-results__option--highlighted .prod-unit,
    .bs-product-select2-dropdown .select2-results__option:hover .prod-unit {
      color: #1f2937 !important;
      font-weight: 600 !important;
    }
    .bs-product-select2-dropdown .select2-results__option--highlighted .prod-grade-badge,
    .bs-product-select2-dropdown .select2-results__option:hover .prod-grade-badge {
      background-color: #ffffff !important;
      color: #3730a3 !important;
      border: 1px solid #c7d2fe !important;
      font-weight: 700 !important;
    }
    .bs-product-select2-dropdown .select2-results__option--highlighted .prod-stage-badge,
    .bs-product-select2-dropdown .select2-results__option:hover .prod-stage-badge {
      border-color: rgba(0, 0, 0, 0.25) !important;
      background-color: #ffffff !important;
      font-weight: 700 !important;
    }

    /* Responsive Bulk Stock Fields Grid */
    .bulk-stock-fields {
      display: grid;
      grid-template-columns: 115px 85px minmax(180px, 2fr) minmax(160px, 1.4fr) 85px 70px 70px minmax(90px, 1fr) auto;
      grid-template-areas: "date stage product location qty minqty rate note actions";
      gap: 0.5rem;
      align-items: flex-end;
      width: 100%;
      box-sizing: border-box;
    }

    .bulk-stock-fields > .form-group {
      margin: 0 !important;
      min-width: 0 !important;
    }

    .bs-col-date     { grid-area: date; }
    .bs-col-stage    { grid-area: stage; }
    .bs-col-product  { grid-area: product; min-width: 0 !important; }
    .bs-col-location { grid-area: location; min-width: 0 !important; }
    .bs-col-qty      { grid-area: qty; min-width: 0 !important; }
    .bs-col-minqty   { grid-area: minqty; }
    .bs-col-rate     { grid-area: rate; }
    .bs-col-note     { grid-area: note; min-width: 0 !important; }
    .bs-col-actions  { grid-area: actions; display: flex; align-items: flex-end; }

    #stock-form-card,
    #stock-rows-wrapper,
    .bulk-stock-row,
    .bulk-stock-fields {
      overflow: visible !important;
    }

    #stock-form-card {
      position: relative !important;
      z-index: 1000 !important;
    }

    #stock-rows-wrapper {
      position: relative !important;
      z-index: 50 !important;
    }

    .bulk-stock-row {
      position: relative !important;
      overflow: visible !important;
    }

    .bs-col-location {
      position: relative !important;
      z-index: 100 !important;
      overflow: visible !important;
    }

    .custom-location-dropdown {
      position: relative !important;
      z-index: 100 !important;
      overflow: visible !important;
    }

    .custom-location-menu {
      position: absolute !important;
      top: calc(100% + 4px) !important;
      left: 0 !important;
      z-index: 9999999 !important;
    }

    .swal2-container {
      z-index: 99999999 !important;
    }

    /* Custom Location Dropdown & Hover Styles - High Contrast & Clean */
    .custom-location-btn:hover {
      border-color: #f59e0b !important;
      background-color: #fffbeb !important;
      color: #111827 !important;
    }
    .custom-location-menu .loc-item-row:hover {
      background-color: #fffbeb !important;
    }
    .custom-location-menu .loc-item-row:hover .loc-name-text {
      color: #b45309 !important;
      font-weight: 700 !important;
    }
    .custom-location-menu input.loc-qty-input:hover,
    .custom-location-menu input.loc-qty-input:focus {
      border-color: #f59e0b !important;
      background-color: #ffffff !important;
      color: #111827 !important;
      box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.2) !important;
      outline: none !important;
    }

    /* Tablet & Smaller Desktop Screens (<= 1280px) */
    @media (max-width: 1280px) and (min-width: 641px) {
      .bulk-stock-fields {
        grid-template-columns: 120px 95px 1fr 1fr 85px 80px 80px 1fr auto;
        grid-template-areas:
          "date stage product product product product product product product"
          "location location location qty minqty rate note note actions";
        gap: 0.65rem 0.5rem;
      }
    }

    /* Mobile Screens (<= 640px) */
    @media (max-width: 640px) {
      .bulk-stock-fields {
        grid-template-columns: 1fr 1fr;
        grid-template-areas:
          "date stage"
          "product product"
          "location qty"
          "minqty rate"
          "note note"
          "actions actions";
        gap: 0.5rem;
      }
    }

    /* Prevent any text overlap in tables while keeping clean responsive flow */
    .stock-table td:first-child,
    .stock-table th:first-child {
      max-width: 0 !important;
      overflow: hidden !important;
    }
    .stock-table td:first-child > div,
    .stock-table tbody td:first-child div {
      white-space: normal !important;
      word-break: break-word !important;
      overflow-wrap: break-word !important;
      line-height: 1.35 !important;
      max-width: 100% !important;
      display: block !important;
    }

    /* ── REDESIGNED STOCK UI STYLES ─────────────────────────────────────── */
    .stock-page-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 1rem;
      flex-wrap: wrap;
      margin-bottom: 1.25rem;
    }
    .stock-breadcrumb {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.5px;
      color: var(--text-muted, #64748b);
      margin-bottom: 4px;
    }
    .stock-bc-sep {
      color: var(--border-color, #cbd5e1);
    }
    .stock-bc-current {
      color: var(--primary-light, #8a5a00);
    }
    .stock-header-title-wrap {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }
    .stock-header-title {
      font-size: 1.45rem;
      font-weight: 800;
      color: var(--text-main, #0f172a);
      margin: 0;
      letter-spacing: -0.02em;
    }
    .live-status-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 0.72rem;
      font-weight: 700;
      background: #ecfdf5;
      color: #047857;
      border: 1px solid #a7f3d0;
    }
    .pulse-dot {
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: #10b981;
      box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.4);
      animation: pulseLiveDot 2s infinite ease-in-out;
    }
    @keyframes pulseLiveDot {
      0%, 100% { transform: scale(1); opacity: 1; }
      50% { transform: scale(1.3); opacity: 0.6; }
    }
    .stock-header-actions {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      flex-wrap: wrap;
    }
    .stock-action-btn-secondary {
      width: auto !important;
      padding: 0.6rem 1.15rem !important;
      border-radius: 10px !important;
      font-size: 0.85rem !important;
      font-weight: 600 !important;
      border: 1px solid #DDCFAF !important;
      background: #ffffff !important;
      color: #5A4A2A !important;
      box-shadow: 0 1px 3px rgba(0,0,0,0.04) !important;
      transition: all 0.15s ease !important;
    }
    .stock-action-btn-secondary:hover {
      background: #F8F6F1 !important;
      transform: translateY(-1px) !important;
    }
    .stock-action-btn-primary {
      width: auto !important;
      padding: 0.6rem 1.25rem !important;
      border-radius: 10px !important;
      font-size: 0.85rem !important;
      font-weight: 700 !important;
      background: var(--primary, #f59e0b) !important;
      color: var(--dark-brand, #2b241c) !important;
      border: none !important;
      box-shadow: 0 2px 6px rgba(245, 158, 11, 0.25) !important;
      transition: all 0.15s ease !important;
    }
    .stock-action-btn-primary:hover {
      background: var(--primary-hover, #d97706) !important;
      transform: translateY(-1px) !important;
      box-shadow: 0 4px 10px rgba(245, 158, 11, 0.35) !important;
    }

    /* ── SEGMENTED NAVIGATION PILLS BAR ────────────────────────────────── */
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
      font-size: 0.85rem !important;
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

    /* Quick Action Button for Low Stock */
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

    /* ── INTEGRATED SEARCH & INFO TOOLBAR ──────────────────────────────── */
    .stock-toolbar-card {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.85rem;
      flex-wrap: wrap;
      padding: 0.65rem 0.85rem;
      margin-bottom: 1.25rem;
      background: var(--bg-card, #ffffff);
      border: 1px solid var(--border-soft, #e2e8f0);
      border-radius: 12px;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
    }
    .stock-search-wrap {
      position: relative;
      flex: 1;
      display: flex;
      align-items: center;
      min-width: 240px;
    }
    .stock-search-icon {
      position: absolute;
      left: 12px;
      color: var(--text-muted, #94a3b8);
      pointer-events: none;
    }
    .stock-search-wrap input {
      width: 100% !important;
      padding: 0.55rem 2.2rem 0.55rem 2.4rem !important;
      border-radius: 8px !important;
      font-size: 0.87rem !important;
      border: 1px solid var(--border-soft, #d1d5db) !important;
      background: var(--bg-hover, #f8fafc) !important;
      color: var(--text-main, #1e293b) !important;
      outline: none !important;
      transition: all 0.15s ease !important;
    }
    .stock-search-wrap input:focus {
      border-color: #2563eb !important;
      background: #ffffff !important;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
    }
    .stock-search-clear-btn {
      position: absolute;
      right: 10px;
      background: transparent;
      border: none;
      color: #94a3b8;
      cursor: pointer;
      font-size: 0.85rem;
      font-weight: 700;
      padding: 2px 6px;
      border-radius: 4px;
      display: none;
    }
    .stock-search-clear-btn:hover {
      color: #dc2626;
      background: #fee2e2;
    }
    .stock-toolbar-info {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      flex-shrink: 0;
    }
    .stock-count-chip {
      font-size: 0.8rem;
      color: var(--text-secondary, #64748b);
      background: var(--bg-hover, #f1f5f9);
      padding: 4px 10px;
      border-radius: 6px;
      border: 1px solid var(--border-soft, #e2e8f0);
    }
    .stock-count-chip strong {
      color: var(--text-main, #0f172a);
    }

    /* ── STOCK TABLE CARD & HEADERS ────────────────────────────────────── */
    .stock-table-card {
      background: var(--bg-card, #ffffff) !important;
      border: 1px solid var(--border-soft, #e2e8f0) !important;
      border-radius: 12px !important;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03) !important;
      padding: 1.25rem !important;
      margin-bottom: 1.25rem !important;
    }
    .stock-card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 0.75rem;
      margin-bottom: 1rem;
      padding-bottom: 0.75rem;
      border-bottom: 1px solid var(--border-soft, #f1f5f9);
    }
    .stock-card-title-group {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    .stock-stage-pill {
      font-size: 0.72rem;
      font-weight: 800;
      padding: 2px 8px;
      border-radius: 6px;
      letter-spacing: 0.5px;
    }
    .stock-stage-pill.is-raw  { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
    .stock-stage-pill.is-semi { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
    .stock-stage-pill.is-fg   { background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
    .stock-stage-pill.is-pkg  { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }

    .stock-card-title {
      font-size: 1.05rem;
      font-weight: 700;
      color: var(--text-main, #0f172a);
      margin: 0;
    }
    .stock-card-count-pill {
      font-size: 0.75rem;
      font-weight: 600;
      color: var(--text-muted, #64748b);
      background: var(--bg-hover, #f1f5f9);
      padding: 2px 8px;
      border-radius: 999px;
      border: 1px solid var(--border-soft, #e2e8f0);
    }
    .stock-low-alert-banner {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 4px 12px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 700;
      background: #dc2626;
      color: #ffffff;
      box-shadow: 0 2px 6px rgba(220, 38, 38, 0.25);
    }

    .stock-empty-state {
      text-align: center;
      padding: 2.5rem 1rem;
      color: var(--text-muted, #64748b);
    }
    .stock-empty-state .empty-icon {
      font-size: 2.2rem;
      display: block;
      margin-bottom: 0.5rem;
      opacity: 0.7;
    }

    /* Location Column Hover & Chip */
    .table-container table.stock-table td.location-col {
      cursor: pointer;
      color: var(--primary-light, #8a5a00) !important;
      font-weight: 600;
      white-space: nowrap !important;
      overflow: hidden !important;
      text-overflow: ellipsis !important;
      transition: all 0.15s ease;
    }
    .table-container table.stock-table td.location-col:hover {
      color: #2563eb !important;
      text-decoration: underline;
    }

    /* Dark Mode Adjustments */
    html.dark-mode .stock-header-title { color: #f8fafc; }
    html.dark-mode .stock-tabs-container { background: #0f172a; border-color: #334155; }
    html.dark-mode .stock-tab:not(.active) { color: #94a3b8 !important; }
    html.dark-mode .stock-tab:not(.active):hover { background: #1e293b !important; color: #f8fafc !important; }
    html.dark-mode .stock-tab:not(.active) .stock-tab-badge { background: #1e293b !important; color: #94a3b8 !important; border-color: #334155 !important; }
    html.dark-mode .stock-tab.active,
    html.dark-mode .stock-tab.active .stock-tab-label,
    html.dark-mode .stock-tab.active:hover,
    html.dark-mode .stock-tab.active:hover .stock-tab-label { color: #ffffff !important; }
    html.dark-mode .stock-toolbar-card { background: #1e293b; border-color: #334155; }
    html.dark-mode .stock-search-wrap input { background: #0f172a !important; border-color: #334155 !important; color: #f8fafc !important; }
    html.dark-mode .stock-count-chip { background: #0f172a; border-color: #334155; color: #94a3b8; }
    html.dark-mode .stock-count-chip strong { color: #f8fafc; }
    html.dark-mode .stock-table-card { background: #1e293b !important; border-color: #334155 !important; }
    html.dark-mode .stock-card-header { border-bottom-color: #334155; }
    html.dark-mode .stock-card-title { color: #f8fafc; }
    html.dark-mode .stock-card-count-pill { background: #0f172a; border-color: #334155; color: #94a3b8; }
    html.dark-mode .stock-action-btn-secondary { background: #1e293b !important; border-color: #334155 !important; color: #f8fafc !important; }
    html.dark-mode .stock-action-btn-secondary:hover { background: #334155 !important; }
    html.dark-mode .stock-low-toggle-btn { background: #1e293b !important; border-color: #ef4444 !important; color: #ef4444 !important; }
    html.dark-mode .stock-low-toggle-btn:hover { background: #2d1820 !important; }
    html.dark-mode .stock-low-toggle-btn.is-active { background: #dc2626 !important; color: #ffffff !important; }
  </style>

  <!-- Modern Segmented Navigation & Filter Toolbar -->
  <div class="stock-nav-bar">
    <div class="stock-tabs-container">
      <a href="{{ route(request()->segment(1) . '.stock') }}" class="stock-tab {{ !$typeFilter ? 'active is-all' : '' }}">
        <span class="stock-tab-icon">🌐</span>
        <span class="stock-tab-label">ALL</span>
        <span class="stock-tab-badge">{{ count($pageData['allStock']) }}</span>
      </a>
      <a href="{{ route(request()->segment(1) . '.stock', ['type' => 'raw']) }}" class="stock-tab {{ $typeFilter === 'RAW' ? 'active is-raw' : '' }}">
        <span class="stock-tab-icon">🌿</span>
        <span class="stock-tab-label">RAW</span>
        <span class="stock-tab-badge">{{ $rawItems->count() }}</span>
      </a>
      <a href="{{ route(request()->segment(1) . '.stock', ['type' => 'semi']) }}" class="stock-tab {{ $typeFilter === 'SEMI' ? 'active is-semi' : '' }}">
        <span class="stock-tab-icon">⚗️</span>
        <span class="stock-tab-label">SEMI</span>
        <span class="stock-tab-badge">{{ $semiItems->count() }}</span>
      </a>
      <a href="{{ route(request()->segment(1) . '.stock', ['type' => 'finished']) }}" class="stock-tab {{ ($typeFilter === 'FINISHED' || $typeFilter === 'FG') ? 'active is-fg' : '' }}">
        <span class="stock-tab-icon">✅</span>
        <span class="stock-tab-label">FG</span>
        <span class="stock-tab-badge">{{ $finishedItems->count() }}</span>
      </a>
      <a href="{{ route(request()->segment(1) . '.stock', ['type' => 'packaging']) }}" class="stock-tab {{ ($typeFilter === 'PACKAGING' || $typeFilter === 'PKG') ? 'active is-pkg' : '' }}">
        <span class="stock-tab-icon">📦</span>
        <span class="stock-tab-label">PACKAGING</span>
        <span class="stock-tab-badge">{{ $packagingItems->count() }}</span>
      </a>
    </div>

    @php
      $relevantForLow = match($typeFilter) {
        'RAW' => $rawItems,
        'SEMI' => $semiItems,
        'FINISHED', 'FG' => $finishedItems,
        'PACKAGING', 'PKG' => $packagingItems,
        default => $rawItems->concat($semiItems)->concat($finishedItems)->concat($packagingItems)
      };
      $currentLowStockCount = $relevantForLow->filter($isStockItemLow)->count();
    @endphp

    <div class="stock-quick-actions">
      <!-- Low Stock Only Quick Filter Toggle -->
      <button type="button" id="toggle-low-stock-btn" onclick="toggleLowStockOnly()" class="stock-low-toggle-btn" title="Filter to only products that need replenishment">
        <span class="low-stock-icon">⚠</span>
        <span id="toggle-low-stock-label">Show Low Stock Only</span>
        <span class="stock-low-badge" id="stock-low-badge-count" style="{{ $currentLowStockCount > 0 ? '' : 'display:none;' }}">{{ $currentLowStockCount }}</span>
      </button>
    </div>
  </div>

  <!-- Common Product Instant Search Bar -->
  <div class="stock-toolbar-card">
    <div class="stock-search-wrap">
      <svg class="stock-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
      <input type="text" id="global-product-search" placeholder="Search product name in {{ $typeFilter ? ($typeFilter === 'FINISHED' ? 'FG' : $typeFilter) : 'all stock' }}..." oninput="onGlobalProductSearch(this.value)">
      <button type="button" id="stock-search-clear-btn" class="stock-search-clear-btn" onclick="clearStockSearch()" title="Clear search">✕</button>
    </div>
    <div class="stock-toolbar-info">
      <span class="stock-count-chip">
        @if(!$typeFilter)
          Showing <strong id="total-products-count">{{ count($pageData['allStock']) }}</strong> Total Products
        @elseif($typeFilter === 'FINISHED' || $typeFilter === 'FG')
          Showing <strong id="total-products-count">{{ $finishedItems->count() }}</strong> Finished Goods (FG)
        @elseif($typeFilter === 'RAW')
          Showing <strong id="total-products-count">{{ $rawItems->count() }}</strong> Raw Materials
        @elseif($typeFilter === 'SEMI')
          Showing <strong id="total-products-count">{{ $semiItems->count() }}</strong> Semi-Finished Items
        @elseif($typeFilter === 'PACKAGING' || $typeFilter === 'PKG')
          Showing <strong id="total-products-count">{{ $packagingItems->count() }}</strong> Packaging Items
        @endif
      </span>
    </div>
  </div>

  @if(!$typeFilter || $typeFilter === 'RAW')
  <!-- RAW Stock -->
  <div class="card stock-table-card">
    @php
      $rawLowCount = $rawItems->filter($isStockItemLow)->count();
    @endphp
    <div class="stock-card-header">
      <div class="stock-card-title-group">
        <span class="stock-stage-pill is-raw">RAW</span>
        <h3 class="stock-card-title">🌿 Raw Material Stock</h3>
        <span class="stock-card-count-pill" id="raw-count-pill">{{ $rawItems->count() }} items</span>
      </div>
      <div class="stock-low-alert-banner" id="raw-low-alert-banner" style="{{ $rawLowCount > 0 ? '' : 'display:none;' }}">
        <span class="alert-icon">⚠</span>
        <span><strong id="raw-low-count-text">{{ $rawLowCount }}</strong> Low Stock Alert</span>
      </div>
    </div>
    @if($rawItems->isEmpty())
      <div class="stock-empty-state">
        <span class="empty-icon">🌿</span>
        <p>No raw stock recorded yet.</p>
      </div>
    @else
    <div class="table-container">
      <table class="stock-table">
        <thead><tr><th>Product</th><th>Total Qty</th><th>Unit</th><th>Rate (Ref)</th><th>min_qty</th><th>Location</th><th data-sortable="false">Action</th></tr></thead>
        <tbody id="raw-stock-tbody">
@foreach($rawItems as $s)
          @php 
            $alertLimit = $getStockAlertLimit($s);
            $qty = (float) ($s->quantity ?? 0);
            $hasQty = $qty > 0;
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
            <td style="font-weight:bold;">
              ₹{{ number_format($s->rate ?? 0, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit" onclick="adminUpdateRate('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ $s->rate ?? 0 }}', '{{ addslashes($s->name) }}')" title="Edit Rate" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              @endif
            </td>
            <td style="font-weight:bold; color:var(--text-color);">
              {{ number_format($alertLimit, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit" onclick="adminSetLimit('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ $alertLimit }}', '{{ addslashes($s->name) }}')" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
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
              <div style="display:flex; align-items:center; gap:0.4rem;">
                <button class="btn-icon edit" onclick="adminAdjustStock('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ addslashes($s->name) }}', {{ $s->quantity }})" title="Adjust Stock">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
                @if($hasQty)
                  <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="Cannot delete: Stock has quantity ({{ number_format($s->quantity, 2) }} {{ $s->unit }}). Quantity must be 0 to delete.">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @else
                  <button class="btn-icon delete" onclick="adminDeleteStock('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ addslashes($s->name) }}')" title="Delete Stock Entry">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @endif
              </div>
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
  <div class="card stock-table-card">
    @php
      $semiLowCount = $semiItems->filter($isStockItemLow)->count();
    @endphp
    <div class="stock-card-header">
      <div class="stock-card-title-group">
        <span class="stock-stage-pill is-semi">SEMI</span>
        <h3 class="stock-card-title">⚗️ Semi-Finished Stock</h3>
        <span class="stock-card-count-pill" id="semi-count-pill">{{ $semiItems->count() }} items</span>
      </div>
      <div class="stock-low-alert-banner" id="semi-low-alert-banner" style="{{ $semiLowCount > 0 ? '' : 'display:none;' }}">
        <span class="alert-icon">⚠</span>
        <span><strong id="semi-low-count-text">{{ $semiLowCount }}</strong> Low Stock Alert</span>
      </div>
    </div>
    @if($semiItems->isEmpty())
      <div class="stock-empty-state">
        <span class="empty-icon">⚗️</span>
        <p>No semi-finished stock recorded yet.</p>
      </div>
    @else
    <div class="table-container">
      <table class="stock-table">
        <thead><tr><th>Product</th><th>Total Qty</th><th>Unit</th><th>Rate (Ref)</th><th>min_qty</th><th>Location</th><th data-sortable="false">Action</th></tr></thead>
        <tbody id="semi-stock-tbody">
          @foreach($semiItems as $s)
          @php 
            $alertLimit = $getStockAlertLimit($s);
            $qty = (float) ($s->quantity ?? 0);
            $hasQty = $qty > 0;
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
            <td style="font-weight:bold;">
              ₹{{ number_format($s->rate ?? 0, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit" onclick="adminUpdateRate('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ $s->rate ?? 0 }}', '{{ addslashes($s->name) }}')" title="Edit Rate" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              @endif
            </td>
            <td style="font-weight:bold; color:var(--text-color);">
              {{ number_format($alertLimit, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit" onclick="adminSetLimit('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ $alertLimit }}', '{{ addslashes($s->name) }}')" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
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
              <div style="display:flex; align-items:center; gap:0.4rem;">
                <button class="btn-icon edit" onclick="adminAdjustStock('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ addslashes($s->name) }}', {{ $s->quantity }})" title="Adjust Stock">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
                @if($hasQty)
                  <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="Cannot delete: Stock has quantity ({{ number_format($s->quantity, 2) }} {{ $s->unit }}). Quantity must be 0 to delete.">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @else
                  <button class="btn-icon delete" onclick="adminDeleteStock('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ addslashes($s->name) }}')" title="Delete Stock Entry">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @endif
              </div>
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
  <div class="card stock-table-card">
    @php
      $finishedLowCount = $finishedItems->filter($isStockItemLow)->count();
    @endphp
    <div class="stock-card-header">
      <div class="stock-card-title-group">
        <span class="stock-stage-pill is-fg">FG</span>
        <h3 class="stock-card-title">✅ Finished Goods (FG) Stock</h3>
        <span class="stock-card-count-pill" id="finished-count-pill">{{ $finishedItems->count() }} items</span>
      </div>
      <div class="stock-low-alert-banner" id="finished-low-alert-banner" style="{{ $finishedLowCount > 0 ? '' : 'display:none;' }}">
        <span class="alert-icon">⚠</span>
        <span><strong id="finished-low-count-text">{{ $finishedLowCount }}</strong> Low Stock Alert</span>
      </div>
    </div>
    @if($finishedItems->isEmpty())
      <div class="stock-empty-state">
        <span class="empty-icon">✅</span>
        <p>No Finished Goods (FG) stock recorded yet.</p>
      </div>
    @else
    <div class="table-container">
      <table class="stock-table">
        <thead><tr><th>Product</th><th>Total Qty</th><th>Unit</th><th>Rate (Ref)</th><th>min_qty</th><th>Location</th><th data-sortable="false">Action</th></tr></thead>
        <tbody id="finished-stock-tbody">
          @foreach($finishedItems as $s)
          @php 
            $alertLimit = $getStockAlertLimit($s);
            $qty = (float) ($s->quantity ?? 0);
            $hasQty = $qty > 0;
            $isLow = $isStockItemLow($s);
          @endphp
          <tr @if($isLow) class="low-stock-row" title="Low Stock! min_qty is {{ number_format($alertLimit, 2) }}" @endif>
            <td style="font-weight:400;">
              <div style="font-weight:normal; color:var(--text-color);" title="{{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_{{ $s->grade }}@endif (FG)">
                {{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_<strong>{{ $s->grade }}</strong>@endif <span style='font-weight:bold;'>(FG)</span>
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
            <td style="font-weight:bold;">
              ₹{{ number_format($s->rate ?? 0, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit" onclick="adminUpdateRate('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ $s->rate ?? 0 }}', '{{ addslashes($s->name) }}')" title="Edit Rate" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              @endif
            </td>
            <td style="font-weight:bold; color:var(--text-color);">
              {{ number_format($alertLimit, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit" onclick="adminSetLimit('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ $alertLimit }}', '{{ addslashes($s->name) }}')" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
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
              <div style="display:flex; align-items:center; gap:0.4rem;">
                <button class="btn-icon edit" onclick="adminAdjustStock('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ addslashes($s->name) }}', {{ $s->quantity }})" title="Adjust Stock">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
                @if($hasQty)
                  <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="Cannot delete: Stock has quantity ({{ number_format($s->quantity, 2) }} {{ $s->unit }}). Quantity must be 0 to delete.">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @else
                  <button class="btn-icon delete" onclick="adminDeleteStock('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ addslashes($s->name) }}')" title="Delete Stock Entry">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @endif
              </div>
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

  @if(!$typeFilter || $typeFilter === 'PACKAGING' || $typeFilter === 'PKG')
  <!-- Packaging Stock -->
  <div class="card stock-table-card" style="margin-top:1.25rem;">
    @php
      $packagingLowCount = $packagingItems->filter($isStockItemLow)->count();
    @endphp
    <div class="stock-card-header">
      <div class="stock-card-title-group">
        <span class="stock-stage-pill is-pkg">PKG</span>
        <h3 class="stock-card-title">📦 Packaging Material Stock</h3>
        <span class="stock-card-count-pill" id="packaging-count-pill">{{ $packagingItems->count() }} items</span>
      </div>
      <div class="stock-low-alert-banner" id="packaging-low-alert-banner" style="{{ $packagingLowCount > 0 ? '' : 'display:none;' }}">
        <span class="alert-icon">⚠</span>
        <span><strong id="packaging-low-count-text">{{ $packagingLowCount }}</strong> Low Stock Alert</span>
      </div>
    </div>
    @if($packagingItems->isEmpty())
      <div class="stock-empty-state">
        <span class="empty-icon">📦</span>
        <p>No packaging stock recorded yet.</p>
      </div>
    @else
    <div class="table-container">
      <table class="stock-table">
        <thead><tr><th>Product</th><th>Total Qty</th><th>Unit</th><th>Rate (Ref)</th><th>min_qty</th><th>Location</th><th data-sortable="false">Action</th></tr></thead>
        <tbody id="packaging-stock-tbody">
          @foreach($packagingItems as $s)
          @php 
            $alertLimit = $getStockAlertLimit($s);
            $qty = (float) ($s->quantity ?? 0);
            $hasQty = $qty > 0;
            $isLow = $isStockItemLow($s);
          @endphp
          <tr @if($isLow) class="low-stock-row" title="Low Stock! min_qty is {{ number_format($alertLimit, 2) }}" @endif>
            <td style="font-weight:400;">
              <div style="font-weight:normal; color:var(--text-color);" title="{{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_{{ $s->grade }}@endif (PM)">
                {{ $s->name }}@if($s->grade && !in_array(strtoupper(trim($s->grade)), ['NONE', 'N/A', 'NA', 'N / A'], true))_<strong>{{ $s->grade }}</strong>@endif <span style='font-weight:bold;'>(PM)</span>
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
            <td style="font-weight:bold;">
              ₹{{ number_format($s->rate ?? 0, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit" onclick="adminUpdateRate('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ $s->rate ?? 0 }}', '{{ addslashes($s->name) }}')" title="Edit Rate" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              @endif
            </td>
            <td style="font-weight:bold; color:var(--text-color);">
              {{ number_format($alertLimit, 2) }}
              @if(empty($isReadOnly))
              <button class="btn-icon edit" onclick="adminSetLimit('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ $alertLimit }}', '{{ addslashes($s->name) }}')" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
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
              <div style="display:flex; align-items:center; gap:0.4rem;">
                 <button class="btn-icon edit" onclick="adminAdjustStock('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ addslashes($s->name) }}', {{ $s->quantity }})" title="Adjust Stock">
                   <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                 </button>
                 @if($hasQty)
                   <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="Cannot delete: Stock has quantity ({{ number_format($s->quantity, 2) }} {{ $s->unit }}). Quantity must be 0 to delete.">
                     <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                   </button>
                 @else
                   <button class="btn-icon delete" onclick="adminDeleteStock('{{ $s->productId }}', '{{ $s->stage }}', '{{ $s->grade }}', '{{ addslashes($s->name) }}')" title="Delete Stock Entry">
                     <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                   </button>
                 @endif
              </div>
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
window.adminMasterLocations = @json($pageData['allLocations'] ?? \App\Models\Location::orderBy('name')->get(['id', 'name']));
window._swalAllLocations = window.adminMasterLocations;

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

function adminDeleteStock(productId, stage, grade, productName = '') {
  if (window.isReadOnly) { Swal.fire('Notice', 'You have view-only access.', 'info'); return; }
  Swal.fire({
    title: 'Delete Stock Entry?',
    text: `Are you sure you want to delete the stock entry for ${productName} (${stage})?`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#dc2626',
    confirmButtonText: 'Yes, delete it!'
  }).then((result) => {
    if (result.isConfirmed) {
      fetch(window.baseUrl + '/' + window.userSlug + '/stock/delete', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({ product_id: productId, stage, grade })
      })
      .then(async r => {
        const data = await r.json().catch(() => null);
        if (!data) {
          if (r.status === 419) throw new Error('Session expired. Please refresh the page.');
          throw new Error(`Server returned status ${r.status}`);
        }
        return data;
      })
      .then(d => {
        if (d.success) {
          Swal.fire('Deleted!', d.message || 'Stock entry deleted successfully.', 'success');
          setTimeout(() => location.reload(), 800);
        } else {
          Swal.fire('Error!', d.message || 'Could not delete stock.', 'error');
        }
      })
      .catch(e => {
        Swal.fire('Error!', 'Failed to delete: ' + e.message, 'error');
      });
    }
  });
}

function adminAddStock() {
  Swal.fire({
    title: 'Add Stock',
    html: `
      <div style="text-align:left;">
        <label style="font-size:0.82rem; font-weight:600; color:#6b7280;">📅 Date *</label>
        <input id="add-stock-date" type="date" value="${new Date().toISOString().split('T')[0]}" style="width:100%; padding:0.65rem; margin:0.35rem 0 0.85rem; border-radius:8px; background:#fff; border:1px solid #d1d5db; color:#333; font-weight:600;">

        <label style="font-size:0.82rem; font-weight:600; color:#6b7280;">Stock Type</label>
        <select id="add-stock-stage" onchange="onStockStageChange()" style="width:100%; padding:0.65rem; margin:0.35rem 0 0.85rem; border-radius:8px; background:#fff; border:1px solid #d1d5db; color:#333;">
          <option value="ALL">ALL</option>
          <option value="RAW">RAW</option>
          <option value="SEMI">SEMI</option>
          <option value="FINISHED">FG</option>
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
    customClass: {
      popup: 'swal-stock-popup'
    },
    showCancelButton: true,
    confirmButtonText: 'Add Stock',
    confirmButtonColor: '#f59e0b',
    cancelButtonColor: '#9ca3af',
    didOpen: () => {
      window.onStockStageChange = function() {
        const stage = document.getElementById('add-stock-stage').value;
        const productSelect = document.getElementById('add-stock-product');
        let filteredProducts = [];
        const targetStage = (stage === 'FG' ? 'FINISHED' : stage);
        if (targetStage === 'ALL') {
          filteredProducts = adminStockProducts.filter(p => p.is_active);
        } else {
          filteredProducts = adminStockProducts.filter(p => (p.type === targetStage || (targetStage === 'FINISHED' && p.type === 'FG')) && p.is_active);
        }
        filteredProducts.sort((a, b) => (a.name || '').trim().localeCompare((b.name || '').trim(), undefined, { sensitivity: 'base' }));
        
        productSelect.innerHTML = filteredProducts.map(p => {
          let t = (p.type === 'FINISHED' || p.type === 'FG') ? 'FG' : p.type;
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
        
        if (typeof $ !== 'undefined' && $.fn.select2) {
          if ($(productSelect).hasClass('select2-hidden-accessible')) {
            $(productSelect).select2('destroy');
          }
          $(productSelect).select2({
            dropdownParent: Swal.getPopup(),
            width: '100%',
            dropdownAutoWidth: false
          });
        }
        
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
      let stage = document.getElementById('add-stock-stage').value;
      if (stage === 'ALL') {
        const prod = adminStockProducts.find(p => String(p.id) === String(productId));
        stage = prod ? ((prod.type === 'FG' || prod.type === 'FINISHED') ? 'FINISHED' : ((prod.type === 'PKG' || prod.type === 'PM' || prod.type === 'PACKAGING') ? 'PACKAGING' : prod.type)) : 'RAW';
      } else if (stage === 'FG') {
        stage = 'FINISHED';
      } else if (stage === 'PKG' || stage === 'PM') {
        stage = 'PACKAGING';
      }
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
      const dateVal = document.getElementById('add-stock-date') ? document.getElementById('add-stock-date').value : '';
      return { product_id: productId, stage, grade, quantity, date: dateVal, adjust_type: 'add', reason };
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
      if (!data) {
        if (r.status === 419) throw new Error('Session expired. Please refresh the page.');
        throw new Error(`Server returned status ${r.status}`);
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

function adminAdjustStock(productId, stage, grade, productName = '', currentQty = 0) {
  if (window.isReadOnly) { Swal.fire('Notice', 'You have view-only access.', 'info'); return; }
  const stageLabel = { RAW: '🌿 Raw', SEMI: '⚗️ Semi-Finished', FINISHED: '✅ FG', PACKAGING: '📦 Packaging' }[stage] || stage;
  const isDefGrade = !grade || ['NONE', 'N/A', 'NA', 'N / A', 'NULL'].includes(String(grade).trim().toUpperCase());
  const displayGrade = !isDefGrade ? ` &nbsp;·&nbsp; Grade: <strong style="color:#333;">${grade}</strong>` : '';

  // Store adjustment context globally
  window._swalProductId = productId;
  window._swalStage = stage;
  window._swalGrade = grade;
  window._swalCurrentQty = parseFloat(currentQty) || 0;

  // Get locations breakdown instantly from serverPageData locationMappings
  const normGrade = isDefGrade ? 'NONE' : String(grade).trim().toUpperCase();
  const normStage = String(stage || '').trim().toUpperCase();
  const key1 = `${productId}_${normGrade}_${normStage}`;
  const key2 = `${productId}__${normStage}`;
  const key3 = `${productId}_${grade}_${stage}`;

  const locMap = (locationMappings && (locationMappings[key1] || locationMappings[key2] || locationMappings[key3])) 
    ? (locationMappings[key1] || locationMappings[key2] || locationMappings[key3]) 
    : {};
  const locBreakdown = [];
  for (const [locName, qty] of Object.entries(locMap)) {
    locBreakdown.push({ name: locName, quantity: parseFloat(qty) || 0 });
  }

  window._swalLocBreakdown = locBreakdown;

  // Background fetch to refresh fresh location breakdown silently with baseUrl & userSlug
  const locApiUrl = (window.baseUrl || '') + '/' + (window.userSlug ? window.userSlug + '/' : '') + `api/stock/locations?product_id=${productId}&stage=${stage}&grade=${encodeURIComponent(grade || '')}`;
  fetch(locApiUrl)
    .then(r => r.json())
    .then(data => {
      if (data && data.success && Array.isArray(data.breakdown)) {
        window._swalLocBreakdown = data.breakdown;
        populateSwalLocations();
      }
    }).catch(() => {});

  Swal.fire({
    title: 'Adjust Stock',
    html: `
      <div style="text-align:left; font-size:0.9rem; margin-bottom:1rem; color:#6b7280; background:var(--bg-sidebar, #FFF8EA); border:1px solid var(--border-soft, #ECE4CF); border-radius:8px; padding:10px 12px;">
        <strong style="color:var(--primary); font-size:1.05rem;">${escapeHtml(productName)} (${stage})</strong><br>
        <span style="font-size:0.85rem;">${stageLabel}${displayGrade}</span>
        <div style="margin-top:4px; font-size:0.85rem; color:#333;">Total Current Stock: <strong id="swal-total-stock-badge" style="color:var(--secondary);">${currentQty.toFixed(2)} kg</strong></div>
      </div>

      <label style="display:block;text-align:left;font-size:0.82rem;font-weight:600;color:#6b7280;margin-bottom:0.35rem;">
        📅 Adjustment Date *
      </label>
      <input type="date" id="swal-adj-date" value="${new Date().toISOString().split('T')[0]}" style="
        width:100%; padding:0.65rem 0.8rem; border-radius:8px;
        background:#fff; border:1px solid #d1d5db; color:#333;
        font-size:0.95rem; margin-bottom:1rem; outline:none; font-weight:600; box-sizing:border-box;
      ">

      <label style="display:block;text-align:left;font-size:0.82rem;font-weight:600;color:#6b7280;margin-bottom:0.35rem;">
        Adjustment Type
      </label>
      <select id="swal-adj-type" onchange="onSwalAdjTypeChange()" style="
        width:100%; padding:0.65rem 0.8rem; border-radius:8px;
        background:#fff; border:1px solid #d1d5db; color:#333;
        font-size:0.95rem; margin-bottom:1rem; outline:none; font-weight:600;
      ">
        <option value="set">🎯 Set — Override to exact quantity</option>
        <option value="add" selected>➕ Add — Increase current stock</option>
        <option value="subtract">➖ Subtract — Decrease current stock</option>
      </select>

      <div style="margin-bottom:1rem;">
        <label id="swal-loc-table-title" style="display:block; text-align:left; font-size:0.82rem; font-weight:700; color:#374151; margin-bottom:0.4rem; text-transform:uppercase;">
          Storage Locations &amp; Quantity (KG) *
        </label>
        <div style="border:1px solid #d1d5db; border-radius:8px; overflow:hidden; background:#ffffff; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
          <div style="background:#f9fafb; border-bottom:1px solid #e5e7eb; padding:0.45rem 0.8rem; display:flex; justify-content:space-between; align-items:center;">
            <span style="font-size:0.75rem; font-weight:700; color:#4b5563; text-transform:uppercase; letter-spacing:0.5px;">LOCATION NAME</span>
            <span style="font-size:0.75rem; font-weight:700; color:#4b5563; text-transform:uppercase; letter-spacing:0.5px; padding-right:1.2rem;">QTY</span>
          </div>
          <div id="swal-locations-table-body" style="max-height:220px; overflow-y:auto; padding:0.35rem 0.5rem;">
            <!-- Rendered by populateSwalLocations() -->
          </div>
          <div style="background:#f9fafb; border-top:1px solid #e5e7eb; padding:0.45rem 0.8rem; display:flex; justify-content:space-between; align-items:center; font-size:0.82rem; font-weight:600;">
            <span style="color:#6b7280;">Total To Adjust: <strong id="swal-total-entered-qty" style="color:#111827;">0.00 kg</strong></span>
            <span style="color:#6b7280;">Updated Total: <strong id="swal-new-total-stock" style="color:var(--primary, #d88a00);">${currentQty.toFixed(2)} kg</strong></span>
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

      <div style="display:flex; justify-content:flex-end; gap:0.75rem; border-top:1px solid #f3f4f6; padding-top:1rem; position:relative; z-index:1;">
        <button type="button" class="btn" onclick="Swal.clickConfirm()" style="padding:0.65rem 1.4rem; font-weight:700; background:#f59e0b; color:#ffffff; border:none; border-radius:8px; cursor:pointer;">Apply Adjustment</button>
        <button type="button" class="btn btn-secondary" onclick="Swal.close()" style="padding:0.65rem 1.4rem; font-weight:600; background:#f3f4f6; color:#4b5563; border:none; border-radius:8px; cursor:pointer;">Cancel</button>
      </div>
    `,
    background: '#ffffff',
    color: '#333333',
    showConfirmButton: false,
    showCancelButton: false,
    width: '600px',
    didOpen: (popup) => {
      if (popup) {
        popup.style.setProperty('overflow', 'visible', 'important');
        const htmlContainer = popup.querySelector('.swal2-html-container');
        if (htmlContainer) {
          htmlContainer.style.setProperty('overflow', 'visible', 'important');
        }
      }
      populateSwalLocations();
    },
    preConfirm: () => {
      const type = document.getElementById('swal-adj-type').value;
      const reason = document.getElementById('swal-reason').value.trim();
      const adjDate = document.getElementById('swal-adj-date') ? document.getElementById('swal-adj-date').value : '';
      const locInputs = document.querySelectorAll('#swal-locations-table-body .inner-qty-input');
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

      const firstMasterLoc = (window.adminMasterLocations && window.adminMasterLocations.length > 0)
        ? window.adminMasterLocations[0].name
        : (splits[0]?.location || '');

      return {
        type,
        reason,
        splits,
        mainQty: totalQtyEntered,
        location: splits[0]?.location || firstMasterLoc,
        date: adjDate
      };
    }
  }).then(result => {
    if (!result.isConfirmed) return;
    const { type, reason, splits, mainQty, location, date } = result.value;

    Swal.fire({
      title: 'Applying…',
      text: 'Updating stock record.',
      allowOutsideClick: false,
      background: '#ffffff',
      color: '#333333',
      didOpen: () => Swal.showLoading()
    });

    const payload = {
      product_id: productId,
      stage,
      grade,
      date,
      adjust_type: type,
      reason,
      location: location,
      quantity: mainQty
    };
    if (splits && splits.length > 0) {
      payload.location_splits = splits;
    }

    fetch(window.baseUrl + '/' + window.userSlug + '/stock/adjust', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken
      },
      body: JSON.stringify(payload)
    })
    .then(async r => {
      const data = await r.json().catch(() => null);
      if (!data) {
        if (r.status === 419) throw new Error('Session expired. Please refresh the page.');
        throw new Error(`Server returned status ${r.status}`);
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

function populateSwalLocations() {
  const container = document.getElementById('swal-locations-table-body');
  if (!container) return;

  const locMap = {};
  (window._swalLocBreakdown || []).forEach(l => {
    locMap[l.name.trim().toLowerCase()] = parseFloat(l.quantity) || 0;
  });

  const masterList = (window.adminMasterLocations && window.adminMasterLocations.length)
    ? window.adminMasterLocations
    : (window._swalAllLocations && window._swalAllLocations.length ? window._swalAllLocations : []);

  const namesSet = new Set();
  const allLocNames = [];
  masterList.forEach(l => {
    const n = (l.name || '').trim();
    if (n && !namesSet.has(n.toLowerCase())) {
      namesSet.add(n.toLowerCase());
      allLocNames.push(n);
    }
  });

  // Also include any location currently having stock for this item
  (window._swalLocBreakdown || []).forEach(l => {
    const n = (l.name || '').trim();
    if (n && !namesSet.has(n.toLowerCase())) {
      namesSet.add(n.toLowerCase());
      allLocNames.push(n);
    }
  });

  // Alphabetical sort of all configured locations
  allLocNames.sort((a, b) => a.localeCompare(b));

  // If no location has recorded stock yet, but total stock exists, assign to primary (first) location
  let totalAvailInBreakdown = Object.values(locMap).reduce((s, v) => s + v, 0);
  if (totalAvailInBreakdown <= 0.0001 && (window._swalCurrentQty || 0) > 0 && allLocNames.length > 0) {
    const primaryKey = allLocNames[0].trim().toLowerCase();
    locMap[primaryKey] = window._swalCurrentQty;
  }

  const type = document.getElementById('swal-adj-type')?.value || 'add';

  let html = '';
  allLocNames.forEach(locName => {
    const key = locName.trim().toLowerCase();
    const avail = locMap[key] !== undefined ? locMap[key] : 0;
    const initialVal = (type === 'set') ? (avail > 0 ? avail : '') : '';

    html += `
      <div class="swal-loc-row" id="swal-loc-row-${escapeHtml(locName)}" style="display:flex; justify-content:space-between; align-items:center; padding:0.45rem 0.5rem; margin-bottom:0.25rem; border-radius:6px; transition:background 0.15s ease, border-color 0.15s ease;">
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
            value="${initialVal}"
            oninput="onSwalLocInput(this)"
            onfocus="this.select(); onSwalLocFocus(this)"
            onblur="onSwalLocBlur(this)"
            style="width:90px; height:2.2rem; text-align:center; padding:0.2rem 0.4rem; font-size:0.95rem; font-weight:700; border:1.5px solid #d1d5db; border-radius:6px; background:#ffffff; color:#111827; outline:none; transition:all 0.15s ease;">
        </div>
      </div>
    `;
  });

  if (allLocNames.length === 0) {
    html = `<div style="text-align:center; color:#6b7280; padding:1rem; font-size:0.85rem;">No storage locations configured.</div>`;
  }

  container.innerHTML = html;
  recalcSwalTotals();
}

function onSwalLocFocus(input) {
  const row = input.closest('.swal-loc-row');
  if (row) {
    row.style.background = '#fffbeb';
    const nameEl = row.querySelector('.swal-loc-name');
    if (nameEl) nameEl.style.color = '#b45309';
  }
  input.style.borderColor = '#f59e0b';
  input.style.boxShadow = '0 0 0 3px rgba(245, 158, 11, 0.18)';
}

function onSwalLocBlur(input) {
  const row = input.closest('.swal-loc-row');
  const val = parseFloat(input.value) || 0;
  const avail = parseFloat(input.getAttribute('data-avail') || 0);
  const type = document.getElementById('swal-adj-type')?.value || 'add';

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

function onSwalLocInput(input) {
  const row = input.closest('.swal-loc-row');
  const val = parseFloat(input.value) || 0;
  const avail = parseFloat(input.getAttribute('data-avail') || 0);
  const type = document.getElementById('swal-adj-type')?.value || 'add';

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

  recalcSwalTotals();
}

function onSwalAdjTypeChange() {
  const type = document.getElementById('swal-adj-type')?.value || 'add';
  const titleLabel = document.getElementById('swal-loc-table-title');
  if (titleLabel) {
    if (type === 'set') {
      titleLabel.textContent = 'Storage Locations — Set Exact Quantity (KG) *';
    } else if (type === 'add') {
      titleLabel.textContent = 'Storage Locations — Quantity To Add (KG) *';
    } else {
      titleLabel.textContent = 'Storage Locations — Quantity To Subtract (KG) *';
    }
  }

  const inputs = document.querySelectorAll('#swal-locations-table-body .inner-qty-input');
  inputs.forEach(inp => {
    const avail = parseFloat(inp.getAttribute('data-avail') || 0);
    if (type === 'set') {
      inp.value = avail > 0 ? avail : '';
    } else {
      inp.value = '';
    }
    onSwalLocBlur(inp);
  });

  recalcSwalTotals();
}

function recalcSwalTotals() {
  const typeSelect = document.getElementById('swal-adj-type');
  const badge = document.getElementById('swal-total-stock-badge');
  const totalEnteredEl = document.getElementById('swal-total-entered-qty');
  const newTotalEl = document.getElementById('swal-new-total-stock');
  if (!typeSelect) return;

  const type = typeSelect.value;
  const inputs = document.querySelectorAll('#swal-locations-table-body .inner-qty-input');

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

function adminUpdateRate(productId, stage, grade, currentRate, name) {
  if (window.isReadOnly) { Swal.fire('Notice', 'You have view-only access.', 'info'); return; }
  
  const stageRaw = (stage || '').toUpperCase();
  const stageLabel = (stageRaw === 'FINISHED' || stageRaw === 'FG') ? 'FG' : (stageRaw === 'PACKAGING' || stageRaw === 'PKG' ? 'PM' : stageRaw);
  const gradeClean = (grade && !['NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', '-'].includes(grade.toUpperCase().trim())) ? grade.trim() : '';
  const itemSubtitle = stageLabel ? `(${stageLabel}${gradeClean ? ' - ' + gradeClean : ''})` : '';

  Swal.fire({
    title: 'Edit Rate',
    html: `
      <div style="text-align:left; font-size:0.95rem; margin-bottom:1rem; color:#333;">
        <strong style="color:#111827;">${name}</strong>
        ${itemSubtitle ? `<div style="font-size:0.85rem; font-weight:700; color:#d97706; margin-top:3px;">${itemSubtitle}</div>` : ''}
      </div>
      <label style="display:block;text-align:left;font-size:0.82rem;font-weight:600;color:#6b7280;margin-bottom:0.35rem;">
        Rate for this item (₹)
      </label>
      <input id="swal-rate-val" type="number" min="0" step="0.01" value="${currentRate}" style="width:100%; padding:0.65rem; border-radius:8px; border:1px solid #d1d5db; background:#fff; color:#333; font-weight:700; font-size:1.05rem;">
      <p style="text-align:left; font-size:0.75rem; color:#9ca3af; margin-top:6px; font-style:italic;">Updates rate specifically for this individual stock item (${stageLabel}${gradeClean ? ' ' + gradeClean : ''}).</p>
    `,
    background: '#ffffff',
    color: '#333333',
    showCancelButton: true,
    confirmButtonText: 'Save Rate',
    confirmButtonColor: '#f59e0b',
    cancelButtonColor: '#9ca3af',
    preConfirm: () => {
      const val = document.getElementById('swal-rate-val').value;
      if (val === '' || isNaN(val) || parseFloat(val) < 0) {
        Swal.showValidationMessage('Enter a valid positive rate');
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
          'Accept': 'application/json'
        },
        body: JSON.stringify({
          product_id: productId,
          stage: stage,
          grade: grade,
          rate: result.value
        })
      })
      .then(res => res.json())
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
          text: 'Network error',
          background: '#ffffff',
          color: '#333333',
          confirmButtonColor: '#f59e0b',
        });
      });
    }
  });
}

function adminSetLimit(productId, stage, grade, currentLimit, productName = '') {
  if (window.isReadOnly) { Swal.fire('Notice', 'You have view-only access.', 'info'); return; }
  const stageLabel = { RAW: '🌿 Raw', SEMI: '⚗️ Semi-Finished', FINISHED: '✅ FG', PACKAGING: '📦 Packaging' }[stage] || stage;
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
  const spinIcon = document.getElementById('refresh-spin-icon');
  if (spinIcon) spinIcon.classList.add('is-spinning');
  const indicator = document.getElementById('live-sync-indicator');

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
        indicator.innerHTML = `<span class="pulse-dot"></span> Auto-Refresh ON (${timeStr})`;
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

  // Update card count pills and total products count
  const countMapping = {
    'RAW': 'raw-count-pill',
    'SEMI': 'semi-count-pill',
    'FINISHED': 'finished-count-pill',
    'PACKAGING': 'packaging-count-pill'
  };
  for (const [st, pillId] of Object.entries(countMapping)) {
    const el = document.getElementById(pillId);
    if (el) el.textContent = `${grouped[st].length} items`;
  }
  const totalProductsEl = document.getElementById('total-products-count');
  if (totalProductsEl) totalProductsEl.textContent = stockData.length;

  let totalLowCount = 0;
  const lowStageMap = {
    'RAW': { banner: 'raw-low-alert-banner', text: 'raw-low-count-text' },
    'SEMI': { banner: 'semi-low-alert-banner', text: 'semi-low-count-text' },
    'FINISHED': { banner: 'finished-low-alert-banner', text: 'finished-low-count-text' },
    'PACKAGING': { banner: 'packaging-low-alert-banner', text: 'packaging-low-count-text' }
  };

  const getStockItemAlertLimit = (s) => (s.alert_limit !== null && s.alert_limit !== undefined)
    ? (parseFloat(s.alert_limit) || 0)
    : (parseFloat(s.threshold) || 0);
  const isStockLowItem = (s) => {
    const lim = getStockItemAlertLimit(s);
    const q = parseFloat(s.quantity) || 0;
    return lim > 0 && q <= lim;
  };

  for (const [stage, tbodyId] of Object.entries(stages)) {
    const tbody = document.getElementById(tbodyId);
    const items = grouped[stage];
    const stageLowCount = items.filter(isStockLowItem).length;
    if (tbody) totalLowCount += stageLowCount;

    const bannerCfg = lowStageMap[stage];
    if (bannerCfg) {
      const bannerEl = document.getElementById(bannerCfg.banner);
      const textEl = document.getElementById(bannerCfg.text);
      if (textEl) textEl.textContent = stageLowCount;
      if (bannerEl) bannerEl.style.display = stageLowCount > 0 ? 'inline-flex' : 'none';
    }

    if (!tbody) continue;
    
    // Sort items with low stock first, then alphabetically A to Z by product name and grade
    items.sort((a, b) => {
      const prioA = isStockLowItem(a) ? 0 : 1;
      const prioB = isStockLowItem(b) ? 0 : 1;
      if (prioA !== prioB) return prioA - prioB;

      const nameCmp = (a.name || '').trim().localeCompare((b.name || '').trim(), undefined, { sensitivity: 'base' });
      if (nameCmp !== 0) return nameCmp;
      return (a.grade || '').trim().localeCompare((b.grade || '').trim(), undefined, { sensitivity: 'base' });
    });

    if (items.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted">No stock recorded yet.</td></tr>`;
      continue;
    }

    let html = '';
    items.forEach(s => {
      const limit = getStockItemAlertLimit(s);
      const qty = parseFloat(s.quantity) || 0;
      const hasQty = qty > 0;
      const isLow = isStockLowItem(s);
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
            <div style="font-weight:normal; color:var(--text-color);" title="${escapeHtml(s.name)}${(s.grade && !['NONE', 'N/A', 'NA', 'N / A'].includes(s.grade.trim().toUpperCase())) ? '_' + escapeHtml(s.grade) : ''} (${s.stage === 'FINISHED' || s.stage === 'FG' ? 'FG' : (s.stage === 'PACKAGING' || s.stage === 'PKG' ? 'PM' : s.stage)})">
              ${escapeHtml(s.name)}${(s.grade && !['NONE', 'N/A', 'NA', 'N / A'].includes(s.grade.trim().toUpperCase())) ? '_<strong>' + escapeHtml(s.grade) + '</strong>' : ''} <span style="font-weight:bold;">(${s.stage === 'FINISHED' || s.stage === 'FG' ? 'FG' : (s.stage === 'PACKAGING' || s.stage === 'PKG' ? 'PM' : s.stage)})</span>
            </div>
          </td>
          <td style="font-weight:bold;">${qtyContent}</td>
          <td>${escapeHtml(s.unit || '')}</td>
          <td style="font-weight:bold;">
            ₹${window.number_format(s.rate ?? 0, 2)}
            ${window.isReadOnly ? '' : `
            <button class="btn-icon edit" onclick="adminUpdateRate('${s.productId}', '${s.stage}', '${s.grade}', '${s.rate ?? 0}', '${escapeHtml(s.name)}')" title="Edit Rate" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
            </button>
            `}
          </td>
          <td style="font-weight:bold; color:var(--text-color);">
            ${limit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}
            ${window.isReadOnly ? '' : `
            <button class="btn-icon edit" onclick="adminSetLimit('${s.productId}', '${s.stage}', '${s.grade}', '${limit}', '${escapeHtml(s.name)}')" title="Edit Min Qty" style="color:var(--secondary); padding: 0; margin-left: 0.4rem; background: none; border: none; cursor: pointer; display: inline-flex; vertical-align: middle;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
            </button>
            `}
          </td>
          <td class="location-col" data-product="${s.productId}" data-grade="${escapeHtml(s.grade)}" data-stage="${stage}" data-qty="${qty}" style="cursor:pointer; text-decoration:underline; color:var(--primary-light);" onclick="showLocationBreakdown(this)">${(parseFloat(s.quantity) <= 0) ? '📍 <span style="font-size:0.75rem; color:#6b7280;">Not Set</span>' : '📍 View Locations'}</td>
          <td>
            ${window.isReadOnly ? '<span style="font-size:0.75rem; color:var(--text-muted); font-style:italic;">View Only</span>' : `
            <div style="display:flex; align-items:center; gap:0.4rem;">
              <button class="btn-icon edit" onclick="adminAdjustStock('${s.productId}', '${s.stage}', '${s.grade}', '${escapeHtml(s.name)}', ${s.quantity})" title="Adjust Stock">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
              </button>
              ${hasQty ? `
                <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="Cannot delete: Stock has quantity (${formattedQty} ${escapeHtml(s.unit || '')}). Quantity must be 0 to delete.">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                </button>
              ` : `
                <button class="btn-icon delete" onclick="adminDeleteStock('${s.productId}', '${s.stage}', '${s.grade}', '${escapeHtml(s.name)}')" title="Delete Stock Entry">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                </button>
              `}
            </div>
            `}
          </td>
        </tr>
      `;
    });
    tbody.innerHTML = html;
  }
  const lowBadgeCountEl = document.getElementById('stock-low-badge-count');
  if (lowBadgeCountEl) {
    lowBadgeCountEl.textContent = totalLowCount;
    lowBadgeCountEl.style.display = totalLowCount > 0 ? 'inline-flex' : 'none';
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

function clearStockSearch() {
  const searchInput = document.getElementById('global-product-search');
  const clearBtn = document.getElementById('stock-search-clear-btn');
  if (searchInput) {
    searchInput.value = '';
    onGlobalProductSearch('');
    searchInput.focus();
  }
  if (clearBtn) {
    clearBtn.style.display = 'none';
  }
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
  const clearBtn = document.getElementById('stock-search-clear-btn');
  if (clearBtn) {
    clearBtn.style.display = (val && val.trim().length > 0) ? 'inline-flex' : 'none';
  }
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

window._swalAllLocations = window.adminMasterLocations || [];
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
  let allLocations = (window.adminMasterLocations && window.adminMasterLocations.length) ? [...window.adminMasterLocations] : [];
  if (!allLocations.length) {
    try {
      const locRes = await fetch(window.baseUrl + '/' + window.userSlug + '/api/locations');
      const locData = await locRes.json();
      if (locData.success && locData.locations) {
        allLocations = locData.locations;
      }
    } catch (e) {
      console.error('Failed to load locations', e);
    }
  }

  if (!allLocations) {
    allLocations = [];
  }
  
  const mappings = getStoredLocationMappings();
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
          <input type="number" id="swal-transfer-qty" min="0.01" step="0.01" placeholder="Qty (kg)" style="width:80px; padding:0.45rem; background:#ffffff; border:1px solid #d1d5db; color:#333333; border-radius:6px; font-size:0.8rem;">
          <button class="btn btn-sm" onclick="transferLocationMapping('${pId}', '${stage}', '${grade}', this)" style="padding:0.45rem 0.8rem;">Transfer</button>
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
  if (window.isReadOnly) { Swal.fire('Notice', 'You have view-only access.', 'info'); return; }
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
      Swal.showValidationMessage(data?.message || `Failed to save mapping (status ${res.status})`);
    }
  } catch(e) {
    Swal.showValidationMessage('Network error: ' + e.message);
  } finally {
    if (buttonEl) buttonEl.disabled = false;
  }
}

window.transferLocationMapping = async function(productId, stage, grade, buttonEl) {
  if (window.isReadOnly) { Swal.fire('Notice', 'You have view-only access.', 'info'); return; }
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
      Swal.showValidationMessage(data?.message || `Failed to transfer stock (status ${res.status})`);
    }
  } catch(e) {
    Swal.showValidationMessage('Network error: ' + e.message);
  } finally {
    if (buttonEl) buttonEl.disabled = false;
  }
}

function adminExportStockPdf() {
  Swal.fire({
    title: '📄 EXPORT STOCK VALUATION PDF',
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
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#1e293b !important; font-weight:600; padding-top:6px; border-top:1px dashed #e2e8f0;">
            <input type="checkbox" id="export-include-zero" checked style="width:20px; height:20px; cursor:pointer;"> Include 0 Quantity Products (All Products)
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
      const includeZero = document.getElementById('export-include-zero')?.checked ?? true;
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

      return { stages, selectedDate, includeZero };
    }
  }).then(result => {
    if (!result.isConfirmed) return;
    
    const { stages, selectedDate, includeZero } = result.value;
    const btn = document.querySelector('button[onclick="adminExportStockPdf()"]');
    
    window.downloadPdfAsync('{{ route(request()->segment(1) . ".stock.pdf") }}', {
      stages: stages.join(','),
      date: selectedDate,
      include_zero: includeZero ? 1 : 0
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
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer; color:#1e293b !important; font-weight:600; padding-top:6px; border-top:1px dashed #e2e8f0;">
            <input type="checkbox" id="export-csv-include-zero" checked style="width:20px; height:20px; cursor:pointer;"> Include 0 Quantity Products (All Products)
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
      const includeZero = document.getElementById('export-csv-include-zero')?.checked ?? true;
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

      return { stages, selectedDate, includeZero };
    }
  }).then(result => {
    if (!result.isConfirmed) return;
    
    const { stages, selectedDate, includeZero } = result.value;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '{{ route(request()->segment(1) . ".stock.csv") }}';
    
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
    
    const zeroInput = document.createElement('input');
    zeroInput.type = 'hidden';
    zeroInput.name = 'include_zero';
    zeroInput.value = includeZero ? '1' : '0';
    form.appendChild(zeroInput);
    
    if (selectedDate) {
      const dateInput = document.createElement('input');
      dateInput.type = 'hidden';
      dateInput.name = 'date';
      dateInput.value = selectedDate;
      form.appendChild(dateInput);
    }
    
    document.body.appendChild(form);
    form.submit();
    setTimeout(() => {
      if (document.body.contains(form)) {
        document.body.removeChild(form);
      }
    }, 1000);
  });
}



window.initBsProductSelect2 = function(selectElement) {
  if (!selectElement) return;
  const $select = $(selectElement);
  if (!$select.length) return;

  if (typeof jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') {
    setTimeout(() => window.initBsProductSelect2(selectElement), 50);
    return;
  }

  if ($select.hasClass('select2-hidden-accessible')) {
    try {
      $select.select2('destroy');
    } catch (e) {}
  }

  $select.select2({
    placeholder: 'SELECT PRODUCT...',
    allowClear: false,
    width: '100%',
    dropdownAutoWidth: false,
    dropdownCssClass: 'bs-product-select2-dropdown',
    matcher: function(params, data) {
      if (!params.term || $.trim(params.term) === '') {
        return data;
      }
      if (!data.text) {
        return null;
      }
      const term = params.term.toLowerCase().trim();
      const text = data.text.toLowerCase();
      const tokens = term.split(/\s+/).filter(Boolean);
      for (let i = 0; i < tokens.length; i++) {
        if (text.indexOf(tokens[i]) === -1) {
          return null;
        }
      }
      return data;
    },
    templateResult: function(data) {
      if (!data.id) {
        return $(`<span style="color:#9ca3af; font-weight:500;">${escapeHtml(data.text)}</span>`);
      }
      const el = data.element;
      const stage = el ? el.getAttribute('data-stage') : '';
      const unit = el ? el.getAttribute('data-unit') : '';
      const grade = el ? el.getAttribute('data-grade') : '';
      const prodName = el ? el.getAttribute('data-name') : data.text;

      let badgeColor = '#6b7280';
      let badgeBg = '#f3f4f6';
      let badgeBorder = '#d1d5db';
      if (stage === 'RAW') { badgeColor = '#065f46'; badgeBg = '#d1fae5'; badgeBorder = '#a7f3d0'; }
      else if (stage === 'SEMI') { badgeColor = '#1e40af'; badgeBg = '#dbeafe'; badgeBorder = '#bfdbfe'; }
      else if (stage === 'FINISHED' || stage === 'FG') { badgeColor = '#92400e'; badgeBg = '#fef3c7'; badgeBorder = '#fde68a'; }
      else if (stage === 'PACKAGING' || stage === 'PKG') { badgeColor = '#0369a1'; badgeBg = '#e0f2fe'; badgeBorder = '#bae6fd'; }

      let gradeBadge = '';
      if (grade && !['NONE', 'N/A', 'NA', 'N / A'].includes(grade.trim().toUpperCase())) {
        gradeBadge = `<span class="prod-grade-badge" style="font-size:0.7rem; font-weight:700; padding:1px 6px; border-radius:4px; background:#e0e7ff; color:#3730a3; border:1px solid #c7d2fe; margin-left:4px;">${escapeHtml(grade)}</span>`;
      }

      const displayStage = (stage === 'FINISHED' ? 'FG' : (stage === 'PACKAGING' ? 'PKG' : stage));

      return $(`
        <div class="prod-option-row" style="display:flex; justify-content:space-between; align-items:center; width:100%; padding:2px 0;">
          <div style="display:flex; align-items:center; gap:4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
            <span class="prod-name" style="font-weight:700; color:#111827;">${escapeHtml(prodName)}</span>
            ${gradeBadge}
          </div>
          <div style="display:flex; align-items:center; gap:6px; flex-shrink:0; margin-left:8px;">
            <span class="prod-stage-badge" style="font-size:0.68rem; font-weight:700; padding:1px 6px; border-radius:4px; background:${badgeBg}; color:${badgeColor}; border:1px solid ${badgeBorder};">${displayStage}</span>
            ${unit ? `<span class="prod-unit" style="font-size:0.72rem; color:#4b5563; font-weight:600;">(${escapeHtml(unit)})</span>` : ''}
          </div>
        </div>
      `);
    },
    templateSelection: function(data) {
      if (!data.id) return data.text;
      return data.text;
    }
  });

  $select.off('select2:open.bsFocus').on('select2:open.bsFocus', function() {
    setTimeout(() => {
      const searchBox = document.querySelector('.bs-product-select2-dropdown .select2-search__field, .select2-container--open .select2-search__field');
      if (searchBox) {
        searchBox.focus();
      }
    }, 15);
  });
};

window.onBsStageChange = function(element) {
  const row = element.closest('.bulk-stock-row');
  const stage = row.querySelector('.bs-stage').value;
  const productSelect = row.querySelector('.bs-product');
  
  const targetStage = (stage === 'FG' ? 'FINISHED' : stage);
  let filteredProducts = [];
  if (targetStage === 'ALL') {
    filteredProducts = adminStockProducts.filter(p => p.is_active);
  } else {
    filteredProducts = adminStockProducts.filter(p => (p.type === targetStage || (targetStage === 'FINISHED' && p.type === 'FG')) && p.is_active);
  }
  filteredProducts.sort((a, b) => (a.name || '').trim().localeCompare((b.name || '').trim(), undefined, { sensitivity: 'base' }));
  
  if (window.jQuery && $.fn.select2 && $(productSelect).hasClass('select2-hidden-accessible')) {
    try {
      $(productSelect).select2('destroy');
    } catch(e) {}
  }

  // Empty the select and add a blank option for placeholder
  $(productSelect).empty();
  
  const placeholderOpt = new Option('SELECT PRODUCT...', '', true, true);
  placeholderOpt.disabled = true;
  $(productSelect).append(placeholderOpt);
  
  // Append new options dynamically
  filteredProducts.forEach(p => {
    let t = (p.type === 'FINISHED' || p.type === 'FG') ? 'FG' : p.type;
    if (p.grades && p.grades.length > 0) {
      p.grades.forEach(g => {
        const val = `${p.id}|${g.name}`;
        const isDef = !g.name || ['NONE', 'N/A', 'NA', 'N / A'].includes(g.name.trim().toUpperCase());
        const gradeText = !isDef ? `_${g.name}` : '';
        const text = `${p.name}${gradeText} (${t})`;
        const opt = new Option(text, val, false, false);
        opt.setAttribute('data-unit', p.unit || 'kg');
        opt.setAttribute('data-stage', t);
        opt.setAttribute('data-name', p.name);
        opt.setAttribute('data-grade', g.name || 'NONE');
        $(productSelect).append(opt);
      });
    } else {
      const val = `${p.id}|NONE`;
      const text = `${p.name} (${t})`;
      const opt = new Option(text, val, false, false);
      opt.setAttribute('data-unit', p.unit || 'kg');
      opt.setAttribute('data-stage', t);
      opt.setAttribute('data-name', p.name);
      opt.setAttribute('data-grade', 'NONE');
      $(productSelect).append(opt);
    }
  });

  // Re-initialize Select2 Smart Search
  window.initBsProductSelect2(productSelect);
  
  $(productSelect).off('change.bsProd').on('change.bsProd', function() {
    onBsProductChange(this);
  });
  
  onBsProductChange(productSelect);
};

window.onBsProductChange = function(element) {
  const row = element.closest('.bulk-stock-row');
  const val = element.value;
  if (!val) return;
  const [productId, gradeName] = val.split('|');
  const prod = adminStockProducts.find(p => String(p.id) === String(productId));
  const prodName = prod ? prod.name : 'This product';

  // Prevention: Check if duplicate in another row of the current form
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
      html: `<strong>${escapeHtml(prodName)}</strong> is already selected in another row!<br><br>Multiple entries of the same product cannot be added in the same batch. Please enter the total quantity in one row.`,
      confirmButtonColor: '#f59e0b'
    });
    $(element).val('').trigger('change.select2');
    return;
  }

  if (prod) {
    const rateInput = row.querySelector('.bs-rate');
    if (rateInput && (!rateInput.value || rateInput.value === '0') && prod.rate) {
      rateInput.value = prod.rate;
    }
    const minQtyInput = row.querySelector('.bs-min-qty');
    if (minQtyInput && (!minQtyInput.value || minQtyInput.value === '0') && prod.threshold) {
      minQtyInput.value = prod.threshold;
    }
  }
};

window.toggleStockFormCard = function() {
  if (window.isReadOnly) { Swal.fire('Notice', 'You have view-only access.', 'info'); return; }
  const card = document.getElementById('stock-form-card');
  if (card) {
    const isOpening = card.style.display === 'none';
    card.style.display = isOpening ? 'block' : 'none';
    if (isOpening) {
      card.scrollIntoView({ behavior: 'smooth' });
      // Re-initialize all Select2 instances on visible card
      document.querySelectorAll('.bulk-stock-row .bs-product').forEach(sel => {
        window.initBsProductSelect2(sel);
      });
    }
  }
};

window.adminSaveBulkStock = function() {
  if (window.isReadOnly) { Swal.fire('Notice', 'You have view-only access.', 'info'); return; }
  const btn = document.getElementById('btn-save-stock-card');
  const rows = document.querySelectorAll('.bulk-stock-row');
  const fallbackDate = '{{ date('Y-m-d') }}';
  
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
      const prod = adminStockProducts.find(p => String(p.id) === String(productId));
      stage = prod ? ((prod.type === 'FG' || prod.type === 'FINISHED') ? 'FINISHED' : ((prod.type === 'PKG' || prod.type === 'PM' || prod.type === 'PACKAGING') ? 'PACKAGING' : prod.type)) : 'RAW';
    } else if (stage === 'FG') {
      stage = 'FINISHED';
    } else if (stage === 'PKG' || stage === 'PM') {
      stage = 'PACKAGING';
    }
    let grade = gradeVal || 'NONE';
    const rowDate = (row.querySelector('.bs-date') && row.querySelector('.bs-date').value) ? row.querySelector('.bs-date').value : fallbackDate;
    const alertLimit = parseFloat(row.querySelector('.bs-min-qty').value);
    const rate = parseFloat(row.querySelector('.bs-rate') ? row.querySelector('.bs-rate').value : NaN);
    const note = row.querySelector('.bs-note').value.trim();
    const locInputs = row.querySelectorAll('.loc-qty-input');
    const locations = [];
    let sumLocQty = 0;
    locInputs.forEach(input => {
      const q = parseFloat(input.value) || 0;
      if (q > 0) {
        locations.push({ name: input.getAttribute('data-loc'), qty: q });
        sumLocQty += q;
      }
    });
    
    let qtyVal = parseFloat(row.querySelector('.bs-loc-qty')?.value) || 0;
    if (sumLocQty > 0) {
      qtyVal = sumLocQty;
    }
    
    if (productId && qtyVal > 0) {
      const fallbackLocName = (window.adminMasterLocations && window.adminMasterLocations.length > 0) ? window.adminMasterLocations[0].name : '';
      const finalLocs = locations.length > 0 
        ? locations 
        : (fallbackLocName ? [{ name: fallbackLocName, qty: qtyVal }] : []);

      items.push({
        product_id: productId,
        stage: stage,
        grade: grade,
        date: rowDate,
        alert_limit: isNaN(alertLimit) ? null : alertLimit,
        rate: isNaN(rate) ? null : rate,
        note: note,
        quantity: qtyVal,
        locations: finalLocs
      });
    } else {
      hasError = true;
    }
  });
  
  if (items.length === 0) {
    Swal.fire('Validation Error', 'Please select a product and enter a quantity (>0).', 'error');
    return;
  }
  
  if (hasError) {
    Swal.fire('Incomplete Rows', 'Some rows have missing product or quantity. Please complete or remove incomplete rows before saving.', 'warning');
    return;
  }

  // Duplicate product prevention across rows in the batch
  const seenRowKeys = new Set();
  for (const item of items) {
    const prod = adminStockProducts.find(p => String(p.id) === String(item.product_id));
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
    body: JSON.stringify({ items, date: items[0]?.date || fallbackDate })
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      // 1. Reset form (but don't hide it)
      document.querySelectorAll('.bs-loc-qty').forEach(inp => inp.value = '');
      document.querySelectorAll('.loc-qty-input').forEach(inp => inp.value = '');
      document.querySelectorAll('.loc-dropdown-text').forEach(t => t.textContent = '📍 Select Locations');
      document.querySelectorAll('.custom-location-menu').forEach(m => m.style.display = 'none');

      // 2. Immediate live stock fetch
      fetchLiveStock();

      // 3. Show non-blocking toast
      Swal.fire({
        icon: 'success',
        title: 'Stock Saved!',
        text: 'Stock entries added successfully.',
        timer: 1000,
        showConfirmButton: false,
        background: '#ffffff',
        color: '#333333'
      });

      // 4. Auto-refresh page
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

window.toggleLocDropdown = function(btn) {
  const menu = btn.nextElementSibling;
  const isShown = menu && (menu.style.display === 'block' || window.getComputedStyle(menu).display === 'block');
  
  // Close all open location dropdowns first and reset styling
  document.querySelectorAll('.custom-location-menu').forEach(m => {
    m.style.display = 'none';
    const r = m.closest('.bulk-stock-row');
    if (r) r.style.zIndex = '';
    const c = m.closest('.bs-col-location');
    if (c) c.style.zIndex = '';
    const d = m.closest('.custom-location-dropdown');
    if (d) d.style.zIndex = '';
  });
  
  const card = document.getElementById('stock-form-card');
  const wrapper = document.getElementById('stock-rows-wrapper');
  if (card) card.style.zIndex = '1000';
  if (wrapper) wrapper.style.zIndex = '50';

  if (menu && !isShown) {
    menu.style.display = 'block';
    if (card) card.style.zIndex = '99999';
    if (wrapper) wrapper.style.zIndex = '99999';
    const row = btn.closest('.bulk-stock-row');
    if (row) row.style.zIndex = '999999';
    const col = btn.closest('.bs-col-location');
    if (col) col.style.zIndex = '999999';
    const drop = btn.closest('.custom-location-dropdown');
    if (drop) drop.style.zIndex = '999999';
  }
};

document.addEventListener('click', function(e) {
  if (!e.target.closest('.custom-location-dropdown')) {
    document.querySelectorAll('.custom-location-menu').forEach(menu => {
      menu.style.display = 'none';
      const row = menu.closest('.bulk-stock-row');
      if (row) row.style.zIndex = '';
      const col = menu.closest('.bs-col-location');
      if (col) col.style.zIndex = '';
      const drop = menu.closest('.custom-location-dropdown');
      if (drop) drop.style.zIndex = '';
    });
    const card = document.getElementById('stock-form-card');
    const wrapper = document.getElementById('stock-rows-wrapper');
    if (card) card.style.zIndex = '1000';
    if (wrapper) wrapper.style.zIndex = '50';
  }
});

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
      totalInput.value = total > 0 ? (Number.isInteger(total) ? total : total.toFixed(3).replace(/\.?0+$/, '')) : '';
    }
    
    const btnText = row.querySelector('.loc-dropdown-text');
    if (btnText) {
      if (selectedLocs.length === 0) {
        btnText.textContent = '📍 Select Locations';
      } else if (selectedLocs.length === 1) {
        btnText.textContent = `${selectedLocs[0]} (${total})`;
      } else {
        btnText.textContent = `${selectedLocs.length} Locs (${total})`;
      }
    }
  }
});

document.addEventListener('DOMContentLoaded', () => {
  // Initialize the single form on load
  const stageSelect = document.querySelector('#single-stock-row .bs-stage');
  if (stageSelect) {
    onBsStageChange(stageSelect);
  }
  
  // Instantly update all location labels on page load
  updateAllLocationLabels();

  const urlParams = new URLSearchParams(window.location.search);
  if (urlParams.get('low_stock') === '1' || urlParams.get('filter') === 'low') {
    toggleLowStockOnly();
  }

  if (sessionStorage.getItem('keepStockFormOpen') === 'true') {
    const el = document.getElementById('stock-form-card');
    if (el) el.style.display = 'block';
    sessionStorage.removeItem('keepStockFormOpen');
    document.querySelectorAll('.bulk-stock-row .bs-product').forEach(sel => {
      window.initBsProductSelect2(sel);
    });
  }
});

function addStockRow() {
    const wrapper = document.getElementById('stock-rows-wrapper');
    const firstRow = wrapper.querySelector('.bulk-stock-row');
    const newRow = firstRow.cloneNode(true);
    
    // Clear inputs in new row
    newRow.querySelectorAll('input').forEach(inp => {
        if (inp.type === 'number' || inp.type === 'text') inp.value = '';
    });
    newRow.querySelectorAll('.loc-qty-input').forEach(inp => inp.value = '');
    const dropdownText = newRow.querySelector('.loc-dropdown-text');
    if (dropdownText) dropdownText.textContent = '📍 Select Locations';
    const locMenu = newRow.querySelector('.custom-location-menu');
    if (locMenu) locMenu.style.display = 'none';
    
    // Set date of new row to previous row's date or today
    const prevDate = firstRow.querySelector('.bs-date')?.value || '{{ date('Y-m-d') }}';
    const dateInput = newRow.querySelector('.bs-date');
    if (dateInput) {
        dateInput.value = prevDate;
    }
    
    // Remove cloned Select2 container from newRow
    newRow.querySelectorAll('.select2-container').forEach(el => el.remove());
    
    // Clean all select elements and options in newRow
    newRow.querySelectorAll('select').forEach(sel => {
        sel.classList.remove('select2-hidden-accessible');
        sel.removeAttribute('data-select2-id');
        sel.removeAttribute('tabindex');
        sel.removeAttribute('aria-hidden');
        sel.removeAttribute('id');
        sel.selectedIndex = 0;
    });
    newRow.querySelectorAll('option').forEach(opt => {
        opt.removeAttribute('data-select2-id');
    });
    
    // Hide grade wrapper initially if present
    const gradeWrapper = newRow.querySelector('.bs-grade-wrapper');
    if (gradeWrapper) gradeWrapper.style.display = 'none';

    // Add remove button
    let actionsDiv = newRow.querySelector('.row-actions');
    if (!actionsDiv) {
        actionsDiv = document.createElement('div');
        actionsDiv.className = 'row-actions form-group bs-col-actions';
        newRow.querySelector('.bulk-stock-fields').appendChild(actionsDiv);
    }
    actionsDiv.innerHTML = `<button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.bulk-stock-row').remove()" style="height: 1.8rem; padding: 0 0.55rem; background: #dc3545; color: white; border: none; font-weight: bold; line-height: 1.8rem; display: flex; align-items: center; justify-content: center; border-radius: 6px; font-size: 0.85rem;" title="Remove row">✖</button>`;

    // Add top border/margin to separate rows
    newRow.style.borderTop = '1px dashed #d1d5db';
    newRow.style.paddingTop = '1rem';
    newRow.style.marginTop = '1rem';

    // Remove any leftover IDs
    newRow.removeAttribute('id');

    wrapper.appendChild(newRow);
    
    // Trigger onBsStageChange to re-populate products and init select2 on newRow
    const stageSelect = newRow.querySelector('.bs-stage');
    if (typeof onBsStageChange === 'function' && stageSelect) {
        onBsStageChange(stageSelect);
    }
}
</script>

<style>
/* Hide spin arrows on location quantity inputs */
.loc-qty-input::-webkit-outer-spin-button,
.loc-qty-input::-webkit-inner-spin-button {
  -webkit-appearance: none;
  margin: 0;
}
.loc-qty-input {
  -moz-appearance: textfield;
}

/* High Contrast Overrides for Stock SweetAlert Modals */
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

/* Checkbox Card Option Containers & Labels */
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

/* Field Labels */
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

/* Inputs & Date Pickers */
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

/* Disable row hover effect for low stock (visual only, buttons remain clickable) */
tr.low-stock-no-hover:hover {
  background-color: inherit !important;
  color: inherit !important;
}
</style>
@endsection

<style>
/* White and Orange Theme for Forms */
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
</style>

<style>
/* Absolute override for all text in stock popup */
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
