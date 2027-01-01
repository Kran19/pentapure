@php
  $useAdminShell = in_array(strtoupper((string)(session('auth_user')['role'] ?? '')), ['ADMIN', 'SUB_ADMIN', 'MULTI_USER'], true)
      || str_starts_with(strtolower((string)(request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1))), 'admin')
      || str_starts_with(strtolower((string)(request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1))), 'sub_admin')
      || str_starts_with(strtolower((string)(request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1))), 'multi_user');
@endphp
@extends($useAdminShell ? 'layouts.admin' : 'layouts.vault')

@section('content')
@if($useAdminShell)
  @include('vault_hub.partials.admin_bridge_open')
@endif
{{-- A. FOUR PDF-EXACT 2-ROW KPI CARDS WITH STATUS PILLS --}}
<div class="cv-kpi-grid">
  <a href="{{ url($vaultBasePath . '/home') }}" class="cv-kpi-card">
    <div class="cv-kpi-top">
      <span class="cv-kpi-label">Total Documents</span>
      <span class="cv-kpi-icon" style="background:#FFF8E1; color:#9A5B00;">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
      </span>
    </div>
    <div class="cv-kpi-bottom">
      <span class="cv-kpi-value">{{ $kpis['totalDocuments'] }}</span>
      <span class="cv-kpi-pill" style="background:#F4F2EC; color:#525252;">All Vaults</span>
    </div>
  </a>

  <a href="{{ url($vaultBasePath . '/home?status=expiring_soon') }}" class="cv-kpi-card">
    <div class="cv-kpi-top">
      <span class="cv-kpi-label">Expiring in 15 Days</span>
      <span class="cv-kpi-icon" style="background:#FEF3C7; color:#D97706;">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
      </span>
    </div>
    <div class="cv-kpi-bottom">
      <span class="cv-kpi-value" style="color:{{ $kpis['expiringIn15Days'] > 0 ? '#D97706' : 'var(--cv-text)' }};">{{ $kpis['expiringIn15Days'] }}</span>
      @if($kpis['expiringIn15Days'] > 0)
        <span class="cv-kpi-pill" style="background:#FEF3C7; color:#9A5B00;">Requires Attention</span>
      @else
        <span class="cv-kpi-pill" style="background:#F4F2EC; color:#525252;">All Clear</span>
      @endif
    </div>
  </a>

  <a href="{{ url($vaultBasePath . '/home?status=expired') }}" class="cv-kpi-card">
    <div class="cv-kpi-top">
      <span class="cv-kpi-label">Expired</span>
      <span class="cv-kpi-icon" style="background:#FEE2E2; color:#DC2626;">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line></svg>
      </span>
    </div>
    <div class="cv-kpi-bottom">
      <span class="cv-kpi-value" style="color:{{ $kpis['expiredDocuments'] > 0 ? '#DC2626' : 'var(--cv-text)' }};">{{ $kpis['expiredDocuments'] }}</span>
      @if($kpis['expiredDocuments'] > 0)
        <span class="cv-kpi-pill" style="background:#FEE2E2; color:#B91C1C;">Action Needed</span>
      @else
        <span class="cv-kpi-pill" style="background:#F4F2EC; color:#525252;">All Clear</span>
      @endif
    </div>
  </a>

  <a href="{{ url($vaultBasePath . '/home') }}" class="cv-kpi-card">
    <div class="cv-kpi-top">
      <span class="cv-kpi-label">Uploaded This Month</span>
      <span class="cv-kpi-icon" style="background:#DCFCE7; color:#15803D;">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
      </span>
    </div>
    <div class="cv-kpi-bottom">
      <span class="cv-kpi-value">{{ $kpis['uploadedThisMonth'] }}</span>
      <span class="cv-kpi-pill" style="background:#DCFCE7; color:#15803D;">This Month</span>
    </div>
  </a>
</div>

{{-- B. PDF-EXACT EXPIRY REMINDERS — URGENT ACTION REQUIRED STRIP --}}
<div class="cv-reminder-card">
  <div class="cv-reminder-head">
    <div class="cv-reminder-head-title">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
      <span>Expiry Reminders - Urgent Action Required ({{ $expiryReminders->count() }})</span>
    </div>
  </div>

  @forelse($expiryReminders as $rem)
    @php
      $isExp = $rem->computed_status === 'EXPIRED';
      $days = $rem->days_remaining;
      $shortCountdown = $isExp
          ? (abs($days) === 1 ? 'Expired 1d ago' : 'Expired ' . abs($days) . 'd ago')
          : ($days === 0 ? 'Expires today' : ($days === 1 ? '1 day left' : "{$days} days left"));
    @endphp
    <div class="cv-reminder-row {{ $isExp ? 'is-expired' : 'is-expiring' }}">
      <div class="cv-rem-title" onclick="cvOpenPreviewModal({{ $rem->id }})">
        {{ $rem->title }}
      </div>
      <div class="cv-rem-vendor">{{ $rem->issuer_display }}</div>
      <div class="cv-rem-expiry">
        Expires: <strong style="color:#DC2626;">{{ $rem->expiry_date?->format('d M Y') }}</strong>
      </div>
      <div>
        <span class="cv-badge {{ $isExp ? 'cv-badge-expired' : 'cv-badge-expiring' }}">{{ $shortCountdown }}</span>
      </div>
      <div class="cv-rem-actions">
        @if(empty($isReadOnly))
          <button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" onclick="cvOpenRenewModal({{ $rem->id }})">Renew</button>
          <button type="button" class="cv-btn cv-btn-stop cv-btn-sm"
                  onclick="cvOpenStopModal({{ $rem->id }}, @js($rem->title), {{ $rem->is_insurance ? 'true' : 'false' }}, @js($rem->category?->name ?? 'Company Vault'))">Stop</button>
        @else
          <button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" onclick="cvOpenPreviewModal({{ $rem->id }})">View</button>
        @endif
      </div>
    </div>
  @empty
    <div class="cv-reminder-empty">
      No documents expiring within 15 days or overdue.
    </div>
  @endforelse
</div>

{{-- C. PDF-EXACT COMPANY DOCUMENTS OVERVIEW TABLE --}}
<div class="cv-card">
  <div class="cv-card-header">
    <div>
      <div class="cv-card-title">Company Documents</div>
    </div>

    <div class="cv-card-controls">
      @php
        $curCat = $filters['category'] ?? '';
        $curStatus = strtolower($filters['status'] ?? '');
      @endphp
      <div class="cv-seg-tabs">
        <a href="{{ url($vaultBasePath . '/home' . ($filters['search'] ? '?search=' . urlencode($filters['search']) : '')) }}"
           class="cv-seg-tab {{ $curCat === '' && $curStatus === '' ? 'active' : '' }}">All</a>
        <a href="{{ url($vaultBasePath . '/home?category=certificates-licenses' . ($filters['search'] ? '&search=' . urlencode($filters['search']) : '')) }}"
           class="cv-seg-tab {{ $curCat === 'certificates-licenses' ? 'active' : '' }}">Certificates</a>
        <a href="{{ url($vaultBasePath . '/home?category=insurance' . ($filters['search'] ? '&search=' . urlencode($filters['search']) : '')) }}"
           class="cv-seg-tab {{ $curCat === 'insurance' ? 'active' : '' }}">Insurance</a>
        <a href="{{ url($vaultBasePath . '/home?category=other-documents' . ($filters['search'] ? '&search=' . urlencode($filters['search']) : '')) }}"
           class="cv-seg-tab {{ $curCat === 'other-documents' ? 'active' : '' }}">Other</a>
        <a href="{{ url($vaultBasePath . '/home?status=stopped' . ($filters['search'] ? '&search=' . urlencode($filters['search']) : '')) }}"
           class="cv-seg-tab {{ $curStatus === 'stopped' ? 'active' : '' }}">Stopped</a>
      </div>
      @if($curCat !== '' || !empty($filters['status']) || !empty($filters['search']))
        <a href="{{ url($vaultBasePath . '/home') }}" class="cv-btn cv-btn-secondary cv-btn-sm">Clear</a>
      @endif
      @if(empty($isReadOnly))
        <button type="button" class="cv-btn cv-btn-primary cv-btn-sm" onclick="cvOpenUploadModal(window.vaultActiveCategoryId)">+ Add Document</button>
      @endif
    </div>
  </div>

  @include('vault_hub.partials.document_table', [
    'documents' => $documents,
    'showCategoryCol' => true,
    'nameColHeader' => 'Doc. Name',
    'issuerMetaLabel' => 'Purchase From',
  ])
</div>
@if($useAdminShell)
  @include('vault_hub.partials.admin_bridge_close')
@endif
@endsection
