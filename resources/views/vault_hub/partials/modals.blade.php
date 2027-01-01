@php
  $modalCategories = $vaultCanonicalCategories ?? ($categories ?? collect());
  $paymentModes = \App\Models\VaultDocument::PAYMENT_MODES;
  $todayCarbon = \App\Models\VaultDocument::todayIst();
  $todayIso = $todayCarbon->toDateString();
  $defaultExpiryIso = $todayCarbon->copy()->addYearNoOverflow()->toDateString();
@endphp

{{-- 1. UPLOAD COMPANY DOCUMENT MODAL (PDF Pages 1 & 10) --}}
@if(empty($isReadOnly))
<div id="cv-upload-modal" class="cv-modal-backdrop" onclick="if(event.target.id==='cv-upload-modal') cvCloseModal('cv-upload-modal')">
  <div class="cv-modal" role="dialog" aria-modal="true" aria-labelledby="cv-upload-title">
    <div class="cv-modal-head">
      <div class="cv-modal-title-row">
        <span class="cv-modal-title" id="cv-upload-title">Upload Company Document</span>
      </div>
      <button type="button" class="cv-modal-close" onclick="cvCloseModal('cv-upload-modal')" aria-label="Close">&times;</button>
    </div>

    <form id="cv-upload-form" onsubmit="cvSubmitUpload(event)" enctype="multipart/form-data">
      <div class="cv-modal-body">
        <div class="cv-error-box" id="cv-upload-error"></div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="up-category">Select Category <span style="color:#DC2626;">*</span></label>
          <select id="up-category" name="vault_category_id" required onchange="cvSyncCategoryChips()">
            <option value="">-- Choose Document Category --</option>
            @foreach($modalCategories as $cat)
              <option value="{{ $cat->id }}" data-slug="{{ $cat->slug }}">{{ $cat->name }}</option>
            @endforeach
          </select>
          <div class="cv-chip-row">
            @foreach($modalCategories as $cat)
              <button type="button" class="cv-quick-chip up-cat-chip" data-cat-id="{{ $cat->id }}" onclick="cvPickCategoryChip('{{ $cat->id }}')">{{ $cat->name }}</button>
            @endforeach
          </div>
        </div>

        <div class="cv-form-grid" style="margin-bottom:12px;">
          <div class="cv-field">
            <label for="up-tx-date">Transaction Date *</label>
            <input type="date" id="up-tx-date" name="transaction_date" value="{{ $todayIso }}" oninput="cvSyncDatesFromTransactionDate('up')" onchange="cvSyncDatesFromTransactionDate('up')" required>
          </div>

          <div class="cv-field">
            <label for="up-name">Doc Name <span style="color:#DC2626;">*</span></label>
            <input type="text" id="up-name" name="document_name" required maxlength="180" placeholder="e.g. Commercial Vehicle Insurance">
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="up-purchase-from">Purchase From (Company / Agent Name)</label>
          <input type="text" id="up-purchase-from" name="purchase_from" maxlength="180" placeholder="e.g. NIA / Reliance (Agent: Rajesh Shah)">
        </div>

        <div class="cv-form-grid" style="margin-bottom:12px;">
          <div class="cv-field">
            <label for="up-issue-date">Issue Date <span style="color:#DC2626;">*</span></label>
            <input type="date" id="up-issue-date" name="issue_date" required value="{{ $todayIso }}">
          </div>

          <div class="cv-field" id="up-expiry-group">
            <label for="up-expiry-date">Expiry Date <span style="color:#DC2626;">*</span></label>
            <input type="date" id="up-expiry-date" name="expiry_date" value="{{ $defaultExpiryIso }}" required>
            <label style="display:inline-flex; align-items:center; gap:7px; cursor:pointer; font-size:0.78rem; font-weight:600; color:var(--cv-text-secondary); margin-top:7px; margin-bottom:0;">
              <input type="checkbox" id="up-permanent" name="is_lifetime" value="1" onchange="cvTogglePermanent('up-permanent', 'up-expiry-date', 'up-expiry-group')" style="width:15px; height:15px; accent-color:#111111;">
              <span>No Expiry (Permanent)</span>
            </label>
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="up-payment-mode">Payment Mode</label>
          <select id="up-payment-mode" name="payment_mode" onchange="cvSyncPaymentChips()">
            @foreach($paymentModes as $mode)
              <option value="{{ $mode }}" {{ $mode === 'Bank' ? 'selected' : '' }}>{{ $mode }}</option>
            @endforeach
          </select>
          <div class="cv-chip-row">
            @foreach(['Bank', 'Cash', 'G Pay', 'Paid by Consultant', 'N/A (No Payment)'] as $m)
              <button type="button" class="cv-quick-chip up-pay-chip" data-pay="{{ $m }}" onclick="cvPickPaymentChip('{{ $m }}')">{{ $m }}</button>
            @endforeach
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="up-remarks">Remark / Note</label>
          <textarea id="up-remarks" name="remarks" rows="2" maxlength="3000" placeholder="Policy details, agent notes, or amendment remarks"></textarea>
        </div>

        <div class="cv-field">
          <label for="up-file">Upload File / Media (PDF, JPG, PNG, WEBP · Max 15 MB each) <span style="color:#DC2626;">*</span></label>
          <div class="cv-dropzone" id="up-dropzone" onclick="document.getElementById('up-file').click()">
            <div style="font-size:0.84rem; font-weight:600; color:var(--cv-text);">Drag and drop files here or <span style="color:#9A5B00; text-decoration:underline; font-weight:700;">Browse File / Media</span></div>
            <div style="font-size:0.74rem; color:var(--cv-text-muted); margin-top:4px;">Upload one file first, then add more photos or PDFs below if needed (up to 10 files)</div>
            <input type="file" id="up-file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" style="display:none;" onchange="cvAddFilesToQueue('up', this)">
          </div>
          <div class="cv-media-list" id="up-media-list"></div>
          <div class="cv-add-more-row" id="up-add-more-row">
            <button type="button" class="cv-add-more-media-btn" onclick="document.getElementById('up-file').click()">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
              Add Another File / Media
            </button>
            <span class="cv-media-hint-count" id="up-media-count"></span>
          </div>
        </div>
      </div>

      <div class="cv-modal-foot">
        <button type="button" class="cv-btn cv-btn-secondary" onclick="cvCloseModal('cv-upload-modal')">Cancel</button>
        <button type="submit" id="cv-upload-submit" class="cv-btn cv-btn-primary">Upload Document</button>
      </div>
    </form>
  </div>
</div>

{{-- 2. UPDATE VERSION (vN) MODAL (PDF Page 4) --}}
<div id="cv-version-modal" class="cv-modal-backdrop" onclick="if(event.target.id==='cv-version-modal') cvCloseModal('cv-version-modal')">
  <div class="cv-modal" role="dialog" aria-modal="true" aria-labelledby="cv-version-title">
    <div class="cv-modal-head">
      <div class="cv-modal-title-row">
        <span class="cv-modal-title" id="cv-version-title">Update Version</span>
        <span class="cv-prev-pill" id="cv-version-prev-pill">Previous: v1</span>
      </div>
      <button type="button" class="cv-modal-close" onclick="cvCloseModal('cv-version-modal')" aria-label="Close">&times;</button>
    </div>

    <form id="cv-version-form" onsubmit="cvSubmitVersion(event)" enctype="multipart/form-data">
      <input type="hidden" id="ver-doc-id" value="">
      <div class="cv-modal-body">
        <div class="cv-archive-box">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9A5B00" stroke-width="2" style="flex-shrink:0; margin-top:2px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
          <div>
            <strong style="color:var(--cv-text);">Archiving automatically:</strong>
            <div id="cv-version-archive-desc" style="margin-top:2px; color:var(--cv-text-secondary);">Previous version will move to History automatically.</div>
          </div>
        </div>
        <div class="cv-error-box" id="cv-version-error"></div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="ver-category-name">Select Category</label>
          <div class="cv-lock-input-wrap">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
            <input type="text" id="ver-category-name" readonly>
          </div>
        </div>

        <div class="cv-form-grid" style="margin-bottom:12px;">
          <div class="cv-field">
            <label for="ver-tx-date">Transaction Date *</label>
            <input type="date" id="ver-tx-date" name="transaction_date" value="{{ $todayIso }}" oninput="cvSyncDatesFromTransactionDate('ver')" onchange="cvSyncDatesFromTransactionDate('ver')" required>
          </div>
          <div class="cv-field">
            <label for="ver-name">Doc Name <span style="color:#DC2626;">*</span></label>
            <input type="text" id="ver-name" name="document_name" required maxlength="180">
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="ver-purchase-from">Purchase From (Company / Agent Name)</label>
          <input type="text" id="ver-purchase-from" name="purchase_from" maxlength="180">
        </div>

        <div class="cv-form-grid" style="margin-bottom:12px;">
          <div class="cv-field">
            <label for="ver-issue-date">Issue Date <span style="color:#DC2626;">*</span></label>
            <input type="date" id="ver-issue-date" name="issue_date" required>
          </div>
          <div class="cv-field" id="ver-expiry-group">
            <label for="ver-expiry-date">Expiry Date <span style="color:#DC2626;">*</span></label>
            <input type="date" id="ver-expiry-date" name="expiry_date" required>
            <label style="display:inline-flex; align-items:center; gap:7px; cursor:pointer; font-size:0.78rem; font-weight:600; color:var(--cv-text-secondary); margin-top:7px; margin-bottom:0;">
              <input type="checkbox" id="ver-permanent" name="is_lifetime" value="1" onchange="cvTogglePermanent('ver-permanent', 'ver-expiry-date', 'ver-expiry-group')" style="width:15px; height:15px; accent-color:#111111;">
              <span>No Expiry (Permanent)</span>
            </label>
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="ver-payment-mode">Payment Mode</label>
          <select id="ver-payment-mode" name="payment_mode">
            @foreach($paymentModes as $mode)
              <option value="{{ $mode }}">{{ $mode }}</option>
            @endforeach
          </select>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="ver-remarks">Remark / Note</label>
          <textarea id="ver-remarks" name="remarks" rows="2" maxlength="3000"></textarea>
        </div>

        <div class="cv-field">
          <label for="ver-file">Upload File / Media (PDF, JPG, PNG, WEBP · Max 15 MB each) <span style="color:#DC2626;">*</span></label>
          <div class="cv-dropzone" id="ver-dropzone" onclick="document.getElementById('ver-file').click()">
            <div style="font-size:0.84rem; font-weight:600; color:var(--cv-text);">Drag and drop new files here or <span style="color:#9A5B00; text-decoration:underline; font-weight:700;">Browse File / Media</span></div>
            <div style="font-size:0.74rem; color:var(--cv-text-muted); margin-top:4px;">Attach one or multiple files for this updated version (up to 10 files)</div>
            <input type="file" id="ver-file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" style="display:none;" onchange="cvAddFilesToQueue('ver', this)">
          </div>
          <div class="cv-media-list" id="ver-media-list"></div>
          <div class="cv-add-more-row" id="ver-add-more-row">
            <button type="button" class="cv-add-more-media-btn" onclick="document.getElementById('ver-file').click()">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
              Add Another File / Media
            </button>
            <span class="cv-media-hint-count" id="ver-media-count"></span>
          </div>
        </div>
      </div>

      <div class="cv-modal-foot">
        <button type="button" class="cv-btn cv-btn-secondary" onclick="cvCloseModal('cv-version-modal')">Cancel</button>
        <button type="submit" id="cv-version-submit" class="cv-btn cv-btn-primary">Save Update</button>
      </div>
    </form>
  </div>
</div>

{{-- 3. RENEW POLICY (vN) MODAL (PDF Page 3) --}}
<div id="cv-renew-modal" class="cv-modal-backdrop" onclick="if(event.target.id==='cv-renew-modal') cvCloseModal('cv-renew-modal')">
  <div class="cv-modal" role="dialog" aria-modal="true" aria-labelledby="cv-renew-title">
    <div class="cv-modal-head">
      <div class="cv-modal-title-row">
        <span class="cv-modal-title" id="cv-renew-title">Renew Policy</span>
        <span class="cv-prev-pill" id="cv-renew-prev-pill">Previous: v1</span>
      </div>
      <button type="button" class="cv-modal-close" onclick="cvCloseModal('cv-renew-modal')" aria-label="Close">&times;</button>
    </div>

    <form id="cv-renew-form" onsubmit="cvSubmitRenewal(event)" enctype="multipart/form-data">
      <input type="hidden" id="ren-doc-id" value="">
      <div class="cv-modal-body">
        <div class="cv-archive-box">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9A5B00" stroke-width="2" style="flex-shrink:0; margin-top:2px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
          <div>
            <strong style="color:var(--cv-text);">Archiving automatically:</strong>
            <div id="cv-renew-archive-desc" style="margin-top:2px; color:var(--cv-text-secondary);">Previous policy version will move to History automatically.</div>
          </div>
        </div>
        <div class="cv-error-box" id="cv-renew-error"></div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="ren-category-locked">Select Category</label>
          <div class="cv-lock-input-wrap">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
            <input type="text" id="ren-category-locked" value="Insurance" readonly>
          </div>
        </div>

        <div class="cv-form-grid" style="margin-bottom:12px;">
          <div class="cv-field">
            <label for="ren-tx-date">Transaction Date *</label>
            <input type="date" id="ren-tx-date" name="transaction_date" value="{{ $todayIso }}" oninput="cvSyncDatesFromTransactionDate('ren')" onchange="cvSyncDatesFromTransactionDate('ren')" required>
          </div>
          <div class="cv-field">
            <label for="ren-name">Doc Name <span style="color:#DC2626;">*</span></label>
            <input type="text" id="ren-name" name="document_name" required maxlength="180">
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="ren-purchase-from">Purchase From (Company / Agent Name)</label>
          <input type="text" id="ren-purchase-from" name="purchase_from" maxlength="180" placeholder="e.g. NIA / Reliance (Agent: Rajesh Shah)">
        </div>

        <div class="cv-form-grid" style="margin-bottom:12px;">
          <div class="cv-field">
            <label for="ren-issue-date">Issue Date <span style="color:#DC2626;">*</span></label>
            <input type="date" id="ren-issue-date" name="issue_date" required value="{{ $todayIso }}">
          </div>
          <div class="cv-field">
            <label for="ren-expiry-date">Expiry Date <span style="color:#DC2626;">*</span></label>
            <input type="date" id="ren-expiry-date" name="expiry_date" value="{{ $defaultExpiryIso }}" required>
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="ren-payment-mode">Payment Mode</label>
          <select id="ren-payment-mode" name="payment_mode">
            @foreach($paymentModes as $mode)
              <option value="{{ $mode }}">{{ $mode }}</option>
            @endforeach
          </select>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="ren-remarks">Remark / Note</label>
          <textarea id="ren-remarks" name="remarks" rows="2" maxlength="3000" placeholder="Renewed policy number or notes"></textarea>
        </div>

        <div class="cv-field">
          <label for="ren-file">Upload File / Media (PDF, JPG, PNG, WEBP · Max 15 MB each) <span style="color:#DC2626;">*</span></label>
          <div class="cv-dropzone" id="ren-dropzone" onclick="document.getElementById('ren-file').click()">
            <div style="font-size:0.84rem; font-weight:600; color:var(--cv-text);">Drag and drop renewed policy files here or <span style="color:#9A5B00; text-decoration:underline; font-weight:700;">Browse File / Media</span></div>
            <div style="font-size:0.74rem; color:var(--cv-text-muted); margin-top:4px;">Upload the renewed policy and any extra receipts or attachments (up to 10 files)</div>
            <input type="file" id="ren-file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" style="display:none;" onchange="cvAddFilesToQueue('ren', this)">
          </div>
          <div class="cv-media-list" id="ren-media-list"></div>
          <div class="cv-add-more-row" id="ren-add-more-row">
            <button type="button" class="cv-add-more-media-btn" onclick="document.getElementById('ren-file').click()">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
              Add Another File / Media
            </button>
            <span class="cv-media-hint-count" id="ren-media-count"></span>
          </div>
        </div>
      </div>

      <div class="cv-modal-foot">
        <button type="button" class="cv-btn cv-btn-secondary" onclick="cvCloseModal('cv-renew-modal')">Cancel</button>
        <button type="submit" id="cv-renew-submit" class="cv-btn cv-btn-primary">Save Renewal</button>
      </div>
    </form>
  </div>
</div>

{{-- 4. STOP POLICY / DOCUMENT CONFIRMATION MODAL --}}
<div id="cv-stop-modal" class="cv-modal-backdrop" onclick="if(event.target.id==='cv-stop-modal') cvCloseModal('cv-stop-modal')">
  <div class="cv-modal cv-modal-sm" role="dialog" aria-modal="true" aria-labelledby="cv-stop-title">
    <div class="cv-modal-head">
      <div class="cv-modal-title-row">
        <span class="cv-modal-title" id="cv-stop-title">Stop Policy / Document</span>
      </div>
      <button type="button" class="cv-modal-close" onclick="cvCloseModal('cv-stop-modal')" aria-label="Close">&times;</button>
    </div>

    <form id="cv-stop-form" onsubmit="cvSubmitStop(event)">
      <input type="hidden" id="stop-doc-id" value="">
      <div class="cv-modal-body">
        <div class="cv-error-box" id="cv-stop-error"></div>

        <div class="cv-archive-box" style="background:#FEF2F2; border-color:#FECACA; color:#7F1D1D;">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#DC2626" stroke-width="2" style="flex-shrink:0; margin-top:2px;"><circle cx="12" cy="12" r="10"></circle><rect x="9" y="9" width="6" height="6" rx="1"></rect></svg>
          <div>
            <strong id="cv-stop-doc-label" style="color:#141414; display:block; margin-bottom:3px;"></strong>
            <span id="cv-stop-hint">Stopping removes this record from Expiry Reminders and overdue alerts. All uploaded files and version history remain safely preserved, and you can resume it anytime.</span>
          </div>
        </div>

        <div class="cv-field">
          <label for="stop-reason">Reason for Stopping (Optional)</label>
          <textarea id="stop-reason" name="reason" rows="2" maxlength="500" placeholder="e.g. Policy discontinued, vehicle sold, or replaced with another vendor"></textarea>
        </div>
      </div>

      <div class="cv-modal-foot">
        <button type="button" class="cv-btn cv-btn-secondary" onclick="cvCloseModal('cv-stop-modal')">Cancel</button>
        <button type="submit" class="cv-btn cv-btn-danger" id="cv-stop-submit">Confirm Stop</button>
      </div>
    </form>
  </div>
</div>

{{-- 4B. ADD MORE MEDIA / FILES TO EXISTING DOCUMENT MODAL --}}
<div id="cv-add-media-modal" class="cv-modal-backdrop" onclick="if(event.target.id==='cv-add-media-modal') cvCloseModal('cv-add-media-modal')">
  <div class="cv-modal cv-modal-sm" role="dialog" aria-modal="true" aria-labelledby="cv-add-media-title">
    <div class="cv-modal-head">
      <div class="cv-modal-title-row">
        <span class="cv-modal-title" id="cv-add-media-title">Add More Media / Files</span>
        <span class="cv-prev-pill" id="cv-add-media-ver-pill">v1</span>
      </div>
      <button type="button" class="cv-modal-close" onclick="cvCloseModal('cv-add-media-modal')" aria-label="Close">&times;</button>
    </div>

    <form id="cv-add-media-form" onsubmit="cvSubmitAddMedia(event)" enctype="multipart/form-data">
      <input type="hidden" id="add-media-doc-id" value="">
      <div class="cv-modal-body">
        <div class="cv-archive-box">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9A5B00" stroke-width="2" style="flex-shrink:0; margin-top:2px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
          <div>
            <strong id="cv-add-media-doc-name" style="color:var(--cv-text); display:block;">Loading document...</strong>
            <div id="cv-add-media-existing" style="margin-top:2px; color:var(--cv-text-secondary);">New files will be attached alongside your existing files without replacing them.</div>
          </div>
        </div>
        <div class="cv-error-box" id="cv-add-media-error"></div>

        <div class="cv-field">
          <label for="add-file">Select Media / Files (PDF, JPG, PNG, WEBP · Max 15 MB each) <span style="color:#DC2626;">*</span></label>
          <div class="cv-dropzone" id="add-dropzone" onclick="document.getElementById('add-file').click()">
            <div style="font-size:0.84rem; font-weight:600; color:var(--cv-text);">Drag and drop files here or <span style="color:#9A5B00; text-decoration:underline; font-weight:700;">Browse File / Media</span></div>
            <div style="font-size:0.74rem; color:var(--cv-text-muted); margin-top:4px;">Pick one file now, then click Add Another File below to attach more</div>
            <input type="file" id="add-file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" style="display:none;" onchange="cvAddFilesToQueue('add', this)">
          </div>
          <div class="cv-media-list" id="add-media-list"></div>
          <div class="cv-add-more-row" id="add-add-more-row">
            <button type="button" class="cv-add-more-media-btn" onclick="document.getElementById('add-file').click()">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
              Add Another File / Media
            </button>
            <span class="cv-media-hint-count" id="add-media-count"></span>
          </div>
        </div>
      </div>

      <div class="cv-modal-foot">
        <button type="button" class="cv-btn cv-btn-secondary" onclick="cvCloseModal('cv-add-media-modal')">Cancel</button>
        <button type="submit" id="cv-add-media-submit" class="cv-btn cv-btn-primary">Attach Media</button>
      </div>
    </form>
  </div>
</div>

{{-- 4C. EDIT DOCUMENT DETAILS MODAL (In-place edit + optional file attachment without losing history) --}}
<div id="cv-edit-modal" class="cv-modal-backdrop" onclick="if(event.target.id==='cv-edit-modal') cvCloseModal('cv-edit-modal')">
  <div class="cv-modal" role="dialog" aria-modal="true" aria-labelledby="cv-edit-title">
    <div class="cv-modal-head">
      <div class="cv-modal-title-row">
        <span class="cv-modal-title" id="cv-edit-title">Edit Document Details</span>
        <span class="cv-prev-pill" id="cv-edit-version-pill">v1</span>
      </div>
      <button type="button" class="cv-modal-close" onclick="cvCloseModal('cv-edit-modal')" aria-label="Close">&times;</button>
    </div>

    <form id="cv-edit-form" onsubmit="cvSubmitEdit(event)" enctype="multipart/form-data">
      <input type="hidden" id="edit-doc-id" value="">
      <div class="cv-modal-body">
        <div class="cv-archive-box">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9A5B00" stroke-width="2" style="flex-shrink:0; margin-top:2px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
          <div>
            <strong style="color:var(--cv-text);">In-place editing:</strong>
            <div style="margin-top:2px; color:var(--cv-text-secondary);">Updates details on this record without deleting existing files or past versions. Attach extra files below if needed.</div>
          </div>
        </div>
        <div class="cv-error-box" id="cv-edit-error"></div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="edit-category">Select Category <span style="color:#DC2626;">*</span></label>
          <select id="edit-category" name="vault_category_id" required onchange="cvSyncEditCategoryChips()">
            <option value="">-- Choose Document Category --</option>
            @foreach($modalCategories as $cat)
              <option value="{{ $cat->id }}" data-slug="{{ $cat->slug }}">{{ $cat->name }}</option>
            @endforeach
          </select>
          <div class="cv-chip-row">
            @foreach($modalCategories as $cat)
              <button type="button" class="cv-quick-chip edit-cat-chip" data-cat-id="{{ $cat->id }}" onclick="cvPickEditCategoryChip('{{ $cat->id }}')">{{ $cat->name }}</button>
            @endforeach
          </div>
        </div>

        <div class="cv-form-grid" style="margin-bottom:12px;">
          <div class="cv-field">
            <label for="edit-tx-date">Transaction Date *</label>
            <input type="date" id="edit-tx-date" name="transaction_date" value="{{ $todayIso }}" oninput="cvSyncDatesFromTransactionDate('edit')" onchange="cvSyncDatesFromTransactionDate('edit')" required>
          </div>
          <div class="cv-field">
            <label for="edit-name">Doc Name <span style="color:#DC2626;">*</span></label>
            <input type="text" id="edit-name" name="document_name" required maxlength="180">
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="edit-purchase-from">Purchase From (Company / Agent Name)</label>
          <input type="text" id="edit-purchase-from" name="purchase_from" maxlength="180">
        </div>

        <div class="cv-form-grid" style="margin-bottom:12px;">
          <div class="cv-field">
            <label for="edit-issue-date">Issue Date <span style="color:#DC2626;">*</span></label>
            <input type="date" id="edit-issue-date" name="issue_date" required>
          </div>
          <div class="cv-field" id="edit-expiry-group">
            <label for="edit-expiry-date">Expiry Date <span style="color:#DC2626;">*</span></label>
            <input type="date" id="edit-expiry-date" name="expiry_date" required>
            <label style="display:inline-flex; align-items:center; gap:7px; cursor:pointer; font-size:0.78rem; font-weight:600; color:var(--cv-text-secondary); margin-top:7px; margin-bottom:0;">
              <input type="checkbox" id="edit-permanent" name="is_lifetime" value="1" onchange="cvTogglePermanent('edit-permanent', 'edit-expiry-date', 'edit-expiry-group')" style="width:15px; height:15px; accent-color:#111111;">
              <span>No Expiry (Permanent)</span>
            </label>
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="edit-payment-mode">Payment Mode</label>
          <select id="edit-payment-mode" name="payment_mode" onchange="cvSyncEditPaymentChips()">
            @foreach($paymentModes as $mode)
              <option value="{{ $mode }}">{{ $mode }}</option>
            @endforeach
          </select>
          <div class="cv-chip-row">
            @foreach(['Bank', 'Cash', 'G Pay', 'Paid by Consultant', 'N/A (No Payment)'] as $m)
              <button type="button" class="cv-quick-chip edit-pay-chip" data-pay="{{ $m }}" onclick="cvPickEditPaymentChip('{{ $m }}')">{{ $m }}</button>
            @endforeach
          </div>
        </div>

        <div class="cv-field" style="margin-bottom:12px;">
          <label for="edit-remarks">Remark / Note</label>
          <textarea id="edit-remarks" name="remarks" rows="2" maxlength="3000"></textarea>
        </div>

        <div class="cv-field">
          <label for="edit-file">Add Extra Files / Media (Optional · PDF, JPG, PNG, WEBP · Max 15 MB each)</label>
          <div class="cv-dropzone" id="edit-dropzone" onclick="document.getElementById('edit-file').click()">
            <div style="font-size:0.84rem; font-weight:600; color:var(--cv-text);">Drag and drop files here or <span style="color:#9A5B00; text-decoration:underline; font-weight:700;">Browse File / Media</span></div>
            <div style="font-size:0.74rem; color:var(--cv-text-muted); margin-top:4px;">Leave empty to update text/dates only, or attach up to 10 extra files without replacing existing ones</div>
            <input type="file" id="edit-file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" style="display:none;" onchange="cvAddFilesToQueue('edit', this)">
          </div>
          <div class="cv-media-list" id="edit-media-list"></div>
          <div class="cv-add-more-row" id="edit-add-more-row">
            <button type="button" class="cv-add-more-media-btn" onclick="document.getElementById('edit-file').click()">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
              Add Another File / Media
            </button>
            <span class="cv-media-count-note" id="edit-media-count"></span>
          </div>
        </div>
      </div>

      <div class="cv-modal-foot">
        <button type="button" class="cv-btn cv-btn-secondary" onclick="cvCloseModal('cv-edit-modal')">Cancel</button>
        <button type="submit" id="cv-edit-submit" class="cv-btn cv-btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>
@endif

{{-- 5. DOCUMENT PREVIEW MODAL --}}
<div id="cv-preview-modal" class="cv-modal-backdrop" onclick="if(event.target.id==='cv-preview-modal') cvCloseModal('cv-preview-modal')">
  <div class="cv-modal cv-modal-lg" role="dialog" aria-modal="true" aria-labelledby="cv-preview-title">
    <div class="cv-modal-head">
      <div>
        <div class="cv-modal-title-row">
          <span class="cv-modal-title" id="cv-preview-title">Document Preview</span>
          <span class="cv-badge-ver" id="cv-preview-version">v1</span>
          <span class="cv-badge cv-badge-active" id="cv-preview-status">Active</span>
        </div>
        <div style="font-size:0.76rem; color:var(--cv-text-muted); margin-top:3px;" id="cv-preview-meta"></div>
      </div>
      <div style="display:flex; align-items:center; gap:8px;">
        <a id="cv-preview-download" href="#" class="cv-btn cv-btn-primary cv-btn-sm">Download</a>
        <button type="button" class="cv-modal-close" onclick="cvCloseModal('cv-preview-modal')" aria-label="Close">&times;</button>
      </div>
    </div>

    <div class="cv-modal-body" style="padding:14px 20px; background:#F6F5F1;">
      <div id="cv-preview-files-bar" class="cv-preview-files-bar"></div>
      <div id="cv-preview-stage" style="background:#FFFFFF; border:1px solid var(--cv-border); border-radius:10px; min-height:460px; display:flex; align-items:center; justify-content:center; overflow:hidden;">
        <span style="color:var(--cv-text-muted); font-size:0.86rem;">Loading preview...</span>
      </div>
    </div>
  </div>
</div>

<script>
function cvEscape(v) {
  return String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[c]));
}

function cvToast(message, type = 'success') {
  const wrap = document.getElementById('cv-toast-wrap');
  const el = document.createElement('div');
  el.className = 'cv-toast ' + type;
  el.textContent = message;
  wrap.appendChild(el);
  setTimeout(() => el.remove(), 3500);
}

function cvOpenModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.add('open');
  document.body.classList.add('cv-modal-open');
  const body = el.querySelector('.cv-modal-body');
  if (body) body.scrollTop = 0;
}

function cvCloseModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
  if (!document.querySelector('.cv-modal-backdrop.open')) {
    document.body.classList.remove('cv-modal-open');
  }
  if (id === 'cv-preview-modal') {
    document.getElementById('cv-preview-stage').innerHTML = '';
    const bar = document.getElementById('cv-preview-files-bar');
    if (bar) { bar.innerHTML = ''; bar.classList.remove('has-multiple'); }
  }
}

document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    const openModals = document.querySelectorAll('.cv-modal-backdrop.open');
    if (openModals.length) {
      cvCloseModal(openModals[openModals.length - 1].id);
    }
  }
});

function cvPickSelectChip(selectId, value, chipSelector, datasetKey) {
  const sel = document.getElementById(selectId);
  if (sel) {
    sel.value = String(value);
    cvSyncSelectChips(selectId, chipSelector, datasetKey);
  }
}

function cvSyncSelectChips(selectId, chipSelector, datasetKey) {
  const val = document.getElementById(selectId)?.value || '';
  document.querySelectorAll(chipSelector).forEach(btn => {
    btn.classList.toggle('active', btn.dataset[datasetKey] === val);
  });
}

function cvPickCategoryChip(catId) {
  cvPickSelectChip('up-category', catId, '.up-cat-chip', 'catId');
}

function cvSyncCategoryChips() {
  cvSyncSelectChips('up-category', '.up-cat-chip', 'catId');
}

function cvPickPaymentChip(mode) {
  cvPickSelectChip('up-payment-mode', mode, '.up-pay-chip', 'pay');
}

function cvSyncPaymentChips() {
  cvSyncSelectChips('up-payment-mode', '.up-pay-chip', 'pay');
}

function cvPickEditCategoryChip(catId) {
  cvPickSelectChip('edit-category', catId, '.edit-cat-chip', 'catId');
}

function cvSyncEditCategoryChips() {
  cvSyncSelectChips('edit-category', '.edit-cat-chip', 'catId');
}

function cvPickEditPaymentChip(mode) {
  cvPickSelectChip('edit-payment-mode', mode, '.edit-pay-chip', 'pay');
}

function cvSyncEditPaymentChips() {
  cvSyncSelectChips('edit-payment-mode', '.edit-pay-chip', 'pay');
}

function cvAddOneYearIso(dateIso) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(dateIso || ''))) return '';
  const [y, m, d] = dateIso.split('-').map(Number);
  const targetYear = y + 1;
  const maxDay = new Date(Date.UTC(targetYear, m, 0)).getUTCDate();
  const targetDay = Math.min(d, maxDay);
  return `${String(targetYear).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(targetDay).padStart(2, '0')}`;
}

function cvSyncDatesFromTransactionDate(prefix) {
  const txEl = document.getElementById(`${prefix}-tx-date`);
  const issueEl = document.getElementById(`${prefix}-issue-date`);
  const expiryEl = document.getElementById(`${prefix}-expiry-date`);
  const permCb = document.getElementById(`${prefix}-permanent`);
  const txVal = txEl ? String(txEl.value || '').trim() : '';
  if (!/^\d{4}-\d{2}-\d{2}$/.test(txVal)) return;

  if (issueEl) {
    issueEl.value = txVal;
  }
  if (expiryEl && (!permCb || !permCb.checked)) {
    const nextYear = cvAddOneYearIso(txVal);
    if (nextYear) {
      expiryEl.value = nextYear;
    }
  }
}

function cvTogglePermanent(cbId, inputId, groupId) {
  const cb = document.getElementById(cbId);
  const input = document.getElementById(inputId);
  if (!cb || !input) return;
  if (cb.checked) {
    input.value = '';
    input.required = false;
    input.disabled = true;
  } else {
    input.required = true;
    input.disabled = false;
    if (!input.value) {
      const prefix = cbId.split('-')[0];
      const baseDate = document.getElementById(`${prefix}-issue-date`)?.value
        || document.getElementById(`${prefix}-tx-date`)?.value
        || '';
      const plusOneYear = cvAddOneYearIso(baseDate);
      if (plusOneYear) input.value = plusOneYear;
    }
  }
}

function cvFormatBytes(bytes) {
  if (!bytes) return '0 KB';
  if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
  return (bytes / 1024).toFixed(1) + ' KB';
}

const CV_ALLOWED_EXTS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
const CV_MAX_FILE_BYTES = 15728640;
const CV_MAX_BATCH_FILES = 10;

const cvMediaQueues = {
  up: [],
  ver: [],
  ren: [],
  add: [],
  edit: [],
};

const cvQueueErrorBoxMap = {
  up: 'cv-upload-error',
  ver: 'cv-version-error',
  ren: 'cv-renew-error',
  add: 'cv-add-media-error',
  edit: 'cv-edit-error',
};

function cvValidateSingleFile(file) {
  const ext = (file.name.split('.').pop() || '').toLowerCase();
  if (!CV_ALLOWED_EXTS.includes(ext)) {
    return `"${file.name}" is not supported. Only PDF, JPG, JPEG, PNG, and WEBP files are allowed.`;
  }
  if (file.size <= 0 || file.size > CV_MAX_FILE_BYTES) {
    return `"${file.name}" must be between 1 byte and 15 MB.`;
  }
  return null;
}

function cvAddFileListToQueue(key, fileList) {
  const errBox = cvQueueErrorBoxMap[key];
  const incoming = Array.from(fileList || []);
  if (!incoming.length) return;

  const queue = cvMediaQueues[key] || (cvMediaQueues[key] = []);
  const errors = [];

  for (const file of incoming) {
    if (queue.length >= CV_MAX_BATCH_FILES) {
      errors.push(`Maximum ${CV_MAX_BATCH_FILES} files can be attached at once.`);
      break;
    }
    const err = cvValidateSingleFile(file);
    if (err) {
      errors.push(err);
      continue;
    }
    queue.push(file);
  }

  if (errors.length && errBox) {
    cvShowBoxError(errBox, errors[0]);
  } else if (errBox) {
    cvShowBoxError(errBox, '');
  }

  cvRenderMediaQueue(key);
  const addMore = document.getElementById(key + '-add-more-row');
  if (addMore && typeof addMore.scrollIntoView === 'function') {
    addMore.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
}

function cvAddFilesToQueue(key, inputEl) {
  if (!inputEl) return;
  if (inputEl.files && inputEl.files.length > 0) {
    cvAddFileListToQueue(key, inputEl.files);
  }
  inputEl.value = '';
}

function cvRemoveQueuedFile(key, idx) {
  const queue = cvMediaQueues[key];
  if (!Array.isArray(queue)) return;
  queue.splice(idx, 1);
  cvRenderMediaQueue(key);
}

function cvClearMediaQueue(key) {
  cvMediaQueues[key] = [];
  const input = document.getElementById(key + '-file');
  if (input) input.value = '';
  cvRenderMediaQueue(key);
}

function cvRenderMediaQueue(key) {
  const queue = cvMediaQueues[key] || [];
  const listEl = document.getElementById(key + '-media-list');
  const addMoreRow = document.getElementById(key + '-add-more-row');
  const countEl = document.getElementById(key + '-media-count');
  if (!listEl) return;

  if (!queue.length) {
    listEl.classList.remove('has-items');
    listEl.innerHTML = '';
    if (addMoreRow) addMoreRow.classList.remove('is-visible');
    if (countEl) countEl.textContent = '';
    return;
  }

  listEl.classList.add('has-items');
  listEl.innerHTML = queue.map((file, idx) => {
    const ext = (file.name.split('.').pop() || '').toLowerCase();
    const isPdf = ext === 'pdf';
    const showPrimary = key !== 'add' && idx === 0 && queue.length > 1;
    return `
      <div class="cv-media-item">
        <div class="cv-media-item-left">
          <span class="cv-media-idx">${idx + 1}</span>
          <span class="cv-media-type-tag ${isPdf ? 'is-pdf' : 'is-img'}">${isPdf ? 'PDF' : ext.toUpperCase()}</span>
          <span class="cv-media-name" title="${cvEscape(file.name)}">${cvEscape(file.name)}</span>
          <span class="cv-media-size">(${cvFormatBytes(file.size)})</span>
          ${showPrimary ? '<span class="cv-media-primary-tag">Primary</span>' : ''}
        </div>
        <button type="button" class="cv-media-remove" onclick="cvRemoveQueuedFile('${key}', ${idx})" aria-label="Remove ${cvEscape(file.name)}">Remove</button>
      </div>
    `;
  }).join('');

  if (addMoreRow) {
    addMoreRow.classList.add('is-visible');
    const addBtn = addMoreRow.querySelector('.cv-add-more-media-btn');
    if (addBtn) {
      addBtn.style.display = queue.length >= CV_MAX_BATCH_FILES ? 'none' : 'inline-flex';
    }
  }
  if (countEl) {
    countEl.textContent = `${queue.length} of ${CV_MAX_BATCH_FILES} files selected`;
  }
}

function cvBindMultiDropzone(zoneId, queueKey) {
  const zone = document.getElementById(zoneId);
  if (!zone) return;

  ['dragenter', 'dragover'].forEach(evt => {
    zone.addEventListener(evt, e => { e.preventDefault(); zone.classList.add('dragover'); });
  });
  ['dragleave', 'drop'].forEach(evt => {
    zone.addEventListener(evt, e => { e.preventDefault(); zone.classList.remove('dragover'); });
  });
  zone.addEventListener('drop', e => {
    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
      cvAddFileListToQueue(queueKey, e.dataTransfer.files);
    }
  });
}

function cvValidateQueue(key, required = true) {
  const queue = cvMediaQueues[key] || [];
  if (!queue.length) {
    return required ? 'Please select at least one PDF, JPG, PNG, or WEBP file (max 15 MB each).' : null;
  }
  for (const file of queue) {
    const err = cvValidateSingleFile(file);
    if (err) return err;
  }
  return null;
}

function cvAppendQueueToFormData(formData, key, primaryField = 'document_file', extraField = 'additional_files[]') {
  const queue = cvMediaQueues[key] || [];
  formData.delete(primaryField);
  formData.delete(extraField);
  queue.forEach((file, idx) => {
    if (primaryField && idx === 0) {
      formData.append(primaryField, file, file.name);
    } else {
      formData.append(extraField, file, file.name);
    }
  });
}

function cvValidateDateOrder(issueId, expiryId, permId = null) {
  const isPerm = permId ? Boolean(document.getElementById(permId)?.checked) : false;
  if (isPerm) return null;
  const issueVal = document.getElementById(issueId)?.value || '';
  const expiryVal = document.getElementById(expiryId)?.value || '';
  if (!expiryVal) return 'Expiry date is required unless No Expiry (Permanent) is selected.';
  if (issueVal && expiryVal < issueVal) return 'Expiry date cannot be earlier than the issue date.';
  return null;
}

function cvExtractFetchError(res, data, fallback) {
  if (res.status === 401 || res.status === 419) {
    return 'Your session has expired. Please refresh the page and sign in again.';
  }
  if (res.status === 403) {
    return data.message || 'You do not have permission to perform this action.';
  }
  const firstErr = data && data.errors ? Object.values(data.errors).flat()[0] : null;
  return firstErr || (data && data.message) || fallback;
}

function cvStatusBadgeClass(statusLabel) {
  const s = String(statusLabel || '').toLowerCase();
  if (s.includes('expired')) return 'cv-badge cv-badge-expired';
  if (s.includes('expiring')) return 'cv-badge cv-badge-expiring';
  if (s.includes('stopped')) return 'cv-badge cv-badge-stopped';
  if (s.includes('latest')) return 'cv-badge cv-badge-active';
  if (s.includes('previous') || s.includes('archived')) return 'cv-badge cv-badge-permanent';
  return 'cv-badge cv-badge-active';
}

@if(empty($isReadOnly))
document.addEventListener('DOMContentLoaded', function() {
  cvBindMultiDropzone('up-dropzone', 'up');
  cvBindMultiDropzone('ver-dropzone', 'ver');
  cvBindMultiDropzone('ren-dropzone', 'ren');
  cvBindMultiDropzone('add-dropzone', 'add');
  cvBindMultiDropzone('edit-dropzone', 'edit');
});

function cvShowBoxError(boxId, message) {
  const box = document.getElementById(boxId);
  if (!box) return;
  box.style.display = message ? 'block' : 'none';
  box.textContent = message || '';
}

function cvOpenUploadModal(defaultCategoryId = null) {
  if (window.isReadOnly) {
    cvToast('You have read-only access.', 'error');
    return;
  }
  const form = document.getElementById('cv-upload-form');
  form.reset();
  document.getElementById('up-tx-date').value = window.vaultTodayIso;
  cvSyncDatesFromTransactionDate('up');
  document.getElementById('up-payment-mode').value = 'Bank';
  cvClearMediaQueue('up');
  cvTogglePermanent('up-permanent', 'up-expiry-date', 'up-expiry-group');
  cvShowBoxError('cv-upload-error', '');
  if (defaultCategoryId) {
    document.getElementById('up-category').value = String(defaultCategoryId);
  }
  cvSyncCategoryChips();
  cvSyncPaymentChips();
  cvOpenModal('cv-upload-modal');
}

async function cvSubmitUpload(e) {
  e.preventDefault();
  cvShowBoxError('cv-upload-error', '');
  const dateErr = cvValidateDateOrder('up-issue-date', 'up-expiry-date', 'up-permanent');
  if (dateErr) { cvShowBoxError('cv-upload-error', dateErr); return; }
  const fileErr = cvValidateQueue('up', true);
  if (fileErr) { cvShowBoxError('cv-upload-error', fileErr); return; }

  const uploadFormEl = document.getElementById('cv-upload-form');
  if (typeof window.cvForceUppercaseForm === 'function') window.cvForceUppercaseForm(uploadFormEl);
  const btn = document.getElementById('cv-upload-submit');
  const formData = new FormData(uploadFormEl);
  cvAppendQueueToFormData(formData, 'up', 'document_file', 'additional_files[]');

  btn.disabled = true;
  btn.textContent = 'Uploading...';
  try {
    const res = await fetch(`${window.vaultBaseUrl}/upload`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: formData
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      throw new Error(cvExtractFetchError(res, data, 'Upload failed.'));
    }
    cvCloseModal('cv-upload-modal');
    cvToast(data.message || 'Document uploaded successfully.');
    setTimeout(() => window.location.reload(), 450);
  } catch (err) {
    cvShowBoxError('cv-upload-error', err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = 'Upload Document';
  }
}

async function cvOpenUpdateVersionModal(docId) {
  if (window.isReadOnly) {
    cvToast('You have read-only access.', 'error');
    return;
  }
  cvShowBoxError('cv-version-error', '');
  cvClearMediaQueue('ver');
  document.getElementById('ver-doc-id').value = docId;
  document.getElementById('cv-version-archive-desc').textContent = 'Loading previous version details...';
  cvOpenModal('cv-version-modal');

  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}`, {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error(data.message || 'Could not load document.');
    const d = data.document;
    const nextV = (Number(d.current_version) || 1) + 1;
    const labelFile = d.file_original_name || d.title;
    const spanText = d.is_lifetime ? `Issued ${d.issue_date || '—'}` : `${d.issue_date || '—'} – ${d.expiry_date || '—'}`;

    document.getElementById('cv-version-title').textContent = `Update Version (v${nextV})`;
    document.getElementById('cv-version-prev-pill').textContent = `Previous: v${d.current_version}`;
    document.getElementById('cv-version-submit').textContent = `Save Update (v${nextV})`;
    document.getElementById('cv-version-archive-desc').textContent = `${labelFile} (v${d.current_version} · ${spanText}) will move to History`;
    document.getElementById('ver-category-name').value = String(d.category_name || '').toUpperCase();
    document.getElementById('ver-tx-date').value = window.vaultTodayIso;
    document.getElementById('ver-name').value = String(d.title || '').toUpperCase();
    document.getElementById('ver-purchase-from').value = String(d.purchase_from || '').toUpperCase();
    document.getElementById('ver-payment-mode').value = d.payment_mode || 'Bank';
    document.getElementById('ver-issue-date').value = d.issue_date_iso || window.vaultTodayIso;
    document.getElementById('ver-permanent').checked = Boolean(d.is_lifetime);
    document.getElementById('ver-expiry-date').value = d.is_lifetime ? '' : (d.expiry_date_iso || '');
    document.getElementById('ver-remarks').value = String(d.notes || '').toUpperCase();
    cvTogglePermanent('ver-permanent', 'ver-expiry-date', 'ver-expiry-group');
  } catch (err) {
    cvShowBoxError('cv-version-error', err.message);
  }
}

async function cvSubmitVersion(e) {
  e.preventDefault();
  cvShowBoxError('cv-version-error', '');
  const dateErr = cvValidateDateOrder('ver-issue-date', 'ver-expiry-date', 'ver-permanent');
  if (dateErr) { cvShowBoxError('cv-version-error', dateErr); return; }
  const fileErr = cvValidateQueue('ver', true);
  if (fileErr) { cvShowBoxError('cv-version-error', fileErr); return; }

  const versionFormEl = document.getElementById('cv-version-form');
  if (typeof window.cvForceUppercaseForm === 'function') window.cvForceUppercaseForm(versionFormEl);
  const docId = document.getElementById('ver-doc-id').value;
  const btn = document.getElementById('cv-version-submit');
  const prevText = btn.textContent;
  const formData = new FormData(versionFormEl);
  cvAppendQueueToFormData(formData, 'ver', 'document_file', 'additional_files[]');

  btn.disabled = true;
  btn.textContent = 'Saving...';
  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}/version`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: formData
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      throw new Error(cvExtractFetchError(res, data, 'Could not update document version.'));
    }
    cvCloseModal('cv-version-modal');
    cvToast(data.message || 'New document version saved.');
    setTimeout(() => window.location.reload(), 450);
  } catch (err) {
    cvShowBoxError('cv-version-error', err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = prevText;
  }
}

async function cvOpenRenewModal(docId) {
  if (window.isReadOnly) {
    cvToast('You have read-only access.', 'error');
    return;
  }
  cvShowBoxError('cv-renew-error', '');
  cvClearMediaQueue('ren');
  document.getElementById('ren-doc-id').value = docId;
  document.getElementById('cv-renew-archive-desc').textContent = 'Loading current policy details...';
  cvOpenModal('cv-renew-modal');

  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}`, {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error(data.message || 'Could not load policy.');
    const d = data.document;
    const nextV = (Number(d.current_version) || 1) + 1;
    const labelFile = d.file_original_name || d.title;

    document.getElementById('cv-renew-title').textContent = `${d.is_insurance ? 'Renew Policy' : 'Renew Document'} (v${nextV})`;
    document.getElementById('cv-renew-prev-pill').textContent = `Previous: v${d.current_version}`;
    document.getElementById('cv-renew-submit').textContent = `Save Renewal (v${nextV})`;
    document.getElementById('cv-renew-archive-desc').textContent = `${labelFile} (v${d.current_version} · ${d.issue_date || '—'} – ${d.expiry_date || '—'}) will move to History`;
    document.getElementById('ren-category-locked').value = String(d.category_name || 'Insurance').toUpperCase();
    document.getElementById('ren-tx-date').value = window.vaultTodayIso;
    document.getElementById('ren-name').value = String(d.title || '').toUpperCase();
    document.getElementById('ren-purchase-from').value = String(d.purchase_from || '').toUpperCase();
    document.getElementById('ren-payment-mode').value = d.payment_mode || 'Bank';
    cvSyncDatesFromTransactionDate('ren');
    document.getElementById('ren-remarks').value = '';
  } catch (err) {
    cvShowBoxError('cv-renew-error', err.message);
  }
}

async function cvSubmitRenewal(e) {
  e.preventDefault();
  cvShowBoxError('cv-renew-error', '');
  const dateErr = cvValidateDateOrder('ren-issue-date', 'ren-expiry-date', null);
  if (dateErr) { cvShowBoxError('cv-renew-error', dateErr); return; }
  const fileErr = cvValidateQueue('ren', true);
  if (fileErr) { cvShowBoxError('cv-renew-error', fileErr); return; }

  const renewFormEl = document.getElementById('cv-renew-form');
  if (typeof window.cvForceUppercaseForm === 'function') window.cvForceUppercaseForm(renewFormEl);
  const docId = document.getElementById('ren-doc-id').value;
  const btn = document.getElementById('cv-renew-submit');
  const prevText = btn.textContent;
  const formData = new FormData(renewFormEl);
  cvAppendQueueToFormData(formData, 'ren', 'document_file', 'additional_files[]');

  btn.disabled = true;
  btn.textContent = 'Saving...';
  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}/renew`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: formData
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      throw new Error(cvExtractFetchError(res, data, 'Could not save renewal.'));
    }
    cvCloseModal('cv-renew-modal');
    cvToast(data.message || 'Policy renewed successfully.');
    setTimeout(() => window.location.reload(), 450);
  } catch (err) {
    cvShowBoxError('cv-renew-error', err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = prevText;
  }
}

async function cvOpenAddMediaModal(docId) {
  if (window.isReadOnly) {
    cvToast('You have read-only access.', 'error');
    return;
  }
  cvShowBoxError('cv-add-media-error', '');
  cvClearMediaQueue('add');
  document.getElementById('add-media-doc-id').value = String(docId);
  document.getElementById('cv-add-media-doc-name').textContent = 'Loading document...';
  document.getElementById('cv-add-media-existing').textContent = 'New files will be attached alongside existing files without replacing them.';
  cvOpenModal('cv-add-media-modal');

  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}`, {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) throw new Error(cvExtractFetchError(res, data, 'Could not load document.'));
    const d = data.document;
    const count = Number(d.file_count || 0);
    document.getElementById('cv-add-media-doc-name').textContent = d.title;
    document.getElementById('cv-add-media-ver-pill').textContent = `v${d.current_version}`;
    document.getElementById('cv-add-media-existing').textContent = count > 0
      ? `Currently ${count} file${count === 1 ? '' : 's'} attached to v${d.current_version}. New files will be added alongside them.`
      : `Attach one or more PDF or image files to v${d.current_version}.`;
  } catch (err) {
    cvShowBoxError('cv-add-media-error', err.message);
  }
}

async function cvSubmitAddMedia(e) {
  e.preventDefault();
  cvShowBoxError('cv-add-media-error', '');
  const fileErr = cvValidateQueue('add', true);
  if (fileErr) { cvShowBoxError('cv-add-media-error', fileErr); return; }

  const docId = document.getElementById('add-media-doc-id').value;
  const btn = document.getElementById('cv-add-media-submit');
  const prevText = btn.textContent;
  const formData = new FormData();
  cvAppendQueueToFormData(formData, 'add', null, 'media_files[]');

  btn.disabled = true;
  btn.textContent = 'Attaching...';
  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}/media`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: formData
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      throw new Error(cvExtractFetchError(res, data, 'Could not attach media files.'));
    }
    cvCloseModal('cv-add-media-modal');
    cvToast(data.message || 'Additional media files attached.');
    setTimeout(() => window.location.reload(), 450);
  } catch (err) {
    cvShowBoxError('cv-add-media-error', err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = prevText;
  }
}

async function cvOpenEditModal(docId) {
  if (window.isReadOnly) {
    cvToast('You have read-only access.', 'error');
    return;
  }
  cvShowBoxError('cv-edit-error', '');
  cvClearMediaQueue('edit');
  document.getElementById('edit-doc-id').value = String(docId);
  cvOpenModal('cv-edit-modal');

  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}`, {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) throw new Error(cvExtractFetchError(res, data, 'Could not load document.'));
    const d = data.document;

    document.getElementById('cv-edit-version-pill').textContent = `v${d.current_version || 1}`;
    document.getElementById('edit-category').value = String(d.vault_category_id || '');
    document.getElementById('edit-tx-date').value = d.transaction_date_iso || window.vaultTodayIso;
    document.getElementById('edit-name').value = String(d.title || '').toUpperCase();
    document.getElementById('edit-purchase-from').value = String(d.purchase_from || '').toUpperCase();
    document.getElementById('edit-payment-mode').value = d.payment_mode || 'N/A (No Payment)';
    document.getElementById('edit-issue-date').value = d.issue_date_iso || window.vaultTodayIso;
    document.getElementById('edit-permanent').checked = Boolean(d.is_lifetime);
    document.getElementById('edit-expiry-date').value = d.is_lifetime ? '' : (d.expiry_date_iso || '');
    document.getElementById('edit-remarks').value = String(d.notes || '').toUpperCase();
    cvTogglePermanent('edit-permanent', 'edit-expiry-date', 'edit-expiry-group');
    cvSyncEditCategoryChips();
    cvSyncEditPaymentChips();
  } catch (err) {
    cvShowBoxError('cv-edit-error', err.message);
  }
}

async function cvSubmitEdit(e) {
  e.preventDefault();
  cvShowBoxError('cv-edit-error', '');
  const dateErr = cvValidateDateOrder('edit-issue-date', 'edit-expiry-date', 'edit-permanent');
  if (dateErr) { cvShowBoxError('cv-edit-error', dateErr); return; }
  const fileErr = cvValidateQueue('edit', false);
  if (fileErr) { cvShowBoxError('cv-edit-error', fileErr); return; }

  const editFormEl = document.getElementById('cv-edit-form');
  if (typeof window.cvForceUppercaseForm === 'function') window.cvForceUppercaseForm(editFormEl);
  const docId = document.getElementById('edit-doc-id').value;
  const btn = document.getElementById('cv-edit-submit');
  const prevText = btn.textContent;
  const formData = new FormData(editFormEl);
  if ((cvMediaQueues.edit || []).length > 0) {
    cvAppendQueueToFormData(formData, 'edit', null, 'additional_files[]');
  }

  btn.disabled = true;
  btn.textContent = 'Saving...';
  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}/edit`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: formData
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      throw new Error(cvExtractFetchError(res, data, 'Could not save document changes.'));
    }
    cvCloseModal('cv-edit-modal');
    cvToast(data.message || 'Document updated successfully.');
    setTimeout(() => window.location.reload(), 450);
  } catch (err) {
    cvShowBoxError('cv-edit-error', err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = prevText;
  }
}
@endif

let cvPreviewRequestSeq = 0;
let cvPreviewState = { files: [], baseMeta: '', docTitle: '', verNum: 1 };

function cvSelectPreviewFile(idx) {
  const files = cvPreviewState.files || [];
  const file = files[idx];
  const stage = document.getElementById('cv-preview-stage');
  const dlBtn = document.getElementById('cv-preview-download');
  const metaEl = document.getElementById('cv-preview-meta');

  document.querySelectorAll('#cv-preview-files-bar .cv-preview-file-tab').forEach((btn, i) => {
    btn.classList.toggle('active', i === idx);
  });

  if (!file || !file.preview_url) {
    if (dlBtn) dlBtn.style.display = 'none';
    stage.innerHTML = `<div style="text-align:center; padding:3rem 1.5rem; color:var(--cv-text-muted);">
      <div style="font-weight:700; color:var(--cv-text); margin-bottom:6px;">No file attached to version v${cvPreviewState.verNum}</div>
      <div style="font-size:0.84rem;">Use Add Media, Update Version, or Renew Policy to attach a PDF or image file.</div>
    </div>`;
    return;
  }

  if (dlBtn) {
    dlBtn.href = file.download_url || file.preview_url;
    dlBtn.style.display = 'inline-flex';
  }
  if (metaEl) {
    const sizeText = file.size_kb ? ` (${file.size_kb} KB)` : '';
    metaEl.textContent = `${cvPreviewState.baseMeta} · File ${idx + 1} of ${files.length}: ${file.original_name || 'Document'}${sizeText}`;
  }

  const isImg = Boolean(file.is_image) || (file.mime && file.mime.startsWith('image/'));
  if (isImg) {
    stage.innerHTML = `<img src="${cvEscape(file.preview_url)}" alt="${cvEscape(file.original_name || cvPreviewState.docTitle)}" style="max-width:100%; max-height:70vh; object-fit:contain; display:block;">`;
  } else {
    stage.innerHTML = `<iframe src="${cvEscape(file.preview_url)}" title="${cvEscape(file.original_name || cvPreviewState.docTitle)}" style="width:100%; height:68vh; border:none;"></iframe>`;
  }
}

async function cvOpenPreviewModal(docId, versionId = null, fileId = null) {
  const reqId = ++cvPreviewRequestSeq;
  const stage = document.getElementById('cv-preview-stage');
  const bar = document.getElementById('cv-preview-files-bar');
  stage.innerHTML = '<span style="color:var(--cv-text-muted); padding:2rem;">Loading preview...</span>';
  if (bar) { bar.innerHTML = ''; bar.classList.remove('has-multiple'); }
  cvOpenModal('cv-preview-modal');

  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}?log_view=1`, {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await res.json().catch(() => ({}));
    if (reqId !== cvPreviewRequestSeq) return;
    if (!res.ok || !data.success) throw new Error(cvExtractFetchError(res, data, 'Document could not be loaded.'));
    const d = data.document;

    let targetVersion = null;
    if (versionId && Array.isArray(d.versions)) {
      targetVersion = d.versions.find(v => Number(v.id) === Number(versionId)) || null;
    }

    const verNum = targetVersion ? targetVersion.version_number : d.current_version;
    const issueStr = targetVersion ? targetVersion.issue_date : d.issue_date;
    const expiryStr = targetVersion ? targetVersion.expiry_date : d.expiry_date;
    const statusLabel = targetVersion ? targetVersion.version_status : d.computed_status_label;
    const issuer = targetVersion ? (targetVersion.purchase_from || '—') : (d.purchase_from || '—');

    let files = targetVersion
      ? (Array.isArray(targetVersion.files) ? targetVersion.files : [])
      : (Array.isArray(d.files) ? d.files : []);

    if (!files.length) {
      const fallbackPreview = targetVersion ? targetVersion.preview_url : d.file_preview_url;
      const fallbackDownload = targetVersion ? targetVersion.download_url : d.file_download_url;
      if (fallbackPreview) {
        files = [{
          id: null,
          original_name: targetVersion ? targetVersion.file_original_name : d.file_original_name,
          mime: targetVersion ? targetVersion.file_mime : d.file_mime,
          size_kb: targetVersion ? targetVersion.file_size_kb : d.file_size_kb,
          preview_url: fallbackPreview,
          download_url: fallbackDownload,
        }];
      }
    }

    document.getElementById('cv-preview-title').textContent = d.title;
    document.getElementById('cv-preview-version').textContent = `v${verNum}`;
    const statusEl = document.getElementById('cv-preview-status');
    statusEl.textContent = statusLabel;
    statusEl.className = cvStatusBadgeClass(statusLabel);

    const baseMeta = `${d.category_name} · Purchase From: ${issuer} · Issue: ${issueStr || '—'} · Expiry: ${expiryStr || '—'}`;
    cvPreviewState = { files, baseMeta, docTitle: d.title, verNum };

    if (!files.length) {
      document.getElementById('cv-preview-meta').textContent = baseMeta;
      cvSelectPreviewFile(0);
      return;
    }

    let initialIdx = 0;
    if (fileId !== null && fileId !== undefined) {
      const foundIdx = files.findIndex(f => Number(f.id) === Number(fileId));
      if (foundIdx >= 0) initialIdx = foundIdx;
    }

    if (bar && files.length > 1) {
      bar.classList.add('has-multiple');
      bar.innerHTML = `<span class="cv-preview-files-label">Attached Files (${files.length}):</span>` +
        files.map((f, idx) => `
          <button type="button" class="cv-preview-file-tab ${idx === initialIdx ? 'active' : ''}" onclick="cvSelectPreviewFile(${idx})" title="${cvEscape(f.original_name || ('File ' + (idx + 1)))}">
            <span>${idx + 1}.</span>
            <span class="cv-preview-file-tab-name">${cvEscape(f.original_name || ('File ' + (idx + 1)))}</span>
          </button>
        `).join('');
    }

    cvSelectPreviewFile(initialIdx);
  } catch (err) {
    stage.innerHTML = `<div style="padding:2rem; color:#B91C1C; font-weight:600;">${cvEscape(err.message)}</div>`;
  }
}

function cvToggleDocRow(docId, btnEl) {
  const row = document.getElementById('cv-expand-' + docId);
  if (!row) return;
  const nowOpen = row.classList.toggle('is-open');
  if (btnEl) btnEl.classList.toggle('open', nowOpen);
}

@if(empty($isReadOnly))
function cvOpenStopModal(docId, docTitle, isInsurance, categoryName) {
  if (window.isReadOnly) {
    cvToast('You have read-only access.', 'error');
    return;
  }
  cvShowBoxError('cv-stop-error', '');
  document.getElementById('stop-doc-id').value = String(docId);
  document.getElementById('stop-reason').value = '';
  document.getElementById('cv-stop-title').textContent = isInsurance ? 'Stop Insurance Policy' : 'Stop Document';
  document.getElementById('cv-stop-doc-label').textContent = `${docTitle} (${categoryName || 'Company Vault'})`;
  document.getElementById('cv-stop-submit').textContent = isInsurance ? 'Confirm Stop Policy' : 'Confirm Stop Document';
  cvOpenModal('cv-stop-modal');
}

async function cvSubmitStop(e) {
  e.preventDefault();
  cvShowBoxError('cv-stop-error', '');
  const stopReasonEl = document.getElementById('stop-reason');
  if (typeof window.cvApplyUppercaseValue === 'function') window.cvApplyUppercaseValue(stopReasonEl);
  const docId = document.getElementById('stop-doc-id').value;
  const reason = (stopReasonEl?.value || '').trim();
  const btn = document.getElementById('cv-stop-submit');
  const prevText = btn.textContent;

  btn.disabled = true;
  btn.textContent = 'Stopping...';
  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}/stop`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken,
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({ reason })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      throw new Error(cvExtractFetchError(res, data, 'Could not stop document.'));
    }
    cvCloseModal('cv-stop-modal');
    cvToast(data.message || 'Document stopped.');
    setTimeout(() => window.location.reload(), 450);
  } catch (err) {
    cvShowBoxError('cv-stop-error', err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = prevText;
  }
}

async function cvResumeDocument(docId, docTitle, isInsurance, btnEl) {
  if (window.isReadOnly) {
    cvToast('You have read-only access.', 'error');
    return;
  }
  if (btnEl) btnEl.disabled = true;
  try {
    const res = await fetch(`${window.vaultBaseUrl}/document/${docId}/resume`, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': window.csrfToken,
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      }
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      throw new Error(cvExtractFetchError(res, data, 'Could not resume document.'));
    }
    cvToast(data.message || `${isInsurance ? 'Policy' : 'Document'} resumed.`);
    setTimeout(() => window.location.reload(), 450);
  } catch (err) {
    cvToast(err.message, 'error');
    if (btnEl) btnEl.disabled = false;
  }
}
@endif
</script>
