@php
  $salesNoteText = trim((string)($note ?? ''));
  $salesNoteLabel = trim((string)($label ?? 'Sales Note / Instructions'));
  $isCompactNote = !empty($compact);
  $mb = $marginBottom ?? ($isCompactNote ? '0' : '1rem');
  $mt = $marginTop ?? '0';
@endphp
@if($salesNoteText !== '')
  <div class="sales-note-banner {{ $isCompactNote ? 'sales-note-banner-compact' : '' }}"
       style="margin-top:{{ $mt }}; margin-bottom:{{ $mb }}; padding:{{ $isCompactNote ? '7px 11px' : '11px 14px' }}; background:#dc2626 !important; background-color:#dc2626 !important; border:1.5px solid #991b1b !important; border-left:4px solid #7f1d1d !important; border-radius:{{ $isCompactNote ? '6px' : '8px' }}; color:#ffffff !important; font-weight:700 !important; display:flex; gap:{{ $isCompactNote ? '8px' : '10px' }}; align-items:flex-start; box-shadow:0 2px 6px rgba(220, 38, 38, 0.25); width:100%; box-sizing:border-box;">
    <span style="font-size:{{ $isCompactNote ? '0.95rem' : '1.1rem' }}; line-height:1.2; flex-shrink:0; color:#ffffff !important;">📝</span>
    <div style="flex:1; min-width:0; color:#ffffff !important;">
      <div class="sales-note-banner-label" style="color:#ffffff !important; -webkit-text-fill-color:#ffffff !important; font-size:{{ $isCompactNote ? '0.72rem' : '0.75rem' }}; text-transform:uppercase; font-weight:800 !important; margin-bottom:{{ $isCompactNote ? '2px' : '3px' }}; letter-spacing:0.4px; opacity:0.95;">{{ $salesNoteLabel }}</div>
      <div class="sales-note-banner-text" style="color:#ffffff !important; -webkit-text-fill-color:#ffffff !important; font-size:{{ $isCompactNote ? '0.84rem' : '0.9rem' }}; font-weight:700 !important; line-height:1.45; word-break:break-word; overflow-wrap:anywhere; white-space:pre-wrap;">{{ $salesNoteText }}</div>
    </div>
  </div>
@endif
