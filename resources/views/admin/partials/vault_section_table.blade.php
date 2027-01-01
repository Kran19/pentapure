@php
  $nameColHeader = $nameColHeader ?? 'Document Name';
  $issuerColHeader = $issuerColHeader ?? 'Purchase From';
  $issuerDetailLabel = $issuerDetailLabel ?? $issuerColHeader;
  $sectionCategoryId = $sectionCategoryId ?? null;
  $emptyLabel = $emptyLabel ?? 'documents';
  $isInsuranceSection = !empty($isInsuranceSection);
  $canEditSection = !empty($canEditSection);
@endphp

@if($documents->isEmpty())
  <div class="vm-empty-state">
    <div class="vm-empty-icon">{{ $isInsuranceSection ? '🛡️' : '📄' }}</div>
    <div class="vm-empty-title">No {{ $emptyLabel }} found</div>
    <div class="vm-empty-desc">
      @if(request()->filled('search') || request()->filled('status'))
        No {{ $emptyLabel }} match the active search or status filter.
      @else
        No records have been added to this section yet.
      @endif
    </div>
  </div>
@else
  <div class="vm-table-wrap">
    <table class="vm-table no-filter" data-filterable="false">
      <thead>
        <tr>
          <th style="width:94px;">Trn Date</th>
          <th>{{ $nameColHeader }}</th>
          <th style="width:20%;">{{ $issuerColHeader }}</th>
          <th style="width:175px;">Issue &amp; Expiry</th>
          <th style="width:120px;">Status</th>
          <th style="width:{{ $canEditSection ? '250px' : '122px' }}; min-width:{{ $canEditSection ? '220px' : '122px' }}; text-align:right;">Actions</th>
        </tr>
      </thead>
      <tbody>
        @foreach($documents as $doc)
          @php
            $statusKey = $doc->computed_status;
            $isExpired = $statusKey === 'EXPIRED';
            $isExpiring = $statusKey === 'EXPIRING_SOON';
            $isStopped = $doc->is_stopped;
            $isIns = $doc->is_insurance;
            $ver = max(1, (int) ($doc->current_version ?: 1));
            $currentFileCount = $doc->current_file_count;
            $txDateStr = $doc->transaction_date?->format('d M Y') ?? $doc->created_at?->timezone('Asia/Kolkata')->format('d M Y');
            $isImg = $doc->file_mime && str_starts_with($doc->file_mime, 'image/');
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

            $rowClass = $isExpired
                ? 'vm-row-expired'
                : ($isExpiring ? 'vm-row-expiring' : ($isStopped ? 'vm-row-stopped' : ''));

            $badgeClass = match ($statusKey) {
                'EXPIRED' => 'vm-badge-expired-solid',
                'EXPIRING_SOON' => 'cv-badge-expiring',
                'STOPPED' => 'cv-badge-stopped',
                'PERMANENT' => 'cv-badge-active',
                default => 'cv-badge-active',
            };
          @endphp

          <tr class="vm-doc-row {{ $rowClass }}">
            <td class="vm-td-trn" data-label="Trn Date">
              <span class="vm-mobile-lbl">Trn Date</span>
              <span class="vm-trn-val {{ $isExpired ? 'is-expired-sub' : '' }}">{{ $txDateStr }}</span>
            </td>

            <td class="vm-td-name" data-label="{{ $nameColHeader }}">
              <div class="vm-doc-title-cell">
                <span class="vm-doc-icon {{ $isExpired ? 'is-expired-icon' : ($isImg ? 'is-img-icon' : 'is-pdf-icon') }}" title="{{ $isImg ? 'Image' : 'PDF Document' }}">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                </span>
                <div class="vm-doc-title-meta">
                  <div class="vm-doc-title-line">
                    <button type="button" class="vm-doc-title-btn {{ $isExpired ? 'is-expired-title' : '' }}" onclick="cvToggleDocRow({{ $doc->id }}, document.getElementById('cv-chev-{{ $doc->id }}'))">
                      {{ $doc->title }}
                    </button>
                    <span class="cv-badge-ver">v{{ $ver }}</span>
                    @if($currentFileCount > 1)
                      <button type="button" class="vm-media-count-pill" onclick="cvOpenPreviewModal({{ $doc->id }})" title="Preview all {{ $currentFileCount }} attached files">
                        {{ $currentFileCount }} files
                      </button>
                    @endif
                  </div>
                  @if(!empty($doc->document_number))
                    <div class="vm-doc-ref {{ $isExpired ? 'is-expired-sub' : '' }}">
                      Ref: {{ $doc->document_number }}
                    </div>
                  @endif
                </div>
              </div>
            </td>

            <td class="vm-td-issuer" data-label="{{ $issuerColHeader }}">
              <span class="vm-mobile-lbl">{{ $issuerColHeader }}</span>
              <span class="vm-issuer-val {{ $isExpired ? 'is-expired-sub' : '' }}">{{ $doc->issuer_display }}</span>
            </td>

            <td class="vm-td-dates" data-label="Issue &amp; Expiry">
              <span class="vm-mobile-lbl">Issue &amp; Expiry</span>
              <div class="vm-date-stack">
                <div class="vm-date-issued {{ $isExpired ? 'is-expired-sub' : '' }}">
                  Issued: {{ $doc->issue_date?->format('d M Y') ?? '—' }}
                </div>
                @if($isStopped)
                  <div class="vm-date-muted">
                    Stopped{{ $doc->stopped_at ? ' ' . $doc->stopped_at->timezone('Asia/Kolkata')->format('d M Y') : '' }}
                  </div>
                @elseif($doc->is_lifetime)
                  <div class="vm-date-perm">No Expiry (Permanent)</div>
                @else
                  <div class="vm-date-expiry {{ $isExpired ? 'is-exp' : ($isExpiring ? 'is-warn' : '') }}">
                    Expires: {{ $doc->expiry_date?->format('d M Y') ?? '—' }}
                  </div>
                  @if($countdownText)
                    <div class="vm-countdown-wrap">
                      <span class="vm-countdown-pill {{ $isExpired ? 'is-exp' : 'is-warn' }}">{{ $countdownText }}</span>
                    </div>
                  @endif
                @endif
              </div>
            </td>

            <td class="vm-td-status" data-label="Status">
              <span class="cv-badge {{ $badgeClass }}">{{ $doc->computed_status_label }}</span>
            </td>

            <td class="vm-td-actions" data-label="Actions">
              <div class="vm-action-group">
                <button type="button" class="vm-icon-btn" onclick="cvOpenPreviewModal({{ $doc->id }})" title="Preview Document" aria-label="Preview {{ $doc->title }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                </button>
                @if($doc->file_path)
                  <a href="{{ url($vaultBasePath . '/document/' . $doc->id . '/file?download=1') }}" class="vm-icon-btn" title="Download Current Version" aria-label="Download {{ $doc->title }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                  </a>
                @endif
                @if($canEditSection)
                  @if($isStopped)
                    <button type="button" class="cv-btn cv-btn-resume cv-btn-sm" onclick="cvResumeDocument({{ $doc->id }}, @js($doc->title), {{ $isIns ? 'true' : 'false' }}, this)" title="Resume {{ $isIns ? 'Policy' : 'Document' }}">
                      Resume
                    </button>
                  @else
                    @if($isIns)
                      <button type="button" class="cv-btn cv-btn-outline-yellow cv-btn-sm vm-renew-chip" onclick="cvOpenRenewModal({{ $doc->id }})" title="Renew Policy">
                        Renew
                      </button>
                    @else
                      <button type="button" class="cv-btn cv-btn-outline-yellow cv-btn-sm vm-renew-chip" onclick="cvOpenUpdateVersionModal({{ $doc->id }})" title="Update Version">
                        Update
                      </button>
                    @endif
                    <button type="button" class="vm-icon-btn" onclick="cvOpenEditModal({{ $doc->id }})" title="Edit Details" aria-label="Edit {{ $doc->title }}">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                    </button>
                    <button type="button" class="vm-icon-btn vm-icon-stop" onclick="cvOpenStopModal({{ $doc->id }}, @js($doc->title), {{ $isIns ? 'true' : 'false' }}, @js($doc->category?->name ?? 'Company Vault'))" title="Stop {{ $isIns ? 'Policy' : 'Document' }}" aria-label="Stop {{ $doc->title }}">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><rect x="9" y="9" width="6" height="6" rx="1"></rect></svg>
                    </button>
                  @endif
                @endif
                <button type="button" id="cv-chev-{{ $doc->id }}" class="vm-icon-btn chevron" onclick="cvToggleDocRow({{ $doc->id }}, this)" title="Expand Details &amp; Version History" aria-label="Expand {{ $doc->title }}">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </button>
              </div>
            </td>
          </tr>

          {{-- EXPANDABLE DETAILS & FULL VERSION HISTORY --}}
          <tr id="cv-expand-{{ $doc->id }}" class="cv-expand-row">
            <td colspan="6" class="vm-expand-td">
              <div class="vm-nested-box {{ $isExpired ? 'vm-nested-expired' : '' }}">
                <div class="vm-nested-meta">
                  <div class="vm-meta-cols">
                    <div>
                      <div class="vm-meta-lbl">{{ $issuerDetailLabel }}</div>
                      <div class="vm-meta-val">{{ $doc->issuer_display }}</div>
                    </div>
                    <div>
                      <div class="vm-meta-lbl">Payment Mode</div>
                      <div class="vm-meta-val">{{ $doc->payment_mode ?: 'N/A (No Payment)' }}</div>
                    </div>
                    <div>
                      <div class="vm-meta-lbl">Remark / Notes</div>
                      <div class="vm-meta-val vm-meta-notes">{{ $doc->notes ?: '—' }}</div>
                    </div>
                  </div>
                  @if($canEditSection)
                    <div class="vm-nested-actions">
                      <button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" onclick="cvOpenAddMediaModal({{ $doc->id }})">
                        + Add Media
                      </button>
                      <button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" onclick="cvOpenEditModal({{ $doc->id }})">
                        Edit
                      </button>
                      @if(!$isStopped)
                        @if($isIns)
                          <button type="button" class="cv-btn cv-btn-outline-yellow cv-btn-sm" onclick="cvOpenRenewModal({{ $doc->id }})">
                            Renew Policy
                          </button>
                        @else
                          <button type="button" class="cv-btn cv-btn-outline-yellow cv-btn-sm" onclick="cvOpenUpdateVersionModal({{ $doc->id }})">
                            Update Version
                          </button>
                        @endif
                        <button type="button" class="cv-btn cv-btn-stop cv-btn-sm" onclick="cvOpenStopModal({{ $doc->id }}, @js($doc->title), {{ $isIns ? 'true' : 'false' }}, @js($doc->category?->name ?? 'Company Vault'))">
                          Stop {{ $isIns ? 'Policy' : 'Document' }}
                        </button>
                      @else
                        <button type="button" class="cv-btn cv-btn-resume cv-btn-sm" onclick="cvResumeDocument({{ $doc->id }}, @js($doc->title), {{ $isIns ? 'true' : 'false' }}, this)">
                          Resume {{ $isIns ? 'Policy' : 'Document' }}
                        </button>
                      @endif
                    </div>
                  @endif
                </div>

                @if($isStopped)
                  <div class="vm-stopped-banner">
                    <span class="cv-badge cv-badge-stopped">Stopped</span>
                    <span>
                      Discontinued{{ $doc->stopped_at ? ' on ' . $doc->stopped_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') : '' }}{{ $doc->stoppedByUser ? ' by ' . $doc->stoppedByUser->name : '' }}.
                      @if($doc->stopped_reason)
                        <strong>Reason: {{ $doc->stopped_reason }}</strong>
                      @endif
                    </span>
                  </div>
                @endif

                @php
                  $vmCurrentVerObj = $doc->currentVersionRecord();
                  $vmCurrentVerFiles = $vmCurrentVerObj ? $vmCurrentVerObj->resolvedFileEntries($vaultBasePath) : [];
                  $vmHistoryVersions = $doc->historyVersions();
                @endphp

                @if(count($vmCurrentVerFiles) > 1)
                  <div class="vm-versions-list" style="margin-bottom:10px; padding-bottom:10px; border-bottom:1px solid var(--cv-border-soft);">
                    <div class="vm-versions-heading">Current Attachments (v{{ $ver }} &bull; {{ count($vmCurrentVerFiles) }} files)</div>
                    <div class="vm-version-files-sublist">
                      @foreach($vmCurrentVerFiles as $cfIdx => $cf)
                        <div class="vm-version-file-item">
                          <div class="vm-version-file-left">
                            <span class="vm-media-idx">{{ $cfIdx + 1 }}</span>
                            <span class="vm-media-name" title="{{ $cf['original_name'] }}">{{ $cf['original_name'] }}</span>
                            @if(!empty($cf['size_kb']))
                              <span class="vm-ver-dates">({{ $cf['size_kb'] }} KB)</span>
                            @endif
                          </div>
                          <div class="vm-version-links">
                            <button type="button" class="vm-inline-link" onclick="cvOpenPreviewModal({{ $doc->id }}, {{ $vmCurrentVerObj->id }}, {{ $cf['id'] !== null ? $cf['id'] : 'null' }})">View</button>
                            <a href="{{ $cf['download_url'] }}" class="vm-inline-link">Download</a>
                          </div>
                        </div>
                      @endforeach
                    </div>
                  </div>
                @endif

                <div class="vm-versions-list">
                  <div class="vm-versions-heading">Previous History (Expired / Archived) ({{ $vmHistoryVersions->count() }})</div>
                  @forelse($vmHistoryVersions as $v)
                    @php
                      $vStatusText = $v->historyBadgeLabel();
                      $vBadgeCls = $v->isHistoryExpired() ? 'cv-badge-expired' : 'cv-badge-permanent';
                      $vDateSpan = $v->is_lifetime
                          ? 'Issued ' . ($v->issue_date?->format('d M Y') ?? '—')
                          : ($v->issue_date?->format('d M Y') ?? '—') . ' – ' . ($v->expiry_date?->format('d M Y') ?? '—');
                      $vFiles = $v->resolvedFileEntries($vaultBasePath);
                      $vFileCount = count($vFiles);
                    @endphp
                    <div class="vm-version-line">
                      <div class="vm-version-info">
                        <strong>v{{ $v->version_number }}</strong>
                        <span>&bull;</span>
                        @if($vFileCount > 1)
                          <span>{{ $vFileCount }} attached files</span>
                        @else
                          <span>{{ $v->file_original_name ?: $v->document_name }}</span>
                        @endif
                        <span class="vm-ver-dates">({{ $vDateSpan }})</span>
                        <span class="cv-badge {{ $vBadgeCls }}">{{ $vStatusText }}</span>
                      </div>
                      <div class="vm-version-links">
                        @if($vFileCount === 1)
                          <button type="button" class="vm-inline-link" onclick="cvOpenPreviewModal({{ $doc->id }}, {{ $v->id }}, {{ $vFiles[0]['id'] !== null ? $vFiles[0]['id'] : 'null' }})">View</button>
                          <a href="{{ $vFiles[0]['download_url'] }}" class="vm-inline-link">Download</a>
                        @elseif($vFileCount > 1)
                          <button type="button" class="vm-inline-link" onclick="cvOpenPreviewModal({{ $doc->id }}, {{ $v->id }})">Preview All ({{ $vFileCount }})</button>
                        @else
                          <span class="vm-ver-nofile">No file attached</span>
                        @endif
                      </div>
                    </div>
                    @if($vFileCount > 1)
                      <div class="vm-version-files-sublist">
                        @foreach($vFiles as $vfIdx => $vf)
                          <div class="vm-version-file-item">
                            <div class="vm-version-file-left">
                              <span class="vm-media-idx">{{ $vfIdx + 1 }}</span>
                              <span class="vm-media-name" title="{{ $vf['original_name'] }}">{{ $vf['original_name'] }}</span>
                              @if(!empty($vf['size_kb']))
                                <span class="vm-ver-dates">({{ $vf['size_kb'] }} KB)</span>
                              @endif
                            </div>
                            <div class="vm-version-links">
                              <button type="button" class="vm-inline-link" onclick="cvOpenPreviewModal({{ $doc->id }}, {{ $v->id }}, {{ $vf['id'] !== null ? $vf['id'] : 'null' }})">View</button>
                              <a href="{{ $vf['download_url'] }}" class="vm-inline-link">Download</a>
                            </div>
                          </div>
                        @endforeach
                      </div>
                    @endif
                  @empty
                    <div class="vm-version-line">
                      <span class="vm-ver-nofile">No previous expired or archived history yet.</span>
                    </div>
                  @endforelse
                </div>
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  @if($documents->total() > 0 && $documents->hasPages())
    <div class="vm-table-footer">
      <span>Showing {{ $documents->firstItem() }}–{{ $documents->lastItem() }} of {{ $documents->total() }}</span>
      <div>{{ $documents->links() }}</div>
    </div>
  @endif
@endif
