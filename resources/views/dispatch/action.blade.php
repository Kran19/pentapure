@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')
<style>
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
    background: #ffffff !important;
    border: 1px solid #d1d5db !important;
    padding: 0.65rem 0.75rem;
    font-size: 0.88rem;
    font-weight: 600;
    color: #111827 !important;
    border-radius: 8px;
    cursor: pointer;
}
.custom-location-dropdown ul.dropdown-menu {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    z-index: 1000;
    width: 100%;
    max-height: 260px;
    overflow-y: auto;
    background: #ffffff !important;
    border: 1px solid #d1d5db !important;
    border-radius: 8px;
    list-style: none;
    margin-top: 0.25rem;
    padding: 0.5rem;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15) !important;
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

#action-order-search {
  padding-left: 2.4rem !important;
  padding-right: 2.5rem !important;
}
#action-order-search:focus {
  border-color: var(--primary, #D88A00) !important;
  box-shadow: 0 0 0 3px rgba(216, 138, 0, 0.22) !important;
}
html.dark-mode #action-order-search {
  background: rgba(255, 255, 255, 0.05) !important;
  border-color: rgba(255, 255, 255, 0.15) !important;
  color: #ffffff !important;
}
html.dark-mode #action-order-search::placeholder {
  color: #9ca3af !important;
}
.dispatch-lr-mode-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  width: 100%;
  margin-top: 8px;
}
.dispatch-lr-mode-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0.48rem 0.9rem;
  border-radius: 8px;
  border: 1.5px solid #cbd5e1;
  background: #ffffff;
  color: #1e293b;
  font-size: 0.8rem;
  font-weight: 800;
  letter-spacing: 0.3px;
  cursor: pointer;
  transition: all 0.15s ease;
}
.dispatch-lr-mode-btn:hover {
  border-color: #d97706;
  background: #fffbeb;
  color: #92400e;
}
.dispatch-lr-mode-btn.is-active {
  background: #F4B400 !important;
  border-color: #b45309 !important;
  color: #111827 !important;
  box-shadow: 0 2px 8px rgba(244, 180, 0, 0.35);
}
html.dark-mode .dispatch-lr-mode-btn {
  background: rgba(255, 255, 255, 0.06);
  border-color: rgba(255, 255, 255, 0.18);
  color: #f1f5f9;
}
html.dark-mode .dispatch-lr-mode-btn.is-active {
  background: #F4B400 !important;
  border-color: #d97706 !important;
  color: #111827 !important;
}
</style>

<div class="card" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,0.04);">
  <div class="card-title" style="color:#111827; font-weight:800;">Dispatch Customer Order</div>
  
  <!-- Order Smart Search Bar -->
  <div class="form-group" style="margin-bottom:1.1rem;" id="action-order-search-group">
    <label style="color:#374151; font-weight:700; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
      <span style="display:inline-flex; align-items:center; gap:6px;">
        <span style="color:var(--primary, #D88A00);">🔍</span>
        <span>Search &amp; Select Order</span>
      </span>
      <span style="font-size:0.75rem; color:#64748b; font-weight:500;">Type #ID, Customer, Transporter, or Items</span>
    </label>
    
    <div style="position:relative;" id="action-order-search-container">
      <div style="position:relative; display:flex; align-items:center;">
        <svg style="position:absolute; left:12px; width:18px; height:18px; color:#9ca3af; pointer-events:none;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
          <circle cx="11" cy="11" r="8"></circle>
          <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
        </svg>
        <input type="text" id="action-order-search"
               placeholder="🔍 Search by Order #ID, customer name, transporter, or items..."
               autocomplete="off"
               oninput="onActionOrderSearchInput(this.value)"
               onkeydown="onActionOrderSearchKeydown(event)"
               style="width:100%; padding:0.72rem 2.5rem 0.72rem 2.4rem; font-size:0.92rem; border-radius:8px; border:1.5px solid #d1d5db; background:#ffffff; color:#111827; outline:none; font-weight:600; box-shadow:0 1px 3px rgba(0,0,0,0.03); transition:border-color 0.15s, box-shadow 0.15s;">
        <button type="button" id="action-order-search-clear" onclick="clearActionOrderSearch()" style="display:none; position:absolute; right:10px; background:none; border:none; color:#9ca3af; font-size:1.25rem; cursor:pointer; padding:0 4px; line-height:1;" title="Clear search">
          &times;
        </button>
      </div>
    </div>
  </div>

  <div class="form-group" style="margin-bottom:1.5rem;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
      <label style="color:#64748b; font-size:0.8rem; font-weight:600; margin:0;">Or Select from Order Dropdown</label>
      <span id="action-order-count-badge" style="font-size:0.72rem; color:#64748b; font-weight:600;">
        {{ collect($pageData['pendingOrders'] ?? [])->filter(fn($o) => strtoupper(trim((string)($o['status'] ?? ''))) !== 'CANCELLED')->count() }} pending orders
      </span>
    </div>
    <select id="dispatch-order" onchange="onDispatchOrderDropdownChange(this.value)" style="background:#ffffff; border:1.5px solid #d1d5db; color:#111827; padding:0.68rem; border-radius:8px; width:100%; font-weight:600; font-size:0.9rem;">
      <option value="" disabled selected>-- Select Order --</option>
      @foreach(collect($pageData['pendingOrders'] ?? [])->filter(fn($o) => strtoupper(trim((string)($o['status'] ?? ''))) !== 'CANCELLED') as $o)
        @php
          $rTag = ($o['readiness'] ?? '') === 'READY_DISPATCH' ? ' [Ready to Dispatch]' : (($o['readiness'] ?? '') === 'READY_PARTIAL' ? ' [Partial Ready]' : ' [Not Ready]');
        @endphp
        <option value="{{ $o['id'] }}">#{{ strtoupper((string)$o['id']) }} - {{ $o['company']['name'] }}{{ $rTag }}</option>
      @endforeach
    </select>
  </div>
  
  <div id="order-preview" style="display:none; background:#ffffff; border:1px solid #e2e8f0; padding:1.2rem; border-radius:12px; margin-bottom:1.5rem; font-size:0.9rem; box-shadow:0 2px 8px rgba(0,0,0,0.03);"></div>
  
  <div id="dispatch-details" style="display:none;">
    <div class="form-group">
      <label>Override Transporter (Optional)</label>
      <select id="dispatch-transporter">
        <option value="">-- Keep Order Transporter --</option>
        @foreach(\App\Models\Transporter::all() as $t)
          <option value="{{ $t->id }}">{{ $t->name }}</option>
        @endforeach
      </select>
    </div>
    <div class="form-group">
      <label>Driver Contact / Mobile No.</label>
      <div style="display:flex; gap:8px;">
        <select id="dispatch-country-code" onchange="app.onCountryCodeChange('dispatch')" style="width:68px; padding:0.7rem 0.2rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600; flex-shrink:0; text-align:center; cursor:pointer;">
          <option value="+91" selected>+91</option>
          <option value="+1">+1</option>
          <option value="+44">+44</option>
          <option value="+971">+971</option>
          <option value="+966">+966</option>
          <option value="+61">+61</option>
          <option value="+65">+65</option>
          <option value="+49">+49</option>
          <option value="+33">+33</option>
          <option value="+86">+86</option>
          <option value="+81">+81</option>
          <option value="other">+...</option>
        </select>
        <input type="text" id="dispatch-contact" placeholder="10-digit mobile number" maxlength="10" oninput="app.handleContactInput(this, document.getElementById('dispatch-country-code'))" style="flex:1; padding:0.7rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
      </div>
    </div>
    <div class="form-group">
      <label>Vehicle Number</label>
      <input type="text" id="dispatch-vehicle-no" placeholder="e.g. GJ-01-AB-1234 (Optional)" style="padding:0.7rem; width:100%; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
    </div>

    <div class="form-group" style="margin-top:1.2rem;">
      <label>LR Copy (Optional) — Photo or PDF</label>
      <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
        <button type="button" class="btn btn-sm btn-media-camera" onclick="document.getElementById('dispatch-lr-cam').click()" title="Take LR photo with camera">
          📷 Camera
        </button>
        <button type="button" class="btn btn-sm btn-media-gallery" onclick="document.getElementById('dispatch-lr-file').click()" title="Choose photo or PDF document from device">
          📁 Choose Photo / PDF
        </button>
        <input type="file" id="dispatch-lr-cam" accept="image/*" capture="environment" style="display:none;" onchange="app.handleDispatchLRPick(event)">
        <input type="file" id="dispatch-lr-file" accept="image/jpeg,image/jpg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf" style="display:none;" onchange="app.handleDispatchLRPick(event)">
        <input type="hidden" id="dispatch-lr-type" value="">

        <div class="dispatch-lr-mode-grid" role="group" aria-label="LR Copy Transport Options">
          <button type="button" class="dispatch-lr-mode-btn" data-lr-mode="OUR_EECO" onclick="app.selectDispatchLrMode('OUR_EECO')">🚐 OUR EECO</button>
          <button type="button" class="dispatch-lr-mode-btn" data-lr-mode="OUR_BOLERO" onclick="app.selectDispatchLrMode('OUR_BOLERO')">🚙 OUR BOLERO</button>
          <button type="button" class="dispatch-lr-mode-btn" data-lr-mode="LOCAL_TRANSPORT" onclick="app.selectDispatchLrMode('LOCAL_TRANSPORT')">🚛 LOCAL TRANSPORT</button>
          <button type="button" class="dispatch-lr-mode-btn" data-lr-mode="NO_BOOKING" onclick="app.selectDispatchLrMode('NO_BOOKING')">🚫 NO BOOKING</button>
        </div>

        <div id="dispatch-lr-mode-preview" style="display:none; align-items:center; justify-content:space-between; gap:12px; margin-top:8px; width:100%; padding:10px 14px; background:#fffbeb; border-radius:10px; border:1.5px solid #f59e0b; flex-wrap:wrap;">
          <div style="display:flex; align-items:center; gap:8px;">
            <span style="background:#F4B400; color:#111827; font-weight:800; font-size:0.75rem; padding:4px 10px; border-radius:6px;">LR OPTION</span>
            <span id="dispatch-lr-mode-label" style="font-size:0.9rem; font-weight:800; color:#111827;"></span>
          </div>
          <button type="button" class="btn btn-sm btn-danger" onclick="app.removeDispatchLR()" style="width:auto; padding:5px 10px; font-size:0.78rem; background:#dc2626; color:#fff !important; border:none; border-radius:6px;">🗑️ Remove</button>
        </div>

        <div id="dispatch-lr-preview-container" style="display:none; align-items:center; gap:12px; margin-top:8px; width:100%; padding:10px 14px; background:#fffbeb; border-radius:10px; border:1.5px solid #fde68a;">
          <img id="lr-preview" src="" style="width:65px; height:65px; object-fit:cover; border-radius:8px; border:2px solid #f59e0b; cursor:pointer;" onclick="app.previewSelectedDispatchLR()" title="View Attached LR Copy">
          <div id="lr-pdf-badge" onclick="app.previewSelectedDispatchLR()" title="Preview Attached PDF" style="display:none; width:65px; height:65px; border-radius:8px; border:2px solid #dc2626; background:#fee2e2; color:#b91c1c; flex-direction:column; align-items:center; justify-content:center; cursor:pointer; flex-shrink:0; font-weight:800;">
            <span style="font-size:1.35rem; line-height:1;">📄</span>
            <span style="font-size:0.68rem; margin-top:2px; letter-spacing:0.4px;">PDF</span>
          </div>
          <div style="display:flex; flex-direction:column; gap:6px; min-width:0; flex:1;">
            <span id="dispatch-lr-filename" style="font-size:0.88rem; font-weight:700; color:#1e293b; word-break:break-word;"></span>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
              <button type="button" id="dispatch-lr-view-btn" class="btn btn-sm" onclick="app.previewSelectedDispatchLR()" style="width:auto; padding:5px 10px; font-size:0.78rem; background:#f59e0b; color:#0f172a !important; font-weight:700; border:none; border-radius:6px;">👁️ View</button>
              <button type="button" id="dispatch-lr-recrop-btn" class="btn btn-sm" onclick="app.recropDispatchLR()" style="width:auto; padding:5px 10px; font-size:0.78rem; background:#0284c7; color:#fff !important; font-weight:600; border:none; border-radius:6px;">✂️ Re-crop</button>
              <button type="button" class="btn btn-sm btn-danger" onclick="app.removeDispatchLR()" style="width:auto; padding:5px 10px; font-size:0.78rem; background:#dc2626; color:#fff !important; border:none; border-radius:6px;">🗑️ Remove</button>
            </div>
          </div>
        </div>
      </div>
    </div>

  </div>
  
  @if(empty($isReadOnly))
  <button class="btn mt-2" onclick="app.submitDispatch()">Dispatch Items</button>
  @endif

</div>

<script>
  window.currentPendingOrders = @json($pageData['pendingOrders'] ?? []);
  let actionOriginalOrderOptions = [];

  function normalizeActionOrderQuery(query) {
    return String(query || '')
      .toLowerCase()
      .trim()
      .replace(/\b(order|ord)\s*[-#:]?\s*(\d+)/g, '$1#$2');
  }

  function getActionMatchingOrders(query) {
    const orders = (window.currentPendingOrders || []).filter(
      o => String(o.status || '').toUpperCase().trim() !== 'CANCELLED'
    );
    const norm = normalizeActionOrderQuery(query);
    const tokens = norm ? norm.split(/\s+/).filter(Boolean) : [];
    if (!tokens.length) return orders;

    const matched = orders.filter(o => {
      const itemsStr = (o.items || []).map(i => `${i.productName || i.rawProductName || ''} ${i.grade || ''} ${i.productType || ''}`).join(' ');
      const ordId = String(o.id ?? '');
      const searchTarget = [
        `order#${ordId}`, `ord#${ordId}`, `#${ordId}`, ordId,
        o.company?.name || '', o.transporter?.name || '',
        o.salesPerson || '', o.notes || '', itemsStr
      ].join(' ').toLowerCase();

      return tokens.every(tok => {
        const cleanTok = tok.replace(/^#+/, '');
        return searchTarget.includes(tok) || (cleanTok && searchTarget.includes(cleanTok));
      });
    });

    matched.sort((a, b) => {
      const firstClean = tokens[0].replace(/^#+/, '');
      const aExact = String(a.id || '') === firstClean ? 1 : 0;
      const bExact = String(b.id || '') === firstClean ? 1 : 0;
      if (aExact !== bExact) return bExact - aExact;
      return Number(b.id || 0) - Number(a.id || 0);
    });

    return matched;
  }

  function onActionOrderSearchInput(val) {
    const clearBtn = document.getElementById('action-order-search-clear');
    if (clearBtn) {
      clearBtn.style.display = val && String(val).trim() !== '' ? 'block' : 'none';
    }
    filterDropdownOptions(val);
  }

  function onActionOrderSearchKeydown(e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      const inp = document.getElementById('action-order-search');
      const matches = getActionMatchingOrders(inp ? inp.value : '');
      if (matches.length > 0) {
        selectActionOrder(matches[0].id);
      }
    } else if (e.key === 'Escape') {
      const inp = document.getElementById('action-order-search');
      if (inp && inp.value) {
        clearActionOrderSearch();
      } else if (inp) {
        inp.blur();
      }
    }
  }

  function selectActionOrder(orderId) {
    if (!orderId) return;
    const select = document.getElementById('dispatch-order');
    if (select) {
      if (!Array.from(select.options).some(opt => String(opt.value) === String(orderId))) {
        filterDropdownOptions('');
      }
      select.value = orderId;
    }

    const orders = window.currentPendingOrders || [];
    const o = orders.find(x => String(x.id) === String(orderId));
    const searchInp = document.getElementById('action-order-search');
    const clearBtn = document.getElementById('action-order-search-clear');

    if (searchInp) {
      searchInp.value = o ? `#${o.id} - ${o.company?.name || 'Customer'}` : (select ? select.options[select.selectedIndex]?.text : `#${orderId}`);
    }
    if (clearBtn) clearBtn.style.display = 'block';

    const appObj = window.app || (typeof app !== 'undefined' ? app : null);
    if (appObj && typeof appObj.onDispatchOrderSelect === 'function') {
      appObj.onDispatchOrderSelect(orderId);
    }
  }

  function onDispatchOrderDropdownChange(val) {
    selectActionOrder(val);
  }

  function clearActionOrderSearch() {
    const searchInp = document.getElementById('action-order-search');
    const clearBtn = document.getElementById('action-order-search-clear');
    if (searchInp) {
      searchInp.value = '';
      searchInp.focus();
    }
    if (clearBtn) clearBtn.style.display = 'none';
    filterDropdownOptions('');
  }

  function filterDropdownOptions(query) {
    const select = document.getElementById('dispatch-order');
    const countBadge = document.getElementById('action-order-count-badge');
    if (!select) return;

    if (!actionOriginalOrderOptions.length) {
      actionOriginalOrderOptions = Array.from(select.options)
        .filter(opt => opt.value !== '')
        .map(opt => ({ value: opt.value, text: opt.text }));
    }

    const currentVal = select.value;
    const norm = normalizeActionOrderQuery(query);
    const hasQuery = norm.length > 0;
    const matchingOrders = getActionMatchingOrders(query);
    const matchingIds = new Set(matchingOrders.map(o => String(o.id)));

    const filteredOpts = hasQuery
      ? actionOriginalOrderOptions.filter(opt => matchingIds.has(String(opt.value)))
      : actionOriginalOrderOptions;

    select.innerHTML = '';
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.disabled = true;
    placeholder.selected = !filteredOpts.some(opt => String(opt.value) === String(currentVal));
    placeholder.textContent = hasQuery
      ? (filteredOpts.length > 0 ? `-- Select Matching Order (${filteredOpts.length}) --` : '-- No Matching Pending Orders --')
      : '-- Select Order --';
    select.appendChild(placeholder);

    filteredOpts.forEach(optData => {
      const opt = document.createElement('option');
      opt.value = optData.value;
      opt.textContent = optData.text;
      if (String(optData.value) === String(currentVal)) {
        opt.selected = true;
      }
      select.appendChild(opt);
    });

    if (countBadge) {
      countBadge.textContent = hasQuery
        ? `${filteredOpts.length} matching ${filteredOpts.length === 1 ? 'order' : 'orders'}`
        : `${actionOriginalOrderOptions.length} pending orders`;
    }
  }

  function triggerAutoSelect(autoId) {
    if (!autoId) return;
    const select = document.getElementById('dispatch-order');
    if (select) {
      select.value = autoId;
    }
    
    // Update search bar text
    const orders = window.currentPendingOrders || [];
    const o = orders.find(x => String(x.id) === String(autoId));
    const searchInp = document.getElementById('action-order-search');
    const clearBtn = document.getElementById('action-order-search-clear');
    if (searchInp) {
      searchInp.value = o ? `#${o.id} - ${o.company?.name || 'Customer'}` : (select ? select.options[select.selectedIndex]?.text : `#${autoId}`);
      if (clearBtn) clearBtn.style.display = 'block';
    }

    const callHandler = () => {
      const appObj = window.app || (typeof app !== 'undefined' ? app : null);
      if (appObj && typeof appObj.onDispatchOrderSelect === 'function') {
        appObj.onDispatchOrderSelect(autoId);
        return true;
      }
      return false;
    };

    if (!callHandler()) {
      let attempts = 0;
      const timer = setInterval(() => {
        attempts++;
        if (callHandler() || attempts > 30) {
          clearInterval(timer);
        }
      }, 50);
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    window.currentPendingOrders = @json($pageData['pendingOrders'] ?? []);
    const appObj = window.app || (typeof app !== 'undefined' ? app : null);
    if (appObj && typeof appObj.removeDispatchLR === 'function') {
      appObj.removeDispatchLR(true);
    }
    
    // Check for auto-select from URL param or localStorage (redirected from home page click)
    const urlParams = new URLSearchParams(window.location.search);
    const autoId = urlParams.get('order_id') || localStorage.getItem('auto_dispatch_id');
    if (autoId) {
      localStorage.removeItem('auto_dispatch_id');
      triggerAutoSelect(autoId);
    }
  });

  window.addEventListener('pageshow', function(event) {
    if (event.persisted || (window.performance && window.performance.navigation && window.performance.navigation.type === 2)) {
      window.location.reload();
    }
  });

  document.addEventListener('click', function(e) {
    if (!e.target.closest('.custom-location-dropdown')) {
      document.querySelectorAll('.custom-location-dropdown .dropdown-menu').forEach(menu => {
        menu.style.display = 'none';
      });
    }
  });
</script>
@endsection
