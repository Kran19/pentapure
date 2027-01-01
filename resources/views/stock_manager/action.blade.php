@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')
@php
  $nowIst = \Carbon\Carbon::now('Asia/Kolkata');
  $todayDateIst = $nowIst->format('Y-m-d');
  $nowTimeIst = $nowIst->format('H:i');

  $liveStockByProd = collect($pageData['liveStock'] ?? [])
      ->groupBy(fn($item) => (int) (data_get($item, 'productId') ?? data_get($item, 'product_id') ?? 0))
      ->map(fn($group) => (float) $group->sum(fn($item) => (float) data_get($item, 'quantity', 0)));

  $isDefaultGrade = fn($g) => in_array(strtoupper(trim((string) $g)), ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true);

  $productsJson = $pageData['products']->map(function($p) use ($liveStockByProd, $isDefaultGrade) {
      $gradesList = $p->grades
          ->filter(fn($g) => $g->is_active ?? true)
          ->pluck('name')
          ->map(fn($g) => $isDefaultGrade($g) ? 'N/A' : trim((string) $g))
          ->filter(fn($g) => $g !== '')
          ->unique(fn($g) => strtoupper($g))
          ->sortBy(fn($g) => $g === 'N/A' ? 0 : 1)
          ->values()
          ->toArray();

      return [
          'id' => $p->id,
          'name' => $p->name,
          'type' => $p->type,
          'unit' => $p->unit ?? 'kg',
          'avail' => round((float) ($liveStockByProd[$p->id] ?? 0), 3),
          'grades' => $gradesList
      ];
  });

  $smActionPrefix = (request()->segment(2) == 'stock-manager' || request()->segment(2) == 'stock_manager')
      ? request()->segment(1) . '/' . request()->segment(2)
      : request()->segment(1);
@endphp

<script>
  window.smInwardUrl = "{{ url($smActionPrefix . '/action') }}";
  window.smOutwardUrl = "{{ url($smActionPrefix . '/outward') }}";
</script>

<style>
.sm-card {
    background: #ffffff !important;
    border: 1px solid #e5e7eb !important;
    border-radius: 12px !important;
    padding: 1.5rem !important;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05) !important;
}
.sm-card label {
    color: #374151 !important;
    font-weight: 700 !important;
    font-size: 0.9rem;
    margin-bottom: 0.4rem;
    display: block;
}
.sm-card input,
.sm-card select,
.sm-card textarea {
    background-color: #ffffff !important;
    border: 1px solid #d1d5db !important;
    color: #111827 !important;
    -webkit-text-fill-color: #111827 !important;
    border-radius: 8px !important;
}
.custom-location-dropdown {
    width: 100%;
    position: relative;
}
.custom-location-dropdown button {
    width: 100%;
    text-align: left;
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #fff;
    border: 1px solid #d1d5db;
    padding: 0.65rem 0.75rem;
    font-size: 0.88rem;
    font-weight: 600;
    color: #111827;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s;
}
.custom-location-dropdown button:hover {
    border-color: #9ca3af;
    background: #f9fafb;
}
.custom-location-dropdown ul.dropdown-menu {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    z-index: 1000;
    width: 100%;
    max-height: 280px;
    overflow-y: auto;
    background: #fff;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    list-style: none;
    margin-top: 0.25rem;
    padding: 0.4rem;
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
}
.custom-location-dropdown ul.dropdown-menu li.loc-item-row {
    padding: 0.5rem 0.6rem;
    border-radius: 6px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    cursor: pointer;
    transition: background 0.15s ease;
    margin-bottom: 0.25rem;
}
.custom-location-dropdown ul.dropdown-menu li.loc-item-row:hover {
    background: #f3f4f6;
}
.custom-location-dropdown ul.dropdown-menu li.loc-item-row.is-selected {
    background: #eff6ff;
    border: 1px solid #bfdbfe;
}
/* Hide spin arrows on number inputs */
input[type=number].no-spinners::-webkit-outer-spin-button,
input[type=number].no-spinners::-webkit-inner-spin-button {
  -webkit-appearance: none;
  margin: 0;
}
input[type=number].no-spinners {
  -moz-appearance: textfield;
}

/* Select2 Smart Search Custom Styles */
.select2-container {
  width: 100% !important;
}
.select2-container .select2-selection--single {
  height: 2.75rem !important;
  border: 1px solid #d1d5db !important;
  border-radius: 8px !important;
  display: flex !important;
  align-items: center !important;
  background-color: #ffffff !important;
  transition: border-color 0.15s ease, box-shadow 0.15s ease !important;
}
.select2-container--default.select2-container--focus .select2-selection--single,
.select2-container--default.select2-container--open .select2-selection--single {
  border-color: #f59e0b !important;
  box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.18) !important;
  outline: none !important;
}
.select2-container--default .select2-selection--single .select2-selection__rendered {
  line-height: 2.75rem !important;
  padding-left: 0.75rem !important;
  padding-right: 2.4rem !important;
  color: #111827 !important;
  font-weight: 600 !important;
  font-size: 0.95rem !important;
  width: 100% !important;
  white-space: nowrap !important;
  overflow: hidden !important;
  text-overflow: ellipsis !important;
}
.select2-container--default .select2-selection--single .select2-selection__placeholder {
  color: #9ca3af !important;
  font-weight: 500 !important;
}
.select2-container--default .select2-selection--single .select2-selection__clear {
  position: absolute !important;
  right: 1.9rem !important;
  top: 50% !important;
  transform: translateY(-50%) !important;
  margin-right: 0 !important;
  color: #9ca3af !important;
  font-size: 1.15rem !important;
  font-weight: 700 !important;
  line-height: 1 !important;
}
.select2-container--default .select2-selection--single .select2-selection__clear:hover {
  color: #dc2626 !important;
}
.select2-container--default .select2-selection--single .select2-selection__arrow {
  height: 2.75rem !important;
  right: 0.5rem !important;
}
.select2-dropdown.sm-product-select2-dropdown,
.select2-dropdown {
  border: 1px solid #d1d5db !important;
  border-radius: 10px !important;
  box-shadow: 0 12px 28px rgba(0, 0, 0, 0.16) !important;
  background: #ffffff !important;
  z-index: 99999 !important;
  overflow: hidden !important;
}
.sm-product-select2-dropdown .select2-search--dropdown {
  padding: 8px !important;
  background: #f9fafb !important;
  border-bottom: 1px solid #e5e7eb !important;
}
.sm-product-select2-dropdown .select2-search--dropdown .select2-search__field {
  width: 100% !important;
  padding: 0.52rem 0.75rem !important;
  border: 1.5px solid #d1d5db !important;
  border-radius: 8px !important;
  font-size: 0.9rem !important;
  font-weight: 600 !important;
  color: #111827 !important;
  background: #ffffff !important;
  outline: none !important;
  box-sizing: border-box !important;
}
.sm-product-select2-dropdown .select2-search--dropdown .select2-search__field:focus {
  border-color: #f59e0b !important;
  box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.2) !important;
}
.sm-product-select2-dropdown .select2-results__options {
  max-height: 280px !important;
  overflow-y: auto !important;
  padding: 4px 0 !important;
}
.sm-product-select2-dropdown .select2-results__option {
  padding: 0.55rem 0.8rem !important;
  border-bottom: 1px solid #f3f4f6 !important;
  color: #111827 !important;
  background: #ffffff !important;
  font-size: 0.88rem !important;
  cursor: pointer !important;
}
.sm-product-select2-dropdown .select2-results__option:last-child {
  border-bottom: none !important;
}
.sm-product-select2-dropdown .select2-results__option[aria-selected="true"] {
  background-color: #fef9c3 !important;
  border-left: 3px solid #eab308 !important;
  color: #854d0e !important;
}
.sm-product-select2-dropdown .select2-results__option--highlighted,
.sm-product-select2-dropdown .select2-results__option--highlighted[aria-selected="true"],
.sm-product-select2-dropdown .select2-results__option--highlighted[aria-selected="false"] {
  background-color: #fef08a !important;
  color: #111827 !important;
  border-left: 3px solid #ca8a04 !important;
}
.sm-card input[type="date"],
.sm-card input[type="time"] {
  color-scheme: light;
}
.sm-dt-pill {
  border: 1px solid #d1d5db;
  background: #ffffff;
  color: #374151;
  font-size: 0.78rem;
  font-weight: 700;
  padding: 0.32rem 0.7rem;
  border-radius: 999px;
  cursor: pointer;
  transition: all 0.15s ease;
  display: inline-flex;
  align-items: center;
  gap: 4px;
}
.sm-dt-pill:hover {
  border-color: #f59e0b;
  background: #fffbeb;
  color: #b45309;
}
.sm-dt-pill.is-active {
  background: #f59e0b;
  border-color: #f59e0b;
  color: #ffffff !important;
}
</style>

<div class="sm-card">
  <div style="font-size:1.25rem; font-weight:700; margin-bottom:1.5rem; color:#111827; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
    <span>📦 Stock Inward / Outward Entry</span>
    @if(!empty($isReadOnly))
      <span style="font-size:0.78rem; font-weight:700; padding:4px 10px; border-radius:999px; background:#fef3c7; color:#92400e; border:1px solid #fde68a;">👁️ View Only</span>
    @endif
  </div>

  <form id="sm-action-form" onsubmit="submitSmAction(event)">
    <!-- 0. Entry Date * -->
    <div class="sm-datetime-box" style="margin-bottom:1.25rem; padding:14px; background:#f9fafb; border-radius:10px; border:1px solid #e5e7eb;">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <span style="font-size:0.86rem; font-weight:700; color:#374151; text-transform:uppercase;">📅 ENTRY DATE *</span>
          <span id="sm-datetime-mode-badge" style="display:inline-flex; align-items:center; gap:5px; font-size:0.74rem; font-weight:700; padding:2px 9px; border-radius:999px; background:#dcfce7; color:#15803d;">
            ● Live (Today)
          </span>
        </div>
        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
          <button type="button" id="sm-btn-live-now" class="sm-dt-pill is-active" onclick="setSmEntryLiveNow()">
            ⚡ Live (Now)
          </button>
          <button type="button" id="sm-btn-yesterday" class="sm-dt-pill" onclick="setSmEntryYesterday()">
            ⏪ Yesterday
          </button>
        </div>
      </div>

      <div>
        <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.25rem; color:#6b7280; display:block;">ENTRY DATE *</label>
        <input type="date" id="sm-entry-date" name="entry_date" value="{{ $todayDateIst }}" max="{{ $todayDateIst }}" required onchange="onSmDateTimeManualChange()" style="padding:0.62rem 0.75rem; width:100%; font-size:0.95rem; font-weight:700; cursor:pointer; border-radius:8px; border:1px solid #d1d5db; background:#ffffff; box-sizing:border-box;">
      </div>

      <div id="sm-backdate-banner" style="display:none; margin-top:10px; padding:8px 12px; border-radius:8px; background:#fffbeb; border:1px solid #fcd34d; color:#92400e; font-size:0.82rem; font-weight:600; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
        <span id="sm-backdate-banner-text">⚠️ Custom Date Entry</span>
        <button type="button" onclick="setSmEntryLiveNow()" style="background:none; border:none; color:#b45309; font-weight:700; font-size:0.78rem; text-decoration:underline; cursor:pointer; padding:0;">
          Reset to Today
        </button>
      </div>
    </div>

    <!-- 1. Stage * -->
    <div class="form-group" style="margin-bottom:1.2rem;">
      <label>Stage *</label>
      <select id="sm-stage" onchange="onStageChange(this.value)" style="padding:0.75rem; width:100%; font-size:1rem; font-weight:600; cursor:pointer;">
        <option value="ALL" selected>ALL (RAW, SEMI, FG, PACKAGING)</option>
        <option value="RAW">RAW</option>
        <option value="SEMI">SEMI</option>
        <option value="FINISHED">FG</option>
        <option value="PACKAGING">PACKAGING</option>
      </select>
    </div>

    <!-- 2. Product Dropdown with Smart Search -->
    <div class="form-group sm-prod-select2-wrap" style="margin-bottom:1.2rem;">
      <label style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
        <span>Product <span style="color:#ef4444;">*</span></span>
        <span style="font-size:0.74rem; color:#6b7280; font-weight:600;">🔍 Smart Search</span>
      </label>
      <select id="sm-prod-id" name="product_id" required style="padding:0.75rem; width:100%; font-size:0.95rem; font-weight:600; cursor:pointer;">
        <option value="" selected>-- Search &amp; Select Product --</option>
        @foreach($pageData['products'] as $p)
          @php
            $cleanType = strtoupper(trim((string)$p->type));
            $dispType = in_array($cleanType, ['FINISHED', 'FG']) ? 'FG' : (in_array($cleanType, ['PACKAGING', 'PKG', 'PM']) ? 'PM' : $cleanType);
            $prodAvail = round((float) ($liveStockByProd[$p->id] ?? 0), 3);
            $prodGrades = $p->grades
                ->filter(fn($g) => $g->is_active ?? true)
                ->pluck('name')
                ->reject($isDefaultGrade)
                ->unique(fn($g) => strtoupper(trim((string) $g)))
                ->implode(', ');
          @endphp
          <option value="{{ $p->id }}" data-name="{{ $p->name }}" data-type="{{ $p->type }}" data-stage="{{ $dispType }}" data-unit="{{ $p->unit ?? 'kg' }}" data-avail="{{ $prodAvail }}" data-grades="{{ $prodGrades }}">{{ $p->name }} ({{ $dispType }})</option>
        @endforeach
      </select>
    </div>

    <!-- 3. Grade -->
    <div class="form-group" style="margin-bottom:1.2rem;">
      <label>Grade *</label>
      <select id="sm-grade" name="grade" onchange="onGradeChange(this.value)" style="padding:0.75rem; width:100%; font-weight:600; cursor:pointer;">
        <option value="NONE">N/A</option>
      </select>
    </div>

    <!-- 4. Action Type * (Stock Inward / Stock Outward) -->
    <div class="form-group" style="margin-bottom:1.2rem;">
      <label>Action Type *</label>
      <select id="sm-action-type" name="action_type" onchange="onActionTypeChange(this.value)" style="padding:0.75rem; width:100%; font-size:1rem; font-weight:700; cursor:pointer;">
        <option value="INWARD" selected>📥 Stock Inward</option>
        <option value="OUTWARD">📤 Stock Outward</option>
      </select>
    </div>

    <!-- 5. Select Locations & Quantities -->
    <div class="bs-location-row" style="margin-bottom:1.2rem; padding:14px; background:#f9fafb; border-radius:10px; border:1px solid #e5e7eb;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; flex-wrap:wrap; gap:6px;">
        <label style="font-size:0.85rem; font-weight:700; color:#374151; text-transform:uppercase; margin:0;">
          SELECT LOCATIONS & QUANTITIES: <span id="sm-action-total-qty" style="color:#d97706; font-size:0.95rem; font-weight:800; margin-left:6px;">(TOTAL AVAIL: 0.00 KG)</span>
        </label>
      </div>

      <div style="display:flex; gap:0.5rem; align-items:flex-start; width:100%;">
        <div style="flex:2.2; min-width:140px;">
          <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.2rem; color:#6b7280; display:block;">STORAGE LOCATION *</label>
          <div class="custom-location-dropdown" id="sm-custom-location-dropdown">
            <button type="button" onclick="toggleLocationDropdownMenu(this)">
              <span class="loc-dropdown-text">Select Storage Location</span>
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <ul class="dropdown-menu shadow">
              <!-- Dynamically populated via JS -->
            </ul>
          </div>
        </div>

        <div style="flex:1; min-width:90px;">
          <label style="font-size:0.75rem; font-weight:600; margin-bottom:0.2rem; color:#6b7280; display:block;">QTY *</label>
          <input type="number" min="0" step="0.001" class="sm-loc-qty no-spinners" id="sm-total-qty-input" placeholder="0" value="" oninput="onDirectTotalQtyInput(this)" style="height:2.5rem; padding:0.4rem 0.6rem; font-size:0.9rem; font-weight:700; text-align:center; width:100%;">
        </div>
      </div>
    </div>

    <!-- 6. Notes * -->
    <div class="form-group" style="margin-bottom:1.5rem;">
      <label>Notes <span style="color:#ef4444;">*</span></label>
      <textarea id="sm-notes" name="notes" required placeholder="Enter notes (required)..." style="padding:0.7rem; width:100%; height:70px; resize:vertical;"></textarea>
    </div>

    <!-- 7. Submit Button -->
    @if(empty($isReadOnly))
      <button type="submit" class="btn" id="sm-submit-btn" style="width:100%; padding:0.8rem; font-size:1rem; font-weight:700; background:#f59e0b; color:#ffffff !important; border:none; border-radius:8px; cursor:pointer;">
        SUBMIT INWARD
      </button>
    @endif
  </form>
</div>

<script>
if (typeof window.escapeHtml !== 'function') {
  window.escapeHtml = function(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[char]));
  };
}
const allMasterProducts = {!! json_encode($productsJson) !!};
const masterLocations = {!! json_encode($pageData['locations'] ?? []) !!};
window.currentLocBreakdown = [];
window.selectedLocation = ''; // Currently selected single location
window.locationManuallySelected = false;

function toggleLocationDropdownMenu(btn) {
  const menu = btn.nextElementSibling;
  menu.style.display = menu.style.display === 'block' ? 'none' : 'block';
}

document.addEventListener('click', function(e) {
  if (!e.target.closest('.custom-location-dropdown')) {
    document.querySelectorAll('.custom-location-dropdown .dropdown-menu').forEach(menu => {
      menu.style.display = 'none';
    });
  }
});

function formatNum(n) {
  const num = parseFloat(n) || 0;
  return num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function matchesStageFilter(prodType, filterStage) {
  const cleanType = String(prodType || '').trim().toUpperCase();
  const cleanStage = String(filterStage || '').trim().toUpperCase();
  if (!cleanStage || cleanStage === 'ALL') return true;
  if (cleanStage === 'FINISHED' || cleanStage === 'FG') {
    return cleanType === 'FINISHED' || cleanType === 'FG';
  }
  if (cleanStage === 'PACKAGING' || cleanStage === 'PKG' || cleanStage === 'PM') {
    return cleanType === 'PACKAGING' || cleanType === 'PKG' || cleanType === 'PM';
  }
  return cleanType === cleanStage;
}

function getShortStageLabel(prodType) {
  const t = String(prodType || '').trim().toUpperCase();
  if (t === 'FINISHED' || t === 'FG') return 'FG';
  if (t === 'PACKAGING' || t === 'PKG' || t === 'PM') return 'PM';
  return t || 'RAW';
}

function isDefaultGradeName(g) {
  return ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'].includes(String(g ?? '').trim().toUpperCase());
}

function populateSmGradeSelect(grades) {
  const gradeSelect = document.getElementById('sm-grade');
  if (!gradeSelect) return;

  const seen = new Set();
  const options = [];
  (Array.isArray(grades) ? grades : []).forEach(rawG => {
    const g = String(rawG ?? '').trim();
    if (!g) return;
    const isDef = isDefaultGradeName(g);
    const val = isDef ? 'NONE' : g;
    const label = isDef ? 'N/A' : g;
    const dedupKey = val.toUpperCase();
    if (seen.has(dedupKey)) return;
    seen.add(dedupKey);
    options.push({ val, label });
  });

  if (options.length > 0) {
    gradeSelect.innerHTML = options.map(opt => `<option value="${escapeHtml(opt.val)}">${escapeHtml(opt.label)}</option>`).join('');
  } else {
    gradeSelect.innerHTML = '<option value="NONE">N/A</option>';
  }
}

function onStageChange(stage) {
  const prodSelect = document.getElementById('sm-prod-id');
  const currentVal = prodSelect.value;

  if (window.jQuery && $.fn.select2 && $(prodSelect).hasClass('select2-hidden-accessible')) {
    try { $(prodSelect).select2('destroy'); } catch (e) {}
  }

  let html = '<option value="">-- Search &amp; Select Product --</option>';
  allMasterProducts.forEach(p => {
    if (matchesStageFilter(p.type, stage)) {
      const dispType = getShortStageLabel(p.type);
      const nonDefGrades = (p.grades || []).filter(g => !isDefaultGradeName(g));
      const avail = parseFloat(p.avail || 0);
      html += `<option value="${escapeHtml(p.id)}" data-name="${escapeHtml(p.name)}" data-type="${escapeHtml(p.type)}" data-stage="${escapeHtml(dispType)}" data-unit="${escapeHtml(p.unit || 'kg')}" data-avail="${avail}" data-grades="${escapeHtml(nonDefGrades.join(', '))}">${escapeHtml(p.name)} (${escapeHtml(dispType)})</option>`;
    }
  });
  prodSelect.innerHTML = html;

  const exists = allMasterProducts.some(p => String(p.id) === String(currentVal) && matchesStageFilter(p.type, stage));
  if (exists) {
    prodSelect.value = currentVal;
    const matchedProd = allMasterProducts.find(p => String(p.id) === String(currentVal));
    populateSmGradeSelect(matchedProd ? matchedProd.grades : []);
  } else {
    prodSelect.value = '';
    populateSmGradeSelect([]);
    window.selectedLocation = '';
    window.locationManuallySelected = false;
  }

  initSmProductSelect2();
  loadSmLocations(true);
}

function getSelectedOptionGrades(prodId) {
  const prodSelect = document.getElementById('sm-prod-id');
  if (!prodSelect || !prodId) return [];
  const opt = Array.from(prodSelect.options || []).find(o => String(o.value) === String(prodId));
  const raw = opt ? (opt.getAttribute('data-grades') || '') : '';
  return raw.split(',').map(s => s.trim()).filter(Boolean);
}

let lastSmProdSyncToken = '';
function onProductChange(prodId) {
  const cleanId = String(prodId ?? '').trim();
  const p = cleanId ? allMasterProducts.find(item => String(item.id) === cleanId) : null;
  const grades = (p && Array.isArray(p.grades))
    ? p.grades
    : getSelectedOptionGrades(cleanId);

  const nextToken = `${cleanId}|${grades.join(',')}`;
  if (lastSmProdSyncToken === nextToken && window._smProdSyncBurstLock) {
    return;
  }
  lastSmProdSyncToken = nextToken;
  window._smProdSyncBurstLock = true;
  setTimeout(() => { window._smProdSyncBurstLock = false; }, 0);

  populateSmGradeSelect(grades);
  loadSmLocations(true);
}

function onGradeChange(grade) {
  loadSmLocations(false);
}

function loadSmLocations(resetInputs = false) {
  const prodId = document.getElementById('sm-prod-id').value;
  const stageSelect = document.getElementById('sm-stage').value;
  const stage = stageSelect || 'ALL';
  const grade = document.getElementById('sm-grade') ? document.getElementById('sm-grade').value : 'NONE';

  if (!prodId) {
    window.currentLocBreakdown = [];
    renderLocationDropdownMenu(resetInputs);
    return;
  }

  const query = `product_id=${prodId}&stage=${stage}&grade=${encodeURIComponent(grade)}`;
  const userSlug = window.userSlug || 'stock_manager';
  const baseUrl = window.baseUrl || '';

  // Direct fetch to API with fallback
  const fetchStock = fetch(`${baseUrl}/${userSlug}/api/stock/locations?${query}`)
    .then(r => r.ok ? r.json() : fetch(`${baseUrl}/api/stock/locations?${query}`).then(r2 => r2.json()))
    .catch(() => fetch(`${baseUrl}/api/stock/locations?${query}`).then(r2 => r2.json()).catch(() => ({ success: false })));

  const fetchLocs = fetch(`${baseUrl}/${userSlug}/api/locations`)
    .then(r => r.ok ? r.json() : fetch(`${baseUrl}/api/locations`).then(r2 => r2.json()))
    .catch(() => fetch(`${baseUrl}/api/locations`).then(r2 => r2.json()).catch(() => ({ success: false })));

  Promise.all([fetchStock, fetchLocs])
  .then(([stockData, locData]) => {
    if (stockData && stockData.success && stockData.breakdown) {
      window.currentLocBreakdown = stockData.breakdown;
    } else {
      window.currentLocBreakdown = [];
    }

    if (locData && locData.success && locData.locations && locData.locations.length > 0) {
      window.liveMasterLocations = locData.locations.map(l => l.name);
    }
    renderLocationDropdownMenu(resetInputs);
  })
  .catch(() => {
    window.currentLocBreakdown = [];
    renderLocationDropdownMenu(resetInputs);
  });
}

function renderLocationDropdownMenu(resetInputs = false) {
  const dropdownMenu = document.querySelector('#sm-custom-location-dropdown .dropdown-menu');
  if (!dropdownMenu) return;

  const existingValues = {};
  if (!resetInputs) {
    document.querySelectorAll('#sm-custom-location-dropdown .inner-qty-input').forEach(inp => {
      const loc = inp.getAttribute('data-loc');
      if (loc && inp.value !== '') {
        existingValues[loc.trim().toLowerCase()] = inp.value;
      }
    });
  } else {
    const mainQtyInp = document.getElementById('sm-total-qty-input');
    if (mainQtyInp) mainQtyInp.value = '';
    window.selectedLocation = '';
    window.locationManuallySelected = false;
  }

  const locMap = {};
  const locEntriesByKey = {};
  (window.currentLocBreakdown || []).forEach(l => {
    const cleanName = String(l?.name || '').trim();
    if (!cleanName) return;
    const key = cleanName.toLowerCase();
    const qty = parseFloat(l.quantity) || 0;
    locMap[key] = qty;
    if (!locEntriesByKey[key]) {
      locEntriesByKey[key] = { key, name: cleanName, avail: qty };
    } else {
      locEntriesByKey[key].avail = qty;
    }
  });

  const defaultLocs = ['Main Warehouse', 'Warehouse A', 'Warehouse B', 'Rack 1', 'Cold Room'];
  const baseLocs = (window.liveMasterLocations && window.liveMasterLocations.length)
    ? window.liveMasterLocations
    : (masterLocations.length ? masterLocations : defaultLocs);

  baseLocs.forEach(rawName => {
    const cleanName = String(rawName || '').trim();
    if (!cleanName) return;
    const key = cleanName.toLowerCase();
    if (!locEntriesByKey[key]) {
      locEntriesByKey[key] = {
        key,
        name: cleanName,
        avail: locMap[key] !== undefined ? (parseFloat(locMap[key]) || 0) : 0
      };
    }
  });

  // Sort locations by available quantity descending (highest quantity on top), then A-Z
  const sortedLocations = Object.values(locEntriesByKey).sort((a, b) => {
    const diff = (parseFloat(b.avail) || 0) - (parseFloat(a.avail) || 0);
    if (Math.abs(diff) > 0.000001) return diff;
    return a.name.localeCompare(b.name, undefined, { sensitivity: 'base' });
  });

  // Pick highest-quantity location by default unless the user manually chose one
  const selectedKey = (window.selectedLocation || '').trim().toLowerCase();
  const selectedExists = selectedKey && sortedLocations.some(loc => loc.key === selectedKey);
  if (sortedLocations.length > 0 && (!selectedExists || !window.locationManuallySelected)) {
    window.selectedLocation = sortedLocations[0].name;
  }

  let html = '';
  sortedLocations.forEach(({ key, name: locName, avail }) => {
    const formattedAvail = formatNum(avail);
    const preservedVal = existingValues[key] !== undefined ? existingValues[key] : '';
    const isSelected = (window.selectedLocation && window.selectedLocation.trim().toLowerCase() === key);

    html += `
      <li class="loc-item-row ${isSelected ? 'is-selected' : ''}" onclick="onSelectLocationRow(this.getAttribute('data-loc'), event)" data-loc="${escapeHtml(locName)}" style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
        <div style="display:flex; align-items:center; gap:6px; flex:1;">
          <span style="font-weight:700; color:#1f2937; font-size:0.85rem;">📍 ${escapeHtml(locName.toUpperCase())}</span>
          <small style="color:${avail > 0 ? '#16a34a' : '#9ca3af'}; font-weight:800; font-size:0.75rem;">(AVAIL: ${formattedAvail} KG)</small>
        </div>
        <div style="display:flex; align-items:center;" onclick="event.stopPropagation();">
          <input type="number" min="0" step="0.001" class="form-control form-control-sm inner-qty-input no-spinners" data-loc="${escapeHtml(locName)}" data-avail="${avail}" oninput="onInnerQtyChange(this)" style="width:75px; text-align:center; padding:0.25rem; height:1.8rem; font-size:0.82rem; border:1px solid #d1d5db; border-radius:4px; font-weight:700;" value="${escapeHtml(preservedVal)}" placeholder="0">
        </div>
      </li>
    `;
  });

  dropdownMenu.innerHTML = html;
  recalcDropdownTotals();
}

function onSelectLocationRow(locName, e) {
  if (e) e.stopPropagation();
  const cleanLoc = String(locName || '').trim();
  const cleanKey = cleanLoc.toLowerCase();
  window.selectedLocation = cleanLoc;
  window.locationManuallySelected = true;

  // Mark selected in dropdown
  document.querySelectorAll('#sm-custom-location-dropdown .loc-item-row').forEach(row => {
    if ((row.getAttribute('data-loc') || '').trim().toLowerCase() === cleanKey) {
      row.classList.add('is-selected');
    } else {
      row.classList.remove('is-selected');
    }
  });

  // Close dropdown
  const dropdownMenu = document.querySelector('#sm-custom-location-dropdown .dropdown-menu');
  if (dropdownMenu) dropdownMenu.style.display = 'none';

  // If user had typed in main QTY, sync to this location
  const mainQtyInput = document.getElementById('sm-total-qty-input');
  const mainVal = parseFloat(mainQtyInput?.value) || 0;
  if (mainVal > 0) {
    document.querySelectorAll('#sm-custom-location-dropdown .inner-qty-input').forEach(inp => {
      if ((inp.getAttribute('data-loc') || '').trim().toLowerCase() === cleanKey) {
        inp.value = mainVal;
      } else {
        inp.value = '';
      }
    });
  }

  // Focus QTY input for user convenience
  if (mainQtyInput && !mainQtyInput.value) {
    mainQtyInput.focus();
  }

  recalcDropdownTotals();
}

function onInnerQtyChange(innerInp) {
  const inputs = document.querySelectorAll('#sm-custom-location-dropdown .inner-qty-input');
  let sum = 0;
  let singleLoc = '';
  let countFilled = 0;

  inputs.forEach(inp => {
    const val = parseFloat(inp.value) || 0;
    if (val > 0) {
      sum += val;
      countFilled++;
      singleLoc = inp.getAttribute('data-loc');
    }
  });

  if (countFilled === 1) {
    window.selectedLocation = singleLoc;
  }
  if (sum > 0) {
    window.locationManuallySelected = true;
  }

  const mainQtyInput = document.getElementById('sm-total-qty-input');
  if (mainQtyInput) {
    mainQtyInput.value = sum > 0 ? sum : '';
  }

  recalcDropdownTotals();
}

function onDirectTotalQtyInput(mainInput) {
  const mainVal = parseFloat(mainInput.value) || 0;

  // If a location is selected, sync the value into its inner input
  if (window.selectedLocation) {
    const selectedKey = window.selectedLocation.trim().toLowerCase();
    document.querySelectorAll('#sm-custom-location-dropdown .inner-qty-input').forEach(inp => {
      if ((inp.getAttribute('data-loc') || '').trim().toLowerCase() === selectedKey) {
        inp.value = mainVal > 0 ? mainVal : '';
      } else {
        inp.value = '';
      }
    });
  } else {
    // Default to first location (highest available qty)
    const firstInp = document.querySelector('#sm-custom-location-dropdown .inner-qty-input');
    if (firstInp) {
      window.selectedLocation = firstInp.getAttribute('data-loc');
      firstInp.value = mainVal > 0 ? mainVal : '';
    }
  }

  recalcDropdownTotals();
}

function recalcDropdownTotals() {
  const inputs = document.querySelectorAll('#sm-custom-location-dropdown .inner-qty-input');
  let sumEnteredQty = 0;
  const activeLocSummary = [];
  const actionType = document.getElementById('sm-action-type').value;

  const totalExistingAvail = (window.currentLocBreakdown || []).reduce((sum, l) => sum + (parseFloat(l.quantity) || 0), 0);

  // Check quantities
  inputs.forEach(inp => {
    const qty = parseFloat(inp.value) || 0;
    const locName = inp.getAttribute('data-loc');
    const avail = parseFloat(inp.getAttribute('data-avail') || 0);

    if (actionType === 'OUTWARD' && qty > avail) {
      inp.style.border = '2px solid #ef4444';
      inp.style.backgroundColor = '#fef2f2';
    } else {
      inp.style.border = '1px solid #d1d5db';
      inp.style.backgroundColor = '#ffffff';
    }

    if (qty > 0) {
      sumEnteredQty += qty;
      const previewQty = actionType === 'INWARD' ? (avail + qty) : Math.max(0, avail - qty);
      activeLocSummary.push(`${locName.toUpperCase()} (${previewQty.toFixed(2)} KG)`);
    }
  });

  // Update button text
  const btnText = document.querySelector('#sm-custom-location-dropdown .loc-dropdown-text');
  if (btnText) {
    if (activeLocSummary.length > 1) {
      btnText.textContent = activeLocSummary.join(', ');
    } else if (window.selectedLocation) {
      const locObj = (window.currentLocBreakdown || []).find(l => (l.name || '').trim().toLowerCase() === window.selectedLocation.trim().toLowerCase());
      const locAvail = locObj ? parseFloat(locObj.quantity) : 0;
      btnText.textContent = `📍 ${window.selectedLocation.toUpperCase()} (AVAIL: ${formatNum(locAvail)} KG)`;
    } else {
      btnText.textContent = 'Select Storage Location';
    }
  }

  // Update calculation badge
  const badge = document.getElementById('sm-action-total-qty');
  if (badge) {
    let specificLocAvail = null;
    if (window.selectedLocation && activeLocSummary.length <= 1) {
      const locObj = (window.currentLocBreakdown || []).find(l => (l.name || '').trim().toLowerCase() === window.selectedLocation.trim().toLowerCase());
      if (locObj) specificLocAvail = parseFloat(locObj.quantity) || 0;
    }

    const availBase = (specificLocAvail !== null && activeLocSummary.length <= 1) ? specificLocAvail : totalExistingAvail;

    if (sumEnteredQty > 0) {
      if (actionType === 'INWARD') {
        const grandTotal = totalExistingAvail + sumEnteredQty;
        badge.innerHTML = `(TOTAL AVAIL: ${formatNum(totalExistingAvail)} KG <span style="color:#16a34a; font-weight:800;">→ NEW TOTAL: ${formatNum(grandTotal)} KG</span>)`;
      } else {
        // Outward
        const grandTotal = Math.max(0, totalExistingAvail - sumEnteredQty);
        if (sumEnteredQty > availBase) {
          badge.innerHTML = `(TOTAL AVAIL: ${formatNum(totalExistingAvail)} KG <span style="color:#dc2626; font-weight:800;">→ EXCEEDS AVAIL! SHORT BY ${formatNum(sumEnteredQty - availBase)} KG</span>)`;
        } else {
          badge.innerHTML = `(TOTAL AVAIL: ${formatNum(totalExistingAvail)} KG <span style="color:#2563eb; font-weight:800;">→ NEW TOTAL: ${formatNum(grandTotal)} KG</span>)`;
        }
      }
    } else {
      badge.innerHTML = `(TOTAL AVAIL: ${formatNum(totalExistingAvail)} KG)`;
    }
  }
}

function onActionTypeChange(type) {
  const submitBtn = document.getElementById('sm-submit-btn');
  if (submitBtn) {
    if (type === 'INWARD') {
      submitBtn.innerText = 'SUBMIT INWARD';
      submitBtn.style.background = '#f59e0b';
    } else {
      submitBtn.innerText = 'SUBMIT OUTWARD';
      submitBtn.style.background = '#dc2626';
    }
  }
  recalcDropdownTotals();
}

window.smIsLiveTime = true;

function getIstNowParts(offsetDays = 0) {
  const targetMs = Date.now() + (offsetDays * 86400000);
  const parts = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false
  }).formatToParts(new Date(targetMs));

  const map = {};
  parts.forEach(p => { map[p.type] = p.value; });
  const hh = map.hour === '24' ? '00' : map.hour;
  return {
    date: `${map.year}-${map.month}-${map.day}`,
    time: `${hh}:${map.minute}`
  };
}

function formatSmHumanDate(dateStr) {
  if (!dateStr) return '';
  const [y, m, d] = dateStr.split('-');
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const monthIdx = parseInt(m, 10) - 1;
  return `${d} ${months[monthIdx] || m} ${y}`;
}

function updateSmDateTimeUi() {
  const dateInp = document.getElementById('sm-entry-date');
  const badge = document.getElementById('sm-datetime-mode-badge');
  const banner = document.getElementById('sm-backdate-banner');
  const bannerText = document.getElementById('sm-backdate-banner-text');
  const btnLive = document.getElementById('sm-btn-live-now');
  const btnYesterday = document.getElementById('sm-btn-yesterday');
  if (!dateInp) return;

  const todayIst = getIstNowParts(0).date;
  const yesterdayIst = getIstNowParts(-1).date;
  dateInp.max = todayIst;

  if (window.smIsLiveTime || dateInp.value === todayIst) {
    window.smIsLiveTime = (dateInp.value === todayIst);
    if (btnLive) btnLive.classList.toggle('is-active', dateInp.value === todayIst);
    if (btnYesterday) btnYesterday.classList.remove('is-active');
    if (badge) {
      badge.style.background = '#dcfce7';
      badge.style.color = '#15803d';
      badge.textContent = '● Live (Today)';
    }
    if (banner) banner.style.display = 'none';
  } else {
    if (btnLive) btnLive.classList.remove('is-active');
    if (btnYesterday) {
      if (dateInp.value === yesterdayIst) btnYesterday.classList.add('is-active');
      else btnYesterday.classList.remove('is-active');
    }
    const isPastDay = dateInp.value && dateInp.value < todayIst;
    const humanStr = formatSmHumanDate(dateInp.value);
    if (badge) {
      badge.style.background = '#fef3c7';
      badge.style.color = '#b45309';
      badge.textContent = isPastDay ? '🕒 Backdated Entry' : '📅 Selected Date';
    }
    if (banner && bannerText) {
      banner.style.display = 'flex';
      bannerText.textContent = isPastDay
        ? `⚠️ Backdated Entry: Stock will be recorded for ${humanStr}`
        : `📅 Stock will be recorded for ${humanStr}`;
    }
  }
}

function syncSmLiveClock() {
  if (!window.smIsLiveTime) return;
  const dateInp = document.getElementById('sm-entry-date');
  const nowIst = getIstNowParts(0);
  if (dateInp && !dateInp.value) {
    dateInp.max = nowIst.date;
    dateInp.value = nowIst.date;
  }
  updateSmDateTimeUi();
}

function setSmEntryLiveNow() {
  window.smIsLiveTime = true;
  const dateInp = document.getElementById('sm-entry-date');
  const nowIst = getIstNowParts(0);
  if (dateInp) {
    dateInp.max = nowIst.date;
    dateInp.value = nowIst.date;
  }
  updateSmDateTimeUi();
}

function setSmEntryYesterday() {
  window.smIsLiveTime = false;
  const dateInp = document.getElementById('sm-entry-date');
  const yesterdayIst = getIstNowParts(-1);
  if (dateInp) dateInp.value = yesterdayIst.date;
  updateSmDateTimeUi();
}

function onSmDateTimeManualChange() {
  const dateInp = document.getElementById('sm-entry-date');
  const todayIst = getIstNowParts(0).date;
  window.smIsLiveTime = (dateInp && dateInp.value === todayIst);
  updateSmDateTimeUi();
}

function submitSmAction(e) {
  e.preventDefault();
  const prodId = document.getElementById('sm-prod-id').value;
  const stageSelect = document.getElementById('sm-stage').value;
  const p = allMasterProducts.find(item => item.id == prodId);
  const stage = stageSelect !== 'ALL' ? stageSelect : (p ? p.type : 'RAW');
  const grade = document.getElementById('sm-grade').value;
  const actionType = document.getElementById('sm-action-type').value;
  const notes = (document.getElementById('sm-notes')?.value || '').trim();
  const entryDate = document.getElementById('sm-entry-date')?.value || '';
  const btn = document.getElementById('sm-submit-btn');

  if (!window.smIsLiveTime) {
    if (!entryDate) {
      if (typeof Swal !== 'undefined') Swal.fire('Missing Date', 'Please select Entry Date.', 'warning');
      else alert('Please select Entry Date.');
      return;
    }
    const nowIst = getIstNowParts(0);
    if (entryDate > nowIst.date) {
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          icon: 'warning',
          title: 'Future Date Not Allowed',
          text: 'Entry Date cannot be in the future. Please pick a valid past or today\'s date, or click "Live (Now)".',
          confirmButtonColor: '#f59e0b'
        });
      } else {
        alert('Entry Date cannot be in the future.');
      }
      return;
    }
  }

  if (!prodId) {
    if (typeof app !== 'undefined' && app.toast) app.toast('Please select a product', 'error');
    else alert('Please select a product');
    return;
  }

  const inputs = document.querySelectorAll('#sm-custom-location-dropdown .inner-qty-input');
  const locationSplits = [];
  inputs.forEach(inp => {
    const loc = inp.getAttribute('data-loc');
    const qty = parseFloat(inp.value) || 0;
    const avail = parseFloat(inp.getAttribute('data-avail') || 0);

    if (qty > 0) {
      if (actionType === 'OUTWARD' && qty > avail) {
        if (typeof Swal !== 'undefined') {
          Swal.fire({
            icon: 'warning',
            title: 'Not Enough Quantity!',
            text: `Not enough quantity to do stock outward in ${loc.toUpperCase()}. Available: ${avail} kg, Requested: ${qty} kg`,
            confirmButtonColor: '#f59e0b',
            background: '#ffffff',
            color: '#333333'
          });
        } else if (typeof app !== 'undefined' && app.toast) {
          app.toast(`Not enough quantity to do stock outward in ${loc}. Available: ${avail} kg, Requested: ${qty} kg`, 'error');
        } else {
          alert(`Not enough quantity to do stock outward in ${loc}. Available: ${avail} kg, Requested: ${qty} kg`);
        }
        throw new Error('Outward limit exceeded');
      }
      locationSplits.push({ location: loc, quantity: qty });
    }
  });

  // Fallback: if user typed directly into main QTY field
  if (locationSplits.length === 0) {
    const mainQty = parseFloat(document.getElementById('sm-total-qty-input')?.value) || 0;
    if (mainQty > 0) {
      const targetLoc = window.selectedLocation || (inputs[0] ? inputs[0].getAttribute('data-loc') : 'Main Warehouse');
      
      // If outward, check avail for this targetLoc
      if (actionType === 'OUTWARD') {
        const locObj = (window.currentLocBreakdown || []).find(l => (l.name || '').trim().toLowerCase() === targetLoc.trim().toLowerCase());
        const avail = locObj ? parseFloat(locObj.quantity) : 0;
        if (mainQty > avail) {
          if (typeof Swal !== 'undefined') {
            Swal.fire({
              icon: 'warning',
              title: 'Not Enough Quantity!',
              text: `Not enough quantity to do stock outward in ${targetLoc.toUpperCase()}. Available: ${avail} kg, Requested: ${mainQty} kg`,
              confirmButtonColor: '#f59e0b',
            });
          } else {
            alert(`Not enough quantity to do stock outward in ${targetLoc}. Available: ${avail} kg, Requested: ${mainQty} kg`);
          }
          return;
        }
      }
      locationSplits.push({ location: targetLoc, quantity: mainQty });
    }
  }

  if (locationSplits.length === 0) {
    if (typeof app !== 'undefined' && app.toast) app.toast('Please select a storage location and enter a quantity', 'error');
    else alert('Please select a storage location and enter a quantity');
    return;
  }

  if (!notes) {
    const notesEl = document.getElementById('sm-notes');
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        icon: 'warning',
        title: 'Notes Required',
        text: 'Please enter notes before submitting stock entry.',
        confirmButtonColor: '#f59e0b'
      });
    } else if (typeof app !== 'undefined' && app.toast) {
      app.toast('Please enter notes before submitting.', 'error');
    } else {
      alert('Please enter notes before submitting.');
    }
    if (notesEl) notesEl.focus();
    return;
  }

  if (window.isReadOnly) {
    if (typeof Swal !== 'undefined') Swal.fire('View-Only Mode', 'Action disabled in View-Only mode.', 'warning');
    else alert('Action disabled in View-Only mode.');
    return;
  }

  btn.disabled = true;
  btn.innerText = 'Processing...';

  const userSlug = window.userSlug || 'stock_manager';
  const baseUrl = (window.baseUrl || '').replace(/\/+$/, '');
  const pathname = window.location.pathname;

  // Sub-panel prefix is only applicable when visiting under another role (e.g. /sub_admin/stock-manager/action)
  const isSubPanel = (userSlug !== 'stock_manager' && userSlug !== 'stockmanager') && 
                     (pathname.includes('/stock-manager') || pathname.includes('/stock_manager'));
  const smSub = pathname.includes('/stock-manager') ? 'stock-manager' : 'stock_manager';

  const defaultInward = isSubPanel 
    ? (baseUrl ? `${baseUrl}/${userSlug}/${smSub}/action` : `/${userSlug}/${smSub}/action`)
    : (baseUrl ? `${baseUrl}/${userSlug}/action` : `/${userSlug}/action`);

  const defaultOutward = isSubPanel 
    ? (baseUrl ? `${baseUrl}/${userSlug}/${smSub}/outward` : `/${userSlug}/${smSub}/outward`)
    : (baseUrl ? `${baseUrl}/${userSlug}/outward` : `/${userSlug}/outward`);

  const targetUrl = actionType === 'INWARD'
    ? (window.smInwardUrl || defaultInward)
    : (window.smOutwardUrl || defaultOutward);

  fetch(targetUrl, {
    method: 'POST',
    headers: { 
      'Content-Type': 'application/json', 
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || ''
    },
    body: JSON.stringify({ 
      product_id: prodId, 
      stage: stage,
      grade: grade, 
      location_splits: locationSplits, 
      notes: notes,
      entry_date: entryDate,
      is_live_time: Boolean(window.smIsLiveTime)
    })
  })
  .then(async r => {
    const data = await r.json().catch(() => null);
    if (r.status === 419) throw new Error('Session expired. Please refresh the page.');
    if (!r.ok && (!data || data.success === undefined)) {
      throw new Error(data?.message || ('Server error (' + r.status + ')'));
    }
    return { ok: r.ok, data: data || {} };
  })
  .then(({ ok, data }) => {
    if (ok && data.success) {
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          icon: 'success',
          title: 'Success!',
          text: data.message || 'Transaction recorded successfully!',
          timer: 1500,
          showConfirmButton: false
        });
      } else if (typeof app !== 'undefined' && app.toast) {
        app.toast(data.message || 'Transaction recorded!');
      } else {
        alert(data.message || 'Transaction recorded!');
      }
      setTimeout(() => location.reload(), 1200);
    } else {
      const msg = data.message || (data.errors ? Object.values(data.errors).flat().join(', ') : 'Error processing request');
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          icon: 'error',
          title: 'Error',
          text: msg
        });
      } else if (typeof app !== 'undefined' && app.toast) {
        app.toast(msg, 'error');
      } else {
        alert(msg);
      }
      if (btn) {
        btn.disabled = false;
        onActionTypeChange(actionType);
      }
    }
  })
  .catch(err => {
    if (err.message !== 'Outward limit exceeded') {
      if (typeof Swal !== 'undefined') Swal.fire('Error', err.message, 'error');
      else if (typeof app !== 'undefined' && app.toast) app.toast('Error: ' + err.message, 'error');
      else alert('Error: ' + err.message);
    }
    if (btn) {
      btn.disabled = false;
      onActionTypeChange(actionType);
    }
  });
}

function buildSmProductSearchBlob(optionEl, fallbackText) {
  const name = optionEl ? (optionEl.getAttribute('data-name') || '') : '';
  const rawType = optionEl ? (optionEl.getAttribute('data-type') || '') : '';
  const stage = optionEl ? (optionEl.getAttribute('data-stage') || '') : '';
  const grades = optionEl ? (optionEl.getAttribute('data-grades') || '') : '';
  const unit = optionEl ? (optionEl.getAttribute('data-unit') || '') : '';
  const stageAliases = (stage === 'FG' || rawType.toUpperCase() === 'FINISHED')
    ? 'fg finished'
    : ((stage === 'PM' || rawType.toUpperCase() === 'PACKAGING' || rawType.toUpperCase() === 'PKG')
        ? 'pm pkg packaging'
        : `${stage} ${rawType}`);
  return `${name} ${fallbackText || ''} ${stageAliases} ${grades} ${unit}`.toLowerCase();
}

function initSmProductSelect2() {
  const prodSelect = document.getElementById('sm-prod-id');
  if (!prodSelect) return;

  if (!prodSelect.dataset.smVanillaBound) {
    prodSelect.dataset.smVanillaBound = '1';
    prodSelect.addEventListener('change', function() {
      onProductChange(this.value);
    });
  }

  if (typeof window.jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') {
    setTimeout(initSmProductSelect2, 50);
    return;
  }

  const $select = $(prodSelect);
  if ($select.hasClass('select2-hidden-accessible')) {
    try { $select.select2('destroy'); } catch (e) {}
  }

  function matchCustom(params, data) {
    if ($.trim(params.term) === '') return data;
    if (!data.id || typeof data.text === 'undefined') return null;

    const searchBlob = buildSmProductSearchBlob(data.element, data.text);
    const tokens = params.term.toLowerCase().trim().split(/\s+/).filter(Boolean);
    for (let i = 0; i < tokens.length; i++) {
      if (searchBlob.indexOf(tokens[i]) === -1) return null;
    }
    return data;
  }

  function sortSmartResults(results) {
    const searchField = document.querySelector('.sm-product-select2-dropdown .select2-search__field, .select2-container--open .select2-search__field');
    const query = (searchField ? searchField.value : '').toLowerCase().trim();
    if (!query) return results;

    const firstToken = query.split(/\s+/)[0] || query;
    const rankItem = (item) => {
      if (!item || !item.id) return -1;
      const el = item.element;
      const name = String(el ? (el.getAttribute('data-name') || item.text) : item.text).trim().toLowerCase();
      if (name === query) return 0;
      if (name.startsWith(query)) return 1;
      if (name.split(/\s+/).some(w => w.startsWith(firstToken))) return 2;
      if (name.indexOf(firstToken) !== -1) return 3;
      return 4;
    };

    return results.slice().sort((a, b) => {
      const rankDiff = rankItem(a) - rankItem(b);
      if (rankDiff !== 0) return rankDiff;
      const aName = String(a?.element?.getAttribute('data-name') || a?.text || '').trim();
      const bName = String(b?.element?.getAttribute('data-name') || b?.text || '').trim();
      return aName.localeCompare(bName, undefined, { sensitivity: 'base' });
    });
  }

  $select.select2({
    placeholder: '-- Search & Select Product --',
    allowClear: true,
    width: '100%',
    dropdownAutoWidth: false,
    dropdownCssClass: 'sm-product-select2-dropdown',
    matcher: matchCustom,
    sorter: sortSmartResults,
    templateResult: function(state) {
      if (!state.id) {
        return $(`<span style="color:#9ca3af; font-weight:500;">${escapeHtml(state.text)}</span>`);
      }
      const el = state.element;
      const stage = (el?.getAttribute('data-stage') || getShortStageLabel(el?.getAttribute('data-type')) || 'RAW').toUpperCase();
      const name = el?.getAttribute('data-name') || state.text;
      const unit = el?.getAttribute('data-unit') || 'kg';
      const avail = parseFloat(el?.getAttribute('data-avail') || 0);
      const gradesStr = (el?.getAttribute('data-grades') || '').trim();

      let badgeBg = '#d1fae5', badgeColor = '#065f46', badgeBorder = '#a7f3d0';
      if (stage === 'SEMI') {
        badgeBg = '#fef3c7'; badgeColor = '#92400e'; badgeBorder = '#fde68a';
      } else if (stage === 'FG' || stage === 'FINISHED') {
        badgeBg = '#dbeafe'; badgeColor = '#1e40af'; badgeBorder = '#bfdbfe';
      } else if (stage === 'PM' || stage === 'PKG' || stage === 'PACKAGING') {
        badgeBg = '#e0f2fe'; badgeColor = '#0369a1'; badgeBorder = '#bae6fd';
      }

      const availFormatted = avail.toLocaleString('en-IN', { minimumFractionDigits: 1, maximumFractionDigits: 2 });
      const availColor = avail > 0 ? '#15803d' : '#9ca3af';
      const gradesChip = gradesStr
        ? `<span style="font-size:0.7rem; color:#4f46e5; background:#eef2ff; border:1px solid #c7d2fe; padding:1px 6px; border-radius:4px; font-weight:600;">${escapeHtml(gradesStr)}</span>`
        : '';

      return $(`
        <div style="display:flex; justify-content:space-between; align-items:center; width:100%; gap:8px;">
          <div style="display:flex; align-items:center; gap:6px; overflow:hidden; min-width:0; flex:1; flex-wrap:wrap;">
            <span style="font-weight:700; color:#111827; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${escapeHtml(name)}</span>
            <span style="font-size:0.68rem; font-weight:800; padding:1px 6px; border-radius:4px; background:${badgeBg}; color:${badgeColor}; border:1px solid ${badgeBorder}; flex-shrink:0;">${escapeHtml(stage)}</span>
            ${gradesChip}
          </div>
          <span style="font-size:0.74rem; font-weight:700; color:${availColor}; white-space:nowrap; flex-shrink:0;">Avail: ${availFormatted} ${escapeHtml(unit)}</span>
        </div>
      `);
    },
    templateSelection: function(state) {
      if (!state.id) return state.text;
      const el = state.element;
      const stage = (el?.getAttribute('data-stage') || getShortStageLabel(el?.getAttribute('data-type')) || 'RAW').toUpperCase();
      const name = el?.getAttribute('data-name') || state.text;
      return `${name} (${stage})`;
    }
  });

  $select.off('change.smProd select2:select.smProd select2:clear.smProd')
    .on('change.smProd select2:select.smProd select2:clear.smProd', function() {
      onProductChange($(this).val() || '');
    });

  $select.off('select2:open.smFocus').on('select2:open.smFocus', function() {
    const focusSearch = () => {
      const searchField = document.querySelector('.sm-product-select2-dropdown .select2-search__field, .select2-container--open .select2-search__field');
      if (searchField) {
        searchField.setAttribute('placeholder', 'Type product name, stage (RAW/SEMI/FG/PM), or grade...');
        searchField.focus();
      }
    };
    focusSearch();
    setTimeout(focusSearch, 20);
  });
}

// Initialize Select2 & page components
document.addEventListener('DOMContentLoaded', function() {
  syncSmLiveClock();
  setInterval(syncSmLiveClock, 15000);
  initSmProductSelect2();

  const prodSelect = document.getElementById('sm-prod-id');
  if (prodSelect && prodSelect.value) {
    onProductChange(prodSelect.value);
  } else {
    loadSmLocations();
  }
});
</script>
@endsection
