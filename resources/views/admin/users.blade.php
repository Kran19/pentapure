@extends('layouts.admin')

@section('content')
<style>
.user-status-switch {
  position: relative;
  display: inline-block;
  width: 44px;
  height: 24px;
  margin: 0;
  cursor: pointer;
  vertical-align: middle;
}
.user-status-switch input {
  opacity: 0;
  width: 0;
  height: 0;
}
.user-status-slider {
  position: absolute;
  cursor: pointer;
  top: 0; left: 0; right: 0; bottom: 0;
  background-color: #cbd5e1;
  transition: 0.3s;
  border-radius: 24px;
  border: 1px solid #94a3b8;
}
.user-status-slider:before {
  position: absolute;
  content: "";
  height: 18px;
  width: 18px;
  left: 2px;
  bottom: 2px;
  background-color: #ffffff;
  box-shadow: 0 2px 4px rgba(0,0,0,0.25);
  transition: 0.3s;
  border-radius: 50%;
}
.user-status-switch input:checked + .user-status-slider {
  background-color: #f59e0b;
  border-color: #d97706;
}
.user-status-switch input:checked + .user-status-slider:before {
  transform: translateX(20px);
}
.btn-icon:disabled,
.btn-icon.is-disabled {
  opacity: 0.35 !important;
  cursor: not-allowed !important;
  pointer-events: auto !important;
}
body table tbody tr#user-no-match-row.is-hidden-empty-row,
#user-no-match-row[hidden] {
  display: none !important;
}
.multi-dept-card {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 0.78rem 0.9rem;
  border-radius: 10px;
  border: 1.5px solid #cbd5e1;
  background: #ffffff;
  cursor: pointer;
  transition: all 0.16s ease;
  user-select: none;
}
.multi-dept-card:hover {
  border-color: #f59e0b;
  background: #fffbeb;
}
.multi-dept-card.is-selected {
  border-color: #f59e0b;
  background: #fffbeb;
  box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.22);
}
.multi-dept-card input[type="checkbox"] {
  width: 18px !important;
  height: 18px !important;
  margin: 2px 0 0 0 !important;
  accent-color: #d97706;
  cursor: pointer;
  flex-shrink: 0;
}
.multi-dept-meta {
  flex: 1;
  min-width: 0;
}
.multi-dept-name {
  font-size: 0.9rem;
  font-weight: 700;
  color: #0f172a;
  line-height: 1.25;
}
.multi-dept-sub {
  font-size: 0.74rem;
  color: #64748b;
  margin-top: 2px;
  line-height: 1.3;
}
.multi-dept-pill {
  display: inline-block;
  margin-top: 5px;
  font-size: 0.7rem;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 999px;
  background: #f1f5f9;
  color: #475569;
}
.multi-dept-card.is-selected .multi-dept-pill {
  background: #dbeafe;
  color: #1e40af;
}
@media (max-width: 768px) {
  .user-form-grid-2 {
    grid-template-columns: 1fr !important;
  }
}
</style>
<div style="padding:1.5rem;">
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem; flex-wrap:wrap; gap:1rem;">
    <h2 style="margin:0;">👥 Users & Hierarchy</h2>
    @if(empty($isReadOnly))
    <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
      <button class="btn btn-secondary" onclick="openRenameBranchModal()" style="width:auto; padding:0.6rem 1.1rem; background:#475569; color:#fff; border:1px solid #64748b; display:inline-flex; align-items:center; gap:6px; font-weight:600;">
        🏢 Rename Branch
      </button>
      <button class="btn" onclick="resetUserForm()" style="width:auto; padding:0.6rem 1.2rem;">+ Add User</button>
    </div>
    @endif
  </div>

  <!-- Add/Edit Form -->
  <div id="user-form-card" class="card white-orange-card" style="display:none; margin-bottom:1.5rem; padding:1.2rem;">
    <div class="card-title">Create New User</div>
    <div class="user-form-grid-2" style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
      <div class="form-group">
        <label>Full Name <span class="required-star" style="color:#dc2626 !important; font-weight:700;">*</span></label>
        <input type="text" id="u-name" placeholder="User name">
      </div>
      <div class="form-group">
        <label>User ID <span class="required-star" style="color:#dc2626 !important; font-weight:700;">*</span></label>
        <input type="text" id="u-username" placeholder="e.g. cashier1" required style="font-weight:600;">
      </div>
      <div class="form-group">
        <label>Phone Number <span class="required-star" style="color:#dc2626 !important; font-weight:700;">*</span></label>
        <div style="display:flex; gap:8px;">
          <input type="text" id="u-country-code" value="+91" placeholder="+91" oninput="onUserCountryCodeInput()" style="width:75px; padding:0.6rem 0.4rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-weight:600; text-align:center; flex-shrink:0;">
          <input type="text" id="u-phone" placeholder="10-digit mobile or landline" oninput="onUserPhoneInput(this)" maxlength="10" style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333);">
        </div>
      </div>
      <div class="form-group">
        <label>Role <span class="required-star" style="color:#dc2626 !important; font-weight:700;">*</span></label>
        <select id="u-role" onchange="toggleRoleFields(this.value)">
          <option value="">-- Select Role --</option>
          @foreach([/*'RAW','SEMI','FINISHED',*/'CASHIER','SALES','DISPATCH','ATTENDANCE','VAULT_HUB','ADMIN','SUB_ADMIN','MULTI_USER','STOCK_MANAGER'] as $r)
            <option value="{{ $r }}">{{ match($r) {
                'VAULT_HUB' => 'VAULT HUB',
                'STOCK_MANAGER' => 'STOCK MANAGER',
                'SUB_ADMIN' => 'SUB ADMIN',
                'MULTI_USER' => 'MULTI USER (MULTI MANAGEMENT)',
                default => $r,
            } }}</option>
          @endforeach
        </select>
      </div>
      <div class="form-group" id="branch-field-container" style="display:none;">
        <label>Assigned Branch (Cashier Only) <span class="required-star" style="color:#dc2626 !important; font-weight:700;">*</span></label>
        <input type="text" id="u-branch" list="branch-suggestions" placeholder="e.g. Main Factory" autocomplete="off">
        <datalist id="branch-suggestions">
          @foreach($pageData['branches'] ?? [] as $b)
            <option value="{{ $b }}">
          @endforeach
        </datalist>
        <div style="font-size:0.75rem; color:var(--text-muted); margin-top:4px;">
          💡 When editing an existing branch name, all transactions and cashier records under that branch will automatically be renamed.
        </div>
      </div>
    </div>

    <div id="visible-cashiers-container" style="display:none; margin-top:1rem; border:1px solid var(--glass-border); padding:1.2rem; border-radius:8px; background:var(--glass-bg);">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.8rem; flex-wrap:wrap; gap:8px;">
        <h4 style="margin:0; color:var(--secondary); font-size:1.1rem; text-transform:none;">Team Ledger Visibility (Cashier Only)</h4>
        <div style="display:flex; gap:6px;">
          <button type="button" class="btn btn-sm btn-secondary" onclick="toggleAllVisibleCashiers(true)" style="padding:4px 10px; font-size:0.75rem;">Select All</button>
          <button type="button" class="btn btn-sm btn-secondary" onclick="toggleAllVisibleCashiers(false)" style="padding:4px 10px; font-size:0.75rem;">Deselect All</button>
        </div>
      </div>
      <div style="margin-bottom:1rem; font-size:0.9rem; color:var(--text-muted);">
        Select which other cashiers this user is allowed to see in their Team Ledger. If none are selected, this user can only see their own transactions.
      </div>
      <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:0.75rem;">
        @forelse($pageData['cashiers'] as $c)
          <div style="display:flex; align-items:center; gap:8px; padding:6px 10px; border-radius:6px; background:rgba(0,0,0,0.02); border:1px solid var(--glass-border);" class="visible-cashier-wrapper" data-cashier-id="{{ $c->id }}">
            <input type="checkbox" class="visible-cashier-cb" value="{{ $c->id }}" id="vis-cashier-{{ $c->id }}" style="width:16px;height:16px;margin:0; cursor:pointer;">
            <label for="vis-cashier-{{ $c->id }}" style="font-size:0.9rem; text-transform:none; cursor:pointer; margin:0; flex:1;">
              {{ $c->name }}
              @if(!empty($c->branch))
                <span style="font-size:0.75rem; color:var(--text-muted); display:block;">({{ $c->branch }})</span>
              @endif
            </label>
          </div>
        @empty
          <div style="color:var(--text-muted); font-size:0.85rem;">No other cashiers registered in the system.</div>
        @endforelse
      </div>
    </div>
    
    <div id="attendance-permissions-container" style="display:none; margin-top:1rem; border:1px solid #cbd5e1; padding:1.2rem; border-radius:10px; background:#f8fafc;">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.8rem; padding-bottom:0.6rem; border-bottom:1px solid #cbd5e1;">
        <div>
          <h4 style="margin:0; color:#1e293b; font-size:1.05rem; font-weight:700;">Assigned Departments (Attendance & HR)</h4>
          <div style="font-size:0.82rem; color:#64748b; margin-top:2px;">
            Select departments this user can access in Attendance & HR. For Sub-Admin: if none are selected, access to all departments is granted.
          </div>
        </div>
        <div style="display:flex; gap:0.5rem;">
          <button type="button" class="btn btn-sm btn-secondary" onclick="toggleAllAttendanceDepts(true)" style="padding:3px 8px; font-size:0.75rem;">Select All</button>
          <button type="button" class="btn btn-sm btn-secondary" onclick="toggleAllAttendanceDepts(false)" style="padding:3px 8px; font-size:0.75rem;">Clear All</button>
        </div>
      </div>
      <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:0.75rem;">
        @foreach($pageData['departments'] as $d)
          <label style="display:flex; align-items:center; gap:8px; padding:6px 10px; border-radius:6px; background:#ffffff; border:1px solid #e2e8f0; margin:0; cursor:pointer;">
            <input type="checkbox" class="attendance-dept-cb" value="{{ $d->id }}" id="att-dept-{{ $d->id }}" style="width:16px;height:16px;margin:0; cursor:pointer;">
            <span style="font-size:0.85rem; font-weight:600; color:#334155;">{{ $d->name }}</span>
          </label>
        @endforeach
      </div>
    </div>
      @php
    $permissionGroups = [
        'Admin Panel' => [
            'icon' => '🏢',
            'short' => 'Admin',
            'desc' => 'Dashboard, Users, Stock, PO, Overviews, Vault, Attendance, Notifications & Logs',
            'modules' => [
                ['key' => 'admin_dashboard', 'name' => 'Dashboard', 'url' => '/dashboard'],
                ['key' => 'admin_users', 'name' => 'Users & Hierarchy', 'url' => '/users'],
                ['key' => 'admin_stock', 'name' => 'Stock Management — Live Stock', 'url' => '/stock'],
                ['key' => 'admin_products', 'name' => 'Stock Management — Products Master', 'url' => '/products'],
                ['key' => 'admin_grades', 'name' => 'Stock Management — Grades Master', 'url' => '/grades'],
                ['key' => 'admin_locations', 'name' => 'Stock Management — Storage Location', 'url' => '/locations'],
                ['key' => 'admin_po', 'name' => 'Purchase Requests', 'url' => '/po'],
                ['key' => 'admin_dispatch_activity', 'name' => 'Dispatch Overview', 'url' => '/dispatch-activity'],
                ['key' => 'admin_cashier_overview', 'name' => 'Cashier Overview', 'url' => '/cashier-overview'],
                ['key' => 'admin_company_vault', 'name' => 'Vault Management', 'url' => '/vault-management'],
                ['key' => 'admin_attendance', 'name' => 'Attendance & HR', 'url' => '/attendance/dashboard'],
                ['key' => 'admin_notifications', 'name' => 'Notifications', 'url' => '/notifications'],
                ['key' => 'admin_logs', 'name' => 'Activity Logs', 'url' => '/logs'],
            ],
        ],
        'Stock Manager Panel' => [
            'icon' => '📦',
            'short' => 'Stock Management',
            'desc' => 'Home, Stock Action, Live Stock, PO, History & Masters',
            'modules' => [
                ['key' => 'stock_manager_home', 'name' => 'Stock Manager Home', 'url' => '/home'],
                ['key' => 'stock_manager_action', 'name' => 'Stock Action', 'url' => '/stock-manager/action'],
                ['key' => 'stock_manager_stock', 'name' => 'Live Stock View', 'url' => '/stock-manager/stock'],
                ['key' => 'stock_manager_po', 'name' => 'Purchase Orders', 'url' => '/stock-manager/po'],
                ['key' => 'stock_manager_history', 'name' => 'Stock Manager History', 'url' => '/stock-manager/history'],
                ['key' => 'stock_manager_products', 'name' => 'Products Master', 'url' => '/stock-manager/products'],
                ['key' => 'stock_manager_grades', 'name' => 'Grades Master', 'url' => '/stock-manager/grades'],
                ['key' => 'stock_manager_locations', 'name' => 'Storage Location', 'url' => '/stock-manager/locations'],
            ],
        ],
        'Sales Panel' => [
            'icon' => '📈',
            'short' => 'Sales',
            'desc' => 'Sales Dashboard, Orders Entry & Sales History',
            'modules' => [
                ['key' => 'sales_home', 'name' => 'Sales Dashboard', 'url' => '/sales/home'],
                ['key' => 'sales_action', 'name' => 'Sales Action / Orders', 'url' => '/sales/action'],
                ['key' => 'sales_history', 'name' => 'Sales History', 'url' => '/sales/history'],
            ],
        ],
        'Dispatch Panel' => [
            'icon' => '🚚',
            'short' => 'Dispatch',
            'desc' => 'Dispatch Dashboard, Entry, History & Order Report',
            'modules' => [
                ['key' => 'dispatch_home', 'name' => 'Dispatch Dashboard', 'url' => '/dispatch/home'],
                ['key' => 'dispatch_action', 'name' => 'Dispatch Action / Entry', 'url' => '/dispatch/action'],
                ['key' => 'dispatch_history', 'name' => 'Dispatch History', 'url' => '/dispatch/history'],
                ['key' => 'dispatch_report', 'name' => 'Order Report', 'url' => '/dispatch/report'],
            ],
        ],
        'Cashier Panel' => [
            'icon' => '💵',
            'short' => 'Cashier',
            'desc' => 'Cashier Action / Entry & Cashier Ledger',
            'modules' => [
                ['key' => 'cashier_action', 'name' => 'Cashier Action / Entry', 'url' => '/cashier/action'],
                ['key' => 'cashier_ledger', 'name' => 'Cashier Ledger', 'url' => '/cashier/ledger'],
            ],
        ],
        'Attendance & HR Panel' => [
            'icon' => '👥',
            'short' => 'Attendance & HR',
            'desc' => 'Dashboard, Daily Entry, Departments, Workers & Payroll',
            'modules' => [
                ['key' => 'attendance_dashboard', 'name' => 'Attendance Dashboard', 'url' => '/attendance/dashboard'],
                ['key' => 'attendance_daily', 'name' => 'Daily Attendance Entry', 'url' => '/attendance/daily'],
                ['key' => 'attendance_departments', 'name' => 'Departments Master', 'url' => '/attendance/departments'],
                ['key' => 'attendance_workers', 'name' => 'Workers Master', 'url' => '/attendance/workers'],
                ['key' => 'attendance_reports', 'name' => 'Reports & Payroll', 'url' => '/attendance/reports'],
            ],
        ],
        'Company Vault Panel' => [
            'icon' => '🛡️',
            'short' => 'Company Vault',
            'desc' => 'Dashboard, Certificates & Licenses, Insurance & Other Documents',
            'modules' => [
                ['key' => 'vault_hub_home', 'name' => 'Dashboard', 'url' => '/vault-hub/home'],
                ['key' => 'vault_hub_certificates', 'name' => 'Certificates & Licenses', 'url' => '/vault-hub/certificates'],
                ['key' => 'vault_hub_insurance', 'name' => 'Insurance', 'url' => '/vault-hub/insurance'],
                ['key' => 'vault_hub_other_documents', 'name' => 'Other Documents', 'url' => '/vault-hub/other-documents'],
            ],
        ],
    ];
    @endphp

    {{-- STEP 1: MULTI USER (MULTI MANAGEMENT) — MULTIPLE DEPARTMENT CHECKLIST --}}
    <div id="multi-dept-checklist-container" style="display:none; margin-top:1rem; border:1.5px solid #f59e0b; padding:1.2rem; border-radius:12px; background:#fffdf7;">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.6rem; margin-bottom:0.9rem; padding-bottom:0.75rem; border-bottom:1px solid #fde68a;">
        <div>
          <h4 style="margin:0; color:#0f172a; font-size:1.05rem; font-weight:800;">Step 1: Select Departments (Multi User)</h4>
          <div style="font-size:0.83rem; color:#475569; margin-top:2px;">Check one or more departments below for this Multi User. Selected department pages will open in Step 2 so you can set exact View &amp; Edit access.</div>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
          <button type="button" onclick="toggleAllMultiDepts(true)" style="padding:0.38rem 0.85rem; font-size:0.78rem; font-weight:700; background:#f59e0b; color:#111827; border:none; border-radius:7px; cursor:pointer;">Select All Departments</button>
          <button type="button" onclick="toggleAllMultiDepts(false)" style="padding:0.38rem 0.85rem; font-size:0.78rem; font-weight:700; background:#64748b; color:#ffffff; border:none; border-radius:7px; cursor:pointer;">Clear All</button>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(235px, 1fr)); gap:0.75rem;">
        @foreach($permissionGroups as $groupIndex => $groupData)
          @php
            $gSlug = 'perm-group-' . \Illuminate\Support\Str::slug($groupIndex);
            $gMods = $groupData['modules'] ?? [];
          @endphp
          <label class="multi-dept-card" id="dept-card-{{ $gSlug }}" for="dept-cb-{{ $gSlug }}">
            <input type="checkbox" class="multi-dept-cb" id="dept-cb-{{ $gSlug }}" data-group="{{ $gSlug }}" onchange="onDeptChecklistToggle(this)">
            <div class="multi-dept-meta">
              <div class="multi-dept-name">{{ $groupData['icon'] ?? '📂' }} {{ $groupData['short'] ?? $groupIndex }}</div>
              <div class="multi-dept-sub">{{ $groupData['desc'] ?? (count($gMods) . ' pages') }}</div>
              <span class="multi-dept-pill" id="dept-pill-{{ $gSlug }}">{{ count($gMods) }} pages</span>
            </div>
          </label>
        @endforeach
      </div>
    </div>

    <div id="permissions-container" style="display:none; margin-top:1rem; border:1px solid #cbd5e1; padding:1.2rem; border-radius:10px; background:#f8fafc;">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem; padding-bottom:0.8rem; border-bottom:1px solid #cbd5e1;">
        <div>
          <h4 id="permissions-heading" style="margin:0; color:#1e293b; font-size:1.1rem; font-weight:700;">Step 2: Selected Department Pages (View / Edit)</h4>
          <div style="font-size:0.85rem; color:#64748b; margin-top:2px;">Configure exact View (Read-Only) &amp; Edit (Full Action) permissions for each page in the selected departments.</div>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
          <button type="button" onclick="toggleAllPerms('view', true)" style="padding:0.35rem 0.8rem; font-size:0.8rem; font-weight:600; background:#2563eb; color:#fff; border:none; border-radius:6px; cursor:pointer;">Select All View</button>
          <button type="button" onclick="toggleAllPerms('edit', true)" style="padding:0.35rem 0.8rem; font-size:0.8rem; font-weight:600; background:#d97706; color:#fff; border:none; border-radius:6px; cursor:pointer;">Select All Edit</button>
          <button type="button" onclick="toggleAllPerms('all', false)" style="padding:0.35rem 0.8rem; font-size:0.8rem; font-weight:600; background:#64748b; color:#fff; border:none; border-radius:6px; cursor:pointer;">Clear All</button>
        </div>
      </div>

      <div id="multi-dept-empty-hint" style="display:none; text-align:center; padding:1.5rem 1rem; color:#64748b; font-size:0.9rem; background:#ffffff; border:1px dashed #cbd5e1; border-radius:8px; margin-bottom:0.5rem;">
        Select one or more departments in <strong>Step 1</strong> above to configure their page-level <strong>View</strong> and <strong>Edit</strong> permissions.
      </div>

      @foreach($permissionGroups as $groupIndex => $groupData)
        @php
          $groupName = is_array($groupData) && isset($groupData['name']) ? $groupData['name'] : (is_string($groupIndex) ? $groupIndex : '');
          $modules = is_array($groupData) && isset($groupData['modules']) ? $groupData['modules'] : $groupData;
          $groupIcon = is_array($groupData) ? ($groupData['icon'] ?? '📂') : '📂';
          $gSlug = 'perm-group-' . \Illuminate\Support\Str::slug($groupName);
        @endphp
        <div class="perm-group-card" id="{{ $gSlug }}" style="margin-bottom:1.1rem; background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; overflow:hidden;">
          <div style="background:#f1f5f9; padding:0.65rem 1rem; font-weight:700; color:#334155; font-size:0.95rem; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; cursor:pointer;" onclick="togglePermDrawer('{{ $gSlug }}', event)">
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
              <span>{{ $groupIcon }} {{ $groupName }}</span>
              <label style="display:flex; align-items:center; gap:6px; margin:0; font-size:0.8rem; font-weight:600; color:#475569; cursor:pointer;" onclick="event.stopPropagation();">
                <input type="checkbox" class="group-select-all-cb" data-group="{{ $gSlug }}" onchange="toggleGroupPerms('{{ $gSlug }}', this.checked)" style="width:16px; height:16px; margin:0; cursor:pointer;">
                <span>Full Access</span>
              </label>
              <button type="button" onclick="event.stopPropagation(); setGroupMode('{{ $gSlug }}', 'view')" style="padding:2px 8px; font-size:0.73rem; font-weight:700; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; border-radius:5px; cursor:pointer;">View Only</button>
            </div>
            <div style="display:flex; align-items:center; gap:8px;">
              <span class="drawer-status-badge" style="font-size:0.75rem; font-weight:600; color:#64748b; background:#e2e8f0; padding:2px 8px; border-radius:12px;">Closed</span>
              <span class="drawer-toggle-icon" style="transition:transform 0.3s ease; display:inline-block; font-size:1.1rem; color:#475569; line-height:1;">▼</span>
            </div>
          </div>
          <div class="perm-group-body" style="display:none; grid-template-columns:repeat(auto-fill, minmax(min(100%, 250px), 1fr)); gap:0.6rem; padding:0.8rem;">
            @foreach($modules as $m)
              <div class="perm-module-row" data-module="{{ $m['key'] }}" style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; padding:0.55rem 0.75rem; border:1px solid #f1f5f9; border-radius:6px; background:#ffffff; gap:8px; min-width:0;">
                <div style="min-width:0;">
                  <div style="font-weight:600; font-size:0.85rem; color:#1e293b;">{{ $m['name'] }}</div>
                  <div style="font-size:0.74rem; color:#94a3b8; font-family:monospace;">{{ $m['url'] }}</div>
                </div>
                <div style="display:flex; align-items:center; gap:0.55rem; flex-shrink:0;">
                  <label style="display:flex; align-items:center; gap:4px; margin:0; font-size:0.8rem; cursor:pointer; background:#eff6ff; color:#1e40af; padding:3px 8px; border-radius:4px; border:1px solid #bfdbfe; font-weight:600;">
                    <input type="checkbox" class="perm-view-cb" data-group="{{ $gSlug }}" data-module="{{ $m['key'] }}" value="view_{{ $m['key'] }}" onchange="onPermViewToggle(this)" style="margin:0; width:14px; height:14px; cursor:pointer;">
                    View
                  </label>
                  <label style="display:flex; align-items:center; gap:4px; margin:0; font-size:0.8rem; cursor:pointer; background:#fef3c7; color:#92400e; padding:3px 8px; border-radius:4px; border:1px solid #fde68a; font-weight:600;">
                    <input type="checkbox" class="perm-edit-cb" data-group="{{ $gSlug }}" data-module="{{ $m['key'] }}" value="edit_{{ $m['key'] }}" onchange="onPermEditToggle(this)" style="margin:0; width:14px; height:14px; cursor:pointer;">
                    Edit
                  </label>
                </div>
              </div>
            @endforeach
          </div>
        </div>
      @endforeach
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin-top:1rem;">
      <div class="form-group">
        <label>Password <span class="required-star" style="color:#dc2626 !important; font-weight:700;">*</span></label>
        <div class="password-wrapper">
          <input type="password" id="u-password" placeholder="Set password" style="padding-right:2.5rem;">
          <button type="button" class="password-toggle" onclick="app.togglePassword('u-password')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
              <circle cx="12" cy="12" r="3"></circle>
            </svg>
          </button>
        </div>
      </div>
    </div>
    <div style="display:flex; gap:1rem; margin-top:1rem;">
      <button class="btn" onclick="adminSaveUser()" style="width:auto; padding:0.6rem 1.5rem;">Save User</button>
      <button class="btn btn-secondary" onclick="document.getElementById('user-form-card').style.display='none'" style="width:auto; padding:0.6rem 1.5rem;">Cancel</button>
    </div>
  </div>

  <!-- Users Table -->
  <div class="card" style="padding:1.2rem; overflow:hidden;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.2rem; flex-wrap:wrap; gap:0.75rem;">
      <form method="GET" action="{{ url()->current() }}" id="userSearchForm" style="display:flex; align-items:center; gap:0.5rem; flex:1; max-width:480px; min-width:260px; margin:0;">
        <div style="position:relative; width:100%;">
          <span style="position:absolute; left:12px; top:50%; transform:translateY(-50%); font-size:0.95rem; opacity:0.6; pointer-events:none;">🔍</span>
          <input type="text" 
                 id="userSearchInput" 
                 name="search"
                 value="{{ $pageData['search'] ?? request('search', '') }}"
                 placeholder="Search by name, user ID, phone, email, role, branch..." 
                 oninput="filterUsersTable()" 
                 autocomplete="off"
                 style="width:100%; padding:0.55rem 2.2rem 0.55rem 2.4rem !important; border-radius:8px; border:1px solid var(--border-soft, #cbd5e1); background:var(--input-bg, #ffffff); font-size:0.875rem; color:inherit; outline:none; transition:border-color 0.2s, box-shadow 0.2s;">
          <button type="button" 
                  id="userSearchClear" 
                  onclick="clearUserSearch()" 
                  style="{{ !empty($pageData['search'] ?? request('search', '')) ? 'display:inline-block;' : 'display:none;' }} position:absolute; right:10px; top:50%; transform:translateY(-50%); background:none; border:none; color:#9ca3af; font-size:1.1rem; cursor:pointer; padding:0 4px; line-height:1;" 
                  title="Clear search">✕</button>
        </div>
      </form>
      <div style="display:flex; align-items:center; gap:0.75rem;">
        <span id="userCountBadge" style="font-size:0.82rem; font-weight:600; padding:5px 12px; border-radius:6px; background:rgba(59, 130, 246, 0.1); color:#3b82f6; border:1px solid rgba(59, 130, 246, 0.25);">
          @if(!empty($pageData['search'] ?? request('search', '')))
            Showing {{ $pageData['users']->total() }} match{{ $pageData['users']->total() === 1 ? '' : 'es' }}
          @else
            Total: {{ $pageData['users']->total() }} user{{ $pageData['users']->total() === 1 ? '' : 's' }}
          @endif
        </span>
      </div>
    </div>

    <div class="table-container">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Name & User ID</th>
            <th>Contact Info</th>
            <th>Role</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse($pageData['users'] as $user)
          <tr class="user-table-row" 
              data-name="{{ strtolower($user['name']) }}" 
              data-username="{{ strtolower($user['username'] ?? '') }}" 
              data-phone="{{ strtolower($user['phone'] ?? '') }}" 
              data-email="{{ strtolower($user['email'] ?? '') }}" 
              data-role="{{ strtolower($user['role'] ?? '') }}{{ ($user['role'] ?? '') === 'MULTI_USER' ? ' multi user multi management' : '' }}" 
              data-branch="{{ strtolower($user['branch'] ?? '') }}">
            <td>{{ $loop->iteration }}</td>
            <td style="font-weight:600;">
              <div>{{ $user['name'] }}</div>
              <div style="font-size:0.8rem; color:var(--primary-light); font-weight:700; margin-top:2px;">User ID: {{ $user['username'] ?? '—' }}</div>
            </td>
            <td style="font-size:0.85rem; color:var(--text-muted);">
                <div>{{ $user['phone'] }}</div>
                @if($user['email'])<div style="font-size:0.75rem;">{{ $user['email'] }}</div>@endif
            </td>
            <td>
              @if($user['role'] === 'MULTI_USER')
                <span class="badge" style="background:#ede9fe; color:#6d28d9; border:1px solid #c4b5fd;">MULTI USER</span>
              @else
                <span class="badge badge-info">{{ str_replace('_', ' ', $user['role']) }}</span>
              @endif
              @if($user['role'] === 'CASHIER')
                @if(!empty($user['branch']))
                  <div style="display:inline-flex; align-items:center; gap:6px; font-size:0.75rem; color:var(--text-muted); margin-top:3px;">
                    <span>🏢 {{ $user['branch'] }}</span>
                    @if(empty($isReadOnly))
                    <button type="button" onclick="openRenameBranchModal('{{ addslashes($user['branch']) }}')" title="Rename Branch" style="background:none; border:none; padding:1px 4px; cursor:pointer; color:#f59e0b; display:inline-flex; align-items:center; border-radius:4px;" onmouseover="this.style.background='rgba(245,158,11,0.1)'" onmouseout="this.style.background='none'">
                      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 2 2h14a2 2 0 0 2 2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                    </button>
                    @endif
                  </div>
                @endif
                @php
                  $vc = $user['visible_cashiers'] ?? [];
                  if (is_string($vc)) $vc = json_decode($vc, true) ?? [];
                  $vcCount = is_array($vc) ? count($vc) : 0;
                @endphp
                <div style="font-size:0.72rem; color:{{ $vcCount > 0 ? '#10b981' : 'var(--text-muted)' }}; margin-top:2px; font-weight:600;">
                  👁️ {{ $vcCount }} visible cashier{{ $vcCount === 1 ? '' : 's' }}
                </div>
              @elseif(in_array($user['role'], ['SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER', 'VAULT_HUB']))
                @php
                  $uPerms = $user['permissions'] ?? [];
                  if (is_string($uPerms)) $uPerms = json_decode($uPerms, true) ?? [];
                  if (!is_array($uPerms)) $uPerms = [];
                  
                  $viewCount = 0;
                  $editCount = 0;
                  $uDeptIds = [];
                  foreach ($uPerms as $p) {
                    if (is_numeric($p) && (int)$p > 0) {
                      $uDeptIds[] = (int)$p;
                    } elseif (is_string($p)) {
                      if (str_starts_with($p, 'edit_') || str_starts_with($p, 'edit_module_')) {
                        $editCount++;
                      } elseif (str_starts_with($p, 'view_') || str_starts_with($p, 'module_')) {
                        $viewCount++;
                      }
                    }
                  }
                  if (in_array('can_manage', $uPerms, true) || ($user['role'] === 'VAULT_HUB' && $viewCount === 0 && $editCount === 0)) {
                    $editCount = $user['role'] === 'VAULT_HUB' ? 6 : 'All';
                    $viewCount = $user['role'] === 'VAULT_HUB' ? 6 : 'All';
                  }
                @endphp
                <div style="font-size:0.72rem; color:#2563eb; margin-top:3px; font-weight:600;">
                  🔑 {{ $viewCount }} View | {{ $editCount }} Edit
                </div>
                @if($user['role'] === 'VAULT_HUB' && (($user['vault_documents_count'] ?? 0) > 0))
                  <div style="font-size:0.72rem; color:#b45309; margin-top:2px; font-weight:600;">
                    📄 {{ $user['vault_documents_count'] }} Vault Doc{{ $user['vault_documents_count'] === 1 ? '' : 's' }}
                  </div>
                @endif
                @if($user['role'] === 'SUB_ADMIN')
                  @if(!empty($uDeptIds))
                    @php
                      $deptNames = $pageData['departments']->whereIn('id', $uDeptIds)->pluck('name')->toArray();
                    @endphp
                    <div style="font-size:0.72rem; color:#059669; margin-top:2px; font-weight:600;" title="{{ implode(', ', $deptNames) }}">
                      🏢 {{ count($deptNames) }} Dept{{ count($deptNames) > 1 ? 's' : '' }}: {{ implode(', ', array_slice($deptNames, 0, 2)) }}{{ count($deptNames) > 2 ? '...' : '' }}
                    </div>
                  @else
                    <div style="font-size:0.72rem; color:#64748b; margin-top:2px; font-weight:500;">
                      🏢 All Depts
                    </div>
                  @endif
                @elseif($user['role'] === 'MULTI_USER')
                  @php
                    $normUP = array_map(fn($p) => is_string($p) ? strtolower(trim($p)) : $p, $uPerms);
                    $assignedPanels = [];
                    $panelChecks = [
                        'Admin' => 'admin_',
                        'Stock' => 'stock_manager_',
                        'Sales' => 'sales_',
                        'Dispatch' => 'dispatch_',
                        'Cashier' => 'cashier_',
                        'Attendance' => 'attendance_',
                        'Vault' => 'vault_hub_',
                    ];
                    foreach ($panelChecks as $pLabel => $pPrefix) {
                        foreach ($normUP as $np) {
                            if (is_string($np) && str_contains($np, $pPrefix)) {
                                $assignedPanels[] = $pLabel;
                                break;
                            }
                        }
                    }
                    $hasAdminAttPerm = false;
                    foreach ($normUP as $np) {
                        if (is_string($np) && str_contains($np, 'admin_attendance')) {
                            $hasAdminAttPerm = true;
                            break;
                        }
                    }
                    if (!empty($uDeptIds) && !$hasAdminAttPerm && !in_array('Attendance', $assignedPanels, true)) {
                        $assignedPanels[] = 'Attendance';
                    }
                  @endphp
                  @if(!empty($assignedPanels))
                    <div style="font-size:0.72rem; color:#6d28d9; margin-top:2px; font-weight:700;" title="{{ implode(', ', $assignedPanels) }}">
                      📂 {{ implode(', ', $assignedPanels) }}
                    </div>
                  @endif
                  @if(in_array('Attendance', $assignedPanels, true) || $hasAdminAttPerm)
                    @if(!empty($uDeptIds))
                      @php
                        $deptNames = $pageData['departments']->whereIn('id', $uDeptIds)->pluck('name')->toArray();
                      @endphp
                      <div style="font-size:0.72rem; color:#059669; margin-top:2px; font-weight:600;" title="{{ implode(', ', $deptNames) }}">
                        🏢 {{ count($deptNames) }} HR Dept{{ count($deptNames) > 1 ? 's' : '' }}: {{ implode(', ', array_slice($deptNames, 0, 2)) }}{{ count($deptNames) > 2 ? '...' : '' }}
                      </div>
                    @else
                      <div style="font-size:0.72rem; color:#64748b; margin-top:2px; font-weight:500;">
                        🏢 All HR Departments
                      </div>
                    @endif
                  @endif
                @endif
              @elseif($user['role'] === 'ATTENDANCE')
                @php
                  $uPerms = $user['permissions'] ?? [];
                  if (is_string($uPerms)) $uPerms = json_decode($uPerms, true) ?? [];
                  if (!is_array($uPerms)) $uPerms = [];
                  $uDeptIds = array_values(array_filter(array_map('intval', $uPerms)));
                  $deptNames = $pageData['departments']->whereIn('id', $uDeptIds)->pluck('name')->toArray();
                @endphp
                @if(!empty($deptNames))
                  <div style="font-size:0.72rem; color:#059669; margin-top:3px; font-weight:600;" title="{{ implode(', ', $deptNames) }}">
                    🏢 {{ count($deptNames) }} Dept{{ count($deptNames) > 1 ? 's' : '' }}: {{ implode(', ', array_slice($deptNames, 0, 2)) }}{{ count($deptNames) > 2 ? '...' : '' }}
                  </div>
                @else
                  <div style="font-size:0.72rem; color:#dc2626; margin-top:3px; font-weight:500;">
                    🏢 No Depts Assigned
                  </div>
                @endif
              @endif
            </td>
            <td>
              @php
                $currentAuthId = $authUser['id'] ?? session('auth_user')['id'] ?? auth()->id();
              @endphp
              @if($user['id'] == $currentAuthId)
                <span class="badge" style="background:var(--primary, #f59e0b); color:#fff; padding:4px 10px; font-weight:700; border-radius:12px; font-size:0.75rem;">YOU</span>
              @else
                <label class="user-status-switch" title="Toggle Active / Blocked">
                  <input type="checkbox" id="status-toggle-{{ $user['id'] }}" {{ $user['status'] === 'ACTIVE' ? 'checked' : '' }} 
                    {{ !empty($isReadOnly) ? 'disabled style=cursor:not-allowed;' : '' }}
                    onchange="adminToggleUser({{ $user['id'] }})">
                  <span class="user-status-slider"></span>
                </label>
              @endif
            </td>
            <td>
              <div class="action-btns">
                @if(empty($isReadOnly))
                <button class="btn-icon edit" onclick="adminEditUser({{ json_encode($user) }})" title="Edit">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 2 2h14a2 2 0 0 2 2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4L18.5 2.5z"></path></svg>
                </button>
                @endif
                @if($user['id'] != $currentAuthId)
                  @if(empty($isReadOnly) && strtoupper($authUser['role'] ?? '') === 'ADMIN')
                  <button class="btn-icon notify" onclick="openNotifyModal({{ $user['id'] }}, '{{ addslashes($user['name']) }}')" title="Notify User">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                  </button>
                  @endif
                  @if(strtoupper($user['role']) !== 'ADMIN' && strtoupper($user['role']) !== 'SUPER_ADMIN' && strtolower($user['name']) !== 'super admin')
                    @php
                      $userObj = is_array($user) ? (object)$user : $user;
                      $dataCount = ($userObj->stocks_count ?? 0) 
                        + ($userObj->transactions_count ?? 0) 
                        + ($userObj->transaction_logs_count ?? 0) 
                        + ($userObj->dispatch_logs_count ?? 0) 
                        + ($userObj->orders_count ?? 0) 
                        + ($userObj->production_logs_count ?? 0) 
                        + ($userObj->purchase_orders_count ?? 0) 
                        + ($userObj->attendance_submissions_count ?? 0) 
                        + ($userObj->vault_documents_count ?? 0)
                        + ($userObj->subordinates_count ?? 0);
                    @endphp
                    @if($dataCount > 0)
                      <button class="btn-icon delete is-disabled" disabled style="opacity:0.35; cursor:not-allowed;" title="Cannot delete: User has {{ $dataCount }} associated record(s) in system.">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="14" x2="14" y2="17"></line></svg>
                      </button>
                    @elseif(empty($isReadOnly))
                      <button class="btn-icon delete" onclick="adminDeleteUser({{ $user['id'] }})" title="Delete">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="14" x2="14" y2="17"></line></svg>
                      </button>
                    @endif
                  @endif
                @endif
              </div>
            </td>
          </tr>
          @empty
          <tr>
            <td colspan="6" style="text-align:center; padding:2.5rem; color:var(--text-muted);">
              <div style="font-size:2rem; margin-bottom:0.5rem;">🔍</div>
              <div style="font-size:1rem; font-weight:600; color:var(--text-main);">No users found</div>
              @if(!empty($pageData['search'] ?? request('search', '')))
                <div style="font-size:0.85rem; margin-top:0.25rem;">No user matched "<span style="font-weight:600;">{{ $pageData['search'] ?? request('search', '') }}</span>". <a href="{{ url()->current() }}" style="color:var(--primary, #f59e0b); font-weight:600; text-decoration:underline;">Clear search</a></div>
              @endif
            </td>
          </tr>
          @endforelse
          <tr id="user-no-match-row" class="is-hidden-empty-row" hidden style="display:none;">
            <td colspan="6" style="text-align:center; padding:2.5rem; color:var(--text-muted);">
              <div style="font-size:2rem; margin-bottom:0.5rem;">🔍</div>
              <div style="font-size:1rem; font-weight:600; color:var(--text-main);">No matching users found</div>
              <div style="font-size:0.85rem; margin-top:0.25rem;">No user on this page matched "<span id="userSearchKeyword"></span>". Press Enter to search all pages or <button type="button" onclick="clearUserSearch()" style="background:none; border:none; color:var(--primary, #f59e0b); font-weight:600; cursor:pointer; text-decoration:underline; padding:0;">clear search</button>.</div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Pagination Links -->
    <div style="margin-top:1.5rem; display:flex; justify-content:center;">
      {{ $pageData['users']->links() }}
    </div>
  </div>
</div>

<script>
let editingUserId = null;

function togglePermDrawer(groupSlug, event) {
  const card = document.getElementById(groupSlug);
  if (!card) return;
  const body = card.querySelector('.perm-group-body');
  const icon = card.querySelector('.drawer-toggle-icon');
  if (!body) return;

  const isClosed = body.style.display === 'none' || !body.style.display;
  if (isClosed) {
    body.style.display = 'grid';
    if (icon) { icon.style.transform = 'rotate(180deg)'; }
  } else {
    body.style.display = 'none';
    if (icon) { icon.style.transform = 'rotate(0deg)'; }
  }
  syncGroupSelectAll(groupSlug);
}

function setGroupMode(groupSlug, mode) {
  const card = document.getElementById(groupSlug);
  if (!card) return;
  const viewCbs = Array.from(card.querySelectorAll('.perm-view-cb')).filter(cb => {
    const row = cb.closest('.perm-module-row');
    return !row || row.style.display !== 'none';
  });
  const editCbs = Array.from(card.querySelectorAll('.perm-edit-cb')).filter(cb => {
    const row = cb.closest('.perm-module-row');
    return !row || row.style.display !== 'none';
  });
  const body = card.querySelector('.perm-group-body');
  const icon = card.querySelector('.drawer-toggle-icon');

  if (mode === 'view') {
    viewCbs.forEach(cb => cb.checked = true);
    editCbs.forEach(cb => cb.checked = false);
  } else if (mode === 'edit') {
    viewCbs.forEach(cb => cb.checked = true);
    editCbs.forEach(cb => cb.checked = true);
  } else {
    viewCbs.forEach(cb => cb.checked = false);
    editCbs.forEach(cb => cb.checked = false);
  }
  if (mode !== 'clear' && body) {
    body.style.display = 'grid';
    if (icon) icon.style.transform = 'rotate(180deg)';
  }
  syncGroupSelectAll(groupSlug);
  syncMultiDeptUI();
}

function toggleGroupPerms(groupSlug, check) {
  const card = document.getElementById(groupSlug);
  if (!card) return;
  const viewCbs = Array.from(card.querySelectorAll('.perm-view-cb')).filter(cb => {
    const row = cb.closest('.perm-module-row');
    return !row || row.style.display !== 'none';
  });
  const editCbs = Array.from(card.querySelectorAll('.perm-edit-cb')).filter(cb => {
    const row = cb.closest('.perm-module-row');
    return !row || row.style.display !== 'none';
  });
  viewCbs.forEach(cb => cb.checked = check);
  editCbs.forEach(cb => cb.checked = check);
  if (check) {
    const body = card.querySelector('.perm-group-body');
    const icon = card.querySelector('.drawer-toggle-icon');
    if (body) body.style.display = 'grid';
    if (icon) icon.style.transform = 'rotate(180deg)';
  }
  syncGroupSelectAll(groupSlug);
  syncMultiDeptUI();
}

function syncMultiDeptUI() {
  const role = document.getElementById('u-role')?.value || '';
  const isMulti = (role === 'MULTI_USER');
  const emptyHint = document.getElementById('multi-dept-empty-hint');
  const attPermContainer = document.getElementById('attendance-permissions-container');
  let selectedCount = 0;

  document.querySelectorAll('.multi-dept-cb').forEach(cb => {
    const gSlug = cb.dataset.group;
    const deptCard = document.getElementById('dept-card-' + gSlug);
    const permCard = document.getElementById(gSlug);
    if (deptCard) deptCard.classList.toggle('is-selected', cb.checked);
    if (isMulti && permCard) {
      permCard.style.display = cb.checked ? 'block' : 'none';
    }
    if (cb.checked) selectedCount++;
  });

  if (emptyHint) {
    emptyHint.style.display = (isMulti && selectedCount === 0) ? 'block' : 'none';
  }

  if (attPermContainer) {
    const attDeptChecked = Boolean(document.getElementById('dept-cb-perm-group-attendance-hr-panel')?.checked);
    const adminAttChecked = Boolean(document.querySelector('#perm-group-admin-panel input[data-module="admin_attendance"]:checked'));
    if (role === 'ATTENDANCE' || role === 'SUB_ADMIN' || (isMulti && (attDeptChecked || adminAttChecked))) {
      attPermContainer.style.display = 'block';
    } else {
      attPermContainer.style.display = 'none';
      if (isMulti && !attDeptChecked && !adminAttChecked) {
        document.querySelectorAll('.attendance-dept-cb').forEach(cb => cb.checked = false);
      }
    }
  }
}

function onDeptChecklistToggle(cb) {
  const gSlug = cb.dataset.group;
  const permCard = document.getElementById(gSlug);
  if (!permCard) return;

  const body = permCard.querySelector('.perm-group-body');
  const icon = permCard.querySelector('.drawer-toggle-icon');

  if (cb.checked) {
    permCard.style.display = 'block';
    if (body) body.style.display = 'grid';
    if (icon) icon.style.transform = 'rotate(180deg)';
    // Default newly selected department to View-Only across all its pages so it works immediately
    const existingChecked = permCard.querySelectorAll('.perm-view-cb:checked, .perm-edit-cb:checked').length;
    if (existingChecked === 0) {
      permCard.querySelectorAll('.perm-view-cb').forEach(v => {
        const row = v.closest('.perm-module-row');
        if (!row || row.style.display !== 'none') v.checked = true;
      });
    }
  } else {
    permCard.style.display = 'none';
    permCard.querySelectorAll('.perm-view-cb, .perm-edit-cb').forEach(x => x.checked = false);
    if (body) body.style.display = 'none';
    if (icon) icon.style.transform = 'rotate(0deg)';
  }

  syncGroupSelectAll(gSlug);
  syncMultiDeptUI();
}

function toggleAllMultiDepts(check) {
  document.querySelectorAll('.multi-dept-cb').forEach(cb => {
    if (cb.checked !== check) {
      cb.checked = check;
      onDeptChecklistToggle(cb);
    }
  });
  syncMultiDeptUI();
}

function syncGroupSelectAll(groupSlug) {
  const card = document.getElementById(groupSlug);
  if (!card) return;
  const groupSelectAll = card.querySelector('.group-select-all-cb');
  const isVisibleCb = cb => {
    const row = cb.closest('.perm-module-row');
    return !row || row.style.display !== 'none';
  };
  const allCbs = Array.from(card.querySelectorAll('.perm-view-cb, .perm-edit-cb')).filter(isVisibleCb);
  if (allCbs.length === 0) return;
  const viewChecked = Array.from(card.querySelectorAll('.perm-view-cb:checked')).filter(isVisibleCb).length;
  const editChecked = Array.from(card.querySelectorAll('.perm-edit-cb:checked')).filter(isVisibleCb).length;
  const checkedCbs = allCbs.filter(cb => cb.checked);
  if (groupSelectAll) groupSelectAll.checked = (allCbs.length === checkedCbs.length);

  const badge = card.querySelector('.drawer-status-badge');
  const body = card.querySelector('.perm-group-body');
  const isOpen = body && (body.style.display === 'grid' || body.style.display === 'flex');
  if (badge) {
    if (checkedCbs.length > 0) {
      badge.innerText = viewChecked + ' View · ' + editChecked + ' Edit';
      badge.style.background = '#dbeafe';
      badge.style.color = '#1e40af';
    } else {
      badge.innerText = isOpen ? 'Open' : 'Closed';
      badge.style.background = isOpen ? '#e0f2fe' : '#e2e8f0';
      badge.style.color = isOpen ? '#0369a1' : '#64748b';
    }
  }

  const pill = document.getElementById('dept-pill-' + groupSlug);
  if (pill) {
    const totalPages = Array.from(card.querySelectorAll('.perm-view-cb')).filter(isVisibleCb).length;
    if (checkedCbs.length > 0) {
      pill.innerText = viewChecked + ' View · ' + editChecked + ' Edit';
    } else {
      pill.innerText = totalPages + ' pages';
    }
  }
}

function onPermViewToggle(viewCb) {
  const modKey = viewCb.dataset.module;
  const editCb = document.querySelector(`.perm-edit-cb[data-module="${modKey}"]`);
  if (!viewCb.checked && editCb) {
    editCb.checked = false;
  }
  if (viewCb.dataset.group) {
    syncGroupSelectAll(viewCb.dataset.group);
  }
  if (modKey === 'admin_attendance') {
    syncMultiDeptUI();
  }
}

function onPermEditToggle(editCb) {
  const modKey = editCb.dataset.module;
  const viewCb = document.querySelector(`.perm-view-cb[data-module="${modKey}"]`);
  if (editCb.checked && viewCb) {
    viewCb.checked = true;
  }
  if (editCb.dataset.group) {
    syncGroupSelectAll(editCb.dataset.group);
  }
  if (modKey === 'admin_attendance') {
    syncMultiDeptUI();
  }
}

function toggleAllPerms(type, check) {
  const cards = document.querySelectorAll('.perm-group-card');
  cards.forEach(card => {
    if (card.style.display === 'none') return;
    const body = card.querySelector('.perm-group-body');
    const icon = card.querySelector('.drawer-toggle-icon');

    const isVisibleRow = cb => {
      const row = cb.closest('.perm-module-row');
      return !row || row.style.display !== 'none';
    };
    if (type === 'view') {
      card.querySelectorAll('.perm-view-cb').forEach(cb => {
        if (isVisibleRow(cb)) cb.checked = check;
      });
      if (check) {
        card.querySelectorAll('.perm-edit-cb').forEach(cb => {
          cb.checked = false;
        });
      }
      if (check && body) {
        body.style.display = 'grid';
        if (icon) icon.style.transform = 'rotate(180deg)';
      }
    } else if (type === 'edit') {
      card.querySelectorAll('.perm-edit-cb').forEach(cb => {
        if (isVisibleRow(cb)) cb.checked = check;
      });
      if (check) {
        card.querySelectorAll('.perm-view-cb').forEach(cb => {
          if (isVisibleRow(cb)) cb.checked = true;
        });
      }
      if (check && body) {
        body.style.display = 'grid';
        if (icon) icon.style.transform = 'rotate(180deg)';
      }
    } else if (type === 'all') {
      card.querySelectorAll('.perm-view-cb, .perm-edit-cb').forEach(cb => cb.checked = false);
      if (!check && body) {
        body.style.display = 'none';
        if (icon) icon.style.transform = 'rotate(0deg)';
      }
    }
    const groupSlug = card.id;
    if (groupSlug) syncGroupSelectAll(groupSlug);
  });
  syncMultiDeptUI();
}

function onUserPhoneInput(el) {
  const code = (document.getElementById('u-country-code').value || '').trim();
  if (code === '+91') {
    el.value = el.value.replace(/\D/g, '').slice(0, 10);
  }
}

function onUserCountryCodeInput() {
  const codeEl = document.getElementById('u-country-code');
  const phoneEl = document.getElementById('u-phone');
  if (!codeEl || !phoneEl) return;
  if (codeEl.value.trim() === '+91') {
    phoneEl.setAttribute('maxlength', '10');
    onUserPhoneInput(phoneEl);
  } else {
    phoneEl.removeAttribute('maxlength');
  }
}

function resetUserForm() {
  editingUserId = null;
  document.querySelector('#user-form-card .card-title').innerText = 'Create New User';
  document.getElementById('u-name').value = '';
  document.getElementById('u-username').value = '';
  document.getElementById('u-country-code').value = '+91';
  document.getElementById('u-phone').value = '';
  onUserCountryCodeInput();
  document.getElementById('u-role').value = '';
  document.getElementById('u-branch').value = '';
  document.getElementById('u-password').value = '';
  document.getElementById('u-password').placeholder = 'Set password';
  
  document.querySelectorAll('.perm-view-cb, .perm-edit-cb').forEach(cb => cb.checked = false);
  document.querySelectorAll('.group-select-all-cb').forEach(cb => cb.checked = false);
  document.querySelectorAll('.multi-dept-cb').forEach(cb => cb.checked = false);
  document.querySelectorAll('.multi-dept-card').forEach(c => c.classList.remove('is-selected'));
  document.querySelectorAll('.perm-group-card').forEach(card => {
    const body = card.querySelector('.perm-group-body');
    const icon = card.querySelector('.drawer-toggle-icon');
    if (body) body.style.display = 'none';
    if (icon) icon.style.transform = 'rotate(0deg)';
    const groupSlug = card.id;
    if (groupSlug) syncGroupSelectAll(groupSlug);
  });
  document.querySelectorAll('.visible-cashier-wrapper').forEach(wrap => {
      wrap.style.display = 'flex';
      const cb = wrap.querySelector('.visible-cashier-cb');
      if (cb) cb.checked = false;
  });
  document.querySelectorAll('.attendance-dept-cb').forEach(cb => cb.checked = false);
  
  toggleRoleFields('');
  document.getElementById('user-form-card').style.display = 'block';
  document.getElementById('user-form-card').scrollIntoView({ behavior: 'smooth' });
}

function toggleRoleFields(role) {
  const branchContainer = document.getElementById('branch-field-container');
  const multiDeptContainer = document.getElementById('multi-dept-checklist-container');
  const permContainer = document.getElementById('permissions-container');
  const permHeading = document.getElementById('permissions-heading');
  const visibilityContainer = document.getElementById('visible-cashiers-container');
  const attPermContainer = document.getElementById('attendance-permissions-container');
  
  if (role === 'CASHIER') {
    branchContainer.style.display = 'block';
    if(visibilityContainer) visibilityContainer.style.display = 'block';
  } else {
    branchContainer.style.display = 'none';
    if(visibilityContainer) {
        visibilityContainer.style.display = 'none';
        document.querySelectorAll('.visible-cashier-cb').forEach(cb => cb.checked = false);
    }
    document.getElementById('u-branch').value = '';
  }

  if (multiDeptContainer) {
    multiDeptContainer.style.display = (role === 'MULTI_USER') ? 'block' : 'none';
  }
  
  if (role === 'SUB_ADMIN' || role === 'MULTI_USER' || role === 'STOCK_MANAGER' || role === 'VAULT_HUB') {
    permContainer.style.display = 'block';
    if (permHeading) {
      permHeading.innerText = role === 'MULTI_USER'
        ? 'Step 2: Selected Department Pages (View / Edit)'
        : (role === 'SUB_ADMIN'
            ? 'Page Permissions (Sub-Admin)'
            : (role === 'STOCK_MANAGER' ? 'Stock Manager Page Permissions (View / Edit)' : 'Company Vault Page Permissions (View / Edit)'));
    }

    document.querySelectorAll('.perm-group-card').forEach(card => {
      if (role === 'STOCK_MANAGER') {
        card.style.display = (card.id === 'perm-group-stock-manager-panel') ? 'block' : 'none';
      } else if (role === 'VAULT_HUB') {
        card.style.display = (card.id === 'perm-group-company-vault-panel') ? 'block' : 'none';
      } else if (role === 'MULTI_USER') {
        const deptCb = document.getElementById('dept-cb-' + card.id);
        card.style.display = (deptCb && deptCb.checked) ? 'block' : 'none';
      } else {
        // SUB_ADMIN keeps all permission cards directly visible (original behavior)
        card.style.display = 'block';
      }
    });

    const vaultStandaloneHidden = [];
    document.querySelectorAll('.perm-module-row').forEach(row => {
      const mod = row.dataset.module || '';
      if (role === 'VAULT_HUB' && vaultStandaloneHidden.includes(mod)) {
        row.style.display = 'none';
        row.querySelectorAll('.perm-view-cb, .perm-edit-cb').forEach(cb => cb.checked = false);
      } else {
        row.style.display = 'flex';
      }
    });

    if (role === 'STOCK_MANAGER' && !editingUserId) {
      document.querySelectorAll('.perm-view-cb, .perm-edit-cb').forEach(cb => {
        const modKey = cb.dataset.module;
        cb.checked = Boolean(modKey && modKey.startsWith('stock_manager_'));
      });
      const smCard = document.getElementById('perm-group-stock-manager-panel');
      if (smCard) {
        const body = smCard.querySelector('.perm-group-body');
        const icon = smCard.querySelector('.drawer-toggle-icon');
        if (body) body.style.display = 'grid';
        if (icon) icon.style.transform = 'rotate(180deg)';
      }
      document.querySelectorAll('.group-select-all-cb').forEach(cb => {
        const groupSlug = cb.dataset.group;
        if (groupSlug) syncGroupSelectAll(groupSlug);
      });
    } else if (role === 'VAULT_HUB' && !editingUserId) {
      document.querySelectorAll('.perm-view-cb, .perm-edit-cb').forEach(cb => {
        const modKey = cb.dataset.module;
        cb.checked = Boolean(modKey && modKey.startsWith('vault_hub_') && !vaultStandaloneHidden.includes(modKey));
      });
      const vhCard = document.getElementById('perm-group-company-vault-panel');
      if (vhCard) {
        const body = vhCard.querySelector('.perm-group-body');
        const icon = vhCard.querySelector('.drawer-toggle-icon');
        if (body) body.style.display = 'grid';
        if (icon) icon.style.transform = 'rotate(180deg)';
      }
      document.querySelectorAll('.group-select-all-cb').forEach(cb => {
        const groupSlug = cb.dataset.group;
        if (groupSlug) syncGroupSelectAll(groupSlug);
      });
    }
    syncMultiDeptUI();
  } else {
    permContainer.style.display = 'none';
    document.querySelectorAll('.perm-group-card').forEach(card => {
      card.style.display = 'block';
    });
    if (attPermContainer) {
      if (role === 'ATTENDANCE') {
        attPermContainer.style.display = 'block';
      } else {
        attPermContainer.style.display = 'none';
        document.querySelectorAll('.attendance-dept-cb').forEach(cb => cb.checked = false);
      }
    }
  }
}

function toggleAllAttendanceDepts(checked) {
  document.querySelectorAll('.attendance-dept-cb').forEach(cb => cb.checked = checked);
}

function toggleAllVisibleCashiers(checked) {
  document.querySelectorAll('.visible-cashier-wrapper').forEach(wrap => {
    if (wrap.style.display !== 'none') {
      const cb = wrap.querySelector('.visible-cashier-cb');
      if (cb) cb.checked = checked;
    }
  });
}

function adminEditUser(user) {
  editingUserId = user.id;
  document.getElementById('user-form-card').style.display = 'block';
  document.querySelector('#user-form-card .card-title').innerText = 'Edit User';
  document.getElementById('u-name').value = user.name;
  document.getElementById('u-username').value = user.username || '';
  
  const rawUserPhone = (user.phone || '').trim();
  const phoneMatch = rawUserPhone.match(/^(\+\d{1,4})\s*(.*)$/);
  if (phoneMatch) {
    document.getElementById('u-country-code').value = phoneMatch[1];
    document.getElementById('u-phone').value = phoneMatch[2];
  } else {
    document.getElementById('u-country-code').value = '+91';
    document.getElementById('u-phone').value = rawUserPhone;
  }
  onUserCountryCodeInput();
  
  document.getElementById('u-role').value = user.role;
  document.getElementById('u-branch').value = user.branch || '';
  toggleRoleFields(user.role);
  
  // Set permissions if it's a SUB_ADMIN or STOCK_MANAGER or ATTENDANCE
  let perms = user.permissions || [];
  if (typeof perms === 'string') {
    try { perms = JSON.parse(perms) || []; } catch(e) { perms = []; }
  }
  const permsArr = Array.isArray(perms) ? perms : [];
  const normalizedPerms = permsArr.map(p => typeof p === 'string' ? p.toLowerCase().trim() : p);
  const isLegacyFullVaultHub = (String(user.role || '').toUpperCase() === 'VAULT_HUB' && normalizedPerms.length === 0);
  const hasGranular = normalizedPerms.some(p => typeof p === 'string' && (p.startsWith('view_') || p.startsWith('edit_')));

  document.querySelectorAll('.perm-view-cb').forEach(cb => {
    const row = cb.closest('.perm-module-row');
    if (row && row.style.display === 'none') {
      cb.checked = false;
      return;
    }
    const modKey = (cb.dataset.module || '').toLowerCase().trim();
    const val = (cb.value || '').toLowerCase().trim();
    const hasModPerm = (isLegacyFullVaultHub && modKey.startsWith('vault_hub_'))
      || normalizedPerms.includes(val) 
      || normalizedPerms.includes('view_' + modKey) 
      || normalizedPerms.includes('edit_' + modKey) 
      || normalizedPerms.includes('module_' + modKey)
      || normalizedPerms.includes(modKey)
      || normalizedPerms.includes('can_manage');
    cb.checked = hasModPerm;
  });
  document.querySelectorAll('.perm-edit-cb').forEach(cb => {
    const row = cb.closest('.perm-module-row');
    if (row && row.style.display === 'none') {
      cb.checked = false;
      return;
    }
    const modKey = (cb.dataset.module || '').toLowerCase().trim();
    const val = (cb.value || '').toLowerCase().trim();
    const hasModEdit = (isLegacyFullVaultHub && modKey.startsWith('vault_hub_'))
      || normalizedPerms.includes(val) 
      || normalizedPerms.includes('edit_' + modKey) 
      || normalizedPerms.includes('edit_module_' + modKey)
      || (!hasGranular && (normalizedPerms.includes(modKey) || normalizedPerms.includes('module_' + modKey)))
      || normalizedPerms.includes('can_manage');
    cb.checked = hasModEdit;
  });

  document.querySelectorAll('.group-select-all-cb').forEach(cb => {
    const groupSlug = cb.dataset.group;
    if (groupSlug) syncGroupSelectAll(groupSlug);
  });

  document.querySelectorAll('.attendance-dept-cb').forEach(cb => {
      const val = parseInt(cb.value);
      cb.checked = permsArr.includes(val) || permsArr.includes(cb.value) || permsArr.includes(val.toString());
  });
  const hasAnyAttDeptChecked = document.querySelectorAll('.attendance-dept-cb:checked').length > 0;

  // Auto-check selected departments in Step 1 & expand active drawer cards in Step 2
  const hasAdminAttChecked = Boolean(document.querySelector('#perm-group-admin-panel input[data-module="admin_attendance"]:checked'));
  document.querySelectorAll('.perm-group-card').forEach(card => {
    const checkedCount = card.querySelectorAll('.perm-view-cb:checked, .perm-edit-cb:checked').length;
    const isAttWithDepts = (card.id === 'perm-group-attendance-hr-panel' && hasAnyAttDeptChecked && !hasAdminAttChecked);
    const shouldSelect = checkedCount > 0 || isAttWithDepts;
    const deptCb = document.getElementById('dept-cb-' + card.id);
    if (deptCb) {
      deptCb.checked = (String(user.role || '').toUpperCase() === 'MULTI_USER') && shouldSelect;
    }
    const body = card.querySelector('.perm-group-body');
    const icon = card.querySelector('.drawer-toggle-icon');
    if (shouldSelect && body) {
      body.style.display = 'grid';
      if (icon) icon.style.transform = 'rotate(180deg)';
    } else if (body) {
      body.style.display = 'none';
      if (icon) icon.style.transform = 'rotate(0deg)';
    }
    const groupSlug = card.id;
    if (groupSlug) syncGroupSelectAll(groupSlug);
  });
  syncMultiDeptUI();

  // Set visible cashiers if it's a CASHIER
  let visCashiers = user.visible_cashiers || [];
  if (typeof visCashiers === 'string') {
    try {
      visCashiers = JSON.parse(visCashiers);
    } catch (e) {
      visCashiers = [];
    }
  }
  if (!Array.isArray(visCashiers)) {
    visCashiers = [];
  }
  const visInts = visCashiers.map(v => parseInt(v)).filter(v => !isNaN(v));

  document.querySelectorAll('.visible-cashier-wrapper').forEach(wrap => {
      const cb = wrap.querySelector('.visible-cashier-cb');
      if (!cb) return;
      const cbVal = parseInt(cb.value);
      if (cbVal === parseInt(user.id)) {
          wrap.style.display = 'none'; // hide themselves
          cb.checked = false;
      } else {
          wrap.style.display = 'flex';
          cb.checked = visInts.includes(cbVal);
      }
  });
  
  document.getElementById('u-password').value = ''; 
  document.getElementById('u-password').placeholder = '(Leave blank to keep current)';
  document.getElementById('user-form-card').scrollIntoView({ behavior: 'smooth' });
}

function adminSaveUser() {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Modifying users is disabled.', 'warning');
  }
  const perms = [];
  const selectedRole = document.getElementById('u-role').value;
  if (selectedRole === 'SUB_ADMIN' || selectedRole === 'MULTI_USER' || selectedRole === 'STOCK_MANAGER' || selectedRole === 'VAULT_HUB') {
    document.querySelectorAll('.perm-view-cb:checked').forEach(cb => {
      const card = cb.closest('.perm-group-card');
      const row = cb.closest('.perm-module-row');
      if ((card && card.style.display === 'none') || (row && row.style.display === 'none')) return;
      if (!perms.includes(cb.value)) perms.push(cb.value);
    });
    document.querySelectorAll('.perm-edit-cb:checked').forEach(cb => {
      const card = cb.closest('.perm-group-card');
      const row = cb.closest('.perm-module-row');
      if ((card && card.style.display === 'none') || (row && row.style.display === 'none')) return;
      if (!perms.includes(cb.value)) perms.push(cb.value);
    });
  }
  const attPermContainer = document.getElementById('attendance-permissions-container');
  if (!attPermContainer || attPermContainer.style.display !== 'none') {
    document.querySelectorAll('.attendance-dept-cb:checked').forEach(cb => {
      const v = parseInt(cb.value);
      if (!isNaN(v) && !perms.includes(v)) {
        perms.push(v);
      }
    });
  }

  const code = (document.getElementById('u-country-code').value || '').trim();
  const phone = (document.getElementById('u-phone').value || '').trim();
  const fullPhone = code ? (code + ' ' + phone) : phone;

  if (code === '+91') {
    const cleanDigits = phone.replace(/\D/g, '');
    const isLandline = /^0?79[\s\-]?[0-9]{6,8}$/.test(phone);
    if (!isLandline && cleanDigits.length !== 10) {
      Swal.fire('Invalid Phone', 'Phone number must be exactly 10 digits for +91', 'warning');
      return;
    }
  }

  const payload = {
    user_id: editingUserId,
    name: document.getElementById('u-name').value.trim(),
    username: (document.getElementById('u-username').value || '').trim(),
    phone: fullPhone,
    role: document.getElementById('u-role').value,
    branch: document.getElementById('u-branch').value,
    password: document.getElementById('u-password').value,
    permissions: perms,
    visible_cashiers: Array.from(document.querySelectorAll('.visible-cashier-cb:checked')).map(cb => parseInt(cb.value))
  };
  
  if (!payload.name || !payload.username || !payload.role || !payload.phone) {
    Swal.fire('Required', 'Name, User ID, Phone and Role are required', 'warning'); return;
  }
  if (payload.role === 'MULTI_USER' && perms.length === 0) {
    Swal.fire('Select Department', 'Please select at least one department and page permission for a Multi User.', 'warning'); return;
  }
  if (payload.role === 'CASHIER' && !payload.branch.trim()) {
    Swal.fire('Required', 'Assigned Branch is required for Cashier role', 'warning'); return;
  }
  if (!editingUserId && !payload.password) {
    Swal.fire('Required', 'Password is required for new users', 'warning'); return;
  }

  fetch(window.baseUrl + '/' + window.userSlug + '/users', {
    method: 'POST',
    headers: { 
        'Content-Type': 'application/json', 
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': window.csrfToken 
    },
    body: JSON.stringify(payload)
  }).then(async r => {
    const d = await r.json().catch(() => null);
    if (r.status === 419) throw new Error('Session expired. Please refresh the page.');
    if (!r.ok && r.status !== 422) throw new Error(d?.message || ('Server error: ' + r.status));
    return d || {};
  }).then(d => {
    if (d.success || (d.id && !d.errors)) { 
      Swal.fire('Success', d.message || 'Saved successfully', 'success');
      setTimeout(() => location.reload(), 800); 
    } else {
      let errorMsg = d.message || 'Error';
      if (d.errors) {
        errorMsg = Object.values(d.errors).flat().join('<br>');
      }
      Swal.fire({title: 'Error', html: errorMsg, icon: 'error'});
    }
  }).catch(e => {
    console.error('Save User Error:', e);
    Swal.fire('Error', e.message || 'A server error occurred while saving. Please try again.', 'error');
  });
}

function adminToggleUser(id) {
  if (window.isReadOnly) {
    const toggleEl = document.getElementById('status-toggle-' + id);
    if (toggleEl) toggleEl.checked = !toggleEl.checked;
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Modifying users is disabled.', 'warning');
  }
  const toggleEl = document.getElementById('status-toggle-' + id);

  fetch(window.baseUrl + '/' + window.userSlug + '/users/toggle', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': window.csrfToken
    },
    body: JSON.stringify({ user_id: id })
  }).then(async r => {
    const d = await r.json().catch(() => ({}));
    return { ok: r.ok, d };
  }).then(({ ok, d }) => {
    if (ok && d.success) {
      app.toast(d.message);
    } else {
      app.toast(d.message || 'Error', 'error');
      if (toggleEl) toggleEl.checked = !toggleEl.checked;
    }
  }).catch(err => {
    app.toast('Network error', 'error');
    if (toggleEl) toggleEl.checked = !toggleEl.checked;
  });
}

function adminDeleteUser(id) {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Modifying users is disabled.', 'warning');
  }
  Swal.fire({
    title: 'Are you sure?',
    text: "You won't be able to revert this!",
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#3085d6',
    cancelButtonColor: '#d33',
    confirmButtonText: 'Yes, delete user!'
  }).then((result) => {
    if (result.isConfirmed) {
      fetch(window.baseUrl + '/' + window.userSlug + '/users/' + id, {
        method: 'DELETE',
        headers: { 
          'X-CSRF-TOKEN': window.csrfToken,
          'Accept': 'application/json'
        }
      })
      .then(async r => {
        const data = await r.json().catch(() => ({}));
        return { status: r.status, data };
      })
      .then(res => {
        if (res.data.success) {
          Swal.fire('Deleted!', res.data.message || 'User deleted!', 'success');
          setTimeout(() => location.reload(), 800);
        } else {
          Swal.fire('Cannot Delete', res.data.message || 'Could not delete user.', 'error');
        }
      }).catch(err => {
        Swal.fire('Error!', 'An error occurred while deleting user.', 'error');
      });
    }
  });
}

function openNotifyModal(userId, userName) {
    Swal.fire({
        title: `Send Notification to ${userName}`,
        html: `
            <div style="text-align:left;">
                <label style="display:block; margin-bottom:5px; font-size:0.9rem;">Title</label>
                <input id="swal-notify-title" class="swal2-input" style="margin:0 0 15px 0; width:100%;" placeholder="Enter title">
                
                <label style="display:block; margin-bottom:5px; font-size:0.9rem;">Message</label>
                <textarea id="swal-notify-message" class="swal2-textarea" style="margin:0 0 15px 0; width:100%; height:100px;" placeholder="Enter message"></textarea>
                
                <label style="display:block; margin-bottom:5px; font-size:0.9rem;">Type</label>
                <select id="swal-notify-type" class="swal2-select" style="margin:0; width:100%;">
                    <option value="info">Info (Blue)</option>
                    <option value="warning">Warning (Yellow)</option>
                    <option value="success">Success (Green)</option>
                    <option value="danger">Danger (Red)</option>
                </select>
            </div>
        `,
        focusConfirm: false,
        showCancelButton: true,
        confirmButtonText: 'Send Notification',
        preConfirm: () => {
            const title = document.getElementById('swal-notify-title').value;
            const message = document.getElementById('swal-notify-message').value;
            const type = document.getElementById('swal-notify-type').value;
            if (!title || !message) {
                Swal.showValidationMessage('Title and message are required');
                return false;
            }
            return { title, message, type };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            const segments = window.location.pathname.split('/').filter(s => s && s !== 'penta-pure' && s !== 'public');
            let currentSlug = segments.length > 0 ? segments[0] : (window.userSlug || 'admin');
            fetch(app.getBaseUrl() + '/' + currentSlug + '/admin/notifications/send', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                body: JSON.stringify({
                    user_id: userId,
                    title: result.value.title,
                    message: result.value.message,
                    type: result.value.type
                })
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    Swal.fire('Sent!', d.message, 'success');
                } else {
                    Swal.fire('Error', d.message || 'Error', 'error');
                }
            });
        }
    });
}

window.allBranchesList = @json($pageData['branches'] ?? []);

function openRenameBranchModal(currentBranch = '') {
  if (window.isReadOnly) {
    return Swal.fire('View-Only Mode', 'You have View-Only permission. Modifying branches is disabled.', 'warning');
  }
  
  const branches = window.allBranchesList || [];
  let branchSelectHtml = '';
  if (currentBranch) {
    branchSelectHtml = `
      <div style="margin-bottom:12px;">
        <label style="display:block; font-weight:600; font-size:0.85rem; margin-bottom:4px; color:#334155;">Branch to Rename</label>
        <input id="swal-old-branch" class="swal2-input" value="${currentBranch.replace(/"/g, '&quot;')}" readonly style="margin:0; width:100%; background:#f1f5f9; cursor:not-allowed;">
      </div>
    `;
  } else {
    let options = '<option value="">-- Select Existing Branch --</option>';
    branches.forEach(b => {
      options += `<option value="${b.replace(/"/g, '&quot;')}">${b}</option>`;
    });
    branchSelectHtml = `
      <div style="margin-bottom:12px;">
        <label style="display:block; font-weight:600; font-size:0.85rem; margin-bottom:4px; color:#334155;">Select Branch to Rename</label>
        <select id="swal-old-branch" class="swal2-select" style="margin:0; width:100%; display:block; padding:0.6rem; border:1px solid #d1d5db; border-radius:6px;">${options}</select>
      </div>
    `;
  }

  Swal.fire({
    title: '🏢 Edit / Rename Branch',
    html: `
      <div style="text-align:left; font-size:0.9rem;">
        ${branchSelectHtml}
        <div style="margin-bottom:8px;">
          <label style="display:block; font-weight:600; font-size:0.85rem; margin-bottom:4px; color:#334155;">New Branch Name <span style="color:#dc2626;">*</span></label>
          <input id="swal-new-branch" class="swal2-input" placeholder="e.g. Main Factory Unit 1" value="${currentBranch ? currentBranch.replace(/"/g, '&quot;') : ''}" style="margin:0; width:100%;">
        </div>
        <div style="font-size:0.78rem; color:#64748b; margin-top:6px; line-height:1.4;">
          ⚠️ Renaming this branch will automatically update all Cashier profiles assigned to it and all associated past and present transactions.
        </div>
      </div>
    `,
    showCancelButton: true,
    confirmButtonText: 'Rename Branch',
    confirmButtonColor: '#f59e0b',
    cancelButtonText: 'Cancel',
    preConfirm: () => {
      const oldBranch = (document.getElementById('swal-old-branch').value || '').trim();
      const newBranch = (document.getElementById('swal-new-branch').value || '').trim();
      if (!oldBranch) {
        Swal.showValidationMessage('Please select the branch you wish to rename.');
        return false;
      }
      if (!newBranch) {
        Swal.showValidationMessage('Please enter the new branch name.');
        return false;
      }
      if (oldBranch.toLowerCase() === newBranch.toLowerCase()) {
        Swal.showValidationMessage('The new branch name must be different from the current name.');
        return false;
      }
      return { old_branch: oldBranch, new_branch: newBranch };
    }
  }).then((res) => {
    if (res.isConfirmed && res.value) {
      Swal.fire({ title: 'Updating Branch...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
      fetch(window.baseUrl + '/' + window.userSlug + '/branches/rename', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': window.csrfToken
        },
        body: JSON.stringify(res.value)
      })
      .then(async r => {
        const d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(d.message || 'Server error: ' + r.status);
        return d;
      })
      .then(d => {
        if (d.success) {
          Swal.fire('Branch Updated!', d.message || 'Branch successfully renamed.', 'success')
            .then(() => location.reload());
        } else {
          Swal.fire('Error', d.message || 'Could not rename branch.', 'error');
        }
      })
      .catch(err => {
        Swal.fire('Error', err.message || 'An error occurred while updating the branch.', 'error');
      });
    }
  });
}

function filterUsersTable() {
  const input = document.getElementById('userSearchInput');
  const clearBtn = document.getElementById('userSearchClear');
  const badge = document.getElementById('userCountBadge');
  const query = (input ? input.value : '').trim().toLowerCase();

  if (clearBtn) {
    clearBtn.style.display = query.length > 0 ? 'inline-block' : 'none';
  }

  const rows = document.querySelectorAll('.user-table-row');
  let visibleCount = 0;
  const noMatchRow = document.getElementById('user-no-match-row');

  rows.forEach(row => {
    if (!query) {
      row.style.display = '';
      visibleCount++;
      return;
    }
    const name = row.getAttribute('data-name') || '';
    const username = row.getAttribute('data-username') || '';
    const phone = row.getAttribute('data-phone') || '';
    const email = row.getAttribute('data-email') || '';
    const role = row.getAttribute('data-role') || '';
    const branch = row.getAttribute('data-branch') || '';
    const fullText = (row.textContent || '').toLowerCase();

    const matches = name.includes(query) ||
                    username.includes(query) ||
                    phone.includes(query) ||
                    email.includes(query) ||
                    role.includes(query) ||
                    branch.includes(query) ||
                    fullText.includes(query);

    if (matches) {
      row.style.display = '';
      visibleCount++;
    } else {
      row.style.display = 'none';
    }
  });

  if (noMatchRow) {
    const showNoMatch = (visibleCount === 0 && rows.length > 0);
    noMatchRow.style.display = showNoMatch ? '' : 'none';
    noMatchRow.hidden = !showNoMatch;
    noMatchRow.classList.toggle('is-hidden-empty-row', !showNoMatch);
    const keywordSpan = document.getElementById('userSearchKeyword');
    if (keywordSpan) keywordSpan.textContent = query;
  }

  if (badge) {
    if (!query) {
      badge.textContent = `Total: ${rows.length} users`;
    } else {
      badge.textContent = `Showing ${visibleCount} of ${rows.length} users`;
    }
  }
}

function clearUserSearch() {
  const input = document.getElementById('userSearchInput');
  if (input) {
    input.value = '';
    const url = new URL(window.location.href);
    if (url.searchParams.has('search')) {
      url.searchParams.delete('search');
      window.location.href = url.pathname + (url.search ? url.search : '');
      return;
    }
    filterUsersTable();
    input.focus();
  }
}
</script>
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
.white-orange-card span:not(.required-star) {
    color: #333333 !important;
}
.required-star {
    color: #dc2626 !important;
    font-weight: 700 !important;
}
</style>
