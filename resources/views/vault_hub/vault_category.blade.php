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
@php
  $vaultRoute = $activeVaultPage;
  $curStatus = strtolower($filters['status'] ?? '');
  $searchQs = !empty($filters['search']) ? '&search=' . urlencode($filters['search']) : '';
  $tableHeading = $isInsurance ? 'Insurance Documents' : $pageTitle;
@endphp

{{-- A. FOUR PDF-EXACT 2-ROW VAULT KPI CARDS --}}
<div class="cv-kpi-grid">
  <a href="{{ url($vaultBasePath . '/' . $vaultRoute) }}" class="cv-kpi-card">
    <div class="cv-kpi-top">
      <span class="cv-kpi-label">{{ $kpiLabels['total'] }}</span>
      <span class="cv-kpi-icon" style="background:#FFF8E1; color:#9A5B00;">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
      </span>
    </div>
    <div class="cv-kpi-bottom">
      <span class="cv-kpi-value">{{ $kpis['total'] }}</span>
      <span class="cv-kpi-pill" style="background:#F4F2EC; color:#525252;">Total</span>
    </div>
  </a>

  <a href="{{ url($vaultBasePath . '/' . $vaultRoute . '?status=expiring_soon') }}" class="cv-kpi-card">
    <div class="cv-kpi-top">
      <span class="cv-kpi-label">{{ $kpiLabels['expiring'] }}</span>
      <span class="cv-kpi-icon" style="background:#FEF3C7; color:#D97706;">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
      </span>
    </div>
    <div class="cv-kpi-bottom">
      <span class="cv-kpi-value" style="color:{{ $kpis['expiring'] > 0 ? '#D97706' : 'var(--cv-text)' }};">{{ $kpis['expiring'] }}</span>
      @if($kpis['expiring'] > 0)
        <span class="cv-kpi-pill" style="background:#FEF3C7; color:#9A5B00;">Requires Attention</span>
      @else
        <span class="cv-kpi-pill" style="background:#F4F2EC; color:#525252;">All Clear</span>
      @endif
    </div>
  </a>

  <a href="{{ url($vaultBasePath . '/' . $vaultRoute . '?status=' . ($thirdMetric === 'expired' ? 'expired' : 'permanent')) }}" class="cv-kpi-card">
    <div class="cv-kpi-top">
      <span class="cv-kpi-label">{{ $thirdMetric === 'expired' ? 'Expired' : 'Permanent Docs' }}</span>
      @if($thirdMetric === 'expired')
        <span class="cv-kpi-icon" style="background:#FEE2E2; color:#DC2626;">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line></svg>
        </span>
      @else
        <span class="cv-kpi-icon" style="background:#F4F2EC; color:#404040;">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
        </span>
      @endif
    </div>
    <div class="cv-kpi-bottom">
      <span class="cv-kpi-value" style="color:{{ $thirdMetric === 'expired' && $kpis['third'] > 0 ? '#DC2626' : 'var(--cv-text)' }};">{{ $kpis['third'] }}</span>
      @if($thirdMetric === 'expired')
        <span class="cv-kpi-pill" style="background:{{ $kpis['third'] > 0 ? '#FEE2E2' : '#F4F2EC' }}; color:{{ $kpis['third'] > 0 ? '#B91C1C' : '#525252' }};">
          {{ $kpis['third'] > 0 ? 'Action Needed' : 'All Clear' }}
        </span>
      @else
        <span class="cv-kpi-pill" style="background:#F4F2EC; color:#525252;">No Expiry</span>
      @endif
    </div>
  </a>

  <a href="{{ url($vaultBasePath . '/' . ($activeCategory?->slug ?? 'home')) }}" class="cv-kpi-card">
    <div class="cv-kpi-top">
      <span class="cv-kpi-label">{{ $kpiLabels['month'] }}</span>
      <span class="cv-kpi-icon" style="background:#DCFCE7; color:#15803D;">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
      </span>
    </div>
    <div class="cv-kpi-bottom">
      <span class="cv-kpi-value">{{ $kpis['month'] }}</span>
      <span class="cv-kpi-pill" style="background:#DCFCE7; color:#15803D;">This Month</span>
    </div>
  </a>
</div>

{{-- B. PDF-EXACT EXPIRY REMINDERS STRIP (Certificates & Licenses + Insurance) --}}
@if(!empty($showExpiryReminders))
<div class="cv-reminder-card">
  <div class="cv-reminder-head">
    <div class="cv-reminder-head-title">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
      <span>{{ $isInsurance ? 'Insurance Expiry Reminders' : 'Certificates & Licenses Expiry Reminders' }} ({{ $expiryReminders->count() }})</span>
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
      No {{ $isInsurance ? 'insurance policies' : 'certificates or licenses' }} expiring in the next 15 days.
    </div>
  @endforelse
</div>
@endif

{{-- C. PDF-EXACT VAULT DOCUMENT TABLE + SEGMENTED FILTERS --}}
<div class="cv-card">
  <div class="cv-card-header">
    <div>
      <div class="cv-card-title">{{ $tableHeading }}</div>
    </div>

    <div class="cv-card-controls">
      <div class="cv-seg-tabs">
        <a href="{{ url($vaultBasePath . '/' . $vaultRoute . (!empty($filters['search']) ? '?search=' . urlencode($filters['search']) : '')) }}"
           class="cv-seg-tab {{ $curStatus === '' ? 'active' : '' }}">All</a>
        @if(!empty($showPermanentFilter))
          <a href="{{ url($vaultBasePath . '/' . $vaultRoute . '?status=permanent' . $searchQs) }}"
             class="cv-seg-tab {{ $curStatus === 'permanent' ? 'active' : '' }}">Permanent</a>
        @endif
        <a href="{{ url($vaultBasePath . '/' . $vaultRoute . '?status=active' . $searchQs) }}"
           class="cv-seg-tab {{ $curStatus === 'active' ? 'active' : '' }}">Active</a>
        <a href="{{ url($vaultBasePath . '/' . $vaultRoute . '?status=expiring_soon' . $searchQs) }}"
           class="cv-seg-tab {{ $curStatus === 'expiring_soon' ? 'active' : '' }}">Expiring Soon</a>
        <a href="{{ url($vaultBasePath . '/' . $vaultRoute . '?status=expired' . $searchQs) }}"
           class="cv-seg-tab {{ $curStatus === 'expired' ? 'active' : '' }}">Expired</a>
        <a href="{{ url($vaultBasePath . '/' . $vaultRoute . '?status=stopped' . $searchQs) }}"
           class="cv-seg-tab {{ $curStatus === 'stopped' ? 'active' : '' }}">Stopped</a>
      </div>
      @if($curStatus !== '' || !empty($filters['search']))
        <a href="{{ url($vaultBasePath . '/' . $vaultRoute) }}" class="cv-btn cv-btn-secondary cv-btn-sm">Clear</a>
      @endif
      @if(empty($isReadOnly))
        <button type="button" class="cv-btn cv-btn-primary cv-btn-sm" onclick="cvOpenUploadModal(window.vaultActiveCategoryId)">+ Add {{ $isInsurance ? 'Policy' : 'Document' }}</button>
      @endif
    </div>
  </div>

  @include('vault_hub.partials.document_table', [
    'documents' => $documents,
    'showCategoryCol' => false,
    'nameColHeader' => 'Doc. Name',
    'issuerMetaLabel' => 'Purchase From',
  ])
</div>
@if($useAdminShell)
  @include('vault_hub.partials.admin_bridge_close')
@endif
@endsection
