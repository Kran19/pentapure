@php
  $salesNoteText = trim((string)($note ?? ''));
  $salesNoteLabel = trim((string)($label ?? 'Sales Note / Instructions'));
  $isCompactNote = !empty($compact);
  $mb = $marginBottom ?? ($isCompactNote ? '0' : '1rem');
  $mt = $marginTop ?? '0';
@endphp
@if($salesNoteText !== '')
  <div class="sales-note-banner {{ $isCompactNote ? 'sales-note-banner-compact' : '' }}"
       style="margin-top:{{ $mt }}; margin-bottom:{{ $mb }}; padding:{{ $isCompactNote ? '6px 10px' : '10px 14px' }}; background:#ffffff !important; background-color:#ffffff !important; border:1px solid #fecaca; border-radius:{{ $isCompactNote ? '6px' : '8px' }}; color:#dc2626; font-weight:800; display:flex; gap:{{ $isCompactNote ? '8px' : '10px' }}; align-items:flex-start; width:100%; box-sizing:border-box;">
    <span style="font-size:{{ $isCompactNote ? '0.95rem' : '1.05rem' }}; line-height:1.2; flex-shrink:0; color:#dc2626;">📝</span>
    <div style="flex:1; min-width:0; color:#dc2626;">
      <div class="sales-note-banner-label" style="color:#000000 !important; font-size:{{ $isCompactNote ? '0.72rem' : '0.75rem' }}; text-transform:uppercase; font-weight:800; margin-bottom:{{ $isCompactNote ? '2px' : '3px' }}; letter-spacing:0.35px;">{{ $salesNoteLabel }}</div>
      <div class="sales-note-banner-text" style="color:#dc2626; font-size:{{ $isCompactNote ? '0.84rem' : '0.88rem' }}; font-weight:800; line-height:1.45; word-break:break-word; overflow-wrap:anywhere; white-space:pre-wrap;">{{ $salesNoteText }}</div>
    </div>
  </div>
@endif
