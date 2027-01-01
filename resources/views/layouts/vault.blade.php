<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $pageTitle ?? 'Dashboard' }} — Company Vault | Pentapure</title>
  <link rel="icon" type="image/png" href="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  @if(is_file(public_path('css/vault.css')))
    <style>{!! file_get_contents(public_path('css/vault.css')) !!}</style>
  @else
    <link rel="stylesheet" href="{{ asset('css/vault.css') }}">
  @endif
  <script>
    window.csrfToken = '{{ csrf_token() }}';
    window.vaultBaseUrl = '{{ url($vaultBasePath ?? "/vault_hub") }}';
    if (window.location.protocol === 'https:' && window.vaultBaseUrl.startsWith('http://')) {
      window.vaultBaseUrl = 'https://' + window.vaultBaseUrl.slice(7);
    }
    window.isReadOnly = {{ !empty($isReadOnly) ? 'true' : 'false' }};
    window.vaultTodayIso = '{{ \App\Models\VaultDocument::todayIst()->toDateString() }}';
    window.vaultTodayPretty = '{{ \App\Models\VaultDocument::todayIst()->format("d M Y") }}';
    window.vaultActiveCategoryId = {{ isset($activeCategory) && $activeCategory ? (int)$activeCategory->id : 'null' }};
  </script>
</head>
<body class="cv-body">
  @php
    $vaultUser = $authUser ?? session('auth_user') ?? [];
    $userName = $vaultUser['name'] ?? 'Vault Manager';
    $userRoleRaw = strtoupper((string) ($vaultUser['role'] ?? 'VAULT_HUB'));
    $userRoleDisplay = match ($userRoleRaw) {
        'ADMIN' => 'Admin',
        'SUB_ADMIN' => 'Sub-Admin',
        'MULTI_USER' => 'Multi User',
        'VAULT_HUB' => 'Vault Manager',
        default => ucwords(strtolower(str_replace('_', ' ', $userRoleRaw))),
    };
    $initials = collect(explode(' ', trim($userName)))
        ->filter()
        ->take(2)
        ->map(fn ($w) => strtoupper(substr($w, 0, 1)))
        ->implode('') ?: 'VM';
    $base = $vaultBasePath ?? '/vault_hub';
    $active = $activeVaultPage ?? 'dashboard';
    $unreadCount = (int) ($vaultUnreadNotifCount ?? 0);
    $isAdminOrSub = in_array($userRoleRaw, ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'], true);
    $adminSlug = $vaultUser['login_slug'] ?? strtolower($userRoleRaw);
    $searchAction = in_array($active, ['certificates', 'insurance', 'other-documents'], true)
        ? url($base . '/' . $active)
        : url($base . '/home');

    $rawVaultPerms = $vaultUser['permissions'] ?? [];
    if (is_string($rawVaultPerms)) {
        $rawVaultPerms = json_decode($rawVaultPerms, true) ?: [];
    }
    $normVaultPerms = is_array($rawVaultPerms)
        ? array_map(fn ($p) => is_string($p) ? strtolower(trim($p)) : $p, $rawVaultPerms)
        : [];
    $hasGranularVaultPerms = in_array($userRoleRaw, ['SUB_ADMIN', 'MULTI_USER', 'VAULT_HUB'], true)
        && !empty($normVaultPerms)
        && !in_array('can_manage', $normVaultPerms, true);
    $canVaultPage = function (string $key) use ($userRoleRaw, $hasGranularVaultPerms, $normVaultPerms): bool {
        if ($userRoleRaw === 'ADMIN' || !$hasGranularVaultPerms) {
            return true;
        }
        return in_array('view_' . $key, $normVaultPerms, true)
            || in_array('edit_' . $key, $normVaultPerms, true)
            || in_array($key, $normVaultPerms, true)
            || in_array('admin_company_vault', $normVaultPerms, true);
    };
  @endphp

  <div class="cv-toast-wrap" id="cv-toast-wrap" aria-live="polite"></div>
  <div class="cv-sidebar-backdrop" id="cv-sidebar-backdrop" role="button" tabindex="0" aria-label="Close navigation menu" onclick="cvCloseMobileSidebar()" onkeydown="if(event.key==='Enter'||event.key===' ')cvCloseMobileSidebar()"></div>

  <div class="cv-shell" id="cv-shell">
    {{-- LEFT WHITE SIDEBAR — EXACTLY 3 GROUPS & 6 MAIN PAGES --}}
    <aside class="cv-sidebar" id="cv-sidebar" aria-label="Company Vault Navigation">
      <div class="cv-brand">
        <div class="cv-brand-shield">
          <img src="{{ asset('logo.png') }}?v={{ filemtime(public_path('logo.png')) }}" alt="PPF Logo" class="cv-brand-logo">
        </div>
        <div class="cv-brand-text">
          <div class="cv-brand-title">Company Vault</div>
          <div class="cv-brand-sub">Pentapure Portal</div>
        </div>
        <button type="button" class="cv-sidebar-close-mobile" onclick="cvCloseMobileSidebar()" aria-label="Close menu">&times;</button>
      </div>

      <nav class="cv-nav">
        @if($canVaultPage('vault_hub_home'))
        <div class="cv-nav-group">
          <div class="cv-nav-group-label">Overview</div>
          <a href="{{ url($base . '/home') }}" class="cv-nav-link {{ $active === 'dashboard' ? 'active' : '' }}" title="Dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="14" width="7" height="7" rx="1.5"></rect><rect x="3" y="14" width="7" height="7" rx="1.5"></rect></svg>
            <span class="cv-nav-label">Dashboard</span>
          </a>
        </div>
        @endif

        @if($canVaultPage('vault_hub_certificates') || $canVaultPage('vault_hub_insurance') || $canVaultPage('vault_hub_other_documents'))
        <div class="cv-nav-group">
          <div class="cv-nav-group-label">Document Vaults</div>
          @if($canVaultPage('vault_hub_certificates'))
          <a href="{{ url($base . '/certificates') }}" class="cv-nav-link {{ $active === 'certificates' ? 'active' : '' }}" title="Certificates & Licenses">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="7" y1="9" x2="17" y2="9"></line><line x1="7" y1="13" x2="13" y2="13"></line></svg>
            <span class="cv-nav-label">Certificates &amp; Licenses</span>
          </a>
          @endif
          @if($canVaultPage('vault_hub_insurance'))
          <a href="{{ url($base . '/insurance') }}" class="cv-nav-link {{ $active === 'insurance' ? 'active' : '' }}" title="Insurance">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
            <span class="cv-nav-label">Insurance</span>
          </a>
          @endif
          @if($canVaultPage('vault_hub_other_documents'))
          <a href="{{ url($base . '/other-documents') }}" class="cv-nav-link {{ $active === 'other-documents' ? 'active' : '' }}" title="Other Documents">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
            <span class="cv-nav-label">Other Documents</span>
          </a>
          @endif
        </div>
        @endif

        @if($canVaultPage('vault_hub_notifications') || $canVaultPage('vault_hub_activity_log'))
        <div class="cv-nav-group">
          <div class="cv-nav-group-label">Monitoring</div>
          @if($canVaultPage('vault_hub_notifications'))
          <a href="{{ url($base . '/notifications') }}" class="cv-nav-link {{ $active === 'notifications' ? 'active' : '' }}" title="Notifications">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
            <span class="cv-nav-label">Notifications</span>
            @if($unreadCount > 0)
              <span class="cv-nav-badge" id="cv-sidebar-notif-badge">{{ $unreadCount }}</span>
            @endif
          </a>
          @endif
          @if($canVaultPage('vault_hub_activity_log'))
          <a href="{{ url($base . '/activity-log') }}" class="cv-nav-link {{ $active === 'activity-log' ? 'active' : '' }}" title="Activity Log">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span class="cv-nav-label">Activity Log</span>
          </a>
          @endif
        </div>
        @endif
      </nav>

      <div class="cv-sidebar-footer">
        <div class="cv-user-card">
          <div class="cv-avatar">{{ $initials }}</div>
          <div class="cv-user-meta">
            <div class="cv-user-name">{{ $userName }}</div>
            <div class="cv-user-role">{{ $userRoleDisplay }}</div>
          </div>
        </div>
        <form method="POST" action="{{ url('/logout') }}">
          @csrf
          <button type="submit" class="cv-logout-btn" title="Sign Out">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            <span class="cv-logout-label">Sign Out</span>
          </button>
        </form>
      </div>
    </aside>

    {{-- MAIN WORKSPACE --}}
    <div class="cv-main">
      <header class="cv-topbar">
        <div class="cv-topbar-left">
          <button type="button" class="cv-icon-btn cv-mobile-menu-btn" onclick="cvOpenMobileSidebar()" aria-label="Open menu">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
          </button>
          <button type="button" class="cv-icon-btn cv-desktop-collapse-btn" onclick="cvToggleDesktopSidebar()" aria-label="Toggle sidebar" title="Collapse / Expand Sidebar">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line></svg>
          </button>

          <nav class="cv-breadcrumb" aria-label="Breadcrumb">
            @foreach(($breadcrumbs ?? ['Dashboard', 'All Company Documents']) as $idx => $crumb)
              @if($idx > 0)
                <span class="cv-breadcrumb-sep">/</span>
              @endif
              @if($loop->last)
                <strong>{{ $crumb }}</strong>
              @else
                <span class="cv-breadcrumb-parent">{{ $crumb }}</span>
              @endif
            @endforeach
          </nav>
        </div>

        <div class="cv-topbar-right">
          <form method="GET" action="{{ $searchAction }}" class="cv-global-search" role="search">
            <svg class="cv-global-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <input type="search" name="search" value="{{ request('search', '') }}" placeholder="Search documents, policy numbers, categories..." aria-label="Search documents">
          </form>

          <div class="cv-topbar-actions">
            @if($isAdminOrSub)
              <a href="{{ url('/' . $adminSlug . '/home') }}" class="cv-btn cv-btn-secondary cv-btn-sm" title="Return to Pentapure ERP">
                &larr; ERP
              </a>
            @endif

            <a href="{{ url($base . '/notifications') }}" class="cv-icon-btn" title="Notifications" aria-label="Notifications">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
              @if($unreadCount > 0)
                <span class="cv-bell-badge" id="cv-header-notif-badge">{{ $unreadCount }}</span>
              @endif
            </a>

            @if(empty($isReadOnly))
              <button type="button" class="cv-btn cv-btn-primary" onclick="cvOpenUploadModal(window.vaultActiveCategoryId)">
                <span>+ Upload <span class="cv-upload-label-hide-xs">Document</span></span>
              </button>
            @endif

            <div class="cv-avatar cv-avatar-topbar" title="{{ $userName }} ({{ $userRoleDisplay }})">
              {{ $initials }}
            </div>
          </div>
        </div>
      </header>

      <main class="cv-content">
        @if(session('success'))
          <div class="cv-flash cv-flash-success">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;color:inherit;cursor:pointer;font-size:1.1rem;font-weight:700;" aria-label="Dismiss">&times;</button>
          </div>
        @endif
        @if(session('error'))
          <div class="cv-flash cv-flash-error">
            <span>{{ session('error') }}</span>
            <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;color:inherit;cursor:pointer;font-size:1.1rem;font-weight:700;" aria-label="Dismiss">&times;</button>
          </div>
        @endif

        @yield('content')
      </main>
    </div>
  </div>

  @include('vault_hub.partials.modals')

  <script>
    window.cvIsUppercaseTarget = function(el) {
      if (!el || el.readOnly || el.disabled) return false;
      if (typeof el.hasAttribute === 'function' && el.hasAttribute('data-no-uppercase')) return false;
      const tag = (el.tagName || '').toUpperCase();
      if (tag === 'TEXTAREA') return true;
      if (tag === 'INPUT') {
        const type = (el.type || 'text').toLowerCase();
        return type === 'text' || type === 'search';
      }
      return false;
    };

    window.cvApplyUppercaseValue = function(el) {
      if (!window.cvIsUppercaseTarget(el) || typeof el.value !== 'string') return;
      const upper = el.value.toUpperCase();
      if (el.value === upper) return;
      let start = null;
      let end = null;
      const isFocused = document.activeElement === el;
      if (isFocused) {
        try {
          start = el.selectionStart;
          end = el.selectionEnd;
        } catch (err) {}
      }
      el.value = upper;
      if (isFocused && start !== null && end !== null && typeof el.setSelectionRange === 'function') {
        try {
          el.setSelectionRange(start, end);
        } catch (err) {}
      }
    };

    window.cvForceUppercaseForm = function(root) {
      if (!root || typeof root.querySelectorAll !== 'function') return;
      root.querySelectorAll('input, textarea').forEach(window.cvApplyUppercaseValue);
    };

    document.addEventListener('input', function(e) {
      window.cvApplyUppercaseValue(e.target);
    });
    document.addEventListener('change', function(e) {
      window.cvApplyUppercaseValue(e.target);
    });
    document.addEventListener('submit', function(e) {
      window.cvForceUppercaseForm(e.target);
    });

    function cvToggleDesktopSidebar() {
      const shell = document.getElementById('cv-shell');
      const collapsed = shell.classList.toggle('sidebar-collapsed');
      localStorage.setItem('cv_sidebar_collapsed', collapsed ? '1' : '0');
    }
    function cvOpenMobileSidebar() {
      document.getElementById('cv-sidebar').classList.add('mobile-open');
      document.getElementById('cv-sidebar-backdrop').classList.add('open');
      document.body.style.overflow = 'hidden';
    }
    function cvCloseMobileSidebar() {
      document.getElementById('cv-sidebar').classList.remove('mobile-open');
      document.getElementById('cv-sidebar-backdrop').classList.remove('open');
      document.body.style.overflow = '';
    }
    document.addEventListener('DOMContentLoaded', function() {
      window.cvForceUppercaseForm(document);
      if (window.innerWidth > 1100 && localStorage.getItem('cv_sidebar_collapsed') === '1') {
        document.getElementById('cv-shell').classList.add('sidebar-collapsed');
      }
      window.addEventListener('resize', function() {
        if (window.innerWidth > 1100) {
          cvCloseMobileSidebar();
        }
      });
      document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
          cvCloseMobileSidebar();
          ['cv-upload-modal', 'cv-version-modal', 'cv-renew-modal', 'cv-stop-modal', 'cv-preview-modal'].forEach(cvCloseModal);
        }
      });
    });
  </script>
</body>
</html>
