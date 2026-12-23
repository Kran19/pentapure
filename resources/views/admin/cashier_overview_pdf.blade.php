<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>PPF - CASHIER OVERVIEW STATEMENT</title>
<style>
@page {
    size: A4 portrait;
    margin: 12px;
}
* { margin:0; padding:0; box-sizing:border-box; }
body {
    font-family: 'DejaVu Sans', 'Helvetica Neue', Helvetica, Arial, sans-serif;
    font-size: 9px;
    color: #1e293b;
    line-height: 1.35;
    background: #ffffff;
    text-transform: uppercase !important;
}
table, th, td, div, span, p, a, strong, small {
    text-transform: uppercase !important;
}

.pdf-container {
    padding: 8px 12px;
}

/* ── HEADER ── */
.header-table {
    width: 100%;
    background: #ffffff;
    padding: 10px 14px;
    border-radius: 4px;
    margin-bottom: 15px;
    border-collapse: collapse;
    border: 1px solid #cbd5e1;
    border-top: 3px solid #f59e0b;
}
.brand-name { font-size: 18px; font-weight: bold; color: #0f172a; letter-spacing: 0.5px; text-transform: uppercase; }
.brand-sub  { font-size: 8px; font-weight: bold; color: #475569; margin-top: 1px; text-transform: uppercase; }

/* ── META BOX ── */
.meta-table {
    width: 100%;
    margin-bottom: 12px;
    border-collapse: collapse;
    border: 1px solid #cbd5e1;
    background: #ffffff;
}
.meta-table td {
    padding: 6px 10px;
    font-size: 9px;
    border: 1px solid #cbd5e1;
    text-transform: uppercase;
}
.meta-title { font-size: 12px; font-weight: bold; color: #0f172a; text-transform: uppercase; }

/* ── CONTENT ── */
.content { width: 100%; }

/* ── MAIN TABLE ── */
.data-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 14px;
    font-size: 9px;
}
.data-table thead th {
    background: #f1f5f9;
    color: #0f172a;
    padding: 7px 6px;
    font-weight: bold;
    text-align: left;
    border: 1px solid #cbd5e1;
    font-size: 9px;
    text-transform: uppercase;
}
.data-table tbody td {
    padding: 6px 6px;
    border: 1px solid #e2e8f0;
    vertical-align: middle;
    text-transform: uppercase;
}
.data-table tbody tr:nth-child(even) { background: #f8fafc; }

.amt-in    { color: #16a34a; font-weight: bold; }
.amt-out   { color: #dc2626; font-weight: bold; }

/* ── BALANCE BAR ── */
.balance-table {
    width: 100%;
    margin-bottom: 14px;
    border-collapse: collapse;
}
.balance-table td {
    vertical-align: middle;
    text-transform: uppercase;
}
.bal-right {
    text-align: right; 
    padding: 8px 14px;
    border-radius: 4px;
}
.bal-right.positive { background: #f0fdf4; border: 1px solid #86efac; }
.bal-right.negative { background: #fef2f2; border: 1px solid #fca5a5; }
.bal-label  { font-size: 8px; color: #64748b; font-weight: bold; text-transform: uppercase; }
.bal-amount { font-size: 15px; font-weight: bold; margin-top: 1px; }
.color-green { color: #16a34a; }
.color-red   { color: #dc2626; }

/* ── FOOTER ── */
.footer-table {
    width: 100%;
    border-top: 1px solid #cbd5e1;
    padding-top: 10px;
    margin-top: 15px;
    border-collapse: collapse;
}
.footer-note  { font-size: 8px; color: #64748b; line-height: 1.4; text-transform: uppercase; }
.sig-line     { border-top: 1px solid #334155; width: 140px; display: inline-block; margin-bottom: 3px; }
.sig-name     { font-size: 9px; font-weight: bold; color: #0f172a; text-transform: uppercase; }
.sig-role     { font-size: 8px; color: #64748b; text-transform: uppercase; }
</style>
</head>
<body>
@php
    $hasPassedRows = isset($rows);
    $rowsList = $rows ?? [];
    $openingBalance = (float) ($openingBalance ?? 0.00);
    if (!$hasPassedRows && isset($pageData['transactions'])) {
        $runningBal = $openingBalance;
        $rowsList = [];
        foreach ($pageData['transactions'] as $tx) {
            $openBal = $runningBal;
            if ($tx->type === 'IN') {
                $runningBal += (float)$tx->amount;
            } else {
                $runningBal -= (float)$tx->amount;
            }
            $rowsList[] = [
                'id'           => $tx->id,
                'date'         => $tx->date ?: $tx->created_at,
                'note'         => $tx->note,
                'description'  => $tx->description,
                'reference'    => $tx->reference,
                'site'         => $tx->site ?? 'Pentapure',
                'cashier_name' => $tx->user ? strtoupper($tx->user->name) : 'UNKNOWN',
                'type'         => $tx->type,
                'amount'       => (float)$tx->amount,
                'opening_bal'  => $openBal,
                'closing_bal'  => $runningBal,
            ];
        }
        $closingBalance = $closingBalance ?? $runningBal;
    }
    $reportId = $reportId ?? rand(1000, 9999);
    $generatedOn = strtoupper($generatedOn ?? now()->timezone('Asia/Kolkata')->format('d-M-Y H:i:s'));
    $cashierName = strtoupper($cashierName ?? 'ALL CASHIERS');
    $site = strtoupper($site ?? 'ALL');
    $sumIn = (float) ($sumIn ?? ($pageData['summary']['totalIn'] ?? 0.00));
    $sumOut = (float) ($sumOut ?? ($pageData['summary']['totalOut'] ?? 0.00));
    $periodNet = (float) ($periodNet ?? ($sumIn - $sumOut));
    $closingBalance = (float) ($closingBalance ?? ($openingBalance + $periodNet));
    $fromDate = $fromDate ?? now()->timezone('Asia/Kolkata')->format('Y-m-d');
    $toDate = $toDate ?? now()->timezone('Asia/Kolkata')->format('Y-m-d');
    $statusFilter = strtoupper(trim((string) ($statusFilter ?? '')));
    $searchTerm = trim((string) ($searchTerm ?? ''));
    $hasOpeningBalance = $hasOpeningBalance ?? (abs($openingBalance) > 0.004 || !empty($dateRange) && $dateRange !== 'all');
    $hasDisplayFilter = $hasDisplayFilter ?? ($statusFilter !== '' || $searchTerm !== '');
    $filteredIn = (float) ($filteredIn ?? collect($rowsList)->where('type', 'IN')->sum('amount'));
    $filteredOut = (float) ($filteredOut ?? collect($rowsList)->where('type', 'OUT')->sum('amount'));
    $byCashier = $byCashier ?? ($pageData['summary']['byCashier'] ?? []);
    $showCashierCol = ($cashierName === 'ALL CASHIERS');

    $fmtPdf = function ($amount) {
        $val = (float) $amount;
        if (abs($val) < 0.005) {
            $val = 0.0;
        }
        return ($val < 0 ? '-₹' : '₹') . number_format(abs($val), 2);
    };
    $fmtSigned = function ($amount) {
        $val = (float) $amount;
        if (abs($val) < 0.005) {
            $val = 0.0;
        }
        return ($val < 0 ? '-₹' : '+₹') . number_format(abs($val), 2);
    };
@endphp

<div class="pdf-container">

<table class="header-table">
    <tr>
        <td style="width: 60%; color: #101828; vertical-align: middle;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="width: 45px; padding: 0; vertical-align: middle; border: none; background: transparent;">
                        @if(extension_loaded('gd') && file_exists(public_path('logo.png')))
                            <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('logo.png'))) }}" style="width: 40px; height: 40px; object-fit: contain;">
                        @endif
                    </td>
                    <td style="text-align: left; padding-left: 8px; vertical-align: middle; border: none; background: transparent;">
                        <div class="brand-name">PPF</div>
                        <div class="brand-sub">FOOD &amp; SPICES PVT. LTD.</div>
                    </td>
                </tr>
            </table>
        </td>
        <td style="width: 40%; text-align: right; color: #334155; font-size: 8.5px; vertical-align: middle; line-height: 1.45;">
            <div><strong style="color:#0f172a;">REPORT ID:</strong> RPT-{{ str_pad($reportId, 4, '0', STR_PAD_LEFT) }}</div>
            <div><strong style="color:#0f172a;">GENERATED:</strong> {{ $generatedOn }}</div>
            <div><strong style="color:#0f172a;">CASHIER:</strong> {{ $cashierName }}</div>
        </td>
    </tr>
</table>

<table class="meta-table">
    <tr>
        <td colspan="2" style="border-bottom: 1px solid #cbd5e1; background: #f1f5f9; padding: 8px 10px;">
            <span class="meta-title">
                DURATION: {{ \Carbon\Carbon::parse($fromDate)->format('d-m-Y') }} - {{ \Carbon\Carbon::parse($toDate)->format('d-m-Y') }}
                @if(!empty($dateRange) && $dateRange !== 'all')
                    ({{ strtoupper(str_replace('_', ' ', $dateRange)) }})
                @endif
            </span>
        </td>
    </tr>
    <tr>
        <td>SITE: {{ $site }}</td>
        <td>
            CASHIER: {{ $cashierName }}
            @if($statusFilter !== '')
                &nbsp;|&nbsp; FILTER: {{ $statusFilter === 'IN' ? 'CASH IN ONLY' : 'CASH OUT ONLY' }}
            @endif
            @if($searchTerm !== '')
                &nbsp;|&nbsp; SEARCH: {{ strtoupper($searchTerm) }}
            @endif
        </td>
    </tr>
    <tr>
        <td style="color: {{ $openingBalance >= 0 ? '#0369a1' : '#b91c1c' }}; font-weight: bold;">OPENING BALANCE: {{ $fmtPdf($openingBalance) }}</td>
        <td style="color: {{ $closingBalance >= 0 ? '#15803d' : '#b91c1c' }}; font-weight: bold;">CLOSING BALANCE: {{ $fmtPdf($closingBalance) }}</td>
    </tr>
    <tr>
        <td style="color: #15803d; font-weight: bold;">PERIOD INCOME: {{ $fmtPdf($sumIn) }}</td>
        <td style="color: #b91c1c; font-weight: bold;">
            PERIOD EXPENSES: {{ $fmtPdf($sumOut) }}
            &nbsp;|&nbsp;
            <span style="color: {{ $periodNet >= 0 ? '#15803d' : '#b91c1c' }};">NET: {{ $fmtSigned($periodNet) }}</span>
        </td>
    </tr>
</table>

<div class="content">

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 78px;">DATE</th>
                @if($showCashierCol)
                <th style="width: 82px;">CASHIER</th>
                @endif
                <th>DESCRIPTION</th>
                <th style="width: 92px; text-align: right;">AMT</th>
                <th style="width: 98px; text-align: right;">BALANCE</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rowsList as $idx => $row)
            <tr>
                <td>
                    {{ \Carbon\Carbon::parse($row['date'])->timezone('Asia/Kolkata')->format('d-m-Y') }}
                    <br><span style="font-size: 7.5px; color: #64748b;">{{ \Carbon\Carbon::parse($row['date'])->timezone('Asia/Kolkata')->format('h:i A') }}</span>
                </td>
                @if($showCashierCol)
                <td style="font-weight: bold; color: #0f172a;">
                    {{ strtoupper($row['cashier_name'] ?? 'UNKNOWN') }}
                </td>
                @endif
                <td>
                    <div style="font-weight: bold; color: #0f172a; line-height: 1.38;">{!! \App\Http\Controllers\CashierController::formatCashBookTextHtml($row['note'] ?: ($row['description'] ?: '—'), 50, true) !!}</div>
                    @if(!empty($row['description']) && !empty($row['note']) && strtoupper($row['description']) !== strtoupper($row['note']))
                        <div style="font-size: 7.5px; color: #64748b; line-height: 1.38;">{!! \App\Http\Controllers\CashierController::formatCashBookTextHtml($row['description'], 50, true) !!}</div>
                    @endif
                    @if(!empty($row['reference']))
                        <div style="font-size: 7.5px; color: #64748b; margin-top: 1px; line-height: 1.35;">
                            <span>{!! \App\Http\Controllers\CashierController::formatCashBookTextHtml('REF: ' . $row['reference'], 50, true) !!}</span>
                        </div>
                    @endif
                </td>
                <td style="text-align: right;" class="{{ $row['type'] === 'IN' ? 'amt-in' : 'amt-out' }}">
                    {{ $row['type'] === 'IN' ? '+₹' : '-₹' }}{{ number_format($row['amount'], 2) }}
                </td>
                <td style="text-align: right; color: {{ ($row['closing_bal'] ?? 0) >= 0 ? '#0f172a' : '#dc2626' }};">
                    <strong>{{ $fmtPdf($row['closing_bal'] ?? 0) }}</strong>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="{{ $showCashierCol ? 5 : 4 }}" style="padding:15px; text-align:center; color:#888;">
                    NO TRANSACTIONS FOUND FOR THIS PERIOD.
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>

    @if($hasDisplayFilter && !empty($rowsList))
    <table class="meta-table" style="margin-bottom: 10px;">
        <tr>
            <td style="background:#f8fafc; font-weight:bold; color:#0f172a;">
                FILTERED SUBTOTAL ({{ count($rowsList) }} ENTRIES):
                @if($filteredIn > 0)
                    &nbsp; INCOME: <span style="color:#15803d;">+₹{{ number_format($filteredIn, 2) }}</span>
                @endif
                @if($filteredOut > 0)
                    &nbsp; EXPENSE: <span style="color:#b91c1c;">-₹{{ number_format($filteredOut, 2) }}</span>
                @endif
            </td>
        </tr>
    </table>
    @endif

    @if($showCashierCol && !empty($byCashier))
    <table class="data-table" style="margin-bottom: 12px;">
        <thead>
            <tr>
                <th>CASHIER BREAKDOWN</th>
                @if($hasOpeningBalance)
                <th style="width: 14%; text-align: right;">OPENING BAL</th>
                @endif
                <th style="width: 15%; text-align: right;">INCOME (IN)</th>
                <th style="width: 15%; text-align: right;">EXPENSE (OUT)</th>
                <th style="width: 15%; text-align: right;">PERIOD NET</th>
                <th style="width: 16%; text-align: right;">CLOSING BAL</th>
            </tr>
        </thead>
        <tbody>
            @foreach($byCashier as $cRow)
            @php
                $cOpen = (float) ($cRow['openingBalance'] ?? 0);
                $cIn   = (float) ($cRow['in'] ?? 0);
                $cOut  = (float) ($cRow['out'] ?? 0);
                $cNet  = (float) ($cRow['net'] ?? ($cIn - $cOut));
                $cBal  = (float) ($cRow['balance'] ?? ($cOpen + $cNet));
            @endphp
            <tr>
                <td style="font-weight: bold;">{{ strtoupper($cRow['name'] ?? 'UNKNOWN') }}</td>
                @if($hasOpeningBalance)
                <td style="text-align: right;">{{ $fmtPdf($cOpen) }}</td>
                @endif
                <td style="text-align: right;" class="amt-in">{{ $fmtPdf($cIn) }}</td>
                <td style="text-align: right;" class="amt-out">{{ $fmtPdf($cOut) }}</td>
                <td style="text-align: right; font-weight: bold; color: {{ $cNet >= 0 ? '#16a34a' : '#dc2626' }};">{{ $fmtSigned($cNet) }}</td>
                <td style="text-align: right; font-weight: bold; color: {{ $cBal >= 0 ? '#16a34a' : '#dc2626' }};">{{ $fmtPdf($cBal) }}</td>
            </tr>
            @endforeach
            <tr style="background: #f1f5f9; font-weight: bold;">
                <td>TOTAL (ALL CASHIERS)</td>
                @if($hasOpeningBalance)
                <td style="text-align: right;">{{ $fmtPdf($openingBalance) }}</td>
                @endif
                <td style="text-align: right;" class="amt-in">{{ $fmtPdf($sumIn) }}</td>
                <td style="text-align: right;" class="amt-out">{{ $fmtPdf($sumOut) }}</td>
                <td style="text-align: right; color: {{ $periodNet >= 0 ? '#16a34a' : '#dc2626' }};">{{ $fmtSigned($periodNet) }}</td>
                <td style="text-align: right; color: {{ $closingBalance >= 0 ? '#16a34a' : '#dc2626' }};">{{ $fmtPdf($closingBalance) }}</td>
            </tr>
        </tbody>
    </table>
    @endif

    <table class="balance-table">
        <tr>
            <td style="width: 58%; font-size: 8.5px; color: #555;">
                OPENING: <strong>{{ $fmtPdf($openingBalance) }}</strong>
                &nbsp;+&nbsp; INCOME: <strong style="color:#15803d;">{{ $fmtPdf($sumIn) }}</strong>
                &nbsp;&minus;&nbsp; EXPENSE: <strong style="color:#b91c1c;">{{ $fmtPdf($sumOut) }}</strong>
                &nbsp;|&nbsp; NET: <strong style="color:{{ $periodNet >= 0 ? '#15803d' : '#b91c1c' }};">{{ $fmtSigned($periodNet) }}</strong>
            </td>
            <td style="width: 42%;" class="bal-right {{ $closingBalance >= 0 ? 'positive' : 'negative' }}">
                <div class="bal-label">CLOSING BALANCE</div>
                <div class="bal-amount {{ $closingBalance >= 0 ? 'color-green' : 'color-red' }}">
                    {{ $fmtPdf($closingBalance) }}
                </div>
            </td>
        </tr>
    </table>

    <table class="footer-table">
        <tr>
            <td style="width: 60%; vertical-align: bottom;">
                <div class="footer-note">
                    THIS IS A SYSTEM-GENERATED STATEMENT. NO SIGNATURE REQUIRED.<br>
                    FOR QUERIES, CONTACT THE PPF ADMINISTRATOR.<br>
                    REPORT PERIOD: {{ \Carbon\Carbon::parse($fromDate)->format('d-m-Y') }} TO {{ \Carbon\Carbon::parse($toDate)->format('d-m-Y') }}
                </div>
            </td>
            <td style="width: 40%; text-align: right; vertical-align: bottom; padding-right: 10px;">
                <div style="font-size: 14px; font-weight: bold; color: #1a2744; margin-bottom: 2px;">PPF</div>
                <div class="sig-line"></div><br>
                <div class="sig-name">AUTHORIZED SIGNATURE</div>
                <div class="sig-role">PPF ADMIN</div>
            </td>
        </tr>
    </table>

</div>
</div>
</body>
</html>
