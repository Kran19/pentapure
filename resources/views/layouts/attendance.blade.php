<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="base-url" content="{{ url(request()->segment(1) . '/') }}">
  <script>
    window.baseUrl = '{{ url('') }}';
    window.userSlug = '{{ (request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1)) ?? 'attendance' }}';
    window.isReadOnly = {{ !empty($isReadOnly) ? 'true' : 'false' }};
  </script>
  <link rel="icon" type="image/png" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="shortcut icon" type="image/png" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="apple-touch-icon" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
  <script src="{{ asset('js/admin-sidebar.js') }}?v={{ filemtime(public_path('js/admin-sidebar.js')) }}" defer></script>
  <link rel="stylesheet" href="{{ asset('css/tabulator-custom.css') }}">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="admin-mode attendance-mode {{ !empty($isReadOnly) ? 'is-read-only' : '' }}">
  <div id="toast-container"></div>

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
          $headerUser = session('auth_user') ?? (auth()->user() ? auth()->user()->toArray() : null);
          $userName = $headerUser['name'] ?? 'User';
          $rawRole = $headerUser['role'] ?? 'ATTENDANCE';
          $roleLabel = match(strtoupper(trim($rawRole))) {
              'ADMIN' => 'ADMIN',
              'SUB_ADMIN', 'SUBADMIN' => 'SUB ADMIN',
              'MULTI_USER', 'MULTIUSER' => 'MULTI USER',
              'STOCK_MANAGER', 'STOCK MANAGEMENT' => 'STOCK MANAGER',
              'CASHIER', 'FINANCE' => 'CASHIER',
              'SALES' => 'SALES',
              'DISPATCH' => 'DISPATCH',
              'ATTENDANCE' => 'ATTENDANCE',
              default => str_replace('_', ' ', strtoupper($rawRole)),
          };
        @endphp

        <div id="admin-mobile-header" class="admin-mobile-header" style="justify-content:space-between; padding:0.4rem 1rem 0.4rem 52px;">
          <div class="user-info" style="display:flex; flex-direction:column; gap:2px; text-align:left;">
            <span class="user-name" style="font-size:0.92rem; font-weight:700; color:var(--text-main); line-height:1.2;">{{ $userName }}</span>
            <span class="role-badge" style="font-size:0.65rem; background:var(--primary); color:#000000; font-weight:700; padding:2px 7px; border-radius:20px; text-transform:uppercase; letter-spacing:0.5px; width:fit-content; line-height:1.2;">{{ $roleLabel }}</span>
          </div>
        </div>

        <!-- Sidebar -->
        <div id="admin-sidebar" class="admin-sidebar">
          <div style="text-align:center;padding:1rem 1rem 0.5rem;">
            <img src="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}" alt="Logo"
              style="width:80px;object-fit:contain;margin-bottom:0.5rem;">
          </div>
          <div style="padding:0 1rem 1rem;font-size:1rem;font-weight:bold;color:var(--dark-brand);
            border-bottom:1px solid var(--glass-border);display:flex;justify-content:space-between;align-items:center;white-space:nowrap;">
            <div>Attendance <span style="color:var(--secondary)">System</span></div>
            <svg class="admin-close-btn" width="24" height="24" viewBox="0 0 24 24" fill="none"
              stroke="currentColor" stroke-width="2" role="button" aria-label="Close menu"
              onclick="closeAdminSidebar()">
              <line x1="18" y1="6" x2="6" y2="18"></line>
              <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
          </div>

          @php $seg = request()->segment(2) ?? 'home'; @endphp

          <a href="{{ url(request()->segment(1) . '/home') }}" class="nav-item {{ $seg=='home'?'active':'' }}">
            📊 Dashboard
          </a>
          <a href="{{ url(request()->segment(1) . '/daily') }}" class="nav-item {{ $seg=='daily'?'active':'' }}" style="display:flex; justify-content:space-between; align-items:center;">
            <span>📅 Daily Attendance</span>
            @if(($sidebarPendingAttendanceCount ?? 0) > 0)
              <span class="sidebar-badge badge-warning">{{ $sidebarPendingAttendanceCount }}</span>
            @endif
          </a>
          <a href="{{ url(request()->segment(1) . '/departments') }}" class="nav-item {{ $seg=='departments'?'active':'' }}">
            🏢 Departments
          </a>
          <a href="{{ url(request()->segment(1) . '/reports') }}" class="nav-item {{ $seg=='reports'?'active':'' }}">
            📑 Reports
          </a>
          <a href="{{ url(request()->segment(1) . '/workers') }}" class="nav-item {{ $seg=='workers'?'active':'' }}">
            👷‍♂️ Workers Master
          </a>
          <a href="{{ url(request()->segment(1) . '/profile') }}" class="nav-item {{ $seg=='profile'?'active':'' }}">
            👤 Profile
          </a>

          <!-- Logout -->
          <div style="margin-top:auto;border-top:1px solid var(--glass-border);padding-top:0.5rem;">
            <form method="POST" action="{{ url('/logout') }}" style="margin:0;">
              @csrf
              <button type="submit" class="nav-item"
                style="width:100%;background:none;border:none;cursor:pointer;color:var(--danger);display:flex;align-items:center;gap:0.75rem;padding:0.85rem 1.2rem;font-size:1rem;">
                🚪 Logout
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
            </div>
            <div class="header-actions" style="display:flex; align-items:center;">
              <a href="{{ url(request()->segment(1) . '/notifications') }}" id="notif-bell-container" style="position:relative; cursor:pointer; color:var(--text-main); text-decoration:none; display:flex; align-items:center;" title="Notifications">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                  <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                </svg>
              </a>
            </div>
          </header>

          <!-- Content -->
          <div class="main-content" id="content-area">
            @php 
              $seg2 = request()->segment(2) ?? 'home';
            @endphp
            @if(!in_array($seg2, ['home', 'dashboard']))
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
  <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
  <script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    window.csrfToken = csrfToken;
    window.logoutUrl = "{{ url('/logout') }}";
  </script>
</body>
</html>
