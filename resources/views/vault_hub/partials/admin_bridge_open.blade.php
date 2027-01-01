@php
  $rawVaultCss = is_file(public_path('css/vault.css')) ? file_get_contents(public_path('css/vault.css')) : '';
  $startMarker = strpos($rawVaultCss, '.cv-content {');
  $vaultComponentsCss = $startMarker !== false ? substr($rawVaultCss, $startMarker) : $rawVaultCss;
  $curSearchAction = in_array($activeVaultPage ?? '', ['certificates', 'insurance', 'other-documents'], true)
      ? url(($vaultBasePath ?? '/admin/vault-hub') . '/' . $activeVaultPage)
      : url(($vaultBasePath ?? '/admin/vault-hub') . '/home');
@endphp

<script>
  window.csrfToken = '{{ csrf_token() }}';
  window.vaultBaseUrl = '{{ url($vaultBasePath ?? "/admin/vault-hub") }}';
  if (window.location.protocol === 'https:' && window.vaultBaseUrl.startsWith('http://')) {
    window.vaultBaseUrl = 'https://' + window.vaultBaseUrl.slice(7);
  }
  window.isReadOnly = {{ !empty($isReadOnly) ? 'true' : 'false' }};
  window.vaultTodayIso = '{{ \App\Models\VaultDocument::todayIst()->toDateString() }}';
  window.vaultTodayPretty = '{{ \App\Models\VaultDocument::todayIst()->format("d M Y") }}';
  window.vaultActiveCategoryId = {{ isset($activeCategory) && $activeCategory ? (int) $activeCategory->id : 'null' }};
</script>

<style>
  .cv-admin-embedded,
  .cv-modal-backdrop {
    --cv-yellow: #F4B400;
    --cv-yellow-hover: #E0A300;
    --cv-yellow-light: #FFF8E1;
    --cv-yellow-border: #F3DC9B;
    --cv-yellow-gradient: linear-gradient(135deg, #F4B400 0%, #FFCC29 100%);
    --cv-yellow-ink: #141414;
    --cv-canvas: #F6F5F1;
    --cv-surface: #FFFFFF;
    --cv-surface-subtle: #FAF9F6;
    --cv-surface-muted: #F4F2EC;
    --cv-border: #E8E4DA;
    --cv-border-soft: #F2EFE7;
    --cv-border-strong: #DCD7CA;
    --cv-text: #141414;
    --cv-text-secondary: #525252;
    --cv-text-muted: #737373;
    --cv-amber: #B45309;
    --cv-amber-bg: #FEF3C7;
    --cv-green: #15803D;
    --cv-green-bg: #DCFCE7;
    --cv-red: #DC2626;
    --cv-red-dark: #B91C1C;
    --cv-red-bg: #FEE2E2;
    --cv-slate: #4B5563;
    --cv-slate-bg: #F3F4F6;
    --cv-shadow-xs: 0 1px 2px rgba(17, 17, 17, 0.04);
    --cv-shadow-sm: 0 1px 3px rgba(17, 17, 17, 0.05), 0 1px 2px rgba(17, 17, 17, 0.03);
    --cv-shadow-md: 0 8px 24px rgba(17, 17, 17, 0.08);
    --cv-shadow-lg: 0 24px 64px rgba(17, 17, 17, 0.22);
    --cv-radius-sm: 8px;
    --cv-radius: 12px;
    --cv-radius-lg: 14px;
    color: var(--cv-text);
    text-transform: uppercase;
  }

  html.dark-mode .cv-admin-embedded,
  html.dark-mode .cv-modal-backdrop {
    --cv-canvas: #020617;
    --cv-surface: #1E293B;
    --cv-surface-subtle: #162032;
    --cv-surface-muted: #0F172A;
    --cv-border: #334155;
    --cv-border-soft: #263449;
    --cv-border-strong: #475569;
    --cv-text: #F8FAFC;
    --cv-text-secondary: #CBD5E1;
    --cv-text-muted: #94A3B8;
    --cv-amber-bg: rgba(245, 158, 11, 0.16);
    --cv-amber: #FBBF24;
    --cv-green-bg: rgba(34, 197, 94, 0.16);
    --cv-green: #4ADE80;
    --cv-red-bg: rgba(220, 38, 38, 0.18);
  }

  {!! $vaultComponentsCss !!}

  .cv-admin-embedded .cv-content {
    padding: 0.5rem 0 2.5rem;
    max-width: none;
    width: 100%;
    margin: 0;
  }
  .cv-admin-embedded *,
  .cv-modal-backdrop * {
    box-sizing: border-box;
    text-transform: uppercase;
  }
  .cv-admin-embedded input[type="email"],
  .cv-admin-embedded input[type="password"],
  .cv-admin-embedded [data-no-uppercase],
  .cv-modal-backdrop input[type="email"],
  .cv-modal-backdrop input[type="password"],
  .cv-modal-backdrop [data-no-uppercase] {
    text-transform: none;
  }
  .cv-admin-embedded button:not(.cv-full-btn),
  .cv-modal-backdrop button {
    width: auto !important;
  }
  .cv-admin-embedded input,
  .cv-admin-embedded select,
  .cv-admin-embedded textarea,
  .cv-modal-backdrop input,
  .cv-modal-backdrop select,
  .cv-modal-backdrop textarea {
    color: var(--cv-text) !important;
    -webkit-text-fill-color: var(--cv-text) !important;
    background: var(--cv-surface) !important;
    border-color: var(--cv-border-strong) !important;
  }
  .cv-admin-embedded .cv-filter-bar .cv-input,
  .cv-admin-embedded .cv-filter-bar .cv-select {
    width: auto !important;
  }
  .cv-admin-vault-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 16px;
    padding: 14px 16px;
    background: var(--cv-surface);
    border: 1.5px solid var(--cv-border);
    border-radius: 12px;
    box-shadow: var(--cv-shadow-xs);
  }
  .cv-admin-vault-title-wrap {
    display: flex;
    flex-direction: column;
    gap: 3px;
  }
  .cv-admin-vault-heading {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 800;
    color: var(--cv-text) !important;
  }
  .cv-admin-vault-crumbs {
    font-size: 0.75rem;
    color: var(--cv-text-muted) !important;
    font-weight: 600;
  }
  .cv-admin-vault-tools {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
  }
  .cv-admin-vault-search {
    display: flex;
    align-items: center;
    gap: 6px;
  }
  .cv-admin-vault-search input {
    width: 240px !important;
    height: 36px;
    padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--cv-border-strong);
    font-size: 0.8rem;
    font-weight: 600;
  }
  @media (max-width: 768px) {
    .cv-admin-vault-topbar,
    .cv-admin-vault-tools,
    .cv-admin-vault-search {
      width: 100%;
    }
    .cv-admin-vault-search input {
      width: 100% !important;
      flex: 1;
    }
  }
</style>

<div class="cv-toast-wrap" id="cv-toast-wrap" aria-live="polite"></div>

<div class="cv-admin-embedded">
  <div class="cv-content">
    <div class="cv-admin-vault-topbar">
      <div class="cv-admin-vault-title-wrap">
        <div class="cv-admin-vault-crumbs">{{ implode(' / ', $breadcrumbs ?? ['Company Vault', $pageTitle ?? 'Dashboard']) }}</div>
        <h2 class="cv-admin-vault-heading">{{ $pageTitle ?? 'Company Vault' }}</h2>
      </div>
      <div class="cv-admin-vault-tools">
        @if(in_array($activeVaultPage ?? '', ['dashboard', 'certificates', 'insurance', 'other-documents'], true))
          <form method="GET" action="{{ $curSearchAction }}" class="cv-admin-vault-search" role="search">
            <input type="search" name="search" value="{{ request('search', '') }}" placeholder="Search documents, policy no...">
            <button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm" style="height:36px;">Search</button>
          </form>
        @endif
        @php
          $vaultBridgeUser = session('auth_user') ?? [];
          $vaultBridgeRole = strtoupper((string) ($vaultBridgeUser['role'] ?? ''));
          $vaultBridgePerms = $vaultBridgeUser['permissions'] ?? [];
          if (is_string($vaultBridgePerms)) {
              $vaultBridgePerms = json_decode($vaultBridgePerms, true) ?: [];
          }
          $vaultBridgeNorm = is_array($vaultBridgePerms) ? array_map(fn($p) => strtolower(trim((string) $p)), $vaultBridgePerms) : [];
          $canSeeVaultMgmtBtn = $vaultBridgeRole === 'ADMIN'
              || in_array('can_manage', $vaultBridgeNorm, true)
              || ($vaultBridgeRole !== 'MULTI_USER' ? (
                  in_array('view_admin_company_vault', $vaultBridgeNorm, true) || in_array('edit_admin_company_vault', $vaultBridgeNorm, true)
                  || in_array('view_vault_hub_home', $vaultBridgeNorm, true) || in_array('edit_vault_hub_home', $vaultBridgeNorm, true)
              ) : (
                  in_array('view_admin_company_vault', $vaultBridgeNorm, true) || in_array('edit_admin_company_vault', $vaultBridgeNorm, true)
              ));
        @endphp
        @if($canSeeVaultMgmtBtn)
        <a href="{{ url('/' . (request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1)) . '/vault-management') }}" class="cv-btn cv-btn-secondary cv-btn-sm" style="height:36px;">
          All-in-One Overview
        </a>
        @endif
        @if(empty($isReadOnly) && in_array($activeVaultPage ?? '', ['dashboard', 'certificates', 'insurance', 'other-documents'], true))
          <button type="button" class="cv-btn cv-btn-primary cv-btn-sm" style="height:36px;" onclick="cvOpenUploadModal(window.vaultActiveCategoryId)">
            + Upload Document
          </button>
        @endif
      </div>
    </div>

    @if(session('success'))
      <div class="cv-flash cv-flash-success" style="margin-bottom:14px;">
        <span>{{ session('success') }}</span>
        <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;color:inherit;cursor:pointer;font-size:1.1rem;font-weight:700;" aria-label="Dismiss">&times;</button>
      </div>
    @endif
    @if(session('error'))
      <div class="cv-flash cv-flash-error" style="margin-bottom:14px;">
        <span>{{ session('error') }}</span>
        <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;color:inherit;cursor:pointer;font-size:1.1rem;font-weight:700;" aria-label="Dismiss">&times;</button>
      </div>
    @endif
