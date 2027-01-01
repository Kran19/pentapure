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
<div class="cv-card">
  <div class="cv-card-header">
    <div>
      <div class="cv-card-title">Activity Log</div>
      <div class="cv-card-sub">Complete history of logins, uploads, previews, downloads, version updates, and policy renewals</div>
    </div>
  </div>
  <div class="cv-card-body">
    <form method="GET" action="{{ url($vaultBasePath . '/activity-log') }}" class="cv-activity-filter-grid">
      <div class="cv-field">
        <label for="al-from">From Date</label>
        <input type="date" id="al-from" name="date_from" value="{{ $filters['date_from'] }}">
      </div>
      <div class="cv-field">
        <label for="al-to">To Date</label>
        <input type="date" id="al-to" name="date_to" value="{{ $filters['date_to'] }}">
      </div>
      <div class="cv-field">
        <label for="al-user">User</label>
        <select id="al-user" name="user_id">
          <option value="">All Users</option>
          @foreach($users as $u)
            <option value="{{ $u->id }}" {{ (string)$filters['user_id'] === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="cv-field">
        <label for="al-type">Activity Type</label>
        <select id="al-type" name="activity_type">
          <option value="">All Activities</option>
          @foreach($activityLabels as $key => $label)
            <option value="{{ $key }}" {{ $filters['activity_type'] === $key ? 'selected' : '' }}>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="cv-field">
        <label for="al-cat">Document Category</label>
        <select id="al-cat" name="category_id">
          <option value="">All Categories</option>
          @foreach($categories as $cat)
            <option value="{{ $cat->id }}" {{ (string)$filters['category_id'] === (string)$cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="cv-field">
        <label for="al-search">Document / Keyword</label>
        <input type="text" id="al-search" name="search" value="{{ $filters['search'] }}" placeholder="Search document...">
      </div>
      <div style="display:flex; gap:8px;">
        <button type="submit" class="cv-btn cv-btn-primary cv-btn-sm" style="height:36px;">Filter</button>
        <a href="{{ url($vaultBasePath . '/activity-log') }}" class="cv-btn cv-btn-secondary cv-btn-sm" style="height:36px;">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="cv-card">
  <div class="cv-card-header">
    <div>
      <div class="cv-card-title">Recorded Vault Events</div>
      <div class="cv-card-sub">Showing {{ $activities->firstItem() ?? 0 }}–{{ $activities->lastItem() ?? 0 }} of {{ $activities->total() }} events</div>
    </div>
  </div>

  <div class="cv-table-wrap">
    <table class="cv-table cv-activity-table">
      <thead>
        <tr>
          <th>Date &amp; Time</th>
          <th>User</th>
          <th>Activity</th>
          <th>Document Name</th>
          <th>Document Category</th>
          <th>Description</th>
          <th>IP Address</th>
        </tr>
      </thead>
      <tbody>
        @forelse($activities as $act)
          @php
            $actLabel = $activityLabels[$act->activity_type] ?? str_replace('_', ' ', $act->activity_type);
            $actBadge = match ($act->activity_type) {
                'DOCUMENT_UPLOADED', 'POLICY_RENEWED', 'DOCUMENT_RESUMED' => 'cv-badge-active',
                'VERSION_CREATED', 'DOCUMENT_UPDATED' => 'cv-badge-cat-cert',
                'DOCUMENT_STOPPED' => 'cv-badge-stopped',
                'DOCUMENT_DOWNLOADED', 'DOCUMENT_PREVIEWED', 'DOCUMENT_VIEWED' => 'cv-badge-cat-ins',
                default => 'cv-badge-permanent',
            };
          @endphp
          <tr>
            <td data-label="Date & Time" style="white-space:nowrap; font-size:0.79rem; color:var(--cv-text-secondary);">
              {{ $act->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
            </td>
            <td data-label="User">
              <div>
                <div style="font-weight:600;">{{ $act->user_name }}</div>
                @if($act->user_role)
                  <div style="font-size:0.7rem; color:var(--cv-text-muted);">{{ str_replace('_', ' ', $act->user_role) }}</div>
                @endif
              </div>
            </td>
            <td data-label="Activity"><span class="cv-badge {{ $actBadge }}">{{ $actLabel }}</span></td>
            <td data-label="Document" style="font-weight:600;">
              {{ $act->document_name ?: '—' }}
              @if($act->version_number)
                <span class="cv-badge-ver" style="margin-left:4px;">v{{ $act->version_number }}</span>
              @endif
            </td>
            <td data-label="Category">{{ $act->category_name ?: '—' }}</td>
            <td data-label="Description" style="color:var(--cv-text-secondary); min-width:220px;">{{ $act->description }}</td>
            <td data-label="IP Address" style="font-size:0.78rem; color:var(--cv-text-muted); white-space:nowrap;">{{ $act->ip_address ?: '—' }}</td>
          </tr>
        @empty
          <tr class="cv-empty-row">
            <td colspan="7" style="text-align:center; padding:32px 16px; color:var(--cv-text-muted);">
              No activity log records match your current filters.
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  @if($activities->hasPages())
    <div style="padding:11px 18px; border-top:1px solid var(--cv-border); background:#FAF9F6;">
      {{ $activities->links() }}
    </div>
  @endif
</div>
@if($useAdminShell)
  @include('vault_hub.partials.admin_bridge_close')
@endif
@endsection
