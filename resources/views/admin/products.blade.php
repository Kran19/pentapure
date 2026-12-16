@extends('layouts.admin')

@section('content')
<div style="padding:1.5rem;">
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem; flex-wrap:wrap; gap:1rem;">
    <h2 style="margin:0;">🏷️ Products Master</h2>
    <div style="display:flex; gap:0.5rem;">
      <a href="{{ url(request()->segment(1) . '/products/pdf') }}" class="btn btn-secondary" style="width:auto; padding:0.6rem 1.2rem; border-color:#DDCFAF !important;">📄 Generate PDF Report</a>
      @if(empty($isReadOnly))
      <button class="btn" onclick="document.getElementById('prod-form').style.display='block'" style="width:auto; padding:0.6rem 1.2rem;">+ Add Product</button>
      @endif
    </div>
  </div>

  @if(empty($isReadOnly))
  <div id="prod-form" class="card" style="display:none; margin-bottom:1.5rem; padding:1.2rem;">
    <div class="card-title">Add Product</div>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:1rem;">
      <div class="form-group">
        <label>Name *</label>
        <input type="text" id="p-name" placeholder="Product name">
      </div>
      <div class="form-group">
        <label>Type *</label>
        <select id="p-type" onchange="toggleGradeDisplay()">
          <option value="RAW">RAW</option>
          <option value="SEMI">SEMI</option>
          <option value="FINISHED">FINISHED</option>
          <option value="PACKAGING">PACKAGING</option>
        </select>
      </div>
      <div class="form-group">
        <label>Unit *</label>
        <div style="display:flex; flex-direction:column; gap:4px;">
          <select id="p-unit-select" onchange="toggleCustomUnitInput()" style="width:100%;">
            <option value="KG" selected>KG</option>
            <option value="LTR">LTR</option>
            <option value="PCS">PCS</option>
            <option value="OTHER">OTHER (TYPE CUSTOM)</option>
          </select>
          <input type="text" id="p-unit-custom" placeholder="Type custom unit (e.g. BOTTLE, BOX)" style="display:none; width:100%; margin-top:4px;">
        </div>
      </div>
      <input type="hidden" id="p-threshold" value="0.00">
    </div>

    <div id="grade-selection-area" style="margin-top:1rem; border-top:1px solid var(--glass-border); padding-top:1rem;">
        <label style="font-size:0.9rem; color:var(--primary-light); margin-bottom:0.5rem; display:block;">Select Allowed Grades for this Product</label>
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:8px;">
            @foreach($pageData['allGrades'] as $g)
            <label style="display:flex; align-items:center; gap:8px; font-size:0.85rem; background:var(--bg-hover); border:1px solid var(--border-soft); padding:6px 10px; border-radius:6px; cursor:pointer;">
                <input type="checkbox" name="p-grades" value="{{ $g->id }}" {{ in_array(strtoupper(trim($g->name)), ['N/A', 'NONE', 'NA', 'N / A']) ? 'checked' : '' }} style="width:auto;"> {{ $g->name }}
            </label>
            @endforeach
        </div>
    </div>

    <div style="margin-top:1rem; border-top:1px solid var(--glass-border); padding-top:1rem;">
        <label style="font-size:0.9rem; color:var(--primary-light); margin-bottom:0.5rem; display:block;">Visible To / Allowed User Types</label>
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(140px, 1fr)); gap:8px;">
            @foreach(['ADMIN', 'STOCK_MANAGER', 'SALES', 'DISPATCH'] as $role)
            <label style="display:flex; align-items:center; gap:8px; font-size:0.85rem; background:var(--bg-hover); border:1px solid var(--border-soft); padding:6px 10px; border-radius:6px; cursor:pointer;">
                <input type="checkbox" name="p-roles" value="{{ $role }}" checked style="width:auto;"> {{ $role === 'STOCK_MANAGER' ? 'STOCK MANAGER' : $role }}
            </label>
            @endforeach
        </div>
    </div>

    <div style="display:flex; gap:1rem; margin-top:1.5rem;">
      <button class="btn" id="btn-save-prod" onclick="adminSaveProduct()" style="width:auto; padding:0.6rem 1.5rem;">Save Product</button>
      <button class="btn btn-secondary" onclick="document.getElementById('prod-form').style.display='none'" style="width:auto; padding:0.6rem 1.5rem;">Cancel</button>
    </div>
  </div>
  @endif

  <!-- Common Product Instant Search Bar -->
  <div class="card" style="padding:0.85rem 1.2rem; margin-bottom:1.5rem; background:var(--bg-card); border:1px solid var(--border-soft); border-radius:10px;">
    <div style="display:flex; align-items:center; gap:0.75rem;">
      <span style="font-size:1.1rem; color:var(--text-muted);">🔍</span>
      <input type="text" id="global-product-search" placeholder="Search product name across RAW, SEMI, FINISHED, and PACKAGING..." oninput="onGlobalProductSearch(this.value)" style="width:100%; padding:0.6rem 0.9rem; border-radius:8px; font-size:0.9rem; border:1px solid var(--border-soft); background:var(--bg-hover); color:var(--text-main); outline:none;">
    </div>
  </div>

  @php 
    $rawProds = $pageData['rawProducts'];
    $semiProds = $pageData['semiProducts'];
    $finishedProds = $pageData['finishedProducts'];
    $packagingProds = $pageData['packagingProducts'] ?? collect();
  @endphp

  <!-- RAW Products -->
  <div id="raw-section" class="card" style="padding:1.2rem; margin-bottom:1.5rem;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
      <div class="card-title" style="color:var(--primary-light); margin:0;">🌿 RAW Materials ({{ $rawProds->count() }})</div>
    </div>
    <div class="table-container">
      <table class="product-table" data-filterable="false">
        <thead>
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>Grades</th>
            <th>Unit</th>
            <th>Active</th>
            @if(empty($isReadOnly))
            <th>Actions</th>
            @endif
          </tr>
        </thead>
        <tbody id="raw-tbody">
          @foreach($rawProds as $p)
          <tr>
            <td>{{ $loop->iteration }}</td>
            <td class="prod-name" style="font-weight:400;">{{ $p['name'] }}</td>
            <td style="white-space:normal; min-width:200px;">
                @if(!empty($p['gradeNames']))
                  @foreach($p['gradeNames'] as $gn)
                      @php $dispGn = strtoupper(trim((string) $gn)) === 'NONE' ? 'N/A' : trim((string) $gn); @endphp
                      <span style="font-size:0.75rem; background:var(--bg-hover); color:var(--primary-light); padding:4px 8px; border-radius:6px; margin:2px; display:inline-block; border:1px solid var(--primary-light); font-weight:600;">{{ $dispGn }}</span>
                  @endforeach
                @endif
            </td>
            <td>{{ $p['unit'] }}</td>

            <td>
              @if(empty($isReadOnly))
              <label class="switch">
                <input type="checkbox" {{ $p['is_active'] ? 'checked' : '' }} onchange="adminToggleProduct({{ $p['id'] }})">
                <span class="slider"></span>
              </label>
              @else
              <span class="badge" style="background: {{ $p['is_active'] ? 'rgba(34, 197, 94, 0.15)' : 'rgba(239, 68, 68, 0.15)' }}; color: {{ $p['is_active'] ? '#22c55e' : '#ef4444' }}; border: 1px solid {{ $p['is_active'] ? 'rgba(34, 197, 94, 0.3)' : 'rgba(239, 68, 68, 0.3)' }}; font-size: 0.75rem; padding: 4px 8px; border-radius: 6px; font-weight: 600;">
                {{ $p['is_active'] ? 'ACTIVE' : 'INACTIVE' }}
              </span>
              @endif
            </td>
            @if(empty($isReadOnly))
            <td>
              @php
                $canDelete = isset($p->can_delete) ? $p->can_delete : ((float)($p->current_stock ?? 0) <= 0);
                $cannotDeleteTitle = $p->cannot_delete_reason ?? ("Cannot delete: Product currently has " . number_format((float)($p->current_stock ?? 0), 2) . " " . ($p->unit ?? 'units') . " in Stock");
              @endphp
              <div class="action-btns">
                <button class="btn-icon edit" onclick="adminEditProduct({{ json_encode($p) }})" title="Edit">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
                @if(!$canDelete)
                  <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="{{ $cannotDeleteTitle }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @else
                  <button class="btn-icon delete" onclick="adminDeleteProduct({{ $p['id'] }})" title="Delete">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @endif
              </div>
            </td>
            @endif
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div id="raw-pagination" style="display:flex; justify-content:space-between; align-items:center; margin-top:1.2rem; flex-wrap:wrap; gap:10px; padding-top:0.8rem; border-top:1px solid rgba(255,255,255,0.05);">
      <div class="pagination-info" style="font-size:0.85rem; color:var(--text-muted);"></div>
      <div class="pagination-controls" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;"></div>
    </div>
  </div>

  <!-- SEMI Products -->
  <div id="semi-section" class="card" style="padding:1.2rem; margin-bottom:1.5rem;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
      <div class="card-title" style="color:var(--warning); margin:0;">⏳ SEMI Products ({{ $semiProds->count() }})</div>
    </div>
    <div class="table-container">
      <table class="product-table" data-filterable="false">
        <thead>
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>Grades</th>
            <th>Unit</th>
            <th>Active</th>
            @if(empty($isReadOnly))
            <th>Actions</th>
            @endif
          </tr>
        </thead>
        <tbody id="semi-tbody">
          @foreach($semiProds as $p)
          <tr>
            <td>{{ $loop->iteration }}</td>
            <td class="prod-name" style="font-weight:400;">{{ $p['name'] }}</td>
            <td style="white-space:normal; min-width:200px;">
                @if(!empty($p['gradeNames']))
                  @foreach($p['gradeNames'] as $gn)
                      @php $dispGn = strtoupper(trim((string) $gn)) === 'NONE' ? 'N/A' : trim((string) $gn); @endphp
                      <span style="font-size:0.75rem; background:var(--bg-hover); color:var(--warning); padding:4px 8px; border-radius:6px; margin:2px; display:inline-block; border:1px solid var(--warning); font-weight:600;">{{ $dispGn }}</span>
                  @endforeach
                @endif
            </td>
            <td>{{ $p['unit'] }}</td>

            <td>
              @if(empty($isReadOnly))
              <label class="switch">
                <input type="checkbox" {{ $p['is_active'] ? 'checked' : '' }} onchange="adminToggleProduct({{ $p['id'] }})">
                <span class="slider"></span>
              </label>
              @else
              <span class="badge" style="background: {{ $p['is_active'] ? 'rgba(34, 197, 94, 0.15)' : 'rgba(239, 68, 68, 0.15)' }}; color: {{ $p['is_active'] ? '#22c55e' : '#ef4444' }}; border: 1px solid {{ $p['is_active'] ? 'rgba(34, 197, 94, 0.3)' : 'rgba(239, 68, 68, 0.3)' }}; font-size: 0.75rem; padding: 4px 8px; border-radius: 6px; font-weight: 600;">
                {{ $p['is_active'] ? 'ACTIVE' : 'INACTIVE' }}
              </span>
              @endif
            </td>
            @if(empty($isReadOnly))
            <td>
              @php
                $canDelete = isset($p->can_delete) ? $p->can_delete : ((float)($p->current_stock ?? 0) <= 0);
                $cannotDeleteTitle = $p->cannot_delete_reason ?? ("Cannot delete: Product currently has " . number_format((float)($p->current_stock ?? 0), 2) . " " . ($p->unit ?? 'units') . " in Stock");
              @endphp
              <div class="action-btns">
                <button class="btn-icon edit" onclick="adminEditProduct({{ json_encode($p) }})" title="Edit">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
                @if(!$canDelete)
                  <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="{{ $cannotDeleteTitle }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @else
                  <button class="btn-icon delete" onclick="adminDeleteProduct({{ $p['id'] }})" title="Delete">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @endif
              </div>
            </td>
            @endif
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div id="semi-pagination" style="display:flex; justify-content:space-between; align-items:center; margin-top:1.2rem; flex-wrap:wrap; gap:10px; padding-top:0.8rem; border-top:1px solid rgba(255,255,255,0.05);">
      <div class="pagination-info" style="font-size:0.85rem; color:var(--text-muted);"></div>
      <div class="pagination-controls" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;"></div>
    </div>
  </div>

  <!-- FINISHED Products -->
  <div id="finished-section" class="card" style="padding:1.2rem; margin-bottom:1.5rem;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
      <div class="card-title" style="color:var(--secondary); margin:0;">📦 FINISHED Products ({{ $finishedProds->count() }})</div>
    </div>
    <div class="table-container">
      <table class="product-table" data-filterable="false">
        <thead>
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>Grades</th>
            <th>Unit</th>
            <th>Active</th>
            @if(empty($isReadOnly))
            <th>Actions</th>
            @endif
          </tr>
        </thead>
        <tbody id="fin-tbody">
          @foreach($finishedProds as $p)
          <tr>
            <td>{{ $loop->iteration }}</td>
            <td class="prod-name" style="font-weight:400;">{{ $p['name'] }}</td>
            <td style="white-space:normal; min-width:200px;">
                @if(!empty($p['gradeNames']))
                  @foreach($p['gradeNames'] as $gn)
                      @php $dispGn = strtoupper(trim((string) $gn)) === 'NONE' ? 'N/A' : trim((string) $gn); @endphp
                      <span style="font-size:0.75rem; background:var(--bg-hover); color:var(--secondary); padding:4px 8px; border-radius:6px; margin:2px; display:inline-block; border:1px solid var(--secondary); font-weight:600;">{{ $dispGn }}</span>
                  @endforeach
                @endif
            </td>
            <td>{{ $p['unit'] }}</td>

            <td>
              @if(empty($isReadOnly))
              <label class="switch">
                <input type="checkbox" {{ $p['is_active'] ? 'checked' : '' }} onchange="adminToggleProduct({{ $p['id'] }})">
                <span class="slider"></span>
              </label>
              @else
              <span class="badge" style="background: {{ $p['is_active'] ? 'rgba(34, 197, 94, 0.15)' : 'rgba(239, 68, 68, 0.15)' }}; color: {{ $p['is_active'] ? '#22c55e' : '#ef4444' }}; border: 1px solid {{ $p['is_active'] ? 'rgba(34, 197, 94, 0.3)' : 'rgba(239, 68, 68, 0.3)' }}; font-size: 0.75rem; padding: 4px 8px; border-radius: 6px; font-weight: 600;">
                {{ $p['is_active'] ? 'ACTIVE' : 'INACTIVE' }}
              </span>
              @endif
            </td>
            @if(empty($isReadOnly))
            <td>
              @php
                $canDelete = isset($p->can_delete) ? $p->can_delete : ((float)($p->current_stock ?? 0) <= 0);
                $cannotDeleteTitle = $p->cannot_delete_reason ?? ("Cannot delete: Product currently has " . number_format((float)($p->current_stock ?? 0), 2) . " " . ($p->unit ?? 'units') . " in Stock");
              @endphp
              <div class="action-btns">
                <button class="btn-icon edit" onclick="adminEditProduct({{ json_encode($p) }})" title="Edit">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
                @if(!$canDelete)
                  <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="{{ $cannotDeleteTitle }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @else
                  <button class="btn-icon delete" onclick="adminDeleteProduct({{ $p['id'] }})" title="Delete">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @endif
              </div>
            </td>
            @endif
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    <style>
      .btn-icon.is-disabled,
      .btn-icon.delete.is-disabled {
        opacity: 0.35 !important;
        cursor: not-allowed !important;
        pointer-events: auto !important;
      }
    </style>
    <div id="finished-pagination" style="display:flex; justify-content:space-between; align-items:center; margin-top:1.2rem; flex-wrap:wrap; gap:10px; padding-top:0.8rem; border-top:1px solid rgba(255,255,255,0.05);">
      <div class="pagination-info" style="font-size:0.85rem; color:var(--text-muted);"></div>
      <div class="pagination-controls" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;"></div>
    </div>
  </div>

  <!-- PACKAGING Products -->
  <div id="pkg-section" class="card" style="padding:1.2rem; margin-bottom:1.5rem;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
      <div class="card-title" style="color:#0284c7; margin:0;">📦 PACKAGING Materials ({{ $packagingProds->count() }})</div>
    </div>
    <div class="table-container">
      <table class="product-table" data-filterable="false">
        <thead>
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>Grades</th>
            <th>Unit</th>
            <th>Active</th>
            @if(empty($isReadOnly))
            <th>Actions</th>
            @endif
          </tr>
        </thead>
        <tbody id="pkg-tbody">
          @foreach($packagingProds as $p)
          <tr>
            <td>{{ $loop->iteration }}</td>
            <td class="prod-name" style="font-weight:400;">{{ $p['name'] }}</td>
            <td style="white-space:normal; min-width:200px;">
                @if(!empty($p['gradeNames']))
                  @foreach($p['gradeNames'] as $gn)
                      @php $dispGn = strtoupper(trim((string) $gn)) === 'NONE' ? 'N/A' : trim((string) $gn); @endphp
                      <span style="font-size:0.75rem; background:var(--bg-hover); color:#0284c7; padding:4px 8px; border-radius:6px; margin:2px; display:inline-block; border:1px solid #0284c7; font-weight:600;">{{ $dispGn }}</span>
                  @endforeach
                @endif
            </td>
            <td>{{ $p['unit'] }}</td>

            <td>
              @if(empty($isReadOnly))
              <label class="switch">
                <input type="checkbox" {{ $p['is_active'] ? 'checked' : '' }} onchange="adminToggleProduct({{ $p['id'] }})">
                <span class="slider"></span>
              </label>
              @else
              <span class="badge" style="background: {{ $p['is_active'] ? 'rgba(34, 197, 94, 0.15)' : 'rgba(239, 68, 68, 0.15)' }}; color: {{ $p['is_active'] ? '#22c55e' : '#ef4444' }}; border: 1px solid {{ $p['is_active'] ? 'rgba(34, 197, 94, 0.3)' : 'rgba(239, 68, 68, 0.3)' }}; font-size: 0.75rem; padding: 4px 8px; border-radius: 6px; font-weight: 600;">
                {{ $p['is_active'] ? 'ACTIVE' : 'INACTIVE' }}
              </span>
              @endif
            </td>
            @if(empty($isReadOnly))
            <td>
              @php
                $canDelete = isset($p->can_delete) ? $p->can_delete : ((float)($p->current_stock ?? 0) <= 0);
                $cannotDeleteTitle = $p->cannot_delete_reason ?? ("Cannot delete: Product currently has " . number_format((float)($p->current_stock ?? 0), 2) . " " . ($p->unit ?? 'units') . " in Stock");
              @endphp
              <div class="action-btns">
                <button class="btn-icon edit" onclick="adminEditProduct({{ json_encode($p) }})" title="Edit">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
                @if(!$canDelete)
                  <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="{{ $cannotDeleteTitle }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @else
                  <button class="btn-icon delete" onclick="adminDeleteProduct({{ $p['id'] }})" title="Delete">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                  </button>
                @endif
              </div>
            </td>
            @endif
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div id="packaging-pagination" style="display:flex; justify-content:space-between; align-items:center; margin-top:1.2rem; flex-wrap:wrap; gap:10px; padding-top:0.8rem; border-top:1px solid rgba(255,255,255,0.05);">
      <div class="pagination-info" style="font-size:0.85rem; color:var(--text-muted);"></div>
      <div class="pagination-controls" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;"></div>
    </div>
  </div>





<script>
const csrfToken = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
const paginationInstances = {};

function initTablePagination(tbodyId, paginationId, pageSize = 10) {
  const tbody = document.getElementById(tbodyId);
  const paginationContainer = document.getElementById(paginationId);
  if (!tbody || !paginationContainer) return;

  const allRows = Array.from(tbody.querySelectorAll('tr'));
  let activeRows = allRows;
  let currentPage = 1;

  function refresh(page = 1) {
    const totalRows = activeRows.length;
    const totalPages = Math.ceil(totalRows / pageSize) || 1;
    currentPage = Math.max(1, Math.min(page, totalPages));
    const startIdx = (currentPage - 1) * pageSize;
    const endIdx = startIdx + pageSize;

    allRows.forEach(r => r.style.display = 'none');

    activeRows.forEach((row, idx) => {
      if (idx >= startIdx && idx < endIdx) {
        row.style.display = '';
      } else {
        row.style.display = 'none';
      }
    });

    const infoEl = paginationContainer.querySelector('.pagination-info');
    if (infoEl) {
      const shownStart = totalRows === 0 ? 0 : startIdx + 1;
      const shownEnd = Math.min(endIdx, totalRows);
      infoEl.textContent = `Showing ${shownStart} to ${shownEnd} of ${totalRows} entries`;
    }

    const controlsEl = paginationContainer.querySelector('.pagination-controls');
    if (controlsEl) {
      controlsEl.innerHTML = '';
      if (totalPages <= 1) return;

      const prevBtn = document.createElement('button');
      prevBtn.className = 'btn btn-sm btn-secondary';
      prevBtn.style.cssText = 'width:auto; padding:0.35rem 0.9rem; font-size:0.8rem; font-weight:600; cursor:pointer; border-radius:20px; border:1px solid var(--border-soft, #d1d5db); background:#fff; color:#64748b;';
      prevBtn.innerHTML = '&laquo; PREV';
      prevBtn.disabled = currentPage === 1;
      if (currentPage === 1) prevBtn.style.opacity = '0.4';
      prevBtn.onclick = () => refresh(currentPage - 1);
      controlsEl.appendChild(prevBtn);

      let startPage = Math.max(1, currentPage - 2);
      let endPage = Math.min(totalPages, currentPage + 2);

      if (startPage > 1) {
        const firstBtn = document.createElement('button');
        firstBtn.className = 'btn btn-sm btn-secondary';
        firstBtn.style.cssText = 'width:auto; min-width:32px; padding:0.35rem 0.75rem; font-size:0.8rem; font-weight:600; cursor:pointer; border-radius:20px; border:1px solid var(--border-soft, #d1d5db); background:#fff; color:#334155;';
        firstBtn.textContent = '1';
        firstBtn.onclick = () => refresh(1);
        controlsEl.appendChild(firstBtn);

        if (startPage > 2) {
          const dots = document.createElement('span');
          dots.style.cssText = 'color:var(--text-muted); padding:0 4px;';
          dots.textContent = '...';
          controlsEl.appendChild(dots);
        }
      }

      for (let p = startPage; p <= endPage; p++) {
        const pageBtn = document.createElement('button');
        const isActive = p === currentPage;
        pageBtn.className = isActive ? 'btn btn-sm' : 'btn btn-sm btn-secondary';
        pageBtn.style.cssText = `width:auto; min-width:32px; padding:0.35rem 0.75rem; font-size:0.8rem; cursor:pointer; border-radius:20px; ${isActive ? 'background:#f59e0b; color:#fff; font-weight:bold; border:1px solid #f59e0b; box-shadow:0 2px 4px rgba(245,158,11,0.25);' : 'border:1px solid var(--border-soft, #d1d5db); background:#fff; color:#334155; font-weight:600;'}`;
        pageBtn.textContent = p;
        pageBtn.onclick = () => refresh(p);
        controlsEl.appendChild(pageBtn);
      }

      if (endPage < totalPages) {
        if (endPage < totalPages - 1) {
          const dots = document.createElement('span');
          dots.style.cssText = 'color:var(--text-muted); padding:0 4px;';
          dots.textContent = '...';
          controlsEl.appendChild(dots);
        }

        const lastBtn = document.createElement('button');
        lastBtn.className = 'btn btn-sm btn-secondary';
        lastBtn.style.cssText = 'width:auto; min-width:32px; padding:0.35rem 0.75rem; font-size:0.8rem; font-weight:600; cursor:pointer; border-radius:20px; border:1px solid var(--border-soft, #d1d5db); background:#fff; color:#334155;';
        lastBtn.textContent = totalPages;
        lastBtn.onclick = () => refresh(totalPages);
        controlsEl.appendChild(lastBtn);
      }

      const nextBtn = document.createElement('button');
      nextBtn.className = 'btn btn-sm btn-secondary';
      nextBtn.style.cssText = 'width:auto; padding:0.35rem 0.9rem; font-size:0.8rem; font-weight:700; cursor:pointer; border-radius:20px; border:1px solid var(--border-soft, #d1d5db); background:#fff; color:#0284c7;';
      nextBtn.innerHTML = 'NEXT &raquo;';
      nextBtn.disabled = currentPage === totalPages;
      if (currentPage === totalPages) nextBtn.style.opacity = '0.4';
      nextBtn.onclick = () => refresh(currentPage + 1);
      controlsEl.appendChild(nextBtn);
    }
  }

  function filter(query) {
    const q = (query || '').trim().toUpperCase();
    if (!q) {
      activeRows = allRows;
    } else {
      activeRows = allRows.filter(tr => {
        const td = tr.querySelector('.prod-name');
        return td && (td.textContent || td.innerText).toUpperCase().indexOf(q) > -1;
      });
    }
    refresh(1);
  }

  paginationInstances[tbodyId] = { refresh, filter };
  refresh(1);
}

function onGlobalProductSearch(val) {
  if (paginationInstances['raw-tbody']) paginationInstances['raw-tbody'].filter(val);
  if (paginationInstances['semi-tbody']) paginationInstances['semi-tbody'].filter(val);
  if (paginationInstances['fin-tbody']) paginationInstances['fin-tbody'].filter(val);
  if (paginationInstances['pkg-tbody']) paginationInstances['pkg-tbody'].filter(val);
}

function filterTable(input, tbodyId) {
  if (paginationInstances[tbodyId]) {
    paginationInstances[tbodyId].filter(input.value);
  }
}

function toggleGradeDisplay() {
    const type = document.getElementById('p-type').value;
    const area = document.getElementById('grade-selection-area');
    area.style.display = (type === 'RAW' || type === 'PACKAGING') ? 'none' : 'block';
}

function toggleCustomUnitInput() {
  const sel = document.getElementById('p-unit-select').value;
  const customInput = document.getElementById('p-unit-custom');
  if (sel === 'OTHER') {
    customInput.style.display = 'block';
  } else {
    customInput.style.display = 'none';
  }
}

function getSelectedUnitValue() {
  const sel = document.getElementById('p-unit-select').value;
  if (sel === 'OTHER') {
    const custom = document.getElementById('p-unit-custom').value.trim();
    return custom ? custom.toUpperCase() : 'KG';
  }
  return sel;
}

const allGrades = @json($pageData['allGrades']);

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;'
  }[char]));
}

let editingProductId = null;

function adminEditProduct(prod) {
  if (window.isReadOnly) {
    if (window.app && window.app.toast) {
      window.app.toast('You have View-Only access. Editing products is disabled.', 'warning');
    } else if (typeof Swal !== 'undefined') {
      Swal.fire('View Only', 'You have View-Only access. Editing products is disabled.', 'info');
    }
    return;
  }
  editingProductId = prod.id;
  
  // Build the grades HTML
  let gradesHtml = '';
  const prodGradeIds = prod.gradeIds || [];
  const lockedGradeIds = prod.locked_grade_ids || [];
  const gradeStocks = prod.grade_stocks || {};

  allGrades.forEach(g => {
    const isLocked = lockedGradeIds.includes(g.id);
    const stockInfo = gradeStocks[g.id] || null;
    const stockQty = stockInfo ? stockInfo.qty : 0;
    const isChecked = isLocked || prodGradeIds.includes(g.id);
    const qtyText = stockQty > 0 ? (stockQty % 1 === 0 ? stockQty.toFixed(0) : stockQty.toFixed(2)) : '0';
    const unitText = escapeHtml(prod.unit || 'KG');

    if (isLocked) {
      gradesHtml += `
        <label title="Cannot unselect: ${qtyText} ${unitText} currently in stock" 
               style="display:flex; align-items:center; justify-content:space-between; gap:6px; font-size:0.85rem; background:#fffbeb; border:1.5px solid #f59e0b; padding:6px 10px; border-radius:6px; cursor:not-allowed; user-select:none;"
               onclick="event.preventDefault(); Swal.showValidationMessage('🔒 Grade &quot;${escapeHtml(g.name)}&quot; has ${qtyText} ${unitText} in stock and cannot be unselected.'); return false;">
          <div style="display:flex; align-items:center; gap:8px; min-width:0;">
            <input type="checkbox" id="swal-grade-${g.id}" value="${g.id}" checked disabled data-locked="true" data-stock-qty="${stockQty}" style="width:auto; cursor:not-allowed;">
            <span style="font-weight:700; color:#92400e; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${escapeHtml(g.name)}</span>
          </div>
          <span style="font-size:0.7rem; font-weight:700; background:#f59e0b; color:#ffffff; padding:2px 6px; border-radius:4px; white-space:nowrap; flex-shrink:0;" title="${qtyText} ${unitText} in stock">🔒 ${qtyText} ${unitText}</span>
        </label>`;
    } else {
      const checkedAttr = isChecked ? 'checked' : '';
      gradesHtml += `
        <label style="display:flex; align-items:center; gap:8px; font-size:0.85rem; background:var(--bg-hover); border:1px solid var(--border-soft); padding:6px 10px; border-radius:6px; cursor:pointer;">
          <input type="checkbox" id="swal-grade-${g.id}" value="${g.id}" ${checkedAttr} style="width:auto; cursor:pointer;">
          <span style="font-weight:500; color:#374151;">${escapeHtml(g.name)}</span>
        </label>`;
    }
  });

  // Build the roles HTML
  let rolesHtml = '';
  const allRoles = ['ADMIN', 'STOCK_MANAGER', 'SALES', 'DISPATCH'];
  // Default to all roles if none are explicitly set
  const prodRoles = (prod.allowed_roles && prod.allowed_roles.length > 0) ? prod.allowed_roles : allRoles;
  allRoles.forEach(r => {
    const isChecked = prodRoles.includes(r) ? 'checked' : '';
    const labelText = r === 'STOCK_MANAGER' ? 'STOCK MANAGER' : r;
    rolesHtml += `<label style="display:flex; align-items:center; gap:8px; font-size:0.85rem; background:var(--bg-hover); border:1px solid var(--border-soft); padding:6px 10px; border-radius:6px; cursor:pointer;"><input type="checkbox" id="swal-role-${r}" value="${r}" ${isChecked} style="width:auto;"> ${labelText}</label>`;
  });

  // Build the Unit logic
  const unitUpper = (prod.unit || 'KG').toUpperCase();
  const isCustomUnit = !['KG', 'LTR', 'PCS'].includes(unitUpper);

  Swal.fire({
    title: 'Edit Product',
    width: '600px',
    html: `
      <div style="text-align:left; display:flex; flex-direction:column; gap:1rem;">
        <div class="form-group">
          <label style="font-size:0.85rem; font-weight:600; color:#6b7280; display:block; margin-bottom:4px;">Name *</label>
          <input type="text" id="swal-p-name" value="${escapeHtml(prod.name)}" style="width:100%; padding:0.65rem; border-radius:8px; border:1px solid #d1d5db; background:#fff; color:#333;">
        </div>

        <div style="display:flex; gap:1rem;">
          <div class="form-group" style="flex:1;">
            <label style="font-size:0.85rem; font-weight:600; color:#6b7280; display:block; margin-bottom:4px;">Type *</label>
            <select id="swal-p-type" style="width:100%; padding:0.65rem; border-radius:8px; border:1px solid #d1d5db; background:#fff; color:#333;" onchange="document.getElementById('swal-grades-area').style.display = (this.value === 'RAW' || this.value === 'PACKAGING') ? 'none' : 'block'">
              <option value="RAW" ${prod.type === 'RAW' ? 'selected' : ''}>RAW</option>
              <option value="SEMI" ${prod.type === 'SEMI' ? 'selected' : ''}>SEMI</option>
              <option value="FINISHED" ${prod.type === 'FINISHED' ? 'selected' : ''}>FINISHED</option>
              <option value="PACKAGING" ${prod.type === 'PACKAGING' ? 'selected' : ''}>PACKAGING</option>
            </select>
          </div>
          
          <input type="hidden" id="swal-p-threshold" value="${prod.threshold || '0.00'}">
        </div>

        <div class="form-group">
          <label style="font-size:0.85rem; font-weight:600; color:#6b7280; display:block; margin-bottom:4px;">Unit *</label>
          <select id="swal-p-unit-select" style="width:100%; padding:0.65rem; border-radius:8px; border:1px solid #d1d5db; background:#fff; color:#333;" onchange="document.getElementById('swal-p-unit-custom').style.display = this.value === 'OTHER' ? 'block' : 'none'">
            <option value="KG" ${unitUpper === 'KG' ? 'selected' : ''}>KG</option>
            <option value="LTR" ${unitUpper === 'LTR' ? 'selected' : ''}>LTR</option>
            <option value="PCS" ${unitUpper === 'PCS' ? 'selected' : ''}>PCS</option>
            <option value="OTHER" ${isCustomUnit ? 'selected' : ''}>OTHER (TYPE CUSTOM)</option>
          </select>
          <input type="text" id="swal-p-unit-custom" value="${isCustomUnit ? unitUpper : ''}" placeholder="Type custom unit (e.g. BOTTLE)" style="display:${isCustomUnit ? 'block' : 'none'}; width:100%; padding:0.65rem; margin-top:8px; border-radius:8px; border:1px solid #d1d5db; background:#fff; color:#333;">
        </div>

        <div id="swal-grades-area" style="display:${(prod.type === 'RAW' || prod.type === 'PACKAGING') ? 'none' : 'block'}; margin-top:0.5rem;">
          <label style="font-size:0.85rem; font-weight:600; color:#6b7280; display:block; margin-bottom:8px;">Select Allowed Grades</label>
          <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:8px;">
            ${gradesHtml}
          </div>
        </div>

        <div style="margin-top:0.5rem;">
          <label style="font-size:0.85rem; font-weight:600; color:#6b7280; display:block; margin-bottom:8px;">Visible To / Allowed User Types</label>
          <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(100px, 1fr)); gap:8px;">
            ${rolesHtml}
          </div>
        </div>
      </div>
    `,
    background: '#ffffff',
    color: '#333333',
    showCancelButton: true,
    confirmButtonText: 'Update Product',
    confirmButtonColor: '#f59e0b',
    cancelButtonColor: '#9ca3af',
    preConfirm: () => {
      const name = document.getElementById('swal-p-name').value;
      if(!name) {
        Swal.showValidationMessage('Name is required');
        return false;
      }
      
      const type = document.getElementById('swal-p-type').value;
      const threshold = document.getElementById('swal-p-threshold').value;
      
      const selUnit = document.getElementById('swal-p-unit-select').value;
      let unit = selUnit;
      if(selUnit === 'OTHER') {
        unit = document.getElementById('swal-p-unit-custom').value.trim();
      }
      
      const selectedGrades = [];
      allGrades.forEach(g => {
        const el = document.getElementById(`swal-grade-${g.id}`);
        if (el && (el.checked || el.getAttribute('data-locked') === 'true')) {
          selectedGrades.push(g.id);
        }
      });
      
      const selectedRoles = [];
      allRoles.forEach(r => {
        if(document.getElementById(`swal-role-${r}`) && document.getElementById(`swal-role-${r}`).checked) selectedRoles.push(r);
      });

      return { name, type, unit, threshold, grades: selectedGrades, roles: selectedRoles };
    }
  }).then(result => {
    if(result.isConfirmed) {
      const formData = new FormData();
      formData.append('product_id', prod.id);
      formData.append('name', result.value.name);
      formData.append('type', result.value.type);
      formData.append('unit', result.value.unit);
      formData.append('rate', prod.rate || '0.00'); // preserve existing rate or default
      formData.append('threshold', result.value.threshold || '0.00');
      formData.append('grades', JSON.stringify(result.value.grades));
      formData.append('allowed_roles', JSON.stringify(result.value.roles));

      fetch(window.baseUrl + '/' + window.userSlug + '/products', {
        method: 'POST',
        headers: { 
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json'
        },
        body: formData
      })
      .then(async res => {
        let data;
        try {
          data = await res.json();
        } catch(e) {
          data = { success: false, message: 'Server returned error (' + res.status + ')' };
        }
        if (res.ok && data.success) {
          Swal.fire({ icon:'success', title:'Updated!', text:data.message, background: '#ffffff', color: '#333333', confirmButtonColor:'#f59e0b', timer:1500, showConfirmButton:false})
          .then(() => location.reload());
        } else {
          Swal.fire({ icon:'error', title:'Error', text:data.message || data.error || 'Failed to save', background: '#ffffff', color: '#333333', confirmButtonColor:'#f59e0b'});
        }
      })
      .catch(err => {
        console.error(err);
        Swal.fire({ icon:'error', title:'Error', text: err.message || 'Network error', background: '#ffffff', color: '#333333', confirmButtonColor:'#f59e0b'});
      });
    }
  });
}

function adminSaveProduct() {
  if (window.isReadOnly) {
    if (window.app && window.app.toast) {
      window.app.toast('You have View-Only access. Saving products is disabled.', 'warning');
    } else if (typeof Swal !== 'undefined') {
      Swal.fire('View Only', 'You have View-Only access. Saving products is disabled.', 'info');
    }
    return;
  }
  const btn = document.getElementById('btn-save-prod');
  btn.disabled = true;
  btn.style.opacity = '0.7';

  const selectedGrades = Array.from(document.querySelectorAll('input[name="p-grades"]:checked')).map(cb => cb.value);
  const selectedRoles = Array.from(document.querySelectorAll('input[name="p-roles"]:checked')).map(cb => cb.value);
  
  const formData = new FormData();
  if (editingProductId) formData.append('product_id', editingProductId);
  formData.append('name', document.getElementById('p-name').value);
  formData.append('type', document.getElementById('p-type').value);
  formData.append('unit', getSelectedUnitValue());
  formData.append('rate', '0.00');
  formData.append('threshold', document.getElementById('p-threshold').value || '0.00');
  formData.append('grades', JSON.stringify(selectedGrades));
  formData.append('allowed_roles', JSON.stringify(selectedRoles));
  
  fetch(window.baseUrl + '/' + window.userSlug + '/products', {
    method: 'POST',
    headers: { 
      'X-CSRF-TOKEN': csrfToken,
      'Accept': 'application/json'
    },
    body: formData
  }).then(async r => {
    let d;
    try {
      d = await r.json();
    } catch(e) {
      d = { success: false, message: 'Server error (' + r.status + ')' };
    }
    if (r.ok && d.success) { 
        Swal.fire({
          icon: 'success',
          title: 'Success',
          text: d.message,
          timer: 1000,
          showConfirmButton: false,
          background: '#ffffff',
          color: '#333333'
        }).then(() => {
            sessionStorage.setItem('keepProdFormOpen', 'true');
            location.reload();
        }); 
    } else {
        Swal.fire('Error', d.message || 'Failed to save product', 'error');
        btn.disabled = false;
        btn.style.opacity = '1';
    }
  }).catch(err => {
    Swal.fire('Error', err.message || 'Network error', 'error');
    btn.disabled = false;
    btn.style.opacity = '1';
  });
}

function adminToggleProduct(id) {
  if (window.isReadOnly) {
    if (window.app && window.app.toast) {
      window.app.toast('You have View-Only access.', 'warning');
    }
    return;
  }
  fetch(window.baseUrl + '/' + window.userSlug + '/products/toggle/' + id, {
    method: 'POST',
    headers: { 
      'X-CSRF-TOKEN': csrfToken,
      'Accept': 'application/json'
    }
  }).then(async r => {
    let d;
    try {
      d = await r.json();
    } catch(e) {
      d = { success: false, message: 'Server error' };
    }
    if (r.ok && d.success) {
      app.toast('Status updated');
    } else {
      app.toast(d.message || 'Error updating status', 'error');
      location.reload();
    }
  }).catch(err => {
    app.toast('Network error: ' + err.message, 'error');
  });
}

function adminDeleteProduct(id) {
  if (window.isReadOnly) {
    if (window.app && window.app.toast) {
      window.app.toast('You have View-Only access. Deleting products is disabled.', 'warning');
    } else if (typeof Swal !== 'undefined') {
      Swal.fire('View Only', 'You have View-Only access. Deleting products is disabled.', 'info');
    }
    return;
  }
  Swal.fire({
    title: 'Are you sure?',
    text: "You won't be able to revert this!",
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#3085d6',
    cancelButtonColor: '#d33',
    confirmButtonText: 'Yes, delete it!'
  }).then((result) => {
    if (result.isConfirmed) {
      fetch(window.baseUrl + '/' + window.userSlug + '/products/' + id, {
        method: 'DELETE',
        headers: { 
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json'
        }
      }).then(async r => {
        let d;
        try {
          d = await r.json();
        } catch(e) {
          d = { success: false, message: 'Server error (' + r.status + ')' };
        }
        if (r.ok && d.success) { 
          Swal.fire('Deleted!', d.message, 'success');
          setTimeout(() => location.reload(), 800); 
        } else {
          Swal.fire('Error!', d.message || 'Failed to delete product', 'error');
        }
      }).catch(err => {
        Swal.fire('Error!', err.message || 'Network error', 'error');
      });
    }
  });
}
toggleGradeDisplay();

document.addEventListener('DOMContentLoaded', function() {
  initTablePagination('raw-tbody', 'raw-pagination', 10);
  initTablePagination('semi-tbody', 'semi-pagination', 10);
  initTablePagination('fin-tbody', 'finished-pagination', 10);
  initTablePagination('pkg-tbody', 'packaging-pagination', 10);

  if (sessionStorage.getItem('keepProdFormOpen') === 'true' && !window.isReadOnly) {
    const pf = document.getElementById('prod-form');
    if (pf) pf.style.display = 'block';
    sessionStorage.removeItem('keepProdFormOpen');
  }
});
</script>
@endsection
