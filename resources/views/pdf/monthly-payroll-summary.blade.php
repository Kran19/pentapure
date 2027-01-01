<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Monthly Payroll Summary Report - {{ \Carbon\Carbon::parse($month)->format('F Y') }}</title>
    <style>
        @page {
            margin: 12mm 15mm 12mm 15mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8.5px;
            margin: 0;
            padding: 0;
            color: #000;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th {
            background-color: #f1f5f9;
            color: #0f172a;
            border: 1px solid #64748b;
            padding: 6px 4px;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
        }
        td {
            border: 1px solid #94a3b8;
            padding: 5px 6px;
            vertical-align: middle;
        }
        .dept-row {
            background-color: #f8fafc;
            font-weight: bold;
        }
        .dept-row td {
            border-top: 2px solid #334155;
            border-bottom: 2px solid #334155;
            color: #1e293b;
            font-size: 9.5px;
            padding: 6px;
        }
        .grand-total-row td {
            background-color: #f1f5f9;
            border-top: 2.5px solid #0f172a;
            border-bottom: 2.5px solid #0f172a;
            font-size: 11px;
            font-weight: bold;
        }
        .badge-paid {
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #86efac;
            padding: 2px 6px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 8px;
            display: inline-block;
        }
        .badge-unpaid {
            background-color: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fca5a5;
            padding: 2px 6px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 8px;
            display: inline-block;
        }
    </style>
</head>
<body>

    <!-- Header Section -->
    <table style="width:100%; border:none; margin-bottom:12px;">
        <tr>
            <td style="border:none; width:70px; text-align:left; vertical-align:middle; padding:0;">
                @if(extension_loaded('gd') && file_exists(public_path('logo.png')))
                    <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('logo.png'))) }}" style="width: 52px; height: 52px; object-fit: contain;">
                @endif
            </td>
            <td style="border:none; text-align:center; vertical-align:middle; padding:0;">
                <div style="font-size:26px; font-weight:800; letter-spacing:1px; color:#0f172a; text-transform:uppercase; line-height:1.1;">PPF</div>
                <div style="font-size:10px; color:#475569; font-weight:bold; margin-top:2px;">MONTHLY ATTENDANCE &amp; PAYROLL SUMMARY REPORT</div>
                <div style="font-size:11px; color:#000; font-weight:bold; margin-top:2px; text-transform:uppercase;">PERIOD: {{ \Carbon\Carbon::parse($month)->format('F Y') }}</div>
            </td>
            <td style="border:none; width:130px; text-align:right; vertical-align:middle; padding:0;">
                <div style="font-size:8.5px; color:#475569;">Generated On: {{ date('d M Y, h:i A') }}</div>
            </td>
        </tr>
    </table>

    @php
        $grandTotal = 0;
        $grouped = [];
        foreach($reportData as $d) {
            $dept = $d['worker']->department->name ?? 'Other';
            $grouped[$dept][] = $d;
        }
    @endphp

    <!-- Main Summary Table -->
    <table>
        <thead>
            <tr>
                <th style="width:5%; text-align:center;">#</th>
                <th style="width:25%; text-align:left;">EMPLOYEE NAME</th>
                <th style="width:15%; text-align:left;">DEPARTMENT</th>
                <th style="width:14%; text-align:left;">SALARY</th>
                <th style="width:10%; text-align:center;">PRESENT</th>
                <th style="width:10%; text-align:center;">TOTAL OT / UT</th>
                <th style="width:13%; text-align:right;">PAYABLE (₹)</th>
                <th style="width:8%; text-align:center;">STATUS</th>
            </tr>
        </thead>
        <tbody>
            @foreach($grouped as $deptName => $workers)
                @php
                    $deptTotalPresent = array_sum(array_column($workers, 'present'));
                    $deptTotalOt = array_sum(array_column($workers, 'total_ot'));
                    $deptTotalUt = array_sum(array_column($workers, 'total_ut'));
                    $deptNetOtUt = $deptTotalOt - $deptTotalUt;
                    $deptNetOtUtAmount = array_sum(array_column($workers, 'ot_ut_adjustment'));
                    $deptTotalAdvance = array_sum(array_column($workers, 'advance'));
                    $deptTotalEarned = array_sum(array_column($workers, 'attendance_salary'));
                    $deptTotalPayable = array_sum(array_map(fn($w) => (float)($w['payable_salary'] ?? $w['total_wage']), $workers));
                    $deptWorkerCount = count($workers);
                @endphp
                <tr class="dept-row">
                    <td colspan="4" style="text-align:left;">
                        DEPARTMENT: {{ strtoupper($deptName) }} <span style="font-size:8.5px; font-weight:normal; opacity:0.85;">(Workers: {{ $deptWorkerCount }})</span>
                    </td>
                    <td style="text-align:center;">
                        <div>{{ $deptTotalPresent > 0 ? rtrim(rtrim(number_format((float)$deptTotalPresent, 2, '.', ','), '0'), '.') : 0 }}</div>
                        @if($deptTotalEarned > 0)
                            <div style="font-size:7px; font-weight:bold; color:#0f172a; margin-top:1px;">
                                Earned: ₹{{ number_format($deptTotalEarned, 0) }}
                            </div>
                        @endif
                    </td>
                    <td style="text-align:center;">
                        @if($deptNetOtUt > 0)
                            <div>+{{ number_format($deptNetOtUt, 1) }} OT</div>
                            @if(($deptNetOtUtAmount ?? 0) > 0)
                                <div style="font-size:7px; color:#16a34a;">₹{{ number_format($deptNetOtUtAmount, 0) }}</div>
                            @endif
                        @elseif($deptNetOtUt < 0)
                            <div style="font-size:7px; color:#c2410c;">-{{ number_format(abs($deptNetOtUt), 1) }} UT</div>
                            @if(($deptNetOtUtAmount ?? 0) < 0)
                                <div style="font-size:7px; color:#c2410c;">-₹{{ number_format(abs($deptNetOtUtAmount), 0) }}</div>
                            @endif
                        @else
                            0.0
                        @endif
                    </td>
                    <td style="text-align:right;">
                        <div>₹{{ number_format($deptTotalPayable, 2) }}</div>
                        @php
                            $deptTotalAllowance = array_sum(array_column($workers, 'allowance'));
                        @endphp
                        @if($deptTotalAllowance != 0)
                            <div style="font-size:7px; font-weight:normal; margin-top:1px;">
                                @if($deptTotalAllowance > 0)
                                    <span style="color:#16a34a;">OTHER:₹{{ number_format($deptTotalAllowance, 0) }}</span>
                                @else
                                    <span style="color:#c2410c;">-OTHER:₹{{ number_format(abs($deptTotalAllowance), 0) }}</span>
                                @endif
                            </div>
                        @endif
                    </td>
                    <td></td>
                </tr>

                @foreach($workers as $data)
                    @php
                        $payable = (float)($data['payable_salary'] ?? $data['total_wage']);
                        $grandTotal += $payable;
                        $adj = $data['adjustment'] ?? null;
                        $isPaid = (bool)($adj?->is_paid ?? false);
                        $rawDate = $adj?->paid_at ? \Carbon\Carbon::parse($adj->paid_at)->format('Y-m-d') : ($adj?->paid_note && preg_match('/^\d{4}-\d{2}-\d{2}$/', $adj->paid_note) ? $adj->paid_note : '');
                        $paidDate = $isPaid ? ($rawDate ?: date('Y-m-d')) : $rawDate;
                    @endphp
                    <tr>
                        <td style="text-align:center; color:#64748b; font-weight:bold;">{{ $data['worker_number'] ?? '-' }}</td>
                        <td style="font-weight:bold; color:#0f172a;">
                            {{ strtoupper($data['worker']->name) }}
                            @if(!empty($data['is_inactive']))
                                <span style="font-size:7px; color:#b91c1c; font-weight:bold;">(INACTIVE)</span>
                            @endif
                        </td>
                        <td style="color:#334155;">{{ strtoupper($data['worker']->department->name ?? '-') }}</td>
                        <td>
                            @php
                                $effSalary = $data['salary_amount'] ?? $data['worker']->salary_amount;
                                $effType = $data['salary_type'] ?? $data['worker']->salary_type;
                                $isMukadam = ($effType === 'LABOUR_MUKADAM' || stripos($data['worker']->department->name ?? '', 'MUKADAM') !== false);
                            @endphp
                            @if($isMukadam)
                                <div style="font-weight:bold; color:#0f172a;">₹{{ number_format($effSalary, 0) }}</div>
                                <div style="font-size:7px; color:#1e40af; font-weight:bold;">PER LABOUR SALARY</div>
                            @else
                                <div style="font-weight:bold; color:#0f172a;">₹{{ number_format($effSalary, 0) }}</div>
                                <div style="font-size:7.5px; color:#64748b;">{{ strtoupper(str_replace('_', ' ', $effType ?? '')) }}</div>
                            @endif
                        </td>
                        <td style="text-align:center; font-weight:bold; color:#0f172a;">
                            <div>{{ ($data['present'] ?? 0) > 0 ? rtrim(rtrim(number_format((float)$data['present'], 2, '.', ','), '0'), '.') : 0 }}</div>
                            <div style="font-size:7px; font-weight:bold; color:#0f172a; margin-top:1px;">
                                Earned: ₹{{ number_format($data['attendance_salary'] ?? 0, 0) }}
                            </div>
                        </td>
                        <td style="text-align:center; font-weight:bold; color:#0f172a;">
                            @php
                                $wOt = (float)($data['total_ot'] ?? 0);
                                $wUt = (float)($data['total_ut'] ?? 0);
                                $wNet = $wOt - $wUt;
                                $wOtUtAmount = (float)($data['ot_ut_adjustment'] ?? (($data['ot_amount'] ?? 0) - ($data['ut_amount'] ?? 0)));
                            @endphp
                            @if($wNet > 0)
                                <div>{{ number_format($wNet, 1) }} OT</div>
                                @if($wOtUtAmount > 0)
                                    <div style="font-size:7px; color:#16a34a;">₹{{ number_format($wOtUtAmount, 0) }}</div>
                                @endif
                            @elseif($wNet < 0)
                                <div style="font-size:7px; color:#c2410c;">-{{ number_format(abs($wNet), 1) }} UT</div>
                                @if($wOtUtAmount < 0)
                                    <div style="font-size:7px; color:#c2410c;">-₹{{ number_format(abs($wOtUtAmount), 0) }}</div>
                                @endif
                            @else
                                0.0
                            @endif
                        </td>
                        <td style="text-align:right; font-weight:bold; color:#0f172a;">
                            <div>₹{{ number_format($payable, 2) }}</div>
                            @if(($data['allowance'] ?? 0) != 0)
                                <div style="font-size:7px; font-weight:normal; margin-top:1px;">
                                    @if(($data['allowance'] ?? 0) > 0)
                                        <span style="color:#16a34a;">OTHER:₹{{ number_format($data['allowance'], 0) }}</span>
                                    @else
                                        <span style="color:#c2410c;">-OTHER:₹{{ number_format(abs($data['allowance']), 0) }}</span>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td style="text-align:center;">
                            @if($isPaid)
                                <span class="badge-paid">PAID</span>
                            @else
                                <span class="badge-unpaid">UNPAID</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            @endforeach

            @php
                $grandTotalPresent = array_sum(array_column($reportData, 'present'));
                $grandTotalEarned = array_sum(array_column($reportData, 'attendance_salary'));
                $grandTotalOt = array_sum(array_column($reportData, 'total_ot'));
                $grandTotalUt = array_sum(array_column($reportData, 'total_ut'));
                $grandNetOtUt = $grandTotalOt - $grandTotalUt;
                $grandNetOtUtAmount = array_sum(array_column($reportData, 'ot_ut_adjustment'));
            @endphp
            <tr class="grand-total-row">
                <td colspan="4" style="text-align:right; text-transform:uppercase;">Grand Total Payroll Liability:</td>
                <td style="text-align:center; color:#0f172a;">
                    <div>{{ $grandTotalPresent > 0 ? (floor($grandTotalPresent) == $grandTotalPresent ? number_format($grandTotalPresent, 0) : number_format($grandTotalPresent, 1)) : 0 }}</div>
                    @if($grandTotalEarned > 0)
                        <div style="font-size:7px; font-weight:bold; color:#0f172a; margin-top:1px;">
                            Earned: ₹{{ number_format($grandTotalEarned, 0) }}
                        </div>
                    @endif
                </td>
                <td style="text-align:center; color:#0f172a;">
                    @if($grandNetOtUt > 0)
                        <div>+{{ number_format($grandNetOtUt, 1) }} OT</div>
                        @if($grandNetOtUtAmount > 0)
                            <div style="font-size:7px; color:#16a34a;">₹{{ number_format($grandNetOtUtAmount, 0) }}</div>
                        @endif
                    @elseif($grandNetOtUt < 0)
                        <div style="font-size:7px; color:#c2410c;">-{{ number_format(abs($grandNetOtUt), 1) }} UT</div>
                        @if($grandNetOtUtAmount < 0)
                            <div style="font-size:7px; color:#c2410c;">-₹{{ number_format(abs($grandNetOtUtAmount), 0) }}</div>
                        @endif
                    @else
                        0.0
                    @endif
                </td>
                <td style="text-align:right; color:#0f172a;">
                    <div>₹{{ number_format($grandTotal, 2) }}</div>
                    @php
                        $grandTotalAllowance = array_sum(array_column($reportData, 'allowance'));
                    @endphp
                    @if(!empty($reportData) && $grandTotalAllowance != 0)
                        <div style="font-size:7px; font-weight:normal; margin-top:1px;">
                            @if($grandTotalAllowance > 0)
                                <span style="color:#16a34a;">OTHER:₹{{ number_format($grandTotalAllowance, 0) }}</span>
                            @else
                                <span style="color:#c2410c;">-OTHER:₹{{ number_format(abs($grandTotalAllowance), 0) }}</span>
                            @endif
                        </div>
                    @endif
                </td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <!-- Signature Footer -->
    <table style="width:100%; border:none; margin-top:25px;">
        <tr>
            <td style="border:none; text-align:center; width:33%;">
                <div style="border-top:1.5px solid #000; width:80%; margin:0 auto; padding-top:4px; font-weight:bold; font-size:9px;">PREPARED BY</div>
            </td>
            <td style="border:none; text-align:center; width:33%;">
                <div style="border-top:1.5px solid #000; width:80%; margin:0 auto; padding-top:4px; font-weight:bold; font-size:9px;">CHECKED &amp; VERIFIED BY</div>
            </td>
            <td style="border:none; text-align:center; width:34%;">
                <div style="border-top:1.5px solid #000; width:80%; margin:0 auto; padding-top:4px; font-weight:bold; font-size:9px;">AUTHORIZED SIGNATORY</div>
            </td>
        </tr>
    </table>

</body>
</html>
