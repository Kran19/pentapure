@extends('layouts.admin')

@section('content')
@php
  $curSearch = $filters['search'] ?? '';
  $curStatus = strtolower((string) ($filters['status'] ?? ''));
  $insCat = $catBySlug->get(\App\Models\VaultDocument::VAULT_INSURANCE);
  $certCat = $catBySlug->get(\App\Models\VaultDocument::VAULT_CERTIFICATES);
  $otherCat = $catBySlug->get(\App\Models\VaultDocument::VAULT_OTHER);
  $hasActiveFilter = $curSearch !== '' || $curStatus !== '';
@endphp

<script>
  window.csrfToken = '{{ csrf_token() }}';
  window.vaultBaseUrl = '{{ url($vaultBasePath) }}';
  if (window.location.protocol === 'https:' && window.vaultBaseUrl.startsWith('http://')) {
    window.vaultBaseUrl = 'https://' + window.vaultBaseUrl.slice(7);
  }
  window.isReadOnly = true;
  window.vaultTodayIso = '{{ \App\Models\VaultDocument::todayIst()->toDateString() }}';
  window.vaultTodayPretty = '{{ \App\Models\VaultDocument::todayIst()->format("d M Y") }}';
  window.vaultActiveCategoryId = null;
</script>

<style>
/* ==========================================================================
   Admin 1-Page Vault Management — Clean Responsive + Light/Dark Theme CSS
   ========================================================================== */
.vm-page,
.cv-modal-backdrop {
  --cv-yellow: #F4B400;
  --cv-yellow-hover: #E0A300;
  --cv-yellow-light: #FFF8E1;
  --cv-yellow-border: #F3DC9B;
  --cv-yellow-ink: #141414;
  --cv-surface: #FFFFFF;
  --cv-surface-subtle: #FAF9F6;
  --cv-surface-muted: #F4F2EC;
  --cv-border: #E8E4DA;
  --cv-border-soft: #F2EFE7;
  --cv-border-strong: #DCD7CA;
  --cv-text: #141414;
  --cv-text-secondary: #4B5563;
  --cv-text-muted: #6B7280;
  --cv-red: #DC2626;
  --cv-red-dark: #B91C1C;
  --cv-red-bg: #FEF2F2;
  --cv-red-hover: #FEE2E2;
  --cv-red-border: #FCA5A5;
  --cv-red-sub: #991B1B;
  --cv-amber: #B45309;
  --cv-amber-bg: #FFFBEB;
  --cv-amber-pill: #FEF3C7;
  --cv-amber-border: #FCD34D;
  --cv-green: #15803D;
  --cv-green-bg: #DCFCE7;
}

/* Native Dark Mode Support matching Admin Panel */
html.dark-mode .vm-page,
html.dark-mode .cv-modal-backdrop {
  --cv-surface: #1E293B;
  --cv-surface-subtle: #162032;
  --cv-surface-muted: #0F172A;
  --cv-border: #334155;
  --cv-border-soft: #263449;
  --cv-border-strong: #475569;
  --cv-text: #F8FAFC;
  --cv-text-secondary: #CBD5E1;
  --cv-text-muted: #94A3B8;
  --cv-yellow-light: rgba(244, 180, 0, 0.14);
  --cv-yellow-border: rgba(244, 180, 0, 0.35);
  --cv-red-bg: rgba(220, 38, 38, 0.14);
  --cv-red-hover: rgba(220, 38, 38, 0.22);
  --cv-red-border: rgba(248, 113, 113, 0.55);
  --cv-red-sub: #FCA5A5;
  --cv-amber-bg: rgba(245, 158, 11, 0.12);
  --cv-amber-pill: rgba(245, 158, 11, 0.2);
  --cv-amber-border: rgba(251, 191, 36, 0.45);
  --cv-amber: #FBBF24;
  --cv-green: #4ADE80;
  --cv-green-bg: rgba(34, 197, 94, 0.16);
}

/* Full-panel uppercase matching Pentapure Vault Hub */
.vm-page,
.vm-page *,
.cv-modal-backdrop,
.cv-modal-backdrop * {
  text-transform: uppercase !important;
  box-sizing: border-box;
}
.vm-page input[type="email"],
.vm-page input[type="password"],
.vm-page [data-no-uppercase],
.cv-modal-backdrop input[type="email"],
.cv-modal-backdrop input[type="password"],
.cv-modal-backdrop [data-no-uppercase] {
  text-transform: none !important;
}
.vm-page input::placeholder,
.vm-page textarea::placeholder,
.cv-modal-backdrop input::placeholder,
.cv-modal-backdrop textarea::placeholder {
  text-transform: uppercase !important;
  color: var(--cv-text-muted) !important;
  -webkit-text-fill-color: var(--cv-text-muted) !important;
  opacity: 0.9;
}
.vm-page input,
.vm-page select,
.vm-page textarea,
.cv-modal-backdrop input,
.cv-modal-backdrop select,
.cv-modal-backdrop textarea {
  color: var(--cv-text) !important;
  -webkit-text-fill-color: var(--cv-text) !important;
}

/* Keep crisp uppercase ONLY for micro-labels and table column headers */
.vm-kpi-label,
.vm-jump-label,
.vm-table thead th,
.vm-meta-lbl,
.vm-versions-heading,
.vm-mobile-lbl {
  text-transform: uppercase !important;
}

.vm-page {
  padding: 1.2rem 1.35rem 2.75rem;
  max-width: none;
  width: 100%;
  margin: 0;
  box-sizing: border-box;
  color: var(--cv-text);
}
.vm-page button:not(.vm-icon-btn),
.cv-modal-backdrop button {
  width: auto !important;
}

/* ==========================================================================
   Page Header
   ========================================================================== */
.vm-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 14px;
  margin-bottom: 1.15rem;
}
.vm-header-left {
  flex: 1 1 360px;
  min-width: 0;
}
.vm-title {
  margin: 0;
  font-size: 1.55rem;
  font-weight: 800;
  color: var(--cv-text) !important;
  letter-spacing: -0.02em;
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  line-height: 1.2;
}
.vm-subtitle {
  margin: 5px 0 0;
  font-size: 0.88rem;
  color: var(--cv-text-muted) !important;
  font-weight: 500;
  line-height: 1.45;
}
.vm-header-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  flex-shrink: 0;
}

/* ==========================================================================
   KPI Summary Cards
   ========================================================================== */
.vm-kpi-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 1.15rem;
}
.vm-kpi-card {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 12px;
  background: var(--cv-surface);
  border: 1.5px solid var(--cv-border);
  border-radius: 13px;
  padding: 14px 16px;
  text-decoration: none;
  color: var(--cv-text);
  box-shadow: 0 2px 6px rgba(17, 17, 17, 0.04);
  transition: transform 0.14s ease, border-color 0.14s ease, box-shadow 0.14s ease;
}
.vm-kpi-card:hover {
  transform: translateY(-2px);
  border-color: var(--cv-yellow);
  box-shadow: 0 8px 20px rgba(17, 17, 17, 0.08);
}
.vm-kpi-card.is-expired-alert {
  background: var(--cv-red-bg);
  border: 1.5px solid var(--cv-red-border);
  border-left: 5px solid var(--cv-red);
}
.vm-kpi-card.is-expired-alert:hover {
  border-color: var(--cv-red);
  box-shadow: 0 8px 20px rgba(220, 38, 38, 0.18);
}
.vm-kpi-card.is-expiring-alert {
  background: var(--cv-amber-bg);
  border: 1.5px solid var(--cv-amber-border);
  border-left: 5px solid #F59E0B;
}
.vm-kpi-label {
  font-size: 0.72rem;
  font-weight: 800;
  color: var(--cv-text-muted) !important;
  letter-spacing: 0.05em;
}
.vm-kpi-card.is-expired-alert .vm-kpi-label {
  color: var(--cv-red-sub) !important;
}
.vm-kpi-val-row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
  flex-wrap: wrap;
}
.vm-kpi-val {
  font-size: 1.8rem;
  font-weight: 800;
  line-height: 1;
  color: var(--cv-text) !important;
}
.vm-kpi-val.is-red { color: #DC2626 !important; }
html.dark-mode .vm-kpi-val.is-red { color: #F87171 !important; }
.vm-kpi-val.is-amber { color: #D97706 !important; }
html.dark-mode .vm-kpi-val.is-amber { color: #FBBF24 !important; }
.vm-kpi-val.is-green { color: var(--cv-green) !important; }

.vm-kpi-pill {
  font-size: 0.7rem;
  font-weight: 700;
  padding: 3px 9px;
  border-radius: 999px;
  white-space: nowrap;
  background: var(--cv-surface-muted);
  color: var(--cv-text-secondary) !important;
}
.vm-kpi-pill.is-red-solid {
  background: #DC2626;
  color: #FFFFFF !important;
}
.vm-kpi-pill.is-amber-soft {
  background: var(--cv-amber-pill);
  color: var(--cv-amber) !important;
}
.vm-kpi-pill.is-green-soft {
  background: var(--cv-green-bg);
  color: var(--cv-green) !important;
}

/* ==========================================================================
   Toolbar: Search + Status Filters + Section Jump Strip
   ========================================================================== */
.vm-toolbar-card {
  background: var(--cv-surface);
  border: 1.5px solid var(--cv-border);
  border-radius: 13px;
  padding: 14px 16px;
  margin-bottom: 1.2rem;
  display: flex;
  flex-direction: column;
  gap: 11px;
  box-shadow: 0 2px 6px rgba(17, 17, 17, 0.04);
}
.vm-search-row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.vm-search-form {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: 1 1 320px;
  min-width: 0;
}
.vm-search-input-wrap {
  position: relative;
  flex: 1;
  min-width: 0;
}
.vm-search-input-wrap svg {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--cv-text-muted);
  pointer-events: none;
}
.vm-page .vm-search-input {
  width: 100% !important;
  height: 40px !important;
  padding: 0 14px 0 36px !important;
  border: 1.5px solid var(--cv-border-strong) !important;
  border-radius: 9px !important;
  background: var(--cv-surface-subtle) !important;
  color: var(--cv-text) !important;
  font-size: 0.88rem !important;
  font-weight: 500 !important;
  outline: none;
}
.vm-page .vm-search-input::placeholder {
  color: var(--cv-text-muted) !important;
  opacity: 0.9;
}
.vm-page .vm-search-input:focus {
  border-color: var(--cv-yellow) !important;
  background: var(--cv-surface) !important;
  box-shadow: 0 0 0 3px rgba(244, 180, 0, 0.2);
}

.vm-status-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
}
.vm-status-pills {
  display: flex;
  align-items: center;
  gap: 7px;
  flex-wrap: wrap;
}
.vm-pill-link {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 6px 12px;
  border-radius: 999px;
  border: 1.5px solid var(--cv-border-strong);
  background: var(--cv-surface);
  color: var(--cv-text-secondary) !important;
  font-size: 0.78rem;
  font-weight: 700;
  text-decoration: none;
  transition: all 0.14s ease;
  white-space: nowrap;
}
.vm-pill-link:hover {
  border-color: var(--cv-yellow);
  background: var(--cv-yellow-light);
  color: var(--cv-text) !important;
}
.vm-pill-link.active {
  background: var(--cv-yellow);
  border-color: #D99B00;
  color: #141414 !important;
}
.vm-pill-link.is-expired-pill {
  border-color: var(--cv-red-border);
  background: var(--cv-red-bg);
  color: var(--cv-red-sub) !important;
}
.vm-pill-link.is-expired-pill:hover,
.vm-pill-link.is-expired-pill.active {
  background: #DC2626;
  border-color: #B91C1C;
  color: #FFFFFF !important;
}

.vm-jump-bar {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  padding-top: 10px;
  border-top: 1px solid var(--cv-border-soft);
}
.vm-jump-label {
  font-size: 0.7rem;
  font-weight: 800;
  color: var(--cv-text-muted) !important;
  letter-spacing: 0.05em;
  margin-right: 2px;
}
.vm-jump-chips {
  display: flex;
  align-items: center;
  gap: 7px;
  flex-wrap: wrap;
  flex: 1;
}
.vm-jump-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 10px;
  border-radius: 8px;
  background: var(--cv-surface-subtle);
  border: 1px solid var(--cv-border);
  color: var(--cv-text) !important;
  font-size: 0.78rem;
  font-weight: 700;
  text-decoration: none;
  transition: all 0.14s ease;
  white-space: nowrap;
}
.vm-jump-chip:hover {
  background: var(--cv-yellow-light);
  border-color: var(--cv-yellow);
}
.vm-jump-count {
  background: var(--cv-surface-muted);
  color: var(--cv-text) !important;
  font-size: 0.7rem;
  font-weight: 800;
  padding: 1px 6px;
  border-radius: 999px;
}
.vm-jump-exp {
  background: #DC2626;
  color: #FFFFFF !important;
  font-size: 0.68rem;
  font-weight: 800;
  padding: 1px 7px;
  border-radius: 999px;
}

/* ==========================================================================
   Urgent Expired & Expiring Reminders Card
   ========================================================================== */
.vm-urgent-card {
  background: var(--cv-surface);
  border: 1.5px solid var(--cv-red-border);
  border-radius: 13px;
  overflow: hidden;
  margin-bottom: 1.3rem;
  box-shadow: 0 4px 14px rgba(220, 38, 38, 0.08);
}
.vm-urgent-card.amber-only {
  border-color: var(--cv-amber-border);
  box-shadow: 0 4px 14px rgba(245, 158, 11, 0.08);
}
.vm-urgent-head {
  background: linear-gradient(90deg, #DC2626 0%, #B91C1C 100%);
  padding: 11px 16px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}
.vm-urgent-head,
.vm-urgent-head * {
  color: #FFFFFF !important;
}
.vm-urgent-card.amber-only .vm-urgent-head {
  background: linear-gradient(90deg, #F59E0B 0%, #D97706 100%);
}
.vm-urgent-card.amber-only .vm-urgent-head,
.vm-urgent-card.amber-only .vm-urgent-head * {
  color: #141414 !important;
}
.vm-urgent-title {
  font-size: 0.9rem;
  font-weight: 800;
  display: flex;
  align-items: center;
  gap: 8px;
}
.vm-urgent-note {
  font-size: 0.77rem;
  font-weight: 600;
  opacity: 0.95;
}
.vm-urgent-row {
  display: grid;
  grid-template-columns: minmax(200px, 1.5fr) minmax(130px, 1fr) minmax(140px, 1fr) auto auto;
  align-items: center;
  gap: 12px;
  padding: 12px 16px;
  border-bottom: 1px solid var(--cv-border-soft);
}
.vm-urgent-row:last-child {
  border-bottom: none;
}
.vm-urgent-row.is-expired {
  background: var(--cv-red-bg);
  border-left: 4px solid #DC2626;
}
.vm-urgent-row.is-expiring {
  background: var(--cv-amber-bg);
  border-left: 4px solid #F59E0B;
}
.vm-urgent-doc-name {
  font-weight: 800;
  font-size: 0.9rem;
  color: var(--cv-text) !important;
  cursor: pointer;
  background: none !important;
  border: none !important;
  padding: 0 !important;
  text-align: left;
  line-height: 1.3;
}
.vm-urgent-row.is-expired .vm-urgent-doc-name {
  color: #B91C1C !important;
}
html.dark-mode .vm-urgent-row.is-expired .vm-urgent-doc-name {
  color: #FCA5A5 !important;
}
.vm-urgent-doc-name:hover {
  text-decoration: underline;
}
.vm-urgent-cat {
  font-size: 0.74rem;
  margin-top: 2px;
  font-weight: 600;
  color: var(--cv-amber) !important;
}
.vm-urgent-row.is-expired .vm-urgent-cat {
  color: var(--cv-red-sub) !important;
}
.vm-urgent-issuer {
  font-size: 0.83rem;
  color: var(--cv-text-secondary) !important;
  font-weight: 600;
}
.vm-urgent-expiry {
  font-size: 0.83rem;
  font-weight: 700;
  color: var(--cv-amber) !important;
  white-space: nowrap;
}
.vm-urgent-row.is-expired .vm-urgent-expiry {
  color: #DC2626 !important;
}
html.dark-mode .vm-urgent-row.is-expired .vm-urgent-expiry {
  color: #FCA5A5 !important;
}
.vm-urgent-actions {
  display: flex;
  gap: 6px;
  justify-content: flex-end;
  flex-wrap: nowrap;
}

/* ==========================================================================
   Category Section Cards
   ========================================================================== */
.vm-section-card {
  background: var(--cv-surface);
  border: 1.5px solid var(--cv-border);
  border-radius: 14px;
  overflow: hidden;
  margin-bottom: 1.35rem;
  box-shadow: 0 2px 8px rgba(17, 17, 17, 0.04);
  scroll-margin-top: 84px;
}
.vm-section-card.has-expired {
  border-color: var(--cv-red-border);
}
.vm-section-head {
  padding: 14px 16px;
  background: var(--cv-surface-subtle);
  border-bottom: 1px solid var(--cv-border);
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
}
.vm-section-head-left {
  display: flex;
  align-items: center;
  gap: 11px;
  flex-wrap: wrap;
  flex: 1 1 360px;
  min-width: 0;
}
.vm-section-title-group {
  display: flex;
  align-items: center;
  gap: 11px;
  min-width: 0;
}
.vm-section-icon {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 1.05rem;
  flex-shrink: 0;
}
.vm-section-title {
  margin: 0;
  font-size: 1.02rem;
  font-weight: 800;
  color: var(--cv-text) !important;
  line-height: 1.25;
}
.vm-section-desc {
  font-size: 0.79rem;
  color: var(--cv-text-muted) !important;
  margin-top: 2px;
  line-height: 1.35;
}
.vm-section-badges {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}
.vm-sec-count {
  font-size: 0.72rem;
  font-weight: 700;
  padding: 3px 9px;
  border-radius: 999px;
  background: var(--cv-surface-muted);
  color: var(--cv-text-secondary) !important;
}
.vm-sec-exp-badge {
  font-size: 0.72rem;
  font-weight: 800;
  padding: 3px 9px;
  border-radius: 999px;
  background: #DC2626;
  color: #FFFFFF !important;
}
.vm-sec-warn-badge {
  font-size: 0.72rem;
  font-weight: 800;
  padding: 3px 9px;
  border-radius: 999px;
  background: var(--cv-amber-pill);
  color: var(--cv-amber) !important;
  border: 1px solid var(--cv-amber-border);
}
.vm-section-head > .cv-btn {
  flex-shrink: 0;
}

/* Clean Empty Section Box */
.vm-empty-state {
  padding: 2.1rem 1.25rem;
  text-align: center;
  background: var(--cv-surface);
}
.vm-empty-icon {
  width: 42px;
  height: 42px;
  margin: 0 auto 8px;
  border-radius: 11px;
  background: var(--cv-surface-muted);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.2rem;
}
.vm-empty-title {
  font-size: 0.92rem;
  font-weight: 700;
  color: var(--cv-text) !important;
  margin-bottom: 3px;
}
.vm-empty-desc {
  font-size: 0.81rem;
  color: var(--cv-text-muted) !important;
  max-width: 440px;
  margin: 0 auto;
  line-height: 1.45;
}

/* ==========================================================================
   Desktop Section Table & Bold Red Expired Highlight
   ========================================================================== */
.vm-table-wrap {
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.vm-table {
  width: 100%;
  border-collapse: collapse;
  table-layout: auto;
  white-space: normal !important;
}
.vm-table thead th {
  text-align: left;
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.05em;
  color: var(--cv-text-muted) !important;
  padding: 11px 12px;
  background: var(--cv-surface);
  border-bottom: 1.5px solid var(--cv-border);
  white-space: normal;
}
.vm-table tbody tr.vm-doc-row td {
  padding: 12px 12px;
  border-bottom: 1px solid var(--cv-border-soft);
  vertical-align: middle;
  white-space: normal;
  background: var(--cv-surface);
  color: var(--cv-text);
}
.vm-table tbody tr.vm-doc-row:hover td {
  background: var(--cv-surface-subtle);
}

/* EXPIRED ROW — UNMISTAKABLE RED HIGHLIGHT */
.vm-table tbody tr.vm-row-expired td {
  background: var(--cv-red-bg) !important;
  border-bottom-color: var(--cv-red-border) !important;
}
.vm-table tbody tr.vm-row-expired td:first-child {
  box-shadow: inset 4px 0 0 #DC2626;
}
.vm-table tbody tr.vm-row-expired:hover td {
  background: var(--cv-red-hover) !important;
}
.vm-table tbody tr.vm-row-expiring td {
  background: var(--cv-amber-bg);
}
.vm-table tbody tr.vm-row-expiring td:first-child {
  box-shadow: inset 4px 0 0 #F59E0B;
}
.vm-table tbody tr.vm-row-stopped td {
  background: var(--cv-surface-subtle);
  opacity: 0.85;
}

.vm-mobile-lbl {
  display: none;
  font-size: 0.67rem;
  font-weight: 800;
  letter-spacing: 0.05em;
  color: var(--cv-text-muted) !important;
  margin-bottom: 2px;
}

.vm-trn-val {
  white-space: nowrap;
  font-size: 0.82rem;
  color: var(--cv-text-secondary) !important;
  font-weight: 500;
}
.vm-issuer-val {
  font-size: 0.84rem;
  color: var(--cv-text) !important;
  font-weight: 600;
}
.is-expired-sub {
  color: var(--cv-red-sub) !important;
  font-weight: 600;
}

.vm-doc-title-cell {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  flex-wrap: nowrap;
}
.vm-doc-title-meta {
  min-width: 0;
  flex: 1;
}
.vm-doc-title-line {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}
.vm-doc-icon {
  width: 28px;
  height: 28px;
  margin-top: 1px;
  border-radius: 7px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.vm-doc-icon.is-expired-icon { background: #DC2626; color: #FFFFFF !important; }
.vm-doc-icon.is-expired-icon svg { color: #FFFFFF !important; stroke: #FFFFFF !important; }
.vm-doc-icon.is-img-icon { background: var(--cv-yellow-light); color: #9A5B00 !important; }
.vm-doc-icon.is-pdf-icon { background: #FEE2E2; color: #DC2626 !important; }
html.dark-mode .vm-doc-icon.is-pdf-icon { background: rgba(220, 38, 38, 0.2); color: #FCA5A5 !important; }

.vm-doc-title-btn {
  background: none !important;
  border: none !important;
  padding: 0 !important;
  width: auto !important;
  text-align: left;
  font-size: 0.88rem;
  font-weight: 700;
  line-height: 1.35;
  color: var(--cv-text) !important;
  cursor: pointer;
}
.vm-doc-title-btn:hover {
  color: var(--cv-amber) !important;
  text-decoration: underline;
}
.vm-doc-title-btn.is-expired-title {
  color: #B91C1C !important;
  font-weight: 800 !important;
}
html.dark-mode .vm-doc-title-btn.is-expired-title {
  color: #FCA5A5 !important;
}
.vm-doc-ref {
  font-size: 0.74rem;
  color: var(--cv-text-muted) !important;
  margin-top: 2px;
}

.vm-date-issued {
  font-size: 0.79rem;
  color: var(--cv-text-secondary) !important;
  font-weight: 500;
  white-space: nowrap;
}
.vm-date-muted {
  font-size: 0.75rem;
  color: var(--cv-text-muted) !important;
  margin-top: 2px;
}
.vm-date-perm {
  font-size: 0.76rem;
  color: var(--cv-text-secondary) !important;
  margin-top: 2px;
  font-weight: 600;
}
.vm-date-expiry {
  font-size: 0.8rem;
  margin-top: 2px;
  white-space: nowrap;
  font-weight: 600;
  color: var(--cv-text-secondary) !important;
}
.vm-date-expiry.is-exp {
  font-weight: 800;
  color: #DC2626 !important;
}
html.dark-mode .vm-date-expiry.is-exp {
  color: #FCA5A5 !important;
}
.vm-date-expiry.is-warn {
  font-weight: 800;
  color: #DC2626 !important;
}
html.dark-mode .vm-date-expiry.is-warn {
  color: #FCA5A5 !important;
}
.vm-countdown-wrap {
  margin-top: 4px;
}
.vm-countdown-pill {
  display: inline-block;
  font-size: 0.69rem;
  font-weight: 800;
  padding: 2px 8px;
  border-radius: 999px;
  white-space: nowrap;
}
.vm-countdown-pill.is-exp {
  background: #FEE2E2;
  color: #B91C1C !important;
  border: 1px solid #FCA5A5;
}
html.dark-mode .vm-countdown-pill.is-exp {
  background: rgba(220, 38, 38, 0.25);
  color: #FECACA !important;
  border-color: rgba(248, 113, 113, 0.5);
}
.vm-countdown-pill.is-warn {
  background: var(--cv-amber-pill);
  color: #DC2626 !important;
  border: 1px solid var(--cv-amber-border);
}
html.dark-mode .vm-countdown-pill.is-warn {
  color: #FECACA !important;
}

.vm-td-actions {
  text-align: right;
  white-space: nowrap;
}
.vm-action-group {
  display: inline-flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: nowrap;
  gap: 5px;
  white-space: nowrap;
}
.vm-page .vm-icon-btn {
  width: 32px !important;
  height: 32px !important;
  min-width: 32px !important;
  padding: 0 !important;
  flex-shrink: 0 !important;
  border-radius: 8px;
  border: 1px solid var(--cv-border-strong);
  background: var(--cv-surface);
  color: var(--cv-text-secondary) !important;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.14s ease;
}
.vm-page .vm-icon-btn:hover {
  background: var(--cv-yellow-light);
  border-color: var(--cv-yellow);
  color: var(--cv-text) !important;
}
.vm-page .vm-icon-btn.vm-icon-stop:hover {
  background: #FEE2E2;
  border-color: #FCA5A5;
  color: #B91C1C !important;
}
.vm-page .vm-icon-btn.vm-icon-resume {
  color: var(--cv-green) !important;
  border-color: #86EFAC;
  background: var(--cv-green-bg);
}
.vm-page .vm-icon-btn.chevron svg {
  transition: transform 0.2s ease;
}
.vm-page .vm-icon-btn.chevron.open svg {
  transform: rotate(180deg);
}
.vm-page .vm-renew-chip {
  height: 32px;
  padding: 0 11px !important;
  min-width: max-content !important;
  flex-shrink: 0 !important;
  white-space: nowrap !important;
  border-radius: 8px;
  border: 1px solid #F59E0B;
  background: var(--cv-yellow-light);
  color: var(--cv-amber) !important;
  font-size: 0.76rem;
  font-weight: 800;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: all 0.14s ease;
}
.vm-page .vm-renew-chip:hover {
  background: var(--cv-yellow);
  color: #141414 !important;
}
.vm-page .vm-renew-chip.is-expired-btn {
  background: #DC2626 !important;
  border-color: #B91C1C !important;
  color: #FFFFFF !important;
}
.vm-page .vm-renew-chip.is-expired-btn:hover {
  background: #B91C1C !important;
}

/* ==========================================================================
   Expandable Row Details & Version History
   ========================================================================== */
.cv-expand-row {
  display: none;
}
.cv-expand-row.is-open {
  display: table-row;
}
.vm-expand-td {
  padding: 0 !important;
  border-bottom: 1px solid var(--cv-border);
}
.vm-nested-box {
  background: var(--cv-surface-subtle);
  padding: 15px 18px;
  white-space: normal !important;
}
.vm-nested-box * {
  white-space: normal;
}
.vm-nested-box .cv-badge,
.vm-nested-box .cv-btn {
  white-space: nowrap;
}
.vm-nested-box.vm-nested-expired {
  background: var(--cv-red-bg);
  border-left: 4px solid #DC2626;
}
.vm-nested-meta {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  flex-wrap: wrap;
  gap: 14px;
  margin-bottom: 12px;
}
.vm-meta-cols {
  display: grid;
  grid-template-columns: repeat(3, minmax(150px, 1fr));
  gap: 12px 16px;
  flex: 1 1 420px;
}
.vm-meta-lbl {
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.05em;
  color: var(--cv-text-muted) !important;
  margin-bottom: 3px;
}
.vm-meta-val {
  font-size: 0.85rem;
  font-weight: 700;
  color: var(--cv-text) !important;
  line-height: 1.4;
}
.vm-meta-notes {
  font-weight: 500;
  color: var(--cv-text-secondary) !important;
}
.vm-nested-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.vm-stopped-banner {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  padding: 9px 12px;
  border-radius: 9px;
  background: var(--cv-surface-muted);
  border: 1px solid var(--cv-border-strong);
  font-size: 0.79rem;
  color: var(--cv-text-secondary) !important;
  margin-bottom: 10px;
}
.vm-versions-list {
  background: var(--cv-surface);
  border: 1px solid var(--cv-border);
  border-radius: 10px;
  padding: 11px 14px;
}
.vm-versions-heading {
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.05em;
  color: var(--cv-text-muted) !important;
  margin-bottom: 8px;
}
.vm-version-line {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  padding: 7px 0;
  border-top: 1px solid var(--cv-border-soft);
  font-size: 0.81rem;
}
.vm-version-line:first-of-type {
  border-top: none;
  padding-top: 2px;
}
.vm-version-info {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  color: var(--cv-text) !important;
}
.vm-ver-dates,
.vm-ver-nofile {
  color: var(--cv-text-muted) !important;
  font-size: 0.77rem;
}
.vm-version-links {
  display: flex;
  align-items: center;
  gap: 12px;
}
.vm-inline-link {
  background: none !important;
  border: none !important;
  padding: 0 !important;
  font-size: 0.8rem;
  font-weight: 700;
  color: var(--cv-amber) !important;
  text-decoration: none;
  cursor: pointer;
}
.vm-inline-link:hover {
  text-decoration: underline;
}
.vm-media-count-pill {
  display: inline-flex;
  align-items: center;
  padding: 2px 7px;
  border-radius: 999px;
  background: var(--cv-yellow-light);
  border: 1px solid var(--cv-yellow-border);
  color: var(--cv-amber) !important;
  font-size: 0.69rem;
  font-weight: 700;
  cursor: pointer;
  white-space: nowrap;
}
.vm-media-count-pill:hover {
  background: var(--cv-yellow);
  border-color: #D99B00;
  color: #141414 !important;
}
.vm-version-files-sublist {
  display: flex;
  flex-direction: column;
  gap: 5px;
  margin: 4px 0 8px 14px;
  padding-left: 10px;
  border-left: 2px solid var(--cv-yellow-border);
}
.vm-version-file-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
  padding: 5px 10px;
  border-radius: 7px;
  background: var(--cv-surface-subtle);
  border: 1px solid var(--cv-border-soft);
  font-size: 0.78rem;
}
.vm-version-file-left {
  display: flex;
  align-items: center;
  gap: 7px;
  min-width: 0;
  flex: 1;
}
.vm-media-idx {
  width: 20px;
  height: 20px;
  border-radius: 999px;
  background: var(--cv-yellow-light);
  border: 1px solid var(--cv-yellow-border);
  color: var(--cv-amber) !important;
  font-size: 0.69rem;
  font-weight: 800;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.vm-media-name {
  font-weight: 600;
  color: var(--cv-text) !important;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.cv-preview-files-bar {
  display: none;
  align-items: center;
  gap: 7px;
  flex-wrap: wrap;
  padding: 0 0 11px;
}
.cv-preview-files-bar.has-multiple {
  display: flex;
}
.cv-preview-files-label {
  font-size: 0.74rem;
  font-weight: 700;
  color: var(--cv-text-muted) !important;
  margin-right: 3px;
}
.cv-preview-file-tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 11px;
  border-radius: 8px;
  border: 1.5px solid var(--cv-border);
  background: var(--cv-surface);
  color: var(--cv-text-secondary) !important;
  font-size: 0.77rem;
  font-weight: 600;
  cursor: pointer;
  max-width: 240px;
}
.cv-preview-file-tab:hover {
  border-color: var(--cv-yellow);
  background: var(--cv-yellow-light);
  color: var(--cv-text) !important;
}
.cv-preview-file-tab.active {
  background: var(--cv-yellow);
  border-color: #D99B00;
  color: #141414 !important;
  font-weight: 700;
}
.cv-preview-file-tab-name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.vm-table-footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  padding: 11px 16px;
  background: var(--cv-surface-subtle);
  border-top: 1px solid var(--cv-border);
  font-size: 0.8rem;
  color: var(--cv-text-secondary) !important;
}

/* ==========================================================================
   Monitoring 2-Column Strip
   ========================================================================== */
.vm-monitoring-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
  scroll-margin-top: 84px;
}
.vm-mon-card {
  background: var(--cv-surface);
  border: 1.5px solid var(--cv-border);
  border-radius: 14px;
  overflow: hidden;
  box-shadow: 0 2px 8px rgba(17, 17, 17, 0.04);
}
.vm-mon-head {
  padding: 13px 16px;
  background: var(--cv-surface-subtle);
  border-bottom: 1px solid var(--cv-border);
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.vm-mon-title {
  margin: 0;
  font-size: 0.95rem;
  font-weight: 800;
  color: var(--cv-text) !important;
  display: flex;
  align-items: center;
  gap: 7px;
}
.vm-mon-item {
  padding: 11px 16px;
  border-bottom: 1px solid var(--cv-border-soft);
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  font-size: 0.83rem;
}
.vm-mon-item:last-child {
  border-bottom: none;
}
.vm-mon-item.is-expired-notif {
  background: var(--cv-red-bg);
  border-left: 4px solid #DC2626;
}
.vm-mon-item.is-unread {
  background: var(--cv-amber-bg);
}
.vm-mon-main {
  flex: 1;
  min-width: 0;
}
.vm-mon-heading {
  font-weight: 700;
  color: var(--cv-text) !important;
  line-height: 1.35;
}
.vm-mon-item.is-expired-notif .vm-mon-heading {
  color: #B91C1C !important;
}
html.dark-mode .vm-mon-item.is-expired-notif .vm-mon-heading {
  color: #FCA5A5 !important;
}
.vm-mon-act-label {
  color: var(--cv-amber) !important;
  font-weight: 800;
}
.vm-mon-act-doc {
  color: var(--cv-text-secondary) !important;
  font-weight: 600;
}
.vm-mon-sub {
  font-size: 0.75rem;
  color: var(--cv-text-muted) !important;
  margin-top: 3px;
  line-height: 1.35;
}
.vm-mon-time {
  font-size: 0.74rem;
  color: var(--cv-text-muted) !important;
  white-space: nowrap;
  flex-shrink: 0;
}
.vm-mon-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

/* ==========================================================================
   Shared Scoped Badges, Buttons, Modals & Toasts
   ========================================================================== */
.cv-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 9px;
  border-radius: 999px;
  font-size: 0.73rem;
  font-weight: 800;
  white-space: nowrap;
}
.vm-badge-expired-solid {
  background: #DC2626 !important;
  color: #FFFFFF !important;
}
.cv-badge-expired {
  background: #FEE2E2;
  color: #B91C1C !important;
  border: 1px solid #FCA5A5;
}
.cv-badge-expiring {
  background: var(--cv-amber-pill);
  color: #DC2626 !important;
  border: 1px solid var(--cv-amber-border);
}
html.dark-mode .cv-badge-expiring {
  color: #FECACA !important;
}
.cv-badge-active {
  background: var(--cv-green-bg);
  color: var(--cv-green) !important;
}
.cv-badge-permanent {
  background: var(--cv-surface-muted);
  color: var(--cv-text-secondary) !important;
}
.cv-badge-stopped {
  background: var(--cv-surface-muted);
  color: var(--cv-text-muted) !important;
  border: 1px solid var(--cv-border-strong);
}
.cv-badge-ver {
  display: inline-flex;
  align-items: center;
  padding: 1px 6px;
  border-radius: 5px;
  font-size: 0.71rem;
  font-weight: 800;
  background: var(--cv-surface-muted);
  color: var(--cv-text-secondary) !important;
  border: 1px solid var(--cv-border);
}

.cv-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 0.54rem 1.05rem;
  border-radius: 9px;
  font-size: 0.84rem;
  font-weight: 700;
  cursor: pointer;
  border: 1.5px solid transparent;
  text-decoration: none;
  transition: all 0.14s ease;
  white-space: nowrap;
}
.cv-btn-sm {
  padding: 0.4rem 0.82rem;
  font-size: 0.79rem;
}
.cv-btn-primary {
  background: #F4B400;
  border-color: #D99B00;
  color: #141414 !important;
}
.cv-btn-primary:hover {
  background: #E0A300;
}
.cv-btn-secondary {
  background: var(--cv-surface);
  border-color: var(--cv-border-strong);
  color: var(--cv-text) !important;
}
.cv-btn-secondary:hover {
  background: var(--cv-surface-subtle);
  border-color: var(--cv-yellow);
}
.cv-btn-outline-yellow {
  background: var(--cv-yellow-light);
  border-color: var(--cv-yellow);
  color: var(--cv-amber) !important;
}
.cv-btn-outline-yellow:hover {
  background: var(--cv-yellow);
  color: #141414 !important;
}
.cv-btn-stop {
  background: var(--cv-red-bg);
  border-color: var(--cv-red-border);
  color: var(--cv-red-sub) !important;
}
.cv-btn-stop:hover {
  background: #DC2626;
  color: #FFFFFF !important;
}
.cv-btn-resume {
  background: var(--cv-green-bg);
  border-color: #86EFAC;
  color: var(--cv-green) !important;
}
.cv-btn-resume:hover {
  background: #15803D;
  color: #FFFFFF !important;
}
.cv-btn-danger {
  background: #DC2626;
  border-color: #B91C1C;
  color: #FFFFFF !important;
}
.cv-btn-danger:hover {
  background: #B91C1C;
}

/* Toasts */
.cv-toast-wrap {
  position: fixed;
  top: 18px;
  right: 18px;
  z-index: 12000;
  display: flex;
  flex-direction: column;
  gap: 8px;
  pointer-events: none;
}
.cv-toast {
  pointer-events: auto;
  padding: 10px 16px;
  border-radius: 10px;
  font-size: 0.84rem;
  font-weight: 700;
  box-shadow: 0 10px 26px rgba(0, 0, 0, 0.2);
  background: #141414;
  color: #FFFFFF !important;
}
.cv-toast.success,
.cv-toast-success { background: #15803D; color: #FFFFFF !important; }
.cv-toast.error,
.cv-toast-error { background: #DC2626; color: #FFFFFF !important; }

/* Modals */
body.cv-modal-open {
  overflow: hidden;
}
.cv-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 10500;
  background: rgba(15, 23, 42, 0.62);
  backdrop-filter: blur(3px);
  display: none;
  align-items: center;
  justify-content: center;
  padding: 16px;
  overflow-y: auto;
  overscroll-behavior: contain;
}
.cv-modal-backdrop.open {
  display: flex;
}
.cv-modal {
  width: 100%;
  max-width: 620px;
  max-height: calc(100vh - 32px);
  max-height: calc(100dvh - 32px);
  background: var(--cv-surface);
  color: var(--cv-text);
  border-radius: 14px;
  border: 1.5px solid var(--cv-border);
  box-shadow: 0 24px 64px rgba(0, 0, 0, 0.3);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  margin: auto;
}
.cv-modal > form {
  display: flex;
  flex-direction: column;
  flex: 1 1 auto;
  min-height: 0;
  overflow: hidden;
  margin: 0;
}
.cv-modal-sm { max-width: 480px; }
.cv-modal-lg { max-width: 860px; }
.cv-modal-head {
  padding: 14px 18px;
  background: var(--cv-surface-subtle);
  border-bottom: 1px solid var(--cv-border);
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  flex-shrink: 0;
}
.cv-modal-title-row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.cv-modal-title {
  font-size: 1rem;
  font-weight: 800;
  color: var(--cv-text) !important;
}
.cv-modal-close {
  background: none !important;
  border: none !important;
  font-size: 1.45rem;
  line-height: 1;
  color: var(--cv-text-secondary) !important;
  cursor: pointer;
  padding: 4px 8px;
}
.cv-modal-body {
  padding: 16px 18px;
  overflow-y: auto;
  overflow-x: hidden;
  flex: 1 1 auto;
  min-height: 0;
  -webkit-overflow-scrolling: touch;
  overscroll-behavior: contain;
}
.cv-modal-foot {
  padding: 12px 18px;
  background: var(--cv-surface-subtle);
  border-top: 1px solid var(--cv-border);
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  flex-wrap: wrap;
  flex-shrink: 0;
}
.cv-prev-pill {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--cv-yellow-light);
  border: 1px solid var(--cv-yellow-border);
  color: var(--cv-amber) !important;
  font-size: 0.72rem;
  font-weight: 800;
}
.cv-archive-box {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  background: var(--cv-yellow-light);
  border: 1px solid var(--cv-yellow-border);
  border-radius: 10px;
  padding: 10px 12px;
  margin-bottom: 12px;
  font-size: 0.81rem;
  line-height: 1.45;
  color: var(--cv-text-secondary) !important;
}
.cv-file-chip {
  display: none;
  align-items: center;
  gap: 8px;
  margin-top: 8px;
  padding: 6px 10px;
  border-radius: 8px;
  background: var(--cv-green-bg);
  border: 1px solid #86EFAC;
  color: var(--cv-green) !important;
  font-size: 0.79rem;
  font-weight: 700;
}
.cv-file-chip.show { display: inline-flex; }
.cv-error-box {
  display: none;
  background: var(--cv-red-bg);
  border: 1px solid var(--cv-red-border);
  color: var(--cv-red-sub) !important;
  padding: 9px 12px;
  border-radius: 8px;
  font-size: 0.82rem;
  font-weight: 600;
  margin-bottom: 12px;
}
.cv-error-box.show { display: block; }
.cv-form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
.cv-field label {
  display: block;
  font-size: 0.8rem;
  font-weight: 700;
  color: var(--cv-text-secondary) !important;
  margin-bottom: 5px;
}
.cv-field input[type="text"],
.cv-field input[type="date"],
.cv-field input[type="number"],
.cv-field select,
.cv-field textarea {
  width: 100% !important;
  padding: 0.6rem 0.78rem !important;
  border: 1.5px solid var(--cv-border-strong) !important;
  border-radius: 8px !important;
  background: var(--cv-surface) !important;
  color: var(--cv-text) !important;
  font-size: 0.86rem !important;
  font-weight: 500;
  box-sizing: border-box;
}
.cv-field textarea {
  min-height: 72px;
  resize: vertical;
}
.cv-lock-input-wrap {
  position: relative;
  display: flex;
  align-items: center;
}
.cv-lock-input-wrap svg {
  position: absolute;
  left: 10px;
  color: var(--cv-text-muted);
  pointer-events: none;
}
.cv-lock-input-wrap input {
  padding-left: 32px !important;
  background: var(--cv-surface-muted) !important;
}
.cv-chip-row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 7px;
}
.cv-quick-chip {
  padding: 5px 10px;
  border-radius: 999px;
  border: 1px solid var(--cv-border-strong);
  background: var(--cv-surface-subtle);
  color: var(--cv-text-secondary) !important;
  font-size: 0.75rem;
  font-weight: 700;
  cursor: pointer;
}
.cv-quick-chip.active {
  background: #F4B400;
  border-color: #D99B00;
  color: #141414 !important;
}
.cv-dropzone {
  border: 2px dashed var(--cv-border-strong);
  border-radius: 10px;
  padding: 18px 14px;
  text-align: center;
  background: var(--cv-surface-subtle);
  cursor: pointer;
  transition: all 0.14s ease;
}
.cv-dropzone:hover,
.cv-dropzone.dragover {
  border-color: #F4B400;
  background: var(--cv-yellow-light);
}

/* ==========================================================================
   RESPONSIVE BREAKPOINTS — Tablet (<= 1180px), Card-Rows (<= 900px), Mobile (<= 640px)
   ========================================================================== */
@media (max-width: 1180px) {
  .vm-kpi-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
  .vm-urgent-row {
    grid-template-columns: minmax(180px, 1.4fr) minmax(110px, 1fr) auto auto;
    gap: 10px;
  }
  .vm-urgent-actions {
    grid-column: 1 / -1;
    justify-content: flex-start;
    padding-top: 4px;
  }
  .vm-monitoring-grid {
    grid-template-columns: 1fr;
  }
}

/* True Responsive Document Cards on Small Tablets & Mobile (Zero Side-Scrolling!) */
@media (max-width: 900px) {
  .vm-table-wrap {
    overflow-x: visible;
    padding: 10px 12px;
  }
  .vm-table,
  .vm-table tbody {
    display: block;
    width: 100%;
  }
  .vm-table thead {
    display: none;
  }
  .vm-table tbody tr.vm-doc-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 10px 12px;
    padding: 14px;
    margin-bottom: 10px;
    border-radius: 12px;
    border: 1.5px solid var(--cv-border);
    background: var(--cv-surface);
    box-shadow: 0 2px 6px rgba(17, 17, 17, 0.04);
  }
  .vm-table tbody tr.vm-doc-row:last-child {
    margin-bottom: 0;
  }
  .vm-table tbody tr.vm-doc-row td {
    display: block;
    padding: 0 !important;
    border: none !important;
    background: transparent !important;
    box-shadow: none !important;
  }

  /* Red Expired Mobile Card Highlight */
  .vm-table tbody tr.vm-row-expired {
    background: var(--cv-red-bg) !important;
    border-color: var(--cv-red-border) !important;
    border-left: 5px solid #DC2626 !important;
  }
  .vm-table tbody tr.vm-row-expiring {
    background: var(--cv-amber-bg) !important;
    border-color: var(--cv-amber-border) !important;
    border-left: 5px solid #F59E0B !important;
  }
  .vm-table tbody tr.vm-row-stopped {
    background: var(--cv-surface-subtle) !important;
    border-left: 4px solid #9CA3AF !important;
  }

  .vm-mobile-lbl {
    display: block;
  }

  /* Card Grid Placement */
  .vm-td-name {
    grid-column: 1 / -1;
    order: 1;
  }
  .vm-td-status {
    grid-column: 1 / -1;
    order: 2;
    margin-top: -2px;
  }
  .vm-td-trn {
    grid-column: 1 / 2;
    order: 3;
  }
  .vm-td-issuer {
    grid-column: 2 / 3;
    order: 4;
  }
  .vm-td-dates {
    grid-column: 1 / -1;
    order: 5;
    padding-top: 8px !important;
    border-top: 1px dashed var(--cv-border) !important;
  }
  .vm-td-actions {
    grid-column: 1 / -1;
    order: 6;
    text-align: left !important;
    padding-top: 10px !important;
    border-top: 1px solid var(--cv-border-soft) !important;
  }
  .vm-action-group {
    width: 100%;
    justify-content: flex-start;
    flex-wrap: wrap;
    gap: 8px;
  }
  .vm-page .vm-icon-btn {
    width: 36px !important;
    height: 36px !important;
    min-width: 36px !important;
  }
  .vm-page .vm-renew-chip {
    height: 36px;
    padding: 0 14px !important;
    font-size: 0.8rem;
  }
  .vm-page .vm-icon-btn.chevron {
    margin-left: auto;
  }

  /* Expandable Row attached seamlessly to mobile card */
  .cv-expand-row.is-open {
    display: block;
    margin: -10px 0 12px;
  }
  .cv-expand-row .vm-expand-td {
    display: block;
    width: 100%;
    border: none;
  }
  .vm-nested-box {
    border-radius: 0 0 12px 12px;
    border: 1.5px solid var(--cv-border);
    border-top: none;
    padding: 13px 14px;
  }
  .vm-nested-box.vm-nested-expired {
    border-color: var(--cv-red-border);
    border-left: 5px solid #DC2626;
  }
  .vm-meta-cols {
    grid-template-columns: 1fr;
    gap: 10px;
  }
  .vm-nested-actions {
    width: 100%;
  }
  .vm-nested-actions .cv-btn {
    flex: 1 1 auto;
  }

  /* Urgent Reminders Mobile Stack */
  .vm-urgent-row {
    grid-template-columns: 1fr;
    gap: 7px;
    padding: 13px 14px;
  }
  .vm-urgent-actions {
    width: 100%;
    padding-top: 6px;
  }
  .vm-urgent-actions .cv-btn {
    flex: 1;
    min-height: 38px;
  }
}

@media (max-width: 768px) {
  .vm-page {
    padding: 0.9rem 0.75rem 2.25rem;
  }
  .vm-title {
    font-size: 1.32rem;
  }
  .vm-header-actions {
    width: 100%;
    flex-direction: column;
    align-items: stretch;
  }
  .vm-header-actions .cv-btn,
  .vm-page .vm-header-actions button.cv-btn {
    width: 100% !important;
    min-height: 42px;
    flex: none !important;
    justify-content: center;
  }
  .vm-kpi-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 9px;
  }
  .vm-kpi-card {
    padding: 12px 13px;
    gap: 8px;
  }
  .vm-kpi-val {
    font-size: 1.55rem;
  }
  .vm-kpi-card:last-child:nth-child(odd) {
    grid-column: 1 / -1;
  }
  .vm-toolbar-card {
    padding: 12px;
  }
  .vm-search-form {
    width: 100%;
    flex: 1 1 100%;
  }
  .vm-jump-bar {
    flex-direction: column;
    align-items: stretch;
    gap: 7px;
  }
  .vm-jump-chips {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 7px;
  }
  .vm-jump-chip {
    flex-wrap: wrap;
    justify-content: flex-start;
    align-items: center;
    gap: 5px 6px;
    padding: 8px 10px;
    font-size: 0.76rem;
    white-space: normal;
    line-height: 1.25;
    overflow: hidden;
  }
  .vm-jump-chip > span:first-child {
    flex: 1 1 100%;
  }
  .vm-section-head {
    padding: 13px 14px;
    align-items: center;
  }
  .vm-section-head > .cv-btn {
    align-self: center;
  }
  .cv-form-grid {
    grid-template-columns: 1fr;
  }
  .cv-modal-backdrop {
    padding: 8px;
    align-items: flex-end;
  }
  .cv-modal {
    max-height: 94vh;
    border-radius: 14px;
  }
  .cv-modal-foot .cv-btn {
    flex: 1;
    min-height: 40px;
  }
}

@media (max-width: 640px) {
  .vm-section-head {
    flex-direction: column;
    align-items: stretch;
  }
  .vm-section-head-left {
    flex: 0 0 auto;
    width: 100%;
  }
  .vm-section-head > .cv-btn {
    width: 100% !important;
    min-height: 40px;
    align-self: stretch;
  }
}

@media (max-width: 560px) {
  .vm-mon-item {
    flex-direction: column;
    gap: 6px;
  }
  .vm-mon-actions {
    width: 100%;
    justify-content: flex-start;
  }
  .vm-version-line {
    flex-direction: column;
    align-items: flex-start;
  }
}
</style>

<div class="cv-toast-wrap" id="cv-toast-wrap" aria-live="polite"></div>

<div class="vm-page">
  {{-- PAGE HEADER (STRICT VIEW-ONLY OVERVIEW) --}}
  <div class="vm-header">
    <div class="vm-header-left">
      <h1 class="vm-title">
        <span>Vault Management</span>
        <span class="cv-badge cv-badge-permanent">View Only</span>
        @if($kpis['expiredDocuments'] > 0)
          <span class="cv-badge vm-badge-expired-solid">{{ $kpis['expiredDocuments'] }} Expired</span>
        @endif
      </h1>
      <p class="vm-subtitle">Read-only overview of all company insurance policies, certificates, licenses, other documents, alerts, and history.</p>
    </div>
  </div>

  {{-- LIVE DATABASE KPI CARDS (EXPIRED CARD BOLDLY HIGHLIGHTED IN RED) --}}
  <div class="vm-kpi-grid">
    <a href="{{ url($managementUrl) }}" class="vm-kpi-card">
      <span class="vm-kpi-label">Total Documents</span>
      <div class="vm-kpi-val-row">
        <span class="vm-kpi-val">{{ $kpis['totalDocuments'] }}</span>
        <span class="vm-kpi-pill">All Vaults</span>
      </div>
    </a>

    <a href="{{ url($managementUrl . '?status=expired') }}" class="vm-kpi-card {{ $kpis['expiredDocuments'] > 0 ? 'is-expired-alert' : '' }}">
      <span class="vm-kpi-label">Expired</span>
      <div class="vm-kpi-val-row">
        <span class="vm-kpi-val {{ $kpis['expiredDocuments'] > 0 ? 'is-red' : '' }}">{{ $kpis['expiredDocuments'] }}</span>
        @if($kpis['expiredDocuments'] > 0)
          <span class="vm-kpi-pill is-red-solid">Action Needed</span>
        @else
          <span class="vm-kpi-pill is-green-soft">All Clear</span>
        @endif
      </div>
    </a>

    <a href="{{ url($managementUrl . '?status=expiring_soon') }}" class="vm-kpi-card {{ $kpis['expiringIn15Days'] > 0 ? 'is-expiring-alert' : '' }}">
      <span class="vm-kpi-label">Expiring in 15 Days</span>
      <div class="vm-kpi-val-row">
        <span class="vm-kpi-val {{ $kpis['expiringIn15Days'] > 0 ? 'is-amber' : '' }}">{{ $kpis['expiringIn15Days'] }}</span>
        @if($kpis['expiringIn15Days'] > 0)
          <span class="vm-kpi-pill is-amber-soft">Renew Soon</span>
        @else
          <span class="vm-kpi-pill">All Clear</span>
        @endif
      </div>
    </a>

    <a href="{{ url($managementUrl . '?status=active') }}" class="vm-kpi-card">
      <span class="vm-kpi-label">Active &amp; Permanent</span>
      <div class="vm-kpi-val-row">
        <span class="vm-kpi-val is-green">{{ $kpis['activeDocuments'] + $kpis['permanentDocuments'] }}</span>
        <span class="vm-kpi-pill is-green-soft">{{ $kpis['permanentDocuments'] }} Permanent</span>
      </div>
    </a>

    <a href="{{ url($managementUrl . '?status=stopped') }}" class="vm-kpi-card">
      <span class="vm-kpi-label">Uploaded This Month</span>
      <div class="vm-kpi-val-row">
        <span class="vm-kpi-val">{{ $kpis['uploadedThisMonth'] }}</span>
        <span class="vm-kpi-pill">{{ $kpis['stoppedDocuments'] }} Stopped</span>
      </div>
    </a>
  </div>

  {{-- SEARCH, STATUS FILTERS & SECTION JUMP BAR --}}
  <div class="vm-toolbar-card">
    <div class="vm-search-row">
      <form method="GET" action="{{ url($managementUrl) }}" class="vm-search-form" role="search">
        @if($curStatus !== '')
          <input type="hidden" name="status" value="{{ $curStatus }}">
        @endif
        <div class="vm-search-input-wrap">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
          <input type="search" name="search" value="{{ $curSearch }}" class="vm-search-input" placeholder="Search insurance policy, certificate, issuer, reference number, or remarks...">
        </div>
        <button type="submit" class="cv-btn cv-btn-primary cv-btn-sm" style="height:40px; padding:0 16px;">Search</button>
        @if($hasActiveFilter)
          <a href="{{ url($managementUrl) }}" class="cv-btn cv-btn-secondary cv-btn-sm" style="height:40px; padding:0 14px;">Reset</a>
        @endif
      </form>
    </div>

    <div class="vm-status-row">
      <div class="vm-status-pills">
        <a href="{{ url($managementUrl . ($curSearch !== '' ? '?search=' . urlencode($curSearch) : '')) }}" class="vm-pill-link {{ $curStatus === '' ? 'active' : '' }}">All</a>
        <a href="{{ url($managementUrl . '?status=expired' . ($curSearch !== '' ? '&search=' . urlencode($curSearch) : '')) }}" class="vm-pill-link is-expired-pill {{ $curStatus === 'expired' ? 'active' : '' }}">
          Expired ({{ $kpis['expiredDocuments'] }})
        </a>
        <a href="{{ url($managementUrl . '?status=expiring_soon' . ($curSearch !== '' ? '&search=' . urlencode($curSearch) : '')) }}" class="vm-pill-link {{ $curStatus === 'expiring_soon' ? 'active' : '' }}">
          Expiring Soon ({{ $kpis['expiringIn15Days'] }})
        </a>
        <a href="{{ url($managementUrl . '?status=active' . ($curSearch !== '' ? '&search=' . urlencode($curSearch) : '')) }}" class="vm-pill-link {{ $curStatus === 'active' ? 'active' : '' }}">
          Active
        </a>
        <a href="{{ url($managementUrl . '?status=permanent' . ($curSearch !== '' ? '&search=' . urlencode($curSearch) : '')) }}" class="vm-pill-link {{ $curStatus === 'permanent' ? 'active' : '' }}">
          Permanent
        </a>
        <a href="{{ url($managementUrl . '?status=stopped' . ($curSearch !== '' ? '&search=' . urlencode($curSearch) : '')) }}" class="vm-pill-link {{ $curStatus === 'stopped' ? 'active' : '' }}">
          Stopped ({{ $kpis['stoppedDocuments'] }})
        </a>
      </div>
    </div>

    <div class="vm-jump-bar">
      <span class="vm-jump-label">Sections:</span>
      <div class="vm-jump-chips">
        @if(!empty($sectionPerms['insurance']['view']) && $insuranceSection)
          <a href="#section-insurance" class="vm-jump-chip">
            <span>🛡️ Insurance Policies</span>
            <span class="vm-jump-count">{{ $insuranceSection['totalAll'] }}</span>
            @if($insuranceSection['expiredCount'] > 0)
              <span class="vm-jump-exp">{{ $insuranceSection['expiredCount'] }} Expired</span>
            @endif
          </a>
        @endif
        @if(!empty($sectionPerms['certificates']['view']) && $certificatesSection)
          <a href="#section-certificates" class="vm-jump-chip">
            <span>📜 Certificates &amp; Licenses</span>
            <span class="vm-jump-count">{{ $certificatesSection['totalAll'] }}</span>
            @if($certificatesSection['expiredCount'] > 0)
              <span class="vm-jump-exp">{{ $certificatesSection['expiredCount'] }} Expired</span>
            @endif
          </a>
        @endif
        @if(!empty($sectionPerms['other']['view']) && $otherSection)
          <a href="#section-other" class="vm-jump-chip">
            <span>📁 Other Documents</span>
            <span class="vm-jump-count">{{ $otherSection['totalAll'] }}</span>
            @if($otherSection['expiredCount'] > 0)
              <span class="vm-jump-exp">{{ $otherSection['expiredCount'] }} Expired</span>
            @endif
          </a>
        @endif
        @if(!empty($sectionPerms['notifications']['view']) || !empty($sectionPerms['activity']['view']))
          <a href="#section-monitoring" class="vm-jump-chip">
            <span>🔔 Alerts &amp; Activity</span>
            @if($unreadNotifCount > 0)
              <span class="vm-jump-exp">{{ $unreadNotifCount }} Unread</span>
            @endif
          </a>
        @endif
      </div>
    </div>
  </div>

  {{-- URGENT ACTION REQUIRED — EXPIRED ITEMS HIGHLIGHTED IN BOLD RED --}}
  @if($urgentDocuments->isNotEmpty())
    @php $hasAnyExpiredUrgent = $urgentDocuments->contains(fn($d) => $d->computed_status === 'EXPIRED'); @endphp
    <div class="vm-urgent-card {{ $hasAnyExpiredUrgent ? '' : 'amber-only' }}">
      <div class="vm-urgent-head">
        <div class="vm-urgent-title">
          <span>{{ $hasAnyExpiredUrgent ? '🚨' : '⚠️' }}</span>
          <span>Expired &amp; Urgent Expiry Reminders ({{ $urgentDocuments->count() }})</span>
        </div>
        <span class="vm-urgent-note">
          Expired documents are highlighted in red for immediate attention
        </span>
      </div>

      @foreach($urgentDocuments as $uDoc)
        @php
          $uIsExp = $uDoc->computed_status === 'EXPIRED';
          $uDays = $uDoc->days_remaining;
          $uCountLabel = $uIsExp
              ? (abs($uDays) === 1 ? 'Expired 1d ago' : 'Expired ' . abs($uDays) . 'd ago')
              : ($uDays === 0 ? 'Expires today' : ($uDays === 1 ? '1 day left' : "{$uDays} days left"));
        @endphp
        <div class="vm-urgent-row {{ $uIsExp ? 'is-expired' : 'is-expiring' }}">
          <div>
            <button type="button" class="vm-urgent-doc-name" onclick="cvOpenPreviewModal({{ $uDoc->id }})">{{ $uDoc->title }}</button>
            <div class="vm-urgent-cat">{{ $uDoc->category?->name ?? 'Company Vault' }}</div>
          </div>
          <div class="vm-urgent-issuer">{{ $uDoc->issuer_display }}</div>
          <div class="vm-urgent-expiry" style="color:#DC2626; font-weight:700;">Expiry: {{ $uDoc->expiry_date?->format('d M Y') ?? '—' }}</div>
          <div>
            <span class="cv-badge {{ $uIsExp ? 'vm-badge-expired-solid' : 'cv-badge-expiring' }}">{{ $uCountLabel }}</span>
          </div>
          <div class="vm-urgent-actions">
            <button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" onclick="cvOpenPreviewModal({{ $uDoc->id }})">View</button>
            @if($uDoc->file_path)
              <a href="{{ url($vaultBasePath . '/document/' . $uDoc->id . '/file?download=1') }}" class="cv-btn cv-btn-secondary cv-btn-sm">Download</a>
            @endif
          </div>
        </div>
      @endforeach
    </div>
  @endif

  {{-- SECTION 1: INSURANCE POLICIES --}}
  @if(!empty($sectionPerms['insurance']['view']) && $insuranceSection)
  <section id="section-insurance" class="vm-section-card {{ $insuranceSection['expiredCount'] > 0 ? 'has-expired' : '' }}">
    <div class="vm-section-head">
      <div class="vm-section-head-left">
        <div class="vm-section-title-group">
          <span class="vm-section-icon" style="background:#EFF6FF; color:#1D4ED8;">🛡️</span>
          <div>
            <h2 class="vm-section-title">Insurance Policies</h2>
            <div class="vm-section-desc">Active, expiring, expired, and historical company insurance policies</div>
          </div>
        </div>
        <div class="vm-section-badges">
          <span class="vm-sec-count">{{ $insuranceSection['documents']->total() }} shown</span>
          @if($insuranceSection['expiredCount'] > 0)
            <span class="vm-sec-exp-badge">{{ $insuranceSection['expiredCount'] }} Expired</span>
          @endif
          @if($insuranceSection['expiringCount'] > 0)
            <span class="vm-sec-warn-badge">{{ $insuranceSection['expiringCount'] }} Expiring Soon</span>
          @endif
        </div>
      </div>
    </div>

    @include('admin.partials.vault_section_table', [
      'documents' => $insuranceSection['documents'],
      'nameColHeader' => 'Policy / Document Name',
      'issuerColHeader' => 'Insurance Company',
      'issuerDetailLabel' => 'Purchase From / Insurance Company',
      'sectionCategoryId' => $insCat?->id,
      'emptyLabel' => 'insurance policies',
      'isInsuranceSection' => true,
    ])
  </section>
  @endif

  {{-- SECTION 2: CERTIFICATES & LICENSES --}}
  @if(!empty($sectionPerms['certificates']['view']) && $certificatesSection)
  <section id="section-certificates" class="vm-section-card {{ $certificatesSection['expiredCount'] > 0 ? 'has-expired' : '' }}">
    <div class="vm-section-head">
      <div class="vm-section-head-left">
        <div class="vm-section-title-group">
          <span class="vm-section-icon" style="background:#FFF8E1; color:#B45309;">📜</span>
          <div>
            <h2 class="vm-section-title">Certificates &amp; Licenses</h2>
            <div class="vm-section-desc">GST registration, company PAN, FSSAI, fire NOC, trade &amp; factory licenses</div>
          </div>
        </div>
        <div class="vm-section-badges">
          <span class="vm-sec-count">{{ $certificatesSection['documents']->total() }} shown</span>
          @if($certificatesSection['expiredCount'] > 0)
            <span class="vm-sec-exp-badge">{{ $certificatesSection['expiredCount'] }} Expired</span>
          @endif
          @if($certificatesSection['expiringCount'] > 0)
            <span class="vm-sec-warn-badge">{{ $certificatesSection['expiringCount'] }} Expiring Soon</span>
          @endif
        </div>
      </div>
    </div>

    @include('admin.partials.vault_section_table', [
      'documents' => $certificatesSection['documents'],
      'nameColHeader' => 'Certificate / License Name',
      'issuerColHeader' => 'Issuing Authority',
      'issuerDetailLabel' => 'Purchase From / Issuing Authority',
      'sectionCategoryId' => $certCat?->id,
      'emptyLabel' => 'certificates or licenses',
      'isInsuranceSection' => false,
    ])
  </section>
  @endif

  {{-- SECTION 3: OTHER DOCUMENTS --}}
  @if(!empty($sectionPerms['other']['view']) && $otherSection)
  <section id="section-other" class="vm-section-card {{ $otherSection['expiredCount'] > 0 ? 'has-expired' : '' }}">
    <div class="vm-section-head">
      <div class="vm-section-head-left">
        <div class="vm-section-title-group">
          <span class="vm-section-icon" style="background:#F3F4F6; color:#374151;">📁</span>
          <div>
            <h2 class="vm-section-title">Other Documents</h2>
            <div class="vm-section-desc">ITR filings, statutory audit reports, lease agreements, board resolutions &amp; bank records</div>
          </div>
        </div>
        <div class="vm-section-badges">
          <span class="vm-sec-count">{{ $otherSection['documents']->total() }} shown</span>
          @if($otherSection['expiredCount'] > 0)
            <span class="vm-sec-exp-badge">{{ $otherSection['expiredCount'] }} Expired</span>
          @endif
          @if($otherSection['expiringCount'] > 0)
            <span class="vm-sec-warn-badge">{{ $otherSection['expiringCount'] }} Expiring Soon</span>
          @endif
        </div>
      </div>
    </div>

    @include('admin.partials.vault_section_table', [
      'documents' => $otherSection['documents'],
      'nameColHeader' => 'Document Name',
      'issuerColHeader' => 'Purchase From',
      'issuerDetailLabel' => 'Purchase From / Issuer',
      'sectionCategoryId' => $otherCat?->id,
      'emptyLabel' => 'other documents',
      'isInsuranceSection' => false,
    ])
  </section>
  @endif

  {{-- SECTION 4: MONITORING — RECENT VAULT NOTIFICATIONS & ACTIVITY LOG (VIEW-ONLY) --}}
  @if(!empty($sectionPerms['notifications']['view']) || !empty($sectionPerms['activity']['view']))
  <section id="section-monitoring" class="vm-monitoring-grid">
    {{-- Recent Vault Notifications --}}
    @if(!empty($sectionPerms['notifications']['view']))
    <div class="vm-mon-card">
      <div class="vm-mon-head">
        <h3 class="vm-mon-title">
          <span>🔔 Recent Vault Alerts</span>
          @if($unreadNotifCount > 0)
            <span class="vm-sec-exp-badge">{{ $unreadNotifCount }} Unread</span>
          @endif
        </h3>
      </div>

      @forelse($recentNotifications as $notif)
        @php
          $isExpNotif = strtoupper((string) $notif->type) === 'EXPIRED';
          $isReadNotif = isset($readNotifIds[$notif->id]);
        @endphp
        <div class="vm-mon-item {{ $isExpNotif ? 'is-expired-notif' : (!$isReadNotif ? 'is-unread' : '') }}">
          <div class="vm-mon-main">
            <div class="vm-mon-heading">{{ $notif->title }}</div>
            <div class="vm-mon-sub">
              {{ $notif->document?->category?->name ?? 'Company Vault' }}
              &bull; {{ $notif->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
            </div>
          </div>
          <div class="vm-mon-actions">
            @if($notif->vault_document_id)
              <button type="button" class="vm-inline-link" onclick="cvOpenPreviewModal({{ $notif->vault_document_id }})">View</button>
            @endif
          </div>
        </div>
      @empty
        <div style="padding:1.5rem; text-align:center; color:var(--cv-text-muted); font-size:0.84rem;">No vault notifications yet.</div>
      @endforelse
    </div>
    @endif

    {{-- Recent Vault Activity Log --}}
    @if(!empty($sectionPerms['activity']['view']))
    <div class="vm-mon-card">
      <div class="vm-mon-head">
        <h3 class="vm-mon-title">
          <span>🕒 Recent Vault Activity</span>
        </h3>
      </div>

      @forelse($recentActivities as $act)
        <div class="vm-mon-item">
          <div class="vm-mon-main">
            <div class="vm-mon-heading">
              <span class="vm-mon-act-label">{{ $act->activity_label }}</span>
              @if($act->document_name)
                <span class="vm-mon-act-doc"> &mdash; {{ $act->document_name }}</span>
              @endif
            </div>
            <div class="vm-mon-sub">
              By <strong>{{ $act->user_name ?: ($act->user?->name ?? 'System') }}</strong>
              @if($act->category_name)
                &bull; {{ $act->category_name }}
              @endif
            </div>
          </div>
          <div class="vm-mon-time">
            {{ $act->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
          </div>
        </div>
      @empty
        <div style="padding:1.5rem; text-align:center; color:var(--cv-text-muted); font-size:0.84rem;">No vault activity recorded yet.</div>
      @endforelse
    </div>
    @endif
  </section>
  @endif
</div>

{{-- READ-ONLY DOCUMENT PREVIEW MODAL ONLY (NO UPLOAD / EDIT / RENEW / STOP / DELETE FORMS) --}}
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

    <div class="cv-modal-body" style="padding:14px 18px; background:var(--cv-surface-subtle);">
      <div id="cv-preview-files-bar" class="cv-preview-files-bar"></div>
      <div id="cv-preview-stage" style="background:var(--cv-surface); border:1px solid var(--cv-border); border-radius:10px; min-height:420px; display:flex; align-items:center; justify-content:center; overflow:hidden;">
        <span style="color:var(--cv-text-muted); font-size:0.86rem;">Loading preview...</span>
      </div>
    </div>
  </div>
</div>

<script>
function cvEscape(v) {
  return String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[c]));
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
    const stage = document.getElementById('cv-preview-stage');
    if (stage) stage.innerHTML = '';
    const bar = document.getElementById('cv-preview-files-bar');
    if (bar) { bar.innerHTML = ''; bar.classList.remove('has-multiple'); }
  }
}

function cvToggleDocRow(docId, btnEl) {
  const row = document.getElementById('cv-expand-' + docId);
  if (!row) return;
  const nowOpen = row.classList.toggle('is-open');
  if (btnEl) btnEl.classList.toggle('open', nowOpen);
}

function cvStatusBadgeClass(label) {
  const s = String(label || '').toLowerCase();
  if (s.includes('stopped')) return 'cv-badge cv-badge-stopped';
  if (s.includes('expired')) return 'cv-badge vm-badge-expired-solid';
  if (s.includes('expiring')) return 'cv-badge cv-badge-expiring';
  if (s.includes('latest')) return 'cv-badge cv-badge-active';
  if (s.includes('previous') || s.includes('archived')) return 'cv-badge cv-badge-permanent';
  return 'cv-badge cv-badge-active';
}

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
      <div style="font-size:0.84rem;">This version does not have a PDF or image file attached.</div>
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
    if (!res.ok || !data.success) {
      throw new Error(data.message || 'Document could not be loaded.');
    }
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
    stage.innerHTML = `<div style="padding:2rem; color:#DC2626; font-weight:600;">${cvEscape(err.message)}</div>`;
  }
}

document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    cvCloseModal('cv-preview-modal');
  }
});

(function() {
  function forceVmSearchUpper(el) {
    if (!el || el.readOnly || el.disabled) return;
    if (!el.closest('.vm-page')) return;
    const tag = (el.tagName || '').toUpperCase();
    const type = (el.type || 'text').toLowerCase();
    if (tag !== 'TEXTAREA' && (tag !== 'INPUT' || (type !== 'text' && type !== 'search'))) return;
    const upper = String(el.value || '').toUpperCase();
    if (el.value === upper) return;
    const isFocused = document.activeElement === el;
    let start = null, end = null;
    if (isFocused) {
      try { start = el.selectionStart; end = el.selectionEnd; } catch (err) {}
    }
    el.value = upper;
    if (isFocused && start !== null && end !== null && typeof el.setSelectionRange === 'function') {
      try { el.setSelectionRange(start, end); } catch (err) {}
    }
  }
  document.addEventListener('input', function(e) { forceVmSearchUpper(e.target); });
  document.addEventListener('change', function(e) { forceVmSearchUpper(e.target); });
  document.addEventListener('submit', function(e) {
    if (e.target && e.target.closest('.vm-page')) {
      e.target.querySelectorAll('input, textarea').forEach(forceVmSearchUpper);
    }
  });
})();
</script>
@endsection
