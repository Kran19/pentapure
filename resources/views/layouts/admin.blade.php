<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="base-url" content="{{ url(request()->segment(1) . '/') }}">
  <script>
    window.csrfToken = '{{ csrf_token() }}';
    window.baseUrl = '{{ url('') }}';
    if (window.location.protocol === 'https:' && window.baseUrl.startsWith('http://')) {
      window.baseUrl = 'https://' + window.baseUrl.slice(7);
    }
    window.userSlug = '{{ (request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1)) ?? 'admin' }}';
    window.isReadOnly = {{ !empty($isReadOnly) ? 'true' : 'false' }};
  </script>
  <title>PPF Factory Operations - Admin</title>
  <link rel="icon" type="image/png" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="shortcut icon" type="image/png" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="apple-touch-icon" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
  <script src="{{ asset('js/admin-sidebar.js') }}?v={{ filemtime(public_path('js/admin-sidebar.js')) }}" defer></script>
  <link rel="stylesheet" href="{{ asset('css/tabulator-custom.css') }}">
  <!-- Cropper.js -->
  <link rel="stylesheet" href="{{ asset('vendor/cropperjs/cropper.min.css') }}">
  <script src="{{ asset('vendor/cropperjs/cropper.min.js') }}"></script>
  <script src="{{ asset('js/image-cropper.js') }}?v={{ filemtime(public_path('js/image-cropper.js')) }}"></script>
  <!-- SweetAlert2 -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  
  <script>
    // UX - Maintain Scroll Position Across Reloads
    window.addEventListener('beforeunload', function() {
        sessionStorage.setItem('scroll_pos_' + window.location.pathname, window.scrollY);
    });
    document.addEventListener('DOMContentLoaded', function() {
        let scrollPos = sessionStorage.getItem('scroll_pos_' + window.location.pathname);
        if (scrollPos) {
            window.scrollTo(0, parseInt(scrollPos));
        }
    });
    // Prevent mouse scroll wheel from changing number input values globally
    document.addEventListener('wheel', function(e) {
        if (document.activeElement && document.activeElement.type === 'number') {
            document.activeElement.blur();
        }
    }, { passive: false });
  </script>
  <!-- Select2 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
  <script>
    if (localStorage.getItem('theme') === 'dark') {
      document.documentElement.classList.add('dark-mode');
    }
  </script>
  <style>
    /* Inline critical styles for Multi-User / Sub-Admin Panel-Wise Dropdown Boxes (resilient even if external CSS is cached) */
    .admin-sidebar .sidebar-panel-group {
      display: flex;
      flex-direction: column;
      margin-bottom: 0.48rem;
    }
    .admin-sidebar button.sidebar-panel-header {
      -webkit-appearance: none;
      appearance: none;
      box-sizing: border-box;
      outline: none;
      width: 100%;
      min-height: 40px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding: 0.58rem 0.72rem;
      margin: 0;
      border-radius: 10px;
      border: 1.5px solid #DFCFA8;
      border-left: 4px solid #D88A00;
      background: #FFFFFF;
      color: var(--dark-brand, #2B241C);
      font-family: inherit;
      font-size: 0.76rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.45px;
      line-height: 1.25;
      cursor: pointer;
      text-align: left;
      transition: all 0.2s ease;
      box-shadow: 0 2px 6px rgba(43, 36, 28, 0.06);
    }
    .admin-sidebar button.sidebar-panel-header:hover {
      background: #FFF6DC;
      border-color: #F4B400;
      border-left-color: #B45309;
    }
    .admin-sidebar button.sidebar-panel-header.is-open {
      background: linear-gradient(90deg, #FFF3CC 0%, #FFE69C 100%);
      border-color: #E2A100;
      border-left-color: #9A5800;
      color: #2B241C;
      box-shadow: 0 2px 8px rgba(244, 180, 0, 0.2);
    }
    .admin-sidebar button.sidebar-panel-header.is-active-panel {
      background: linear-gradient(90deg, #FDE68A 0%, #FCD34D 100%);
      border-color: #D97706;
      border-left-color: #92400E;
      color: #1F1912;
      box-shadow: 0 3px 10px rgba(217, 119, 6, 0.24);
    }
    html.dark-mode .admin-sidebar button.sidebar-panel-header {
      background: #1E293B;
      border-color: #334155;
      border-left-color: #F4B400;
      color: #F8FAFC;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.25);
    }
    html.dark-mode .admin-sidebar button.sidebar-panel-header:hover {
      background: #283548;
      border-color: #F4B400;
    }
    html.dark-mode .admin-sidebar button.sidebar-panel-header.is-open {
      background: rgba(244, 180, 0, 0.16);
      border-color: #F4B400;
      border-left-color: #FFD76A;
      color: #FFD76A;
    }
    html.dark-mode .admin-sidebar button.sidebar-panel-header.is-active-panel {
      background: rgba(244, 180, 0, 0.24);
      border-color: #FFD76A;
      border-left-color: #F4B400;
      color: #FEF08A;
    }
    .admin-sidebar .sidebar-panel-title-wrap {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      min-width: 0;
      flex: 1;
    }
    .admin-sidebar .sidebar-panel-icon {
      flex-shrink: 0;
      font-size: 0.92rem;
      line-height: 1;
    }
    .admin-sidebar .sidebar-panel-name {
      white-space: normal;
      line-height: 1.25;
      overflow-wrap: break-word;
      color: inherit;
    }
    .admin-sidebar .sidebar-panel-header-right {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      flex-shrink: 0;
      white-space: nowrap;
      margin-left: auto;
    }
    .admin-sidebar .sidebar-panel-header .sidebar-badge {
      margin-left: 0;
    }
    .admin-sidebar .sidebar-panel-arrow {
      width: 15px;
      height: 15px;
      min-width: 15px;
      max-width: 15px;
      max-height: 15px;
      flex-shrink: 0;
      display: block;
      transition: transform 0.25s ease;
    }
    .admin-sidebar button.sidebar-panel-header.is-open .sidebar-panel-arrow {
      transform: rotate(180deg);
    }
    .admin-sidebar .sidebar-panel-menu {
      margin: 4px 2px 2px 8px;
      padding: 4px 0 4px 8px;
      border-left: 2px solid #E2CE9D;
    }
    html.dark-mode .admin-sidebar .sidebar-panel-menu {
      border-left-color: #475569;
    }
    .admin-sidebar .sidebar-panel-menu .nav-item {
      padding: 0.56rem 0.78rem;
      font-size: 0.88rem;
      border-radius: 9px;
      margin-bottom: 2px;
      border-left: 3px solid transparent;
    }
    .admin-sidebar .sidebar-panel-menu .nav-item.is-sub-active {
      background: rgba(244, 180, 0, 0.16);
      color: var(--dark-brand, #2B241C) !important;
      font-weight: 700;
      border-left: 3px solid #D97706;
    }
    .admin-sidebar .sidebar-panel-menu .nav-item.active {
      background: linear-gradient(90deg, #F4B400 0%, #FFD76A 100%) !important;
      color: #1F1912 !important;
      font-weight: 700 !important;
      border-left: 4px solid #92400E !important;
      box-shadow: 0 2px 8px rgba(217, 119, 6, 0.26) !important;
    }
    html.dark-mode .admin-sidebar .sidebar-panel-menu .nav-item.is-sub-active {
      background: rgba(244, 180, 0, 0.14);
      color: #FEF08A !important;
      border-left-color: #F4B400;
    }
    html.dark-mode .admin-sidebar .sidebar-panel-menu .nav-item.active {
      background: linear-gradient(90deg, #F4B400 0%, #FFD76A 100%) !important;
      color: #111827 !important;
      font-weight: 700 !important;
      border-left: 4px solid #FFFBEB !important;
    }
    @media (max-width: 768px) {
      body.admin-mode .admin-sidebar .sidebar-panel-group {
        margin: 0 10px 6px;
      }
      body.admin-mode .admin-sidebar button.sidebar-panel-header {
        padding: 10px 12px !important;
        min-height: 42px;
        font-size: 0.78rem !important;
      }
      body.admin-mode .admin-sidebar .sidebar-panel-menu {
        margin: 4px 0 4px 8px;
        padding: 2px 0 2px 8px;
      }
      body.admin-mode .admin-sidebar .sidebar-panel-menu .nav-item {
        width: 100% !important;
        margin: 0 0 2px 0 !important;
        padding: 9px 12px !important;
        min-height: 40px;
        font-size: 0.84rem !important;
      }
    }
  </style>
</head>
<body class="admin-mode {{ !empty($isReadOnly) ? 'is-read-only' : '' }}">
  <div id="toast-container"></div>

  <div id="modal-overlay" class="modal-overlay" onclick="if(event.target.id==='modal-overlay') app.closeModal()">
    <div class="modal-content" id="modal-content"></div>
  </div>

  <div class="app-container" id="app-root">
    <div id="main-app" style="width:100%;height:100%;display:flex;flex-direction:column;">
      <div id="admin-panel" class="admin-layout-wrapper">

        <div id="admin-hamburger" class="admin-hamburger" role="button" tabindex="0" aria-label="Open menu"
          aria-controls="admin-sidebar" aria-expanded="false" onclick="openAdminSidebar()">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="3" y1="12" x2="21" y2="12"></line>
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <line x1="3" y1="18" x2="21" y2="18"></line>
          </svg>
        </div>

        @php
          $headerUser = $authUser ?? session('auth_user') ?? (auth()->user() ? auth()->user()->toArray() : null);
          $userName = $headerUser['name'] ?? 'User';
          $rawRole = $headerUser['role'] ?? ($role ?? 'ADMIN');
          $roleLabel = match(strtoupper(trim($rawRole))) {
              'ADMIN' => 'ADMIN',
              'SUB_ADMIN', 'SUBADMIN' => 'SUB ADMIN',
              'MULTI_USER', 'MULTIUSER' => 'MULTI USER',
              'STOCK_MANAGER', 'STOCK MANAGEMENT' => 'STOCK MANAGER',
              'CASHIER', 'FINANCE' => 'CASHIER',
              'SALES' => 'SALES',
              'DISPATCH' => 'DISPATCH',
              'ATTENDANCE' => 'ATTENDANCE',
              'VAULT_HUB', 'VAULTHUB' => 'VAULT HUB',
              default => str_replace('_', ' ', strtoupper($rawRole)),
          };

          $pathSegments = explode('/', trim(request()->path(), '/'));
          if (strtolower($pathSegments[0] ?? '') === 'public') {
              array_shift($pathSegments);
          }
          $activeSlug = ($pathSegments[0] ?? '') ?: (session('auth_user.login_slug') ?? 'admin');
          $activeSeg2 = strtolower($pathSegments[1] ?? '');
          $activeSeg3 = strtolower($pathSegments[2] ?? '');
          $seg = $activeSeg2 ?: 'dashboard';

          $role = $authUser['role'] ?? session('auth_user')['role'] ?? 'ADMIN';
          $rawSidebarPerms = $authUser['permissions'] ?? session('auth_user')['permissions'] ?? null;
          $permsUnconfigured = ($rawSidebarPerms === null);
          $perms = $rawSidebarPerms ?? [];
          if (is_string($perms)) {
            $perms = json_decode($perms, true) ?: [];
          }
          if (!is_array($perms)) {
            $perms = [];
          }

          $normSidebarPerms = array_map(fn($p) => is_string($p) ? strtolower(trim($p)) : $p, $perms);
          $can = function($m) use ($role, $normSidebarPerms, $permsUnconfigured) {
              $m = strtolower(trim((string) $m));
              if ($role === 'ADMIN') return true;
              if (in_array('can_manage', $normSidebarPerms, true)) return true;
              if (in_array($m, $normSidebarPerms, true) || in_array('view_' . $m, $normSidebarPerms, true) || in_array('edit_' . $m, $normSidebarPerms, true) || in_array('module_' . $m, $normSidebarPerms, true)) {
                  return true;
              }
              $hasGranular = false;
              foreach ($normSidebarPerms as $p) {
                  if (is_string($p) && (str_starts_with($p, 'view_') || str_starts_with($p, 'edit_'))) {
                      $hasGranular = true;
                      break;
                  }
              }
              if (!$hasGranular && str_starts_with($m, 'attendance_')) {
                  foreach ($normSidebarPerms as $p) {
                      if (is_numeric($p) && (int)$p > 0) return true;
                  }
              }
              if ($role === 'STOCK_MANAGER' && $permsUnconfigured && str_starts_with($m, 'stock_manager_') && empty($normSidebarPerms)) return true;
              return false;
          };

          $headerNotifUrl = null;
          if ($role === 'ADMIN' || $can('admin_notifications')) {
              $headerNotifUrl = url($activeSlug . '/notifications');
          } elseif (in_array($role, ['SUB_ADMIN', 'MULTI_USER'], true) && $can('admin_company_vault')) {
              $headerNotifUrl = url($activeSlug . '/vault-hub/notifications');
          }
        @endphp

        <div id="admin-mobile-header" class="admin-mobile-header" style="justify-content:space-between; padding:0.4rem 1rem 0.4rem 52px;">
          <div class="user-info" style="display:flex; flex-direction:column; gap:2px; text-align:left;">
            <span class="user-name" style="font-size:0.92rem; font-weight:700; color:var(--text-main); line-height:1.2;">{{ $userName }}</span>
            <div style="display:flex; align-items:center; gap:4px; flex-wrap:wrap;">
              <span class="role-badge" style="font-size:0.65rem; background:var(--primary); color:#000000; font-weight:700; padding:2px 7px; border-radius:20px; text-transform:uppercase; letter-spacing:0.5px; width:fit-content; line-height:1.2;">{{ $roleLabel }}</span>
              @php
                $mobileHeaderBranch = $sessUser['branch'] ?? ($authUser['branch'] ?? null);
                if (empty($mobileHeaderBranch) && isset($sessUser['id'])) {
                  $dbUser = \App\Models\User::find($sessUser['id']);
                  $mobileHeaderBranch = $dbUser?->branch;
                }
              @endphp
              @if(!empty($mobileHeaderBranch))
                <span class="branch-badge" style="font-size:0.62rem; background:rgba(245,158,11,0.15); color:#d97706; border:1px solid rgba(245,158,11,0.3); font-weight:700; padding:1px 6px; border-radius:12px; letter-spacing:0.3px;">
                  📍 {{ strtoupper($mobileHeaderBranch) }}
                </span>
              @endif
              @php
                $mobilePerms = $headerUser['permissions'] ?? ($authUser['permissions'] ?? ($sessUser['permissions'] ?? []));
                if (is_string($mobilePerms)) {
                  $mobilePerms = json_decode($mobilePerms, true) ?: [];
                }
                $mobileDeptIds = is_array($mobilePerms) ? array_values(array_filter($mobilePerms, fn($p) => is_numeric($p))) : [];
                $mobileDeptNames = !empty($mobileDeptIds) ? \App\Models\Department::whereIn('id', $mobileDeptIds)->pluck('name')->toArray() : [];
              @endphp
              @if(!empty($mobileDeptNames))
                <span class="dept-badge" title="Assigned Departments: {{ implode(', ', $mobileDeptNames) }}" style="font-size:0.62rem; background:rgba(16,185,129,0.15); color:#059669; border:1px solid rgba(16,185,129,0.3); font-weight:700; padding:1px 6px; border-radius:12px; letter-spacing:0.3px; display:inline-flex; align-items:center; gap:3px;">
                  🏢 {{ count($mobileDeptNames) > 2 ? count($mobileDeptNames) . ' Depts' : implode(', ', $mobileDeptNames) }}
                </span>
              @endif
            </div>
          </div>
          @if($headerNotifUrl)
          <a href="{{ $headerNotifUrl }}" id="notif-bell-container" style="position:relative; cursor:pointer; color:inherit; text-decoration:none; display:flex; align-items:center;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
              <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
            </svg>
            <span id="notif-badge" style="position:absolute; top:-5px; right:-5px; background:var(--danger); color:white; font-size:10px; padding:2px 5px; border-radius:10px; {{ ($sidebarUnreadNotifCount ?? 0) > 0 ? '' : 'display:none;' }} min-width:16px; text-align:center;">{{ $sidebarUnreadNotifCount ?? 0 }}</span>
          </a>
          @endif
        </div>

        <!-- Sidebar -->
        <div id="admin-sidebar" class="admin-sidebar">
          <div style="text-align:center;padding:1rem 1rem 0.5rem;">
            <img src="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}" alt="Logo"
              style="width:80px;object-fit:contain;margin-bottom:0.5rem;">
          </div>
          <div style="padding:0 1rem 1rem;font-size:1.3rem;font-weight:bold;color:var(--dark-brand);
            border-bottom:1px solid var(--glass-border);display:flex;justify-content:space-between;align-items:center;">
            <div>{{ ($role === 'STOCK_MANAGER') ? 'Stock' : 'Admin' }}<span style="color:var(--primary-light)">{{ ($role === 'STOCK_MANAGER') ? 'Manager' : 'Panel' }}</span></div>
            <svg class="admin-close-btn" width="24" height="24" viewBox="0 0 24 24" fill="none"
              stroke="currentColor" stroke-width="2" role="button" aria-label="Close menu"
              onclick="closeAdminSidebar()">
              <line x1="18" y1="6" x2="6" y2="18"></line>
              <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
          </div>

          {{-- Admin Panel Links --}}
          @if($role === 'STOCK_MANAGER')
            {{-- Core Stock Manager Pages (Only shown if permitted) --}}
            @if($can('stock_manager_home'))
            <a href="{{ url(request()->segment(1) . '/home') }}" class="nav-item {{ $seg=='home' || $seg=='dashboard'?'active':'' }}">
              Stock Manager Home
            </a>
            @endif
            @if($can('stock_manager_action'))
            <a href="{{ url(request()->segment(1) . '/action') }}" class="nav-item {{ $seg=='action'?'active':'' }}">
              Stock Action
            </a>
            @endif
            @if($can('stock_manager_stock'))
            <a href="{{ url(request()->segment(1) . '/stock') }}" class="nav-item {{ $seg=='stock'?'active':'' }}">
              <span>Live Stock View</span>
              @if(($sidebarLowStockCount ?? 0) > 0)
                <span class="sidebar-badge badge-warning" title="{{ $sidebarLowStockCount }} low stock alert(s)">{{ $sidebarLowStockCount }}</span>
              @endif
            </a>
            @endif
            @if($can('stock_manager_po'))
            <a href="{{ url(request()->segment(1) . '/po') }}" class="nav-item {{ $seg=='po'?'active':'' }}">
              <span>Purchase Orders</span>
              @if(($sidebarPendingPoCount ?? 0) > 0)
                <span class="sidebar-badge badge-danger" title="{{ $sidebarPendingPoCount }} pending purchase order(s)">{{ $sidebarPendingPoCount }}</span>
              @endif
            </a>
            @endif
            @if($can('stock_manager_history'))
            <a href="{{ url(request()->segment(1) . '/history') }}" class="nav-item {{ $seg=='history'?'active':'' }}">
              Stock Manager History
            </a>
            @endif
            @if($can('stock_manager_products'))
            <a href="{{ url(request()->segment(1) . '/products') }}" class="nav-item {{ $seg=='products'?'active':'' }}">
              Products Master
            </a>
            @endif
            @if($can('stock_manager_grades'))
            <a href="{{ url(request()->segment(1) . '/grades') }}" class="nav-item {{ $seg=='grades'?'active':'' }}">
              Grades Master
            </a>
            @endif
            @if($can('stock_manager_locations'))
            <a href="{{ url(request()->segment(1) . '/locations') }}" class="nav-item {{ $seg=='locations'?'active':'' }}">
              Storage Location
            </a>
            @endif
            <a href="{{ url(request()->segment(1) . '/profile') }}" class="nav-item {{ $seg=='profile'?'active':'' }}">
              Profile
            </a>

            {{-- Optional Additional Modules if explicitly granted by Admin --}}
            @if($can('admin_users'))
            <a href="{{ url(request()->segment(1) . '/users') }}" class="nav-item {{ $seg=='users'?'active':'' }}">
              Users &amp; Hierarchy
            </a>
            @endif
            @if($can('admin_stock'))
            <a href="{{ url(request()->segment(1) . '/admin/stock') }}" class="nav-item {{ request()->segment(2)=='admin' && request()->segment(3)=='stock' ? 'active' : '' }}">
              <span>Admin Live Stock</span>
              @if(($sidebarLowStockCount ?? 0) > 0)
                <span class="sidebar-badge badge-warning" title="{{ $sidebarLowStockCount }} low stock alert(s)">{{ $sidebarLowStockCount }}</span>
              @endif
            </a>
            @endif
            @if($can('admin_dispatch_activity'))
            <a href="{{ url(request()->segment(1) . '/dispatch-activity') }}" class="nav-item {{ $seg=='dispatch-activity'?'active':'' }}">
              <span>Dispatch Overview</span>
              @if(($sidebarPendingDispatchCount ?? 0) > 0)
                <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingDispatchCount }} pending dispatch order(s)">{{ $sidebarPendingDispatchCount }}</span>
              @endif
            </a>
            @endif
            @if($can('admin_cashier_overview'))
            <a href="{{ url(request()->segment(1) . '/cashier-overview') }}" class="nav-item {{ $seg=='cashier-overview'?'active':'' }}">
              Cashier Overview
            </a>
            @endif

          @elseif(in_array($role, ['SUB_ADMIN', 'MULTI_USER']))
            @php
              $hasAdminPanel = $can('admin_dashboard') || $can('admin_users') || $can('admin_products') || 
                               $can('admin_stock') || $can('admin_po') || $can('admin_logs') || 
                               $can('admin_grades') || $can('admin_locations') || $can('admin_dispatch_activity') || 
                               $can('admin_cashier_overview') || $can('admin_company_vault') || $can('admin_attendance') ||
                               $can('admin_notifications');

              $hasVaultHubPanel = $can('vault_hub_home') || $can('vault_hub_certificates') || $can('vault_hub_insurance') ||
                                  $can('vault_hub_other_documents') || $can('vault_hub_documents');

              $hasCashierPanel = $can('cashier_action') || $can('cashier_ledger');

              $hasSalesPanel = $can('sales_home') || $can('sales_action') || $can('sales_history');

              $hasDispatchPanel = $can('dispatch_home') || $can('dispatch_action') || $can('dispatch_history') || $can('dispatch_report');

              $hasStockManagerPanel = $can('stock_manager_home') || $can('stock_manager_action') || $can('stock_manager_stock') || 
                                     $can('stock_manager_po') || $can('stock_manager_history') || $can('stock_manager_products') || 
                                     $can('stock_manager_grades') || $can('stock_manager_locations');

              $hasAttendancePanel = $can('attendance_dashboard') || $can('attendance_departments') || $can('attendance_workers') || 
                                    $can('attendance_daily') || $can('attendance_reports');

              $subSeg2 = $activeSeg2;
              $subSeg3 = $activeSeg3;

              $isSubStockMgmtActive = ($can('admin_stock') || $can('admin_products') || $can('admin_grades') || $can('admin_locations'))
                  && in_array($activeSeg2, ['stock', 'product', 'products', 'grades', 'locations'], true)
                  && (
                      (in_array($activeSeg2, ['stock', 'product'], true) && $can('admin_stock'))
                      || ($activeSeg2 === 'products' && $can('admin_products'))
                      || ($activeSeg2 === 'grades' && $can('admin_grades'))
                      || ($activeSeg2 === 'locations' && $can('admin_locations'))
                  );

              $isStockManagerPanelActive = $hasStockManagerPanel && (
                  ($can('stock_manager_home') && ((in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && in_array($subSeg3, ['home', 'dashboard', ''], true)) || $activeSeg2 === 'home'))
                  || ($can('stock_manager_action') && ((in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && in_array($subSeg3, ['action', 'outward'], true)) || in_array($activeSeg2, ['action', 'outward'], true)))
                  || ($can('stock_manager_stock') && ((in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && in_array($subSeg3, ['stock', 'product', 'live'], true)) || (in_array($activeSeg2, ['stock', 'product'], true) && !$can('admin_stock'))))
                  || ($can('stock_manager_po') && ((in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && $subSeg3 === 'po') || ($activeSeg2 === 'po' && !$can('admin_po'))))
                  || ($can('stock_manager_history') && ((in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && in_array($subSeg3, ['history', 'note'], true)) || ($activeSeg2 === 'history' && !in_array($subSeg3, ['dispatch', 'cashier', 'sales', 'attendance', 'all-sheets'], true))))
                  || ($can('stock_manager_products') && ((in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && $subSeg3 === 'products') || ($activeSeg2 === 'products' && !$can('admin_products'))))
                  || ($can('stock_manager_grades') && ((in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && $subSeg3 === 'grades') || ($activeSeg2 === 'grades' && !$can('admin_grades'))))
                  || ($can('stock_manager_locations') && ((in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && $subSeg3 === 'locations') || ($activeSeg2 === 'locations' && !$can('admin_locations'))))
              );

              $isSubVaultMgmtActive = $can('admin_company_vault') && (in_array($activeSeg2, ['vault-management', 'company-vault'], true) || $activeSeg2 === 'vault-hub');
              $isSubAttActive = $can('admin_attendance') && $activeSeg2 === 'attendance';

              $isAdminPanelActive = $hasAdminPanel && (
                  ($can('admin_dashboard') && (in_array($activeSeg2, ['dashboard', ''], true) || ($activeSeg2 === 'home' && !$can('stock_manager_home'))))
                  || ($can('admin_users') && $activeSeg2 === 'users')
                  || $isSubStockMgmtActive
                  || ($can('admin_po') && $activeSeg2 === 'po')
                  || ($can('admin_logs') && in_array($activeSeg2, ['logs', 'cashier-logs'], true))
                  || ($can('admin_dispatch_activity') && $activeSeg2 === 'dispatch-activity')
                  || ($can('admin_cashier_overview') && $activeSeg2 === 'cashier-overview')
                  || $isSubVaultMgmtActive
                  || $isSubAttActive
                  || ($can('admin_notifications') && $activeSeg2 === 'notifications')
              );

              $isVaultPanelActive = $hasVaultHubPanel && $activeSeg2 === 'vault-hub' && !in_array($activeSeg3, ['notifications', 'reminders', 'activity-log'], true);

              $isCashierPanelActive = $hasCashierPanel && $subSeg2 === 'cashier';

              $isSalesPanelActive = $hasSalesPanel && $activeSeg2 === 'sales';

              $isDispatchPanelActive = $hasDispatchPanel && in_array($activeSeg2, ['dispatch', 'order-details'], true);

              $isAttendancePanelActive = $hasAttendancePanel && $activeSeg2 === 'attendance';

              $permittedPanelCount = (int)$hasStockManagerPanel
                  + (int)$hasAdminPanel
                  + (int)$hasVaultHubPanel
                  + (int)$hasCashierPanel
                  + (int)$hasSalesPanel
                  + (int)$hasDispatchPanel
                  + (int)$hasAttendancePanel;

              $openStockManagerPanel = $isStockManagerPanelActive || $permittedPanelCount === 1;
              $openAdminPanel        = $isAdminPanelActive || $permittedPanelCount === 1;
              $openVaultPanel        = $isVaultPanelActive || $permittedPanelCount === 1;
              $openCashierPanel      = $isCashierPanelActive || $permittedPanelCount === 1;
              $openSalesPanel        = $isSalesPanelActive || $permittedPanelCount === 1;
              $openDispatchPanel     = $isDispatchPanelActive || $permittedPanelCount === 1;
              $openAttendancePanel   = $isAttendancePanelActive || $permittedPanelCount === 1;

              $smPanelAlertCount = ($can('stock_manager_stock') ? (int)($sidebarLowStockCount ?? 0) : 0)
                  + ($can('stock_manager_po') ? (int)($sidebarPendingPoCount ?? 0) : 0);
              $adminPanelAlertCount = ($can('admin_stock') ? (int)($sidebarLowStockCount ?? 0) : 0)
                  + ($can('admin_po') ? (int)($sidebarPendingPoCount ?? 0) : 0)
                  + ($can('admin_dispatch_activity') ? (int)($sidebarPendingDispatchCount ?? 0) : 0)
                  + ($can('admin_company_vault') ? (int)(($sidebarVaultAttentionCount ?? 0) > 0 ? $sidebarVaultAttentionCount : ($vaultUnreadNotifCount ?? 0)) : 0)
                  + ($can('admin_attendance') ? (int)($sidebarPendingAttendanceCount ?? 0) : 0)
                  + ($can('admin_notifications') ? (int)($sidebarUnreadNotifCount ?? 0) : 0);
              $vaultPanelAlertCount = (int)(($sidebarVaultAttentionCount ?? 0) > 0 ? $sidebarVaultAttentionCount : ($vaultUnreadNotifCount ?? 0));
              $salesPanelAlertCount = $can('sales_action') ? (int)($sidebarPendingSalesCount ?? 0) : 0;
              $dispatchPanelAlertCount = $can('dispatch_action') ? (int)($sidebarPendingDispatchCount ?? 0) : 0;
              $attPanelAlertCount = $can('attendance_daily') ? (int)($sidebarPendingAttendanceCount ?? 0) : 0;
            @endphp

            {{-- 1. Admin Panel Group --}}
            @if($hasAdminPanel)
            <div class="sidebar-panel-group {{ $openAdminPanel ? 'is-open' : '' }}" data-panel="admin">
              <button type="button" onclick="toggleSidebarPanel(this)" aria-expanded="{{ $openAdminPanel ? 'true' : 'false' }}"
                class="sidebar-panel-header {{ $openAdminPanel ? 'is-open' : '' }} {{ $isAdminPanelActive ? 'is-active-panel' : '' }}">
                <span class="sidebar-panel-title-wrap">
                  <span class="sidebar-panel-icon">🏢</span>
                  <span class="sidebar-panel-name">Admin Panel</span>
                </span>
                <span class="sidebar-panel-header-right">
                  @if($adminPanelAlertCount > 0)
                    <span class="sidebar-badge badge-danger">{{ $adminPanelAlertCount }}</span>
                  @endif
                  <svg class="sidebar-panel-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </span>
              </button>

              <div class="sidebar-panel-menu" style="display:{{ $openAdminPanel ? 'block' : 'none' }};">
              @if($can('admin_dashboard'))
              <a href="{{ url($activeSlug . '/dashboard') }}" class="nav-item {{ in_array($activeSeg2, ['dashboard', ''], true) || ($activeSeg2 === 'home' && !$can('stock_manager_home')) ? 'active' : '' }}">
                Dashboard
              </a>
              @endif

              @if($can('admin_users'))
              <a href="{{ url($activeSlug . '/users') }}" class="nav-item {{ $activeSeg2 === 'users' ? 'active' : '' }}">
                Users &amp; Hierarchy
              </a>
              @endif

              @if($can('admin_stock') || $can('admin_products') || $can('admin_grades') || $can('admin_locations'))
              <div>
                <div class="nav-item {{ $isSubStockMgmtActive ? 'is-sub-active' : '' }}" id="sub-stock-mgmt-toggle" onclick="toggleSubStockMgmtMenu()"
                  style="cursor:pointer; display:flex; justify-content:space-between; align-items:center;">
                  <span>Stock Management</span>
                  <div style="display:flex; align-items:center; gap:6px;">
                    @if(($sidebarLowStockCount ?? 0) > 0 && $can('admin_stock'))
                      <span class="sidebar-badge badge-warning" title="{{ $sidebarLowStockCount }} low stock alert(s)">{{ $sidebarLowStockCount }}</span>
                    @endif
                    <svg id="sub-stock-mgmt-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                      style="transition:transform 0.3s; {{ $isSubStockMgmtActive ? 'transform:rotate(180deg);' : '' }}"><polyline points="6 9 12 15 18 9"></polyline></svg>
                  </div>
                </div>
                <div id="sub-stock-mgmt-submenu" style="display:{{ $isSubStockMgmtActive ? 'block' : 'none' }}; padding-left:1rem; border-left:2px solid var(--primary);">
                  @if($can('admin_stock'))
                  <a href="{{ url($activeSlug . '/stock') }}" class="nav-item {{ in_array($activeSeg2, ['stock', 'product'], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    <span>Live Stock</span>
                    @if(($sidebarLowStockCount ?? 0) > 0)
                      <span class="sidebar-badge badge-warning" title="{{ $sidebarLowStockCount }} low stock alert(s)">{{ $sidebarLowStockCount }}</span>
                    @endif
                  </a>
                  @endif

                  @if($can('admin_products'))
                  <a href="{{ url($activeSlug . '/products') }}" class="nav-item {{ $activeSeg2 === 'products' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Products Master
                  </a>
                  @endif

                  @if($can('admin_grades'))
                  <a href="{{ url($activeSlug . '/grades') }}" class="nav-item {{ $activeSeg2 === 'grades' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Grades Master
                  </a>
                  @endif

                  @if($can('admin_locations'))
                  <a href="{{ url($activeSlug . '/locations') }}" class="nav-item {{ $activeSeg2 === 'locations' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Storage Location
                  </a>
                  @endif
                </div>
              </div>
              @endif

              @if($can('admin_po'))
              <a href="{{ url($activeSlug . '/po') }}" class="nav-item {{ $activeSeg2 === 'po' ? 'active' : '' }}">
                <span>Purchase Requests</span>
                @if(($sidebarPendingPoCount ?? 0) > 0)
                  <span class="sidebar-badge badge-danger" title="{{ $sidebarPendingPoCount }} pending purchase request(s)">{{ $sidebarPendingPoCount }}</span>
                @endif
              </a>
              @endif

              @if($can('admin_dispatch_activity'))
              <a href="{{ url($activeSlug . '/dispatch-activity') }}" class="nav-item {{ $activeSeg2 === 'dispatch-activity' ? 'active' : '' }}">
                <span>Dispatch Overview</span>
                @if(($sidebarPendingDispatchCount ?? 0) > 0)
                  <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingDispatchCount }} pending dispatch order(s)">{{ $sidebarPendingDispatchCount }}</span>
                @endif
              </a>
              @endif

              @if($can('admin_cashier_overview'))
              <a href="{{ url($activeSlug . '/cashier-overview') }}" class="nav-item {{ $activeSeg2 === 'cashier-overview' ? 'active' : '' }}">
                Cashier Overview
              </a>
              @endif

              @if($can('admin_company_vault'))
              @php
                $subVaultMenuAlertCount = (int)(($sidebarVaultAttentionCount ?? 0) > 0 ? $sidebarVaultAttentionCount : ($vaultUnreadNotifCount ?? 0));
              @endphp
              <div>
                <div class="nav-item {{ $isSubVaultMgmtActive ? 'is-sub-active' : '' }}" id="sub-vault-mgmt-toggle" onclick="toggleSubVaultMgmtMenu()"
                  style="cursor:pointer; display:flex; justify-content:space-between; align-items:center;">
                  <span>Vault Management</span>
                  <div style="display:flex; align-items:center; gap:6px;">
                    @if($subVaultMenuAlertCount > 0)
                      <span class="sidebar-badge badge-danger" title="{{ $subVaultMenuAlertCount }} vault alert(s)">{{ $subVaultMenuAlertCount }}</span>
                    @endif
                    <svg id="sub-vault-mgmt-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                      style="transition:transform 0.3s; {{ $isSubVaultMgmtActive ? 'transform:rotate(180deg);' : '' }}"><polyline points="6 9 12 15 18 9"></polyline></svg>
                  </div>
                </div>
                <div id="sub-vault-mgmt-submenu" style="display:{{ $isSubVaultMgmtActive ? 'block' : 'none' }}; padding-left:1rem; border-left:2px solid var(--primary);">
                  <a href="{{ url($activeSlug . '/vault-management') }}" class="nav-item {{ in_array($activeSeg2, ['vault-management', 'company-vault'], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    All-in-One Overview
                  </a>
                  <a href="{{ url($activeSlug . '/vault-hub/home') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && in_array($activeSeg3, ['home', 'dashboard', 'documents', ''], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Dashboard
                  </a>
                  <a href="{{ url($activeSlug . '/vault-hub/certificates') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && $activeSeg3 === 'certificates' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Certificates &amp; Licenses
                  </a>
                  <a href="{{ url($activeSlug . '/vault-hub/insurance') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && $activeSeg3 === 'insurance' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Insurance
                  </a>
                  <a href="{{ url($activeSlug . '/vault-hub/other-documents') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && $activeSeg3 === 'other-documents' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Other Documents
                  </a>
                  <a href="{{ url($activeSlug . '/vault-hub/notifications') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && in_array($activeSeg3, ['notifications', 'reminders'], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    <span>Notifications</span>
                    @if(($vaultUnreadNotifCount ?? 0) > 0)
                      <span class="sidebar-badge badge-danger" title="{{ $vaultUnreadNotifCount }} unread vault notification(s)">{{ $vaultUnreadNotifCount }}</span>
                    @endif
                  </a>
                  <a href="{{ url($activeSlug . '/vault-hub/activity-log') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && $activeSeg3 === 'activity-log' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Activity Log
                  </a>
                </div>
              </div>
              @endif

              @if($can('admin_attendance'))
              <div>
                <div class="nav-item {{ $isSubAttActive ? 'is-sub-active' : '' }}" id="sub-att-toggle" onclick="toggleSubAttMenu()"
                  style="cursor:pointer; display:flex; justify-content:space-between; align-items:center;">
                  <span>Attendance &amp; HR</span>
                  <div style="display:flex; align-items:center; gap:6px;">
                    @if(($sidebarPendingAttendanceCount ?? 0) > 0)
                      <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingAttendanceCount }} pending attendance submission(s)">{{ $sidebarPendingAttendanceCount }}</span>
                    @endif
                    <svg id="sub-att-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                      style="transition:transform 0.3s; {{ $isSubAttActive ? 'transform:rotate(180deg);' : '' }}"><polyline points="6 9 12 15 18 9"></polyline></svg>
                  </div>
                </div>
                <div id="sub-att-submenu" style="display:{{ $isSubAttActive ? 'block' : 'none' }}; padding-left:1rem; border-left:2px solid var(--primary);">
                  <a href="{{ url($activeSlug . '/attendance/dashboard') }}" class="nav-item {{ $activeSeg2 === 'attendance' && in_array($activeSeg3, ['dashboard', 'home', ''], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Dashboard
                  </a>
                  <a href="{{ url($activeSlug . '/attendance/daily') }}" class="nav-item {{ $activeSeg2 === 'attendance' && in_array($activeSeg3, ['daily', 'action'], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    <span>Daily Entry</span>
                    @if(($sidebarPendingAttendanceCount ?? 0) > 0)
                      <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingAttendanceCount }} pending submission(s)">{{ $sidebarPendingAttendanceCount }}</span>
                    @endif
                  </a>
                  <a href="{{ url($activeSlug . '/attendance/departments') }}" class="nav-item {{ $activeSeg2 === 'attendance' && $activeSeg3 === 'departments' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Departments
                  </a>
                  <a href="{{ url($activeSlug . '/attendance/reports') }}" class="nav-item {{ $activeSeg2 === 'attendance' && in_array($activeSeg3, ['reports', 'report', 'history'], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Reports
                  </a>
                  <a href="{{ url($activeSlug . '/attendance/workers') }}" class="nav-item {{ $activeSeg2 === 'attendance' && in_array($activeSeg3, ['workers', 'worker', 'team'], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                    Workers List
                  </a>
                </div>
              </div>
              @endif

              @if($can('admin_notifications'))
              <a href="{{ url($activeSlug . '/notifications') }}" class="nav-item {{ $activeSeg2 === 'notifications' ? 'active' : '' }}">
                <span>Notifications</span>
                @if(($sidebarUnreadNotifCount ?? 0) > 0)
                  <span class="sidebar-badge badge-danger" title="{{ $sidebarUnreadNotifCount }} unread notification(s)">{{ $sidebarUnreadNotifCount }}</span>
                @endif
              </a>
              @endif

              @if($can('admin_logs'))
              <a href="{{ url($activeSlug . '/logs') }}" class="nav-item {{ in_array($activeSeg2, ['logs', 'cashier-logs'], true) ? 'active' : '' }}">
                Activity Logs
              </a>
              @endif
              </div>
            </div>
            @endif

            {{-- 2. Stock Manager Panel Group --}}
            @if($hasStockManagerPanel)
            <div class="sidebar-panel-group {{ $openStockManagerPanel ? 'is-open' : '' }}" data-panel="stock-manager">
              <button type="button" onclick="toggleSidebarPanel(this)" aria-expanded="{{ $openStockManagerPanel ? 'true' : 'false' }}"
                class="sidebar-panel-header {{ $openStockManagerPanel ? 'is-open' : '' }} {{ $isStockManagerPanelActive ? 'is-active-panel' : '' }}">
                <span class="sidebar-panel-title-wrap">
                  <span class="sidebar-panel-icon">📦</span>
                  <span class="sidebar-panel-name">Stock Manager Panel</span>
                </span>
                <span class="sidebar-panel-header-right">
                  @if($smPanelAlertCount > 0)
                    <span class="sidebar-badge badge-danger">{{ $smPanelAlertCount }}</span>
                  @endif
                  <svg class="sidebar-panel-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </span>
              </button>

              <div class="sidebar-panel-menu" style="display:{{ $openStockManagerPanel ? 'block' : 'none' }};">
              @if($can('stock_manager_home'))
              <a href="{{ url($activeSlug . '/home') }}" class="nav-item {{ (in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && in_array($subSeg3, ['home', 'dashboard', ''], true)) || $activeSeg2 === 'home' ? 'active' : '' }}">
                Stock Manager Home
              </a>
              @endif

              @if($can('stock_manager_action'))
              <a href="{{ url($activeSlug . '/stock-manager/action') }}" class="nav-item {{ (in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && in_array($subSeg3, ['action', 'outward'], true)) || in_array($activeSeg2, ['action', 'outward'], true) ? 'active' : '' }}">
                Stock Action
              </a>
              @endif

              @if($can('stock_manager_stock'))
              <a href="{{ url($activeSlug . '/stock-manager/stock') }}" class="nav-item {{ (in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && in_array($subSeg3, ['stock', 'product', 'live'], true)) || (in_array($activeSeg2, ['stock', 'product'], true) && !$can('admin_stock')) ? 'active' : '' }}">
                <span>Live Stock View</span>
                @if(($sidebarLowStockCount ?? 0) > 0)
                  <span class="sidebar-badge badge-warning" title="{{ $sidebarLowStockCount }} low stock alert(s)">{{ $sidebarLowStockCount }}</span>
                @endif
              </a>
              @endif

              @if($can('stock_manager_po'))
              <a href="{{ url($activeSlug . '/stock-manager/po') }}" class="nav-item {{ (in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && $subSeg3 === 'po') || ($activeSeg2 === 'po' && !$can('admin_po')) ? 'active' : '' }}">
                <span>Purchase Orders</span>
                @if(($sidebarPendingPoCount ?? 0) > 0)
                  <span class="sidebar-badge badge-danger" title="{{ $sidebarPendingPoCount }} pending purchase order(s)">{{ $sidebarPendingPoCount }}</span>
                @endif
              </a>
              @endif

              @if($can('stock_manager_history'))
              <a href="{{ url($activeSlug . '/stock-manager/history') }}" class="nav-item {{ (in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && in_array($subSeg3, ['history', 'note'], true)) || ($activeSeg2 === 'history' && !in_array($subSeg3, ['dispatch', 'cashier', 'sales', 'attendance', 'all-sheets'], true)) ? 'active' : '' }}">
                Stock Manager History
              </a>
              @endif

              @if($can('stock_manager_products'))
              <a href="{{ url($activeSlug . '/stock-manager/products') }}" class="nav-item {{ (in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && $subSeg3 === 'products') || ($activeSeg2 === 'products' && !$can('admin_products')) ? 'active' : '' }}">
                Products Master
              </a>
              @endif

              @if($can('stock_manager_grades'))
              <a href="{{ url($activeSlug . '/stock-manager/grades') }}" class="nav-item {{ (in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && $subSeg3 === 'grades') || ($activeSeg2 === 'grades' && !$can('admin_grades')) ? 'active' : '' }}">
                Grades Master
              </a>
              @endif

              @if($can('stock_manager_locations'))
              <a href="{{ url($activeSlug . '/stock-manager/locations') }}" class="nav-item {{ (in_array($subSeg2, ['stock-manager', 'stock_manager'], true) && $subSeg3 === 'locations') || ($activeSeg2 === 'locations' && !$can('admin_locations')) ? 'active' : '' }}">
                Storage Location
              </a>
              @endif
              </div>
            </div>
            @endif

            {{-- 3. Sales Panel Group --}}
            @if($hasSalesPanel)
            <div class="sidebar-panel-group {{ $openSalesPanel ? 'is-open' : '' }}" data-panel="sales">
              <button type="button" onclick="toggleSidebarPanel(this)" aria-expanded="{{ $openSalesPanel ? 'true' : 'false' }}"
                class="sidebar-panel-header {{ $openSalesPanel ? 'is-open' : '' }} {{ $isSalesPanelActive ? 'is-active-panel' : '' }}">
                <span class="sidebar-panel-title-wrap">
                  <span class="sidebar-panel-icon">📈</span>
                  <span class="sidebar-panel-name">Sales Panel</span>
                </span>
                <span class="sidebar-panel-header-right">
                  @if($salesPanelAlertCount > 0)
                    <span class="sidebar-badge badge-danger">{{ $salesPanelAlertCount }}</span>
                  @endif
                  <svg class="sidebar-panel-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </span>
              </button>

              <div class="sidebar-panel-menu" style="display:{{ $openSalesPanel ? 'block' : 'none' }};">
              @if($can('sales_home'))
              <a href="{{ url($activeSlug . '/sales/home') }}" class="nav-item {{ $subSeg2 === 'sales' && in_array($subSeg3, ['home', 'dashboard', ''], true) ? 'active' : '' }}">
                Sales Dashboard
              </a>
              @endif

              @if($can('sales_action'))
              <a href="{{ url($activeSlug . '/sales/action') }}" class="nav-item {{ $subSeg2 === 'sales' && in_array($subSeg3, ['action', 'order', 'company', 'transport'], true) ? 'active' : '' }}">
                <span>Sales Action / Orders</span>
                @if(($sidebarPendingSalesCount ?? 0) > 0)
                  <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingSalesCount }} open sales order(s)">{{ $sidebarPendingSalesCount }}</span>
                @endif
              </a>
              @endif

              @if($can('sales_history'))
              <a href="{{ url($activeSlug . '/sales/history') }}" class="nav-item {{ $subSeg2 === 'sales' && $subSeg3 === 'history' ? 'active' : '' }}">
                Sales History
              </a>
              @endif
              </div>
            </div>
            @endif

            {{-- 4. Dispatch Panel Group --}}
            @if($hasDispatchPanel)
            <div class="sidebar-panel-group {{ $openDispatchPanel ? 'is-open' : '' }}" data-panel="dispatch">
              <button type="button" onclick="toggleSidebarPanel(this)" aria-expanded="{{ $openDispatchPanel ? 'true' : 'false' }}"
                class="sidebar-panel-header {{ $openDispatchPanel ? 'is-open' : '' }} {{ $isDispatchPanelActive ? 'is-active-panel' : '' }}">
                <span class="sidebar-panel-title-wrap">
                  <span class="sidebar-panel-icon">🚚</span>
                  <span class="sidebar-panel-name">Dispatch Panel</span>
                </span>
                <span class="sidebar-panel-header-right">
                  @if($dispatchPanelAlertCount > 0)
                    <span class="sidebar-badge badge-danger">{{ $dispatchPanelAlertCount }}</span>
                  @endif
                  <svg class="sidebar-panel-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </span>
              </button>

              <div class="sidebar-panel-menu" style="display:{{ $openDispatchPanel ? 'block' : 'none' }};">
              @if($can('dispatch_home'))
              <a href="{{ url($activeSlug . '/dispatch/home') }}" class="nav-item {{ $subSeg2 === 'dispatch' && in_array($subSeg3, ['home', 'dashboard', ''], true) ? 'active' : '' }}">
                Dispatch Dashboard
              </a>
              @endif

              @if($can('dispatch_action'))
              <a href="{{ url($activeSlug . '/dispatch/action') }}" class="nav-item {{ ($subSeg2 === 'dispatch' && in_array($subSeg3, ['action', 'order', 'order-details'], true)) || $activeSeg2 === 'order-details' ? 'active' : '' }}">
                <span>Dispatch Action / Entry</span>
                @if(($sidebarPendingDispatchCount ?? 0) > 0)
                  <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingDispatchCount }} pending dispatch order(s)">{{ $sidebarPendingDispatchCount }}</span>
                @endif
              </a>
              @endif

              @if($can('dispatch_history'))
              <a href="{{ url($activeSlug . '/dispatch/history') }}" class="nav-item {{ $subSeg2 === 'dispatch' && $subSeg3 === 'history' ? 'active' : '' }}">
                Dispatch History
              </a>
              @endif

              @if($can('dispatch_report'))
              <a href="{{ url($activeSlug . '/dispatch/report') }}" class="nav-item {{ $subSeg2 === 'dispatch' && $subSeg3 === 'report' ? 'active' : '' }}">
                Order Report
              </a>
              @endif
              </div>
            </div>
            @endif

            {{-- 5. Cashier Panel Group --}}
            @if($hasCashierPanel)
            <div class="sidebar-panel-group {{ $openCashierPanel ? 'is-open' : '' }}" data-panel="cashier">
              <button type="button" onclick="toggleSidebarPanel(this)" aria-expanded="{{ $openCashierPanel ? 'true' : 'false' }}"
                class="sidebar-panel-header {{ $openCashierPanel ? 'is-open' : '' }} {{ $isCashierPanelActive ? 'is-active-panel' : '' }}">
                <span class="sidebar-panel-title-wrap">
                  <span class="sidebar-panel-icon">💵</span>
                  <span class="sidebar-panel-name">Cashier Panel</span>
                </span>
                <span class="sidebar-panel-header-right">
                  <svg class="sidebar-panel-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </span>
              </button>

              <div class="sidebar-panel-menu" style="display:{{ $openCashierPanel ? 'block' : 'none' }};">
              @if($can('cashier_action'))
              <a href="{{ url($activeSlug . '/cashier/action') }}" class="nav-item {{ $subSeg2 === 'cashier' && in_array($subSeg3, ['action', 'home', ''], true) ? 'active' : '' }}">
                Cashier Action / Entry
              </a>
              @endif

              @if($can('cashier_ledger'))
              <a href="{{ url($activeSlug . '/cashier/ledger') }}" class="nav-item {{ $subSeg2 === 'cashier' && $subSeg3 === 'ledger' ? 'active' : '' }}">
                Cashier Ledger
              </a>
              @endif
              </div>
            </div>
            @endif

            {{-- 6. Attendance & HR Panel Group --}}
            @if($hasAttendancePanel)
            <div class="sidebar-panel-group {{ $openAttendancePanel ? 'is-open' : '' }}" data-panel="attendance">
              <button type="button" onclick="toggleSidebarPanel(this)" aria-expanded="{{ $openAttendancePanel ? 'true' : 'false' }}"
                class="sidebar-panel-header {{ $openAttendancePanel ? 'is-open' : '' }} {{ $isAttendancePanelActive ? 'is-active-panel' : '' }}">
                <span class="sidebar-panel-title-wrap">
                  <span class="sidebar-panel-icon">👥</span>
                  <span class="sidebar-panel-name">Attendance &amp; HR Panel</span>
                </span>
                <span class="sidebar-panel-header-right">
                  @if($attPanelAlertCount > 0)
                    <span class="sidebar-badge badge-danger">{{ $attPanelAlertCount }}</span>
                  @endif
                  <svg class="sidebar-panel-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </span>
              </button>

              <div class="sidebar-panel-menu" style="display:{{ $openAttendancePanel ? 'block' : 'none' }};">
              @if($can('attendance_dashboard'))
              <a href="{{ url($activeSlug . '/attendance/dashboard') }}" class="nav-item {{ $activeSeg2 === 'attendance' && in_array($activeSeg3, ['dashboard', 'home', ''], true) ? 'active' : '' }}">
                Attendance Dashboard
              </a>
              @endif

              @if($can('attendance_daily'))
              <a href="{{ url($activeSlug . '/attendance/daily') }}" class="nav-item {{ $activeSeg2 === 'attendance' && in_array($activeSeg3, ['daily', 'action'], true) ? 'active' : '' }}">
                <span>Daily Attendance Entry</span>
                @if(($sidebarPendingAttendanceCount ?? 0) > 0)
                  <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingAttendanceCount }} pending submission(s)">{{ $sidebarPendingAttendanceCount }}</span>
                @endif
              </a>
              @endif

              @if($can('attendance_departments'))
              <a href="{{ url($activeSlug . '/attendance/departments') }}" class="nav-item {{ $activeSeg2 === 'attendance' && $activeSeg3 === 'departments' ? 'active' : '' }}">
                Departments Master
              </a>
              @endif

              @if($can('attendance_workers'))
              <a href="{{ url($activeSlug . '/attendance/workers') }}" class="nav-item {{ $activeSeg2 === 'attendance' && in_array($activeSeg3, ['workers', 'worker', 'team'], true) ? 'active' : '' }}">
                Workers Master
              </a>
              @endif

              @if($can('attendance_reports'))
              <a href="{{ url($activeSlug . '/attendance/reports') }}" class="nav-item {{ $activeSeg2 === 'attendance' && in_array($activeSeg3, ['reports', 'report', 'history'], true) ? 'active' : '' }}">
                Reports &amp; Payroll
              </a>
              @endif
              </div>
            </div>
            @endif

            {{-- 7. Company Vault Panel Group --}}
            @if($hasVaultHubPanel)
            <div class="sidebar-panel-group {{ $openVaultPanel ? 'is-open' : '' }}" data-panel="company-vault">
              <button type="button" onclick="toggleSidebarPanel(this)" aria-expanded="{{ $openVaultPanel ? 'true' : 'false' }}"
                class="sidebar-panel-header {{ $openVaultPanel ? 'is-open' : '' }} {{ $isVaultPanelActive ? 'is-active-panel' : '' }}">
                <span class="sidebar-panel-title-wrap">
                  <span class="sidebar-panel-icon">🛡️</span>
                  <span class="sidebar-panel-name">Company Vault Panel</span>
                </span>
                <span class="sidebar-panel-header-right">
                  @if($vaultPanelAlertCount > 0)
                    <span class="sidebar-badge badge-danger">{{ $vaultPanelAlertCount }}</span>
                  @endif
                  <svg class="sidebar-panel-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </span>
              </button>

              <div class="sidebar-panel-menu" style="display:{{ $openVaultPanel ? 'block' : 'none' }};">
              @if($can('vault_hub_home'))
              <a href="{{ url($activeSlug . '/vault-hub/home') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && in_array($activeSeg3, ['home', 'dashboard', 'documents', ''], true) ? 'active' : '' }}">
                Dashboard
              </a>
              @endif

              @if($can('vault_hub_certificates') || $can('vault_hub_documents'))
              <a href="{{ url($activeSlug . '/vault-hub/certificates') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && $activeSeg3 === 'certificates' ? 'active' : '' }}">
                Certificates &amp; Licenses
              </a>
              @endif

              @if($can('vault_hub_insurance') || $can('vault_hub_documents'))
              <a href="{{ url($activeSlug . '/vault-hub/insurance') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && $activeSeg3 === 'insurance' ? 'active' : '' }}">
                Insurance
              </a>
              @endif

              @if($can('vault_hub_other_documents') || $can('vault_hub_documents'))
              <a href="{{ url($activeSlug . '/vault-hub/other-documents') }}" class="nav-item {{ $activeSeg2 === 'vault-hub' && $activeSeg3 === 'other-documents' ? 'active' : '' }}">
                Other Documents
              </a>
              @endif
              </div>
            </div>
            @endif

          @else
            {{-- Standard Admin Panel Links --}}
            @if($can('admin_dashboard'))
            <a href="{{ url(request()->segment(1) . '/home') }}" class="nav-item {{ $seg=='home' || $seg=='dashboard'?'active':'' }}">
              Dashboard
            </a>
            @endif

            @if($can('admin_users'))
            <a href="{{ url(request()->segment(1) . '/users') }}" class="nav-item {{ $seg=='users'?'active':'' }}">
              Users &amp; Hierarchy
            </a>
            @endif

            <!-- Stock Management Accordion for Admin -->
            @if($can('admin_stock') || $can('admin_products') || $can('admin_grades') || $can('admin_locations'))
            @php
              $isStockMgmtActive = in_array($seg, ['stock', 'products', 'grades', 'locations'], true)
                  || (request()->segment(2) == 'stock-manager' && in_array(request()->segment(3), ['stock', 'products', 'grades', 'locations'], true));
            @endphp
            <div>
              <div class="nav-item" id="stock-mgmt-toggle" onclick="toggleStockMgmtMenu()"
                style="cursor:pointer; display:flex; justify-content:space-between; align-items:center;">
                <span>Stock Management</span>
                <div style="display:flex; align-items:center; gap:6px;">
                  @if(($sidebarLowStockCount ?? 0) > 0 && $can('admin_stock'))
                    <span class="sidebar-badge badge-warning" title="{{ $sidebarLowStockCount }} low stock alert(s)">{{ $sidebarLowStockCount }}</span>
                  @endif
                  <svg id="stock-mgmt-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    style="transition:transform 0.3s; {{ $isStockMgmtActive ? 'transform:rotate(180deg);' : '' }}"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </div>
              </div>
              <div id="stock-mgmt-submenu" style="display:{{ $isStockMgmtActive ? 'block' : 'none' }}; padding-left:1rem; border-left:2px solid var(--primary);">
                @if($can('admin_stock'))
                <a href="{{ url(request()->segment(1) . '/stock') }}" class="nav-item {{ ($seg=='stock' || (request()->segment(2)=='stock-manager' && request()->segment(3)=='stock')) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  <span>Live Stock</span>
                  @if(($sidebarLowStockCount ?? 0) > 0)
                    <span class="sidebar-badge badge-warning" title="{{ $sidebarLowStockCount }} low stock alert(s)">{{ $sidebarLowStockCount }}</span>
                  @endif
                </a>
                @endif

                @if($can('admin_products'))
                <a href="{{ url(request()->segment(1) . '/products') }}" class="nav-item {{ ($seg=='products' || (request()->segment(2)=='stock-manager' && request()->segment(3)=='products')) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Products Master
                </a>
                @endif

                @if($can('admin_grades'))
                <a href="{{ url(request()->segment(1) . '/grades') }}" class="nav-item {{ ($seg=='grades' || (request()->segment(2)=='stock-manager' && request()->segment(3)=='grades')) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Grades Master
                </a>
                @endif

                @if($can('admin_locations'))
                <a href="{{ url(request()->segment(1) . '/locations') }}" class="nav-item {{ ($seg=='locations' || (request()->segment(2)=='stock-manager' && request()->segment(3)=='locations')) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Storage Location
                </a>
                @endif
              </div>
            </div>
            @endif

            @if($can('admin_po'))
            <a href="{{ url(request()->segment(1) . '/po') }}" class="nav-item {{ ($seg=='po' || (request()->segment(2)=='stock-manager' && request()->segment(3)=='po')) ? 'active' : '' }}">
              <span>Purchase Requests</span>
              @if(($sidebarPendingPoCount ?? 0) > 0)
                <span class="sidebar-badge badge-danger" title="{{ $sidebarPendingPoCount }} pending purchase request(s)">{{ $sidebarPendingPoCount }}</span>
              @endif
            </a>
            @endif

            @if($can('admin_dispatch_activity'))
            <a href="{{ url(request()->segment(1) . '/dispatch-activity') }}" class="nav-item {{ $seg=='dispatch-activity'?'active':'' }}">
              <span>Dispatch Overview</span>
              @if(($sidebarPendingDispatchCount ?? 0) > 0)
                <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingDispatchCount }} pending dispatch order(s)">{{ $sidebarPendingDispatchCount }}</span>
              @endif
            </a>
            @endif

            @if($can('admin_cashier_overview'))
            <a href="{{ url(request()->segment(1) . '/cashier-overview') }}" class="nav-item {{ $seg=='cashier-overview'?'active':'' }}">
              Cashier Overview
            </a>
            @endif

            <!-- Vault Management Dropdown Accordion for Admin -->
            @if($can('vault_hub_home') || $can('vault_hub_certificates') || $can('vault_hub_insurance') || $can('vault_hub_other_documents') || $can('vault_hub_notifications') || $can('vault_hub_activity_log') || $can('admin_company_vault'))
            @php
              $isVaultMgmtActive = ($seg == 'vault-management' || $activeSeg2 == 'vault-hub');
              $vaultMenuAlertCount = (int)(($sidebarVaultAttentionCount ?? 0) > 0 ? $sidebarVaultAttentionCount : ($vaultUnreadNotifCount ?? 0));
            @endphp
            <div>
              <div class="nav-item" id="vault-mgmt-toggle" onclick="toggleVaultMgmtMenu()"
                style="cursor:pointer; display:flex; justify-content:space-between; align-items:center;">
                <span>Vault Management</span>
                <div style="display:flex; align-items:center; gap:6px;">
                  @if($vaultMenuAlertCount > 0)
                    <span class="sidebar-badge badge-danger" title="{{ $vaultMenuAlertCount }} vault alert(s)">{{ $vaultMenuAlertCount }}</span>
                  @endif
                  <svg id="vault-mgmt-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    style="transition:transform 0.3s; {{ $isVaultMgmtActive ? 'transform:rotate(180deg);' : '' }}"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </div>
              </div>
              <div id="vault-mgmt-submenu" style="display:{{ $isVaultMgmtActive ? 'block' : 'none' }}; padding-left:1rem; border-left:2px solid var(--primary);">
                <a href="{{ url($activeSlug . '/vault-management') }}" class="nav-item {{ $seg == 'vault-management' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  All-in-One Overview
                </a>
                <a href="{{ url($activeSlug . '/vault-hub/home') }}" class="nav-item {{ $activeSeg2 == 'vault-hub' && in_array($activeSeg3, ['home', 'dashboard', ''], true) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Dashboard
                </a>
                <a href="{{ url($activeSlug . '/vault-hub/certificates') }}" class="nav-item {{ $activeSeg2 == 'vault-hub' && $activeSeg3 == 'certificates' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Certificates &amp; Licenses
                </a>
                <a href="{{ url($activeSlug . '/vault-hub/insurance') }}" class="nav-item {{ $activeSeg2 == 'vault-hub' && $activeSeg3 == 'insurance' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Insurance
                </a>
                <a href="{{ url($activeSlug . '/vault-hub/other-documents') }}" class="nav-item {{ $activeSeg2 == 'vault-hub' && $activeSeg3 == 'other-documents' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Other Documents
                </a>
                <a href="{{ url($activeSlug . '/vault-hub/notifications') }}" class="nav-item {{ $activeSeg2 == 'vault-hub' && $activeSeg3 == 'notifications' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  <span>Notifications</span>
                  @if(($vaultUnreadNotifCount ?? 0) > 0)
                    <span class="sidebar-badge badge-danger" title="{{ $vaultUnreadNotifCount }} unread vault notification(s)">{{ $vaultUnreadNotifCount }}</span>
                  @endif
                </a>
                <a href="{{ url($activeSlug . '/vault-hub/activity-log') }}" class="nav-item {{ $activeSeg2 == 'vault-hub' && $activeSeg3 == 'activity-log' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Activity Log
                </a>
              </div>
            </div>
            @endif

            <!-- Attendance Accordion for Admin -->
            @if($can('attendance_dashboard') || $can('attendance_departments') || $can('attendance_workers') || $can('attendance_daily') || $can('attendance_reports'))
            <div>
              <div class="nav-item" id="att-toggle" onclick="toggleAttMenu()"
                style="cursor:pointer; display:flex; justify-content:space-between; align-items:center;">
                <span>Attendance & HR</span>
                <div style="display:flex; align-items:center; gap:6px;">
                  @if(($sidebarPendingAttendanceCount ?? 0) > 0)
                    <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingAttendanceCount }} pending attendance submission(s)">{{ $sidebarPendingAttendanceCount }}</span>
                  @endif
                  <svg id="att-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    style="transition:transform 0.3s;"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </div>
              </div>
              <div id="att-submenu" style="display:none; padding-left:1rem; border-left:2px solid var(--primary);">
                @if($can('attendance_dashboard'))
                <a href="{{ url($activeSlug . '/attendance/dashboard') }}" class="nav-item {{ $activeSeg2=='attendance' && ($activeSeg3=='dashboard' || $activeSeg3=='home' || $activeSeg3=='') ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Dashboard
                </a>
                @endif
                @if($can('attendance_daily'))
                <a href="{{ url($activeSlug . '/attendance/daily') }}" class="nav-item {{ $activeSeg2=='attendance' && $activeSeg3=='daily' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  <span>Daily Entry</span>
                  @if(($sidebarPendingAttendanceCount ?? 0) > 0)
                    <span class="sidebar-badge badge-warning" title="{{ $sidebarPendingAttendanceCount }} pending submission(s)">{{ $sidebarPendingAttendanceCount }}</span>
                  @endif
                </a>
                @endif
                @if($can('attendance_departments'))
                <a href="{{ url($activeSlug . '/attendance/departments') }}" class="nav-item {{ $activeSeg2=='attendance' && $activeSeg3=='departments' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Departments
                </a>
                @endif
                @if($can('attendance_reports'))
                <a href="{{ url($activeSlug . '/attendance/reports') }}" class="nav-item {{ $activeSeg2=='attendance' && in_array($activeSeg3, ['reports', 'history']) ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Reports
                </a>
                @endif
                @if($can('attendance_workers'))
                <a href="{{ url($activeSlug . '/attendance/workers') }}" class="nav-item {{ $activeSeg2=='attendance' && $activeSeg3=='workers' ? 'active' : '' }}" style="font-size:0.9rem; padding:0.6rem 1rem;">
                  Workers List
                </a>
                @endif
              </div>
            </div>
            @endif

            @if($can('admin_notifications'))
            <a href="{{ url(request()->segment(1) . '/notifications') }}" class="nav-item {{ $seg=='notifications'?'active':'' }}">
              <span>Notifications</span>
              @if(($sidebarUnreadNotifCount ?? 0) > 0)
                <span class="sidebar-badge badge-danger" title="{{ $sidebarUnreadNotifCount }} unread notification(s)">{{ $sidebarUnreadNotifCount }}</span>
              @endif
            </a>
            @endif

            @if($can('admin_logs'))
            <a href="{{ url(request()->segment(1) . '/logs') }}" class="nav-item {{ $seg=='logs'?'active':'' }}">
              Activity Logs
            </a>
            @endif
          @endif

          <!-- Logout via POST to properly clear session -->
          <div style="margin-top:auto;border-top:1px solid var(--glass-border);padding-top:0.5rem;">
            <div class="nav-item" style="cursor:pointer; display:flex; align-items:center; gap:0.75rem; padding:0.85rem 1.2rem; font-size:1rem;" onclick="toggleTheme()">
              <span id="theme-icon">🌙</span> <span id="theme-text">Dark Mode</span>
            </div>
            <form method="POST" action="{{ url('/logout') }}" style="margin:0;" id="admin-logout-form">
              @csrf
              <button type="button" onclick="app.logout()" class="nav-item"
                style="width:100%;background:none;border:none;cursor:pointer;color:var(--danger);display:flex;align-items:center;gap:0.75rem;padding:0.85rem 1.2rem;font-size:1rem;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                Logout
              </button>
            </form>
          </div>
        </div>

        <div class="content-wrapper">
          <!-- Standard Header -->
          <header id="app-header">
            <div class="user-info">
              <span class="user-name" id="current-user-name">{{ $userName }}</span>
              <span class="role-badge" id="current-user-role">{{ $roleLabel }}</span>
              @php
                $adminHeaderBranch = $sessUser['branch'] ?? ($authUser['branch'] ?? null);
                if (empty($adminHeaderBranch) && isset($sessUser['id'])) {
                  $dbUser = \App\Models\User::find($sessUser['id']);
                  $adminHeaderBranch = $dbUser?->branch;
                }
              @endphp
              @if(!empty($adminHeaderBranch))
                <span class="branch-badge" id="current-user-branch" style="font-size:0.75rem; background:rgba(245,158,11,0.15); color:#d97706; border:1px solid rgba(245,158,11,0.3); font-weight:700; padding:2px 8px; border-radius:12px; letter-spacing:0.3px; display:inline-flex; align-items:center; gap:4px;">
                  📍 {{ strtoupper($adminHeaderBranch) }}
                </span>
              @endif
              @php
                $adminPerms = $headerUser['permissions'] ?? ($authUser['permissions'] ?? ($sessUser['permissions'] ?? []));
                if (is_string($adminPerms)) {
                  $adminPerms = json_decode($adminPerms, true) ?: [];
                }
                $adminDeptIds = is_array($adminPerms) ? array_values(array_filter($adminPerms, fn($p) => is_numeric($p))) : [];
                $adminDeptNames = !empty($adminDeptIds) ? \App\Models\Department::whereIn('id', $adminDeptIds)->pluck('name')->toArray() : [];
              @endphp
              @if(!empty($adminDeptNames))
                <span class="dept-badge" title="Assigned Departments: {{ implode(', ', $adminDeptNames) }}" style="font-size:0.75rem; background:rgba(16,185,129,0.15); color:#059669; border:1px solid rgba(16,185,129,0.3); font-weight:700; padding:2px 8px; border-radius:12px; letter-spacing:0.3px; display:inline-flex; align-items:center; gap:4px;">
                  🏢 {{ count($adminDeptNames) > 2 ? count($adminDeptNames) . ' Depts' : implode(', ', $adminDeptNames) }}
                </span>
              @endif
            </div>
            <div class="header-actions" style="display:flex; align-items:center;">
              <div class="nav-item desktop-only" style="cursor:pointer; display:flex; align-items:center; gap:0.4rem; padding:0.4rem 0.8rem; margin-right:12px; font-size:0.85rem; border-radius:8px; border:1px solid var(--glass-border);" onclick="toggleTheme()" title="Toggle Theme">
                <span id="header-theme-icon">🌙</span>
              </div>
              @if($headerNotifUrl)
              <a href="{{ $headerNotifUrl }}" id="notif-bell-container" style="position:relative; cursor:pointer; color:var(--text-main); text-decoration:none; display:flex; align-items:center;" title="Notifications">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                  <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                </svg>
                <span id="notif-badge" style="position:absolute; top:-5px; right:-5px; background:var(--danger); color:white; font-size:10px; padding:2px 5px; border-radius:10px; {{ ($sidebarUnreadNotifCount ?? 0) > 0 ? '' : 'display:none;' }} min-width:16px; text-align:center;">{{ $sidebarUnreadNotifCount ?? 0 }}</span>
              </a>
              @endif
            </div>
          </header>

          <!-- Content area fully rendered by Blade -->
          <div class="main-content" id="content-area">
            @php 
              $seg2 = request()->segment(2) ?? 'home';
              $seg3 = request()->segment(3) ?? '';
              $isDashboardPage = in_array($seg2, ['home', 'dashboard']) || in_array($seg3, ['home', 'dashboard']) || request()->is('*attendance/dashboard*');
            @endphp
            @if(!in_array($seg2, ['home', 'dashboard']) && !$isDashboardPage)
              <div style="margin-bottom: 1rem;">
                <button onclick="history.back()" style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:8px; padding:0.4rem 0.8rem; cursor:pointer; color:var(--text-main); display:inline-flex; align-items:center; gap:5px; transition:all 0.2s;" onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border-color)'">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                     <line x1="19" y1="12" x2="5" y2="12"></line>
                     <polyline points="12 19 5 12 12 5"></polyline>
                  </svg>
                  Back
                </button>
              </div>
            @endif
            @yield('content')
          </div>
        </div>
      </div>
    </div>
  </div>

  <script src="https://unpkg.com/tabulator-tables@5.5.0/dist/js/tabulator.min.js"></script>
  <script src="{{ asset('js/tabulator-init.js') }}"></script>
  <script src="{{ asset('js/table-sorter.js') }}?v={{ filemtime(public_path('js/table-sorter.js')) }}"></script>
  <script src="{{ asset('js/table-filter.js') }}?v={{ filemtime(public_path('js/table-filter.js')) }}"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
  <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
  @include('partials.lr_pdf_runtime')
  <script>
    function toggleTheme() {
      const isDark = document.documentElement.classList.toggle('dark-mode');
      localStorage.setItem('theme', isDark ? 'dark' : 'light');
      updateThemeUI(isDark);
    }
    function updateThemeUI(isDark) {
      const themeIcon = document.getElementById('theme-icon');
      const headerThemeIcon = document.getElementById('header-theme-icon');
      const themeText = document.getElementById('theme-text');
      if (themeIcon) themeIcon.textContent = isDark ? '☀️' : '🌙';
      if (headerThemeIcon) headerThemeIcon.textContent = isDark ? '☀️' : '🌙';
      if (themeText) themeText.textContent = isDark ? 'Light Mode' : 'Dark Mode';
    }
    document.addEventListener('DOMContentLoaded', () => {
      updateThemeUI(document.documentElement.classList.contains('dark-mode'));
    });

    window.csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    window.logoutUrl = "{{ url('/logout') }}";

    @if(isset($pageData))
    window.serverPageData = @json($pageData);
    @endif

    document.addEventListener('DOMContentLoaded', () => {
      app.currentUser = {
        id:   {{ $authUser['id'] ?? 'null' }},
        name: '{{ addslashes($authUser["name"] ?? "Admin") }}',
        role: 'ADMIN'
      };
      app.currentLang = localStorage.getItem('pentapure_lang') || 'en';
      app.init();
    });
    function toggleAttMenu() {
      const menu = document.getElementById('att-submenu');
      const arrow = document.getElementById('att-arrow');
      const isOpen = menu.style.display !== 'none';
      menu.style.display = isOpen ? 'none' : 'block';
      arrow.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
    }
    function toggleStockMgmtMenu() {
      const menu = document.getElementById('stock-mgmt-submenu');
      const arrow = document.getElementById('stock-mgmt-arrow');
      if (!menu || !arrow) return;
      const isOpen = menu.style.display !== 'none';
      menu.style.display = isOpen ? 'none' : 'block';
      arrow.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
    }
    function toggleSubStockMgmtMenu() {
      const menu = document.getElementById('sub-stock-mgmt-submenu');
      const arrow = document.getElementById('sub-stock-mgmt-arrow');
      if (!menu || !arrow) return;
      const isOpen = menu.style.display !== 'none';
      menu.style.display = isOpen ? 'none' : 'block';
      arrow.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
    }
    function toggleSubVaultMgmtMenu() {
      const menu = document.getElementById('sub-vault-mgmt-submenu');
      const arrow = document.getElementById('sub-vault-mgmt-arrow');
      if (!menu || !arrow) return;
      const isOpen = menu.style.display !== 'none';
      menu.style.display = isOpen ? 'none' : 'block';
      arrow.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
    }
    function toggleSubAttMenu() {
      const menu = document.getElementById('sub-att-submenu');
      const arrow = document.getElementById('sub-att-arrow');
      if (!menu || !arrow) return;
      const isOpen = menu.style.display !== 'none';
      menu.style.display = isOpen ? 'none' : 'block';
      arrow.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
    }
    function toggleSidebarPanel(buttonEl) {
      if (!buttonEl) return;
      const group = buttonEl.closest('.sidebar-panel-group');
      if (!group) return;
      const menu = group.querySelector('.sidebar-panel-menu');
      if (!menu) return;
      const isOpen = menu.style.display !== 'none' && getComputedStyle(menu).display !== 'none';
      if (isOpen) {
        menu.style.display = 'none';
        buttonEl.classList.remove('is-open');
        group.classList.remove('is-open');
        buttonEl.setAttribute('aria-expanded', 'false');
      } else {
        menu.style.display = 'block';
        buttonEl.classList.add('is-open');
        group.classList.add('is-open');
        buttonEl.setAttribute('aria-expanded', 'true');
      }
    }
    function toggleVaultMgmtMenu() {
      const menu = document.getElementById('vault-mgmt-submenu');
      const arrow = document.getElementById('vault-mgmt-arrow');
      if (!menu || !arrow) return;
      const isOpen = menu.style.display !== 'none';
      menu.style.display = isOpen ? 'none' : 'block';
      arrow.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
    }
    function toggleVaultMenu() {
      const menu = document.getElementById('vault-submenu');
      const arrow = document.getElementById('vault-arrow');
      if (!menu || !arrow) return;
      const isOpen = menu.style.display !== 'none';
      menu.style.display = isOpen ? 'none' : 'block';
      arrow.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
    }
    // Auto-open if on an attendance sub-page
    if (window.location.pathname.includes('/attendance')) {
      document.addEventListener('DOMContentLoaded', () => {
        const menu = document.getElementById('att-submenu');
        const arrow = document.getElementById('att-arrow');
        if (menu) { menu.style.display = 'block'; arrow.style.transform = 'rotate(180deg)'; }
      });
    }
    // Auto-open if on a vault-hub or vault-management page
    if (window.location.pathname.includes('/vault-hub') || window.location.pathname.includes('/vault-management')) {
      document.addEventListener('DOMContentLoaded', () => {
        const menu = document.getElementById('vault-submenu');
        const arrow = document.getElementById('vault-arrow');
        if (menu && arrow) { menu.style.display = 'block'; arrow.style.transform = 'rotate(180deg)'; }
        const vMenu = document.getElementById('vault-mgmt-submenu');
        const vArrow = document.getElementById('vault-mgmt-arrow');
        if (vMenu && vArrow) { vMenu.style.display = 'block'; vArrow.style.transform = 'rotate(180deg)'; }
      });
    }
    function escapeHtml(value) {
      return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
      }[char]));
    }

    async function openLocationsAdminModal() {
      try {
        const response = await fetch(window.baseUrl + '/' + window.userSlug + '/api/locations');
        const data = await response.json();
        if (!data.success) throw new Error(data.message);
        
        const locs = data.locations;
        let listHtml = locs.map(loc => `
          <div style="display:flex; justify-content:space-between; align-items:center; background:rgba(255,255,255,0.05); padding:8px 12px; border-radius:8px; margin-bottom:6px;">
            <span style="font-weight:600; color:var(--primary-light);">${escapeHtml(loc.name)}</span>
          </div>
        `).join('') || '<p style="text-align:center;color:#8b949e;">No locations added yet.</p>';

        app.openModal(`
          <div class="card" style="margin:0; width:100%; max-width:400px; text-align:left;">
            <div class="card-title" style="margin-bottom:1rem; display:flex; justify-content:space-between; align-items:center;">
              <span>📍 Storage Locations</span>
              <button onclick="app.closeModal()" style="background:none; border:none; color:#8b949e; cursor:pointer; font-size:1.2rem;">&times;</button>
            </div>
            ${!window.isReadOnly ? `
            <div class="form-group" style="margin-bottom:1rem; display:flex; gap:8px;">
              <input type="text" id="new-location-name" placeholder="e.g. Warehouse C" style="flex:1; padding:0.6rem 0.8rem; border-radius:8px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
              <button class="btn" onclick="addLocation()" style="width:auto; padding:0.6rem 1rem;">Add</button>
            </div>
            ` : ''}
            <div style="max-height:250px; overflow-y:auto; padding-right:4px;">
              ${listHtml}
            </div>
          </div>
        `);
      } catch (e) {
        app.toast('Failed to load locations: ' + e.message, 'error');
      }
    }

    async function addLocation() {
      if (window.isReadOnly) {
        app.toast('You have View-Only permission. Adding locations is disabled.', 'warning');
        return;
      }
      const input = document.getElementById('new-location-name');
      const val = input ? input.value.trim() : '';
      if(!val) return app.toast('Enter location name', 'error');

      try {
        const response = await fetch(window.baseUrl + '/' + window.userSlug + '/locations', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': window.csrfToken },
          body: JSON.stringify({ name: val })
        });
        const data = await response.json().catch(() => ({}));
        if (response.ok && data.success) {
          app.toast('Location added');
          openLocationsAdminModal();
        } else {
          app.toast(data.message || 'Failed to add location', 'error');
        }
      } catch(e) {
        app.toast('Network error', 'error');
      }
    }
  </script>

  <!-- Scroll Position Restoration -->
  <script>
    window.addEventListener('beforeunload', function() {
        const mainContent = document.querySelector('.main-content');
        if (mainContent) {
            sessionStorage.setItem('adminScrollPosition', mainContent.scrollTop);
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        const mainContent = document.querySelector('.main-content');
        const savedScroll = sessionStorage.getItem('adminScrollPosition');
        if (mainContent && savedScroll) {
            // Use setTimeout to ensure rendering doesn't interfere
            setTimeout(() => {
                mainContent.scrollTop = parseInt(savedScroll, 10);
            }, 100);
        }
    });
  </script>
</body>
</html>
