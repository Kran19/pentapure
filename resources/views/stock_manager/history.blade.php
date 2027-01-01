@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')
<div style="padding: 1rem 0;">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; margin-bottom:1.5rem; gap:1rem;">
    <h2 style="margin:0; color:var(--text-main);">📜 Stock Activity History</h2>
    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
      <input type="text" id="history-search" placeholder="🔍 Search history..." oninput="filterHistoryTable(this.value)" style="padding:0.6rem 1rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main);">

    </div>
  </div>

  <div class="card" style="padding:1.2rem;">
    <div class="table-container" style="overflow-x: auto; max-width: 100%; -webkit-overflow-scrolling: touch; padding-bottom: 6px;">
      <table id="history-table" style="width: 100%; min-width: 980px; border-collapse: collapse;">
        <thead>
          <tr>
            <th style="white-space: nowrap;">#</th>
            <th style="white-space: nowrap;">Date & Time</th>
            <th style="white-space: nowrap;">Product Name</th>
            <th style="white-space: nowrap;">Stage</th>
            <th style="white-space: nowrap;">Grade</th>
            <th style="white-space: nowrap;">Type</th>
            <th style="white-space: nowrap;">Quantity</th>
            <th style="white-space: nowrap;">Location</th>
            <th style="white-space: nowrap;">Notes</th>
            <th style="white-space: nowrap;">Recorded By</th>

          </tr>
        </thead>
        <tbody>
          @forelse($pageData['history'] as $s)
          @php
            $effectiveDt = ($s->date ? \Carbon\Carbon::parse($s->date) : $s->created_at)?->timezone('Asia/Kolkata');
            $recordedDt  = $s->recorded_at ? \Carbon\Carbon::parse($s->recorded_at)->timezone('Asia/Kolkata') : null;
            $isBackdated = $effectiveDt && $recordedDt && $effectiveDt->format('Y-m-d') !== $recordedDt->format('Y-m-d');
          @endphp
          <tr id="history-row-{{ $s->id }}" class="history-row" data-name="{{ strtolower(($s->product?->name ?? '') . ' ' . ($s->notes ?? '') . ' ' . ($s->location?->name ?? '') . ' ' . ($s->stage ?? '') . ' ' . ($s->grade ?? '') . ' ' . ($s->user?->name ?? '') . ' ' . ($s->user?->username ?? '') . ' ' . ($effectiveDt ? $effectiveDt->format('d M Y') : '')) }}">
            <td style="white-space: nowrap;">{{ $loop->iteration }}</td>
            <td style="font-size:0.85rem; color:var(--text-muted); white-space: nowrap;">
              <div style="font-weight:600; color:var(--text-main);">
                {{ $effectiveDt ? $effectiveDt->format('d M Y, h:i A') : '-' }}
              </div>
              @if($isBackdated)
                <div style="font-size:0.72rem; color:#d97706; font-weight:600; margin-top:2px;">
                  Entered: {{ $recordedDt->format('d M Y, h:i A') }}
                </div>
              @endif
            </td>
            <td style="font-weight:600; color:var(--text-main); white-space: nowrap;">
              {{ $s->product?->name ?? 'Unknown' }}
              <span style="font-weight:bold; font-size:0.8rem; color:var(--text-muted);">
                ({{ $s->stage === 'FINISHED' ? 'FG' : ($s->stage === 'PACKAGING' ? 'PM' : $s->stage) }})
              </span>
            </td>
            <td style="white-space: nowrap;">
              <span class="badge" style="background:{{ $s->stage==='RAW'?'#f59e0b':($s->stage==='SEMI'?'#3b82f6':'#10b981') }}; color:#fff; padding:3px 8px; border-radius:6px; font-size:0.75rem;">
                {{ $s->stage === 'FINISHED' ? 'FG' : ($s->stage === 'PACKAGING' ? 'PM' : $s->stage) }}
              </span>
            </td>
            <td style="white-space: nowrap;">{{ $s->grade }}</td>
            <td style="white-space: nowrap;">
              @if($s->transaction_type === 'IN')
                <span class="badge" style="background:#10b981; color:#ffffff !important; padding:3px 8px; border-radius:6px; font-size:0.75rem; font-weight:bold;">INWARD</span>
              @else
                <span class="badge" style="background:#ef4444; color:#ffffff !important; padding:3px 8px; border-radius:6px; font-size:0.75rem; font-weight:bold;">OUTWARD</span>
              @endif
            </td>
            <td style="font-weight:bold; color:{{ $s->transaction_type==='IN'?'#10b981':'#ef4444' }}; white-space: nowrap;">
              {{ $s->transaction_type === 'IN' ? '+' : '-' }}{{ number_format($s->quantity, 2) }} {{ $s->product?->unit ?? 'kg' }}
            </td>
            <td style="font-size:0.85rem; font-weight:600; color:var(--text-main); white-space: nowrap;">📍 {{ $s->location?->name ?? 'Main Warehouse' }}</td>
            <td style="font-size:0.85rem; color:var(--text-muted); min-width:220px; max-width:380px; white-space:normal; word-break:break-word; overflow-wrap:break-word; vertical-align:middle;">
              <div style="display:flex; align-items:center; justify-content:space-between; gap:6px;">
                <span id="note-text-{{ $s->id }}">{{ $s->notes ?? '-' }}</span>
                @if(empty($isReadOnly))
                <button type="button" data-note="{{ $s->notes ?? '' }}" onclick="editStockNote({{ $s->id }}, this.getAttribute('data-note') || '')" title="Edit Note" style="background:none; border:none; color:var(--primary, #3b82f6); cursor:pointer; padding:2px 4px; border-radius:4px; font-size:0.85rem; opacity:0.75;" onmouseover="this.style.opacity=1" onmouseout="this.style.opacity=0.75">
                  ✏️
                </button>
                @endif
              </div>
            </td>
            <td style="font-size:0.85rem; white-space: nowrap;">
              <div style="font-weight:600; color:var(--text-main);">{{ $s->user?->name ?? 'System' }}</div>
              @if($s->user)
                <div style="font-size:0.75rem; color:var(--primary-light); font-weight:700; margin-top:2px;">
                  User ID: {{ $s->user->username ?: $s->user->id }}
                </div>
              @elseif(!empty($s->user_id))
                <div style="font-size:0.75rem; color:var(--primary-light); font-weight:700; margin-top:2px;">
                  User ID: {{ $s->user_id }}
                </div>
              @endif
            </td>
          </tr>
          @empty
          <tr>
            <td colspan="10" style="text-align:center; padding:2rem; color:var(--text-muted);">No stock history logs recorded yet.</td>
          </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    <div style="margin-top:1.5rem; display:flex; justify-content:center;">
      {{ $pageData['history']->links() }}
    </div>
  </div>
</div>

<script>
function filterHistoryTable(q) {
  const query = q.trim().toLowerCase();
  document.querySelectorAll('.history-row').forEach(row => {
    const text = row.getAttribute('data-name') || '';
    if (!query || text.includes(query)) {
      row.style.display = '';
    } else {
      row.style.display = 'none';
    }
  });
}

function getStockHistoryUrl(path) {
  const baseUrl = (window.baseUrl || '').replace(/\/+$/, '');
  const segments = window.location.pathname.split('/').filter(s => s && s !== 'penta-pure' && s !== 'public');
  const prefix = window.userSlug || (segments.length > 0 ? segments[0] : 'stock_manager');
  const cleanPath = path.replace(/^\/+/, '');
  return baseUrl ? `${baseUrl}/${prefix}/${cleanPath}` : `/${prefix}/${cleanPath}`;
}

function editStockNote(id, currentNote) {
  if (window.isReadOnly) {
    if (window.app && window.app.toast) window.app.toast('You have View-Only access.', 'warning');
    return;
  }
  
  if (typeof Swal !== 'undefined') {
    Swal.fire({
      title: 'Edit Stock Note',
      input: 'textarea',
      inputValue: currentNote,
      inputPlaceholder: 'Enter note...',
      showCancelButton: true,
      confirmButtonText: 'Save Note',
      confirmButtonColor: '#3b82f6',
      cancelButtonText: 'Cancel',
      inputValidator: (value) => {
        if (value && value.length > 1000) {
          return 'Note cannot exceed 1000 characters';
        }
      }
    }).then((result) => {
      if (result.isConfirmed) {
        saveStockNote(id, result.value);
      }
    });
  } else {
    const newNote = prompt('Edit Stock Note:', currentNote);
    if (newNote !== null) {
      saveStockNote(id, newNote);
    }
  }
}

function saveStockNote(id, newNote) {
  if (window.isReadOnly) return;
  const token = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  const targetUrl = getStockHistoryUrl(`stock/note/${id}`);
  fetch(targetUrl, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': token,
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest'
    },
    body: JSON.stringify({ notes: newNote })
  })
  .then(async res => {
    const data = await res.json().catch(() => null);
    if (res.status === 419) throw new Error('Session expired. Please refresh the page.');
    return { ok: res.ok, status: res.status, data: data || {} };
  })
  .then(({ ok, status, data }) => {
    if (ok && data.success) {
      const el = document.getElementById(`note-text-${id}`);
      if (el) {
        el.innerText = data.notes || '-';
      }
      const row = document.getElementById(`history-row-${id}`);
      const editBtn = row ? row.querySelector('button[data-note]') : null;
      if (editBtn) {
        editBtn.setAttribute('data-note', data.notes || '');
      }
      if (typeof Swal !== 'undefined') {
        Swal.fire({ icon: 'success', title: 'Updated!', text: 'Note updated successfully.', timer: 1500, showConfirmButton: false });
      }
    } else {
      const msg = data.message || `Failed to update note (status ${status}).`;
      if (typeof Swal !== 'undefined') Swal.fire('Error', msg, 'error');
      else alert(msg);
    }
  })
  .catch(err => {
    console.error(err);
    if (typeof Swal !== 'undefined') Swal.fire('Error', err.message || 'An error occurred while updating the note.', 'error');
    else alert(err.message || 'An error occurred while updating the note.');
  });
}

</script>
@endsection
