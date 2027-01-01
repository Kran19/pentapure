@php
  $showCategoryCol = $showCategoryCol ?? false;
  $nameColHeader = $nameColHeader ?? 'Doc. Name';
  $issuerMetaLabel = $issuerMetaLabel ?? 'Purchase From';
  $colspan = $showCategoryCol ? 6 : 5;
@endphp

<div class="cv-table-wrap cv-doc-table-wrap">
  <table class="cv-table cv-doc-table {{ $showCategoryCol ? '' : 'cv-no-cat-col' }}">
    <thead>
      <tr>
        @if($showCategoryCol)
          <th>Category</th>
        @endif
        <th>Trn Date</th>
        <th>{{ $nameColHeader }}</th>
        <th>Issue &amp; Expiry Date</th>
        <th>Status</th>
        <th style="text-align:right;">Action</th>
      </tr>
    </thead>
    <tbody>
      @forelse($documents as $doc)
        @php
          $statusKey = $doc->computed_status;
          $badgeClass = match ($statusKey) {
              'STOPPED' => 'cv-badge-stopped',
              'EXPIRED' => 'cv-badge-expired',
              'EXPIRING_SOON' => 'cv-badge-expiring',
              'PERMANENT' => 'cv-badge-permanent',
              default => 'cv-badge-active',
          };
          $isStopped = $doc->is_stopped;
          $catSlug = $doc->category?->slug ?? '';
          $catBadgeClass = match ($catSlug) {
              \App\Models\VaultDocument::VAULT_INSURANCE => 'cv-badge-cat-ins',
              \App\Models\VaultDocument::VAULT_CERTIFICATES => 'cv-badge-cat-cert',
              default => 'cv-badge-cat-other',
          };
          $isIns = $doc->is_insurance;
          $ver = max(1, (int) ($doc->current_version ?: 1));
          $currentFileCount = $doc->current_file_count;
          $txDateStr = $doc->transaction_date?->format('d M Y') ?? $doc->created_at?->timezone('Asia/Kolkata')->format('d M Y');
          $isImg = $doc->file_mime && str_starts_with($doc->file_mime, 'image/');
          $isExpired = $statusKey === 'EXPIRED';
          $isExpiringSoon = $statusKey === 'EXPIRING_SOON';
          $isUrgentDate = in_array($statusKey, ['EXPIRED', 'EXPIRING_SOON'], true);
          $days = $doc->days_remaining;
          $countdownText = null;
          if (!$isStopped && !$doc->is_lifetime && $days !== null) {
              if ($days < 0) {
                  $countdownText = abs($days) === 1 ? 'Expired 1d ago' : 'Expired ' . abs($days) . 'd ago';
              } elseif ($days === 0) {
                  $countdownText = 'Expires today';
              } elseif ($days <= \App\Models\VaultDocument::EXPIRING_SOON_DAYS) {
                  $countdownText = $days === 1 ? '1 day left' : "{$days} days left";
              }
          }
          $rowUrgencyClass = $isExpired
              ? 'is-expired'
              : ($isExpiringSoon ? 'is-expiring-soon' : ($isStopped ? 'is-stopped' : ''));
        @endphp
        <tr class="cv-doc-row {{ $rowUrgencyClass }}">
          @if($showCategoryCol)
            <td class="cv-col-cat">
              <span class="cv-badge {{ $catBadgeClass }}">{{ $doc->category?->name ?? 'Company Vault' }}</span>
            </td>
          @endif
          <td class="cv-col-trn" style="white-space:nowrap; color:var(--cv-text-secondary);">{{ $txDateStr }}</td>
          <td class="cv-col-name">
            <div class="cv-doc-title-cell">
              <span class="cv-doc-file-icon" style="background:{{ $isImg ? '#FFF8E1' : '#FEE2E2' }}; color:{{ $isImg ? '#9A5B00' : '#DC2626' }};" title="{{ $isImg ? 'Image' : 'PDF Document' }}">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
              </span>
              <span class="cv-doc-title-btn" onclick="cvToggleDocRow({{ $doc->id }}, document.getElementById('cv-chev-{{ $doc->id }}'))">
                {{ $doc->title }}
              </span>
              <span class="cv-badge-ver">v{{ $ver }}</span>
              @if($currentFileCount > 1)
                <button type="button" class="cv-media-count-pill" onclick="cvOpenPreviewModal({{ $doc->id }})" title="Preview all {{ $currentFileCount }} attached files">
                  <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path></svg>
                  {{ $currentFileCount }} files
                </button>
              @endif
            </div>
          </td>
          <td class="cv-col-dates" style="white-space:nowrap;">
            <div style="font-size:0.81rem; font-weight:500; color:var(--cv-text);">{{ $doc->issue_date?->format('d M Y') ?? '—' }}</div>
            @if($isStopped)
              <div style="font-size:0.74rem; color:#6B7280; margin-top:1px;">
                {{ $doc->stopped_at ? 'Stopped ' . $doc->stopped_at->timezone('Asia/Kolkata')->format('d M Y') : 'Stopped' }}
              </div>
            @elseif($doc->is_lifetime)
              <div style="font-size:0.74rem; color:var(--cv-text-muted); margin-top:1px;">No Expiry (Permanent)</div>
            @else
              <div style="font-size:0.74rem; font-weight:{{ $isUrgentDate ? '700' : '500' }}; color:{{ $statusKey === 'EXPIRED' ? '#DC2626' : ($statusKey === 'EXPIRING_SOON' ? '#B45309' : '#737373') }}; margin-top:1px;">
                {{ $doc->expiry_date?->format('d M Y') ?? '—' }}
              </div>
              @if($countdownText)
                <div class="cv-countdown-wrap">
                  <span class="cv-countdown-pill {{ $isExpired ? 'is-exp' : 'is-warn' }}">{{ $countdownText }}</span>
                </div>
              @endif
            @endif
          </td>
          <td class="cv-col-status">
            <span class="cv-badge {{ $badgeClass }}">{{ $doc->computed_status_label }}</span>
          </td>
          <td class="cv-col-action" style="text-align:right; white-space:nowrap;">
            <div class="cv-action-group">
              <button type="button" class="cv-action-icon" onclick="cvOpenPreviewModal({{ $doc->id }})" title="Preview Document" aria-label="Preview {{ $doc->title }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
              </button>
              @if($doc->file_path)
                <a href="{{ url($vaultBasePath . '/document/' . $doc->id . '/file?download=1') }}" class="cv-action-icon" title="Download Current Version" aria-label="Download {{ $doc->title }}">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                </a>
              @endif
              @if(empty($isReadOnly))
                @if(!$isStopped && !$doc->is_lifetime && in_array($statusKey, ['EXPIRING_SOON', 'EXPIRED'], true))
                  <button type="button"
                          class="cv-btn cv-btn-primary cv-btn-sm cv-row-renew-btn"
                          onclick="cvOpenRenewModal({{ $doc->id }})"
                          title="{{ $isIns ? 'Renew Policy' : 'Renew Document' }}"
                          aria-label="Renew {{ $doc->title }}">
                    Renew
                  </button>
                @endif
                <button type="button"
                        class="cv-action-icon edit-icon"
                        onclick="cvOpenEditModal({{ $doc->id }})"
                        title="Edit Document Details"
                        aria-label="Edit {{ $doc->title }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                </button>
                @if($isStopped)
                  <button type="button" class="cv-action-icon resume-icon"
                          onclick="cvResumeDocument({{ $doc->id }}, @js($doc->title), {{ $isIns ? 'true' : 'false' }}, this)"
                          title="{{ $isIns ? 'Resume Policy' : 'Resume Document' }}"
                          aria-label="{{ $isIns ? 'Resume Policy' : 'Resume Document' }} {{ $doc->title }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polygon points="10 8 16 12 10 16 10 8"></polygon></svg>
                  </button>
                @else
                  <button type="button" class="cv-action-icon stop-icon"
                          onclick="cvOpenStopModal({{ $doc->id }}, @js($doc->title), {{ $isIns ? 'true' : 'false' }}, @js($doc->category?->name ?? 'Company Vault'))"
                          title="{{ $isIns ? 'Stop Policy' : 'Stop Document' }}"
                          aria-label="{{ $isIns ? 'Stop Policy' : 'Stop Document' }} {{ $doc->title }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><rect x="9" y="9" width="6" height="6" rx="1"></rect></svg>
                  </button>
                @endif
              @endif
              <button type="button" id="cv-chev-{{ $doc->id }}" class="cv-action-icon chevron" onclick="cvToggleDocRow({{ $doc->id }}, this)" title="Expand Details & Version History" aria-label="Expand {{ $doc->title }}">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"></polyline></svg>
              </button>
            </div>
          </td>
        </tr>

        {{-- NESTED EXPANDED PANEL (Purchase From | Payment Mode | Remark / Notes | Actions + All Versions History) --}}
        <tr id="cv-expand-{{ $doc->id }}" class="cv-expand-row">
          <td colspan="{{ $colspan }}">
            <div class="cv-nested-box">
              <div class="cv-nested-meta">
                <div class="cv-meta-cols">
                  <div>
                    <div class="cv-meta-lbl">{{ $issuerMetaLabel }}</div>
                    <div class="cv-meta-val">{{ $doc->issuer_display }}</div>
                  </div>
                  <div>
                    <div class="cv-meta-lbl">Payment Mode</div>
                    <div class="cv-meta-val">{{ $doc->payment_mode ?: 'N/A (No Payment)' }}</div>
                  </div>
                  <div>
                    <div class="cv-meta-lbl">Remark / Notes</div>
                    <div class="cv-meta-val" style="font-weight:500;">{{ $doc->notes ?: '—' }}</div>
                  </div>
                </div>

                @if(empty($isReadOnly))
                  <div class="cv-nested-actions">
                    <button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" onclick="cvOpenEditModal({{ $doc->id }})" title="Edit details without creating a new version">
                      <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                      Edit Details
                    </button>
                    @if($isStopped)
                      <button type="button" class="cv-btn cv-btn-resume cv-btn-sm"
                              onclick="cvResumeDocument({{ $doc->id }}, @js($doc->title), {{ $isIns ? 'true' : 'false' }}, this)">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polygon points="10 8 16 12 10 16 10 8"></polygon></svg>
                        {{ $isIns ? 'Resume Policy' : 'Resume Document' }}
                      </button>
                    @else
                      <button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" onclick="cvOpenAddMediaModal({{ $doc->id }})" title="Attach more photos or PDFs to v{{ $ver }}">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        Add Media
                      </button>
                      @if($isIns)
                        <button type="button" class="cv-btn cv-btn-outline-yellow cv-btn-sm" onclick="cvOpenRenewModal({{ $doc->id }})">
                          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
                          Renew Policy
                        </button>
                      @else
                        <button type="button" class="cv-btn cv-btn-outline-yellow cv-btn-sm" onclick="cvOpenUpdateVersionModal({{ $doc->id }})">
                          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                          Update Version
                        </button>
                        @if(!$doc->is_lifetime && in_array($statusKey, ['EXPIRED', 'EXPIRING_SOON'], true))
                          <button type="button" class="cv-btn cv-btn-primary cv-btn-sm" onclick="cvOpenRenewModal({{ $doc->id }})">Renew</button>
                        @endif
                      @endif
                      <button type="button" class="cv-btn cv-btn-stop cv-btn-sm"
                              onclick="cvOpenStopModal({{ $doc->id }}, @js($doc->title), {{ $isIns ? 'true' : 'false' }}, @js($doc->category?->name ?? 'Company Vault'))">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><rect x="9" y="9" width="6" height="6" rx="1"></rect></svg>
                        {{ $isIns ? 'Stop Policy' : 'Stop Document' }}
                      </button>
                    @endif
                  </div>
                @endif
              </div>

              @if($isStopped)
                <div class="cv-stopped-banner">
                  <span class="cv-badge cv-badge-stopped">Stopped</span>
                  <span>
                    Discontinued{{ $doc->stopped_at ? ' on ' . $doc->stopped_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') : '' }}{{ $doc->stoppedByUser ? ' by ' . $doc->stoppedByUser->name : '' }}.
                    Expiry reminders are turned off while all past versions remain preserved.
                    @if($doc->stopped_reason)
                      <strong style="color:#1F2937;">Reason: {{ $doc->stopped_reason }}</strong>
                    @endif
                  </span>
                </div>
              @endif

              <div class="cv-versions-list">
                <div class="cv-versions-heading">All Versions (History)</div>
                @forelse($doc->versions as $v)
                  @php
                    $vStatusText = $v->is_current
                        ? ($v->version_number > 1 && $v->is_lifetime ? 'Updated' : $doc->computed_status_label)
                        : ($v->version_status === 'RENEWED' ? 'Expired / Renewed' : 'Archived');
                    $vBadgeCls = match (true) {
                        $v->is_current && $statusKey === 'STOPPED' => 'cv-badge-stopped',
                        $v->is_current && $statusKey === 'ACTIVE' => 'cv-badge-active',
                        $v->is_current && $statusKey === 'EXPIRING_SOON' => 'cv-badge-expiring',
                        $v->is_current && $statusKey === 'EXPIRED' => 'cv-badge-expired',
                        $v->is_current && $v->is_lifetime && $v->version_number > 1 => 'cv-badge-cat-cert',
                        $v->version_status === 'RENEWED' => 'cv-badge-expired',
                        default => 'cv-badge-permanent',
                    };
                    $vDateSpan = $v->is_lifetime
                        ? 'Issued ' . ($v->issue_date?->format('d M Y') ?? '—')
                        : ($v->issue_date?->format('d M Y') ?? '—') . ' – ' . ($v->expiry_date?->format('d M Y') ?? '—');
                    $vFiles = $v->resolvedFileEntries($vaultBasePath);
                    $vFileCount = count($vFiles);
                  @endphp
                  <div class="cv-version-line">
                    <div class="cv-version-info">
                      <strong style="color:var(--cv-text);">v{{ $v->version_number }}</strong>
                      <span>&bull;</span>
                      @if($vFileCount > 1)
                        <span>{{ $vFileCount }} attached files</span>
                      @else
                        <span>{{ $v->file_original_name ?: $v->document_name }}</span>
                      @endif
                      <span style="color:var(--cv-text-muted);">({{ $vDateSpan }})</span>
                      <span class="cv-badge {{ $vBadgeCls }}">{{ $vStatusText }}</span>
                    </div>
                    <div class="cv-version-links">
                      @if($vFileCount === 1)
                        <button type="button" class="cv-inline-link" onclick="cvOpenPreviewModal({{ $doc->id }}, {{ $v->id }}, {{ $vFiles[0]['id'] !== null ? $vFiles[0]['id'] : 'null' }})">
                          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                          View
                        </button>
                        <a href="{{ $vFiles[0]['download_url'] }}" class="cv-inline-link">
                          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                          Download
                        </a>
                      @elseif($vFileCount > 1)
                        <button type="button" class="cv-inline-link" onclick="cvOpenPreviewModal({{ $doc->id }}, {{ $v->id }})">
                          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                          Preview All ({{ $vFileCount }})
                        </button>
                      @else
                        <span style="font-size:0.74rem; color:var(--cv-text-muted);">No file attached</span>
                      @endif
                    </div>
                  </div>
                  @if($vFileCount > 1)
                    <div class="cv-version-files-sublist">
                      @foreach($vFiles as $vfIdx => $vf)
                        <div class="cv-version-file-item">
                          <div class="cv-version-file-left">
                            <span class="cv-media-idx">{{ $vfIdx + 1 }}</span>
                            <span class="cv-media-type-tag {{ $vf['is_image'] ? 'is-img' : 'is-pdf' }}">{{ $vf['is_image'] ? 'IMG' : 'PDF' }}</span>
                            <span class="cv-media-name" title="{{ $vf['original_name'] }}">{{ $vf['original_name'] }}</span>
                            @if(!empty($vf['size_kb']))
                              <span class="cv-media-size">({{ $vf['size_kb'] }} KB)</span>
                            @endif
                          </div>
                          <div class="cv-version-links">
                            <button type="button" class="cv-inline-link" onclick="cvOpenPreviewModal({{ $doc->id }}, {{ $v->id }}, {{ $vf['id'] !== null ? $vf['id'] : 'null' }})">View</button>
                            <a href="{{ $vf['download_url'] }}" class="cv-inline-link">Download</a>
                          </div>
                        </div>
                      @endforeach
                    </div>
                  @endif
                @empty
                  <div class="cv-version-line">
                    <span>v{{ $ver }} &bull; {{ $doc->title }}</span>
                  </div>
                @endforelse
              </div>
            </div>
          </td>
        </tr>
      @empty
        <tr class="cv-empty-row">
          <td colspan="{{ $colspan }}" class="cv-empty-state">
            <div style="font-weight:700; font-size:0.94rem; color:var(--cv-text); margin-bottom:5px;">No documents found</div>
            <div style="font-size:0.83rem; color:var(--cv-text-muted); margin-bottom:14px;">
              @if(request()->filled('search') || request()->filled('status') || request()->filled('category'))
                Try clearing your active search or status filters.
              @else
                Upload your first company document to track versions and expiry reminders.
              @endif
            </div>
            @if(empty($isReadOnly))
              <button type="button" class="cv-btn cv-btn-primary cv-btn-sm" onclick="cvOpenUploadModal(window.vaultActiveCategoryId)">
                + Upload Document
              </button>
            @endif
          </td>
        </tr>
      @endforelse
    </tbody>
  </table>
</div>

@if($documents->total() > 0)
  <div class="cv-table-footer">
    <span>Showing {{ $documents->firstItem() }}–{{ $documents->lastItem() }} of {{ $documents->total() }} documents</span>
    @if($documents->hasPages())
      <div>{{ $documents->links() }}</div>
    @endif
  </div>
@endif
