@extends($layout)

@section('content')
<!-- Include Flatpickr CSS -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

<div style="padding:1.5rem;">
  <!-- Top Section -->
  <div class="flex-between mb-1" style="flex-wrap:wrap; gap:10px;">
    <div style="display:flex; align-items:center; gap:15px;">
      <h2 style="margin:0;">📝 Daily Punch</h2>
      @if($submission)
        @if($submission->status === 'SUBMITTED')
          <span style="background:#e74c3c; color:white; padding:4px 10px; border-radius:4px; font-weight:bold; font-size:0.9rem;">🔒 SUBMITTED</span>
        @elseif($submission->status === 'PARTIAL_SAVED')
          <span style="background:#f39c12; color:white; padding:4px 10px; border-radius:4px; font-weight:bold; font-size:0.9rem;">⏳ PARTIAL SAVED</span>
        @else
          <span style="background:#3498db; color:white; padding:4px 10px; border-radius:4px; font-weight:bold; font-size:0.9rem;">🕒 PENDING</span>
        @endif
      @else
        <span style="background:#3498db; color:white; padding:4px 10px; border-radius:4px; font-weight:bold; font-size:0.9rem;">🕒 PENDING</span>
      @endif
    </div>
    
    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
      <form method="GET" action="{{ url()->current() }}" style="display:flex; gap:10px; align-items:center;">
        <label style="font-weight:bold;">Date:</label>
        <input type="date" name="date" value="{{ $date }}" onchange="this.form.submit()" style="padding:0.4rem; border-radius:4px; border:1px solid #ccc;">
      </form>

      <input type="text" id="workerSearch" placeholder="Search worker..." onkeyup="filterWorkers()" style="padding:0.4rem; border-radius:4px; border:1px solid #ccc; width:200px;">
      
      <select id="deptFilter" onchange="filterWorkers()" style="padding:0.4rem; border-radius:4px; border:1px solid #ccc; width:200px;">
        <option value="">All Departments</option>
        @foreach($departments as $dept)
          <option value="{{ strtolower($dept->name) }}">{{ $dept->name }}</option>
        @endforeach
      </select>

      @php 
        $isSuperAdmin = in_array(strtoupper($authUser['role'] ?? ''), ['ADMIN', 'SUPER_ADMIN']);
        $canEditDaily = $isSuperAdmin || (in_array($authUser['role'] ?? '', ['SUB_ADMIN', 'MULTI_USER'], true) && empty($isReadOnly));
        $isSubmitted = ($submission && $submission->status === 'SUBMITTED');
        $isLocked = ($isSubmitted && !$isSuperAdmin);
      @endphp

      @if($submission && in_array($submission->status, ['PARTIAL_SAVED', 'SUBMITTED']))
        @php
            $seg = (request()->segment(1) === 'public' ? request()->segment(2) : request()->segment(1)) ?? 'admin';
            $userRole = strtoupper(session('auth_user.role') ?? '');
            $isAdminRole = in_array($userRole, ['ADMIN', 'SUB_ADMIN', 'MULTI_USER']) || str_starts_with((string)$seg, 'admin') || str_starts_with((string)$seg, 'sub_admin') || str_starts_with((string)$seg, 'multi_user');
            $pdfRoute = $isAdminRole ? ($seg . '.attendance.daily.pdf') : ($seg . '.daily.pdf');
            if (Route::has($pdfRoute)) {
                $dailyPdfUrl = route($pdfRoute, ['date' => $date]);
            } else {
                $pdfPath = $isAdminRole ? ($seg . '/attendance/daily/pdf') : ($seg . '/daily/pdf');
                $dailyPdfUrl = url($pdfPath . '?date=' . $date);
            }
        @endphp
        <a href="{{ $dailyPdfUrl }}" class="btn" style="width:auto; padding:0.4rem 1rem; background:#e67e22; color:white; text-decoration:none; display:inline-block; font-weight:600;" target="_blank">
          📄 Download Current Sheet
        </a>
      @endif

      @if(!$isLocked && empty($isReadOnly))
        @if($authUser['role'] !== 'ADMIN')
          <button class="btn btn-secondary" onclick="markAllPresent()" style="width:auto; padding:0.4rem 1rem;">Present All</button>
        @endif
        
        @if(!$submission || $submission->status === 'PENDING')
          <button class="btn" onclick="saveAllAttendance('partial')" style="width:auto; padding:0.4rem 1.2rem; background:#2ecc71; color:white;">Save</button>
          <button class="btn" onclick="saveAllAttendance('final')" style="width:auto; padding:0.4rem 1.2rem; background:#e67e22; color:white;">Final Save</button>
        @elseif($submission->status === 'PARTIAL_SAVED')
          <button class="btn" onclick="saveAllAttendance('partial')" style="width:auto; padding:0.4rem 1.2rem; background:#2ecc71; color:white;">Save Changes</button>
          <button class="btn" onclick="saveAllAttendance('final')" style="width:auto; padding:0.4rem 1.2rem; background:#e67e22; color:white;">Final Save</button>
        @elseif($isSuperAdmin)
          <button class="btn" onclick="saveAllAttendance('final')" style="width:auto; padding:0.4rem 1.5rem; background:#e67e22; color:white;">Final Save</button>
        @endif
      @endif
    </div>
  </div>


  <form id="bulk-attendance-form">
    @php
      $groupedWorkers = $workers->groupBy(function($w) {
          return $w->department ? $w->department->name : 'General';
      });
      $globalIndex = 0;
    @endphp

    @foreach($groupedWorkers as $deptName => $deptWorkers)
    <div class="department-group" data-group-dept="{{ strtolower($deptName) }}" style="margin-top:1.5rem;">
      <h3 style="margin-bottom:1rem; border-bottom:2px solid #eee; padding-bottom:0.5rem; color:#555;">🏢 {{ $deptName }}</h3>
      
      <!-- Employee Cards Grid -->
      <div class="workersGrid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(300px, 1fr)); gap:1rem;">
        @foreach($deptWorkers as $w)
          @php
            $index = $globalIndex++;
            $att = $w->attendances->first();
            $status = $att ? $att->status : 'ABSENT';
            $shift = $att ? ($att->shift_type ?? $w->shift_type) : $w->shift_type;
            $in = $att?->in_time ? date('h:i', strtotime($att->in_time)) : '';
            $out = $att?->out_time ? date('h:i', strtotime($att->out_time)) : '';
            $bin = $att?->break_in ? date('h:i', strtotime($att->break_in)) : '';
            $bout = $att?->break_out ? date('h:i', strtotime($att->break_out)) : '';
            
            $otUt = $att ? ($att->ot_ut ?? 'NONE') : 'NONE';
            $otUtHours = ($att && $att->ot_ut_hours > 0) ? (float)$att->ot_ut_hours : '';
            $advance = ($att && $att->advance > 0) ? (float)$att->advance : '';
            $isFinished = $att ? ($att->is_finished ? true : false) : false;
            
            $isAdmin = $canEditDaily;
            $disableInputs = $isLocked || !empty($isReadOnly); // Locked if SUBMITTED or read-only mode
            $isFixedSalary = in_array(strtoupper($w->salary_type ?? ''), ['FIXED_MONTHLY', 'FIX_MONTHLY', 'FIXED', 'FIXED_SALARY']);
            $rawSalType = strtoupper(trim((string)($w->salary_type ?? 'DAILY')));
            if (empty($rawSalType)) {
                $rawSalType = 'DAILY';
            }

            $isMukadam = ($rawSalType === 'LABOUR_MUKADAM' || strtolower($deptName) === 'mukadam' || stripos($w->department->name ?? '', 'MUKADAM') !== false);

            if ($isMukadam || $rawSalType === 'LABOUR_MUKADAM') {
                $salaryBadgeLabel = 'PER LABOUR SALARY';
                $salaryBadgeStyle = 'background:#fef3c7; color:#b45309; border:1px solid #fde68a;';
            } elseif (in_array($rawSalType, ['FIXED_MONTHLY', 'FIX_MONTHLY', 'FIXED', 'FIXED_SALARY'])) {
                $salaryBadgeLabel = 'FIXED SALARY';
                $salaryBadgeStyle = 'background:#e0f2fe; color:#0369a1; border:1px solid #bae6fd;';
            } elseif ($rawSalType === 'MONTHLY') {
                $salaryBadgeLabel = 'MONTHLY';
                $salaryBadgeStyle = 'background:#f3e8ff; color:#7e22ce; border:1px solid #e9d5ff;';
            } elseif ($rawSalType === 'DAILY') {
                $salaryBadgeLabel = 'DAILY';
                $salaryBadgeStyle = 'background:#ecfdf5; color:#047857; border:1px solid #a7f3d0;';
            } else {
                $salaryBadgeLabel = str_replace('_', ' ', $rawSalType);
                $salaryBadgeStyle = 'background:#f1f5f9; color:#475569; border:1px solid #cbd5e1;';
            }
          @endphp
        
        <div class="card worker-card" style="padding:1rem; border-left:4px solid {{ $status === 'ABSENT' ? '#e74c3c' : '#2ecc71' }};" data-name="{{ strtolower($w->name) }}" data-dept="{{ strtolower($w->department->name ?? '') }}" data-salary="{{ strtolower($salaryBadgeLabel) }}">
          <input type="hidden" name="attendances[{{$index}}][worker_id]" value="{{ $w->id }}">
          
          <!-- Header -->
          <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:1rem; border-bottom:1px solid #eee; padding-bottom:0.5rem;">
            <div>
              <div style="font-weight:bold; font-size:1.1rem;">{{ $w->name }}</div>
              <div style="font-size:0.85rem; color:var(--text-muted); display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:2px;">
                <span>{{ $w->department->name ?? 'N/A' }}</span>
                <span style="font-size:0.68rem; font-weight:700; padding:1px 6px; border-radius:4px; {{ $salaryBadgeStyle }}">{{ $salaryBadgeLabel }}</span>
              </div>
            </div>
            <div style="text-align:right;">
              <div class="status-badge" style="background: {{ $status === 'ABSENT' ? '#e74c3c' : '#2ecc71' }}; color:white; padding:4px 8px; border-radius:4px; font-size:0.75rem; font-weight:bold; display:inline-block; margin-bottom:4px;">
                {{ $status }}
              </div>
              <div class="shift-badge" style="font-size:0.75rem; color:var(--text-muted);">
                @if($shift === 'DAY') ☀ Day 9-6 @elseif($shift === 'NIGHT') 🌙 Night 9-6 @else ⚙ Custom @endif
              </div>
              <div style="margin-top:4px; font-size:0.8rem;">
              </div>
            </div>
          </div>

          <!-- Row 1: Status (or No. of Workers for Mukadam) | Shift -->
          <div style="display:flex; gap:10px; margin-bottom:0.75rem;">
            @if(strtolower($deptName) === 'mukadam' || $w->salary_type === 'LABOUR_MUKADAM')
            <input type="hidden" name="attendances[{{$index}}][status]" class="status-select" value="PRESENT">
            <div style="flex:1;">
              <label style="font-size:0.8rem; color:var(--text-muted); display:block;">No. of Workers *</label>
              <input type="number" name="attendances[{{$index}}][num_workers]" value="{{ ($att && $att->num_workers > 0) ? $att->num_workers : '' }}" min="0" step="any" inputmode="decimal" class="num-workers-input" placeholder="Enter count" onwheel="this.blur()" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px;">
            </div>
            @else
            <div style="flex:1;">
              <label style="font-size:0.8rem; color:var(--text-muted); display:block;">Status</label>
              <select name="attendances[{{$index}}][status]" class="status-select" onchange="handleStatusChange(this)" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px;">
                  <option value="PRESENT" {{ $status=='PRESENT'?'selected':'' }}>PRESENT (1)</option>
                  <option value="ABSENT" {{ $status=='ABSENT'?'selected':'' }}>ABSENT (0)</option>
                  <option value="HALF" {{ $status=='HALF'?'selected':'' }}>HALF (0.5)</option>
                  <option value="PRESENT + HALF" {{ $status=='PRESENT + HALF'?'selected':'' }}>PRESENT + HALF (1.5)</option>
                  <option value="DOUBLE" {{ $status=='DOUBLE'?'selected':'' }}>DOUBLE (2)</option>
                  <option value="SUNDAY" {{ $status=='SUNDAY'?'selected':'' }}>SUNDAY (1)</option>
                  <option value="HALF (OFF)" {{ $status=='HALF (OFF)'?'selected':'' }}>HALF (OFF) (1.5)</option>
                  <option value="PRESENT (OFF)" {{ $status=='PRESENT (OFF)'?'selected':'' }}>PRESENT (OFF) (2)</option>
                  <option value="PR. + HALF (OFF)" {{ $status=='PR. + HALF (OFF)'?'selected':'' }}>PR. + HALF (OFF) (2.5)</option>
                  <option value="DOUBLE (OFF)" {{ $status=='DOUBLE (OFF)'?'selected':'' }}>DOUBLE (OFF) (3)</option>
                  <option value="HOLIDAY" {{ $status=='HOLIDAY'?'selected':'' }}>HOLIDAY (1)</option>
                  <option value="PAID LEAVE" {{ $status=='PAID LEAVE'?'selected':'' }}>PAID LEAVE (1)</option>
              </select>
            </div>
            @endif
            <div style="flex:1; display:{{ in_array($status, ['ABSENT', 'HOLIDAY', 'SUNDAY', 'PAID LEAVE']) ? 'none' : 'block' }};" class="extra-field-block">
              <label style="font-size:0.8rem; color:var(--text-muted); display:block;">Shift</label>
              <select name="attendances[{{$index}}][shift_type]" class="shift-select" onchange="handleShiftChange(this)" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px;">
                  <option value="DAY" {{ $shift=='DAY'?'selected':'' }}>Day Shift</option>
                  <option value="NIGHT" {{ $shift=='NIGHT'?'selected':'' }}>Night Shift</option>
                  <option value="CUSTOM" {{ $shift=='CUSTOM'?'selected':'' }}>Custom</option>
              </select>
            </div>
          </div>

          <!-- Row 2: In Time | Out Time -->
          <div class="extra-field-flex" style="display:{{ in_array($status, ['ABSENT', 'HOLIDAY', 'SUNDAY', 'PAID LEAVE']) ? 'none' : 'flex' }}; gap:10px; margin-bottom:0.75rem;">
            <div style="flex:1;">
              <label class="label-in" style="font-size:0.8rem; color:var(--text-muted); display:block;">In Time</label>
              <div style="position:relative; display:flex; align-items:center;">
                <input type="text" name="attendances[{{$index}}][in_time]" value="{{ $in }}" placeholder="--:--" class="time-in" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px; padding-right:2.2rem;">
                <span class="am-pm-in-badge" style="position:absolute; right:8px; font-size:0.75rem; font-weight:bold; color:var(--primary); pointer-events:none; background:#f0f0f0; padding:2px 4px; border-radius:3px;">AM</span>
              </div>
            </div>
            <div style="flex:1;">
              <label class="label-out" style="font-size:0.8rem; color:var(--text-muted); display:block;">Out Time</label>
              <div style="position:relative; display:flex; align-items:center;">
                <input type="text" name="attendances[{{$index}}][out_time]" value="{{ $out }}" placeholder="--:--" class="time-out" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px; padding-right:2.2rem;">
                <span class="am-pm-out-badge" style="position:absolute; right:8px; font-size:0.75rem; font-weight:bold; color:var(--primary); pointer-events:none; background:#f0f0f0; padding:2px 4px; border-radius:3px;">PM</span>
              </div>
            </div>
          </div>

          <!-- Row 3: Break / Night Shift -->
          <div class="row-3 extra-field-flex" style="display:{{ (!in_array($status, ['ABSENT', 'HOLIDAY', 'SUNDAY', 'PAID LEAVE']) && ($shift === 'CUSTOM' || in_array($status, ['DOUBLE', 'DOUBLE (OFF)']))) ? 'flex' : 'none' }}; gap:10px; margin-bottom:0.75rem;">
            <div style="flex:1;">
              <label class="label-bin" style="font-size:0.8rem; color:var(--text-muted); display:block;">Night In Time</label>
              <div style="position:relative; display:flex; align-items:center;">
                <input type="text" name="attendances[{{$index}}][break_in]" value="{{ $bin }}" placeholder="--:--" class="time-bin" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px; padding-right:2.2rem;">
                <span class="am-pm-bin-badge" style="position:absolute; right:8px; font-size:0.75rem; font-weight:bold; color:var(--primary); pointer-events:none; background:#f0f0f0; padding:2px 4px; border-radius:3px;">PM</span>
              </div>
            </div>
            <div style="flex:1;">
              <label class="label-bout" style="font-size:0.8rem; color:var(--text-muted); display:block;">Night Out Time</label>
              <div style="position:relative; display:flex; align-items:center;">
                <input type="text" name="attendances[{{$index}}][break_out]" value="{{ $bout }}" placeholder="--:--" class="time-bout" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px; padding-right:2.2rem;">
                <span class="am-pm-bout-badge" style="position:absolute; right:8px; font-size:0.75rem; font-weight:bold; color:var(--primary); pointer-events:none; background:#f0f0f0; padding:2px 4px; border-radius:3px;">AM</span>
              </div>
            </div>
          </div>

          @if(!$isFixedSalary)
          <!-- Row 4: OT/UT | OT/UT Hours -->
          <div class="extra-field-flex" style="display:{{ in_array($status, ['ABSENT', 'HOLIDAY', 'SUNDAY', 'PAID LEAVE']) ? 'none' : 'flex' }}; gap:10px; margin-bottom:0.75rem;">
            <div style="flex:1;">
              <label style="font-size:0.8rem; color:var(--text-muted); display:block;">OT / UT</label>
              <select name="attendances[{{$index}}][ot_ut]" class="ot-select" onchange="handleOTUTChange(this)" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px;">
                  <option value="NONE" {{ $otUt=='NONE'?'selected':'' }}>None</option>
                  <option value="OT" {{ $otUt=='OT'?'selected':'' }}>OT - Overtime</option>
                  <option value="UT" {{ $otUt=='UT'?'selected':'' }}>UT - Undertime</option>
              </select>
            </div>
            <div style="flex:1;" class="ot-hours-container" style="display: {{ $otUt !== 'NONE' ? 'block' : 'none' }};">
              <label class="ot-label" style="font-size:0.8rem; color:var(--text-muted); display:block;">{{ $otUt === 'UT' ? 'UT Hours' : 'OT Hours' }}</label>
              <div style="position:relative; width:100%;">
                <span class="ot-sign" style="position:absolute; left:8px; top:50%; transform:translateY(-50%); font-weight:bold; color:{{ $otUt === 'UT' ? '#e74c3c' : '#2ecc71' }}; pointer-events:none; font-size:1.1rem;">{{ $otUt === 'UT' ? '-' : '+' }}</span>
                <input type="number" name="attendances[{{$index}}][ot_ut_hours]" value="{{ $otUtHours }}" step="0.5" min="0" class="ot-hours" onwheel="this.blur()" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; padding-left:22px; border:1px solid #ccc; border-radius:4px;">
              </div>
            </div>
          </div>
          @else
          <input type="hidden" name="attendances[{{$index}}][ot_ut]" value="NONE">
          <input type="hidden" name="attendances[{{$index}}][ot_ut_hours]" value="0">
          @endif

          <!-- Row 5: Advance -->
          <div class="extra-field-flex" style="display:{{ in_array($status, ['ABSENT', 'HOLIDAY', 'SUNDAY', 'PAID LEAVE']) ? 'none' : 'flex' }}; gap:10px; margin-bottom:0.5rem;">
            <div style="flex:1;">
              <label style="font-size:0.8rem; color:var(--text-muted); display:block;">Advance (₹)</label>
              <input type="number" name="attendances[{{$index}}][advance]" value="{{ $advance }}" min="0" step="1" class="advance-input" onwheel="this.blur()" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px;">
            </div>
            @if(strtolower($deptName) !== 'mukadam' && $w->salary_type !== 'LABOUR_MUKADAM')
            <div style="flex:1; display:none;"></div>
            @endif
          </div>

          <!-- Row 6: Remark -->
          <div class="extra-field-block" style="display:{{ in_array($status, ['ABSENT', 'HOLIDAY', 'SUNDAY', 'PAID LEAVE']) ? 'none' : 'block' }}; margin-bottom:0.5rem;">
            <label style="font-size:0.8rem; color:var(--text-muted); display:block;">Remark</label>
            <input type="text" name="attendances[{{$index}}][remark]" value="{{ $att->remark ?? '' }}" class="remark-input" {{ $disableInputs ? 'disabled' : '' }} style="width:100%; padding:0.4rem; border:1px solid #ccc; border-radius:4px;">
          </div>
          
        </div>
        @endforeach
      </div>
    </div>
    @endforeach
  </form>
</div>

<script>
const csrfToken = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
// Filter by name or department
function filterWorkers() {
    const term = document.getElementById('workerSearch').value.toLowerCase();
    const deptFilter = document.getElementById('deptFilter').value.toLowerCase();
    
    document.querySelectorAll('.department-group').forEach(group => {
        let hasVisibleCards = false;
        const groupDept = group.getAttribute('data-group-dept');
        
        group.querySelectorAll('.worker-card').forEach(card => {
            const name = card.getAttribute('data-name') || '';
            const dept = card.getAttribute('data-dept') || '';
            const salary = card.getAttribute('data-salary') || '';
            
            let matchesTerm = name.includes(term) || dept.includes(term) || salary.includes(term);
            let matchesDept = deptFilter === "" || groupDept === deptFilter;
            
            if (matchesTerm && matchesDept) {
                card.style.display = 'block';
                hasVisibleCards = true;
            } else {
                card.style.display = 'none';
            }
        });
        
        group.style.display = hasVisibleCards ? 'block' : 'none';
    });
}

// Handle Status Change
function handleStatusChange(selectEl) {
    const card = selectEl.closest('.worker-card');
    const inputs = card.querySelectorAll('.time-in, .time-out, .time-bin, .time-bout');
    const badge = card.querySelector('.status-badge');
    const val = selectEl.value;

    // Update border color
    let color = (val === 'ABSENT') ? '#e74c3c' : '#2ecc71';

    card.style.borderLeftColor = color;
    badge.style.background = color;
    badge.innerText = val.replace('_', ' ');

    const extraBlocks = card.querySelectorAll('.extra-field-block');
    const extraFlexes = card.querySelectorAll('.extra-field-flex');
    const isDouble = (val === 'DOUBLE' || val === 'DOUBLE (OFF)');
    const labelIn = card.querySelector('.label-in');
    const labelOut = card.querySelector('.label-out');

    if (val === 'ABSENT' || val === 'HOLIDAY' || val === 'SUNDAY' || val === 'PAID LEAVE') {
        extraBlocks.forEach(f => f.style.display = 'none');
        extraFlexes.forEach(f => f.style.display = 'none');
        inputs.forEach(i => { i.value = ''; i.disabled = true; });
    } else {
        extraBlocks.forEach(f => f.style.display = 'block');
        extraFlexes.forEach(f => {
            if (f.classList.contains('row-3')) {
                const shiftVal = card.querySelector('.shift-select').value;
                f.style.display = (shiftVal === 'CUSTOM' || isDouble) ? 'flex' : 'none';
            } else {
                f.style.display = 'flex';
            }
        });
        inputs.forEach(i => { i.disabled = false; });

        if (isDouble) {
            if (labelIn) labelIn.innerText = 'Day In Time';
            if (labelOut) labelOut.innerText = 'Day Out Time';
            const inTime = card.querySelector('.time-in');
            const outTime = card.querySelector('.time-out');
            const binTime = card.querySelector('.time-bin');
            const boutTime = card.querySelector('.time-bout');
            if (outTime && outTime.value && binTime && !binTime.value) {
                binTime.value = outTime.value;
            }
            if (inTime && inTime.value && boutTime && !boutTime.value) {
                boutTime.value = inTime.value;
            }
        }
    }
}

// Handle Shift Change
function handleShiftChange(selectEl) {
    const card = selectEl.closest('.worker-card');
    const badge = card.querySelector('.shift-badge');
    const val = selectEl.value;
    const statusVal = card.querySelector('.status-select')?.value;
    const isDouble = (statusVal === 'DOUBLE' || statusVal === 'DOUBLE (OFF)');
    
    const inTime = card.querySelector('.time-in');
    const outTime = card.querySelector('.time-out');
    
    const labelIn = card.querySelector('.label-in');
    const labelOut = card.querySelector('.label-out');
    const row3 = card.querySelector('.row-3');
    
    if (val === 'DAY') {
        badge.innerText = '☀ Day 9-6';
        labelIn.innerText = isDouble ? 'Day In Time' : 'In Time';
        labelOut.innerText = isDouble ? 'Day Out Time' : 'Out Time';
        row3.style.display = isDouble ? 'flex' : 'none';
        inTime.value = '';
        outTime.value = '';
    } else if (val === 'NIGHT') {
        badge.innerText = '🌙 Night 9-6';
        labelIn.innerText = isDouble ? 'Night In Time' : 'In Time';
        labelOut.innerText = isDouble ? 'Night Out Time' : 'Out Time';
        row3.style.display = isDouble ? 'flex' : 'none';
        inTime.value = '';
        outTime.value = '';
    } else {
        badge.innerText = '⚙ Custom';
        labelIn.innerText = 'Day In Time';
        labelOut.innerText = 'Day Out Time';
        row3.style.display = 'flex';
        if (!inTime.value) inTime.value = '';
        if (!outTime.value) outTime.value = '';
        const binTime = card.querySelector('.time-bin');
        const boutTime = card.querySelector('.time-bout');
        if (binTime && !binTime.value) binTime.value = '';
        if (boutTime && !boutTime.value) boutTime.value = '';
    }
    
    updateShiftBadges(card, val);
}

// Handle OT/UT Change
function handleOTUTChange(selectEl) {
    const card = selectEl.closest('.worker-card');
    const container = card.querySelector('.ot-hours-container');
    const label = card.querySelector('.ot-label');
    const sign = card.querySelector('.ot-sign');
    const input = card.querySelector('.ot-hours');
    const val = selectEl.value;

    if (val === 'NONE') {
        container.style.display = 'none';
        if (input) input.value = '';
    } else {
        container.style.display = 'block';
        label.innerText = val === 'UT' ? 'UT Hours' : 'OT Hours';
        sign.innerText = val === 'UT' ? '-' : '+';
        sign.style.color = val === 'UT' ? '#e74c3c' : '#2ecc71';
        if (input && (input.value === '0' || input.value === '0.0' || input.value === '0.00')) {
            input.value = '';
        }
    }
}

// Prevent wheel scrolling on number inputs from modifying values
document.addEventListener('wheel', function(e) {
    if (e.target.tagName === 'INPUT' && e.target.type === 'number') {
        e.target.blur();
    }
}, { passive: true });

// Helper to update AM/PM badges dynamically based on selected shift
function updateShiftBadges(card, val) {
    const binBadge = card.querySelector('.am-pm-bin-badge');
    const boutBadge = card.querySelector('.am-pm-bout-badge');
    const inBadge = card.querySelector('.am-pm-in-badge');
    const outBadge = card.querySelector('.am-pm-out-badge');
    
    if (val === 'DAY') {
        if (inBadge) inBadge.innerText = 'AM';
        if (outBadge) outBadge.innerText = 'PM';
    } else if (val === 'NIGHT') {
        if (inBadge) inBadge.innerText = 'PM';
        if (outBadge) outBadge.innerText = 'AM';
    } else { // CUSTOM
        if (inBadge) inBadge.innerText = 'AM';
        if (outBadge) outBadge.innerText = 'PM';
        if (binBadge) binBadge.innerText = 'PM';
        if (boutBadge) boutBadge.innerText = 'AM';
    }
}

// Initialize states
document.querySelectorAll('.status-select').forEach(sel => handleStatusChange(sel));
document.querySelectorAll('.ot-select').forEach(sel => handleOTUTChange(sel));
document.querySelectorAll('.shift-select').forEach(sel => updateShiftBadges(sel.closest('.worker-card'), sel.value));

// Mark All Present
function markAllPresent() {
    document.querySelectorAll('.worker-card').forEach(card => {
        const status = card.querySelector('.status-select');
        status.value = 'PRESENT';
        handleStatusChange(status);

        const shift = card.querySelector('.shift-select');
        // We do not overwrite shift type if it's already set, but we set the defaults based on it
        handleShiftChange(shift);
    });
}

// Save All via AJAX
function saveAllAttendance(mode = 'partial') {
    if (window.isReadOnly) {
        return Swal.fire('View-Only Mode', 'You have View-Only permission for Attendance Daily Entry. Saving attendance is disabled.', 'warning');
    }

    if (mode === 'final') {
        Swal.fire({
            title: 'Are you sure for final save of date {{ \Carbon\Carbon::parse($date)->format('d-m-Y') }} attendance?',
            text: "You won't be able to edit attendance for date {{ \Carbon\Carbon::parse($date)->format('d-m-Y') }} after this.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#e67e22',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Yes, Final Save',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                executeSaveAttendance(mode);
            }
        });
    } else {
        executeSaveAttendance(mode);
    }
}

function executeSaveAttendance(mode) {
    const form = document.getElementById('bulk-attendance-form');
    const formData = new FormData(form);
    
    // Structure the data array
    const data = { date: '{{ $date }}', save_mode: mode, attendances: [] };
    
    document.querySelectorAll('.worker-card').forEach((card, i) => {
        const shiftVal = formData.get(`attendances[${i}][shift_type]`);
        
        let inTime = formData.get(`attendances[${i}][in_time]`);
        let outTime = formData.get(`attendances[${i}][out_time]`);
        let breakIn = formData.get(`attendances[${i}][break_in]`);
        let breakOut = formData.get(`attendances[${i}][break_out]`);
        const statusVal = formData.get(`attendances[${i}][status]`);
        const isDouble = (statusVal === 'DOUBLE' || statusVal === 'DOUBLE (OFF)');

        if (isDouble) {
            if (!breakIn && outTime) {
                breakIn = outTime;
            }
            if (!breakOut && inTime) {
                breakOut = inTime;
            }
        }
        
        if (inTime) {
            let suffix = (shiftVal === 'NIGHT') ? ' PM' : ' AM';
            if (!inTime.toUpperCase().includes('AM') && !inTime.toUpperCase().includes('PM')) {
                inTime = inTime + suffix;
            }
        }
        if (outTime) {
            let suffix = (shiftVal === 'NIGHT') ? ' AM' : ' PM';
            if (!outTime.toUpperCase().includes('AM') && !outTime.toUpperCase().includes('PM')) {
                outTime = outTime + suffix;
            }
        }
        if (breakIn) {
            let suffix = ' PM';
            if (!breakIn.toUpperCase().includes('AM') && !breakIn.toUpperCase().includes('PM')) {
                breakIn = breakIn + suffix;
            }
        }
        if (breakOut) {
            let suffix = ' AM';
            if (!breakOut.toUpperCase().includes('AM') && !breakOut.toUpperCase().includes('PM')) {
                breakOut = breakOut + suffix;
            }
        }

        data.attendances.push({
            worker_id: formData.get(`attendances[${i}][worker_id]`),
            status: formData.get(`attendances[${i}][status]`),
            shift_type: shiftVal,
            in_time: inTime,
            out_time: outTime,
            break_in: breakIn,
            break_out: breakOut,
            ot_ut: formData.get(`attendances[${i}][ot_ut]`),
            ot_ut_hours: formData.get(`attendances[${i}][ot_ut_hours]`),
            advance: formData.get(`attendances[${i}][advance]`),
            num_workers: formData.get(`attendances[${i}][num_workers]`),
            remark: formData.get(`attendances[${i}][remark]`),
        });
    });

    Swal.fire({
        title: mode === 'final' ? 'Finalizing Records...' : 'Saving Records...',
        text: 'Please wait...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    fetch(window.location.href.split('?')[0], {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || csrfToken },
        body: JSON.stringify(data)
    }).then(r=>r.json()).then(d=>{
        if(d.success) {
            Swal.fire('Saved!', d.message, 'success').then(() => {
                window.location.reload();
            });
        }
        else Swal.fire('Error', d.message, 'error');
    }).catch(e => {
        Swal.fire('Error', 'An unexpected error occurred.', 'error');
    });
}

// Automatically format time inputs to HH:MM format as typed
document.addEventListener('input', function(e) {
    const target = e.target;
    if (target.classList.contains('time-in') || 
        target.classList.contains('time-out') || 
        target.classList.contains('time-bin') || 
        target.classList.contains('time-bout')) {
        
        let val = target.value.replace(/[^0-9:]/g, ''); // Keep only numbers and colons
        
        // Auto-insert colon after 2 digits if they type numbers (e.g. 1030 -> 10:30)
        if (val.length === 4 && !val.includes(':')) {
            val = val.substring(0, 2) + ':' + val.substring(2);
        }
        
        if (val.length > 5) {
            val = val.substring(0, 5);
        }
        
        target.value = val;
    }
});

document.addEventListener('blur', function(e) {
    const target = e.target;
    if (target.classList.contains('time-in') || 
        target.classList.contains('time-out') || 
        target.classList.contains('time-bin') || 
        target.classList.contains('time-bout')) {
        
        let val = target.value.trim();
        if (!val) return;
        
        let clean = val.replace(/[^0-9]/g, '');
        
        if (val.includes(':')) {
            let parts = val.split(':');
            let hr = parts[0].padStart(2, '0');
            let min = (parts[1] || '').padEnd(2, '0').substring(0, 2);
            
            let hrInt = parseInt(hr, 10);
            let minInt = parseInt(min, 10);
            if (hrInt >= 0 && hrInt < 24 && minInt >= 0 && minInt < 60) {
                target.value = `${hr}:${min}`;
            } else {
                target.value = '';
                Swal.fire({
                    icon: 'warning',
                    title: 'Invalid Time Format',
                    text: 'Please enter a valid time between 00:00 and 23:59.',
                    timer: 2000,
                    showConfirmButton: false
                });
            }
        } else if (clean.length > 0) {
            let hr = '00';
            let min = '00';
            if (clean.length === 1 || clean.length === 2) {
                hr = clean.padStart(2, '0');
            } else if (clean.length === 3) {
                hr = ('0' + clean.substring(0, 1));
                min = clean.substring(1);
            } else if (clean.length >= 4) {
                hr = clean.substring(0, 2);
                min = clean.substring(2, 4);
            }
            
            let hrInt = parseInt(hr, 10);
            let minInt = parseInt(min, 10);
            if (hrInt >= 0 && hrInt < 24 && minInt >= 0 && minInt < 60) {
                target.value = `${hr}:${min}`;
            } else {
                target.value = '';
                Swal.fire({
                    icon: 'warning',
                    title: 'Invalid Time Format',
                    text: 'Please enter a valid time between 00:00 and 23:59.',
                    timer: 2000,
                    showConfirmButton: false
                });
            }
        } else {
            target.value = '';
        }
    }
}, true);
</script>
@endsection
