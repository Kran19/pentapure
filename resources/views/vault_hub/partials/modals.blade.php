@php
  $modalCategories = $vaultCanonicalCategories ?? ($categories ?? collect());
  $paymentModes = \App\Models\VaultDocument::PAYMENT_MODES;
  $todayIso = \App\Models\VaultDocument::todayIst()->toDateString();
@endphp

{{-- 1. UPLOAD COMPANY DOCUMENT MODAL (PDF Pages 1 & 10) --}}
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
            <label for="up-tx-date">Transaction Date (Auto)</label>
            <div class="cv-lock-input-wrap">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
              <input type="date" id="up-tx-date" name="transaction_date" value="{{ $todayIso }}" readonly>
            </div>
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
            <input type="date" id="up-expiry-date" name="expiry_date" required>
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
          <label for="up-file">Upload File (PDF / JPG · Max 15 MB) <span style="color:#DC2626;">*</span></label>
          <div class="cv-dropzone" id="up-dropzone" onclick="document.getElementById('up-file').click()">
            <div style="font-size:0.84rem; font-weight:600; color:var(--cv-text);">Drag and drop PDF or JPG here or <span style="color:#9A5B00; text-decoration:underline; font-weight:700;">Browse File</span></div>
            <input type="file" id="up-file" name="document_file" accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg" style="display:none;" onchange="cvHandleFilePicked('up-file', 'up-file-chip')">
          </div>
          <div class="cv-file-chip" id="up-file-chip"></div>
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
            <label for="ver-tx-date">Transaction Date (Auto)</label>
            <div class="cv-lock-input-wrap">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
              <input type="date" id="ver-tx-date" name="transaction_date" value="{{ $todayIso }}" readonly>
            </div>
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
          <label for="ver-file">Upload File (PDF / JPG · Max 15 MB) <span style="color:#DC2626;">*</span></label>
          <div class="cv-dropzone" id="ver-dropzone" onclick="document.getElementById('ver-file').click()">
            <div style="font-size:0.84rem; font-weight:600; color:var(--cv-text);">Drag and drop new PDF or JPG here or <span style="color:#9A5B00; text-decoration:underline; font-weight:700;">Browse File</span></div>
            <input type="file" id="ver-file" name="document_file" accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg" style="display:none;" onchange="cvHandleFilePicked('ver-file', 'ver-file-chip')">
          </div>
          <div class="cv-file-chip" id="ver-file-chip"></div>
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
            <label for="ren-tx-date">Transaction Date (Auto)</label>
            <div class="cv-lock-input-wrap">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
              <input type="date" id="ren-tx-date" name="transaction_date" value="{{ $todayIso }}" readonly>
            </div>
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
            <input type="date" id="ren-expiry-date" name="expiry_date" required>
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
          <label for="ren-file">Upload File (PDF / JPG · Max 15 MB) <span style="color:#DC2626;">*</span></label>
          <div class="cv-dropzone" id="ren-dropzone" onclick="document.getElementById('ren-file').click()">
            <div style="font-size:0.84rem; font-weight:600; color:var(--cv-text);">Drag and drop new PDF or JPG here or <span style="color:#9A5B00; text-decoration:underline; font-weight:700;">Browse File</span></div>
            <input type="file" id="ren-file" name="document_file" accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg" style="display:none;" onchange="cvHandleFilePicked('ren-file', 'ren-file-chip')">
          </div>
          <div class="cv-file-chip" id="ren-file-chip"></div>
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
  if (el) el.classList.add('open');
}

function cvCloseModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
  if (id === 'cv-preview-modal') {
    document.getElementById('cv-preview-stage').innerHTML = '';
  }
}

function cvPickCategoryChip(catId) {
  const sel = document.getElementById('up-category');
  if (sel) {
    sel.value = String(catId);
    cvSyncCategoryChips();
  }
}

function cvSyncCategoryChips() {
  const val = document.getElementById('up-category')?.value || '';
  document.querySelectorAll('.up-cat-chip').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.catId === val);
  });
}

function cvPickPaymentChip(mode) {
  const sel = document.getElementById('up-payment-mode');
  if (sel) {
    sel.value = mode;
    cvSyncPaymentChips();
  }
}

function cvSyncPaymentChips() {
  const val = document.getElementById('up-payment-mode')?.value || '';
  document.querySelectorAll('.up-pay-chip').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.pay === val);
  });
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
  }
}

function cvFormatBytes(bytes) {
  if (!bytes) return '0 KB';
  if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
  return (bytes / 1024).toFixed(1) + ' KB';
}

function cvHandleFilePicked(inputId, chipId) {
  const input = document.getElementById(inputId);
  const chip = document.getElementById(chipId);
  if (!input || !chip) return;
  const file = input.files && input.files[0];
  if (!file) {
    chip.style.display = 'none';
    chip.innerHTML = '';
    return;
  }
  chip.style.display = 'flex';
  chip.innerHTML = `
    <span style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">&#10003; Selected: ${cvEscape(file.name)} (${cvFormatBytes(file.size)})</span>
    <button type="button" onclick="cvClearFile('${inputId}','${chipId}')" style="background:none;border:none;color:#166534;font-weight:700;cursor:pointer;">Remove</button>
  `;
}

function cvClearFile(inputId, chipId) {
  const input = document.getElementById(inputId);
  const chip = document.getElementById(chipId);
  if (input) input.value = '';
  if (chip) { chip.style.display = 'none'; chip.innerHTML = ''; }
}

function cvBindDropzone(zoneId, inputId, chipId) {
  const zone = document.getElementById(zoneId);
  const input = document.getElementById(inputId);
  if (!zone || !input) return;

  ['dragenter', 'dragover'].forEach(evt => {
    zone.addEventListener(evt, e => { e.preventDefault(); zone.classList.add('dragover'); });
  });
  ['dragleave', 'drop'].forEach(evt => {
    zone.addEventListener(evt, e => { e.preventDefault(); zone.classList.remove('dragover'); });
  });
  zone.addEventListener('drop', e => {
    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
      try {
        const dt = new DataTransfer();
        dt.items.add(e.dataTransfer.files[0]);
        input.files = dt.files;
      } catch (_) {
        input.files = e.dataTransfer.files;
      }
      cvHandleFilePicked(inputId, chipId);
    }
  });
}

function cvValidateFileInput(inputId, required = true) {
  const input = document.getElementById(inputId);
  const file = input && input.files && input.files[0];
  if (!file) {
    return required ? 'Please select a PDF, JPG, or JPEG file (max 15 MB).' : null;
  }
  const ext = (file.name.split('.').pop() || '').toLowerCase();
  if (!['pdf', 'jpg', 'jpeg'].includes(ext)) {
    return 'Only PDF, JPG, and JPEG files are allowed.';
  }
  if (file.size <= 0 || file.size > 15728640) {
    return 'Selected file must be between 1 byte and 15 MB.';
  }
  return null;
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
  if (s.includes('permanent') || s.includes('previous') || s.includes('archived')) return 'cv-badge cv-badge-permanent';
  return 'cv-badge cv-badge-active';
}

document.addEventListener('DOMContentLoaded', function() {
  cvBindDropzone('up-dropzone', 'up-file', 'up-file-chip');
  cvBindDropzone('ver-dropzone', 'ver-file', 'ver-file-chip');
  cvBindDropzone('ren-dropzone', 'ren-file', 'ren-file-chip');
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
  document.getElementById('up-issue-date').value = window.vaultTodayIso;
  document.getElementById('up-payment-mode').value = 'Bank';
  cvClearFile('up-file', 'up-file-chip');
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
  const fileErr = cvValidateFileInput('up-file', true);
  if (fileErr) { cvShowBoxError('cv-upload-error', fileErr); return; }

  const btn = document.getElementById('cv-upload-submit');
  const formData = new FormData(document.getElementById('cv-upload-form'));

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
  cvClearFile('ver-file', 'ver-file-chip');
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
    document.getElementById('ver-category-name').value = d.category_name;
    document.getElementById('ver-tx-date').value = window.vaultTodayIso;
    document.getElementById('ver-name').value = d.title;
    document.getElementById('ver-purchase-from').value = d.purchase_from || '';
    document.getElementById('ver-payment-mode').value = d.payment_mode || 'Bank';
    document.getElementById('ver-issue-date').value = d.issue_date_iso || window.vaultTodayIso;
    document.getElementById('ver-permanent').checked = Boolean(d.is_lifetime);
    document.getElementById('ver-expiry-date').value = d.is_lifetime ? '' : (d.expiry_date_iso || '');
    document.getElementById('ver-remarks').value = d.notes || '';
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
  const fileErr = cvValidateFileInput('ver-file', true);
  if (fileErr) { cvShowBoxError('cv-version-error', fileErr); return; }

  const docId = document.getElementById('ver-doc-id').value;
  const btn = document.getElementById('cv-version-submit');
  const prevText = btn.textContent;
  const formData = new FormData(document.getElementById('cv-version-form'));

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
  cvClearFile('ren-file', 'ren-file-chip');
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
    document.getElementById('ren-category-locked').value = d.category_name || 'Insurance';
    document.getElementById('ren-tx-date').value = window.vaultTodayIso;
    document.getElementById('ren-name').value = d.title;
    document.getElementById('ren-purchase-from').value = d.purchase_from || '';
    document.getElementById('ren-payment-mode').value = d.payment_mode || 'Bank';
    document.getElementById('ren-issue-date').value = window.vaultTodayIso;
    document.getElementById('ren-expiry-date').value = '';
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
  const fileErr = cvValidateFileInput('ren-file', true);
  if (fileErr) { cvShowBoxError('cv-renew-error', fileErr); return; }

  const docId = document.getElementById('ren-doc-id').value;
  const btn = document.getElementById('cv-renew-submit');
  const prevText = btn.textContent;
  const formData = new FormData(document.getElementById('cv-renew-form'));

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

let cvPreviewRequestSeq = 0;

async function cvOpenPreviewModal(docId, versionId = null) {
  const reqId = ++cvPreviewRequestSeq;
  const stage = document.getElementById('cv-preview-stage');
  stage.innerHTML = '<span style="color:var(--cv-text-muted); padding:2rem;">Loading preview...</span>';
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
    const previewUrl = targetVersion ? targetVersion.preview_url : d.file_preview_url;
    const downloadUrl = targetVersion ? targetVersion.download_url : d.file_download_url;
    const mime = targetVersion ? targetVersion.file_mime : d.file_mime;
    const fileName = targetVersion ? targetVersion.file_original_name : d.file_original_name;
    const issueStr = targetVersion ? targetVersion.issue_date : d.issue_date;
    const expiryStr = targetVersion ? targetVersion.expiry_date : d.expiry_date;
    const statusLabel = targetVersion ? targetVersion.version_status : d.computed_status_label;
    const issuer = targetVersion ? (targetVersion.purchase_from || '—') : (d.purchase_from || '—');

    document.getElementById('cv-preview-title').textContent = d.title;
    document.getElementById('cv-preview-version').textContent = `v${verNum}`;
    const statusEl = document.getElementById('cv-preview-status');
    statusEl.textContent = statusLabel;
    statusEl.className = cvStatusBadgeClass(statusLabel);
    document.getElementById('cv-preview-meta').textContent =
      `${d.category_name} · Purchase From: ${issuer} · Issue: ${issueStr || '—'} · Expiry: ${expiryStr || '—'}${fileName ? ' · File: ' + fileName : ''}`;

    const dlBtn = document.getElementById('cv-preview-download');
    if (downloadUrl) {
      dlBtn.href = downloadUrl;
      dlBtn.style.display = 'inline-flex';
    } else {
      dlBtn.style.display = 'none';
    }

    if (!previewUrl) {
      stage.innerHTML = `<div style="text-align:center; padding:3rem 1.5rem; color:var(--cv-text-muted);">
        <div style="font-weight:700; color:var(--cv-text); margin-bottom:6px;">No file attached to version v${verNum}</div>
        <div style="font-size:0.84rem;">Use Update Version or Renew Policy to attach a PDF or JPG copy.</div>
      </div>`;
      return;
    }

    if (mime && mime.startsWith('image/')) {
      stage.innerHTML = `<img src="${cvEscape(previewUrl)}" alt="${cvEscape(d.title)}" style="max-width:100%; max-height:70vh; object-fit:contain; display:block;">`;
    } else {
      stage.innerHTML = `<iframe src="${cvEscape(previewUrl)}" title="${cvEscape(d.title)}" style="width:100%; height:68vh; border:none;"></iframe>`;
    }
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
  const docId = document.getElementById('stop-doc-id').value;
  const reason = document.getElementById('stop-reason').value.trim();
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
</script>
