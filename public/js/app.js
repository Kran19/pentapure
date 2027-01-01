// Intercept fetch to automatically prepend the base URL if the app is in a subdirectory
const _originalFetch = window.fetch;
window.fetch = function(url, options) {
    if (typeof url === 'string' && url.startsWith('/')) {
        const metaBase = document.querySelector('meta[name="base-url"]');
        if (metaBase && metaBase.content) {
            let base = metaBase.content;
            if (base.endsWith('/')) base = base.slice(0, -1);
            try {
                const basePath = new URL(base).pathname.replace(/\/+$/, '');
                if (basePath && (url === basePath || url.startsWith(basePath + '/'))) {
                    url = url.slice(basePath.length) || '/';
                }
            } catch (e) {}
            url = base + url;
        }
    }
    return _originalFetch.call(this, url, options);
};

const app = {
  _lrPdfReady: true,
  currentUser: null,
  currentView: 'home',
  currentLang: 'en',
  storageLocations: ['Warehouse A', 'Warehouse B', 'Rack 1', 'Cold Room'],

  translations: {
    'en': {
      'Home': 'Home', 'Action': 'Action', 'History': 'History', 'Profile': 'Profile', 'Team': 'Team', 'Workers': 'Workers', 'Reports': 'Reports', 'Report': 'Report',
      'Select Role to Login': 'Select Role to Login',
      'Raw Material Overview': 'Raw Material Overview',
      'Semi-Finished Stock': 'Semi-Finished Stock',
      'Finished Goods Stock': 'Finished Goods Stock',
      'Inward': 'Inward', 'Outward': 'Outward', 'Stock': 'Stock',
      'Search product...': 'Search product...',
      'Load More': 'Load More', 'Show Less': 'Show Less',
      'Purchase Orders': 'Purchase Orders', 'Pending': 'Pending', 'Completed': 'Completed'
    },
    'hi': {
      'Home': 'होम', 'Action': 'कार्य', 'History': 'इतिहास', 'Profile': 'प्रोफ़ाइल', 'Team': 'टीम', 'Workers': 'कर्मचारी', 'Reports': 'रिपोर्ट', 'Report': 'रिपोर्ट',
      'Select Role to Login': 'लॉगिन करने के लिए भूमिका चुनें',
      'Raw Material Overview': 'कच्चा माल अवलोकन',
      'Semi-Finished Stock': 'अर्ध-निर्मित स्टॉक',
      'Finished Goods Stock': 'तैयार माल स्टॉक',
      'Inward': 'आवक (Inward)', 'Outward': 'जावक (Outward)', 'Stock': 'स्टॉक',
      'Search product...': 'उत्पाद खोजें...',
      'Load More': 'और लोड करें', 'Show Less': 'कम दिखाएं',
      'Purchase Orders': 'खरीद आदेश', 'Pending': 'लंबित', 'Completed': 'पूरा हुआ'
    },
    'gu': {
      'Home': 'હોમ', 'Action': 'ક્રિયા', 'History': 'ઇતિહાસ', 'Profile': 'પ્રોફાઇલ', 'Team': 'ટીમ', 'Workers': 'કામદારો', 'Reports': 'અહેવાલો', 'Report': 'રિપોર્ટ',
      'Select Role to Login': 'લૉગિન કરવા માટે ભૂમિકા પસંદ કરો',
      'Raw Material Overview': 'કાચો માલ વિહંગાવલોકન',
      'Semi-Finished Stock': 'અર્ધ-તૈયાર સ્ટોક',
      'Finished Goods Stock': 'તૈયાર માલ સ્ટોક',
      'Inward': 'આવક (Inward)', 'Outward': 'જાવક (Outward)', 'Stock': 'સ્ટોક',
      'Search product...': 'ઉત્પાદન શોધો...',
      'Load More': 'વધુ લોડ કરો', 'Show Less': 'ઓછું બતાવો',
      'Purchase Orders': 'ખરીદી ઓર્ડર', 'Pending': 'પેન્ડિંગ', 'Completed': 'પૂર્ણ'
    }
  },

  t(text) {
    return this.translations[this.currentLang][text] || text;
  },

  renderSalesNoteHtml(note, label = 'Sales Note / Instructions', compact = false) {
    const clean = String(note ?? '').trim();
    if (!clean) return '';
    const esc = (v) => String(v)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
    const pad = compact ? '6px 10px' : '10px 14px';
    const mb = compact ? '10px' : '16px';
    return `
      <div class="sales-note-banner ${compact ? 'sales-note-banner-compact' : ''}" style="margin-bottom:${mb}; padding:${pad}; background:#ffffff !important; background-color:#ffffff !important; border:1px solid #fecaca; border-radius:8px; color:#dc2626; font-weight:800;">
        <div class="sales-note-banner-label" style="display:flex; align-items:center; gap:7px; color:#000000 !important; font-size:0.75rem; text-transform:uppercase; margin-bottom:3px; font-weight:800; letter-spacing:0.35px;">
          <span>📝</span>
          <span>${esc(label)}</span>
        </div>
        <div class="sales-note-banner-text" style="font-size:${compact ? '0.84rem' : '0.9rem'}; color:#dc2626; font-weight:800; line-height:1.45; word-break:break-word; overflow-wrap:anywhere; white-space:pre-wrap;">${esc(clean)}</div>
      </div>
    `;
  },

  // Format ISO date string in IST (UTC+5:30) matching server-side Carbon format: "17 Jun 2026, 05:42 PM"
  formatDateIST(isoString) {
    if (!isoString) return 'N/A';
    try {
      const d = new Date(isoString);
      // IST offset is +5:30 = 330 minutes
      const istOffset = 330;
      const localOffset = d.getTimezoneOffset(); // minutes behind UTC
      const istDate = new Date(d.getTime() + (istOffset + localOffset) * 60000);
      const day = String(istDate.getDate()).padStart(2, '0');
      const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
      const month = months[istDate.getMonth()];
      const year = istDate.getFullYear();
      let hour = istDate.getHours();
      const min = String(istDate.getMinutes()).padStart(2, '0');
      const ampm = hour >= 12 ? 'PM' : 'AM';
      hour = hour % 12 || 12;
      return `${day} ${month} ${year}, ${String(hour).padStart(2,'0')}:${min} ${ampm}`;
    } catch(e) {
      return isoString;
    }
  },

  setLanguage(lang) {
    this.currentLang = lang;
    localStorage.setItem('pentapure_lang', lang);
    this.refreshAppTranslatables();
    this.refreshCurrentView();
  },

  refreshAppTranslatables() {
    const items = document.querySelectorAll('.bottom-nav .nav-item, .admin-sidebar .nav-item');
    items.forEach(item => {
      const href = item.getAttribute('href') || '';
      const textNode = item.querySelector('span') || item;
      if (!textNode) return;
      
      const cleanText = textNode.innerText.trim();
      if (href.endsWith('/home') || href.endsWith('/dashboard')) {
        if (cleanText.includes('Home') || cleanText.includes('Dashboard')) textNode.innerText = cleanText.replace(/Home|Dashboard/g, this.t('Home'));
      } else if (href.endsWith('/action')) {
        if (cleanText.includes('Action')) textNode.innerText = cleanText.replace('Action', this.t('Action'));
      } else if (href.endsWith('/stock')) {
        if (cleanText.includes('Live Stock') || cleanText.includes('Stock')) textNode.innerText = cleanText.replace(/Live Stock|Stock/g, this.t('Live Stock'));
      } else if (href.endsWith('/po')) {
        if (cleanText.includes('Purchase Request') || cleanText.includes('Purchase Orders')) textNode.innerText = cleanText.replace(/Purchase Request|Purchase Orders/g, this.t('Purchase Orders'));
      } else if (href.endsWith('/history')) {
        if (cleanText.includes('History') || cleanText.includes('Reports')) textNode.innerText = cleanText.replace(/History|Reports/g, this.t('History'));
      } else if (href.endsWith('/profile')) {
        if (cleanText.includes('Profile')) textNode.innerText = cleanText.replace('Profile', this.t('Profile'));
      }
    });
  },

  togglePassword(id) {
    const input = document.getElementById(id);
    if (!input) return;
    const btn = input.nextElementSibling;
    if (input.type === 'password') {
      input.type = 'text';
      btn.innerHTML = `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>`;
    } else {
      input.type = 'password';
      btn.innerHTML = `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>`;
    }
  },

  init() {
    const lang = localStorage.getItem('pentapure_lang') || 'en';
    this.currentLang = lang;
    
    window.currentDateRange = 'this_week';
    window.customStart = '';
    window.customEnd = '';
    window.rawHomeTab = 'stock';

    const splash = document.getElementById('splash-screen');
    if (splash) {
      splash.style.opacity = '0';
      setTimeout(() => splash.remove(), 500);
    }

    // Do not run background API calls or Push subscriptions on guest/login pages
    if (window.location.pathname.includes('/login') || document.body.classList.contains('guest-mode') || !document.querySelector('meta[name="csrf-token"]')) {
      return;
    }

    // Prevent duplicate background polls/timers if init() runs on both DOMContentLoaded and window.onload
    if (this._initialized) {
      return;
    }
    this._initialized = true;

    this.fetchLocations();
    this.fetchNotifications();
    setInterval(() => this.fetchNotifications(), 10000);
    this.registerServiceWorker();
  },

  fetchLocations() {
    const path = (window.location.pathname || '').toLowerCase();
    const needsLocations = /(^|\/)(stock|stock-manager|locations|dispatch|sales|raw|semi|finished)(\/|$)/.test(path)
      && !path.includes('/cashier/')
      && !path.includes('/vault')
      && !path.includes('/attendance/');
    if (!needsLocations) {
      return;
    }
    const baseUrl = this.getBaseUrl();
    const slug = this.getCurrentSlug();
    const locUrl = slug ? `${baseUrl}/${slug}/api/locations` : '/api/locations';
    fetch(locUrl)
      .then(r => {
        if (!r.ok || !(r.headers.get('content-type') || '').includes('application/json')) {
          return null;
        }
        return r.json();
      })
      .then(data => {
        if (data && data.success && Array.isArray(data.locations)) {
          this.storageLocations = data.locations.map(l => l.name);
        }
      })
      .catch(e => {});
  },

  fetchJson(url, options = {}) {
    const headers = {
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...(options.headers || {})
    };

    return fetch(url, { ...options, headers }).then(async response => {
      const contentType = response.headers.get('content-type') || '';
      if (!response.ok) throw new Error(`Request failed (${response.status})`);
      if (!contentType.includes('application/json')) {
        throw new Error('Server returned HTML instead of JSON. Please refresh and login again.');
      }
      return response.json();
    });
  },

  toast(message, type = 'success') {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    
    let icon = '';
    if(type === 'success') icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>';
    else if(type === 'error') icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>';
    else icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>';

    toast.innerHTML = `${icon} <span>${message}</span>`;
    container.appendChild(toast);

    setTimeout(() => {
      toast.style.animation = 'fadeOut 0.3s forwards';
      setTimeout(() => toast.remove(), 300);
    }, 3000);
  },

  exportHistoryPdf(btn, url) {
    if (!url) return;
    window.downloadPdfAsync(url, {}, btn);
  },

  openModal(html) {
    const overlay = document.getElementById('modal-overlay');
    const content = document.getElementById('modal-content');
    if (content && overlay) {
      content.innerHTML = html;
      overlay.classList.add('active');
    }
  },

  closeModal() {
    const overlay = document.getElementById('modal-overlay');
    if (overlay) overlay.classList.remove('active');
  },

  openDrawer(htmlOrView) {
    const container = document.getElementById('drawer-content');
    const overlay = document.getElementById('bottom-drawer-overlay');
    if (!container || !overlay) return;
    if (htmlOrView === 'notifications') {
      this.renderNotifications(container);
    } else {
      container.innerHTML = htmlOrView;
    }
    overlay.classList.add('active');
  },

  closeDrawer() {
    const overlay = document.getElementById('bottom-drawer-overlay');
    if (overlay) overlay.classList.remove('active');
  },

  getBaseUrl() {
    return '';
  },

  fetchNotifications() {
    const url = `/api/notifications`;
    fetch(url)
      .then(r => r.json())
      .then(d => {
        const oldUnread = this.unreadCount || 0;
        const newUnread = d.unread_count || 0;
        
        this.notifications = d.notifications || [];
        this.unreadCount = newUnread;
        this.updateNotifBadge();
        
        if (oldUnread !== undefined && newUnread > oldUnread) {
          const diff = newUnread - oldUnread;
          this.toast(`You have ${diff} new notification${diff > 1 ? 's' : ''}`, 'info');
        }

        const container = document.getElementById('drawer-content');
        const overlay = document.getElementById('bottom-drawer-overlay');
        if (container && overlay && overlay.classList.contains('active') && overlay.dataset.view === 'notifications') {
          this.renderNotifications(container);
        }
      })
      .catch(() => {});
  },

  updateNotifBadge() {
    const badge = document.getElementById('notif-badge');
    const adminBadge = document.getElementById('nav-notif-count');
    const count = this.unreadCount !== undefined ? this.unreadCount : (this.notifications || []).filter(n => !n.is_read).length;
    
    [badge, adminBadge].forEach(el => {
      if (!el) return;
      if (count > 0) {
        el.innerText = count;
        el.style.display = 'inline-flex';
      } else {
        el.style.display = 'none';
      }
    });
  },

  toggleNotifications() {
    this.notifications = this.notifications || [];
    if (this.notifications.length === 0) {
      this.toast('No notifications', 'info');
      return;
    }
    this.openDrawer('notifications');
  },

  renderNotifications(container) {
    const overlay = document.getElementById('bottom-drawer-overlay');
    if (overlay) overlay.dataset.view = 'notifications';

    if ((this.notifications || []).length === 0) {
      container.innerHTML = `
        <div style="padding:1.5rem; text-align:center; color:var(--text-muted);">
          <p>No notifications</p>
        </div>
      `;
      return;
    }

    const typeColors = {
      info: 'var(--primary)',
      warning: 'var(--warning)',
      success: 'var(--success)',
      danger: 'var(--danger)'
    };

    container.innerHTML = `
      <div style="padding:1rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
          <h3 style="margin:0;">Notifications</h3>
        </div>
        <div style="display:flex; flex-direction:column; gap:0.8rem;">
          ${this.notifications.map(n => `
            <div class="card" style="padding:0.8rem; margin:0; border-left:4px solid ${typeColors[n.type] || typeColors.info};">
              <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:0.3rem;">
                <strong style="font-size:0.9rem;">${n.title}</strong>
                <span style="font-size:0.75rem; color:var(--text-muted);">${n.created_at}</span>
              </div>
              <p style="margin:0; font-size:0.85rem; color:var(--text-main);">${n.message}</p>
            </div>
          `).join('')}
        </div>
      </div>
    `;
  },

  markNotificationRead(id) {
    const target = (this.notifications || []).find(n => n.id === id);
    if (target) {
      target.is_read = true;
      target.read_at = 'just now';
    }
    this.unreadCount = Math.max(0, (this.unreadCount || 1) - 1);
    this.updateNotifBadge();

    const container = document.getElementById('drawer-content');
    const overlay = document.getElementById('bottom-drawer-overlay');
    if (container && overlay && overlay.classList.contains('active')) {
      this.renderNotifications(container);
    }

    const token = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const url = `/api/notifications/${id}/read`;
    fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token } }).then(() => {
      this.fetchNotifications();
    }).catch(() => {});
  },

  markAllNotificationsRead() {
    (this.notifications || []).forEach(n => {
      n.is_read = true;
      n.read_at = 'just now';
    });
    this.unreadCount = 0;
    this.updateNotifBadge();

    const container = document.getElementById('drawer-content');
    const overlay = document.getElementById('bottom-drawer-overlay');
    if (container && overlay && overlay.classList.contains('active')) {
      this.renderNotifications(container);
    }

    const token = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const url = `/api/notifications/read-all`;
    fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token } })
      .then(r => r.json())
      .then(d => {
        if (d.success) {
          this.fetchNotifications();
        }
      });
  },

  logout() {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = window.logoutUrl || '/logout';
    
    const csrfInput = document.createElement('input');
    csrfInput.type = 'hidden';
    csrfInput.name = '_token';
    csrfInput.value = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    
    form.appendChild(csrfInput);
    document.body.appendChild(form);
    
    this.currentUser = null;
    form.submit();
  },

  navigate(view) {
    const role = (this.currentUser?.role || 'admin').toLowerCase();
    if (view.startsWith(role + '/')) {
      window.location.href = `/${view}`;
    } else {
      window.location.href = `/${role}/${view}`;
    }
  },

  refreshCurrentView() {
    console.log("refreshCurrentView() - Server-rendered views handle layout changes.");
  },

  submitPO(btn) {
    const matId = document.getElementById('po-material').value;
    const qty   = Number(document.getElementById('po-qty').value);
    const note  = document.getElementById('po-note').value;

    if (!matId) return this.toast('Select a material', 'error');
    if (!qty || qty <= 0) return this.toast('Enter valid quantity', 'error');

    if (btn) {
      btn.disabled = true;
      btn.innerHTML = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="spin" style="vertical-align: middle; margin-right:5px;"><circle cx="12" cy="12" r="10" opacity="0.25"></circle><path d="M12 2a10 10 0 0 1 10 10" opacity="0.75"></path></svg> Sending...`;
    }

    const rolePrefix = this.getCurrentSlug(this.currentUser?.role?.toLowerCase() || 'stock_manager');
    fetch(`${this.getBaseUrl()}/${rolePrefix}/po`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || csrfToken 
      },
      body: JSON.stringify({ product_id: matId, quantity: qty, note })
    })
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        this.toast(data.message || 'Request sent!');
        setTimeout(() => location.reload(), 600);
      } else {
        this.toast(data.message || 'Error', 'error');
        if (btn) { btn.disabled = false; btn.innerText = 'Send Request to Admin'; }
      }
    })
    .catch(() => {
      this.toast('Network error.', 'error');
      if (btn) { btn.disabled = false; btn.innerText = 'Send Request to Admin'; }
    });
  },

  onFinishedOutputSelected() {
    try {
      const productId = document.getElementById('finished-output-id').value;
      const allProds = (window.serverPageData && window.serverPageData.products) || [];
      const p = allProds.find(x => x.id == productId);
      
      const gradeSelect = document.getElementById('finished-grade');
      const gradeGroup = document.getElementById('finished-grade-selection-group');
      
      if (p && p.gradeNames && p.gradeNames.length > 0) {
        gradeSelect.innerHTML = `<option value="" disabled selected>-- Select Grade --</option>` + 
          p.gradeNames.map(g => `<option value="${g}">${g}</option>`).join('') + 
          (p.gradeNames.includes('N/A') ? '' : `<option value="N/A">N/A</option>`);
        gradeGroup.classList.remove('hidden');
      } else {
        gradeGroup.classList.add('hidden');
      }
    } catch (err) {
      console.error("Error in onFinishedOutputSelected:", err);
      this.toast("JS Error: " + err.message, "error");
    }
  },

  reviewFinishedProduction() {
    const outProdId = document.getElementById('finished-output-id').value;
    const outGrade = document.getElementById('finished-grade') ? document.getElementById('finished-grade').value : 'NONE';
    const outQty = Number(document.getElementById('finished-out-qty').value);
    const notes = document.getElementById('finished-notes') ? document.getElementById('finished-notes').value : '';
    const loc = document.getElementById('finished-storage-location').value;
    
    const refType = document.getElementById('finished-ref-type') ? document.getElementById('finished-ref-type').value : '';
    const poId = document.getElementById('finished-po-id') ? document.getElementById('finished-po-id').value : '';
    const otherNote = document.getElementById('finished-other-note') ? document.getElementById('finished-other-note').value : '';

    if (!outProdId) return this.toast('Select output product', 'error');
    if (!outQty || outQty <= 0) return this.toast('Enter valid output quantity', 'error');

    const inputs = [];
    let validationFailed = false;

    document.querySelectorAll('#input-rows .dynamic-row').forEach(row => {
      const selectEl = row.querySelector('.prod-in-id');
      const val = selectEl.value;
      const qty = Number(row.querySelector('.prod-in-qty').value);
      
      if (val && qty > 0) {
        const [id, grade] = val.split('|');
        const option = selectEl.options[selectEl.selectedIndex];
        const available = Number(option.dataset.max) || 0;
        
        if (qty > available) {
          const pName = option.text;
          this.toast(`Not enough stock for ${pName}. Max: ${available}`, 'error');
          validationFailed = true;
        }
        inputs.push({ productId: id, grade: grade, quantity: qty, name: option.text.split('(')[0].trim() });
      }
    });

    if (validationFailed) return;
    if (inputs.length === 0) return this.toast('Add at least one consumed material', 'error');

    window.tempFinishedProductionData = { outProdId, outGrade, outQty, notes, loc, inputs, refType, poId, otherNote };
    const outProdName = ((window.serverPageData && window.serverPageData.products) || []).find(x => x.id == outProdId)?.name;
    
    this.openDrawer(`
      <h3 style="margin-bottom:1rem; color:var(--secondary);">Review Finished Production</h3>
      <div style="background:rgba(255,255,255,0.05); padding:1rem; border-radius:10px; margin-bottom:1rem; border:1px solid var(--glass-border);">
        <div style="font-size:0.85rem; color:var(--text-muted); margin-bottom:4px;">Target Output</div>
        <div style="font-weight:700; font-size:1.1rem; color:var(--text-main);">${outQty} kg of ${outProdName}</div>
        <div style="font-size:0.85rem; margin-top:2px;">Grade: <span class="badge badge-info">${outGrade}</span></div>
      </div>
      
      <div style="font-size:0.9rem; font-weight:600; margin-bottom:0.8rem; color:var(--primary-light);">Semi-Finished Materials to Consume:</div>
      <ul style="list-style:none; padding:0; margin:0 0 1.5rem 0;">
        ${inputs.map(inp => `
          <li style="display:flex; justify-content:space-between; padding:0.6rem 0; border-bottom:1px solid rgba(255,255,255,0.05); font-size:0.9rem;">
            <span>${inp.name} <span style="font-size:0.75rem; color:var(--text-muted);">(${inp.grade})</span></span>
            <span style="font-weight:600; color:var(--danger);">- ${inp.quantity} kg</span>
          </li>
        `).join('')}
      </ul>
      
      <div style="display:flex; gap:10px;">
        <button class="btn btn-secondary" style="flex:1;" onclick="app.closeDrawer()">Cancel</button>
        <button class="btn" style="flex:2;" onclick="app.confirmFinishedProduction(this)">Confirm & Process</button>
      </div>
    `);
  },

  confirmFinishedProduction(btn) {
    const data = window.tempFinishedProductionData;
    if (!data) return;

    if (btn) {
      btn.disabled = true;
      btn.innerHTML = `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="spin"><circle cx="12" cy="12" r="10" opacity="0.25"></circle><path d="M12 2a10 10 0 0 1 10 10" opacity="0.75"></path></svg> Processing...`;
    }

    const payload = {
      output_product_id: data.outProdId,
      output_grade:      data.outGrade,
      output_qty:        data.outQty,
      location:          data.loc,
      notes:             data.notes,
      reference_type:    data.refType,
      po_id:             data.poId,
      other_note:        data.otherNote,
      inputs: data.inputs.map(inp => ({
        product_id: inp.productId,
        grade:      inp.grade,
        quantity:   inp.quantity
      }))
    };

    const currentSlug = this.getCurrentSlug('finished');
    const postUrl = `${this.getBaseUrl()}/${currentSlug}/action`;

    fetch(postUrl, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json', 
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || csrfToken 
      },
      body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        this.toast(res.message || 'Finished Production logged successfully!');
        window.tempFinishedProductionData = null;
        this.closeDrawer();
        document.getElementById('finished-out-qty').value = '';
        document.getElementById('finished-notes').value = '';
        document.querySelectorAll('.prod-in-qty').forEach(el => el.value = '');
        if (btn) { btn.disabled = false; btn.innerHTML = `Confirm Production`; }
      } else {
        this.toast(res.message || 'Error logging production', 'error');
        if (btn) { btn.disabled = false; btn.innerHTML = `Confirm Production`; }
      }
    })
    .catch(() => {
      this.toast('Network error. Try again.', 'error');
      if (btn) { btn.disabled = false; btn.innerHTML = `Confirm Production`; }
    });
  },

  onTargetProductSelected() {
    const productId = document.getElementById('prod-output').value;
    const p = ((window.serverPageData && window.serverPageData.products) || []).find(x => x.id == productId);
    
    const gradeSelect = document.getElementById('prod-grade');
    const gradeGroup = document.getElementById('grade-selection-group');
    
    if (p && p.gradeNames && p.gradeNames.length > 0) {
      gradeSelect.innerHTML = `<option value="" disabled selected>-- Select Grade --</option>` + 
        p.gradeNames.map(g => `<option value="${g}">${g}</option>`).join('') + 
        (p.gradeNames.includes('N/A') ? '' : `<option value="N/A">N/A</option>`);
      gradeGroup.classList.remove('hidden');
    } else {
      gradeGroup.classList.add('hidden');
    }
  },

  onGradeSelected() {
    // Keep empty or just remove
  },

  addInputRow() {
    // Group stock by product (sum across grades since raw has no meaningful grade for display)
    const stockItems = window.currentAvailableInputStock || [];
    const productMap = {};
    stockItems.forEach(s => {
      // Use grade and stage as part of the unique key so they don't combine incorrectly
      const key = `${s.id}_${s.grade}_${s.stage}`;
      if (!productMap[key]) {
        productMap[key] = { id: s.id, name: s.name, grade: s.grade, stage: s.stage, quantity: parseFloat(s.quantity) };
      } else {
        productMap[key].quantity += parseFloat(s.quantity);
      }
    });
    const products = Object.values(productMap);

    const div = document.createElement('div');
    div.className = 'dynamic-row';
    div.style.display = 'flex';
    div.style.flexDirection = 'column';
    div.style.gap = '12px';
    div.style.alignItems = 'stretch';
    div.style.position = 'relative';
    div.style.background = 'rgba(255,255,255,0.05)';
    div.style.padding = '12px';
    div.style.borderRadius = '12px';
    
    div.innerHTML = `
      <div class="form-group" style="margin-bottom:0;">
        <label style="font-size:0.75rem; margin-bottom:4px;">Material</label>
        <select class="prod-in-id" onchange="app.validateRowStock(this)" style="padding:0.75rem;">
          <option value="" disabled selected>Select Material</option>
          ${products.map(s => {
            const displayStage = s.stage === 'FINISHED' ? 'FG' : (s.stage ? s.stage.toLowerCase() : 'raw');
            const displayGrade = s.grade || 'N/A';
            return `<option value="${s.id}|${s.grade}" data-max="${s.quantity}">${s.name} - (grade- ${displayGrade}) (type - ${displayStage}) &mdash; Available: ${parseFloat(s.quantity).toFixed(2)} kg</option>`;
          }).join('')}
        </select>
        <div class="stock-hint" style="font-size:0.75rem; color:var(--secondary); margin-top:4px; font-weight:600; min-height:12px;"></div>
      </div>
      <div class="form-group" style="margin-bottom:0;">
        <label style="font-size:0.75rem; margin-bottom:4px;">Qty (kg)</label>
        <input type="number" class="prod-in-qty" placeholder="Enter quantity" style="padding:0.75rem;">
      </div>
      <button class="btn btn-danger btn-sm" style="position:absolute; top:8px; right:8px; width:32px; height:32px; padding:0; border-radius:50%; display:flex; align-items:center; justify-content:center;" onclick="this.parentElement.remove()">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
      </button>
    `;
    document.getElementById('input-rows').appendChild(div);
  },

  validateRowStock(selectEl) {
    const option = selectEl.options[selectEl.selectedIndex];
    const available = Number(option.dataset.max) || 0;
    
    const hint = selectEl.parentElement.querySelector('.stock-hint');
    if (hint) {
      hint.innerText = available > 0 ? `✓ ${available.toFixed(2)} kg available` : '⚠ No stock available';
      if(available === 0) hint.style.color = 'var(--danger)';
      else hint.style.color = 'var(--secondary)';
    }
  },

  reviewProduction(inputType, outputType, inputStockKey) {
    const outProdId = document.getElementById('prod-output').value;
    const gradeEl = document.getElementById('prod-grade');
    const gradeGroup = document.getElementById('grade-selection-group');
    const gradeHidden = gradeGroup && gradeGroup.classList.contains('hidden');
    const outGrade = gradeHidden ? 'N/A' : (gradeEl ? gradeEl.value : 'N/A');
    const outQty = Number(document.getElementById('prod-out-qty').value);
    
    if (!outProdId) return this.toast('Select target product', 'error');
    if (!gradeHidden && !outGrade) return this.toast('Select grade', 'error');
    if (!outQty || outQty <= 0) return this.toast('Enter valid output quantity', 'error');

    const inputs = [];
    let validationFailed = false;

    document.querySelectorAll('#input-rows .dynamic-row').forEach(row => {
      const selectEl = row.querySelector('.prod-in-id');
      const val = selectEl.value;
      const qty = Number(row.querySelector('.prod-in-qty').value);
      
      if (val && qty > 0) {
        const [id, grade] = val.split('|');
        const option = selectEl.options[selectEl.selectedIndex];
        const available = Number(option.dataset.max) || 0;
        
        if (qty > available) {
          const pName = option.text;
          this.toast(`Not enough stock for ${pName}. Max: ${available}`, 'error');
          validationFailed = true;
        }
        // Extract just the product name (before ' - (grade-')
        const rawName = option.text.split(' - (grade-')[0].trim();
        inputs.push({ productId: id, grade: grade, quantity: qty, name: rawName });
      }
    });

    if (validationFailed) return;
    if (inputs.length === 0) return this.toast('Add at least one consumed material', 'error');

    const loc = document.getElementById('semi-storage-location').value;
    const refType = document.getElementById('semi-ref-type') ? document.getElementById('semi-ref-type').value : '';
    const poId = document.getElementById('semi-po-id') ? document.getElementById('semi-po-id').value : '';
    const otherNote = document.getElementById('semi-other-note') ? document.getElementById('semi-other-note').value : '';

    window.tempProductionData = { inputType, outputType, inputStockKey, outProdId, outGrade, outQty, inputs, loc, refType, poId, otherNote };
    const outProdName = ((window.serverPageData && window.serverPageData.products) || []).find(x => x.id == outProdId)?.name;
    
    this.openDrawer(`
      <h3 style="margin-bottom:1rem; color:var(--warning);">Review Production</h3>
      <div style="background:rgba(255,255,255,0.05); padding:1rem; border-radius:10px; margin-bottom:1rem; border:1px solid var(--glass-border);">
        <div style="font-size:0.85rem; color:var(--text-muted); margin-bottom:4px;">Target Output</div>
        <div style="font-weight:700; font-size:1.1rem; color:var(--text-main);">${outQty} kg of ${outProdName} - (grade- ${outGrade || 'N/A'}) (type - ${outputType === 'FINISHED' ? 'FG' : outputType.toLowerCase()})</div>
      </div>
      
      <div style="font-size:0.9rem; font-weight:600; margin-bottom:0.8rem; color:var(--primary-light);">Materials to Consume:</div>
      <ul style="list-style:none; padding:0; margin:0 0 1.5rem 0;">
        ${inputs.map(inp => `
          <li style="display:flex; justify-content:space-between; padding:0.6rem 0; border-bottom:1px solid rgba(255,255,255,0.05); font-size:0.9rem;">
            <span>${inp.name}</span>
            <span style="font-weight:600; color:var(--danger);">- ${inp.quantity} kg</span>
          </li>
        `).join('')}
      </ul>
      
      <div style="display:flex; gap:10px;">
        <button class="btn btn-secondary" style="flex:1;" onclick="app.closeDrawer()">Cancel</button>
        <button class="btn" style="flex:2;" onclick="app.confirmProduction(this)">Confirm & Process</button>
      </div>
    `);
  },

  confirmProduction(btn) {
    const data = window.tempProductionData;
    if (!data) return;

    if (btn) {
      btn.disabled = true;
      btn.innerHTML = `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="spin"><circle cx="12" cy="12" r="10" opacity="0.25"></circle><path d="M12 2a10 10 0 0 1 10 10" opacity="0.75"></path></svg> Processing...`;
    }

    const endpoint = data.outputType === 'SEMI' ? '/semi/action' : '/finished/action';
    const payload  = {
      output_product_id: data.outProdId,
      output_grade:      data.outGrade,
      output_qty:        data.outQty,
      location:          data.loc,
      reference_type:    data.refType,
      po_id:             data.poId,
      other_note:        data.otherNote,
      inputs: data.inputs.map(inp => ({
        product_id: inp.productId,
        grade:      inp.grade,
        quantity:   inp.quantity
      }))
    };

    fetch(endpoint, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json', 
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || csrfToken 
      },
      body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        this.toast(res.message || `${data.outputType} Production logged!`);
        window.tempProductionData = null;
        setTimeout(() => location.reload(), 1000);
      } else {
        this.toast(res.message || 'Error confirming production', 'error');
        if (btn) { btn.disabled = false; btn.innerHTML = `Confirm & Process`; }
      }
    })
    .catch(() => {
      this.toast('Network error. Try again.', 'error');
      if (btn) { btn.disabled = false; btn.innerHTML = `Confirm & Process`; }
    });
  },

  showQuickProductModal(defaultType = 'FINISHED') {
    this.openModal(`
      <div class="card" style="margin:0;">
        <div class="card-title">Quick Create Product</div>
        <div class="form-group">
          <label>Product Name</label>
          <input type="text" id="quick-p-name" placeholder="Enter product name">
        </div>
        <div class="form-group">
          <label>Type</label>
          <select id="quick-p-type">
            <option value="FINISHED" ${defaultType==='FINISHED'?'selected':''}>FG</option>
            <option value="SEMI" ${defaultType==='SEMI'?'selected':''}>SEMI</option>
            <option value="RAW" ${defaultType==='RAW'?'selected':''}>RAW</option>
          </select>
        </div>
        <div class="form-group">
          <label>Unit</label>
          <input type="text" id="quick-p-unit" value="kg">
        </div>
        <div style="display:flex; gap:10px; margin-top:1.5rem;">
          <button class="btn btn-secondary" style="flex:1;" onclick="app.closeModal()">Cancel</button>
          <button class="btn" style="flex:2;" onclick="app.submitQuickProduct()">Create & Select</button>
        </div>
      </div>
    `);
  },

  submitQuickProduct() {
    const name = document.getElementById('quick-p-name').value;
    const type = document.getElementById('quick-p-type').value;
    const unit = document.getElementById('quick-p-unit').value;

    if (!name) return this.toast('Name is required', 'error');

    const rolePrefix = this.currentUser.role.toLowerCase();
    const endpoint = rolePrefix === 'admin' ? '/admin/products' : `/finished/quick-product`;

    fetch(endpoint, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json', 
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || csrfToken 
      },
      body: JSON.stringify({ name, type, unit })
    })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        this.toast(res.message || 'Product created!');
        this.closeModal();
        
        if (res.product) {
          const allProds = (window.serverPageData && window.serverPageData.products) || [];
          allProds.push(res.product);
          allProds.sort((a,b) => (a.name||'').localeCompare(b.name||''));
          DB.set('products', allProds);
          
          if (window.currentFinProds) {
            window.currentFinProds.push(res.product);
            window.currentFinProds.sort((a,b) => (a.name||'').localeCompare(b.name||''));
          }

          const selects = document.querySelectorAll('select');
          selects.forEach(sel => {
            if (sel.id === 'finished-output-id' || sel.id === 'prod-output' || sel.classList.contains('o-prod-id') || sel.classList.contains('prod-in-id') || sel.id === 'finished-input-id') {
              const opt = document.createElement('option');
              opt.value = res.product.id;
              const displayType = res.product.type === 'FINISHED' ? 'FG' : (res.product.type ? res.product.type.toLowerCase() : '');
              opt.text = `${res.product.name} (type - ${displayType})`;
              sel.appendChild(opt);
              if (sel.id === 'finished-output-id' || sel.id === 'prod-output' || sel.classList.contains('o-prod-id')) {
                sel.value = res.product.id;
                if (sel.classList.contains('o-prod-id')) {
                  app.initOrderProductSelect2(sel);
                }
              }
            }
          });
        }
      } else {
        this.toast(res.message || 'Error creating product', 'error');
      }
    })
    .catch(() => this.toast('Network error.', 'error'));
  },

  onSalesCompanySelect(id) {
    const comp = ((window.serverPageData && window.serverPageData.companies) || []).find(c => c.id == id);
    const div = document.getElementById('company-details');
    if(comp && div) {
      div.style.display = 'block';
      div.classList.add('animation-fadeIn');
      const cleanGst = (comp.gst && !['N/A', 'NA'].includes(comp.gst.toUpperCase().trim())) ? comp.gst : '—';
      const cleanContact = (comp.contact && !['N/A', 'NA'].includes(comp.contact.toUpperCase().trim())) ? comp.contact : '—';
      const cleanAddress = (comp.address && !['N/A', 'NA'].includes(comp.address.toUpperCase().trim())) ? (comp.address + (comp.pincode ? ' - ' + comp.pincode : '')) : '—';
      div.innerHTML = `
        <div style="display:grid; grid-template-columns:1fr; gap:3px;">
          <div><span class="info-label">GST:</span> ${cleanGst}</div>
          <div><span class="info-label">CONTACT:</span> ${cleanContact}</div>
          <div><span class="info-label">ADDRESS:</span> ${cleanAddress}</div>
        </div>
      `;
    } else if (div) {
      div.style.display = 'none';
    }
  },

  openAddTransportModal() {
    Swal.fire({
      title: '<span style="font-size:1.25rem; font-weight:700;">+ Add New Transporter</span>',
      html: `
        <div style="text-align:left; font-size:0.9rem;">
          <div style="margin-bottom:12px;">
            <label style="display:block; font-weight:600; margin-bottom:4px; font-size:0.8rem; text-transform:uppercase;">Transporter Name *</label>
            <input id="swal-trans-name" class="swal2-input" style="width:100%; margin:0; padding:0.6rem; font-size:0.9rem; box-sizing:border-box; border-radius:6px;" value="" placeholder="Enter transporter name">
          </div>
          <div style="margin-bottom:12px;">
            <label style="display:block; font-weight:600; margin-bottom:4px; font-size:0.8rem; text-transform:uppercase;">GST Number (Optional)</label>
            <input id="swal-trans-gst" class="swal2-input" style="width:100%; margin:0; padding:0.6rem; font-size:0.9rem; box-sizing:border-box; border-radius:6px;" value="" placeholder="Optional">
          </div>
          <div style="margin-bottom:12px;">
            <label style="display:block; font-weight:600; margin-bottom:4px; font-size:0.8rem; text-transform:uppercase;">Contact Number (Optional)</label>
            <div style="display:flex; gap:8px;">
              <input id="swal-trans-code" class="swal2-input" value="" placeholder="+91" oninput="if((this.value.trim()||'+91')==='+91'){ document.getElementById('swal-trans-phone').setAttribute('maxlength','10'); document.getElementById('swal-trans-phone').value = document.getElementById('swal-trans-phone').value.replace(/\\D/g,'').slice(0,10); } else { document.getElementById('swal-trans-phone').removeAttribute('maxlength'); }" style="width:75px; margin:0; padding:0.6rem 0.4rem; font-size:0.9rem; font-weight:600; text-align:center; box-sizing:border-box; border-radius:6px; flex-shrink:0;">
              <input id="swal-trans-phone" class="swal2-input" value="" placeholder="Optional contact number" oninput="if((document.getElementById('swal-trans-code').value.trim()||'+91')==='+91'){ this.value = this.value.replace(/\\D/g,'').slice(0,10); }" maxlength="10" style="flex:1; margin:0; padding:0.6rem; font-size:0.9rem; box-sizing:border-box; border-radius:6px;">
            </div>
          </div>
          <div style="margin-bottom:8px;">
            <label style="display:block; font-weight:600; margin-bottom:4px; font-size:0.8rem; text-transform:uppercase;">Vehicle Numbers (Optional)</label>
            <input id="swal-trans-vehicles" class="swal2-input" style="width:100%; margin:0; padding:0.6rem; font-size:0.9rem; box-sizing:border-box; border-radius:6px;" value="" placeholder="Optional vehicle numbers">
          </div>
        </div>
      `,
      showCancelButton: true,
      confirmButtonText: 'Save Transporter',
      confirmButtonColor: '#f59e0b',
      cancelButtonText: 'Cancel',
      focusConfirm: false,
      preConfirm: () => {
        const name = (document.getElementById('swal-trans-name').value || '').trim();
        const gst = (document.getElementById('swal-trans-gst').value || '').trim().toUpperCase();
        const rawPhone = (document.getElementById('swal-trans-phone').value || '').trim();
        const code = (document.getElementById('swal-trans-code').value || '').trim();
        const vehicles = (document.getElementById('swal-trans-vehicles').value || '').trim();

        if (!name) {
          Swal.showValidationMessage('Transporter Name is required');
          return false;
        }

        if (gst && gst !== 'N/A' && gst !== 'NA' && !/^[A-Za-z0-9]{15}$/.test(gst)) {
          Swal.showValidationMessage('GST must be exactly 15 alphanumeric characters or optional');
          return false;
        }

        let formattedContact = '';
        if (rawPhone) {
          const effectiveCode = code || '+91';
          if (effectiveCode === '+91') {
            const digits = rawPhone.replace(/\D/g, '');
            const isLandline = /^0?79[\s\-]?[0-9]{6,8}$/.test(rawPhone);
            if (!isLandline && digits.length !== 10) {
              Swal.showValidationMessage('Contact must be a 10-digit Indian mobile (+91) or 079 landline');
              return false;
            }
            formattedContact = '+91 ' + rawPhone;
          } else {
            formattedContact = effectiveCode + ' ' + rawPhone;
          }
        }

        return { name, gst: (gst && gst !== 'NA') ? gst : 'N/A', contact: formattedContact, vehicles };
      }
    }).then(result => {
      if (result.isConfirmed && result.value) {
        if (window.isReadOnly) {
          return this.toast('You have View-Only permission. Adding transporter is disabled.', 'error');
        }
        const transportUrl = `${this.getSalesPrefix()}/transport`;

        fetch(transportUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': window.csrfToken || csrfToken
          },
          body: JSON.stringify(result.value)
        })
        .then(r => r.json())
        .then(d => {
          if (d.success) {
            this.toast(d.message || 'Transporter saved!', 'success');
            
            // Add new transporter to the select dropdown and select it
            const selectEl = document.getElementById('order-transport');
            if (selectEl && d.transporter) {
              const opt = document.createElement('option');
              opt.value = d.transporter.id;
              opt.textContent = d.transporter.name;
              opt.selected = true;
              selectEl.appendChild(opt);

              // Update window.serverPageData if present
              if (window.serverPageData) {
                if (!window.serverPageData.transportCompanies) window.serverPageData.transportCompanies = [];
                window.serverPageData.transportCompanies.push(d.transporter);
              }

              if (window.jQuery && jQuery.fn.select2 && jQuery(selectEl).hasClass('select2-hidden-accessible')) {
                jQuery(selectEl).trigger('change.select2');
              }

              this.onSalesTransportSelect(d.transporter.id);
            }

            const transportTab = document.getElementById('sales-tab-transport');
            const isTransportTabActive = transportTab && transportTab.style.display !== 'none';
            if (isTransportTabActive) {
              sessionStorage.setItem('activeSalesTab', 'transport');
              setTimeout(() => location.reload(), 600);
            } else {
              // Update transport table dynamically if present
              const tbody = document.getElementById('action-transporters-tbody');
              if (tbody && d.transporter) {
                const emptyRow = tbody.querySelector('td[colspan]');
                if (emptyRow) emptyRow.closest('tr').remove();
                const newIdx = tbody.querySelectorAll('tr').length + 1;
                const tr = document.createElement('tr');
                const safeName = (d.transporter.name || '').replace(/'/g, "\\'");
                const jsonStr = JSON.stringify(d.transporter).replace(/"/g, '&quot;');
                tr.innerHTML = `
                  <td class="col-idx">${newIdx}</td>
                  <td class="col-name action-trans-name">${d.transporter.name}</td>
                  <td class="col-gst">${d.transporter.gst || 'N/A'}</td>
                  <td class="col-contact">${d.transporter.contact || '—'}</td>
                  <td class="col-vehicles"><div style="max-width:100%; word-break:break-word; overflow-wrap:anywhere; white-space:normal; line-height:1.4;">${d.transporter.vehicles || '—'}</div></td>
                  <td class="col-action">
                    <div class="sales-action-btn-group">
                      <button type="button" class="sales-btn-edit" onclick="app.editTransporterPrompt(${jsonStr})" title="Edit transporter details">
                        ✏️ Edit
                      </button>
                      <button type="button" class="sales-btn-delete" onclick="deleteTransporter(${d.transporter.id}, '${safeName}')" title="Delete transporter">
                        🗑️ Delete
                      </button>
                    </div>
                  </td>
                `;
                tbody.appendChild(tr);
              }
            }
          } else {
            this.toast(d.message || 'Failed to save transporter', 'error');
          }
        })
        .catch(() => this.toast('Network error saving transporter', 'error'));
      }
    });
  },

  onSalesTransportSelect(id) {
    const trans = ((window.serverPageData && window.serverPageData.transportCompanies) || []).find(t => t.id == id);
    const div = document.getElementById('transport-details');
    if(trans && div) {
      div.style.display = 'block';
      div.classList.add('animation-fadeIn');
      const isDispatchNote = (val) => {
        if (!val) return false;
        const u = val.toUpperCase();
        return u.includes('DISPATCH') || u.includes('DUE TO') || u.includes('PROBLEM') || u.includes('ACTUAL') || u.includes('DELAY') || u.includes('PENDING') || u.length > 50;
      };
      const cleanGst = (trans.gst && !['N/A', 'NA'].includes(trans.gst.toUpperCase().trim())) ? trans.gst : '—';
      const cleanContact = (trans.contact && !['N/A', 'NA'].includes(trans.contact.toUpperCase().trim())) ? trans.contact : '—';
      const cleanVehicles = (trans.vehicles && !['N/A', 'NA'].includes(trans.vehicles.toUpperCase().trim()) && !isDispatchNote(trans.vehicles)) ? trans.vehicles : '—';
      div.innerHTML = `
        <div style="display:grid; grid-template-columns:1fr; gap:3px;">
          <div><span class="info-label">GST:</span> ${cleanGst}</div>
          <div><span class="info-label">CONTACT:</span> ${cleanContact}</div>
          <div><span class="info-label">VEHICLES:</span> ${cleanVehicles}</div>
        </div>
      `;
    } else if (div) {
      div.style.display = 'none';
    }
  },

  onOrderTypeSelect(type) {
    // Kept for backward compatibility
  },

  onRowTypeChange(typeSelect) {
    const row = typeSelect.closest('.dynamic-row');
    if (!row) return;
    const prodSelect = row.querySelector('.o-prod-id');
    if (!prodSelect) return;
    const currentVal = prodSelect.value;
    const rowType = typeSelect.value || 'ALL';
    this.populateProductSelect(prodSelect, currentVal, rowType);
    this.initOrderProductSelect2(prodSelect);
    this.onOrderProductChange(prodSelect);
  },

  escapeHtml(str) {
    if (!str && str !== 0) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  },

  populateProductSelect(selectEl, selectedProdId = '', rowType = 'ALL') {
    const prods = (window.serverPageData && window.serverPageData.products) || [];

    let html = `<option value="" disabled ${!selectedProdId ? 'selected' : ''}>-- SELECT PRODUCT --</option>`;
    
    const formatOption = (p) => {
      const isSel = (p.id == selectedProdId) ? 'selected' : '';
      const normType = (p.type || '').toUpperCase();
      let displayType = normType;
      if (normType === 'FINISHED' || normType === 'FG') displayType = 'FG';
      else if (normType === 'PACKAGING' || normType === 'PKG') displayType = 'pkg';
      else if (normType) displayType = normType.toLowerCase();

      const gradesStr = Array.isArray(p.grades) ? p.grades.filter(g => g && g !== 'NA' && g !== 'NONE').join(', ') : '';
      return `<option value="${p.id}" data-name="${this.escapeHtml(p.name)}" data-type="${normType}" data-unit="${this.escapeHtml(p.unit || '')}" data-grades="${this.escapeHtml(gradesStr)}" ${isSel}>${this.escapeHtml(p.name)} (${displayType})</option>`;
    };

    if (rowType === 'ALL') {
      const fgList = prods.filter(p => {
        const t = (p.type || '').toUpperCase();
        return t === 'FINISHED' || t === 'FG';
      });
      const semiList = prods.filter(p => (p.type || '').toUpperCase() === 'SEMI');
      const rawList = prods.filter(p => (p.type || '').toUpperCase() === 'RAW');
      const packList = prods.filter(p => {
        const t = (p.type || '').toUpperCase();
        return t === 'PACKAGING' || t === 'PKG';
      });
      const otherList = prods.filter(p => {
        const t = (p.type || '').toUpperCase();
        return !['FINISHED', 'FG', 'SEMI', 'RAW', 'PACKAGING', 'PKG'].includes(t);
      });

      const addGroup = (list, label) => {
        if (!list || list.length === 0) return;
        html += `<optgroup label="${label}">`;
        list.forEach(p => {
          html += formatOption(p);
        });
        html += `</optgroup>`;
      };

      addGroup(fgList, '📦 FINISHED PRODUCTS (FG)');
      addGroup(semiList, '⚙️ SEMI-FINISHED');
      addGroup(rawList, '🌿 RAW MATERIALS');
      addGroup(packList, '📦 PACKAGING MATERIALS');
      if (otherList.length > 0) {
        addGroup(otherList, '📁 OTHER PRODUCTS');
      }
    } else {
      const filtered = prods.filter(p => {
        const t = (p.type || '').toUpperCase();
        if (rowType === 'FINISHED') return t === 'FINISHED' || t === 'FG';
        if (rowType === 'PACKAGING') return t === 'PACKAGING' || t === 'PKG';
        return t === rowType.toUpperCase();
      });
      filtered.forEach(p => {
        html += formatOption(p);
      });
    }

    selectEl.innerHTML = html;
  },

  initOrderProductSelect2(selectEl) {
    if (!selectEl) return;
    if (typeof jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') {
      setTimeout(() => this.initOrderProductSelect2(selectEl), 50);
      return;
    }
    const $select = jQuery(selectEl);
    if ($select.hasClass('select2-hidden-accessible')) {
      try {
        $select.select2('destroy');
      } catch (e) {}
    }

    const self = this;

    function matchProduct(params, data) {
      if (!params.term || jQuery.trim(params.term) === '') {
        return data;
      }

      // If data is an optgroup (has children array), recursively filter its children
      if (data.children && data.children.length > 0) {
        const match = jQuery.extend(true, {}, data);

        for (let c = data.children.length - 1; c >= 0; c--) {
          const child = data.children[c];
          const matches = matchProduct(params, child);
          if (matches == null) {
            match.children.splice(c, 1);
          }
        }

        if (match.children.length > 0) {
          return match;
        }

        return null;
      }

      // If option has no id or is empty placeholder
      if (!data.id) {
        return null;
      }

      const term = params.term.toLowerCase().trim();
      const tokens = term.split(/\s+/).filter(Boolean);

      const el = data.element;
      const name = (el ? el.getAttribute('data-name') : '') || data.text || '';
      const type = ((el ? el.getAttribute('data-type') : '') || '').toUpperCase();
      const unit = (el ? el.getAttribute('data-unit') : '') || '';
      const grades = (el ? el.getAttribute('data-grades') : '') || '';

      let typeAliases = '';
      if (type === 'FINISHED' || type === 'FG') typeAliases = 'fg finished goods';
      else if (type === 'RAW') typeAliases = 'raw materials material';
      else if (type === 'SEMI') typeAliases = 'semi finish finished';
      else if (type === 'PACKAGING' || type === 'PKG') typeAliases = 'packaging package packing pkg';

      const searchableText = `${data.text} ${name} ${type} ${typeAliases} ${unit} ${grades}`.toLowerCase();

      for (let i = 0; i < tokens.length; i++) {
        if (searchableText.indexOf(tokens[i]) === -1) {
          return null;
        }
      }
      return data;
    }

    $select.select2({
      placeholder: '-- SELECT PRODUCT --',
      allowClear: false,
      width: '100%',
      dropdownAutoWidth: false,
      dropdownCssClass: 'order-prod-select2-dropdown',
      matcher: matchProduct,
      templateResult: function(data) {
        if (data.children) {
          return data.text;
        }
        if (!data.id) {
          return jQuery(`<span style="color:var(--text-muted, #94a3b8); font-weight:500;">${self.escapeHtml(data.text)}</span>`);
        }
        const el = data.element;
        const name = (el ? el.getAttribute('data-name') : '') || data.text;
        const type = ((el ? el.getAttribute('data-type') : '') || 'FINISHED').toUpperCase();
        const unit = (el ? el.getAttribute('data-unit') : '') || '';
        const grades = (el ? el.getAttribute('data-grades') : '') || '';

        let badgeBg = '#fef3c7';
        let badgeColor = '#92400e';
        let badgeBorder = '#fde68a';
        let typeLabel = 'FG';

        if (type === 'RAW') {
          badgeBg = '#d1fae5';
          badgeColor = '#065f46';
          badgeBorder = '#a7f3d0';
          typeLabel = 'RAW';
        } else if (type === 'SEMI') {
          badgeBg = '#dbeafe';
          badgeColor = '#1e40af';
          badgeBorder = '#bfdbfe';
          typeLabel = 'SEMI';
        } else if (type === 'PACKAGING' || type === 'PKG') {
          badgeBg = '#e0f2fe';
          badgeColor = '#0369a1';
          badgeBorder = '#bae6fd';
          typeLabel = 'PKG';
        } else if (type !== 'FINISHED' && type !== 'FG') {
          badgeBg = '#f1f5f9';
          badgeColor = '#475569';
          badgeBorder = '#cbd5e1';
          typeLabel = type || 'PROD';
        }

        let extraDetails = '';
        if (unit) {
          extraDetails += `<span class="prod-unit-badge" style="font-size:0.7rem; font-weight:600; padding:1px 5px; border-radius:4px; background:rgba(0,0,0,0.06); color:inherit; margin-left:4px;">${self.escapeHtml(unit)}</span>`;
        }
        if (grades && grades !== 'NA' && grades !== 'NONE') {
          extraDetails += `<span class="prod-grades-text" style="font-size:0.68rem; font-weight:500; opacity:0.8; margin-left:6px;">Grades: ${self.escapeHtml(grades)}</span>`;
        }

        return jQuery(`
          <div class="prod-option-row" style="display:flex; justify-content:space-between; align-items:center; width:100%; padding:2px 0;">
            <div style="display:flex; align-items:center; gap:6px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
              <span class="prod-name" style="font-weight:600; color:inherit;">${self.escapeHtml(name)}</span>
              <span class="prod-stage-badge" style="font-size:0.68rem; font-weight:700; padding:1px 6px; border-radius:4px; background:${badgeBg}; color:${badgeColor}; border:1px solid ${badgeBorder};">${typeLabel}</span>
            </div>
            <div style="font-size:0.75rem; white-space:nowrap; margin-left:8px; display:flex; align-items:center;">
              ${extraDetails}
            </div>
          </div>
        `);
      },
      templateSelection: function(data) {
        if (!data.id) return data.text;
        const el = data.element;
        const name = (el ? el.getAttribute('data-name') : '') || data.text;
        const type = ((el ? el.getAttribute('data-type') : '') || '').toUpperCase();
        let typeSuffix = '';
        if (type === 'FINISHED' || type === 'FG') typeSuffix = ' (FG)';
        else if (type === 'RAW') typeSuffix = ' (RAW)';
        else if (type === 'SEMI') typeSuffix = ' (SEMI)';
        else if (type === 'PACKAGING' || type === 'PKG') typeSuffix = ' (PKG)';
        else if (type) typeSuffix = ` (${type})`;
        return name + typeSuffix;
      }
    });

    $select.off('select2:open.orderFocus').on('select2:open.orderFocus', function() {
      const searchBox = document.querySelector('.order-prod-select2-dropdown .select2-search__field, .select2-container--open .select2-search__field');
      if (searchBox) {
        setTimeout(() => searchBox.focus(), 20);
      }
    });

    $select.off('change.orderProdChange').on('change.orderProdChange', function() {
      self.onOrderProductChange(this);
    });
  },

  onOrderProductChange(selectEl, selectedGrade = '') {
    const row = selectEl.closest('.dynamic-row');
    if (!row) return;
    const gradeSelect = row.querySelector('.o-prod-grade');
    if (!gradeSelect) return;

    const prodId = selectEl.value;
    const allProds = (window.serverPageData && window.serverPageData.products) || [];
    const prod = allProds.find(p => p.id == prodId);

    // Extract individual product grades from Product Master
    let allowedGrades = (prod && Array.isArray(prod.grades) && prod.grades.length > 0) 
      ? prod.grades 
      : ['NA'];

    let html = '';
    allowedGrades.forEach(g => {
      let rawName = typeof g === 'string' ? g : (g?.name || g?.grade || 'NA');
      let gName = (rawName || 'NA').toUpperCase();
      if (gName === 'NONE') gName = 'NA';
      const isSel = (gName === (selectedGrade || '').toUpperCase() || (!selectedGrade && allowedGrades.length === 1)) ? 'selected' : '';
      html += `<option value="${gName}" ${isSel}>${gName}</option>`;
    });

    if (allowedGrades.length === 0) {
      html = `<option value="NA" selected>NA</option>`;
    }

    gradeSelect.innerHTML = html;
  },

  addOrderProductRow(prefillData = null) {
    const container = document.getElementById('order-products');
    if (!container) return;

    const wrapper = document.createElement('div');
    wrapper.className = 'order-product-wrapper';

    if (container.children.length > 0) {
      const hr = document.createElement('hr');
      hr.className = 'row-divider';
      hr.style.cssText = 'border:0; border-top:2px solid var(--primary, #D88A00); margin:1.2rem 0; opacity:0.85;';
      wrapper.appendChild(hr);
    }

    const div = document.createElement('div');
    div.className = 'dynamic-row order-product-row';
    div.style.cssText = 'background:transparent; border:none; padding:0; display:flex; flex-direction:column; gap:10px; margin-bottom:0;';

    const selectedProdId = prefillData ? prefillData.product_id : '';
    let selectedGrade = prefillData ? (prefillData.grade || 'NA') : '';
    if (selectedGrade === 'NONE') selectedGrade = 'NA';
    const qty = prefillData ? prefillData.quantity : '';
    const price = prefillData ? prefillData.price : '';
    const itemId = prefillData ? prefillData.id : '';

    const dispatchedQty = prefillData ? (parseFloat(prefillData.dispatched_qty) || 0) : 0;
    const numQty = prefillData ? (parseFloat(prefillData.quantity) || 0) : 0;

    const editOrder = (window.serverPageData && window.serverPageData.editOrder) || null;
    const rawDispStatus = editOrder ? String(editOrder.dispatch_status || '').toUpperCase().replace(/_/g, ' ') : '';
    const isOrderFullyDispatched = ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'CLOSED'].includes(rawDispStatus) || Boolean(editOrder && editOrder.is_fully_dispatched);
    const isOrderPartial = ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED', 'PARTIAL PENDING'].includes(rawDispStatus)
                           || Boolean(editOrder && editOrder.is_partial)
                           || (editOrder && (editOrder.items || []).some(it => (parseFloat(it.dispatched_qty) || 0) > 0.0001));

    // Item-level dispatch flags
    const isItemDispatched = dispatchedQty > 0.0001
      || Boolean(prefillData && prefillData.is_dispatched)
      || Boolean(prefillData && prefillData.is_fully_dispatched)
      || Boolean(prefillData && prefillData.is_partially_dispatched)
      || (isOrderFullyDispatched && Boolean(itemId));

    const isItemFullyDispatched = isOrderFullyDispatched
      || Boolean(prefillData && prefillData.is_fully_dispatched)
      || (isItemDispatched && dispatchedQty >= numQty && numQty > 0.0001);

    const isItemPartiallyDispatched = isItemDispatched && !isItemFullyDispatched;

    // Rules:
    // 1. If product is already dispatched (fully or partially):
    //    Show close/remove icon as DISABLED!
    //    If product is NOT dispatched (pending): show active red remove button so user can remove it.
    // 2. If fully dispatched: DO NOT edit quantity (locked).
    // 3. If partially dispatched: only edit quantity (min = dispatchedQty).
    // 4. If product is dispatched: disable/lock product, order type, grade, price.
    const canRemoveProduct = !isItemDispatched && !isItemFullyDispatched;
    const canEditQuantity = !isItemFullyDispatched;
    const isProductLocked = isItemDispatched || isItemFullyDispatched || isItemPartiallyDispatched;

    let rowType = 'ALL';
    if (selectedProdId) {
      const allProds = (window.serverPageData && window.serverPageData.products) || [];
      const matchedProd = allProds.find(p => p.id == selectedProdId);
      if (matchedProd && matchedProd.type) {
        const mt = matchedProd.type.toUpperCase();
        if (mt === 'FG') rowType = 'FINISHED';
        else if (mt === 'PKG') rowType = 'PACKAGING';
        else rowType = mt;
      }
    }

    let statusPillHtml = '';
    if (isItemFullyDispatched) {
      statusPillHtml = `
        <div style="display:flex; align-items:center; gap:8px; margin-bottom:4px;">
          <span style="background:rgba(22,163,74,0.12); color:#16a34a; border:1px solid rgba(22,163,74,0.3); font-size:0.75rem; font-weight:700; padding:3px 10px; border-radius:6px; letter-spacing:0.3px; display:inline-flex; align-items:center; gap:5px;">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
            FULLY DISPATCHED (${dispatchedQty} kg) — QUANTITY LOCKED
          </span>
        </div>`;
    } else if (isItemPartiallyDispatched || isItemDispatched) {
      statusPillHtml = `
        <div style="display:flex; align-items:center; gap:8px; margin-bottom:4px;">
          <span style="background:rgba(245,158,11,0.12); color:#d97706; border:1px solid rgba(245,158,11,0.3); font-size:0.75rem; font-weight:700; padding:3px 10px; border-radius:6px; letter-spacing:0.3px; display:inline-flex; align-items:center; gap:5px;">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            PARTIAL DISPATCH (${dispatchedQty} kg Dispatched — Edit Quantity: Min ${dispatchedQty} kg)
          </span>
        </div>`;
    }

    const lockedStyle = isProductLocked ? 'pointer-events:none; opacity:0.85; background:var(--input-disabled-bg, rgba(0,0,0,0.04));' : '';
    const qtyInputHtml = !canEditQuantity
      ? `<input type="number" class="o-prod-qty no-spinners" value="${qty}" readonly tabindex="-1" style="width:100%; padding:0.7rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:rgba(0,0,0,0.06); color:var(--text-muted, #64748b); font-size:0.9rem; cursor:not-allowed; font-weight:700;" title="Fully dispatched (${dispatchedQty} kg) - quantity cannot be modified">`
      : `<input type="number" class="o-prod-qty no-spinners" value="${qty}" step="any" min="${dispatchedQty > 0 ? dispatchedQty : 0.001}" style="width:100%; padding:0.7rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-size:0.9rem; font-weight:600;" title="${dispatchedQty > 0 ? 'Partially dispatched: ' + dispatchedQty + ' kg. Minimum allowed: ' + dispatchedQty + ' kg' : ''}">`;

    const removeBtnHtml = canRemoveProduct
      ? `<button type="button" class="btn btn-danger btn-remove-prod" onclick="app.removeOrderProductRow(this)" title="Remove Product" style="flex:0 0 42px; width:42px; height:42px; padding:0; display:flex; align-items:center; justify-content:center; border-radius:8px; background:#e11d48; color:#fff; border:none; cursor:pointer;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
        </button>`
      : `<button type="button" class="btn btn-secondary btn-remove-prod" disabled title="Partially or fully dispatched — product cannot be removed" style="flex:0 0 42px; width:42px; height:42px; padding:0; display:flex; align-items:center; justify-content:center; border-radius:8px; background:rgba(0,0,0,0.06); color:var(--text-muted, #94a3b8); border:1px solid var(--border-soft, #DDCFAF); cursor:not-allowed; opacity:0.5;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
        </button>`;

    div.innerHTML = `
      ${itemId ? `<input type="hidden" class="o-item-id" value="${itemId}">` : ''}
      ${isProductLocked ? `<input type="hidden" class="o-hidden-prod-id" value="${selectedProdId}"><input type="hidden" class="o-hidden-grade" value="${selectedGrade}"><input type="hidden" class="o-hidden-price" value="${price}">` : ''}
      ${statusPillHtml}
      <div style="display:flex; gap:10px; width:100%; flex-wrap:wrap;">
        <div style="flex:1; min-width:160px; max-width:220px;">
          <label style="font-size:0.72rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin-bottom:4px; display:block;">ORDER TYPE</label>
          <select class="o-prod-type" onchange="app.onRowTypeChange(this)" style="width:100%; padding:0.7rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-size:0.85rem; font-weight:600; ${lockedStyle}" ${isProductLocked ? 'disabled tabindex="-1"' : ''}>
            <option value="ALL" ${rowType === 'ALL' ? 'selected' : ''}>ALL PRODUCTS</option>
            <option value="FINISHED" ${rowType === 'FINISHED' ? 'selected' : ''}>FG SALES</option>
            <option value="SEMI" ${rowType === 'SEMI' ? 'selected' : ''}>SEMI-FINISHED SALES</option>
            <option value="RAW" ${rowType === 'RAW' ? 'selected' : ''}>RAW MATERIALS</option>
            <option value="PACKAGING" ${rowType === 'PACKAGING' ? 'selected' : ''}>PACKAGING</option>
          </select>
        </div>
        <div style="flex:2; min-width:200px;">
          <label style="font-size:0.72rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin-bottom:4px; display:block;">SELECT PRODUCT</label>
          <select class="o-prod-id" onchange="app.onOrderProductChange(this)" style="width:100%; padding:0.7rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-size:0.9rem; font-weight:500; ${lockedStyle}" ${isProductLocked ? 'disabled tabindex="-1"' : ''}>
          </select>
        </div>
      </div>
      <div class="order-product-inputs" style="display:flex; gap:10px; width:100%; align-items:flex-end;">
        <div style="flex:1.2; min-width:110px;">
          <label style="font-size:0.72rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin-bottom:4px; display:block;">GRADE</label>
          <select class="o-prod-grade" style="width:100%; padding:0.7rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-size:0.9rem; ${lockedStyle}" ${isProductLocked ? 'disabled tabindex="-1"' : ''}>
            <option value="NA" selected>NA</option>
          </select>
        </div>
        <div style="flex:1; min-width:80px;">
          <label style="font-size:0.72rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin-bottom:4px; display:block;">QTY ${!canEditQuantity ? '<span style="color:#16a34a; font-size:0.68rem;">(LOCKED)</span>' : (isItemPartiallyDispatched ? `<span style="color:#d97706; font-size:0.68rem;">(MIN ${dispatchedQty})</span>` : '')}</label>
          ${qtyInputHtml}
        </div>
        <div style="flex:1; min-width:80px;">
          <label style="font-size:0.72rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin-bottom:4px; display:block;">₹/UNIT</label>
          <input type="number" class="o-prod-price no-spinners" value="${price}" step="any" min="0" style="width:100%; padding:0.7rem; border-radius:8px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-size:0.9rem;" ${isProductLocked ? 'readonly tabindex="-1"' : ''}>
        </div>
        ${removeBtnHtml}
      </div>
    `;

    wrapper.appendChild(div);
    container.appendChild(wrapper);

    const selEl = div.querySelector('.o-prod-id');
    this.populateProductSelect(selEl, selectedProdId, rowType);
    this.initOrderProductSelect2(selEl);
    if (isProductLocked && selEl && window.jQuery) {
      try {
        jQuery(selEl).prop('disabled', true);
        jQuery(selEl).next('.select2-container').css({ 'pointer-events': 'none', 'opacity': '0.85' });
      } catch (e) {}
    }
    if (selectedProdId) {
      this.onOrderProductChange(selEl, selectedGrade);
    } else {
      const gradeSelect = div.querySelector('.o-prod-grade');
      if (gradeSelect) gradeSelect.innerHTML = '<option value="NA" selected>NA</option>';
    }
  },

  initServerRenderedOrderRows() {
    const container = document.getElementById('order-products');
    if (!container) return;

    container.querySelectorAll('.dynamic-row.order-product-row').forEach(row => {
      const selEl = row.querySelector('.o-prod-id');
      const gradeEl = row.querySelector('.o-prod-grade');
      const rowTypeEl = row.querySelector('.o-prod-type');

      if (selEl) {
        const selectedId = selEl.getAttribute('data-selected-id') || selEl.value;
        const rowType = rowTypeEl ? rowTypeEl.value : 'ALL';
        const isLocked = selEl.hasAttribute('disabled') || selEl.style.pointerEvents === 'none';

        if (selEl.options.length <= 1) {
          this.populateProductSelect(selEl, selectedId, rowType);
        }

        this.initOrderProductSelect2(selEl);
        if (isLocked) {
          selEl.setAttribute('disabled', 'disabled');
          if (window.jQuery) {
            try {
              jQuery(selEl).prop('disabled', true);
              jQuery(selEl).next('.select2-container').css({ 'pointer-events': 'none', 'opacity': '0.85' });
            } catch (e) {}
          }
        }
      }

      if (gradeEl) {
        const isLocked = gradeEl.hasAttribute('disabled') || gradeEl.style.pointerEvents === 'none';
        if (isLocked) {
          gradeEl.setAttribute('disabled', 'disabled');
        }
      }
      if (rowTypeEl) {
        const isLocked = rowTypeEl.hasAttribute('disabled') || rowTypeEl.style.pointerEvents === 'none';
        if (isLocked) {
          rowTypeEl.setAttribute('disabled', 'disabled');
        }
      }
    });
  },

  removeOrderProductRow(btn) {
    const wrapper = btn.closest('.order-product-wrapper') || btn.closest('.order-product-row');
    if (wrapper) {
      const selEl = wrapper.querySelector('.o-prod-id');
      if (selEl && window.jQuery && jQuery(selEl).hasClass('select2-hidden-accessible')) {
        try {
          jQuery(selEl).select2('destroy');
        } catch (e) {}
      }
      wrapper.remove();
      this.updateOrderProductDividers();
    }
  },

  updateOrderProductDividers() {
    const container = document.getElementById('order-products');
    if (!container) return;
    const wrappers = container.querySelectorAll('.order-product-wrapper');
    wrappers.forEach((w, idx) => {
      let hr = w.querySelector('.row-divider');
      if (idx === 0) {
        if (hr) hr.remove();
      } else {
        if (!hr) {
          hr = document.createElement('hr');
          hr.className = 'row-divider';
          hr.style.cssText = 'border:0; border-top:2px solid var(--primary, #D88A00); margin:1.2rem 0; opacity:0.85;';
          w.insertBefore(hr, w.firstChild);
        }
      }
    });
  },
  onCompanyTypeChange(type) {
    const gstGroup = document.getElementById('comp-gst-group');
    const gstInput = document.getElementById('comp-gst');
    if (!gstGroup) return;
    if (type === 'unregistered') {
      gstGroup.style.display = 'none';
      if (gstInput) gstInput.value = '';
    } else {
      gstGroup.style.display = 'block';
    }
  },

  onCountryCodeChange(prefix) {
    const codeEl = document.getElementById(prefix + '-country-code');
    const inputEl = document.getElementById(prefix + '-contact');
    if (!codeEl || !inputEl) return;
    
    if (codeEl.value === '+91') {
      inputEl.placeholder = '10-digit mobile number';
      inputEl.setAttribute('maxlength', '10');
      inputEl.value = inputEl.value.replace(/\D/g, '').slice(0, 10);
    } else {
      inputEl.removeAttribute('maxlength');
      if (codeEl.value === 'other') {
        inputEl.placeholder = 'e.g. +44 123456789 or landline';
      } else {
        inputEl.placeholder = 'Phone number without ' + codeEl.value;
      }
    }
  },

  handleContactInput(inputEl, codeEl) {
    if (!inputEl || !codeEl) return;
    if (codeEl.value === '+91') {
      inputEl.setAttribute('maxlength', '10');
      inputEl.value = inputEl.value.replace(/\D/g, '').slice(0, 10);
    } else {
      inputEl.removeAttribute('maxlength');
    }
  },

  getFormattedContact(prefix) {
    const codeEl = document.getElementById(prefix + '-country-code');
    const inputEl = document.getElementById(prefix + '-contact');
    if (!inputEl) return '';
    
    let raw = (inputEl.value || '').trim();
    if (!raw) return '';
    
    const code = codeEl ? codeEl.value : '+91';
    
    if (raw.startsWith('+')) {
      return raw;
    }
    
    if (/^0?79[\s\-]?[0-9]{6,8}$/.test(raw)) {
      return raw;
    }
    
    if (code !== 'other') {
      return code + ' ' + raw;
    }
    
    return raw;
  },

  validateContactNumber(contact, code = '+91') {
    const clean = (contact || '').trim();
    if (!clean) return false;
    
    if (code === '+91') {
      const digitsOnly = clean.replace(/^\+91[\s\-]*/, '').replace(/[\s\-()]/g, '');
      return /^[0-9]{10}$/.test(digitsOnly);
    }
    
    return clean.length >= 3;
  },

  submitCompany() {
    const name        = (document.getElementById('comp-name').value || '').trim();
    const compType    = document.getElementById('comp-type') ? document.getElementById('comp-type').value : 'registered';
    const gstInput    = document.getElementById('comp-gst');
    let gst           = gstInput ? gstInput.value.trim().toUpperCase() : '';
    const address     = (document.getElementById('comp-address').value || '').trim();
    const pincode     = (document.getElementById('comp-pincode')?.value || '').trim();
    const compCodeEl  = document.getElementById('comp-country-code');
    const compCode    = compCodeEl ? compCodeEl.value : '+91';
    const rawContact  = (document.getElementById('comp-contact')?.value || '').trim();
    const contact     = this.getFormattedContact('comp');
    
    if (!name) return this.toast('Company Name is required', 'error');
    if (compType === 'unregistered') {
      gst = 'N/A';
    } else {
      if (!gst) return this.toast('GST Number is mandatory for Registered Company', 'error');
      if (!/^[A-Za-z0-9]{15}$/.test(gst)) return this.toast('GST must be exactly 15 alphanumeric characters', 'error');
    }
    if (!address) return this.toast('Address is required', 'error');
    if (!pincode) return this.toast('Pincode is required (6 digits)', 'error');
    if (!/^[0-9]{6}$/.test(pincode)) return this.toast('Pincode must be exactly 6 digits', 'error');
    if (!contact || !rawContact) return this.toast('Contact / Mobile number is required', 'error');

    if (compCode === '+91') {
      if (!/^\d+$/.test(rawContact)) {
        return this.toast('Contact number must contain only digits for India (+91)', 'error');
      }
      if (rawContact.length !== 10) {
        return this.toast('Contact number must be exactly 10 digits for India (+91)', 'error');
      }
    } else {
      if (!this.validateContactNumber(contact, compCode)) {
        return this.toast('Please enter a valid contact number', 'error');
      }
    }

    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Saving company is disabled.', 'error');
    }

    const editIdEl = document.getElementById('edit-comp-id');
    const isEdit = editIdEl && editIdEl.value;

    const exists = ((window.serverPageData && window.serverPageData.companies) || []).find(c => c.id != (isEdit || 0) && (c.name.toLowerCase() === name.toLowerCase() || (gst && gst !== 'N/A' && c.gst === gst)));
    if (exists) return this.toast('Company with this name or GST already exists', 'error');

    const url = isEdit ? `${this.getSalesPrefix()}/company/${isEdit}` : `${this.getSalesPrefix()}/company`;
    fetch(url, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json', 
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || csrfToken 
      },
      body: JSON.stringify({ name, gst, address, pincode, contact })
    }).then(r => r.json()).then(d => {
      if (d.success) { 
        this.toast(d.message);
        sessionStorage.setItem('activeSalesTab', 'company');
        setTimeout(() => location.reload(), 600); 
      }
      else this.toast(d.message, 'error');
    }).catch(() => this.toast('Network error.', 'error'));
  },

  submitTransport() {
    const name        = (document.getElementById('trans-name').value || '').trim() || 'NA';
    const gst         = (document.getElementById('trans-gst').value || '').trim().toUpperCase();
    const transCodeEl = document.getElementById('trans-country-code');
    const transCode   = transCodeEl ? transCodeEl.value : '+91';
    const rawContact  = (document.getElementById('trans-contact')?.value || '').trim();
    const contact     = this.getFormattedContact('trans');
    const vehicles    = (document.getElementById('trans-vehicles').value || '').trim();
    
    if (!name) return this.toast('Transporter Name is required', 'error');
    if (gst && gst !== 'N/A' && !/^[A-Za-z0-9]{15}$/.test(gst)) return this.toast('GST must be exactly 15 alphanumeric characters', 'error');
    
    if (rawContact) {
      if (transCode === '+91') {
        if (!/^\d+$/.test(rawContact)) {
          return this.toast('Contact number must contain only digits for India (+91)', 'error');
        }
        if (rawContact.length !== 10) {
          return this.toast('Contact number must be exactly 10 digits for India (+91)', 'error');
        }
      } else {
        if (!this.validateContactNumber(contact, transCode)) {
          return this.toast('Please enter a valid contact number', 'error');
        }
      }
    }

    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Saving transporter is disabled.', 'error');
    }

    const transportUrl = `${this.getSalesPrefix()}/transport`;

    fetch(transportUrl, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json', 
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || csrfToken 
      },
      body: JSON.stringify({ name, gst: gst || 'N/A', contact: contact || '', vehicles: vehicles || '' })
    }).then(r => r.json()).then(d => {
      if (d.success) { 
        this.toast(d.message);
        sessionStorage.setItem('activeSalesTab', 'transport');
        setTimeout(() => location.reload(), 600);
      }
      else this.toast(d.message, 'error');
    }).catch(() => this.toast('Network error.', 'error'));
  },

  editTransporterPrompt(trans) {
    if (!trans) return;

    const isDispatchNote = (val) => {
      if (!val) return false;
      const u = val.toUpperCase();
      return u.includes('DISPATCH') || u.includes('DUE TO') || u.includes('PROBLEM') || u.includes('ACTUAL') || u.includes('DELAY') || u.includes('PENDING') || u.length > 50;
    };
    const cleanVehiclesVal = (trans.vehicles && !isDispatchNote(trans.vehicles) && !['N/A', 'NA', '—'].includes(trans.vehicles.toUpperCase().trim())) ? trans.vehicles : '';

    Swal.fire({
      title: '✏️ Edit Transporter',
      html: `
        <div style="text-align:left;">
          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.8rem; color:var(--text-muted); display:block; margin-bottom:4px;">Transporter Name *</label>
            <input type="text" id="edit-trans-name" value="${trans.name || ''}" class="swal2-input" style="width:100%; margin:0; box-sizing:border-box;">
          </div>
          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.8rem; color:var(--text-muted); display:block; margin-bottom:4px;">GST No.</label>
            <input type="text" id="edit-trans-gst" value="${trans.gst || ''}" maxlength="15" class="swal2-input" style="width:100%; margin:0; box-sizing:border-box; text-transform:uppercase;">
          </div>
          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.8rem; color:var(--text-muted); display:block; margin-bottom:4px;">Driver Contact / Mobile No</label>
            <input type="text" id="edit-trans-contact" value="${trans.contact || ''}" class="swal2-input" style="width:100%; margin:0; box-sizing:border-box;">
          </div>
          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.8rem; color:var(--text-muted); display:block; margin-bottom:4px;">Vehicle No.</label>
            <input type="text" id="edit-trans-vehicles" value="${cleanVehiclesVal}" class="swal2-input" style="width:100%; margin:0; box-sizing:border-box;">
          </div>
        </div>
      `,
      showCancelButton: true,
      confirmButtonText: 'Update Transporter',
      confirmButtonColor: 'var(--primary, #3b82f6)',
      cancelButtonColor: '#30363d',
      background: 'var(--dark-panel, #1e293b)',
      color: 'var(--text-main, #fff)',
      preConfirm: () => {
        const name = (document.getElementById('edit-trans-name').value || '').trim();
        const gst = (document.getElementById('edit-trans-gst').value || '').trim().toUpperCase();
        const contact = (document.getElementById('edit-trans-contact').value || '').trim();
        const vehicles = (document.getElementById('edit-trans-vehicles').value || '').trim();

        if (!name) {
          Swal.showValidationMessage('Transporter Name is required');
          return false;
        }
        if (gst && gst !== 'N/A' && !/^[A-Za-z0-9]{15}$/.test(gst)) {
          Swal.showValidationMessage('GST must be 15 alphanumeric characters or N/A');
          return false;
        }

        return { name, gst: gst || 'N/A', contact, vehicles };
      }
    }).then(result => {
      if (!result.isConfirmed) return;

      if (window.isReadOnly) {
        return this.toast('You have View-Only permission. Updating transporter is disabled.', 'error');
      }

      const updateUrl = `${this.getSalesPrefix()}/transport/${trans.id}`;

      fetch(updateUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': window.csrfToken || csrfToken
        },
        body: JSON.stringify(result.value)
      })
      .then(r => r.json())
      .then(d => {
        if (d.success) {
          this.toast(d.message || 'Transporter updated!', 'success');
          sessionStorage.setItem('activeSalesTab', 'transport');
          setTimeout(() => location.reload(), 600);
        } else {
          this.toast(d.message || 'Update failed', 'error');
        }
      })
      .catch(() => this.toast('Network error during update', 'error'));
    });
  },

  submitOrder() {
    const companyId   = document.getElementById('order-company').value;
    const transportId = document.getElementById('order-transport').value;
    const notesEl     = document.getElementById('order-notes');
    const notes       = (notesEl ? notesEl.value : '').trim();

    if (!companyId) return this.toast('Select Company', 'error');

    if (!notes) {
      if (notesEl) {
        notesEl.focus();
        notesEl.style.borderColor = '#ef4444';
      }
      return this.toast('Notes / Special Instructions is required. Please write instructions/notes.', 'error');
    }

    const items = [];
    document.querySelectorAll('#order-products .dynamic-row').forEach(row => {
      const prodId   = row.querySelector('.o-prod-id')?.value || row.querySelector('.o-hidden-prod-id')?.value;
      const grade    = row.querySelector('.o-prod-grade')?.value || row.querySelector('.o-hidden-grade')?.value || 'NONE';
      const qty      = Number(row.querySelector('.o-prod-qty')?.value);
      const price    = Number(row.querySelector('.o-prod-price')?.value);
      const itemIdEl = row.querySelector('.o-item-id');
      const itemId   = itemIdEl ? itemIdEl.value : null;

      if (prodId && grade && qty > 0 && price >= 0) {
        const itemObj = { product_id: prodId, grade, quantity: qty, price };
        if (itemId) itemObj.id = itemId;
        items.push(itemObj);
      }
    });

    if (items.length === 0) return this.toast('Add valid products and grades', 'error');

    const dueDateEl   = document.getElementById('order-due-date');
    const dueDate     = dueDateEl ? dueDateEl.value : null;
    const cleanTransportId = (transportId && transportId !== 'NA' && transportId !== '') ? transportId : null;
    const body = { company_id: companyId, transporter_id: cleanTransportId, due_date: dueDate, notes, items };
    const editOrderIdEl = document.getElementById('edit-order-id');
    if (editOrderIdEl) {
      body.order_id = editOrderIdEl.value;
    }

    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Creating/editing orders is disabled.', 'error');
    }

    const orderUrl = window.location.pathname;
    const historyRedirectUrl = window.location.pathname.replace('/action', '/history');

    fetch(orderUrl, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json', 
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || csrfToken 
      },
      body: JSON.stringify(body)
    })
    .then(r => r.json())
    .then(d => {
      if (d.success) { this.toast(d.message); setTimeout(() => window.location.href = historyRedirectUrl, 600); }
      else this.toast(d.message || 'Error saving order', 'error');
    })
    .catch(() => this.toast('Network error.', 'error'));
  },

  submitDispatch() {
    if (this._isDispatchSubmitting) return;

    const orderId = document.getElementById('dispatch-order').value;
    if (!orderId) return this.toast('Select an order', 'error');

    const itemContainers = document.querySelectorAll('[id^="loc-splits-"]');
    if (itemContainers.length === 0) return this.toast('No items to dispatch', 'error');

    const items = [];
    let hasError = false;

    itemContainers.forEach(container => {
      const itemId = Number(container.dataset.itemId || container.id.replace('loc-splits-', ''));
      const max = Number(container.dataset.max || document.querySelector(`.dispatch-item-qty[data-item-id="${itemId}"]`)?.dataset.max || 0);
      const splitInputs = container.querySelectorAll('.inner-qty-input, .loc-split-qty');
      
      let splitSum = 0;
      const splits = [];

      splitInputs.forEach(sInp => {
        const sQty = Number(sInp.value);
        const locName = sInp.dataset.loc || sInp.closest('.loc-row')?.querySelector('.loc-split-select')?.value;
        if (sQty > 0 && locName) {
          const sMax = Number(sInp.dataset.avail || sInp.dataset.max || sInp.max || 0);
          if (sMax > 0 && sQty > sMax) {
            this.toast(`Location qty (${sQty} kg) exceeds available stock (${sMax} kg) in ${locName}`, 'error');
            hasError = true;
          }
          splitSum += sQty;
          splits.push({ location_key: locName, dispatch_location_qty: sQty });
        }
      });

      splitSum = Math.round(splitSum * 1000) / 1000;
      const directInput = document.querySelector(`.dispatch-item-qty[data-item-id="${itemId}"]`);
      const directQty = directInput ? Number(directInput.value) : 0;
      const finalQty = (splitSum > 0) ? splitSum : directQty;

      if (finalQty > 0) {
        if (finalQty > max) {
          this.toast(`Dispatch qty (${finalQty} kg) exceeds remaining order qty (${max} kg)`, 'error');
          hasError = true;
        }
        items.push({ order_item_id: itemId, quantity: finalQty, location_splits: splits });
      }
    });

    if (hasError) return;
    if (items.length === 0) return this.toast('Enter location dispatch quantity for at least one item', 'error');

    const dispCodeEl = document.getElementById('dispatch-country-code');
    const dispCode   = dispCodeEl ? dispCodeEl.value : '+91';
    const rawDriverContact = (document.getElementById('dispatch-contact')?.value || '').trim();
    const driverNo   = this.getFormattedContact('dispatch');

    if (rawDriverContact) {
      if (dispCode === '+91') {
        if (!/^\d+$/.test(rawDriverContact)) {
          return this.toast('Driver Contact number must contain only digits for India (+91)', 'error');
        }
        if (rawDriverContact.length !== 10) {
          return this.toast('Driver Contact number must be exactly 10 digits for India (+91)', 'error');
        }
      }
    }

    const transportId = document.getElementById('dispatch-transporter')?.value || document.getElementById('dispatch-transport')?.value || null;
    const vehicleNo = document.getElementById('dispatch-vehicle-no')?.value || document.getElementById('dispatch-vehicle')?.value || null;
    const lrNo = document.getElementById('dispatch-lr-no')?.value || '';
    const notes = document.getElementById('dispatch-notes') ? document.getElementById('dispatch-notes').value : '';

    const lrPreview = document.getElementById('lr-preview');
    const rawLrData = window._currentDispatchLRDataUrl || ((lrPreview && lrPreview.src) ? lrPreview.src : '');
    const lrImageBase64 = (rawLrData && (rawLrData.startsWith('data:image/') || rawLrData.startsWith('data:application/pdf;'))) ? rawLrData : null;
    const lrType = lrImageBase64 ? null : (window._currentDispatchLRType || document.getElementById('dispatch-lr-type')?.value || null);

    const payload = {
      order_id: orderId,
      transporter_id: transportId,
      driver_number: driverNo || null,
      driver_no: driverNo || null,
      vehicle_number: vehicleNo || null,
      lr_number: lrNo,
      notes: notes || null,
      items: items,
      lr_image: lrImageBase64,
      lr_type: lrType
    };

    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Dispatching items is disabled.', 'error');
    }

    // Double-click & rapid-submit prevention
    this._isDispatchSubmitting = true;
    const dispatchBtn = document.querySelector('button[onclick*="submitDispatch"]');
    const originalBtnHtml = dispatchBtn ? dispatchBtn.innerHTML : 'Dispatch Items';
    if (dispatchBtn) {
      dispatchBtn.disabled = true;
      dispatchBtn.style.opacity = '0.65';
      dispatchBtn.style.cursor = 'not-allowed';
      dispatchBtn.innerHTML = '⏳ Dispatching Items...';
    }

    const resetDispatchBtn = () => {
      this._isDispatchSubmitting = false;
      if (dispatchBtn) {
        dispatchBtn.disabled = false;
        dispatchBtn.style.opacity = '1';
        dispatchBtn.style.cursor = 'pointer';
        dispatchBtn.innerHTML = originalBtnHtml;
      }
    };

    const postUrl = window.location.pathname;
    const historyRedirectUrl = window.location.pathname.replace('/action', '/history');

    fetch(postUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || ''
      },
      body: JSON.stringify(payload)
    })
    .then(async r => {
      let data = null;
      try { data = await r.json(); } catch(e) {}
      if (!data) {
        throw new Error(`Server returned HTTP ${r.status}`);
      }
      return data;
    })
    .then(res => {
      if (res && res.success) {
        this.removeDispatchLR(true);
        this.toast(res.message || 'Dispatch recorded successfully!');
        setTimeout(() => { window.location.href = historyRedirectUrl; }, 700);
      } else {
        resetDispatchBtn();
        this.toast((res && res.message) ? res.message : 'Error recording dispatch', 'error');

        // Dynamically update UI if server returned updated remaining quantity
        if (res && res.item_id && res.remaining_qty !== undefined) {
          const splitContainer = document.getElementById(`loc-splits-${res.item_id}`);
          if (splitContainer) splitContainer.dataset.max = res.remaining_qty;
          const directInp = document.querySelector(`.dispatch-item-qty[data-item-id="${res.item_id}"]`);
          if (directInp) {
            directInp.dataset.max = res.remaining_qty;
            directInp.max = res.remaining_qty;
            if (Number(directInp.value) > res.remaining_qty) {
              directInp.value = res.remaining_qty > 0 ? res.remaining_qty : '';
            }
          }
          const pendingBadge = document.getElementById(`pending-badge-${res.item_id}`);
          if (pendingBadge) {
            pendingBadge.innerHTML = `Pending Order: <span style="color:#fff;">${res.remaining_qty} kg</span>`;
          }
        }
      }
    })
    .catch(err => {
      resetDispatchBtn();
      this.toast(err && err.message ? err.message : 'Network error while recording dispatch.', 'error');
    });
  },

  toggleDispatchLocationDropdown(btn) {
    const menu = btn.nextElementSibling;
    if (menu) {
      menu.style.display = menu.style.display === 'block' ? 'none' : 'block';
    }
  },

  recalcDispatchLocationDropdownTotals(itemId, maxRemaining) {
    const container = document.getElementById(`loc-splits-${itemId}`);
    if (!container) return;

    const inputs = container.querySelectorAll('.inner-qty-input');
    let sumEnteredQty = 0;
    const activeLocSummary = [];

    inputs.forEach(inp => {
      const qty = parseFloat(inp.value) || 0;
      const locName = inp.getAttribute('data-loc');
      const avail = parseFloat(inp.getAttribute('data-avail') || 0);

      if (qty > 0) {
        if (avail > 0 && qty > avail) {
          this.toast(`Entered qty (${qty} kg) exceeds available stock (${avail} kg) in ${locName}`, 'error');
        }
        sumEnteredQty += qty;
        activeLocSummary.push(`${locName.toUpperCase()} (${qty} KG)`);
      }
    });

    sumEnteredQty = Math.round(sumEnteredQty * 1000) / 1000;

    if (maxRemaining > 0 && sumEnteredQty > maxRemaining) {
      this.toast(`Total dispatch qty (${sumEnteredQty} kg) exceeds remaining order qty (${maxRemaining} kg)`, 'error');
    }

    const dropdownBtn = container.querySelector('.custom-location-dropdown .loc-dropdown-text');
    if (dropdownBtn) {
      if (activeLocSummary.length > 0) {
        dropdownBtn.textContent = activeLocSummary.join(', ');
      } else {
        dropdownBtn.textContent = 'Select Storage Location';
      }
    }

    const directInput = document.querySelector(`.dispatch-item-qty[data-item-id="${itemId}"]`);
    if (directInput) {
      directInput.value = sumEnteredQty > 0 ? sumEnteredQty : '';
    }
  },

  previewLR(event) {
    return this.handleDispatchLRPick(event);
  },

  onDispatchOrderSelect(id) {
    if (!id) return;
    try {
      this.removeDispatchLR(true);
      const vehicleInp = document.getElementById('dispatch-vehicle-no') || document.getElementById('dispatch-vehicle');
      if (vehicleInp) vehicleInp.value = '';
      const contactInp = document.getElementById('dispatch-contact');
      if (contactInp) contactInp.value = '';
      const lrNoInp = document.getElementById('dispatch-lr-no');
      if (lrNoInp) lrNoInp.value = '';

      const rawOrders = window.currentPendingOrders || [];
      const orders = Array.isArray(rawOrders) ? rawOrders : Object.values(rawOrders);
      let o = orders.find(x => String(x.id) === String(id));
      const div = document.getElementById('order-preview');
      const detailsDiv = document.getElementById('dispatch-details');

      const renderOrderData = (orderData) => {
        if (!orderData) return;
        window.currentDispatchOrderItems = orderData.items || [];
        if (div) {
          div.style.display = 'block';
          div.classList.add('animation-fadeIn');
        }
        if (detailsDiv) detailsDiv.style.display = 'block';

        if (orderData.transporter) {
          const tData = orderData.transporter;
          if (vehicleInp && !vehicleInp.value && tData.vehicles && tData.vehicles !== '—' && tData.vehicles !== 'N/A') {
            vehicleInp.value = tData.vehicles;
          }
          if (contactInp && !contactInp.value && tData.contact && tData.contact !== '—' && tData.contact !== 'N/A') {
            const rawC = String(tData.contact).trim();
            const m = rawC.match(/^(\+\d{1,4})\s*(.*)$/);
            if (m) {
              const codeEl = document.getElementById('dispatch-country-code');
              if (codeEl) codeEl.value = m[1];
              contactInp.value = m[2].replace(/\D/g, '').slice(0, 10);
            } else {
              contactInp.value = rawC.replace(/\D/g, '').slice(0, 10);
            }
          }
        }

        const allOrderItems = orderData.items || [];
        const completedItems = allOrderItems.filter(i => {
          const remaining = i.remainingQty ?? (i.quantity - (i.dispatchedQty || 0));
          return (Number(i.quantity) || 0) > 0 && remaining <= 0.001;
        });
        const validItems = allOrderItems.filter(i => {
          const remaining = i.remainingQty ?? (i.quantity - (i.dispatchedQty || 0));
          return remaining > 0.001;
        });

        const completedItemsHtml = completedItems.map(i => {
          const baseName = (i.rawProductName || i.productName || 'Unknown')
            .replace(/\s+(PURE|PREMIUM|COMMERCIAL|NONE|\b[A-Za-z0-9_-]+\b)\s*\((fg|raw|semi)\)$/i, '')
            .replace(/\s*\((fg|raw|semi)\)$/i, '')
            .trim();
          const displayGrade = (i.grade && i.grade !== 'NONE' && i.grade !== 'N/A') ? i.grade : '';
          const displayType = (i.productType === 'FINISHED') ? 'FG' : (i.productType ? String(i.productType).toUpperCase() : 'N/A');
          return `
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; padding:8px 12px; margin-bottom:8px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px;">
              <span style="font-weight:700; font-size:0.9rem; color:#111827;">
                ${baseName} ${displayGrade ? `<strong style="font-weight:800; color:var(--primary, #D88A00);">${displayGrade}</strong> ` : ''}(${displayType})
              </span>
              <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                <span style="font-size:0.78rem; color:#15803d; font-weight:700;">${i.dispatchedQty || i.quantity} / ${i.quantity} kg</span>
                <span style="background:#16a34a; color:#ffffff; padding:3px 9px; border-radius:4px; font-weight:800; font-size:0.7rem;">DISPATCHED</span>
              </div>
            </div>
          `;
        }).join('');

        const itemRows = validItems.map((i, idx) => {
          const remaining = i.remainingQty ?? (i.quantity - (i.dispatchedQty || 0));
          const alreadyDispatched = Number(i.dispatchedQty || 0);
          const itemStatusBadge = alreadyDispatched > 0.001
            ? `<span style="background:#f59e0b; color:#ffffff; padding:3px 8px; border-radius:4px; font-weight:800; font-size:0.68rem;">PARTIAL DISPATCH</span>`
            : `<span style="background:#ef4444; color:#ffffff; padding:3px 8px; border-radius:4px; font-weight:800; font-size:0.68rem;">NOT DISPATCHED</span>`;

          const baseName = (i.rawProductName || i.productName || 'Unknown')
            .replace(/\s+(PURE|PREMIUM|COMMERCIAL|NONE|\b[A-Za-z0-9_-]+\b)\s*\((fg|raw|semi)\)$/i, '')
            .replace(/\s*\((fg|raw|semi)\)$/i, '')
            .trim();
          const displayGrade = (i.grade && i.grade !== 'NONE' && i.grade !== 'N/A') ? i.grade : '';
          const displayType = (i.productType === 'FINISHED') ? 'FG' : (i.productType ? String(i.productType).toUpperCase() : 'N/A');

          const isLast = idx === validItems.length - 1;
          const hrDivider = (!isLast && validItems.length > 1) 
            ? `<div style="height:2px; background:linear-gradient(90deg, rgba(216,138,0,0.15) 0%, rgba(216,138,0,0.7) 50%, rgba(216,138,0,0.15) 100%); margin:18px 0;"></div>` 
            : '';

          return `
          <div style="display:flex; flex-direction:column; gap:8px; padding:12px 0;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
              <span style="font-weight:700; font-size:0.95rem; color:#111827; display:inline-flex; align-items:center; gap:6px; flex-wrap:wrap;">
                <span>${baseName} ${displayGrade ? `<strong style="font-weight:800; color:var(--primary, #D88A00);">${displayGrade}</strong> ` : ''}(${displayType})</span>
                ${itemStatusBadge}
              </span>
              <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                <span style="background:#fef3c7; border:1px solid #fde68a; color:#b45309; padding:4px 10px; border-radius:6px; font-weight:700; font-size:0.8rem;">
                  Total Order Qty: <span style="color:#111827;">${i.quantity} kg</span>
                </span>
                ${alreadyDispatched > 0.001 ? `
                <span style="background:#dcfce7; border:1px solid #86efac; color:#15803d; padding:4px 10px; border-radius:6px; font-weight:700; font-size:0.8rem;">
                  Dispatched: <span style="color:#111827;">${alreadyDispatched} kg</span>
                </span>` : ''}
                <span id="pending-badge-${i.id}" style="background:#fee2e2; border:1px solid #fecaca; color:#b91c1c; padding:4px 10px; border-radius:6px; font-weight:700; font-size:0.8rem;">
                  Pending Order: <span style="color:#111827;">${remaining} kg</span>
                </span>
              </div>
            </div>
            
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px; align-items:end; margin-top:6px;">
              <div id="loc-splits-${i.id}" data-item-id="${i.id}" data-max="${remaining}">
                <div style="font-size:0.75rem; color:#64748b;">⏳ Loading stock locations...</div>
              </div>
              <div>
                <label style="font-size:0.75rem; font-weight:700; color:#475467; text-transform:uppercase; display:block; margin-bottom:4px;">Dispatch Qty *</label>
                <input type="number" class="dispatch-item-qty no-spinners" data-item-id="${i.id}" data-max="${remaining}" 
                       value="" placeholder="Enter quantity..." max="${remaining}" min="0.001" step="0.001"
                       style="width:100%; padding:0.65rem 0.75rem; font-size:0.95rem; font-weight:bold; color:#16a34a; background:#ffffff; border:1.5px solid #cbd5e1; border-radius:8px; box-sizing:border-box;">
              </div>
            </div>
          </div>
          ${hrDivider}
        `;}).join('');

        const company = orderData.company || {};
        const transporter = orderData.transporter || {};
        const readiness = orderData.readiness || (validItems.length === 0 ? 'DONE' : 'NOT_READY');

        let readinessBadgeHtml = '';
        if (validItems.length === 0 || readiness === 'DONE') {
          readinessBadgeHtml = `<span class="badge readiness-status-badge" style="background:#16a34a; color:#ffffff; padding:5px 12px; font-size:0.75rem; font-weight:700; border-radius:6px; letter-spacing:0.5px;">FULLY DISPATCHED</span>`;
        } else if (readiness === 'READY_DISPATCH') {
          readinessBadgeHtml = `<span class="badge readiness-status-badge" style="background:#16a34a; color:#ffffff; padding:5px 12px; font-size:0.75rem; font-weight:700; border-radius:6px; letter-spacing:0.5px;">READY FOR DISPATCH</span>`;
        } else if (readiness === 'READY_PARTIAL') {
          readinessBadgeHtml = `<span class="badge readiness-status-badge" style="background:#f59e0b; color:#ffffff; padding:5px 12px; font-size:0.75rem; font-weight:700; border-radius:6px; letter-spacing:0.5px;">READY TO PARTIAL DISPATCH</span>`;
        } else {
          readinessBadgeHtml = `<span class="badge readiness-status-badge" style="background:#dc2626; color:#ffffff; padding:5px 12px; font-size:0.75rem; font-weight:700; border-radius:6px; letter-spacing:0.5px;">NOT READY</span>`;
        }

        if (div) {
          div.innerHTML = `
            <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; padding:20px; box-shadow:0 4px 15px rgba(0,0,0,0.04);">
              <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; border-bottom:1.5px solid #e2e8f0; padding-bottom:10px;">
                <h3 style="margin:0; color:var(--primary, #D88A00); font-size:1.3rem; letter-spacing:1px; font-weight:800;">ORDER #${String(orderData.id).toUpperCase()}</h3>
                ${readinessBadgeHtml}
              </div>

              ${(readiness === 'NOT_READY' && validItems.length > 0) ? `
              <div style="margin-bottom:20px; background:#fef2f2; border:1.5px solid #fecaca; border-left:4px solid #dc2626; border-radius:8px; padding:12px 16px; display:flex; align-items:center; gap:12px;">
                <span style="font-size:1.3rem;">⚠️</span>
                <div>
                  <div style="color:#991b1b; font-weight:800; font-size:0.88rem;">ORDER IS NOT READY FOR DISPATCH</div>
                  <div style="color:#b91c1c; font-size:0.8rem; margin-top:2px;">This order is marked as <strong>Not Ready</strong> on the Dashboard because current inventory stock is insufficient to fulfill the required quantities.</div>
                </div>
              </div>
              ` : ''}
              
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:25px; margin-bottom:20px;">
                <div>
                  <div style="display:flex; align-items:center; gap:8px; color:#64748b; font-size:0.7rem; text-transform:uppercase; margin-bottom:8px; font-weight:bold;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                    Customer Details
                  </div>
                  <div style="font-size:1.1rem; font-weight:800; margin-bottom:4px; color:#111827;">${company.name || 'Customer'}</div>
                  <div style="color:#16a34a; font-size:0.85rem; font-weight:600; margin-bottom:4px;">${company.contact || '—'}</div>
                  <div style="font-size:0.8rem; color:#64748b; line-height:1.4;">${company.address || '—'}</div>
                  <div style="margin-top:6px; font-size:0.75rem; font-family:monospace; background:#f1f5f9; color:#1e293b; padding:2px 6px; display:inline-block; border-radius:4px; border:1px solid #e2e8f0;">GST: ${company.gst || '—'}</div>
                </div>
                
                <div>
                  <div style="display:flex; align-items:center; gap:8px; color:#64748b; font-size:0.7rem; text-transform:uppercase; margin-bottom:8px; font-weight:bold;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                    Transport Info
                  </div>
                  <div style="font-size:1.1rem; font-weight:800; margin-bottom:4px; color:#111827;">${transporter.name || 'No Transporter Assigned'}</div>
                  <div style="color:#16a34a; font-size:0.85rem; font-weight:600; margin-bottom:4px;">${transporter.contact || '—'}</div>
                  <div style="font-size:0.8rem; background:rgba(216,138,0,0.1); color:var(--primary, #D88A00); padding:4px 8px; border-radius:4px; display:inline-block; font-weight:bold;">Vehicles: ${transporter.vehicles || 'N/A'}</div>
                </div>
              </div>

              ${this.renderSalesNoteHtml(orderData.notes, 'Notes & Special Instructions (Sales)', false)}

              <div style="background:#ffffff; border:1.5px solid #e2e8f0; border-radius:8px; padding:15px; border-left:4px solid var(--primary, #D88A00); box-shadow:0 1px 4px rgba(0,0,0,0.02);">
                <div style="display:flex; align-items:center; gap:8px; color:#64748b; font-size:0.7rem; text-transform:uppercase; margin-bottom:10px; font-weight:bold;">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                  Items to Dispatch (Edit quantities for partial dispatch)
                </div>
                ${completedItemsHtml}
                ${itemRows || '<div class="text-center py-2" style="color:#16a34a; font-weight:700;">✅ All items for this order have already been dispatched!</div>'}
              </div>
            </div>
          `;
        }

        // Fetch location stocks splits dynamically for valid items
        (orderData.items || []).forEach(i => {
          const remaining = i.remainingQty ?? (i.quantity - (i.dispatchedQty || 0));
          if (remaining <= 0) return;
          
          const stage = i.productType || 'FINISHED';
          const grade = i.grade ? encodeURIComponent(i.grade) : 'NONE';
          const currentSlug = (typeof this.getCurrentSlug === 'function') ? this.getCurrentSlug('dispatch') : 'dispatch';
          const baseUrl = (typeof this.getBaseUrl === 'function') ? this.getBaseUrl() : (window.baseUrl || '');
          const locApiUrl = `${baseUrl}/${currentSlug}/api/stock/locations?product_id=${i.productId}&stage=${stage}&grade=${grade}`;
          fetch(locApiUrl)
            .then(r => r.json())
            .then(data => {
              const container = document.getElementById(`loc-splits-${i.id}`);
              if (!container) return;
              
              if (data.success && data.breakdown && data.breakdown.length > 0) {
                const sortedBreakdown = [...data.breakdown].sort((a, b) => (parseFloat(b.quantity) || 0) - (parseFloat(a.quantity) || 0));
                window[`locData_${i.id}`] = sortedBreakdown;
                const hasAnyStock = sortedBreakdown.some(loc => (loc.quantity || 0) > 0);
                
                let dropdownItemsHtml = '';
                sortedBreakdown.forEach(loc => {
                  const locName = loc.name;
                  const avail = parseFloat(loc.quantity) || 0;
                  const hasStock = avail > 0;
                  const fontColor = hasStock ? '#16a34a' : '#6b7280';
                  const fontWeight = hasStock ? '700' : '500';
                  dropdownItemsHtml += `
                    <li style="margin-bottom:0.5rem; display:flex; justify-content:space-between; align-items:center; font-size:0.8rem; color:${fontColor}; gap:8px;">
                      <span style="padding-left:0.2rem; font-weight:${fontWeight}; color:${fontColor};">
                        ${locName.toUpperCase()} <span style="font-weight:800; color:${fontColor};">(AVAIL: ${avail} KG)</span>
                      </span>
                      <input type="number" min="0" step="0.001" class="form-control form-control-sm inner-qty-input no-spinners" 
                             data-loc="${locName}" data-avail="${avail}" data-item-id="${i.id}" data-max-remaining="${remaining}"
                             oninput="app.recalcDispatchLocationDropdownTotals(${i.id}, ${remaining})" 
                             style="width: 75px; text-align:center; padding: 0.2rem; height:1.8rem; font-size:0.8rem; border:1px solid #d1d5db; border-radius:4px; background:#ffffff; color:#111827; font-weight:700;" value="0">
                    </li>
                  `;
                });

                container.innerHTML = `
                  <div>
                    <label style="font-size:0.75rem; font-weight:700; color:var(--text-muted, #9ca3af); text-transform:uppercase; display:block; margin-bottom:4px;">STORAGE LOCATION *</label>
                    <div class="custom-location-dropdown" id="dispatch-custom-location-dropdown-${i.id}">
                      <button type="button" onclick="app.toggleDispatchLocationDropdown(this)" style="width:100%; text-align:left; display:flex; justify-content:space-between; align-items:center; background:#ffffff; border:1px solid #d1d5db; padding:0.65rem 0.75rem; font-size:0.88rem; font-weight:600; color:#111827; border-radius:8px; cursor:pointer;">
                        <span class="loc-dropdown-text">Select Storage Location</span>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                      </button>
                      <ul class="dropdown-menu shadow" style="display:none; position:absolute; top:100%; left:0; z-index:1000; width:100%; max-height:260px; overflow-y:auto; background:#ffffff; border:1px solid #d1d5db; border-radius:8px; list-style:none; margin-top:0.25rem; padding:0.5rem; box-shadow:0 4px 12px rgba(0,0,0,0.15);">
                        ${dropdownItemsHtml}
                      </ul>
                    </div>
                    ${!hasAnyStock ? `
                      <div style="margin-top:6px; padding:6px; background:rgba(239,68,68,0.1); color:#f87171; border-radius:6px; font-size:0.75rem; text-align:center;">
                        ⚠️ No stock currently available in any location!
                      </div>
                    ` : ''}
                  </div>
                `;
              } else {
                container.innerHTML = `
                  <div style="margin-top:8px; padding:8px; background:rgba(239,68,68,0.1); color:#f87171; border-radius:6px; font-size:0.8rem; text-align:center;">
                    ⚠️ No stock found in any location for this product & grade!
                  </div>
                `;
              }
            })
            .catch(() => {
              const container = document.getElementById(`loc-splits-${i.id}`);
              if (container) {
                container.innerHTML = `
                  <div style="margin-top:8px; padding:8px; background:rgba(239,68,68,0.1); color:#f87171; border-radius:6px; font-size:0.8rem; text-align:center;">
                    ⚠️ Failed to load stock locations.
                  </div>
                `;
              }
            });
        });
      };

      const syncUrl = window.location.pathname.replace(/\/action.*$/, '') + '/order-details/' + id;

      if (o) {
        renderOrderData(o);
        // Live background sync to guarantee real-time pending quantities from server
        fetch(syncUrl)
          .then(r => (r.ok && (r.headers.get('content-type') || '').includes('application/json')) ? r.json() : null)
          .then(data => {
            if (data && data.success && data.order && Array.isArray(data.order.items)) {
              if (data.order.readiness) {
                o.readiness = data.order.readiness;
                const badgeEl = div.querySelector('.readiness-status-badge');
                if (badgeEl) {
                  const validCount = (data.order.items || []).filter(i => (i.remainingQty ?? 0) > 0).length;
                  if (validCount === 0 || o.readiness === 'DONE') {
                    badgeEl.style.background = '#16a34a';
                    badgeEl.textContent = 'FULLY DISPATCHED';
                  } else if (o.readiness === 'READY_DISPATCH') {
                    badgeEl.style.background = '#16a34a';
                    badgeEl.textContent = 'READY FOR DISPATCH';
                  } else if (o.readiness === 'READY_PARTIAL') {
                    badgeEl.style.background = '#f59e0b';
                    badgeEl.textContent = 'READY TO PARTIAL DISPATCH';
                  } else {
                    badgeEl.style.background = '#dc2626';
                    badgeEl.textContent = 'NOT READY';
                  }
                }
              }
              data.order.items.forEach(freshItem => {
                const freshRem = freshItem.remainingQty;
                const badge = document.getElementById(`pending-badge-${freshItem.id}`);
                if (badge) {
                  badge.innerHTML = `Pending Order: <span style="color:#111827;">${freshRem} kg</span>`;
                }
                const splitC = document.getElementById(`loc-splits-${freshItem.id}`);
                if (splitC) splitC.dataset.max = freshRem;
                const directInp = document.querySelector(`.dispatch-item-qty[data-item-id="${freshItem.id}"]`);
                if (directInp) {
                  directInp.dataset.max = freshRem;
                  directInp.max = freshRem;
                  if (Number(directInp.value) > freshRem) {
                    directInp.value = freshRem > 0 ? freshRem : '';
                  }
                }
                const cachedItem = (o.items || []).find(ci => ci.id == freshItem.id);
                if (cachedItem) {
                  cachedItem.remainingQty = freshRem;
                  cachedItem.dispatchedQty = freshItem.dispatchedQty;
                }
              });
            }
          })
          .catch(() => {});
      } else {
        // Fallback: order wasn't found in currentPendingOrders array, fetch directly from server!
        if (div) {
          div.style.display = 'block';
          div.innerHTML = `<div style="text-align:center; padding:1.5rem; color:#64748b;">⏳ Fetching order #${id} details...</div>`;
        }
        fetch(syncUrl)
          .then(r => (r.ok && (r.headers.get('content-type') || '').includes('application/json')) ? r.json() : null)
          .then(data => {
            if (data && data.success && data.order) {
              renderOrderData(data.order);
            } else if (div) {
              div.innerHTML = `<div style="text-align:center; padding:1.5rem; color:#ef4444; font-weight:700;">⚠️ Order #${id} not found or cancelled.</div>`;
            }
          })
          .catch(err => {
            if (div) {
              div.innerHTML = `<div style="text-align:center; padding:1.5rem; color:#ef4444; font-weight:700;">⚠️ Failed to load order #${id}.</div>`;
            }
          });
      }
    } catch (err) {
      console.error('Error in onDispatchOrderSelect:', err);
    }
  },

  addDispatchLocationRow(itemId, maxRemaining) {
    const rowsContainer = document.getElementById(`loc-rows-${itemId}`);
    if (!rowsContainer) return;
    const locData = (window[`locData_${itemId}`] || []).slice().sort((a, b) => (parseFloat(b.quantity) || 0) - (parseFloat(a.quantity) || 0));

    const rowDiv = document.createElement('div');
    rowDiv.className = 'loc-row';
    rowDiv.style.cssText = 'display:flex; gap:8px; align-items:flex-end; width:100%;';

    let optionsHtml = `<option value="" disabled selected>-- SELECT STORAGE LOCATION --</option>`;
    let autoSelectLoc = '';
    let autoSelectAvail = 0;

    locData.forEach((loc, idx) => {
      const avail = parseFloat(loc.quantity) || 0;
      const isFirstWithStock = !autoSelectLoc && avail > 0;
      if (isFirstWithStock) {
        autoSelectLoc = loc.name;
        autoSelectAvail = avail;
      }
      const fontStyle = avail > 0 ? 'style="color:#16a34a; font-weight:700;"' : 'style="color:#6b7280;"';
      optionsHtml += `<option value="${loc.name}" data-avail="${avail}" ${fontStyle}>${loc.name.toUpperCase()} (Avail: ${avail} KG)</option>`;
    });

    rowDiv.innerHTML = `
      <div style="flex:2.2; min-width:140px;">
        <label style="font-size:0.7rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin-bottom:2px; display:block;">STORAGE LOCATION *</label>
        <select class="loc-split-select" onchange="app.onDispatchLocationChange(this, ${itemId})" style="width:100%; padding:0.6rem 0.7rem; border-radius:6px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-size:0.85rem; font-weight:600;">
          ${optionsHtml}
        </select>
      </div>
      <div style="flex:1; min-width:80px;">
        <label style="font-size:0.7rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin-bottom:2px; display:block;">QTY</label>
        <input type="number" class="loc-split-qty" placeholder="QTY" step="any" min="0.001" oninput="app.onDispatchLocQtyInput(this, ${itemId})" style="width:100%; padding:0.6rem 0.7rem; border-radius:6px; border:1px solid var(--border-soft, #DDCFAF); background:var(--input-bg, transparent); color:var(--text-main, #333); font-size:0.85rem; font-weight:600;">
      </div>
      <button type="button" class="btn btn-danger btn-sm" onclick="this.closest('.loc-row').remove(); app.syncDispatchItemTotal(${itemId})" title="Remove Location" style="flex:0 0 34px; width:34px; height:34px; margin-bottom:2px; padding:0; display:flex; align-items:center; justify-content:center; border-radius:6px; border:none; background:#ef4444; color:#fff; cursor:pointer;">
        ✕
      </button>
    `;

    rowsContainer.appendChild(rowDiv);
    if (autoSelectLoc) {
      const sel = rowDiv.querySelector('.loc-split-select');
      if (sel) {
        sel.value = autoSelectLoc;
        const qtyInp = rowDiv.querySelector('.loc-split-qty');
        if (qtyInp) {
          qtyInp.dataset.loc = autoSelectLoc;
          qtyInp.dataset.max = autoSelectAvail;
          qtyInp.max = autoSelectAvail;
        }
      }
    }
  },

  onDispatchLocationChange(selectEl, itemId) {
    const row = selectEl.closest('.loc-row');
    if (!row) return;
    const qtyInp = row.querySelector('.loc-split-qty');
    const selectedOption = selectEl.options[selectEl.selectedIndex];
    const avail = Number(selectedOption.getAttribute('data-avail') || 0);
    const locName = selectEl.value;

    if (qtyInp) {
      qtyInp.dataset.loc = locName;
      qtyInp.dataset.max = avail;
      qtyInp.max = avail;
      if (Number(qtyInp.value) > avail) {
        qtyInp.value = avail;
      }
    }
    this.syncDispatchItemTotal(itemId);
  },

  onDispatchLocQtyInput(inputEl, itemId) {
    const max = Number(inputEl.dataset.max || 0);
    const val = Number(inputEl.value || 0);
    if (max > 0 && val > max) {
      this.toast(`Entered qty exceeds available stock (${max} kg) in ${inputEl.dataset.loc}`, 'error');
    }
    this.syncDispatchItemTotal(itemId);
  },

  syncDispatchItemTotal(itemId) {
    const container = document.getElementById(`loc-splits-${itemId}`);
    if (!container) return;
    const qtyInputs = container.querySelectorAll('.loc-split-qty');
    let total = 0;
    qtyInputs.forEach(inp => {
      total += Number(inp.value || 0);
    });
    total = Math.round(total * 1000) / 1000;
    const directInput = document.querySelector(`.dispatch-item-qty[data-item-id="${itemId}"]`);
    if (directInput && total > 0) {
      directInput.value = total;
    }
  },
  validateLrFile(file) {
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
    return { valid: true, isPdf, isImg };
  },

  normalizeLrDataUrl(dataUrl, isPdf) {
    if (!dataUrl || typeof dataUrl !== 'string') return dataUrl;
    if (isPdf && !dataUrl.startsWith('data:application/pdf;')) {
      const idx = dataUrl.indexOf(';base64,');
      if (idx !== -1) {
        return 'data:application/pdf' + dataUrl.slice(idx);
      }
    }
    return dataUrl;
  },

  previewLateLR(event, logId, idx) {
    const file = event.target.files[0];
    if (!file) return;

    const check = this.validateLrFile(file);
    if (!check.valid) {
      this.toast(check.message, 'error');
      event.target.value = '';
      return;
    }

    const reader = new FileReader();
    reader.onload = () => {
      const dataUrl = this.normalizeLrDataUrl(reader.result, check.isPdf);
      window.tempLRData = dataUrl;
      const container = document.getElementById('late-lr-preview-container');
      if (container) {
        const previewBlock = check.isPdf
          ? `<div style="display:flex; align-items:center; justify-content:center; gap:8px; padding:14px; background:#fee2e2; border:1px solid #fca5a5; color:#b91c1c; border-radius:6px; margin-bottom:10px; font-weight:700; cursor:pointer;" onclick="app.viewLrCopy(window.tempLRData, window.tempLRData, true, '${String(file.name || 'LR.pdf').replace(/'/g, "\\'")}')">📄 ${file.name} (Click to Preview PDF)</div>`
          : `<img src="${dataUrl}" style="width:100%; max-height:200px; object-fit:contain; border-radius:6px; margin-bottom:10px;">`;
        container.innerHTML = `
          <div style="margin-top:1rem; padding:10px; background:rgba(255,255,255,0.05); border-radius:10px; border:1px solid var(--secondary);">
            <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:8px;">Preview:</div>
            ${previewBlock}
            <button class="btn" onclick="app.submitLateLR(${logId}, ${idx})" style="padding:0.8rem;">Confirm & Submit LR</button>
            <button class="btn btn-secondary mt-1" onclick="app.openDispatchDrawer(${idx})" style="padding:0.6rem; font-size:0.8rem;">Cancel</button>
          </div>
        `;
      }
    };
    reader.readAsDataURL(file);
  },

  submitLateLR(logId, idx) {
    const imageData = window.tempLRData;
    if (!imageData) return this.toast('No image data found', 'error');
    
    const currentSlug = this.getCurrentSlug('dispatch');
    const endpoint = (currentSlug === 'admin' || currentSlug.startsWith('sub_admin') || currentSlug.startsWith('multi_user'))
      ? `${this.getBaseUrl()}/${currentSlug}/dispatch/update-lr`
      : `${this.getBaseUrl()}/${currentSlug}/update-lr`;

    this.toast('Uploading LR...', 'info');
    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken || csrfToken },
      body: JSON.stringify({ log_id: logId, lr_image: imageData })
    })
    .then(async r => {
      let d = null;
      try { d = await r.json(); } catch(e) {}
      if (!d && !r.ok) {
        const altEndpoint = endpoint.includes('/dispatch/update-lr')
          ? endpoint.replace('/dispatch/update-lr', '/update-lr')
          : endpoint.replace('/update-lr', '/dispatch/update-lr');
        const r2 = await fetch(altEndpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken || csrfToken },
          body: JSON.stringify({ log_id: logId, lr_image: imageData })
        });
        d = await r2.json();
      }
      return d;
    })
    .then(d => {
      if (d && d.success) {
        this.toast(d.message || 'LR Copy updated successfully!');
        window.tempLRData = null;
        setTimeout(() => location.reload(), 600);
      } else {
        this.toast((d && d.message) ? d.message : 'Failed to update LR copy', 'error');
      }
    })
    .catch(() => this.toast('Network error.', 'error'));
  },

  handleLateLRUpload(event, logId, idx) {
    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Updating LR is disabled.', 'error');
    }
    const file = event.target.files[0];
    if (!file) return;

    const check = this.validateLrFile(file);
    if (!check.valid) {
      event.target.value = '';
      return this.toast(check.message, 'error');
    }

    const doUpload = (dataUrl, isPdf = false) => {
      const currentSlug = this.getCurrentSlug('dispatch');
      const useDispatchSubpath = window.location.pathname.includes('/dispatch/')
        || currentSlug === 'admin'
        || currentSlug.startsWith('sub_admin')
        || currentSlug.startsWith('multi_user')
        || currentSlug.startsWith('stock_manager');
      const endpoint = useDispatchSubpath
        ? `${this.getBaseUrl()}/${currentSlug}/dispatch/update-lr`
        : `${this.getBaseUrl()}/${currentSlug}/update-lr`;

      this.toast(isPdf ? 'Uploading PDF LR Copy for this order...' : 'Uploading LR Copy for this order...', 'info');
      fetch(endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': window.csrfToken || ''
        },
        body: JSON.stringify({
          log_id: logId,
          lr_image: dataUrl
        })
      })
      .then(async r => {
        let res = null;
        try { res = await r.json(); } catch(e) {}
        if (!r.ok) {
          const errMsg = (res && res.message) ? res.message : `HTTP ${r.status}: Failed to update LR copy`;
          throw new Error(errMsg);
        }
        return res;
      })
      .then(res => {
        if (res && res.success) {
          this.toast(res.message || 'LR Copy updated successfully!');
          setTimeout(() => location.reload(), 600);
        } else {
          this.toast((res && res.message) ? res.message : 'Failed to update LR copy', 'error');
        }
      })
      .catch(err => this.toast(err.message || 'Network error uploading LR copy.', 'error'));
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
        onDone: (result) => {
          doUpload(result.dataUrl, false);
        },
        onCancel: () => {
          event.target.value = '';
        }
      });
    } else {
      // Automatic client-side compression fallback
      const reader = new FileReader();
      reader.onload = (e) => {
        const img = new Image();
        img.onload = () => {
          const maxDim = 2048;
          let w = img.width;
          let h = img.height;
          if (w > maxDim || h > maxDim) {
            if (w > h) {
              h = Math.round((h * maxDim) / w);
              w = maxDim;
            } else {
              w = Math.round((w * maxDim) / h);
              h = maxDim;
            }
          }
          const canvas = document.createElement('canvas');
          canvas.width = w;
          canvas.height = h;
          const ctx = canvas.getContext('2d');
          ctx.drawImage(img, 0, 0, w, h);
          doUpload(canvas.toDataURL('image/jpeg', 0.88), false);
        };
        img.onerror = () => doUpload(e.target.result, false);
        img.src = e.target.result;
      };
      reader.readAsDataURL(file);
    }
  },

  setDispatchLrPreview(dataUrl, fileName, isPdf) {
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
      if (img) {
        img.src = '';
        img.style.display = 'none';
      }
      if (pdfBadge) pdfBadge.style.display = 'flex';
      if (recropBtn) recropBtn.style.display = 'none';
      if (viewBtn) viewBtn.innerHTML = '👁️ View PDF';
    } else {
      if (pdfBadge) pdfBadge.style.display = 'none';
      if (img) {
        img.src = dataUrl;
        img.style.display = 'block';
      }
      if (recropBtn) recropBtn.style.display = 'inline-flex';
      if (viewBtn) viewBtn.innerHTML = '👁️ View';
    }
    if (wrap) wrap.style.display = 'flex';
    if (nameEl) nameEl.textContent = window._currentDispatchLRFileName;
  },

  previewSelectedDispatchLR() {
    if (!window._currentDispatchLRDataUrl) return;
    this.viewLrCopy(
      window._currentDispatchLRDataUrl,
      window._currentDispatchLRDataUrl,
      !!window._currentDispatchLRIsPdf,
      window._currentDispatchLRFileName || 'LR Copy'
    );
  },

  handleDispatchLRPick(event) {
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
        const sizeLabel = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;
        this.setDispatchLrPreview(dataUrl, `${file.name} (${sizeLabel})`, true);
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
        onCancel: () => {
          event.target.value = '';
        }
      });
    } else {
      const reader = new FileReader();
      reader.onload = (e) => {
        this.setDispatchLrPreview(e.target.result, file.name, false);
      };
      reader.readAsDataURL(file);
    }
  },

  recropDispatchLR() {
    if (window._currentDispatchLRIsPdf) {
      return this.toast('PDF files cannot be cropped. Click View PDF to inspect.', 'info');
    }
    const file = window._originalDispatchLRFile || window._currentDispatchLRDataUrl;
    if (!file) return;

    if (window.ImageCropper) {
      window.ImageCropper.open({
        file: file,
        title: '✂️ Re-crop LR Copy',
        onDone: (result) => {
          this.setDispatchLrPreview(result.dataUrl, result.name || window._currentDispatchLRFileName || 'Cropped LR Copy.jpg', false);
          this.toast('LR Copy updated!', 'success');
        }
      });
    }
  },

  clearDispatchLrMode(silent = true) {
    window._currentDispatchLRType = null;
    const hiddenInp = document.getElementById('dispatch-lr-type');
    if (hiddenInp) hiddenInp.value = '';
    document.querySelectorAll('.dispatch-lr-mode-btn').forEach(btn => btn.classList.remove('is-active'));
    const modePreview = document.getElementById('dispatch-lr-mode-preview');
    const modeLabel = document.getElementById('dispatch-lr-mode-label');
    if (modePreview) modePreview.style.display = 'none';
    if (modeLabel) modeLabel.textContent = '';
    if (!silent) this.toast('LR Copy option cleared.');
  },

  selectDispatchLrMode(mode) {
    const labels = {
      OUR_EECO: 'OUR EECO',
      OUR_BOLERO: 'OUR BOLERO',
      LOCAL_TRANSPORT: 'LOCAL TRANSPORT',
      PRIVATE_VEHICLE: 'PRIVATE VEHICLE',
      NO_BOOKING: 'NO BOOKING'
    };
    const key = String(mode || '').toUpperCase().trim();
    if (!labels[key]) return;

    // Toggle off if already selected
    if (window._currentDispatchLRType === key) {
      this.clearDispatchLrMode(false);
      return;
    }

    // Clear any attached file/photo first (mutually exclusive)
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
    this.toast(`Selected LR option: ${labels[key]}`, 'success');
  },

  updateLateLRMode(logId, lrType, label) {
    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Updating LR is disabled.', 'error');
    }
    const currentSlug = this.getCurrentSlug('dispatch');
    const useDispatchSubpath = window.location.pathname.includes('/dispatch/')
      || window.location.pathname.includes('/dispatch-activity')
      || currentSlug === 'admin'
      || currentSlug.startsWith('sub_admin')
      || currentSlug.startsWith('multi_user')
      || currentSlug.startsWith('stock_manager');
    const endpoint = useDispatchSubpath
      ? `${this.getBaseUrl()}/${currentSlug}/dispatch/update-lr`
      : `${this.getBaseUrl()}/${currentSlug}/update-lr`;

    this.toast(`Saving LR option: ${label || lrType}...`, 'info');
    fetch(endpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || ''
      },
      body: JSON.stringify({
        log_id: logId,
        lr_type: lrType
      })
    })
    .then(async r => {
      let res = null;
      try { res = await r.json(); } catch(e) {}
      if (!r.ok) {
        throw new Error((res && res.message) ? res.message : `HTTP ${r.status}: Failed to update LR option`);
      }
      return res;
    })
    .then(res => {
      if (res && res.success) {
        this.toast(res.message || 'LR option saved!');
        setTimeout(() => location.reload(), 500);
      } else {
        this.toast((res && res.message) ? res.message : 'Failed to update LR option', 'error');
      }
    })
    .catch(err => this.toast(err.message || 'Network error updating LR option.', 'error'));
  },

  removeDispatchLR(silent = false) {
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

    if (img) {
      img.src = '';
      img.style.display = 'block';
    }
    if (pdfBadge) pdfBadge.style.display = 'none';
    if (recropBtn) recropBtn.style.display = 'inline-flex';
    if (wrap) wrap.style.display = 'none';
    if (nameEl) nameEl.textContent = '';
    if (camInp) camInp.value = '';
    if (fileInp) fileInp.value = '';
    if (!silent) this.toast('LR Copy removed.');
  },

  addNewExpenseCategory() {
    const allCats = (window.serverPageData && window.serverPageData.categories) ? window.serverPageData.categories : [];
    
    this.openDrawer(`
      <h3 style="margin-bottom:1rem;">Manage Categories</h3>
      
      <div style="max-height:200px; overflow-y:auto; margin-bottom:1.5rem; background:#0d1117; border:1px solid #30363d; border-radius:8px; padding:0.5rem;">
        ${allCats.length === 0 ? '<div style="color:#8b949e; font-size:0.85rem; text-align:center; padding:10px;">No categories found</div>' : ''}
        ${allCats.map(c => `
          <div style="display:flex; justify-content:space-between; align-items:center; padding:0.5rem; border-bottom:1px solid #21262d;">
            <span style="font-size:0.9rem; color:#e6edf3;">${c.label}</span>
            <button onclick="app.deleteExpenseCategory(${c.id}, '${c.label}')" style="background:none; border:none; color:#f87171; cursor:pointer; font-size:0.85rem; padding:4px 8px;">Delete</button>
          </div>
        `).join('')}
      </div>

      <div class="form-group">
        <label>Add New Category</label>
        <input type="text" id="new-cat-name" placeholder="e.g. Packaging, Office Supplies..." style="font-size:1rem; margin-bottom:0.5rem;">
      </div>
      
      <div style="display:flex; gap:10px; margin-top:1rem;">
        <button class="btn btn-secondary" style="flex:1;" onclick="app.closeDrawer()">Close</button>
        <button class="btn" style="flex:2;" onclick="app.saveNewExpenseCategory()">Save New</button>
      </div>
    `);
  },

  saveNewExpenseCategory() {
    const nameInput = document.getElementById('new-cat-name');
    const name = nameInput.value.trim();
    if (!name) return this.toast('Enter a category name', 'error');
    
    const currentSlug = this.getCurrentSlug('cashier');
    const catUrl = `${this.getBaseUrl()}/${currentSlug}/category`;

    fetch(catUrl, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.csrfToken || csrfToken, 'Content-Type': 'application/json' },
      body: JSON.stringify({ name })
    })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        this.toast(d.message, 'success');
        if (!window.serverPageData.categories) window.serverPageData.categories = [];
        window.serverPageData.categories.push(d.category);
        window.serverPageData.categories.sort((a,b) => a.label.localeCompare(b.label));
        
        this.closeDrawer();
        const select = document.getElementById('tx-category');
        if (select) {
          select.innerHTML = window.serverPageData.categories.map(c => `<option value="${c.value}">${c.label}</option>`).join('');
          select.value = d.category.value;
        }
      } else {
        this.toast(d.message || 'Failed to add category', 'error');
      }
    })
    .catch(() => this.toast('Network error', 'error'));
  },

  deleteExpenseCategory(id, name) {
    if (!confirm(`Are you sure you want to delete the category "${name}"?`)) return;
    
    const currentSlug = this.getCurrentSlug('cashier');
    const catUrl = `${this.getBaseUrl()}/${currentSlug}/category/${id}`;

    fetch(catUrl, {
      method: 'DELETE',
      headers: { 'X-CSRF-TOKEN': window.csrfToken || csrfToken, 'Content-Type': 'application/json' }
    })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        this.toast(d.message, 'success');
        window.serverPageData.categories = window.serverPageData.categories.filter(c => c.id !== id);
        
        const select = document.getElementById('tx-category');
        if (select) {
          select.innerHTML = window.serverPageData.categories.map(c => `<option value="${c.value}">${c.label}</option>`).join('');
        }
        this.addNewExpenseCategory();
      } else {
        this.toast(d.message || 'Failed to delete', 'error');
      }
    })
    .catch(() => this.toast('Network error', 'error'));
  },

  submitTransaction() {
    const amount   = Number(document.getElementById('tx-amount').value);
    const note     = document.getElementById('tx-note').value;
    const catEl    = document.getElementById('tx-category');
    const category = catEl ? catEl.value : 'general';
    const ref      = document.getElementById('tx-ref').value;
    const billFile = document.getElementById('tx-bill')?.files[0];
    
    if (!amount || amount <= 0) return this.toast('Valid amount required', 'error');

    const formData = new FormData();
    formData.append('type', window.txType || 'IN');
    formData.append('amount', amount);
    formData.append('note', note);
    formData.append('category', category);
    formData.append('reference', ref);
    if (billFile) formData.append('bill_file', billFile);

    const currentSlug = this.getCurrentSlug('cashier');
    const postUrl = `${this.getBaseUrl()}/${currentSlug}/action`;

    fetch(postUrl, {
      method: 'POST',
      headers: { 
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.csrfToken || csrfToken 
      },
      body: formData
    })
    .then(r => r.json())
    .then(d => {
      if (d.success) { this.toast(d.message); setTimeout(() => location.reload(), 600); }
      else this.toast(d.message || 'Error', 'error');
    })
    .catch(() => this.toast('Network error.', 'error'));
  },

  onCashierPdfMemberChange(tmId) {
    const siteEl = document.getElementById('sp-site');
    if (!siteEl) return;

    const members = window.serverPageData?.teamMembers || [];
    let branch = '';
    if (tmId && tmId !== 'all') {
      const tm = members.find(m => String(m.id) === String(tmId) || (m.name && m.name.toLowerCase() === String(tmId).toLowerCase()));
      if (tm && tm.branch) branch = String(tm.branch).trim();
    } else {
      branch = String(window.serverPageData?.userBranch || '').trim();
    }

    siteEl.innerHTML = '';
    const allOpt = document.createElement('option');
    allOpt.value = 'all';
    allOpt.textContent = 'ALL SITES / ALL BRANCHES';
    siteEl.appendChild(allOpt);

    if (branch) {
      const brOpt = document.createElement('option');
      brOpt.value = branch;
      brOpt.textContent = branch;
      brOpt.selected = true;
      siteEl.appendChild(brOpt);
      siteEl.value = branch;
    } else {
      const allSites = (window.serverPageData?.sites || []).filter(s => s && String(s).toLowerCase() !== 'all');
      allSites.forEach(s => {
        const opt = document.createElement('option');
        opt.value = s;
        opt.textContent = s;
        siteEl.appendChild(opt);
      });
      allOpt.selected = true;
      siteEl.value = 'all';
    }
    siteEl.style.borderColor = '#30363d';
  },

  onCashierPdfDateTypeChange(v) {
    const isAll = (v === 'all');
    const isRange = (v === 'custom');
    const customGrid = document.getElementById('sp-custom-date-grid');
    const asOnContainer = document.getElementById('sp-as-on-date-container');
    const dateLabel = document.getElementById('sp-date-label');
    if (customGrid) customGrid.style.display = isRange ? 'grid' : 'none';
    if (asOnContainer) asOnContainer.style.display = (isRange || isAll) ? 'none' : 'block';
    if (!isRange && !isAll && dateLabel) {
      dateLabel.innerText = (v === 'as_on_date') ? 'Statement As On Date' : 'Date';
    }
  },

  downloadCashierPdf() {
    const escHtml = (val) => String(val ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
    const urlParams = new URLSearchParams(window.location.search);
    const activeTab = document.getElementById('ledger-tab-select')?.value || urlParams.get('tab') || 'personal';
    const selectedMember = document.getElementById('team-member-select')?.value || urlParams.get('team_member') || 'all';
    const teamMembers = window.serverPageData?.teamMembers || [];

    const txs = (activeTab === 'team' ? (window.serverPageData?.teamTransactions || []) : (window.serverPageData?.transactions || []));
    const userBranch = window.serverPageData?.userBranch || '';
    const isTeam = (activeTab === 'team' && teamMembers.length > 0);
    let defaultBranch = userBranch;
    if (isTeam && selectedMember !== 'all') {
      const tm = teamMembers.find(m => String(m.id) === String(selectedMember) || m.name.toLowerCase() === selectedMember.toLowerCase());
      if (tm && tm.branch) {
        defaultBranch = tm.branch;
      }
    }

    let sites = [];
    if (defaultBranch) {
      // Show ONLY that branch which admin defined in user
      sites = [defaultBranch];
    } else {
      const serverSites = window.serverPageData?.sites || [];
      const allTxs = [
        ...(window.serverPageData?.transactions || []),
        ...(window.serverPageData?.teamTransactions || [])
      ];
      const txSites = allTxs.map(t => t.site).filter(Boolean);
      sites = [...new Set([...serverSites, ...txSites])].filter(Boolean).sort();
    }

    const today = (typeof getIstYmd === 'function') ? getIstYmd(new Date()) : new Date().toISOString().split('T')[0];
    let earliestDate = window.serverPageData?.earliestDate;
    if (!earliestDate && txs && txs.length > 0) {
      const validDates = txs.map(t => {
        const dStr = t.date || t.created_at;
        return dStr ? dStr.split('T')[0] : null;
      }).filter(Boolean);
      if (validDates.length > 0) {
        validDates.sort();
        earliestDate = validDates[0];
      }
    }
    const defaultFromDate = earliestDate || new Date(Date.now() - 30*24*60*60*1000).toISOString().split('T')[0];

    const pageRange = document.getElementById('ledger-range-select')?.value || 'all';
    const pageSpecificDate = document.getElementById('ledger-specific-date')?.value || urlParams.get('specific_date') || '';
    let pageStart = document.getElementById('ledger-start-date')?.value || '';
    let pageEnd = document.getElementById('ledger-end-date')?.value || '';
    const currentSearch = (document.getElementById('ledger-search-input')?.value || urlParams.get('q') || '').trim();

    let defaultDateType = 'all';
    let defaultAsOn = today;
    if (pageSpecificDate) {
      defaultDateType = 'single_day';
      defaultAsOn = pageSpecificDate;
    } else if (pageRange === 'today') {
      defaultDateType = 'single_day';
      defaultAsOn = today;
    } else if (pageRange === 'custom' && (pageStart || pageEnd)) {
      defaultDateType = 'custom';
    } else if (['this_week', 'last_week', 'this_month', 'last_month'].includes(pageRange) && typeof getLedgerRangeBoundsYmd === 'function') {
      const bounds = getLedgerRangeBoundsYmd(pageRange, pageStart, pageEnd);
      if (bounds.startYmd || bounds.endYmd) {
        defaultDateType = 'custom';
        pageStart = bounds.startYmd || defaultFromDate;
        pageEnd = bounds.endYmd || today;
      }
    }

    Swal.fire({
      title: currentSearch ? `📄 Export Searched Statement` : '📄 Generate Account Statement',
      html: `
        <div style="text-align:left; font-size:0.9rem;">
          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.78rem; color:#8b949e; display:block; margin-bottom:4px; font-weight:600;">Search Query (Export Filter)</label>
            <div style="display:flex; gap:6px;">
              <input id="sp-search" type="text" value="${escHtml(currentSearch)}" placeholder="e.g. Note, amount, reference, cashier..." style="flex:1; padding:0.55rem; border-radius:6px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
              ${currentSearch ? `<button type="button" onclick="document.getElementById('sp-search').value='';" style="padding:0.4rem 0.6rem; background:#30363d; color:#e6edf3; border:none; border-radius:6px; font-size:0.75rem; cursor:pointer;" title="Clear search filter">Clear</button>` : ''}
            </div>
            ${currentSearch ? `<div style="font-size:0.75rem; color:#f59e0b; margin-top:3px; font-weight:600;">🔍 Exporting filtered results matching: "${escHtml(currentSearch)}"</div>` : ''}
          </div>

          ${isTeam ? `
          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.78rem; color:#8b949e; display:block; margin-bottom:4px; font-weight:600;">Team Member</label>
            <select id="sp-member" onchange="app.onCashierPdfMemberChange(this.value)" style="width:100%; padding:0.55rem; border-radius:6px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
              <option value="all" ${selectedMember === 'all' ? 'selected' : ''}>ALL TEAM MEMBERS</option>
              ${teamMembers.map(m => `<option value="${escHtml(m.id)}" ${(String(selectedMember) === String(m.id) || (m.name && selectedMember.toLowerCase() === m.name.toLowerCase())) ? 'selected' : ''}>${escHtml(m.name)}${m.branch ? ' (' + escHtml(m.branch) + ')' : ''}</option>`).join('')}
            </select>
          </div>
          ` : ''}

          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.78rem; color:#8b949e; display:block; margin-bottom:4px; font-weight:600;">Date Filter Mode</label>
            <select id="sp-date-type" onchange="app.onCashierPdfDateTypeChange(this.value)" style="width:100%; padding:0.55rem; border-radius:6px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
              <option value="all" ${defaultDateType === 'all' ? 'selected' : ''}>All Records (All Time)</option>
              <option value="as_on_date" ${defaultDateType === 'as_on_date' ? 'selected' : ''}>As on date (All records up to date)</option>
              <option value="single_day" ${defaultDateType === 'single_day' ? 'selected' : ''}>Specific Date (Single day)</option>
              <option value="custom" ${defaultDateType === 'custom' ? 'selected' : ''}>Custom Date Range</option>
            </select>
          </div>

          <div id="sp-as-on-date-container" style="display:${(defaultDateType === 'as_on_date' || defaultDateType === 'single_day') ? 'block' : 'none'}; margin-bottom:0.8rem;">
            <label id="sp-date-label" style="font-size:0.78rem; color:#8b949e; display:block; margin-bottom:4px; font-weight:600;">${defaultDateType === 'single_day' ? 'Date' : 'Statement As On Date'}</label>
            <input id="sp-as-on" type="date" value="${escHtml(defaultAsOn)}" style="width:100%; padding:0.55rem; border-radius:6px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
          </div>

          <div id="sp-custom-date-grid" style="display:${defaultDateType === 'custom' ? 'grid' : 'none'}; grid-template-columns:1fr 1fr; gap:0.8rem; margin-bottom:0.8rem;">
            <div>
              <label style="font-size:0.78rem; color:#8b949e; display:block; margin-bottom:4px; font-weight:600;">From Date</label>
              <input id="sp-from" type="date" value="${escHtml(pageStart || defaultFromDate)}" style="width:100%; padding:0.55rem; border-radius:6px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
            </div>
            <div>
              <label style="font-size:0.78rem; color:#8b949e; display:block; margin-bottom:4px; font-weight:600;">To Date</label>
              <input id="sp-to" type="date" value="${escHtml(pageEnd || today)}" style="width:100%; padding:0.55rem; border-radius:6px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
            </div>
          </div>

          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.78rem; color:#8b949e; display:block; margin-bottom:4px; font-weight:600;">Site / Branch</label>
            <select id="sp-site" onchange="this.style.borderColor='#30363d';" style="width:100%; padding:0.55rem; border-radius:6px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
              <option value="all" ${!defaultBranch ? 'selected' : ''}>ALL SITES / ALL BRANCHES</option>
              ${sites.filter(s => s && s.toLowerCase() !== 'all').map(s => `<option value="${escHtml(s)}" ${s === defaultBranch ? 'selected' : ''}>${escHtml(s)}</option>`).join('')}
            </select>
          </div>

          <div style="margin-bottom:0.8rem;">
            <label style="font-size:0.78rem; color:#8b949e; display:block; margin-bottom:4px; font-weight:600;">Opening Balance (₹)</label>
            <input id="sp-opening" type="number" step="0.01" placeholder="Leave blank to auto-calculate" style="width:100%; padding:0.55rem; border-radius:6px; background:#161b22; border:1px solid #30363d; color:#e6edf3;">
          </div>

          <div style="background:rgba(35,134,54,0.1); border:1px solid #238636; border-radius:8px; padding:0.7rem; display:flex; align-items:center; gap:0.6rem;">
            <input type="checkbox" id="sp-bills" checked style="width:16px; height:16px; accent-color:#238636;">
            <label for="sp-bills" style="font-size:0.85rem; cursor:pointer; color:#e6edf3;">
              📎 Include bill attachments as extra pages after statement
            </label>
          </div>
        </div>
      `,
      background: '#0d1117',
      color: '#e6edf3',
      showCancelButton: true,
      confirmButtonText: '📄 Generate PDF',
      cancelButtonText: 'Cancel',
      confirmButtonColor: '#238636',
      cancelButtonColor: '#30363d',
      width: '500px',
      preConfirm: () => {
        const siteEl = document.getElementById('sp-site');
        let siteVal = (siteEl?.value || 'all').trim();
        if (!siteVal) siteVal = 'all';

        const dateType = document.getElementById('sp-date-type').value;
        let from = '', to = '';
        if (dateType === 'all') {
          from = '';
          to   = '';
        } else if (dateType === 'as_on_date') {
          const asOn = document.getElementById('sp-as-on').value;
          if (!asOn) { Swal.showValidationMessage('Please select a date'); return false; }
          from = '';
          to   = asOn;
        } else if (dateType === 'single_day') {
          const asOn = document.getElementById('sp-as-on').value;
          if (!asOn) { Swal.showValidationMessage('Please select a date'); return false; }
          from = asOn;
          to   = asOn;
        } else {
          from = document.getElementById('sp-from').value;
          to   = document.getElementById('sp-to').value;
          if (!from || !to) { Swal.showValidationMessage('Please select both dates'); return false; }
          if (from > to)    { Swal.showValidationMessage('From date must be before To date'); return false; }
        }
        const memberEl = document.getElementById('sp-member');
        const searchVal = (document.getElementById('sp-search')?.value || '').trim();
        return {
          from, to,
          site: siteVal,
          include_bills: document.getElementById('sp-bills').checked ? 'yes' : 'no',
          opening_balance: document.getElementById('sp-opening').value || '',
          cashier_id: memberEl ? memberEl.value : (isTeam ? selectedMember : ''),
          tab: activeTab,
          specific_date: (dateType === 'single_day' ? (document.getElementById('sp-as-on')?.value || pageSpecificDate) : ''),
          q: searchVal
        };
      }
    }).then(result => {
      if (!result.isConfirmed) return;
      const p = result.value;
      const currentSlug = this.getCurrentSlug('cashier');
      const isCashierSubpath = (currentSlug === 'admin' || currentSlug.startsWith('admin') || currentSlug.startsWith('sub_admin') || currentSlug.startsWith('multi_user'));
      let url = isCashierSubpath
        ? `${this.getBaseUrl()}/${currentSlug}/cashier/history/pdf?include_bills=${p.include_bills}&site=${encodeURIComponent(p.site)}`
        : `${this.getBaseUrl()}/${currentSlug}/history/pdf?include_bills=${p.include_bills}&site=${encodeURIComponent(p.site)}`;
      if (p.from) url += `&from=${encodeURIComponent(p.from)}`;
      if (p.to) url += `&to=${encodeURIComponent(p.to)}`;
      if (p.specific_date) url += `&specific_date=${encodeURIComponent(p.specific_date)}`;
      if (p.opening_balance) url += `&opening_balance=${encodeURIComponent(p.opening_balance)}`;
      if (p.tab) url += `&tab=${encodeURIComponent(p.tab)}`;
      if (p.cashier_id) url += `&cashier_id=${encodeURIComponent(p.cashier_id)}`;
      if (p.q) url += `&q=${encodeURIComponent(p.q)}`;
      this.toast('Generating PDF... this may take a moment ⏳', 'info');
      if (typeof window.downloadPdfAsync === 'function') {
        window.downloadPdfAsync(url);
      } else {
        window.open(url, '_blank');
      }
    });
  },

  editTransaction(id) {
    const allTxs = window.serverPageData.transactions || [];
    const teamTxs = window.serverPageData.teamTransactions || [];
    const t = allTxs.find(x => x.id == id) || teamTxs.find(x => x.id == id);
    if (!t) return this.toast('Transaction not found', 'error');

    const currentType = (t.type || 'OUT').toUpperCase();
    const currentDate = t.date ? t.date.split('T')[0] : '';

    Swal.fire({
      title: '✏️ Edit Transaction',
      html: `
        <div style="text-align:left;">
          <div class="form-group mb-1" style="margin-bottom:0.8rem;">
            <label style="color:var(--text-muted); font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Date</label>
            <input type="date" id="edit-tx-date" value="${currentDate}" class="swal2-input" style="width:100%; margin:0; box-sizing:border-box;">
          </div>
          <div class="form-group mb-1" style="margin-bottom:0.8rem;">
            <label style="color:var(--text-muted); font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Type</label>
            <select id="edit-tx-type" class="swal2-select" style="width:100%; margin:0; box-sizing:border-box;">
              <option value="IN" ${currentType === 'IN' ? 'selected' : ''}>CASH IN (+)</option>
              <option value="OUT" ${currentType === 'OUT' ? 'selected' : ''}>CASH OUT (-)</option>
            </select>
          </div>
          <div class="form-group mb-1" style="margin-bottom:0.8rem;">
            <label style="color:var(--text-muted); font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Amount (₹)</label>
            <input type="number" step="0.01" id="edit-tx-amount" value="${t.amount}" class="swal2-input" style="width:100%; margin:0; box-sizing:border-box;">
          </div>
          <div class="form-group mb-1" style="margin-bottom:0.8rem;">
            <label style="color:var(--text-muted); font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Reference / Bill No. (optional)</label>
            <input type="text" id="edit-tx-reference" value="${t.reference || ''}" placeholder="e.g. INV-1002" class="swal2-input" style="width:100%; margin:0; box-sizing:border-box;">
          </div>
          <div class="form-group mb-1" style="margin-bottom:0.8rem;">
            <label style="color:var(--text-muted); font-size:0.8rem; font-weight:600; display:block; margin-bottom:4px;">Note</label>
            <input type="text" id="edit-tx-note" value="${t.note || ''}" class="swal2-input" style="width:100%; margin:0; box-sizing:border-box;">
          </div>
        </div>
      `,
      showCancelButton: true,
      confirmButtonText: 'Save Changes',
      confirmButtonColor: 'var(--primary)',
      cancelButtonColor: '#30363d',
      background: 'var(--dark-panel)',
      color: 'var(--text-main)',
      preConfirm: () => this.saveTransactionEdit(id)
    });
  },

  saveTransactionEdit(id) {
    const allTxs = window.serverPageData?.transactions || [];
    const teamTxs = window.serverPageData?.teamTransactions || [];
    const t = allTxs.find(x => x.id == id) || teamTxs.find(x => x.id == id);
    const date = document.getElementById('edit-tx-date') ? document.getElementById('edit-tx-date').value : null;
    const type = document.getElementById('edit-tx-type').value;
    const amount = Number(document.getElementById('edit-tx-amount').value);
    const catEl = document.getElementById('edit-tx-category');
    const category = catEl ? catEl.value : (t?.category || 'general');
    const reference = document.getElementById('edit-tx-reference').value;
    const note = document.getElementById('edit-tx-note').value;
    
    if (!amount || amount <= 0) return this.toast('Invalid amount', 'error');

    const currentSlug = this.getCurrentSlug('cashier');
    const updateUrl = (currentSlug === 'admin' || currentSlug.startsWith('sub_admin') || currentSlug.startsWith('multi_user'))
      ? `${this.getBaseUrl()}/${currentSlug}/cashier/action/${id}`
      : `${this.getBaseUrl()}/${currentSlug}/action/${id}`;

    fetch(updateUrl, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken || csrfToken },
      body: JSON.stringify({ type, amount, category, reference, note, date })
    })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        this.toast(d.message, 'success');
        if (typeof this.closeDrawer === 'function') this.closeDrawer();
        setTimeout(() => location.reload(), 400);
      } else {
        this.toast(d.message || 'Update failed', 'error');
      }
    })
    .catch(() => this.toast('Network error during update', 'error'));
  },

  deleteTransaction(id) {
    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Deleting transactions is disabled.', 'error');
    }
    Swal.fire({
      title: 'Delete Transaction?',
      text: 'Are you sure you want to completely delete this transaction? This action is permanent and will affect the balance.',
      icon: 'warning',
      background: 'var(--dark-panel)',
      color: 'var(--text-main)',
      showCancelButton: true,
      confirmButtonText: 'Delete',
      confirmButtonColor: '#dc2626',
      cancelButtonColor: '#30363d',
    }).then(result => {
      if (!result.isConfirmed) return;
      const currentSlug = this.getCurrentSlug('cashier');
      const deleteUrl = (currentSlug === 'admin' || currentSlug.startsWith('sub_admin') || currentSlug.startsWith('multi_user'))
        ? `${this.getBaseUrl()}/${currentSlug}/cashier/action/${id}`
        : `${this.getBaseUrl()}/${currentSlug}/action/${id}`;

      fetch(deleteUrl, {
        method: 'DELETE',
        headers: { 
          'X-CSRF-TOKEN': window.csrfToken || csrfToken,
          'Accept': 'application/json'
        }
      })
      .then(r => r.json())
      .then(d => {
        if (d.success) {
          this.toast(d.message, 'success');
          setTimeout(() => location.reload(), 600);
        } else {
          this.toast(d.message || 'Delete failed', 'error');
        }
      })
      .catch(() => this.toast('Error deleting transaction', 'error'));
    });
  },

  getBaseUrl() {
    const segments = window.location.pathname.split('/').filter(Boolean);
    let base = '';
    let i = 0;
    if (segments[i] === 'penta-pure') {
      base += '/penta-pure';
      i++;
    }
    if (segments[i] === 'public') {
      base += '/public';
      i++;
    }
    return base;
  },

  getCurrentSlug(fallback = '') {
    const segments = window.location.pathname.split('/').filter(s => s && s !== 'penta-pure' && s !== 'public');
    return segments.length > 0 ? segments[0] : fallback;
  },

  getSalesPrefix() {
    const segments = window.location.pathname.split('/').filter(s => s && s !== 'penta-pure' && s !== 'public');
    if (segments.length >= 2 && (segments[0] === 'admin' || segments[0].startsWith('admin') || segments[0].startsWith('sub_admin') || segments[0].startsWith('multi_user'))) {
      return `${this.getBaseUrl()}/${segments[0]}/sales`;
    }
    if (segments.length >= 1 && segments[0] === 'sales') {
      return `${this.getBaseUrl()}/sales`;
    }
    return `${this.getBaseUrl()}/${segments[0] || 'sales'}`;
  },

  viewBill(billId, fileType) {
    let targetUrl = '';
    const billStr = String(billId || '');
    if (billStr.startsWith('http://') || billStr.startsWith('https://') || billStr.startsWith('/')) {
      targetUrl = billStr;
    } else {
      const currentSlug = this.getCurrentSlug('cashier');
      targetUrl = `${this.getBaseUrl()}/${currentSlug}/bill/${billId}/view`;
    }

    const ft = String(fileType || '').toLowerCase();
    const isExplicitImage = (ft.includes('image') || ft.includes('img') || ft.includes('photo') || ft.includes('picture') ||
                             ft.includes('jpg') || ft.includes('jpeg') || ft.includes('png') || ft.includes('webp') || ft.includes('gif') || ft.includes('svg') || ft.includes('avif')) ||
                            ['.jpg', '.jpeg', '.png', '.webp', '.gif', '.svg', '.bmp', '.avif'].some(ext => targetUrl.toLowerCase().split('?')[0].endsWith(ext));

    const loaderId = 'bill-loader-' + Math.floor(Math.random() * 10000);
    const loaderHtml = `
      <div id="${loaderId}" style="position:absolute; inset:0; display:flex; flex-direction:column; justify-content:center; align-items:center; background:#161b22; z-index:10;">
        <div style="width:36px; height:36px; border:3px solid #3b82f6; border-top-color:transparent; border-radius:50%; animation:spin 0.8s linear infinite;"></div>
        <div style="margin-top:12px; font-size:0.85rem; color:#94a3b8; font-weight:500;">Loading bill preview...</div>
      </div>
    `;

    const downloadUrl = targetUrl + (targetUrl.includes('?') ? '&' : '?') + 'download=1';
    const actionButtons = `
      <div style="display:flex; justify-content:center; align-items:center; gap:12px; margin-top:14px; padding-top:10px; border-top:1px solid #30363d; flex-wrap:wrap;">
        <a href="${downloadUrl}" download class="btn btn-sm" style="display:inline-flex; align-items:center; gap:6px; background:#2563eb; color:#ffffff; font-weight:600; padding:6px 14px; border-radius:6px; text-decoration:none; font-size:0.85rem;">
          📥 Download File
        </a>
        <a href="${targetUrl}" target="_blank" rel="noopener noreferrer" class="btn btn-sm" style="display:inline-flex; align-items:center; gap:6px; background:#374151; color:#f3f4f6; font-weight:600; padding:6px 14px; border-radius:6px; text-decoration:none; font-size:0.85rem;">
          🔗 Open in New Tab
        </a>
      </div>
    `;

    let htmlContent = '';
    if (isExplicitImage) {
      htmlContent = `
        <div style="position:relative; width:100%; max-height:550px; min-height:250px; display:flex; justify-content:center; align-items:center; overflow:auto; background:#161b22; border-radius:8px;">
          ${loaderHtml}
          <img src="${targetUrl}" onload="const el=document.getElementById('${loaderId}'); if(el) el.style.display='none';" onerror="const el=document.getElementById('${loaderId}'); if(el) el.innerHTML='<div style=color:#ef4444;padding:25px;text-align:center;><div style=font-size:2rem;margin-bottom:8px;>⚠️</div>Failed to load bill image.<br><a href=\\'${targetUrl}\\' target=\\'_blank\\' style=\\'color:#38bdf8;margin-top:8px;display:inline-block;\\'>Try opening directly</a></div>';" style="max-width:100%; max-height:500px; object-fit:contain; border-radius:8px; display:block; margin:0 auto;" alt="Bill Image" />
        </div>
        ${actionButtons}
      `;
    } else {
      htmlContent = `
        <div style="position:relative; width:100%; height:550px; background:#161b22; border-radius:8px; overflow:hidden;">
          ${loaderHtml}
          <iframe src="${targetUrl}" onload="const el=document.getElementById('${loaderId}'); if(el) el.style.display='none';" style="width:100%; height:550px; border:none; border-radius:8px;"></iframe>
        </div>
        ${actionButtons}
      `;
    }

    Swal.fire({
      title: '📄 View Bill',
      html: htmlContent,
      width: '720px',
      showCloseButton: true,
      showConfirmButton: false,
      background: '#161b22',
      color: '#e6edf3',
      padding: '1.2rem',
      customClass: {
        closeButton: 'bill-modal-close-btn'
      }
    });
  },

  uploadBillPrompt(txId) {
    this.showBillUpload(txId);
  },

  showBillUpload(txId) {
    const allTxs = [
      ...(window.serverPageData?.transactions || []),
      ...(window.serverPageData?.teamTransactions || [])
    ];
    const tx  = allTxs.find(t => t.id == txId);
    const existingBills = tx?.bills || [];
    let selectedBillFile = null;
    let originalBillFile = null;

    Swal.fire({
      title: '📎 Manage Bills',
      html: `
        <div style="text-align:left;">
          ${existingBills.length > 0 ? `
            <div style="margin-bottom:1rem;">
              <div style="font-size:0.8rem; font-weight:600; color:#4b5563; margin-bottom:0.5rem;">Attached Bills (${existingBills.length}):</div>
              <div style="display:flex; flex-direction:column; gap:0.4rem; max-height:160px; overflow-y:auto;">
                ${existingBills.map(b => `
                  <div style="display:flex; align-items:center; justify-content:space-between; background:#f9fafb; border:1px solid #e5e7eb; border-radius:6px; padding:0.5rem 0.7rem;">
                    <span style="font-size:0.82rem; color:#111; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${String(b.original_name||'').replace(/"/g, '&quot;')}">${b.file_type==='pdf'?'📄':'🖼️'} ${String(b.original_name||'')}</span>
                    <div style="display:flex; gap:0.4rem; flex-shrink:0;">
                      <button type="button" onclick="app.viewBill(${b.id}, '${b.file_type || ''}')" style="background:rgba(59,130,246,0.1); border:1px solid rgba(59,130,246,0.2); color:#2563eb; border-radius:4px; padding:3px 8px; font-size:0.75rem; cursor:pointer;">View</button>
                      <button type="button" onclick="app.deleteBill(${b.id}, ${txId})" style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.2); color:#dc2626; border-radius:4px; padding:3px 8px; font-size:0.75rem; cursor:pointer;">Delete</button>
                    </div>
                  </div>
                `).join('')}
              </div>
            </div>
          ` : '<p style="color:#6b7280; font-size:0.85rem; margin-bottom:0.8rem;">No bills attached yet.</p>'}

          <div style="background:#f8fafc; border:2px dashed #cbd5e1; border-radius:10px; padding:1.1rem; text-align:center;">
            <div style="font-size:0.88rem; font-weight:700; color:#334155; margin-bottom:0.65rem;">📁 Upload New Bill</div>
            
            <!-- Camera & Gallery Choice Buttons -->
            <div style="display:flex; gap:10px; justify-content:center; align-items:center; flex-wrap:wrap; margin-bottom:0.6rem;">
              <button type="button" class="btn btn-sm btn-bill-camera" id="btn-swal-cam" style="background:#f59e0b; color:#1e293b; border:1.5px solid #d97706; font-weight:700; border-radius:8px; padding:0.55rem 1.15rem; font-size:0.85rem; display:inline-flex; align-items:center; justify-content:center; gap:6px; box-shadow:0 2px 5px rgba(245,158,11,0.25); cursor:pointer;">
                📷 Camera
              </button>
              <button type="button" class="btn btn-sm btn-bill-gallery" id="btn-swal-gallery" style="background:#ffffff; color:#1e293b; border:1.5px solid #cbd5e1; font-weight:700; border-radius:8px; padding:0.55rem 1.15rem; font-size:0.85rem; display:inline-flex; align-items:center; justify-content:center; gap:6px; box-shadow:0 1px 3px rgba(0,0,0,0.08); cursor:pointer;">
                📁 Gallery / File
              </button>
            </div>

            <!-- Hidden File Inputs -->
            <input type="file" id="bill-upload-cam" accept="image/*" capture="environment" style="display:none;">
            <input type="file" id="bill-upload-gallery" accept="image/jpeg,image/png,image/webp,application/pdf" style="display:none;">

            <!-- Selected File Preview Container -->
            <div id="bill-selected-preview" style="display:none; margin-top:0.75rem; padding:0.6rem 0.8rem; background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; text-align:left;">
              <div style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
                <div style="display:flex; align-items:center; gap:8px; min-width:0; flex:1;">
                  <img id="bill-preview-thumb" src="" style="width:40px; height:40px; object-fit:cover; border-radius:6px; border:1.5px solid #f59e0b; display:none;">
                  <span id="bill-preview-pdf" style="font-size:1.8rem; display:none; line-height:1;">📄</span>
                  <div style="min-width:0; flex:1;">
                    <div id="bill-preview-name" style="font-size:0.82rem; font-weight:700; color:#1e293b; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"></div>
                    <div id="bill-preview-size" style="font-size:0.72rem; color:#64748b;"></div>
                  </div>
                </div>
                <div style="display:flex; gap:6px; align-items:center; flex-shrink:0;">
                  <button type="button" id="btn-bill-recrop" style="display:none; background:#0284c7; color:#fff; border:none; border-radius:6px; padding:5px 8px; font-size:0.75rem; font-weight:700; cursor:pointer;" title="Re-crop image">✂️ Crop</button>
                  <button type="button" id="btn-bill-remove" style="background:#fee2e2; color:#dc2626; border:1px solid #fecaca; border-radius:6px; padding:5px 8px; font-size:0.75rem; font-weight:700; cursor:pointer;" title="Remove selected file">✕</button>
                </div>
              </div>
            </div>

            <div style="font-size:0.72rem; color:#64748b; margin-top:0.5rem;">Take a photo with camera or choose JPG, PNG, WEBP or PDF · Max 10MB</div>
          </div>
        </div>
      `,
      background: '#ffffff',
      color: '#111827',
      showCancelButton: true,
      confirmButtonText: 'Upload',
      cancelButtonText: 'Close',
      confirmButtonColor: '#2563eb',
      cancelButtonColor: '#9ca3af',
      width: '480px',
      didOpen: () => {
        const camBtn = document.getElementById('btn-swal-cam');
        const galBtn = document.getElementById('btn-swal-gallery');
        const camInput = document.getElementById('bill-upload-cam');
        const galInput = document.getElementById('bill-upload-gallery');
        const previewBox = document.getElementById('bill-selected-preview');
        const previewThumb = document.getElementById('bill-preview-thumb');
        const previewPdf = document.getElementById('bill-preview-pdf');
        const previewName = document.getElementById('bill-preview-name');
        const previewSize = document.getElementById('bill-preview-size');
        const recropBtn = document.getElementById('btn-bill-recrop');
        const removeBtn = document.getElementById('btn-bill-remove');

        if (camBtn && camInput) {
          camBtn.addEventListener('click', (e) => {
            e.preventDefault();
            camInput.click();
          });
        }
        if (galBtn && galInput) {
          galBtn.addEventListener('click', (e) => {
            e.preventDefault();
            galInput.click();
          });
        }

        const renderPreview = (file, thumbUrl) => {
          if (!previewBox) return;
          previewBox.style.display = 'block';
          previewName.textContent = file.name;
          const kb = (file.size / 1024).toFixed(1);
          const mb = (file.size / (1024 * 1024)).toFixed(2);
          previewSize.textContent = file.size > 1024 * 1024 ? `${mb} MB` : `${kb} KB`;

          if (file.type && file.type.startsWith('image/')) {
            if (thumbUrl) previewThumb.src = thumbUrl;
            previewThumb.style.display = 'block';
            previewPdf.style.display = 'none';
            if (recropBtn && window.ImageCropper) {
              recropBtn.style.display = 'inline-flex';
            }
          } else {
            previewThumb.style.display = 'none';
            previewPdf.style.display = 'inline-block';
            if (recropBtn) recropBtn.style.display = 'none';
          }
        };

        const processFile = (file) => {
          if (!file) return;

          const isImg = file.type && (file.type.startsWith('image/') || /\.(jpg|jpeg|png|webp)$/i.test(file.name));
          const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);

          if (!isImg && !isPdf) {
            Swal.showValidationMessage('Only JPG, PNG, WEBP images or PDF files are allowed.');
            return;
          }

          if (file.size > 10 * 1024 * 1024) {
            Swal.showValidationMessage('File size exceeds 10MB limit.');
            return;
          }

          Swal.resetValidationMessage();
          originalBillFile = file;
          selectedBillFile = file;

          if (isImg && window.ImageCropper) {
            window.ImageCropper.open({
              file: file,
              title: '✂️ Crop / Adjust Bill',
              originalName: file.name,
              onDone: (result) => {
                selectedBillFile = result.file;
                renderPreview(result.file, result.dataUrl);
              },
              onCancel: () => {
                const reader = new FileReader();
                reader.onload = (e) => renderPreview(file, e.target.result);
                reader.readAsDataURL(file);
              }
            });
          } else if (isImg) {
            const reader = new FileReader();
            reader.onload = (e) => renderPreview(file, e.target.result);
            reader.readAsDataURL(file);
          } else {
            renderPreview(file, null);
          }
        };

        if (camInput) {
          camInput.addEventListener('change', (e) => {
            if (e.target.files && e.target.files[0]) {
              processFile(e.target.files[0]);
            }
          });
        }

        if (galInput) {
          galInput.addEventListener('change', (e) => {
            if (e.target.files && e.target.files[0]) {
              processFile(e.target.files[0]);
            }
          });
        }

        if (recropBtn) {
          recropBtn.addEventListener('click', (e) => {
            e.preventDefault();
            if (originalBillFile && window.ImageCropper) {
              window.ImageCropper.open({
                file: originalBillFile,
                title: '✂️ Crop / Adjust Bill',
                originalName: originalBillFile.name,
                onDone: (result) => {
                  selectedBillFile = result.file;
                  renderPreview(result.file, result.dataUrl);
                }
              });
            }
          });
        }

        if (removeBtn) {
          removeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            selectedBillFile = null;
            originalBillFile = null;
            if (camInput) camInput.value = '';
            if (galInput) galInput.value = '';
            if (previewBox) previewBox.style.display = 'none';
            if (previewThumb) previewThumb.src = '';
            Swal.resetValidationMessage();
          });
        }
      },
      preConfirm: () => {
        if (!selectedBillFile) {
          Swal.showValidationMessage('Please select or capture a bill first (use Camera or Gallery).');
          return false;
        }
        return selectedBillFile;
      }
    }).then(result => {
      if (!result.isConfirmed || !result.value) return;
      const formData = new FormData();
      formData.append('transaction_id', txId);
      formData.append('bill_file', result.value);
      formData.append('_token', window.csrfToken || csrfToken);

      const currentSlug = this.getCurrentSlug('cashier');
      const uploadUrl = `${this.getBaseUrl()}/${currentSlug}/bill/upload`;

      this.toast('Uploading bill...', 'info');

      fetch(uploadUrl, { method: 'POST', body: formData })
        .then(r => r.json())
        .then(d => {
          if (d.success) {
            this.toast('Bill uploaded! ✅', 'success');
            setTimeout(() => location.reload(), 800);
          } else {
            this.toast(d.message || 'Upload failed', 'error');
          }
        })
        .catch(() => this.toast('Network error uploading bill', 'error'));
    });
  },

  deleteBill(billId, txId) {
    Swal.fire({
      title: 'Delete Bill?',
      text: 'This will permanently remove the bill attachment.',
      icon: 'warning',
      background: '#0d1117',
      color: '#e6edf3',
      showCancelButton: true,
      confirmButtonText: 'Delete',
      confirmButtonColor: '#b91c1c',
      cancelButtonColor: '#30363d',
    }).then(result => {
      if (!result.isConfirmed) return;
      const currentSlug = this.getCurrentSlug('cashier');
      const deleteUrl = `${this.getBaseUrl()}/${currentSlug}/bill/${billId}`;

      fetch(deleteUrl, {
        method: 'DELETE',
        headers: { 'X-CSRF-TOKEN': window.csrfToken || csrfToken, 'Content-Type': 'application/json' }
      })
      .then(r => r.json())
      .then(d => {
        if (d.success) {
          this.toast('Bill deleted', 'success');
          setTimeout(() => location.reload(), 800);
        } else {
          this.toast(d.message || 'Failed', 'error');
        }
      });
    });
  },

  openCashierDrawer(idx) {
    const t = window._historyLogs[idx];
    if(!t) return;
    const color = t.type==='IN' ? '#16a34a' : '#ef4444';
    
    // Add edit form hidden by default
    this.openDrawer(`
      <h3 style="margin-bottom:1rem;">Transaction Details</h3>
      <div id="tx-view-${t.id}">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.8rem;">
          <div><div style="color:var(--text-muted); font-size:0.8rem;">Type</div><div style="font-weight:600;">${t.type}</div></div>
          <div><div style="color:var(--text-muted); font-size:0.8rem;">Amount</div><div style="font-weight:700; font-size:1.2rem; color:${color}">\u20b9${Number(t.amount).toLocaleString()}</div></div>
          <div><div style="color:var(--text-muted); font-size:0.8rem;">Date</div><div>${(t.date || t.created_at) ? this.formatDateIST(t.date || t.created_at) : 'N/A'}</div></div>
        </div>
        <div style="margin-top:1rem;"><div style="color:var(--text-muted); font-size:0.8rem;">Note</div><div>${t.note||'\u2014'}</div></div>
        ${t.reference ? '<div style="margin-top:0.5rem;"><div style="color:var(--text-muted); font-size:0.8rem;">Reference</div><div>'+t.reference+'</div></div>' : ''}
        
        <button class="btn btn-secondary mt-2" onclick="document.getElementById('tx-view-${t.id}').style.display='none'; document.getElementById('tx-edit-${t.id}').style.display='block';" style="width:100%; margin-bottom:10px;">Edit Transaction</button>
        <button class="btn btn-secondary" onclick="app.closeDrawer()" style="width:100%;">Close</button>
      </div>
      
      <div id="tx-edit-${t.id}" style="display:none;">
        <div class="form-group">
            <label>Amount</label>
            <input type="number" id="edit-tx-amount" value="${t.amount}" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid rgba(255,255,255,0.1); background:#161b22; color:#fff;" min="0.01" step="0.01">
        </div>
        <div class="form-group mt-1">
            <label>Note</label>
            <input type="text" id="edit-tx-note" value="${t.note || ''}" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid rgba(255,255,255,0.1); background:#161b22; color:#fff;">
        </div>
        <button class="btn mt-2" onclick="app.submitEditTransaction(${t.id})" style="width:100%; margin-bottom:10px;">Save Changes</button>
        <button class="btn btn-secondary" onclick="document.getElementById('tx-edit-${t.id}').style.display='none'; document.getElementById('tx-view-${t.id}').style.display='block';" style="width:100%;">Cancel</button>
      </div>
    `);
  },

  submitEditTransaction(id) {
    const allTxs = window.serverPageData?.transactions || [];
    const teamTxs = window.serverPageData?.teamTransactions || [];
    const t = allTxs.find(x => x.id == id) || teamTxs.find(x => x.id == id);
    const amount = document.getElementById('edit-tx-amount').value;
    const catEl = document.getElementById('edit-tx-category');
    const category = catEl ? catEl.value : (t?.category || 'general');
    const note = document.getElementById('edit-tx-note').value;

    const currentSlug = this.getCurrentSlug('cashier');
    const updateUrl = (currentSlug === 'admin' || currentSlug.startsWith('sub_admin') || currentSlug.startsWith('multi_user'))
      ? `${this.getBaseUrl()}/${currentSlug}/cashier/action/${id}`
      : `${this.getBaseUrl()}/${currentSlug}/action/${id}`;

    fetch(updateUrl, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken || csrfToken },
        body: JSON.stringify({ amount, category, note })
    }).then(r => r.json()).then(d => {
        if (d.success) {
            this.toast(d.message, 'success');
            setTimeout(() => location.reload(), 800);
        } else {
            this.toast(d.message || 'Error updating transaction', 'error');
        }
    }).catch(err => this.toast('Network error', 'error'));
  },

  openProductionDrawer(idx) {
    const l = window._historyLogs[idx];
    if(!l) return;
    const prods = (window.serverPageData && window.serverPageData.products) || [];
    const rmList = (window.serverPageData && window.serverPageData.rawMaterialsList) || [];
    const pName = prods.find(x=>x.id==l.outputProductId)?.name || rmList.find(x=>x.id==l.outputProductId)?.name || l.outputName || 'Unknown Product';
    this.openDrawer(`
      <h3 style="margin-bottom:1rem;">Production Details</h3>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.8rem;">
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Product</div><div style="font-weight:600;">${pName}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Grade</div><div>${l.outputGrade}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Total Quantity</div><div style="font-weight:700; font-size:1.2rem; color:var(--secondary);">${l.outputQty} kg</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Date</div><div>${this.formatDateIST(l.date)}</div></div>
        ${l.notes ? `
          <div><div style="color:var(--text-muted); font-size:0.8rem;">Notes</div><div style="font-weight:600;">${l.notes}</div></div>
        ` : ''}
      </div>
      <div style="margin-top:1.5rem; margin-bottom:1rem;">
        <div style="font-size:0.9rem; font-weight:600; color:var(--primary-light); margin-bottom:0.5rem; border-bottom:1px solid rgba(255,255,255,0.1); padding-bottom:4px;">Consumed Materials</div>
        <div style="display:flex; flex-direction:column; gap:8px;">
          ${(l.consumedInputs || []).map(i => {
            const p = rmList.find(x=>x.id==i.productId) || prods.find(x=>x.id==i.productId) || {};
            return `
              <div style="display:flex; justify-content:space-between; font-size:0.9rem; background:rgba(255,255,255,0.03); padding:8px 12px; border-radius:8px;">
                <span>${p.name || i.name || 'Material'} <span style="font-size:0.75rem; color:var(--text-muted);">(${i.grade})</span></span>
                <span style="font-weight:600; color:var(--danger);">${i.quantity} kg</span>
              </div>
            `;
          }).join('') || '<div class="text-muted text-center" style="font-size:0.8rem;">No ingredients recorded</div>'}
        </div>
      </div>
      <button class="btn btn-secondary" onclick="app.closeDrawer()" style="width:100%;">Close</button>
    `);
  },

  openSalesDrawer(idx) {
    const item = window._historyLogs[idx];
    if(!item) return;
    if(item._type === 'COMPANY') return this.openSalesCompanyDrawer(idx);
    if(item._type === 'TRANSPORT') return this.openSalesTransportDrawer(idx);
    
    const o = item;
    const comps = (window.serverPageData && window.serverPageData.companies) || [];
    const transps = (window.serverPageData && window.serverPageData.transportCompanies) || [];
    const prods = (window.serverPageData && window.serverPageData.products) || [];
    
    const comp = comps.find(c=>c.id==o.companyId) || o.company || {};
    const trans = transps.find(t=>t.id==o.transportId) || o.transporter || {};
    
    const prodRows = (o.items || o.products || []).map(p => {
      const prod = prods.find(x => x.id == p.productId);
      const typeStr = prod ? ` <span style="font-size:0.7rem; color:var(--text-muted);">(${prod.type})</span>` : '';
      return `<tr><td>${p.productName || 'Unknown'}${typeStr}</td><td>${p.grade}</td><td>${p.quantity} kg</td><td>\u20b9${(p.price||0).toLocaleString()}</td></tr>`;
    }).join('');
    
    const canCancel = o.status !== 'CANCELLED' && o.status !== 'CLOSED' && o.dispatchStatus !== 'DONE' && o.dispatchStatus !== 'PARTIAL';
    const canEdit = o.status === 'OPEN' && (o.dispatchStatus === 'PENDING' || o.dispatchStatus === 'UNASSIGNED' || !o.dispatchStatus);

    this.openDrawer(`
      <h3 style="margin-bottom:1rem;">Order #${String(o.id).toUpperCase()}</h3>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.8rem; margin-bottom:1rem;">
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Company</div><div style="font-weight:600;">${comp.name||'N/A'}</div></div>
        
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Transport</div><div>${trans.name||'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Dispatch</div><div><span class="badge ${o.dispatchStatus==='PENDING'?'badge-pending':'badge-done'}">${o.dispatchStatus||'PENDING'}</span></div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Date</div><div>${o.date ? this.formatDateIST(o.date) : 'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Total</div><div style="font-weight:700; font-size:1.2rem; color:var(--secondary);">\u20b9${(o.total||0).toLocaleString()}</div></div>
      </div>
      ${this.renderSalesNoteHtml(o.notes, 'Sales Note / Instructions', true)}
      <div class="table-container" style="margin-bottom:1rem;">
        <table style="font-size:0.85rem;">
          <thead><tr><th>Product</th><th>Grade</th><th>Qty</th><th>Price</th></tr></thead>
          <tbody>${prodRows || '<tr><td colspan="4" style="text-align:center;">No products</td></tr>'}</tbody>
        </table>
      </div>
      ${(canEdit || canCancel) ? `
        <div style="display:grid; grid-template-columns:${canEdit && canCancel ? '1fr 1fr' : '1fr'}; gap:8px; margin-bottom: 0.5rem;">
          ${canEdit ? `<a class="btn" href="/sales/action?edit=${o.id}" style="text-decoration:none; display:flex; align-items:center; justify-content:center; gap:6px; background:var(--warning); color:#000; font-weight:bold;">✏️ Edit Order</a>` : ''}
          ${canCancel ? `<button class="btn" onclick="app.cancelSalesOrder(${o.id})" style="display:flex; align-items:center; justify-content:center; gap:6px; background:var(--danger); color:#fff; font-weight:bold;">❌ Cancel Order</button>` : ''}
        </div>
      ` : ''}
      <a class="btn mt-1" href="/order/pdf/${o.id}" target="_blank" style="width:100%; text-decoration:none; display:flex; align-items:center; justify-content:center; gap:6px; background:var(--secondary); font-weight:bold; margin-bottom: 0.5rem;">📄 Download PDF</a>
      <button class="btn btn-secondary" onclick="app.closeDrawer()" style="width:100%;">Close</button>
    `);
  },

  cancelSalesOrder(id) {
    const token = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
    Swal.fire({
      title: 'Cancel Order?',
      text: `Are you sure you want to cancel Order #${id}?`,
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Yes, Cancel Order',
      cancelButtonText: 'No, Keep Order',
      confirmButtonColor: '#dc2626'
    }).then(result => {
      if (result.isConfirmed) {
        const currentSlug = this.getCurrentSlug('sales');
        const cancelUrl = `${this.getBaseUrl()}/${currentSlug}/order/${id}/cancel`;

        fetch(cancelUrl, {
          method: 'POST',
          headers: { 
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token 
          }
        })
        .then(r => r.json())
        .then(d => {
          if (d.success) {
            Swal.fire('Cancelled', d.message, 'success');
            setTimeout(() => location.reload(), 800);
          } else {
            Swal.fire('Error', d.message || 'Could not cancel order.', 'error');
          }
        })
        .catch(err => {
          Swal.fire('Error', 'Network error: ' + err.message, 'error');
        });
      }
    });
  },

  deleteSalesOrder(id) {
    const token = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
    const doDelete = () => {
      const currentSlug = this.getCurrentSlug('sales');
      const deleteUrl = `${this.getBaseUrl()}/${currentSlug}/order/${id}/delete`;

      fetch(deleteUrl, {
        method: 'POST',
        headers: { 
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': token,
          'Accept': 'application/json'
        },
        body: JSON.stringify({ _token: token, _method: 'DELETE' })
      })
      .then(r => r.json())
      .then(d => {
        if (d.success) {
          if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'success', title: 'Deleted', text: d.message, timer: 1500, showConfirmButton: false });
          } else {
            alert(d.message);
          }
          setTimeout(() => location.reload(), 800);
        } else {
          if (typeof Swal !== 'undefined') {
            Swal.fire('Error', d.message || 'Could not delete order.', 'error');
          } else {
            alert(d.message || 'Could not delete order.');
          }
        }
      })
      .catch(err => {
        if (typeof Swal !== 'undefined') {
          Swal.fire('Error', 'Network error: ' + err.message, 'error');
        } else {
          alert('Network error: ' + err.message);
        }
      });
    };

    if (typeof Swal !== 'undefined') {
      Swal.fire({
        title: 'Delete Order Completely?',
        text: `Are you sure you want to permanently delete Order #${id}? This will completely remove the order, its items, and any related dispatch data from both Sales and Dispatch!`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, Delete Order',
        cancelButtonText: 'No, Keep Order',
        confirmButtonColor: '#dc2626'
      }).then(result => {
        if (result.isConfirmed) {
          doDelete();
        }
      });
    } else {
      if (confirm(`Are you sure you want to permanently delete Order #${id}? This will completely remove the order from Sales and Dispatch!`)) {
        doDelete();
      }
    }
  },

  openSalesCompanyDrawer(idx) {
    const c = window._historyLogs[idx];
    if(!c) return;
    this.openDrawer(`
      <h3 style="margin-bottom:1rem;">Company Details</h3>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.8rem; margin-bottom:1rem;">
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Name</div><div style="font-weight:600;">${c.name}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">GST</div><div>${c.gst||'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Contact</div><div>${c.contact||'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Date</div><div>${c.date ? this.formatDateIST(c.date) : 'N/A'}</div></div>
      </div>
      ${c.address ? '<div style="margin-bottom:1rem;"><div style="color:var(--text-muted); font-size:0.8rem;">Address</div><div>'+c.address+'</div></div>' : ''}
      <button class="btn mt-1" onclick="app.editCompany(${c.id})" style="width:100%; display:flex; align-items:center; justify-content:center; gap:6px; background:var(--warning); color:#000; font-weight:bold; margin-bottom:0.5rem;">✏️ Edit Company</button>
      <button class="btn btn-secondary" onclick="app.closeDrawer()" style="width:100%;">Close</button>
    `);
  },

  editCompany(id) {
    this.closeDrawer();
    this.navigate('sales/action?editCompany='+id);
  },

  openSalesTransportDrawer(idx) {
    const t = window._historyLogs[idx];
    if(!t) return;
    this.openDrawer(`
      <h3 style="margin-bottom:1rem;">Transport Details</h3>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.8rem; margin-bottom:1rem;">
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Name</div><div style="font-weight:600;">${t.name}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">GST</div><div>${t.gst||'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Contact</div><div>${t.contact||'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Vehicles</div><div>${t.vehicles||'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Date</div><div>${t.date ? this.formatDateIST(t.date) : 'N/A'}</div></div>
      </div>
      <button class="btn btn-secondary" onclick="app.closeDrawer()" style="width:100%;">Close</button>
    `);
  },

  openDispatchDrawer(idx) {
    const d = window._historyLogs[idx];
    if(!d) return;

    
    const itemsHtml = (d.items && d.items.length > 0) ? `
      <div style="margin-bottom:1rem; background:rgba(0,0,0,0.2); border-radius:8px; padding:12px; border-left:3px solid var(--secondary);">
        <div style="color:var(--text-muted); font-size:0.75rem; text-transform:uppercase; margin-bottom:8px; font-weight:bold;">Items Dispatched in this Round</div>
        ${d.items.map(i => `
          <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid rgba(255,255,255,0.05); font-size:0.9rem;">
            <span>${i.productName || 'Unknown'} <span style="color:var(--text-muted); font-size:0.75rem;">(${i.grade}) (${i.productType || 'N/A'})</span></span>
            <span style="font-weight:bold; color:var(--secondary);">${i.quantity} kg</span>
          </div>
        `).join('')}
      </div>
    ` : '';

    this.openDrawer(`
      <h3 style="margin-bottom:1rem;">Dispatch Details</h3>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.8rem; margin-bottom:1rem;">
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Order</div><div style="font-weight:600;">#${String(d.orderId || '').toUpperCase()}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Date</div><div>${d.date ? this.formatDateIST(d.date) : 'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Company</div><div>${d.companyName||'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Transport</div><div>${d.transportName||'N/A'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Dispatched By</div><div>${d.dispatchedBy||'System'}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">Order Value</div><div style="font-weight:700; color:var(--secondary);">\u20b9${(d.orderTotal||0).toLocaleString()}</div></div>
        <div><div style="color:var(--text-muted); font-size:0.8rem;">LR Status</div><div>${d.lrImage ? '<span class="badge badge-done">UPLOADED</span>' : '<span class="badge badge-pending">PENDING</span>'}</div></div>
      </div>
      ${itemsHtml}
      ${d.lrImage ? `
        <div style="margin-bottom:1rem;">
          <div style="color:var(--text-muted); font-size:0.8rem; margin-bottom:0.5rem;">LR Copy</div>
          ${(d.lrIsPdf || String(d.lrImage).toLowerCase().includes('.pdf'))
            ? `<div onclick="app.viewLrCopy('${d.lrViewUrl || d.lrImage}', null, true)" style="width:100%; padding:18px; border-radius:10px; background:#fee2e2; border:1.5px solid #fca5a5; color:#b91c1c; text-align:center; cursor:pointer; font-weight:700;">📄 PDF LR Copy Attached — Click to View PDF</div>`
            : `<img src="${d.lrViewUrl || d.lrImage}" style="width:100%; border-radius:10px; max-height:200px; object-fit:contain; cursor:pointer;" onclick="app.viewImage(this.src)">`
          }
          <div id="late-lr-preview-container" style="display:flex; gap:8px; margin-top:8px;">
            <button class="btn btn-sm btn-media-camera" style="flex:1; font-size:0.8rem;" onclick="document.getElementById('late-lr-cam').click()">📷 Camera</button>
            <button class="btn btn-sm btn-media-gallery" style="flex:1; font-size:0.8rem;" onclick="document.getElementById('late-lr-input').click()">📁 Update LR</button>
          </div>
        </div>
      ` : `
        <div style="margin-bottom:1rem; padding:1.2rem; background:rgba(255,165,0,0.05); border:1px dashed rgba(255,165,0,0.3); border-radius:12px; text-align:center;">
          <div style="color:var(--warning); font-weight:600; font-size:0.9rem; margin-bottom:10px;">LR Copy Pending</div>
          <div id="late-lr-preview-container" style="display:flex; gap:8px;">
            <button class="btn btn-media-camera" style="flex:1;" onclick="document.getElementById('late-lr-cam').click()">📷 Camera</button>
            <button class="btn btn-media-gallery" style="flex:1;" onclick="document.getElementById('late-lr-input').click()">📁 Upload LR Now</button>
          </div>
        </div>
      `}
      <input type="file" id="late-lr-cam" accept="image/*" capture="environment" style="display:none;" onchange="app.handleLateLRUpload(event, ${d.id}, ${idx})">
      <input type="file" id="late-lr-input" accept="image/jpeg,image/jpg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf" style="display:none;" onchange="app.handleLateLRUpload(event, ${d.id}, ${idx})">
      <a href="/dispatch/pdf/${d.id}" target="_blank" class="btn mt-1 mb-1" style="width:100%; text-decoration:none; display:flex; align-items:center; justify-content:center; gap:8px;">
        📄 Download Dispatch PDF
      </a>
      <button class="btn btn-danger" onclick="app.revertDispatch(${d.id})" style="width:100%; margin-bottom:10px;">Revert Dispatch</button>
      <button class="btn btn-secondary" onclick="app.closeDrawer()" style="width:100%;">Close</button>
    `);
  },

  openEditDispatchModal(d, targetItemId = null) {
    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Updating dispatch is disabled.', 'error');
    }
    if (!d || !d.items || d.items.length === 0) {
      return this.toast('No dispatch items found to edit.', 'warning');
    }

    const token = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
    const currentSlug = this.getCurrentSlug('dispatch');
    const updateUrl = (currentSlug === 'admin' || currentSlug.startsWith('sub_admin') || currentSlug.startsWith('multi_user'))
      ? `${this.getBaseUrl()}/${currentSlug}/dispatch/update/${d.id}`
      : `${this.getBaseUrl()}/${currentSlug}/update/${d.id}`;

    const itemsHtml = d.items.map(item => {
      const currentQty = Number(item.dispatchedQty || 0);
      const remainingQty = Number(item.remainingQty || 0);
      const maxAllowed = Number((currentQty + remainingQty).toFixed(3));
      const itemId = item.id || item.dispatchItemId;
      const isTarget = targetItemId && (itemId == targetItemId);

      return `
        <div style="background: rgba(255,255,255,0.05); border: 1.5px solid ${isTarget ? 'var(--primary, #D88A00)' : 'rgba(255,255,255,0.12)'}; border-radius: 8px; padding: 12px; margin-bottom: 12px; text-align: left;">
          <div style="font-weight: 700; font-size: 0.95rem; color: #fff; margin-bottom: 6px;">
            ${item.formattedName || item.productName || 'Product'} ${item.grade && item.grade !== 'NONE' ? `<span style="color:var(--primary, #D88A00);">(${item.grade})</span>` : ''}
          </div>
          <div style="display: flex; gap: 8px; font-size: 0.78rem; margin-bottom: 10px; flex-wrap: wrap;">
            <span style="background: rgba(255,255,255,0.08); padding: 3px 8px; border-radius: 4px; color:#d1d5db;">Total Order: <strong>${item.totalQty} kg</strong></span>
            <span style="background: rgba(22,163,74,0.15); color: #4ade80; padding: 3px 8px; border-radius: 4px; border: 1px solid rgba(22,163,74,0.3);">This Round: <strong>${currentQty} kg</strong></span>
            <span style="background: rgba(239,68,68,0.15); color: #f87171; padding: 3px 8px; border-radius: 4px; border: 1px solid rgba(239,68,68,0.3);">Pending: <strong>${remainingQty} kg</strong></span>
          </div>
          <label style="font-size: 0.75rem; font-weight: 700; color: #d1d5db; text-transform: uppercase; display: block; margin-bottom: 4px;">
            New Dispatched Quantity (kg) *
          </label>
          <input type="number" 
                 id="edit-disp-qty-${itemId}" 
                 class="swal2-input edit-dispatch-item-input" 
                 data-dispatch-item-id="${itemId}"
                 data-max="${maxAllowed}"
                 data-current="${currentQty}"
                 value="${currentQty}" 
                 min="0.001" 
                 max="${maxAllowed}" 
                 step="any"
                 style="margin: 0; width: 100%; box-sizing: border-box; font-size: 1.05rem; font-weight: 700; color: #10b981; background: rgba(0,0,0,0.35); border: 1.5px solid #4b5563; border-radius: 6px; padding: 8px 12px;">
          <div style="font-size: 0.72rem; color: #9ca3af; margin-top: 4px;">
            Maximum allowed for this item: <strong style="color:#f3f4f6;">${maxAllowed} kg</strong>
          </div>
        </div>
      `;
    }).join('');

    Swal.fire({
      title: `<span style="font-size:1.15rem; font-weight:700;">✏️ Edit Dispatched Quantity</span>`,
      html: `
        <div style="font-size:0.85rem; color:var(--text-muted, #9ca3af); margin-bottom:12px; text-align:left;">
          Order <strong>#${String(d.orderId || '').toUpperCase()}</strong> — ${d.companyName || 'N/A'}
        </div>
        <div style="max-height: 50vh; overflow-y: auto; padding-right: 4px;">
          ${itemsHtml}
          <div style="text-align: left; margin-top: 8px;">
            <label style="font-size: 0.75rem; font-weight: 700; color: #d1d5db; text-transform: uppercase; display: block; margin-bottom: 4px;">
              Dispatch Notes (Optional)
            </label>
            <textarea id="edit-disp-notes" class="swal2-textarea" placeholder="Reason for quantity update..." style="margin: 0; width: 100%; box-sizing: border-box; height: 55px; font-size: 0.85rem; background: rgba(0,0,0,0.35); border: 1px solid #4b5563; border-radius: 6px; color: #fff; padding: 8px;">${d.dispatchNotes || d.notes || ''}</textarea>
          </div>
        </div>
      `,
      background: 'var(--card-bg, #1e293b)',
      color: 'var(--text-main, #ffffff)',
      showCancelButton: true,
      confirmButtonText: '💾 Save & Update Quantity',
      cancelButtonText: 'Cancel',
      confirmButtonColor: '#2563eb',
      cancelButtonColor: '#4b5563',
      focusConfirm: false,
      didOpen: () => {
        if (targetItemId) {
          const targetInput = document.getElementById(`edit-disp-qty-${targetItemId}`);
          if (targetInput) targetInput.focus();
        }
      },
      preConfirm: () => {
        const inputs = document.querySelectorAll('.edit-dispatch-item-input');
        const itemsPayload = [];
        for (const input of inputs) {
          const itemId = input.dataset.dispatchItemId;
          const val = parseFloat(input.value);
          const max = parseFloat(input.dataset.max);
          if (isNaN(val) || val <= 0) {
            Swal.showValidationMessage('Quantity must be a positive number greater than 0.');
            return false;
          }
          if (val > max + 0.0001) {
            Swal.showValidationMessage(`Quantity cannot exceed maximum allowed (${max} kg).`);
            return false;
          }
          itemsPayload.push({
            dispatch_item_id: itemId,
            quantity: val
          });
        }
        const notes = document.getElementById('edit-disp-notes')?.value || '';
        return { items: itemsPayload, notes };
      }
    }).then(result => {
      if (result.isConfirmed && result.value) {
        Swal.fire({
          title: 'Updating Quantities...',
          text: 'Restoring stock and applying updated dispatch...',
          allowOutsideClick: false,
          didOpen: () => Swal.showLoading()
        });

        fetch(updateUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token
          },
          body: JSON.stringify(result.value)
        })
        .then(r => r.json())
        .then(res => {
          if (res.success) {
            Swal.fire({
              title: 'Updated!',
              text: res.message || 'Dispatch quantity updated successfully!',
              icon: 'success',
              timer: 1200,
              showConfirmButton: false
            });
            setTimeout(() => location.reload(), 800);
          } else {
            Swal.fire({
              title: 'Update Failed',
              text: res.message || 'Could not update dispatch quantity.',
              icon: 'error'
            });
          }
        })
        .catch(err => {
          Swal.fire({
            title: 'Network Error',
            text: err.message || 'Could not communicate with the server.',
            icon: 'error'
          });
        });
      }
    });
  },

  revertDispatch(id) {
    if (window.isReadOnly) {
      return this.toast('You have View-Only permission. Reverting dispatch is disabled.', 'error');
    }
    const token = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
    Swal.fire({
      title: 'Revert Dispatch?',
      text: `Are you sure you want to revert Dispatch Log #${id}? This will restore stock, remove the dispatch record, and update order status.`,
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Yes, Revert Dispatch',
      cancelButtonText: 'Cancel',
      confirmButtonColor: '#dc2626'
    }).then(result => {
      if (result.isConfirmed) {
        const currentSlug = this.getCurrentSlug('dispatch');
        const revertUrl = (currentSlug === 'admin' || currentSlug.startsWith('sub_admin') || currentSlug.startsWith('multi_user'))
          ? `${this.getBaseUrl()}/${currentSlug}/dispatch/revert/${id}`
          : `${this.getBaseUrl()}/${currentSlug}/revert/${id}`;

        fetch(revertUrl, {
          method: 'POST',
          headers: { 
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token 
          }
        })
        .then(r => r.json())
        .then(d => {
          if (d.success) {
            Swal.fire('Reverted', d.message, 'success');
            setTimeout(() => location.reload(), 800);
          } else {
            Swal.fire('Error', d.message || 'Could not revert dispatch.', 'error');
          }
        })
        .catch(err => {
          Swal.fire('Error', 'Network error: ' + err.message, 'error');
        });
      }
    });
  },

  downloadLR(id) {
    if (!id) return;
    const currentSlug = this.getCurrentSlug('dispatch');
    const url = `${this.getBaseUrl()}/${currentSlug}/dispatch/download-lr/${id}`;
    window.location.href = url;
  },

  downloadOrderAllLR(orderId) {
    if (!orderId) return;
    const currentSlug = this.getCurrentSlug('dispatch');
    const url = `${this.getBaseUrl()}/${currentSlug}/dispatch/download-multiple-lr?order_id=${orderId}`;
    window.location.href = url;
  },

  updateLRSelection() {
    const checked = document.querySelectorAll('.lr-select-check:checked');
    const count = checked.length;
    const bar = document.getElementById('lr-batch-bar');
    const countEl = document.getElementById('lr-batch-count');
    
    if (countEl) {
      countEl.textContent = `${count} Selected`;
    }

    if (bar) {
      if (count > 0) {
        bar.style.display = 'flex';
      } else {
        bar.style.display = 'none';
      }
    }
  },

  toggleSelectAllLR() {
    const available = document.querySelectorAll('.lr-select-check[data-has-lr="1"]');
    if (available.length === 0) {
      return this.toast('No LR copies available on this page.', 'warning');
    }
    const allChecked = Array.from(available).every(cb => cb.checked);
    available.forEach(cb => {
      cb.checked = !allChecked;
    });
    this.updateLRSelection();
  },

  clearLRSelection() {
    document.querySelectorAll('.lr-select-check').forEach(cb => cb.checked = false);
    this.updateLRSelection();
  },

  downloadSelectedLRs(mode = 'zip') {
    const checked = Array.from(document.querySelectorAll('.lr-select-check:checked'));
    const ids = checked.map(cb => cb.dataset.id).filter(Boolean);

    if (ids.length === 0) {
      return this.toast('Please select at least 1 dispatch with LR copy.', 'warning');
    }

    const currentSlug = this.getCurrentSlug('dispatch');

    if (mode === 'zip' || ids.length === 1) {
      const url = `${this.getBaseUrl()}/${currentSlug}/dispatch/download-multiple-lr?ids=${ids.join(',')}`;
      this.toast(`Downloading ${ids.length} LR ${ids.length === 1 ? 'copy' : 'copies (ZIP)'}...`, 'info');
      window.location.href = url;
    } else {
      this.toast(`Downloading ${ids.length} LR copies individually...`, 'info');
      ids.forEach((id, index) => {
        setTimeout(() => {
          const iframe = document.createElement('iframe');
          iframe.style.display = 'none';
          iframe.src = `${this.getBaseUrl()}/${currentSlug}/dispatch/download-lr/${id}`;
          document.body.appendChild(iframe);
          setTimeout(() => iframe.remove(), 10000);
        }, index * 500);
      });
    }
  },

  viewLrCopy(src, downloadUrl = null, forcePdf = false, label = '') {
    if (!src) return;
    const rawStr = String(src);
    const isPdf = !!forcePdf
      || rawStr.startsWith('data:application/pdf;')
      || /\.pdf(\?|$)/i.test(rawStr);

    if (!isPdf) {
      return this.viewImage(src, downloadUrl, true);
    }

    let viewSrc = rawStr;
    let dlSrc = downloadUrl || rawStr;
    let tempBlobUrl = null;
    if (rawStr.startsWith('data:application/pdf;base64,')) {
      try {
        const b64 = rawStr.slice('data:application/pdf;base64,'.length);
        const bin = window.atob(b64);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) {
          bytes[i] = bin.charCodeAt(i);
        }
        const blob = new Blob([bytes], { type: 'application/pdf' });
        tempBlobUrl = URL.createObjectURL(blob);
        viewSrc = tempBlobUrl;
        if (!downloadUrl || downloadUrl === rawStr) {
          dlSrc = tempBlobUrl;
        }
      } catch (e) {}
    }

    const dlAttr = (label && label.toLowerCase().endsWith('.pdf')) ? `download="${label.replace(/"/g, '')}"` : 'download';
    const titleText = label ? `📄 ${label}` : '📄 LR Copy (PDF)';
    const loaderId = 'lr-pdf-loader-' + Math.floor(Math.random() * 10000);
    const htmlContent = `
      <div style="position:relative; width:100%; height:540px; background:#161b22; border-radius:8px; overflow:hidden;">
        <div id="${loaderId}" style="position:absolute; inset:0; display:flex; flex-direction:column; justify-content:center; align-items:center; background:#161b22; z-index:10;">
          <div style="width:36px; height:36px; border:3px solid #f59e0b; border-top-color:transparent; border-radius:50%; animation:spin 0.8s linear infinite;"></div>
          <div style="margin-top:12px; font-size:0.85rem; color:#94a3b8; font-weight:500;">Loading PDF preview...</div>
        </div>
        <iframe src="${viewSrc}" onload="const el=document.getElementById('${loaderId}'); if(el) el.style.display='none';" style="width:100%; height:540px; border:none; border-radius:8px; background:#fff;"></iframe>
      </div>
      <div style="display:flex; justify-content:center; align-items:center; gap:12px; margin-top:14px; padding-top:10px; border-top:1px solid #30363d; flex-wrap:wrap;">
        <a href="${dlSrc}" ${dlAttr} class="btn btn-sm" style="display:inline-flex; align-items:center; gap:6px; background:#059669; color:#ffffff !important; font-weight:600; padding:7px 16px; border-radius:6px; text-decoration:none; font-size:0.85rem;">
          📥 Download PDF
        </a>
        <a href="${viewSrc}" target="_blank" rel="noopener noreferrer" class="btn btn-sm" style="display:inline-flex; align-items:center; gap:6px; background:#2563eb; color:#ffffff !important; font-weight:600; padding:7px 16px; border-radius:6px; text-decoration:none; font-size:0.85rem;">
          🔗 Open in New Tab
        </a>
      </div>
    `;

    if (window.Swal) {
      Swal.fire({
        title: titleText,
        html: htmlContent,
        width: '760px',
        showCloseButton: true,
        showConfirmButton: false,
        background: '#161b22',
        color: '#e6edf3',
        padding: '1.2rem',
        didDestroy: () => {
          if (tempBlobUrl) {
            try { URL.revokeObjectURL(tempBlobUrl); } catch (e) {}
          }
        }
      });
    } else {
      this.openModal(htmlContent);
    }
  },

  viewImage(src, downloadUrl = null, skipPdfCheck = false) {
    if (!skipPdfCheck && src) {
      const rawStr = String(src);
      if (rawStr.startsWith('data:application/pdf;') || /\.pdf(\?|$)/i.test(rawStr)) {
        return this.viewLrCopy(src, downloadUrl, true);
      }
    }
    const dlTarget = downloadUrl || src;
    this.openModal(`
      <div style="text-align:center; position:relative; display:flex; flex-direction:column; align-items:center; gap:12px;">
        <img src="${src}" style="width:100%; max-height:75vh; object-fit:contain; border-radius:12px; background:rgba(0,0,0,0.3);">
        <div style="display:flex; justify-content:center; gap:8px;">
          <a href="${dlTarget}" download class="btn btn-sm" style="background:#059669; color:#fff !important; text-decoration:none; padding:0.4rem 1.2rem; font-size:0.85rem; display:inline-flex; align-items:center; gap:6px; font-weight:600; border-radius:6px;">
            📥 Download Image
          </a>
        </div>
      </div>
    `);
  },

  registerServiceWorker() {
    if ('serviceWorker' in navigator && 'PushManager' in window) {
      let swUrl = '/sw.js';
      const metaBase = document.querySelector('meta[name="base-url"]');
      if (metaBase && metaBase.content) {
          let base = metaBase.content;
          if (base.endsWith('/')) base = base.slice(0, -1);
          swUrl = base + swUrl;
      }
      return navigator.serviceWorker.register(swUrl)
        .then(swReg => {
          this.swRegistration = swReg;
          return swReg;
        })
        .catch(error => {
          return null;
        });
    }
    return Promise.resolve(null);
  },

  urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - base64String.length % 4) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
      outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
  },

  async subscribeUser() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
      return null;
    }
    
    if (!this.swRegistration) {
      this.swRegistration = await this.registerServiceWorker();
    }

    if (!this.swRegistration || !this.swRegistration.pushManager) {
      return null;
    }
    
    const publicKey = 'BGdLKYW9TRF_uXoOfrbyNhJXUEG139KLYS1DK4uWqDdD6Psrkg3_Zn-9ix52gRtHbNg46TQHnMZjQRxmSQ22sxI';
    const applicationServerKey = this.urlBase64ToUint8Array(publicKey);
    
    try {
      const subscription = await this.swRegistration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: applicationServerKey
      });
      
      fetch('/notifications/subscribe', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken || csrfToken },
        body: JSON.stringify(subscription)
      }).catch(e => {});
      
      return subscription;
    } catch (err) {
      return null;
    }
  },

  async requestNotificationPermission() {
    console.log('Requesting notification permission...');
    if (!('Notification' in window)) {
      console.error('Notifications not supported in this browser.');
      return null;
    }

    const permission = await Notification.requestPermission();
    console.log('Permission status:', permission);
    if (permission === 'granted') {
      return await this.subscribeUser();
    }
    return null;
  }
};

// Global JS Helper for Number Formatting
window.number_format = function(value, decimals = 2) {
  const num = parseFloat(value) || 0;
  return num.toLocaleString(undefined, {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals
  });
};

// Global Asynchronous Non-blocking PDF Download Helper
window.downloadPdfAsync = async function(url, data = {}, btnElement = null) {
  let originalHtml = '';
  if (btnElement) {
    originalHtml = btnElement.innerHTML;
    btnElement.disabled = true;
    btnElement.style.opacity = '0.75';
    btnElement.style.cursor = 'not-allowed';
    btnElement.innerHTML = `<svg class="spin" style="width:16px;height:16px;margin-right:6px;vertical-align:middle;display:inline-block;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v4m0 12v4M4.93 4.93l2.83 2.83m8.48 8.48l2.83 2.83M2 12h4m12 0h4M4.93 19.07l2.83-2.83m8.48-8.48l2.83-2.83"/></svg> Generating PDF...`;
  }

  try {
    const isPost = Object.keys(data).length > 0;
    const options = {
      method: isPost ? 'POST' : 'GET',
      headers: {
        'X-CSRF-TOKEN': window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '',
      }
    };

    if (isPost) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(data);
    }

    let response = await fetch(url, options);

    // If server rejects POST with 405 Method Not Allowed, fallback to GET with query parameters
    if (response.status === 405 && isPost) {
      try {
        const getUrl = new URL(url, window.location.origin);
        Object.keys(data).forEach(k => {
          if (data[k] !== undefined && data[k] !== null && data[k] !== '') {
            getUrl.searchParams.set(k, data[k]);
          }
        });
        response = await fetch(getUrl.toString(), {
          method: 'GET',
          headers: {
            'X-CSRF-TOKEN': window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '',
          }
        });
      } catch (fallbackErr) {
        console.warn('Fallback GET failed:', fallbackErr);
      }
    }

    if (!response.ok) {
      if (response.status === 403) {
        throw new Error('You do not have permission to export or view this PDF report.');
      } else if (response.status === 404) {
        throw new Error('The requested PDF report or order record was not found.');
      }
      throw new Error(`PDF generation failed with status ${response.status}`);
    }

    const disposition = response.headers.get('Content-Disposition');
    let filename = 'PPF_REPORT.pdf';
    if (disposition && disposition.includes('filename=')) {
      const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
      if (match && match[1]) {
        filename = match[1].replace(/['"]/g, '');
      }
    }

    const blob = await response.blob();
    const downloadUrl = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.style.display = 'none';
    a.href = downloadUrl;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    window.URL.revokeObjectURL(downloadUrl);
    document.body.removeChild(a);

    if (window.Swal) {
      const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000
      });
      Toast.fire({ icon: 'success', title: 'PDF downloaded successfully!' });
    }
  } catch (err) {
    console.error('PDF Export Error:', err);
    // If fetch failed due to network / CORS / large response stream, provide direct browser download fallback
    if (url && (err.name === 'TypeError' || err.message?.includes('fetch') || err.message?.includes('network') || err.message?.includes('Failed to fetch'))) {
      console.warn('downloadPdfAsync fetch failed, falling back to direct location download:', url);
      window.location.href = url;
      return;
    }
    if (window.Swal) {
      Swal.fire({ icon: 'error', title: 'PDF Export Failed', text: err.message || 'Could not generate PDF.' });
    } else {
      alert('Failed to generate PDF: ' + err.message);
    }
  } finally {
    if (btnElement) {
      btnElement.disabled = false;
      btnElement.style.opacity = '1';
      btnElement.style.cursor = 'pointer';
      btnElement.innerHTML = originalHtml;
    }
  }
};

window.app = app;

// Global Page Navigation Loader Overlay
window.showPageLoader = function() {
  let loader = document.getElementById('global-page-loader');
  const isDark = document.documentElement.classList.contains('dark-mode');
  
  const overlayBg = isDark ? 'rgba(2, 6, 23, 0.65)' : 'rgba(43, 36, 28, 0.25)';
  const boxBg = isDark ? '#0F172A' : '#FFF8EA';
  const boxBorder = isDark ? '1.5px solid #F4B400' : '1.5px solid #DDCFAF';
  const textColor = isDark ? '#FFFFFF' : '#2B241C';
  const shadow = isDark ? '0 12px 32px rgba(0,0,0,0.6)' : '0 12px 32px rgba(216, 138, 0, 0.18)';

  if (!loader) {
    loader = document.createElement('div');
    loader.id = 'global-page-loader';
    loader.style.cssText = `position:fixed;top:0;left:0;right:0;bottom:0;background:${overlayBg};backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);z-index:99999;display:flex;flex-direction:column;align-items:center;justify-content:center;font-family:inherit;transition:opacity 0.2s ease;`;
    loader.innerHTML = `
      <div id="global-page-loader-box" style="background:${boxBg}; border:${boxBorder}; padding:18px 30px; border-radius:14px; display:flex; align-items:center; gap:14px; box-shadow:${shadow};">
        <svg class="spin" style="width:26px;height:26px;color:#F4B400;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 2v4m0 12v4M4.93 4.93l2.83 2.83m8.48 8.48l2.83 2.83M2 12h4m12 0h4M4.93 19.07l2.83-2.83m8.48-8.48l2.83-2.83"/></svg>
        <span id="global-page-loader-text" style="font-weight:700; font-size:1rem; color:${textColor}; text-transform:uppercase; letter-spacing:0.5px;">Loading...</span>
      </div>
    `;
    document.body.appendChild(loader);
  } else {
    loader.style.background = overlayBg;
    const box = document.getElementById('global-page-loader-box');
    const text = document.getElementById('global-page-loader-text');
    if (box) {
      box.style.background = boxBg;
      box.style.border = boxBorder;
      box.style.boxShadow = shadow;
    }
    if (text) {
      text.style.color = textColor;
    }
    loader.style.display = 'flex';
  }
};

window.hidePageLoader = function() {
  const loader = document.getElementById('global-page-loader');
  if (loader) {
    loader.style.display = 'none';
  }
};

document.addEventListener('click', (e) => {
  const link = e.target.closest('a[href]');
  if (!link) return;
  const href = link.getAttribute('href');
  const lowerHref = (href || '').toLowerCase();

  if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('blob:') || href.startsWith('data:')) return;
  if (link.getAttribute('target') === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-loader')) return;
  if (lowerHref.includes('pdf') || lowerHref.includes('download') || lowerHref.includes('export')) return;

  try {
    const targetUrl = new URL(link.href, window.location.href);
    if (targetUrl.origin === window.location.origin && targetUrl.pathname !== window.location.pathname) {
      window.showPageLoader();
    }
  } catch(err) {}
});

document.addEventListener('submit', (e) => {
  if (e.defaultPrevented) return;
  const form = e.target;
  const action = (form?.getAttribute('action') || '').toLowerCase();
  if (action.includes('pdf') || action.includes('download') || action.includes('export')) return;
  if (form && form.style.display !== 'none' && !form.hasAttribute('data-ajax') && !form.hasAttribute('data-no-loader') && form.id !== 'login-form') {
    window.showPageLoader();
  }
});

window.addEventListener('pageshow', () => {
  window.hidePageLoader();
});

// Global convenience: open calendar picker directly when clicking date inputs
document.addEventListener('click', (e) => {
  if (e.target && e.target.tagName === 'INPUT' && (e.target.type === 'date' || e.target.type === 'month' || e.target.type === 'datetime-local')) {
    if (typeof e.target.showPicker === 'function') {
      try {
        e.target.showPicker();
      } catch (err) {}
    }
  }
});

window.onload = () => {
  setTimeout(() => app.init(), 10);
};

window.app = app;
