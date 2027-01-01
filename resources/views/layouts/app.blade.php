<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="base-url" content="{{ url(request()->segment(1) . '/') }}">
  <script>
    window.baseUrl = '{{ url('') }}';
    window.userSlug = '{{ request()->segment(1) }}';
    window.isReadOnly = {{ !empty($isReadOnly) ? 'true' : 'false' }};
  </script>
  <title>PPF Factory Operations</title>
  <link rel="icon" type="image/png" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="shortcut icon" type="image/png" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="apple-touch-icon" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/tabulator-custom.css') }}">
  <!-- Select2 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
  <!-- Cropper.js -->
  <link rel="stylesheet" href="{{ asset('vendor/cropperjs/cropper.min.css') }}">
  <script src="{{ asset('vendor/cropperjs/cropper.min.js') }}"></script>
  <script src="{{ asset('js/image-cropper.js') }}?v={{ filemtime(public_path('js/image-cropper.js')) }}"></script>
  <!-- SweetAlert2 -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  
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
</head>
<body class="{{ str_contains(request()->path(), 'attendance') ? 'admin-mode attendance-mode' : '' }} {{ !empty($isReadOnly) ? 'is-read-only' : '' }}">
  <!-- Toast Notification Container -->
  <div id="toast-container"></div>

  <!-- Bottom Drawer -->
  <div id="bottom-drawer-overlay" class="bottom-drawer-overlay" onclick="if(event.target.id==='bottom-drawer-overlay') app.closeDrawer()">
    <div class="bottom-drawer" id="bottom-drawer">
      <div class="bottom-drawer-handle"></div>
      <div id="drawer-content"></div>
    </div>
  </div>

  <!-- Global Modal Overlay -->
  <div id="modal-overlay" class="modal-overlay" onclick="if(event.target.id==='modal-overlay') app.closeModal()">
    <div class="modal-content" id="modal-content">
    </div>
  </div>

  <div class="app-container" id="app-root">
    <div id="main-app" class="app-main-layout">

      <!-- Navigation (Sidebar on Desktop, Bottom on Mobile) -->
      <div class="bottom-nav" id="bottom-nav">
        @php
          $sessUser = session('auth_user') ?? (auth()->user() ? auth()->user()->toArray() : null);
          $role = strtolower($sessUser['role'] ?? 'user');
          if (in_array($role, ['sub_admin', 'multi_user'], true)) $role = 'admin';
          if (str_contains($role, 'stock_manager')) $role = 'stock_manager';
          if (str_contains($role, 'vault_hub')) $role = 'vault_hub';
          if (str_contains($role, 'cashier')) $role = 'cashier';
          if (str_contains($role, 'attendance')) $role = 'attendance';
          
          $prefix = request()->segment(1);
          $currentRoute = request()->segment(2) ?? 'home';
        @endphp

        <div class="nav-logo desktop-only">
          <img src="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}" alt="Logo">
          <span>PPF</span>
        </div>

        @if($role === 'vault_hub')
        <a href="{{ url($prefix . '/home') }}" class="nav-item {{ $currentRoute == 'home' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
          <span>Home</span>
        </a>
        <a href="{{ url($prefix . '/documents') }}" class="nav-item {{ $currentRoute == 'documents' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
          <span>Docs</span>
        </a>
        <a href="{{ url($prefix . '/action') }}" class="nav-item {{ $currentRoute == 'action' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
          <span>Add</span>
        </a>
        <a href="{{ url($prefix . '/reminders') }}" class="nav-item {{ in_array($currentRoute, ['reminders', 'history']) ? 'active' : '' }}" style="text-decoration:none; position:relative;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
          <span>Alerts</span>
          @if(($sidebarVaultAttentionCount ?? 0) > 0)
            <span style="position:absolute; top:2px; right:8px; background:#dc2626; color:#ffffff !important; font-size:10px; font-weight:700; padding:1px 5px; border-radius:10px; line-height:1;">{{ $sidebarVaultAttentionCount }}</span>
          @endif
        </a>
        <a href="{{ url($prefix . '/categories') }}" class="nav-item desktop-only {{ $currentRoute == 'categories' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>
          <span>Categories</span>
        </a>
        <a href="{{ url($prefix . '/profile') }}" class="nav-item {{ $currentRoute == 'profile' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
          <span>Profile</span>
        </a>
        @else
        <a href="{{ url($prefix . '/home') }}" class="nav-item {{ $currentRoute == 'home' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
          <span>Home</span>
        </a>
        <a href="{{ url($prefix . '/action') }}" class="nav-item {{ $currentRoute == 'action' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
          <span>{{ $role === 'stock_manager' ? 'Stock Action' : 'Action' }}</span>
        </a>
        @if($role === 'stock_manager')
        <a href="{{ url($prefix . '/stock') }}" class="nav-item {{ $currentRoute == 'stock' ? 'active' : '' }}" style="text-decoration:none;">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
          <span>Live Stock</span>
        </a>
        <a href="{{ url($prefix . '/po') }}" class="nav-item {{ $currentRoute == 'po' ? 'active' : '' }}" style="text-decoration:none; position:relative;">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
          <span>Purchase Orders</span>
          @if(($sidebarPendingPoCount ?? 0) > 0)
            <span style="position:absolute; top:2px; right:8px; background:#ef4444; color:#ffffff !important; font-size:10px; font-weight:700; padding:1px 5px; border-radius:10px; line-height:1;">{{ $sidebarPendingPoCount }}</span>
          @endif
        </a>
        @endif
        @if($role === 'cashier')
        <a href="{{ url($prefix . '/ledger') }}" class="nav-item {{ $currentRoute == 'ledger' ? 'active' : '' }}" style="text-decoration:none;">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
          <span>Report</span>
        </a>
        @elseif($role === 'dispatch')
        <a href="{{ url($prefix . '/history') }}" class="nav-item {{ $currentRoute == 'history' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
          <span>Dispatch History</span>
        </a>
        <a href="{{ url($prefix . '/report') }}" class="nav-item {{ $currentRoute == 'report' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
          <span>Order Report</span>
        </a>
        @else
        <a href="{{ url($prefix . '/history') }}" class="nav-item {{ $currentRoute == 'history' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
          <span>History</span>
        </a>
        @endif
        @if($role === 'attendance')
        <a href="{{ url($prefix . '/workers') }}" class="nav-item {{ $currentRoute == 'workers' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
          <span>Workers</span>
        </a>
        @endif
        <a href="{{ url($prefix . '/profile') }}" class="nav-item {{ $currentRoute == 'profile' ? 'active' : '' }}" style="text-decoration:none;">
          <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
          <span>Profile</span>
        </a>
        @endif

        <div class="nav-footer desktop-only">
          <button class="logout-btn" onclick="app.logout()">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            <span>Logout</span>
          </button>
        </div>
      </div>

      <div class="content-wrapper">
        <!-- Standard Header (Except Admin) -->
        <header id="app-header">
          <div class="user-info">
              @php
                $segments = [
                  'cashier' => ['Cashier', 'CASHIER'],
                  'sales' => ['Sales', 'SALES'],
                  'dispatch' => ['Dispatch', 'DISPATCH'],
                  'attendance' => ['Attendance', 'ATTENDANCE'],
                  'vault_hub' => ['Vault Hub', 'VAULT HUB'],
                  'stock_manager' => ['Stock Manager', 'STOCK MANAGER'],
                  'admin' => ['Admin', 'ADMIN'],
                  'sub_admin' => ['Sub Admin', 'SUB ADMIN'],
                  'multi_user' => ['Multi User', 'MULTI USER'],
                ];
                $userName = $sessUser['name'] ?? ($segments[$role][0] ?? 'User');
                $rawRole = $sessUser['role'] ?? ($segments[$role][1] ?? strtoupper($role));
                $userRole = match(strtoupper(trim($rawRole))) {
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
              @endphp
            <span class="user-name" id="current-user-name">{{ $userName }}</span>
            <span class="role-badge" id="current-user-role">{{ $userRole }}</span>
            @php
              $headerBranch = $sessUser['branch'] ?? null;
              if (empty($headerBranch) && isset($sessUser['id'])) {
                $dbUser = \App\Models\User::find($sessUser['id']);
                $headerBranch = $dbUser?->branch;
              }
            @endphp
            @if(!empty($headerBranch))
              <span class="branch-badge" id="current-user-branch" style="font-size:0.75rem; background:rgba(37,99,235,0.12); color:#2563eb; border:1px solid rgba(37,99,235,0.25); font-weight:700; padding:2px 8px; border-radius:12px; letter-spacing:0.3px; display:inline-flex; align-items:center; gap:4px;">
                📍 {{ strtoupper($headerBranch) }}
              </span>
            @endif
            @php
              $appUserPerms = $sessUser['permissions'] ?? [];
              if (is_string($appUserPerms)) {
                $appUserPerms = json_decode($appUserPerms, true) ?: [];
              }
              $appDeptIds = is_array($appUserPerms) ? array_values(array_filter($appUserPerms, fn($p) => is_numeric($p))) : [];
              $appDeptNames = !empty($appDeptIds) ? \App\Models\Department::whereIn('id', $appDeptIds)->pluck('name')->toArray() : [];
            @endphp
            @if(!empty($appDeptNames))
              <span class="dept-badge" title="Assigned Departments: {{ implode(', ', $appDeptNames) }}" style="font-size:0.75rem; background:rgba(16,185,129,0.15); color:#059669; border:1px solid rgba(16,185,129,0.3); font-weight:700; padding:2px 8px; border-radius:12px; letter-spacing:0.3px; display:inline-flex; align-items:center; gap:4px;">
                🏢 {{ count($appDeptNames) > 2 ? count($appDeptNames) . ' Depts' : implode(', ', $appDeptNames) }}
              </span>
            @endif
          </div>
          <div class="header-actions" style="display:flex; align-items:center;">
            <div id="notif-bell-container" style="position:relative; cursor:pointer; margin-right:15px; color:var(--text-main);" onclick="app.toggleNotifications()">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
              </svg>
              <span id="notif-badge" style="position:absolute; top:-5px; right:-5px; background:var(--danger); color:white; font-size:10px; padding:2px 5px; border-radius:10px; display:none; min-width:16px; text-align:center;">0</span>
            </div>
            <a href="{{ url($prefix . '/profile') }}" class="profile-link" style="color:var(--text-main);">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                <circle cx="12" cy="7" r="4"></circle>
              </svg>
            </a>
          </div>
        </header>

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

  <script src="https://unpkg.com/tabulator-tables@5.5.0/dist/js/tabulator.min.js"></script>
  <script src="{{ asset('js/tabulator-init.js') }}"></script>
  <script src="{{ asset('js/table-sorter.js') }}?v={{ filemtime(public_path('js/table-sorter.js')) }}"></script>
  <script src="{{ asset('js/table-filter.js') }}?v={{ filemtime(public_path('js/table-filter.js')) }}"></script>
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
  <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
  @include('partials.lr_pdf_runtime')
  <script>
    // ── CSRF for all fetch() calls ─────────────────────────────────────────
    window.csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    window.logoutUrl = "{{ url('/logout') }}";

    // ── Global Server Page Data ───────────────────────────────────────────
    window.serverPageData = {!! json_encode($pageData ?? []) !!};

    // ── Set auth user ─────────────────────────────────────────────────────
    document.addEventListener('DOMContentLoaded', () => {
      const role    = "{{ $sessUser['role'] ?? '' }}";
      const userId  = {{ $sessUser['id'] ?? 'null' }};
      const name    = "{{ $sessUser['name'] ?? '' }}";
      app.currentUser = {
        id: userId, name: name, role: role
      };
      const lang = localStorage.getItem('pentapure_lang') || 'en';
      app.currentLang = lang;
      app.refreshAppTranslatables();
    });
  </script>
</body>
</html>
