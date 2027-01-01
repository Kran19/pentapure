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
  $curType = $filters['type'] ?? '';
  $curRead = $filters['read'] ?? '';
  $curSearch = $filters['search'] ?? '';
@endphp

<div class="cv-card">
  <div class="cv-card-header">
    <div>
      <div class="cv-card-title">Notifications &amp; Expiry Milestones</div>
      <div class="cv-card-sub">30, 15, 7, 3-day &amp; expiry alerts, new uploads, version updates, and policy renewals</div>
    </div>
    @if($counts['unread'] > 0 && empty($isReadOnly))
      <button type="button" class="cv-btn cv-btn-primary cv-btn-sm" onclick="cvMarkAllNotificationsRead(this)">
        Mark All as Read ({{ $counts['unread'] }})
      </button>
    @endif
  </div>

  <div class="cv-card-body" style="display:flex; flex-direction:column; gap:12px;">
    <div class="cv-seg-tabs" style="align-self:flex-start;">
      <a href="{{ url($vaultBasePath . '/notifications') }}" class="cv-seg-tab {{ $curType === '' ? 'active' : '' }}">All ({{ $counts['all'] }})</a>
      <a href="{{ url($vaultBasePath . '/notifications?type=EXPIRING_SOON') }}" class="cv-seg-tab {{ $curType === 'EXPIRING_SOON' ? 'active' : '' }}">Expiring Soon ({{ $counts['expiring_soon'] }})</a>
      <a href="{{ url($vaultBasePath . '/notifications?type=EXPIRED') }}" class="cv-seg-tab {{ $curType === 'EXPIRED' ? 'active' : '' }}">Expired ({{ $counts['expired'] }})</a>
      <a href="{{ url($vaultBasePath . '/notifications?type=NEW_UPLOAD') }}" class="cv-seg-tab {{ $curType === 'NEW_UPLOAD' ? 'active' : '' }}">New Uploads ({{ $counts['new_upload'] }})</a>
      <a href="{{ url($vaultBasePath . '/notifications?type=UPDATED') }}" class="cv-seg-tab {{ $curType === 'UPDATED' ? 'active' : '' }}">Updated ({{ $counts['updated'] }})</a>
      <a href="{{ url($vaultBasePath . '/notifications?type=RENEWED') }}" class="cv-seg-tab {{ $curType === 'RENEWED' ? 'active' : '' }}">Renewed ({{ $counts['renewed'] }})</a>
    </div>

    <form method="GET" action="{{ url($vaultBasePath . '/notifications') }}" class="cv-filter-bar">
      @if($curType !== '')
        <input type="hidden" name="type" value="{{ $curType }}">
      @endif
      <input type="text" name="search" value="{{ $curSearch }}" placeholder="Search notification title, document, category..." class="cv-input" style="flex:1; min-width:200px;">
      <select name="read" class="cv-select" aria-label="Filter by read status">
        <option value="">All Status</option>
        <option value="unread" {{ $curRead === 'unread' ? 'selected' : '' }}>Unread Only</option>
        <option value="read" {{ $curRead === 'read' ? 'selected' : '' }}>Read Only</option>
      </select>
      <button type="submit" class="cv-btn cv-btn-primary cv-btn-sm" style="height:36px;">Apply</button>
      @if($curType !== '' || $curRead !== '' || $curSearch !== '')
        <a href="{{ url($vaultBasePath . '/notifications') }}" class="cv-btn cv-btn-secondary cv-btn-sm" style="height:36px;">Clear</a>
      @endif
    </form>
  </div>
</div>

<div class="cv-card">
  <div class="cv-card-header">
    <div>
      <div class="cv-card-title">Notification Feed</div>
      <div class="cv-card-sub">Showing {{ $notifications->firstItem() ?? 0 }}–{{ $notifications->lastItem() ?? 0 }} of {{ $notifications->total() }} alerts</div>
    </div>
  </div>

  <div class="cv-card-body" style="display:flex; flex-direction:column; gap:10px;">
    @forelse($notifications as $n)
      @php
        $isRead = isset($readIds[$n->id]);
        $priorityCls = match ($n->priority) {
            'CRITICAL' => 'cv-badge-expired',
            'HIGH' => 'cv-badge-expiring',
            'MEDIUM' => 'cv-badge-cat-cert',
            default => 'cv-badge-permanent',
        };
        $typeLabel = match ($n->type) {
            'EXPIRING_SOON' => 'Expiring Soon',
            'EXPIRED' => 'Expired',
            'NEW_UPLOAD' => 'New Upload',
            'UPDATED' => 'Updated',
            'RENEWED' => 'Renewed',
            default => $n->type,
        };
        $daysRem = $n->document ? $n->document->days_remaining_label : ($n->days_remaining_snapshot !== null ? ($n->days_remaining_snapshot < 0 ? 'Expired' : $n->days_remaining_snapshot . ' days remaining') : 'No Expiry');
      @endphp
      <div class="cv-notif-item {{ $isRead ? '' : 'is-unread' }}">
        <div class="cv-notif-main">
          <div style="display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
            @if(!$isRead)
              <span style="width:8px; height:8px; border-radius:50%; background:#F4B400; display:inline-block;" title="Unread"></span>
            @endif
            <strong style="font-size:0.9rem; color:var(--cv-text);">{{ $n->title }}</strong>
            <span class="cv-badge {{ $priorityCls }}">{{ ucfirst(strtolower($n->priority)) }}</span>
            <span class="cv-badge cv-badge-permanent">{{ $typeLabel }}</span>
            <span class="cv-badge {{ $isRead ? 'cv-badge-permanent' : 'cv-badge-cat-ins' }}">{{ $isRead ? 'Read' : 'Unread' }}</span>
          </div>

          <p style="font-size:0.82rem; color:var(--cv-text-secondary); margin:5px 0;">{{ $n->message }}</p>

          <div class="cv-notif-meta">
            <span>Document: <strong style="color:var(--cv-text);">{{ $n->document_name }}</strong></span>
            <span>Category: <strong>{{ $n->category_name ?: 'Company Vault' }}</strong></span>
            <span>Expiry: <strong>{{ $n->expiry_date_snapshot ? $n->expiry_date_snapshot->format('d M Y') : 'No Expiry' }}</strong></span>
            <span>Status: <strong>{{ $daysRem }}</strong></span>
            <span>Created: {{ $n->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
          </div>
        </div>

        <div class="cv-notif-actions">
          @if($n->vault_document_id && $n->document)
            <button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" onclick="cvOpenPreviewModal({{ $n->vault_document_id }})">Open</button>
            @if(empty($isReadOnly) && in_array($n->type, ['EXPIRING_SOON', 'EXPIRED'], true) && !($n->document->is_stopped ?? false))
              <button type="button" class="cv-btn cv-btn-outline-yellow cv-btn-sm" onclick="cvOpenRenewModal({{ $n->vault_document_id }})">Renew</button>
            @endif
          @endif
          @if(!$isRead && empty($isReadOnly))
            <button type="button" class="cv-btn cv-btn-primary cv-btn-sm" onclick="cvMarkNotificationRead({{ $n->id }}, this)">Mark Read</button>
          @endif
        </div>
      </div>
    @empty
      <div style="text-align:center; padding:30px 16px; color:var(--cv-text-muted); font-size:0.84rem;">
        No notifications match your current filter.
      </div>
    @endforelse
  </div>

  @if($notifications->hasPages())
    <div style="padding:11px 18px; border-top:1px solid var(--cv-border); background:#FAF9F6;">
      {{ $notifications->links() }}
    </div>
  @endif
</div>

<script>
async function cvMarkNotificationRead(id, btnEl) {
  if (btnEl) { btnEl.disabled = true; btnEl.textContent = 'Saving...'; }
  try {
    const res = await fetch(`${window.vaultBaseUrl}/notifications/${id}/read`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) throw new Error(cvExtractFetchError(res, data, 'Could not mark notification as read.'));
    cvToast('Notification marked as read.');
    setTimeout(() => window.location.reload(), 300);
  } catch (err) {
    cvToast(err.message, 'error');
    if (btnEl) { btnEl.disabled = false; btnEl.textContent = 'Mark Read'; }
  }
}

async function cvMarkAllNotificationsRead(btnEl) {
  if (btnEl) { btnEl.disabled = true; btnEl.textContent = 'Updating...'; }
  try {
    const res = await fetch(`${window.vaultBaseUrl}/notifications/read-all`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) throw new Error(cvExtractFetchError(res, data, 'Could not mark all notifications as read.'));
    cvToast(data.message || 'All notifications marked as read.');
    setTimeout(() => window.location.reload(), 300);
  } catch (err) {
    cvToast(err.message, 'error');
    if (btnEl) { btnEl.disabled = false; }
  }
}
</script>
@if($useAdminShell)
  @include('vault_hub.partials.admin_bridge_close')
@endif
@endsection
