<script>
(function() {
  if (!window.app || window.app._lrPdfReady) return;
  const appObj = window.app;

  appObj.validateLrFile = function(file) {
    if (!file) return { valid: false, message: 'No file selected.' };
    const mime = String(file.type || '').toLowerCase();
    const name = String(file.name || '').toLowerCase();
    const isPdf = mime === 'application/pdf' || mime === 'application/x-pdf' || name.endsWith('.pdf');
    const allowedImgMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    const isAllowedImgExt = /\.(jpe?g|png|webp)$/i.test(name);
    const isImg = allowedImgMimes.includes(mime) || (mime === '' && isAllowedImgExt) || (mime === 'application/octet-stream' && isAllowedImgExt);
    if (!isPdf && !isImg) {
      return { valid: false, message: 'Only JPG, JPEG, PNG, WEBP photos or PDF documents are allowed.' };
    }
    if (file.size > 15 * 1024 * 1024) {
      return { valid: false, message: 'LR file is too large. Maximum allowed size is 15 MB.' };
    }
    return { valid: true, isPdf: isPdf, isImg: isImg };
  };

  appObj.normalizeLrDataUrl = function(dataUrl, isPdf) {
    if (!dataUrl || typeof dataUrl !== 'string') return dataUrl;
    if (isPdf && !dataUrl.startsWith('data:application/pdf;')) {
      const idx = dataUrl.indexOf(';base64,');
      if (idx !== -1) return 'data:application/pdf' + dataUrl.slice(idx);
    }
    return dataUrl;
  };

  appObj.clearDispatchLrMode = function(silent = true) {
    window._currentDispatchLRType = null;
    const hiddenInp = document.getElementById('dispatch-lr-type');
    if (hiddenInp) hiddenInp.value = '';
    document.querySelectorAll('.dispatch-lr-mode-btn').forEach(btn => btn.classList.remove('is-active'));
    const modePreview = document.getElementById('dispatch-lr-mode-preview');
    const modeLabel = document.getElementById('dispatch-lr-mode-label');
    if (modePreview) modePreview.style.display = 'none';
    if (modeLabel) modeLabel.textContent = '';
    if (!silent) this.toast('LR Copy option cleared.');
  };

  appObj.selectDispatchLrMode = function(mode) {
    const labels = {
      OUR_EECO: 'OUR EECO',
      OUR_BOLERO: 'OUR BOLERO',
      LOCAL_TRANSPORT: 'LOCAL TRANSPORT',
      NO_BOOKING: 'NO BOOKING'
    };
    const key = String(mode || '').toUpperCase().trim();
    if (!labels[key]) return;
    if (window._currentDispatchLRType === key) {
      this.clearDispatchLrMode(false);
      return;
    }
    this.removeDispatchLR(true);
    window._currentDispatchLRType = key;
    const hiddenInp = document.getElementById('dispatch-lr-type');
    if (hiddenInp) hiddenInp.value = key;
    document.querySelectorAll('.dispatch-lr-mode-btn').forEach(btn => {
      btn.classList.toggle('is-active', btn.getAttribute('data-lr-mode') === key);
    });
    const modePreview = document.getElementById('dispatch-lr-mode-preview');
    const modeLabel = document.getElementById('dispatch-lr-mode-label');
    if (modeLabel) modeLabel.textContent = labels[key];
    if (modePreview) modePreview.style.display = 'flex';
    this.toast('Selected LR option: ' + labels[key], 'success');
  };

  appObj.updateLateLRMode = function(logId, lrType, label) {
    if (window.isReadOnly) return this.toast('You have View-Only permission. Updating LR is disabled.', 'error');
    const currentSlug = this.getCurrentSlug('dispatch');
    const useDispatchSubpath = window.location.pathname.includes('/dispatch/')
      || window.location.pathname.includes('/dispatch-activity')
      || currentSlug === 'admin'
      || currentSlug.startsWith('sub_admin')
      || currentSlug.startsWith('multi_user')
      || currentSlug.startsWith('stock_manager');
    const endpoint = useDispatchSubpath
      ? (this.getBaseUrl() + '/' + currentSlug + '/dispatch/update-lr')
      : (this.getBaseUrl() + '/' + currentSlug + '/update-lr');
    this.toast('Saving LR option: ' + (label || lrType) + '...', 'info');
    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken || '' },
      body: JSON.stringify({ log_id: logId, lr_type: lrType })
    }).then(r => r.json()).then(res => {
      if (res && res.success) { this.toast(res.message || 'LR option saved!'); setTimeout(() => location.reload(), 500); }
      else this.toast((res && res.message) || 'Failed to update LR option', 'error');
    }).catch(err => this.toast((err && err.message) || 'Network error updating LR option.', 'error'));
  };

  appObj.setDispatchLrPreview = function(dataUrl, fileName, isPdf) {
    this.clearDispatchLrMode(true);
    window._currentDispatchLRDataUrl = dataUrl;
    window._currentDispatchLRIsPdf = !!isPdf;
    window._currentDispatchLRFileName = fileName || (isPdf ? 'LR_Copy.pdf' : 'Cropped_LR_Copy.jpg');
    const img = document.getElementById('lr-preview');
    const pdfBadge = document.getElementById('lr-pdf-badge');
    const recropBtn = document.getElementById('dispatch-lr-recrop-btn');
    const viewBtn = document.getElementById('dispatch-lr-view-btn');
    const wrap = document.getElementById('dispatch-lr-preview-container');
    const nameEl = document.getElementById('dispatch-lr-filename');
    if (isPdf) {
      if (img) { img.src = ''; img.style.display = 'none'; }
      if (pdfBadge) pdfBadge.style.display = 'flex';
      if (recropBtn) recropBtn.style.display = 'none';
      if (viewBtn) viewBtn.innerHTML = '👁️ View PDF';
    } else {
      if (pdfBadge) pdfBadge.style.display = 'none';
      if (img) { img.src = dataUrl; img.style.display = 'block'; }
      if (recropBtn) recropBtn.style.display = 'inline-flex';
      if (viewBtn) viewBtn.innerHTML = '👁️ View';
    }
    if (wrap) wrap.style.display = 'flex';
    if (nameEl) nameEl.textContent = window._currentDispatchLRFileName;
  };

  appObj.previewSelectedDispatchLR = function() {
    if (!window._currentDispatchLRDataUrl) return;
    this.viewLrCopy(
      window._currentDispatchLRDataUrl,
      window._currentDispatchLRDataUrl,
      !!window._currentDispatchLRIsPdf,
      window._currentDispatchLRFileName || 'LR Copy'
    );
  };

  appObj.handleDispatchLRPick = function(event) {
    const file = event.target.files[0];
    if (!file) return;
    const check = this.validateLrFile(file);
    if (!check.valid) {
      event.target.value = '';
      return this.toast(check.message, 'error');
    }
    window._originalDispatchLRFile = file;
    if (check.isPdf) {
      const reader = new FileReader();
      reader.onload = (e) => {
        const dataUrl = this.normalizeLrDataUrl(e.target.result, true);
        const kb = Math.max(1, Math.round(file.size / 1024));
        const sizeLabel = kb >= 1024 ? ((kb / 1024).toFixed(1) + ' MB') : (kb + ' KB');
        this.setDispatchLrPreview(dataUrl, file.name + ' (' + sizeLabel + ')', true);
        this.toast('PDF LR Copy attached!', 'success');
      };
      reader.readAsDataURL(file);
      return;
    }
    if (window.ImageCropper) {
      window.ImageCropper.open({
        file: file,
        title: '✂️ Crop LR Copy',
        originalName: file.name,
        onDone: (result) => {
          this.setDispatchLrPreview(result.dataUrl, result.name || 'Cropped LR Copy.jpg', false);
          this.toast('LR Copy cropped and attached!', 'success');
        },
        onCancel: () => { event.target.value = ''; }
      });
    } else {
      const reader = new FileReader();
      reader.onload = (e) => this.setDispatchLrPreview(e.target.result, file.name, false);
      reader.readAsDataURL(file);
    }
  };

  appObj.previewLR = function(event) {
    return this.handleDispatchLRPick(event);
  };

  appObj.recropDispatchLR = function() {
    if (window._currentDispatchLRIsPdf) {
      return this.toast('PDF files cannot be cropped. Click View PDF to inspect.', 'info');
    }
    const file = window._originalDispatchLRFile || window._currentDispatchLRDataUrl;
    if (!file || !window.ImageCropper) return;
    window.ImageCropper.open({
      file: file,
      title: '✂️ Re-crop LR Copy',
      onDone: (result) => {
        this.setDispatchLrPreview(result.dataUrl, result.name || window._currentDispatchLRFileName || 'Cropped LR Copy.jpg', false);
        this.toast('LR Copy updated!', 'success');
      }
    });
  };

  appObj.removeDispatchLR = function(silent = false) {
    this.clearDispatchLrMode(true);
    window._originalDispatchLRFile = null;
    window._currentDispatchLRDataUrl = null;
    window._currentDispatchLRIsPdf = false;
    window._currentDispatchLRFileName = '';
    const img = document.getElementById('lr-preview');
    const pdfBadge = document.getElementById('lr-pdf-badge');
    const recropBtn = document.getElementById('dispatch-lr-recrop-btn');
    const wrap = document.getElementById('dispatch-lr-preview-container');
    const nameEl = document.getElementById('dispatch-lr-filename');
    const camInp = document.getElementById('dispatch-lr-cam');
    const fileInp = document.getElementById('dispatch-lr-file');
    if (img) { img.src = ''; img.style.display = 'block'; }
    if (pdfBadge) pdfBadge.style.display = 'none';
    if (recropBtn) recropBtn.style.display = 'inline-flex';
    if (wrap) wrap.style.display = 'none';
    if (nameEl) nameEl.textContent = '';
    if (camInp) camInp.value = '';
    if (fileInp) fileInp.value = '';
    if (!silent) this.toast('LR Copy removed.');
  };

  appObj.viewLrCopy = function(src, downloadUrl = null, forcePdf = false, label = '') {
    if (!src) return;
    const rawStr = String(src);
    const isPdf = !!forcePdf || rawStr.startsWith('data:application/pdf;') || /\.pdf(\?|$)/i.test(rawStr);
    if (!isPdf) return this.viewImage(src, downloadUrl, true);
    let viewSrc = rawStr;
    let dlSrc = downloadUrl || rawStr;
    let tempBlobUrl = null;
    if (rawStr.startsWith('data:application/pdf;base64,')) {
      try {
        const b64 = rawStr.slice('data:application/pdf;base64,'.length);
        const bin = window.atob(b64);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        tempBlobUrl = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
        viewSrc = tempBlobUrl;
        if (!downloadUrl || downloadUrl === rawStr) dlSrc = tempBlobUrl;
      } catch (e) {}
    }
    const htmlContent = '<div style="position:relative; width:100%; height:540px; background:#161b22; border-radius:8px; overflow:hidden;"><iframe src="' + viewSrc + '" style="width:100%; height:540px; border:none; border-radius:8px; background:#fff;"></iframe></div>'
      + '<div style="display:flex; justify-content:center; align-items:center; gap:12px; margin-top:14px; padding-top:10px; border-top:1px solid #30363d; flex-wrap:wrap;">'
      + '<a href="' + dlSrc + '" download class="btn btn-sm" style="display:inline-flex; align-items:center; gap:6px; background:#059669; color:#fff !important; font-weight:600; padding:7px 16px; border-radius:6px; text-decoration:none; font-size:0.85rem;">📥 Download PDF</a>'
      + '<a href="' + viewSrc + '" target="_blank" rel="noopener noreferrer" class="btn btn-sm" style="display:inline-flex; align-items:center; gap:6px; background:#2563eb; color:#fff !important; font-weight:600; padding:7px 16px; border-radius:6px; text-decoration:none; font-size:0.85rem;">🔗 Open in New Tab</a></div>';
    if (window.Swal) {
      Swal.fire({
        title: label ? ('📄 ' + label) : '📄 LR Copy (PDF)',
        html: htmlContent,
        width: '760px',
        showCloseButton: true,
        showConfirmButton: false,
        background: '#161b22',
        color: '#e6edf3',
        padding: '1.2rem',
        didDestroy: () => { if (tempBlobUrl) { try { URL.revokeObjectURL(tempBlobUrl); } catch (e) {} } }
      });
    } else {
      this.openModal(htmlContent);
    }
  };

  if (typeof appObj.viewImage === 'function') {
    const origViewImage = appObj.viewImage.bind(appObj);
    appObj.viewImage = function(src, downloadUrl = null, skipPdfCheck = false) {
      if (!skipPdfCheck && src) {
        const s = String(src);
        if (s.startsWith('data:application/pdf;') || /\.pdf(\?|$)/i.test(s)) {
          return this.viewLrCopy(src, downloadUrl, true);
        }
      }
      return origViewImage(src, downloadUrl);
    };
  }

  appObj.handleLateLRUpload = function(event, logId, idx) {
    if (window.isReadOnly) return this.toast('You have View-Only permission. Updating LR is disabled.', 'error');
    const file = event.target.files[0];
    if (!file) return;
    const check = this.validateLrFile(file);
    if (!check.valid) { event.target.value = ''; return this.toast(check.message, 'error'); }
    const doUpload = (dataUrl, isPdf) => {
      const currentSlug = this.getCurrentSlug('dispatch');
      const useDispatchSubpath = window.location.pathname.includes('/dispatch/') || currentSlug === 'admin' || currentSlug.startsWith('sub_admin') || currentSlug.startsWith('multi_user') || currentSlug.startsWith('stock_manager');
      const endpoint = useDispatchSubpath ? (this.getBaseUrl() + '/' + currentSlug + '/dispatch/update-lr') : (this.getBaseUrl() + '/' + currentSlug + '/update-lr');
      this.toast(isPdf ? 'Uploading PDF LR Copy...' : 'Uploading LR Copy...', 'info');
      fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken || '' },
        body: JSON.stringify({ log_id: logId, lr_image: dataUrl })
      }).then(r => r.json()).then(res => {
        if (res && res.success) { this.toast(res.message || 'LR Copy updated successfully!'); setTimeout(() => location.reload(), 600); }
        else this.toast((res && res.message) || 'Failed to update LR copy', 'error');
      }).catch(err => this.toast((err && err.message) || 'Network error uploading LR copy.', 'error'));
    };
    if (check.isPdf) {
      const reader = new FileReader();
      reader.onload = (e) => doUpload(this.normalizeLrDataUrl(e.target.result, true), true);
      reader.readAsDataURL(file);
      return;
    }
    if (window.ImageCropper) {
      window.ImageCropper.open({
        file: file,
        title: '✂️ Crop LR Copy',
        originalName: file.name,
        onDone: (result) => doUpload(result.dataUrl, false),
        onCancel: () => { event.target.value = ''; }
      });
    } else {
      const reader = new FileReader();
      reader.onload = (e) => doUpload(e.target.result, false);
      reader.readAsDataURL(file);
    }
  };

  if (typeof appObj.submitDispatch === 'function') {
    const origSubmitDispatch = appObj.submitDispatch.bind(appObj);
    appObj.submitDispatch = function() {
      const pdfData = window._currentDispatchLRDataUrl;
      const hasPdfData = !!(pdfData && String(pdfData).startsWith('data:application/pdf;'));
      const selectedLrType = window._currentDispatchLRType || document.getElementById('dispatch-lr-type')?.value || null;
      if (!hasPdfData && !selectedLrType) {
        return origSubmitDispatch();
      }
      const prevFetch = window.fetch;
      window.fetch = function(url, options) {
        if (options && options.method === 'POST' && typeof options.body === 'string') {
          try {
            const parsed = JSON.parse(options.body);
            if (hasPdfData && !parsed.lr_image) {
              parsed.lr_image = pdfData;
              parsed.lr_type = null;
            } else if (!parsed.lr_image && selectedLrType) {
              parsed.lr_type = selectedLrType;
            }
            options = Object.assign({}, options, { body: JSON.stringify(parsed) });
          } catch (e) {}
        }
        window.fetch = prevFetch;
        return prevFetch.call(this, url, options);
      };
      try {
        return origSubmitDispatch();
      } finally {
        window.fetch = prevFetch;
      }
    };
  }

  appObj._lrPdfReady = true;
})();
</script>
