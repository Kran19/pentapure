@extends('layouts.admin')

@section('content')
<style>
.cashier-overview-page .card {
  border: 1.5px solid #000000 !important;
}
.cashier-overview-page .cashier-kpi-card {
  border-top: 1.5px solid #000000 !important;
  border-right: 1.5px solid #000000 !important;
  border-bottom: 1.5px solid #000000 !important;
  border-left-width: 4px !important;
  border-left-style: solid !important;
}
</style>
<div class="cashier-overview-page" style="padding: 1.5rem;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem; flex-wrap:wrap; gap:1rem;">
        <h2 style="margin:0;">💰 Cashier Overview</h2>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center;">
            <button class="btn btn-secondary" onclick="location.reload()" style="width:auto; padding:0.6rem 1rem;">🔄 Refresh</button>
            @if(empty($isReadOnly))
                <input type="file" id="cashier-bulk-restore-bills-input" accept=".zip,.jpg,.jpeg,.png,.webp,.gif,.pdf,image/*,application/pdf" multiple style="display:none;" onchange="restoreCashierBillArchiveUpload(event)">
                <button type="button" class="btn btn-sm" onclick="recoverOldBillsPrompt()" style="width:auto; padding:0.6rem 1rem; background:#2563eb; color:#fff !important; border:none; border-radius:6px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:0.4rem;" title="Scan MySQL backups, bill vaults, and server disk to recover missing bill images">
                    🔄 Recover Bills
                </button>
                <button type="button" class="btn btn-sm" onclick="document.getElementById('cashier-bulk-restore-bills-input').click()" style="width:auto; padding:0.6rem 1rem; background:#0284c7; color:#fff !important; border:none; border-radius:6px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:0.4rem;" title="Upload Hostinger bills backup .zip or bill image/PDF files to restore missing bills permanently">
                    📦 Restore Bill Backup
                </button>
            @endif
            <a href="{{ route(request()->segment(1) . '.cashier.logs') }}" class="btn" style="width:auto; padding:0.6rem 1rem; background-color:#eab308 !important; color:#000000 !important; font-weight:700; text-decoration:none; display:flex; align-items:center; gap:5px; border-radius:12px;" onmouseover="this.style.backgroundColor='#ca8a04'" onmouseout="this.style.backgroundColor='#eab308'">
                📝 View Edit Logs
            </a>
            <button type="button" class="btn" onclick="exportCashierOverviewPdf('{{ route(request()->segment(1) . '.cashier_overview.pdf') }}', this)" style="width:auto; padding:0.6rem 1rem; display:flex; align-items:center; gap:5px; cursor:pointer;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                Export PDF
            </button>
        </div>
    </div>

    @php
        $dateRange = $pageData['dateRange'] ?? (request('range') ?: (request('start') || request('end') || request('date_from') || request('date_to') ? 'custom' : 'all'));
        $startDate = $pageData['startDate'] ?? (request('start') ?: request('date_from'));
        $endDate = $pageData['endDate'] ?? (request('end') ?: request('date_to'));
        $currentStatus = strtoupper(trim((string)(request('type') ?: request('status'))));
    @endphp

    <!-- Filter Card: Date Range, Cashier & Status Filter -->
    <div class="card cashier-filter-card" style="padding:1rem 1.2rem; margin-bottom:1.5rem; background:var(--bg-card); border:1.5px solid #000000; border-radius:10px;">
        <form method="GET" action="{{ url()->current() }}" id="cashierOverviewFilterForm" style="display:flex; flex-direction:column; gap:0.9rem;">
            <div style="display:flex; align-items:center; gap:1.2rem; flex-wrap:wrap;">
                
                <!-- 1st: Date Range Filter -->
                <div style="display:flex; align-items:center; gap:0.6rem; flex:1 1 200px;">
                    <label for="date_range_select" style="font-weight:600; font-size:0.85rem; color:var(--text-muted); white-space:nowrap; margin:0;">📅 DATE RANGE:</label>
                    <select name="range" id="date_range_select" onchange="this.form.submit()" style="width:100%; padding:0.6rem 0.9rem; border-radius:8px; font-size:0.9rem; border:1px solid var(--border-soft); background:var(--bg-hover); color:var(--text-main); font-weight:600; outline:none;">
                        <option value="all" {{ $dateRange === 'all' ? 'selected' : '' }}>UP TO DATE</option>
                        <option value="today" {{ $dateRange === 'today' ? 'selected' : '' }}>TODAY</option>
                        <option value="yesterday" {{ $dateRange === 'yesterday' ? 'selected' : '' }}>YESTERDAY</option>
                        <option value="this_week" {{ $dateRange === 'this_week' ? 'selected' : '' }}>THIS WEEK</option>
                        <option value="last_week" {{ $dateRange === 'last_week' ? 'selected' : '' }}>LAST WEEK</option>
                        <option value="this_month" {{ $dateRange === 'this_month' ? 'selected' : '' }}>THIS MONTH</option>
                        <option value="last_month" {{ $dateRange === 'last_month' ? 'selected' : '' }}>LAST MONTH</option>
                        <option value="custom" {{ $dateRange === 'custom' ? 'selected' : '' }}>CUSTOM RANGE</option>
                    </select>
                </div>

                <!-- 2nd: Select Cashier -->
                <div style="display:flex; align-items:center; gap:0.6rem; flex:1 1 220px;">
                    <label for="cashier_id_select" style="font-weight:600; font-size:0.85rem; color:var(--text-muted); white-space:nowrap; margin:0;">👤 CASHIER:</label>
                    <select name="cashier_id" id="cashier_id_select" onchange="this.form.submit()" style="width:100%; padding:0.6rem 0.9rem; border-radius:8px; font-size:0.9rem; border:1px solid var(--border-soft); background:var(--bg-hover); color:var(--text-main); font-weight:600; outline:none;">
                        <option value="">-- ALL CASHIERS --</option>
                        @if(!empty($pageData['cashiers']))
                            @foreach($pageData['cashiers'] as $c)
                                <option value="{{ $c->id }}" {{ request('cashier_id') == $c->id ? 'selected' : '' }}>
                                    {{ strtoupper($c->name) }} @if($c->username)({{ strtoupper($c->username) }})@endif
                                </option>
                            @endforeach
                        @endif
                    </select>
                </div>

                <!-- 3rd: Status Filter (All, In, Out) -->
                <div style="display:flex; align-items:center; gap:0.6rem; flex:1 1 180px;">
                    <label for="status_select" style="font-weight:600; font-size:0.85rem; color:var(--text-muted); white-space:nowrap; margin:0;">📊 STATUS:</label>
                    <select name="type" id="status_select" onchange="this.form.submit()" style="width:100%; padding:0.6rem 0.9rem; border-radius:8px; font-size:0.9rem; border:1px solid var(--border-soft); background:var(--bg-hover); color:var(--text-main); font-weight:600; outline:none;">
                        <option value="" {{ empty($currentStatus) ? 'selected' : '' }}>-- ALL (IN & OUT) --</option>
                        <option value="IN" {{ $currentStatus === 'IN' ? 'selected' : '' }}>🟢 IN (CASH IN)</option>
                        <option value="OUT" {{ $currentStatus === 'OUT' ? 'selected' : '' }}>🔴 OUT (CASH OUT)</option>
                    </select>
                </div>

                @if(($dateRange && $dateRange !== 'all') || request('cashier_id') || request('type') || request('status') || request('start') || request('end'))
                    <a href="{{ url()->current() }}" class="btn btn-secondary" style="width:auto; padding:0.55rem 1rem; font-size:0.85rem; text-decoration:none; white-space:nowrap;">✕ Clear Filter</a>
                @endif
            </div>

            <!-- Custom Date Range Row (visible when 'custom' is selected) -->
            @if($dateRange === 'custom')
                <div style="display:flex; gap:12px; align-items:center; flex-wrap:wrap; padding-top:0.6rem; border-top:1px dashed var(--border-soft);">
                    <div style="display:flex; align-items:center; gap:8px; flex:1 1 200px;">
                        <label style="font-weight:600; font-size:0.82rem; color:var(--text-muted); white-space:nowrap; margin:0;">FROM DATE:</label>
                        <input type="date" name="start" value="{{ $startDate }}" onchange="this.form.submit()" title="From Date"
                            style="width:100%; padding:0.55rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft); background:var(--bg-hover); color:var(--text-main); font-size:0.88rem; outline:none;">
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex:1 1 200px;">
                        <label style="font-weight:600; font-size:0.82rem; color:var(--text-muted); white-space:nowrap; margin:0;">TO DATE:</label>
                        <input type="date" name="end" value="{{ $endDate }}" onchange="this.form.submit()" title="To Date"
                            style="width:100%; padding:0.55rem 0.8rem; border-radius:8px; border:1px solid var(--border-soft); background:var(--bg-hover); color:var(--text-main); font-size:0.88rem; outline:none;">
                    </div>
                </div>
            @endif
        </form>
    </div>

    @php
        $summary = $pageData['summary'];
        $hasOpening = !empty($summary['hasOpeningBalance']);
        $openingBal = (float) ($summary['openingBalance'] ?? 0);
        $periodNet  = (float) ($summary['balance'] ?? 0);
        $closingBal = (float) ($summary['closingBalance'] ?? $periodNet);
        $fmtInr = function ($amount) {
            $val = (float) $amount;
            if (abs($val) < 0.005) {
                $val = 0.0;
            }
            return ($val < 0 ? '-₹' : '₹') . number_format(abs($val), 2);
        };
    @endphp

    <!-- Summary Cards -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap:1rem; margin-bottom:2rem;">
        @if($hasOpening)
        <div class="card cashier-kpi-card" style="padding:1.2rem; border:1.5px solid #000000; border-left: 4px solid {{ $openingBal >= 0 ? '#0284c7' : 'var(--danger)' }};">
            <div style="font-size:0.8rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:1px;">Opening Balance</div>
            <div style="font-size:1.8rem; font-weight:bold; color:{{ $openingBal >= 0 ? '#0284c7' : 'var(--danger)' }}; margin-top:5px;">{{ $fmtInr($openingBal) }}</div>
            @if(!empty($startDate))
                <div style="font-size:0.74rem; color:var(--text-muted); margin-top:4px;">Brought forward before {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }}</div>
            @endif
        </div>
        @endif
        <div class="card cashier-kpi-card" style="padding:1.2rem; border:1.5px solid #000000; border-left: 4px solid #16a34a;">
            <div style="font-size:0.8rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:1px;">Total Income</div>
            <div style="font-size:1.8rem; font-weight:bold; color:#16a34a; margin-top:5px;">{{ $fmtInr($summary['totalIn']) }}</div>
            @if($hasOpening)
                <div style="font-size:0.74rem; color:var(--text-muted); margin-top:4px;">Selected period cash in</div>
            @endif
        </div>
        <div class="card cashier-kpi-card" style="padding:1.2rem; border:1.5px solid #000000; border-left: 4px solid var(--danger);">
            <div style="font-size:0.8rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:1px;">Total Expenses</div>
            <div style="font-size:1.8rem; font-weight:bold; color:var(--danger); margin-top:5px;">{{ $fmtInr($summary['totalOut']) }}</div>
            @if($hasOpening)
                <div style="font-size:0.74rem; color:var(--text-muted); margin-top:4px;">Selected period cash out</div>
            @endif
        </div>
        <div class="card cashier-kpi-card" style="padding:1.2rem; border:1.5px solid #000000; border-left: 4px solid {{ $periodNet >= 0 ? '#16a34a' : 'var(--danger)' }};">
            <div style="font-size:0.8rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:1px;">{{ $hasOpening ? 'Period Net Balance' : 'Net Balance' }}</div>
            <div style="font-size:1.8rem; font-weight:bold; color:{{ $periodNet >= 0 ? '#16a34a' : 'var(--danger)' }}; margin-top:5px;">{{ $fmtInr($periodNet) }}</div>
            @if($hasOpening)
                <div style="font-size:0.74rem; color:var(--text-muted); margin-top:4px;">Income &minus; Expenses (period only)</div>
            @endif
        </div>
        @if($hasOpening)
        <div class="card cashier-kpi-card" style="padding:1.2rem; border:1.5px solid #000000; border-left: 4px solid {{ $closingBal >= 0 ? '#16a34a' : 'var(--danger)' }};">
            <div style="font-size:0.8rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:1px;">Closing Balance</div>
            <div style="font-size:1.8rem; font-weight:bold; color:{{ $closingBal >= 0 ? '#16a34a' : 'var(--danger)' }}; margin-top:5px;">{{ $fmtInr($closingBal) }}</div>
            <div style="font-size:0.74rem; color:var(--text-muted); margin-top:4px;">Opening + Income &minus; Expenses</div>
        </div>
        @endif
    </div>

    <!-- Cashier Breakdown -->
    <div style="margin-top:0.5rem; margin-bottom:2rem;">
        <h3 class="mb-1">Cashier Breakdown</h3>
        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap:1rem;">
            @foreach($summary['byCashier'] as $vals)
            @php
                $cOpen = (float) ($vals['openingBalance'] ?? 0);
                $cNet  = (float) ($vals['net'] ?? ($vals['in'] - $vals['out']));
                $cBal  = (float) ($vals['balance'] ?? ($cOpen + $cNet));
            @endphp
            <div class="card cashier-breakdown-card" style="padding:1rem; border:1.5px solid #000000;">
                <div style="font-weight:600; color:var(--primary-light); margin-bottom:8px; border-bottom:1px solid var(--glass-border); padding-bottom:5px;">
                    <div>{{ strtoupper($vals['name']) }}</div>
                    @if(!empty($vals['username']))
                        <div style="font-size:0.75rem; color:var(--text-muted); font-weight:600; text-transform:none; margin-top:2px;">User ID: {{ $vals['username'] }}</div>
                    @endif
                </div>
                @if($hasOpening)
                <div style="display:flex; justify-content:space-between; font-size:0.85rem; margin-bottom:2px;">
                    <span style="color:var(--text-muted);">Opening:</span>
                    <span style="color:{{ $cOpen >= 0 ? '#0284c7' : 'var(--danger)' }}; font-weight:600;">{{ $fmtInr($cOpen) }}</span>
                </div>
                @endif
                <div style="display:flex; justify-content:space-between; font-size:0.9rem;">
                    <span style="color:var(--text-muted);">In:</span>
                    <span style="color:#16a34a; font-weight:600;">₹{{ number_format($vals['in'], 2) }}</span>
                </div>
                <div style="display:flex; justify-content:space-between; font-size:0.9rem;">
                    <span style="color:var(--text-muted);">Out:</span>
                    <span style="color:var(--danger); font-weight:600;">₹{{ number_format($vals['out'], 2) }}</span>
                </div>
                @if($hasOpening)
                <div style="display:flex; justify-content:space-between; font-size:0.85rem; margin-top:2px;">
                    <span style="color:var(--text-muted);">Period Net:</span>
                    <span style="font-weight:600; color:{{ $cNet >= 0 ? '#16a34a' : 'var(--danger)' }};">{{ $fmtInr($cNet) }}</span>
                </div>
                @endif
                <div style="display:flex; justify-content:space-between; font-size:0.9rem; margin-top:5px; padding-top:5px; border-top:1px dashed var(--glass-border);">
                    <span style="color:var(--text-muted);">{{ $hasOpening ? 'Closing Balance:' : 'Balance:' }}</span>
                    <span style="font-weight:bold; color:{{ $cBal >= 0 ? '#16a34a' : 'var(--danger)' }};">{{ $fmtInr($cBal) }}</span>
                </div>
            </div>
            @endforeach
        </div>
    </div>

    @php
        if (!isset($pageData['balMap'])) {
            $balMap = [];
            $runningBal = $hasOpening ? $openingBal : 0.0;
            $chrono = collect($pageData['transactions'])->sort(function($a, $b) {
                $tA = \Carbon\Carbon::parse($a->date ?: $a->created_at, 'Asia/Kolkata')->getTimestamp();
                $tB = \Carbon\Carbon::parse($b->date ?: $b->created_at, 'Asia/Kolkata')->getTimestamp();
                return $tA === $tB ? ($a->id <=> $b->id) : ($tA <=> $tB);
            });
            foreach ($chrono as $t) {
                $runningBal += ($t->type === 'IN' ? (float)$t->amount : -(float)$t->amount);
                $balMap[$t->id] = $runningBal;
            }
            $pageData['balMap'] = $balMap;
        }
    @endphp

    @php
        $missingOverviewBillCount = 0;
        foreach ($pageData['transactions'] as $txCheck) {
            if ($txCheck->bills && $txCheck->bills->count() > 0) {
                foreach ($txCheck->bills as $billCheck) {
                    if (!$billCheck->hasAvailableFile()) {
                        $missingOverviewBillCount++;
                    }
                }
            }
        }
    @endphp

    @if($missingOverviewBillCount > 0 && empty($isReadOnly))
    <div class="card" style="padding:0.9rem 1.2rem; margin-bottom:1.25rem; background:#fffbeb; border:1px dashed #f59e0b; border-radius:10px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem;">
        <div style="font-size:0.86rem; color:#92400e; font-weight:600;">
            ⚠️ <strong>{{ $missingOverviewBillCount }}</strong> bill {{ $missingOverviewBillCount === 1 ? 'file is' : 'files are' }} missing from server storage. Click <strong>Recover Bills</strong> to restore from database/server backups, or upload a Hostinger backup ZIP via <strong>Restore Bill Backup</strong>.
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" class="btn btn-sm" onclick="recoverOldBillsPrompt()" style="width:auto; padding:0.4rem 0.85rem; font-size:0.78rem; background:#2563eb; color:#ffffff !important; border:none; border-radius:6px; font-weight:700; cursor:pointer;">
                🔄 Recover Bills
            </button>
            <button type="button" class="btn btn-sm" onclick="document.getElementById('cashier-bulk-restore-bills-input').click()" style="width:auto; padding:0.4rem 0.85rem; font-size:0.78rem; background:#0284c7; color:#ffffff !important; border:none; border-radius:6px; font-weight:700; cursor:pointer;">
                📦 Restore Bill Backup
            </button>
        </div>
    </div>
    @endif

    <!-- Details Table -->
    <div class="card cashier-ledger-card" style="padding:1.2rem; margin-bottom:2rem; border:1.5px solid #000000;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
            <div class="card-title" style="margin:0;">Transaction Ledger</div>
            @if(!empty($summary['hasDisplayFilter']))
                <div style="font-size:0.82rem; font-weight:600; padding:4px 10px; border-radius:6px; background:var(--bg-hover); border:1px solid var(--border-soft); color:var(--text-main);">
                    Filtered ({{ $summary['filteredCount'] ?? 0 }} rows{{ !empty($summary['statusFilter']) ? ' — ' . ($summary['statusFilter'] === 'IN' ? 'Cash In' : 'Cash Out') : '' }}):
                    @if(($summary['filteredIn'] ?? 0) > 0)
                        <span style="color:#16a34a;">+{{ $fmtInr($summary['filteredIn']) }}</span>
                    @endif
                    @if(($summary['filteredOut'] ?? 0) > 0)
                        <span style="color:var(--danger);">-{{ $fmtInr($summary['filteredOut']) }}</span>
                    @endif
                </div>
            @endif
        </div>
        <div class="table-container" style="overflow-x:auto;">
            <table id="admin-cashier-table" style="width:100%; border-collapse:collapse; font-size:0.85rem;">
                <thead>
                    <tr style="background:rgba(0,0,0,0.05); border-bottom:1px solid var(--border-soft, #DDCFAF);">
                        <th style="padding:12px; text-align:left;">Date</th>
                        <th style="padding:12px; text-align:left;">Cashier</th>
                        <th style="padding:12px; text-align:center;">Type</th>
                        <th style="padding:12px; text-align:left;">Particulars / Note</th>
                        <th style="padding:12px; text-align:right;">Amount</th>
                        <th style="padding:12px; text-align:right;">Balance</th>
                        <th style="padding:12px; text-align:center;">Bills</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pageData['transactions'] as $tx)
                    <tr style="border-bottom:1px solid var(--border-soft, #DDCFAF);">
                        <td style="padding:12px; font-size:0.75rem; white-space:nowrap;">
                            {{ \Carbon\Carbon::parse($tx->date ?: $tx->created_at)->timezone('Asia/Kolkata')->format('d/m/Y') }}<br>
                            <span style="color:var(--text-muted);">{{ \Carbon\Carbon::parse($tx->date ?: $tx->created_at)->timezone('Asia/Kolkata')->format('h:i A') }}</span>
                        </td>
                        <td style="padding:12px; font-weight:600; color:var(--text-main); white-space:nowrap;">
                            <div>👤 {{ $tx->user?->name ?? 'Unknown' }}</div>
                            @if($tx->user)
                                <div style="font-size:0.75rem; color:var(--primary-light); font-weight:700; margin-top:2px;">
                                    User ID: {{ $tx->user->username ?: $tx->user->id }}
                                </div>
                            @endif
                        </td>
                        <td style="padding:12px; text-align:center;">
                            <span style="display:inline-block; min-width:55px; text-align:center; padding:4px 8px; border-radius:4px; font-weight:bold; background: #d3d3d3de; color:{{ $tx->type === 'IN' ? '#2ecc71' : 'red' }};">
                                {{ $tx->type }}
                            </span>
                        </td>
                        <td style="padding:12px;">
                            <div style="font-weight:600; color:var(--text-main); line-height:1.4; white-space:normal; word-break:break-word;">{!! \App\Http\Controllers\CashierController::formatCashBookTextHtml($tx->note ?: 'Cash ' . $tx->type, 50) !!}</div>
                            @if($tx->description)
                                <div style="font-size:0.72rem; color:var(--text-muted); line-height:1.4; white-space:normal; word-break:break-word;">{!! \App\Http\Controllers\CashierController::formatCashBookTextHtml($tx->description, 50) !!}</div>
                            @endif
                            @if($tx->site)
                                <div style="font-size:0.7rem; color:var(--text-muted); margin-top:2px;">📍 {{ $tx->site }}</div>
                            @endif
                        </td>
                        <td style="padding:12px; font-weight:bold; color:{{ $tx->type === 'IN' ? '#16a34a' : '#dc2626' }}; text-align:right; white-space:nowrap;">
                            {{ $tx->type === 'IN' ? '+' : '-' }}₹{{ number_format($tx->amount, 2) }}
                        </td>
                        @php $cBal = $pageData['balMap'][$tx->id] ?? 0; @endphp
                        <td style="padding:12px; font-weight:bold; color:{{ $cBal >= 0 ? '#16a34a' : '#dc2626' }}; text-align:right; white-space:nowrap;">
                            {{ $fmtInr($cBal) }}
                        </td>
                        <td style="padding:12px; text-align:center; min-width:90px;">
                            @if($tx->bills && $tx->bills->count() > 0)
                                <div style="display:flex; flex-wrap:wrap; justify-content:center; align-items:center; gap:8px;">
                                @foreach($tx->bills as $bill)
                                    @php
                                        $seg1 = request()->segment(1);
                                        $viewUrl = ($seg1 === 'cashier' || empty($seg1))
                                            ? url('/cashier/bill/' . $bill->id . '/view')
                                            : url($seg1 . '/cashier/bill/' . $bill->id . '/view');
                                        $downloadUrl = $viewUrl . '?download=1';
                                        $isImg = $bill->isImage();
                                        $isPdf = $bill->isPdf();
                                    @endphp
                                    @if($isImg)
                                        <div style="display:inline-flex; flex-direction:column; align-items:center; gap:2px;">
                                            <div style="position:relative; width:44px; height:44px; border-radius:6px; overflow:hidden; border:1px solid #cbd5e1; box-shadow:0 1px 3px rgba(0,0,0,0.12); cursor:pointer; background:#f8fafc;"
                                                 title="Click to preview {{ $bill->original_name }}"
                                                 onclick="app.viewBill({{ $bill->id }}, 'image')">
                                                <img src="{{ $viewUrl }}"
                                                     alt="{{ $bill->original_name }}"
                                                     loading="lazy"
                                                     style="width:100%; height:100%; object-fit:cover; display:block; transition:transform 0.15s ease;"
                                                     onmouseover="this.style.transform='scale(1.15)';"
                                                     onmouseout="this.style.transform='scale(1)';"
                                                     onerror="if(this.dataset.triedFallback !== '1'){ this.dataset.triedFallback='1'; this.src='{{ $bill->url ?: '' }}'; } else { this.style.display='none'; this.nextElementSibling.style.display='flex'; }" />
                                                <div style="display:none; width:100%; height:100%; align-items:center; justify-content:center; font-size:1.1rem; background:#f1f5f9; color:#64748b;">
                                                    🖼️
                                                </div>
                                            </div>
                                            <a href="{{ $downloadUrl }}" download="{{ $bill->original_name }}" title="Download {{ $bill->original_name }}" style="color:var(--secondary, #d97706); font-size:0.8rem; text-decoration:none; line-height:1; margin-top:1px;">
                                                📥
                                            </a>
                                        </div>
                                    @elseif($isPdf)
                                        <div style="display:inline-flex; flex-direction:column; align-items:center; gap:2px;">
                                            <button type="button" onclick="app.viewBill({{ $bill->id }}, 'pdf')" title="View {{ $bill->original_name }}" style="background:#fee2e2; color:#b91c1c; border:1px solid #fca5a5; border-radius:4px; padding:3px 6px; font-size:0.75rem; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:2px; line-height:1.2;">
                                                📄 PDF
                                            </button>
                                            <a href="{{ $downloadUrl }}" download="{{ $bill->original_name }}" title="Download {{ $bill->original_name }}" style="color:var(--secondary, #d97706); font-size:0.8rem; text-decoration:none; line-height:1; margin-top:1px;">
                                                📥
                                            </a>
                                        </div>
                                    @else
                                        <div style="display:inline-flex; flex-direction:column; align-items:center; gap:2px;">
                                            <button type="button" onclick="app.viewBill({{ $bill->id }}, '{{ $bill->file_type }}')" title="View {{ $bill->original_name }}" style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; border-radius:4px; padding:3px 6px; font-size:0.75rem; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:2px; line-height:1.2;">
                                                📎 Doc
                                            </button>
                                            <a href="{{ $downloadUrl }}" download="{{ $bill->original_name }}" title="Download {{ $bill->original_name }}" style="color:var(--secondary, #d97706); font-size:0.8rem; text-decoration:none; line-height:1; margin-top:1px;">
                                                📥
                                            </a>
                                        </div>
                                    @endif
                                @endforeach
                                    <button type="button" onclick="app.uploadBillPrompt({{ $tx->id }})" title="Attach Another Bill" style="background:#f8fafc; border:1px dashed #cbd5e1; border-radius:6px; width:44px; height:44px; display:inline-flex; align-items:center; justify-content:center; font-size:1.1rem; cursor:pointer; color:#64748b; line-height:1;" onmouseover="this.style.borderColor='var(--secondary, #d97706)'; this.style.color='var(--secondary, #d97706)';" onmouseout="this.style.borderColor='#cbd5e1'; this.style.color='#64748b';">
                                        +
                                    </button>
                                </div>
                            @else
                                <div style="display:inline-flex; align-items:center; justify-content:center; gap:6px;">
                                    <span style="color:var(--text-muted); font-size:0.75rem;">No Bills</span>
                                    <button type="button" onclick="app.uploadBillPrompt({{ $tx->id }})" title="Attach / Upload Bill" style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:4px; padding:2px 7px; font-size:0.75rem; font-weight:600; cursor:pointer; color:#374151; display:inline-flex; align-items:center; gap:3px;" onmouseover="this.style.background='#f1f5f9'; this.style.borderColor='#94a3b8';" onmouseout="this.style.background='#f8fafc'; this.style.borderColor='#cbd5e1';">
                                        📎 Add
                                    </button>
                                </div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" style="padding:2.5rem; text-align:center; color:var(--text-muted);">
                            No transactions found.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function exportCashierOverviewPdf(pdfUrl, btn) {
  const form = document.getElementById('cashierOverviewFilterForm');
  const params = {};
  if (form) {
    const fd = new FormData(form);
    for (const [k, v] of fd.entries()) {
      const val = String(v ?? '').trim();
      if (val !== '' && val.toLowerCase() !== 'null') {
        params[k] = val;
      }
    }
  }
  const urlSearch = new URLSearchParams(window.location.search);
  for (const [k, v] of urlSearch.entries()) {
    const val = String(v ?? '').trim();
    if (val !== '' && val.toLowerCase() !== 'null' && !(k in params)) {
      params[k] = val;
    }
  }
  if (typeof window.downloadPdfAsync === 'function') {
    window.downloadPdfAsync(pdfUrl, params, btn);
  } else {
    const target = new URL(pdfUrl, window.location.origin);
    Object.keys(params).forEach(k => target.searchParams.set(k, params[k]));
    window.location.href = target.toString();
  }
}

function recoverOldBillsPrompt() {
  Swal.fire({
    title: 'Scan & Recover Bill Images?',
    html: 'This will recover missing bill files from database backups, bill vaults, and server storage folders without losing any data.<br><br>Do you want to proceed?',
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'Yes, Scan & Recover',
    cancelButtonText: 'Cancel',
    confirmButtonColor: '#2563eb'
  }).then((result) => {
    if (result.isConfirmed) {
      Swal.fire({
        title: 'Scanning Database & Server Storage...',
        text: 'Searching for bill image files...',
        allowOutsideClick: false,
        didOpen: () => {
          Swal.showLoading();
        }
      });

      const url = '{{ url(request()->segment(1) . "/cashier/auto-recover-bills") }}';
      fetch(url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': '{{ csrf_token() }}',
          'Accept': 'application/json'
        }
      })
      .then(res => res.json())
      .then(data => {
        if (!data.success) {
          Swal.fire({
            icon: 'error',
            title: 'Failed',
            text: data.message || 'Error occurred while recovering bills.'
          });
          return;
        }

        if (data.recovered > 0) {
          Swal.fire({
            icon: 'success',
            title: 'Recovery Successful!',
            html: `<b>${data.recovered}</b> bill file(s) were restored permanently to storage &amp; database!<br><br>The page will now reload to display them.`,
            confirmButtonText: 'Great!'
          }).then(() => {
            location.reload();
          });
        } else if (data.stillMissing > 0) {
          Swal.fire({
            icon: 'info',
            title: 'Restore Missing Bills from Backup ZIP',
            html: `
              <div style="text-align:left; font-size:0.85rem; line-height:1.5;">
                <p>Database has <b>${data.total}</b> bill records (<b>${data.alreadyOk || 0}</b> verified), and <b>${data.stillMissing}</b> file(s) are not yet on server disk or in DB backup.</p>
                <hr style="border:0; border-top:1px solid #e2e8f0; margin:10px 0;">
                <b>Zero-Data-Loss Restore Steps (Hostinger File Backups):</b>
                <ol style="margin:5px 0 10px 18px; padding:0;">
                  <li>Log in to <b>Hostinger hPanel</b> &rarr; <b>pentapureadmin.in</b></li>
                  <li>Go to <b>Files</b> &rarr; <b>Backups</b> &rarr; <b>File Backups</b> (do <b>NOT</b> restore Database Backup!)</li>
                  <li>Pick the latest date before the images disappeared and download/restore ONLY <code>pentapure/storage/app/public/bills</code></li>
                  <li>Click <b>📦 Restore Bill Backup</b> above to upload that downloaded <code>.zip</code> (or click <b>🔄 Recover Bills</b> after restoring directly in Hostinger).</li>
                </ol>
              </div>
            `,
            showCancelButton: true,
            confirmButtonText: '📦 Upload Backup ZIP Now',
            cancelButtonText: 'Close',
            confirmButtonColor: '#0284c7',
            width: '560px'
          }).then((r2) => {
            if (r2.isConfirmed) {
              const inp = document.getElementById('cashier-bulk-restore-bills-input');
              if (inp) inp.click();
            }
          });
        } else {
          Swal.fire({
            icon: 'success',
            title: 'All Good!',
            text: data.message || 'All bill images are present and backed up.',
            confirmButtonColor: '#2563eb'
          });
        }
      })
      .catch(err => {
        Swal.fire({
          icon: 'error',
          title: 'Server Error',
          text: 'Could not communicate with server: ' + err.message
        });
      });
    }
  });
}

async function restoreCashierBillArchiveUpload(event) {
  const files = event.target.files;
  if (!files || files.length === 0) return;

  const formData = new FormData();
  for (let i = 0; i < files.length; i++) {
    formData.append('files[]', files[i]);
  }

  Swal.fire({
    title: 'Restoring Bill Backup...',
    text: 'Matching and saving bill files permanently to storage & database...',
    allowOutsideClick: false,
    didOpen: () => {
      Swal.showLoading();
    }
  });

  try {
    const resp = await fetch('{{ url((request()->segment(1) ?: "admin") . "/cashier/restore-bill-archive") }}', {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': '{{ csrf_token() }}',
        'Accept': 'application/json'
      },
      body: formData
    });
    const data = await resp.json();
    if (resp.ok && data.success) {
      Swal.fire({
        icon: 'success',
        title: 'Bill Files Restored!',
        text: data.message || 'Bill files restored permanently!',
        confirmButtonColor: '#16a34a'
      }).then(() => location.reload());
    } else {
      Swal.fire({
        icon: 'error',
        title: 'Restore Failed',
        text: (data && data.message) || 'No matching bill files were found in the uploaded backup.'
      });
    }
  } catch (e) {
    Swal.fire({
      icon: 'error',
      title: 'Upload Error',
      text: 'Failed to restore bill backup: ' + e.message
    });
  } finally {
    event.target.value = '';
  }
}
</script>
@endsection
