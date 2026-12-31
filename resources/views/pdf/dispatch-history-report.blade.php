<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dispatch History Report - PPF</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm 8mm 8mm 8mm;
        }
        body { font-family: 'DejaVu Sans', sans-serif; color: #101828; font-size: 8.5px; line-height: 1.35; text-transform: uppercase; }
        * { box-sizing: border-box; }
        .page { width: 100%; position: relative; }
        
        /* Branding header */
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; border-bottom: 2px solid #f8c300; padding-bottom: 4px; }
        .header-logo-cell { width: 60%; vertical-align: middle; }
        .header-contact-cell { width: 40%; text-align: right; vertical-align: middle; font-size: 8px; color: #475467; }
        .brand-title { font-size: 17px; font-weight: 800; color: #101828; letter-spacing: 0.5px; }
        .brand-tagline { font-size: 8px; color: #d88a00; font-weight: bold; letter-spacing: 1px; }
        
        /* Title */
        .title-container { text-align: center; margin: 12px 0 16px 0; }
        .title { display: inline-block; font-size: 18px; font-weight: 800; letter-spacing: 1.5px; color: #101828; padding: 4px 15px; }
        .title-line { height: 2px; background: #f8c300; margin-top: 4px; }
        
        /* Metadata block */
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; background-color: #fcfcfd; border: 1px solid #eaecf0; border-radius: 3px; }
        .meta-table td { padding: 4px 8px; font-size: 8px; vertical-align: middle; }
        .meta-label { font-weight: bold; color: #475467; display: inline-block; width: 85px; vertical-align: top; }
        .meta-value { color: #101828; display: inline-block; vertical-align: top; }
        
        /* Stats cards */
        .stats-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .stats-card-cell { width: 16.66%; padding: 0 2px; }
        .stats-card { border: 1px solid #d0d5dd; border-radius: 3px; padding: 4px 2px; text-align: center; }
        .stats-label { font-size: 6.5px; font-weight: bold; text-transform: uppercase; color: #475467; margin-bottom: 1px; }
        .stats-value { font-size: 10px; font-weight: 800; }
        
        .stats-yellow { background-color: #fffbeb; border-color: #fef08a; }
        .stats-yellow .stats-value { color: #b45309; }
        .stats-green { background-color: #ecfdf3; border-color: #abefc6; }
        .stats-green .stats-value { color: #027a48; }
        .stats-blue { background-color: #eff8ff; border-color: #b2ddff; }
        .stats-blue .stats-value { color: #175cd3; }
        .stats-orange { background-color: #fffaeb; border-color: #fedf89; }
        .stats-orange .stats-value { color: #b54708; }
        .stats-red { background-color: #fef3f2; border-color: #fecdca; }
        .stats-red .stats-value { color: #b42318; }
        .stats-purple { background-color: #f9f5ff; border-color: #e9d7fe; }
        .stats-purple .stats-value { color: #6941c6; }
        .stats-teal { background-color: #f0fdf9; border-color: #99f6e4; }
        .stats-teal .stats-value { color: #0f766e; }
        
        /* Section headers */
        .section-header { background: #f8c300; color: #101828; padding: 4px 6px; font-weight: bold; font-size: 9px; border-radius: 3px 3px 0 0; text-transform: uppercase; margin-top: 6px; }
        
        /* Data table */
        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; border: 1px solid #344054; table-layout: fixed; }
        .data-table th { background: #f8c300; color: #101828; padding: 5px 4px; font-weight: bold; text-align: left; font-size: 8px; border: 1px solid #344054; vertical-align: middle; }
        .data-table td { padding: 5px 4px; border: 1px solid #98a2b3; font-size: 7.5px; vertical-align: middle; }
        .data-table tr.total-row td { font-weight: bold; background: #f9fafb; border-top: 1.5px solid #111c31; }

        /* Merged order cell borders - creates unified merged cells across multi-product orders without DomPDF page break corruption */
        .cell-merge-first { border-top: 1.5px solid #344054 !important; border-bottom: hidden !important; }
        .cell-merge-mid { border-top: hidden !important; border-bottom: hidden !important; }
        .cell-merge-last { border-top: hidden !important; border-bottom: 1.5px solid #344054 !important; }
        .cell-merge-single { border-top: 1.5px solid #344054 !important; border-bottom: 1.5px solid #344054 !important; }

        .cell-item-first { border-top: 1.5px solid #344054 !important; }
        .cell-item-sub { border-top: 1px dashed #d0d5dd !important; }
        .cell-item-last { border-bottom: 1.5px solid #344054 !important; }
        
        /* Badges */
        .badge { display: inline-block; padding: 2.5px 5px; border-radius: 3px; font-weight: bold; font-size: 6.8px; text-transform: uppercase; white-space: nowrap; letter-spacing: 0.2px; }
        .badge-fully-dispatched, .badge-completed { background: #ecfdf3; color: #027a48; border: 1px solid #abefc6; }
        .badge-partial-dispatch, .badge-partial { background: #eff8ff; color: #175cd3; border: 1px solid #b2ddff; }
        .badge-partial-pending { background: #fff8eb; color: #b45309; border: 1px solid #fef08a; }
        .badge-pending { background: #fef3f2; color: #b42318; border: 1px solid #fecdca; }
        .badge-cancelled { background: #fef3f2; color: #b42318; border: 1px solid #fecdca; }
        
        /* Side by Side Summaries */
        .summary-container-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary-cell { width: 49%; vertical-align: top; }
        .summary-spacer { width: 2%; }
        
        .summary-subtable { width: 100%; border-collapse: collapse; border: 1px solid #d0d5dd; }
        .summary-subtable th { background: #f4f5f7; color: #344054; padding: 4px 6px; font-weight: bold; font-size: 7.5px; border: 1px solid #d0d5dd; text-align: left; }
        .summary-subtable td { padding: 4px 6px; border: 1px solid #e4e7ec; font-size: 7.5px; }
        .summary-subtable tr.total-row td { font-weight: bold; background: #f9fafb; border-top: 1.5px solid #344054; }
        
        /* Footer signature */
        .footer-table { width: 100%; border-collapse: collapse; margin-top: 15px; border-top: 1px solid #eaecf0; padding-top: 8px; }
        .footer-left { width: 50%; font-size: 7.5px; color: #667085; vertical-align: bottom; }
        .footer-right { width: 50%; text-align: right; font-size: 8.5px; vertical-align: bottom; }
        .signature-line { border-top: 1px solid #475467; width: 140px; margin-left: auto; margin-top: 25px; margin-bottom: 3px; }
        
        .text-green { color: #027a48; font-weight: bold; }
        .text-red { color: #b42318; font-weight: bold; }
        .nowrap { white-space: nowrap !important; }
        .text-right,
        .data-table th.text-right,
        .data-table td.text-right,
        .summary-subtable th.text-right,
        .summary-subtable td.text-right { text-align: right !important; }
        .text-center,
        .data-table th.text-center,
        .data-table td.text-center,
        .summary-subtable th.text-center,
        .summary-subtable td.text-center { text-align: center !important; }
        .text-left,
        .data-table th.text-left,
        .data-table td.text-left,
        .summary-subtable th.text-left,
        .summary-subtable td.text-left { text-align: left !important; }
        
        .page-break { page-break-before: always; }
        .page-break-avoid { page-break-inside: avoid; }
    </style>
</head>
<body>
<div class="page">
    
    @php
        $logoFile = file_exists(public_path('logo.png')) 
            ? public_path('logo.png') 
            : (file_exists(public_path('images/penta-purelogo.png')) ? public_path('images/penta-purelogo.png') : null);
        $logoBase64 = $logoFile ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile)) : null;
    @endphp
    <!-- Branding Header -->
    <table class="header-table" style="width: 100%; border-collapse: collapse; margin-bottom: 8px; border-bottom: 2px solid #f8c300; padding-bottom: 6px;">
        <tr>
            <td class="header-logo-cell" style="width: 100%; vertical-align: middle;">
                <table style="border-collapse: collapse;">
                    <tr>
                        @if($logoBase64)
                        <td style="width: 85px; vertical-align: middle; padding: 0 12px 0 0;">
                            <img src="{{ $logoBase64 }}" style="width: 75px; height: 75px; object-fit: contain; display: block;">
                        </td>
                        @endif
                        <td style="vertical-align: middle; padding: 0;">
                            <div class="brand-title" style="font-size: 26px; font-weight: 800; color: #101828; letter-spacing: 0.5px; line-height: 1.1;">PPF</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Title -->
    <div class="title-container">
        <div class="title-line"></div>
        <div class="title">{{ $reportTitle ?? 'DISPATCH HISTORY REPORT' }}</div>
        <div class="title-line"></div>
    </div>

    <!-- Metadata Grid -->
    <table class="meta-table">
        <tr>
            <td style="width: 50%;">
                <div style="margin-bottom: 4px;"><span class="meta-label">Report ID</span><span class="meta-value">: {{ $reportId }}</span></div>
                <div style="margin-bottom: 4px;"><span class="meta-label">Generated By</span><span class="meta-value">: {{ $userName }}</span></div>
                <div><span class="meta-label">Generated On</span><span class="meta-value">: {{ $generatedOn }}</span></div>
            </td>
            <td style="width: 50%; border-left: 2px solid #e4e7ec; padding-left: 15px;">
                @if($fromDate === 'UP TO DATE' || ($isAllRange ?? false))
                    <div><span class="meta-label">Up To Date</span><span class="meta-value">: {{ $toDate }}</span></div>
                @else
                    <div style="margin-bottom: 4px;"><span class="meta-label">From Date</span><span class="meta-value">: {{ $fromDate }}</span></div>
                    <div><span class="meta-label">To Date</span><span class="meta-value">: {{ $toDate }}</span></div>
                @endif
            </td>
        </tr>
    </table>

    @php
        $showDueDays = ($statusFilter !== 'FULLY_DISPATCHED' && $statusFilter !== 'FULLY DISPATCHED' && $statusFilter !== 'DONE');
        $showDispatchedDate = ($statusFilter !== 'PENDING');

        // Dynamic column width distribution summing to exactly 100%
        if ($showDueDays && $showDispatchedDate) {
            $colWidths = [
                'id'            => '6.5%',
                'date'          => '9.5%',
                'due_days'      => '5.5%',
                'dispatch_date' => '7%',
                'customer'      => '13%',
                'product'       => '14.5%',
                'ord_qty'       => '7%',
                'disp_qty'      => '7%',
                'pend_qty'      => '7%',
                'amount'        => '11%',
                'status'        => '12%',
            ];
        } elseif (!$showDueDays && $showDispatchedDate) {
            // FULLY DISPATCHED (no due days)
            $colWidths = [
                'id'            => '6.5%',
                'date'          => '9.5%',
                'due_days'      => '0%',
                'dispatch_date' => '7%',
                'customer'      => '15.5%',
                'product'       => '17.5%',
                'ord_qty'       => '7%',
                'disp_qty'      => '7%',
                'pend_qty'      => '7%',
                'amount'        => '11%',
                'status'        => '12%',
            ];
        } elseif ($showDueDays && !$showDispatchedDate) {
            // PENDING (no dispatch date)
            $colWidths = [
                'id'            => '6.5%',
                'date'          => '9.5%',
                'due_days'      => '6.5%',
                'dispatch_date' => '0%',
                'customer'      => '16%',
                'product'       => '17.5%',
                'ord_qty'       => '7%',
                'disp_qty'      => '7%',
                'pend_qty'      => '7%',
                'amount'        => '11%',
                'status'        => '12%',
            ];
        } else {
            $colWidths = [
                'id'            => '7%',
                'date'          => '11%',
                'due_days'      => '0%',
                'dispatch_date' => '0%',
                'customer'      => '19%',
                'product'       => '21%',
                'ord_qty'       => '7.5%',
                'disp_qty'      => '7.5%',
                'pend_qty'      => '7.5%',
                'amount'        => '11.5%',
                'status'        => '12%',
            ];
        }
    @endphp

    <!-- Dispatch History Table -->
    <div class="section-header" style="border-radius: 3px 3px 0 0; margin-bottom: 0;">DISPATCH HISTORY</div>
    <table class="data-table">
        <colgroup>
            <col style="width: {{ $colWidths['id'] }};">
            <col style="width: {{ $colWidths['date'] }};">
            @if($showDueDays)
                <col style="width: {{ $colWidths['due_days'] }};">
            @endif
            @if($showDispatchedDate)
                <col style="width: {{ $colWidths['dispatch_date'] }};">
            @endif
            <col style="width: {{ $colWidths['customer'] }};">
            <col style="width: {{ $colWidths['product'] }};">
            <col style="width: {{ $colWidths['ord_qty'] }};">
            <col style="width: {{ $colWidths['disp_qty'] }};">
            <col style="width: {{ $colWidths['pend_qty'] }};">
            <col style="width: {{ $colWidths['amount'] }};">
            <col style="width: {{ $colWidths['status'] }};">
        </colgroup>
        <thead>
            <tr>
                <th class="text-center nowrap" style="text-align: center;">Dispatch ID</th>
                <th class="text-center" style="text-align: center;">Order Date / Due Date</th>
                @if($showDueDays)
                    <th class="text-center nowrap" style="text-align: center;">Due Days</th>
                @endif
                @if($showDispatchedDate)
                    <th class="text-center nowrap" style="text-align: center;">Dispatched Date</th>
                @endif
                <th class="text-left" style="text-align: left;">Customer</th>
                <th class="text-left" style="text-align: left;">Product Details</th>
                <th class="text-right nowrap" style="color: #027a48; text-align: right; padding-right: 6px;">Ord. Qty</th>
                <th class="text-right nowrap" style="color: #b37400; text-align: right; padding-right: 6px;">Disp. Qty</th>
                <th class="text-right nowrap" style="color: #b42318; text-align: right; padding-right: 6px;">Pend. Qty</th>
                <th class="text-right nowrap" style="text-align: right; padding-right: 6px;">Amount</th>
                <th class="text-center nowrap" style="text-align: center;">Status</th>
            </tr>
        </thead>
        <tbody>
        @forelse($rows as $idx => $logRow)
            @php
                $rawStatus = strtoupper(trim(str_replace('_', ' ', $logRow['status'] ?? 'PENDING')));
                $displayStatus = match($rawStatus) {
                    'FULLY DISPATCHED', 'COMPLETED', 'DONE' => 'FULLY DISPATCHED',
                    'PARTIAL DISPATCH', 'PARTIAL PENDING', 'PARTIAL' => 'PARTIAL',
                    'CANCELLED' => 'CANCELLED',
                    default => 'PENDING',
                };
                $badgeClass = match($displayStatus) {
                    'FULLY DISPATCHED' => 'badge-fully-dispatched',
                    'PARTIAL' => 'badge-partial-dispatch',
                    'CANCELLED' => 'badge-cancelled',
                    default => 'badge-pending',
                };
                $itemCount = count($logRow['items'] ?? []);
                $isRowFullyDispatched = in_array($rawStatus, ['FULLY DISPATCHED', 'COMPLETED', 'DONE']);
                $rowBg = ($idx % 2 === 0) ? '#ffffff' : '#fafafa';
            @endphp
            @foreach($logRow['items'] as $itemIdx => $item)
                @php
                    $isFirst = ($itemIdx === 0);
                    $isLast = ($itemIdx === $itemCount - 1);

                    if ($itemCount === 1) {
                        $orderClass = 'cell-merge-single';
                        $itemClass = 'cell-item-first cell-item-last';
                    } elseif ($isFirst) {
                        $orderClass = 'cell-merge-first';
                        $itemClass = 'cell-item-first';
                    } elseif ($isLast) {
                        $orderClass = 'cell-merge-last';
                        $itemClass = 'cell-item-sub cell-item-last';
                    } else {
                        $orderClass = 'cell-merge-mid';
                        $itemClass = 'cell-item-sub';
                    }
                @endphp
                <tr style="background-color: {{ $rowBg }};">
                    <td class="text-center {{ $orderClass }}" style="vertical-align: top; text-align: center;">
                        @if($isFirst)
                            <strong>{{ $logRow['dispatch_id'] }}</strong>
                        @endif
                    </td>
                    <td class="text-center {{ $orderClass }}" style="vertical-align: top; text-align: center; padding: 4px 2px;">
                        @if($isFirst)
                            <div style="font-weight: 700; color: #101828; font-size: 7.5px;">{{ $logRow['order_date'] }}</div>
                            @if(!empty($logRow['due_date']))
                                <div style="margin-top: 3px; font-size: 6.8px; color: #0284c7; font-weight: 800; background: #e0f2fe; padding: 2px 3px; border-radius: 3px; border: 1px solid #bae6fd;">
                                    EXPECTED DELIVERY DATE: {{ $logRow['due_date'] }}
                                </div>
                            @else
                                <div style="margin-top: 2px; font-size: 6.5px; color: #98a2b3;">
                                    EXPECTED DELIVERY DATE: —
                                </div>
                            @endif
                        @endif
                    </td>
                    @if($showDueDays)
                        <td class="text-center {{ $orderClass }}" style="vertical-align: top; text-align: center; font-weight: bold; color: #344054; font-size: 8px;">
                            @if($isFirst)
                                @if(!$isRowFullyDispatched)
                                    {{ $logRow['due_days_text'] ?? '0 Days' }}
                                @else
                                    -
                                @endif
                            @endif
                        </td>
                    @endif
                    @if($showDispatchedDate)
                        <td class="text-center {{ $orderClass }}" style="vertical-align: top; text-align: center; font-size: 8px; color: #101828;">
                            @if($isFirst)
                                @if($rawStatus !== 'PENDING')
                                    {{ $logRow['dispatch_date'] ?? '-' }}
                                @else
                                    -
                                @endif
                            @endif
                        </td>
                    @endif
                    <td class="text-left {{ $orderClass }}" style="vertical-align: top; text-align: left;">
                        @if($isFirst)
                            <strong>{{ $logRow['customer'] }}</strong>
                            @if(!empty($logRow['sales_by']) && $logRow['sales_by'] !== 'N/A')
                                <div style="font-size: 7px; color: #475467; margin-top: 1px; font-weight: normal;">BY: {{ $logRow['sales_by'] }}</div>
                            @endif
                            @if(!empty($logRow['lr_copy']))
                                <div style="margin-top: 2px; font-size: 6.8px; color: #92400e; font-weight: 800; background: #fffbeb; padding: 1.5px 4px; border-radius: 3px; border: 1px solid #f59e0b; display: inline-block;">LR: {{ $logRow['lr_copy'] }}</div>
                            @endif
                        @endif
                    </td>
                    <td class="text-left {{ $itemClass }}" style="vertical-align: top; text-align: left;">
                        <div style="font-weight: bold; color: #101828;">{{ $item['product'] }}</div>
                    </td>
                    <td class="text-right text-green {{ $itemClass }} nowrap" style="vertical-align: top; text-align: right; white-space: nowrap; padding-right: 6px;">
                        <strong>{!! str_replace(' ', '&nbsp;', e($item['ordered_qty_formatted'] ?? (number_format($item['ordered_qty'] ?? 0) . ' KG'))) !!}</strong>
                    </td>
                    <td class="text-right {{ $itemClass }} nowrap" style="vertical-align: top; color: #b37400; text-align: right; white-space: nowrap; padding-right: 6px;">
                        <strong>{!! str_replace(' ', '&nbsp;', e($item['dispatch_qty_formatted'] ?? (number_format($item['qty'] ?? 0) . ' KG'))) !!}</strong>
                    </td>
                    <td class="text-right {{ $itemClass }} nowrap" style="vertical-align: top; color: #b42318; text-align: right; white-space: nowrap; padding-right: 6px;">
                        <strong>{!! str_replace(' ', '&nbsp;', e($item['pending_qty_formatted'] ?? (number_format($item['pending_qty'] ?? 0) . ' KG'))) !!}</strong>
                    </td>
                    <td class="text-right {{ $itemClass }} nowrap" style="vertical-align: top; text-align: right; white-space: nowrap; padding-right: 6px;">
                        <strong>Rs.&nbsp;{{ number_format($item['amount'], 2) }}</strong>
                    </td>
                    @php
                        $itemStatusLabel = strtoupper(trim((string)($item['item_status'] ?? '')));
                        if ($itemStatusLabel === '') {
                            $iOrd = (float)($item['ordered_qty'] ?? 0);
                            $iDisp = (float)($item['qty'] ?? 0);
                            $iPend = (float)($item['pending_qty'] ?? max(0, $iOrd - $iDisp));
                            if ($rawStatus === 'CANCELLED') {
                                $itemStatusLabel = 'CANCELLED';
                            } elseif ($iOrd > 0 && $iPend <= 0.001) {
                                $itemStatusLabel = 'DISPATCHED';
                            } elseif ($iDisp > 0.001) {
                                $itemStatusLabel = 'PARTIAL DISPATCH';
                            } else {
                                $itemStatusLabel = 'NOT DISPATCHED';
                            }
                        }
                        $itemBadgeClass = match($itemStatusLabel) {
                            'DISPATCHED', 'FULLY DISPATCHED' => 'badge-fully-dispatched',
                            'PARTIAL DISPATCH', 'PARTIAL' => 'badge-partial-pending',
                            'CANCELLED' => 'badge-cancelled',
                            default => 'badge-pending',
                        };
                    @endphp
                    <td class="text-center {{ $itemClass }} nowrap" style="vertical-align: top; text-align: center;">
                        <span class="badge {{ $itemBadgeClass }}">
                            {{ $itemStatusLabel }}
                        </span>
                    </td>
                </tr>
            @endforeach
        @empty
            @php
                $colSpanCount = 4 + ($showDueDays ? 1 : 0) + ($showDispatchedDate ? 1 : 0) + 5;
            @endphp
            <tr>
                <td colspan="{{ $colSpanCount }}" class="text-center" style="padding: 15px; color: #667085;">No dispatch history found for the selected filters.</td>
            </tr>
        @endforelse
        @if(count($rows) > 0)
            @php
                $labelColSpan = 4 + ($showDueDays ? 1 : 0) + ($showDispatchedDate ? 1 : 0);
            @endphp
            <tr class="total-row">
                <td colspan="{{ $labelColSpan }}" style="text-align: right; padding-right: 8px; vertical-align: middle;">TOTAL</td>
                <td class="text-right text-green nowrap" style="text-align: right; white-space: nowrap; padding-right: 6px; vertical-align: middle;">{{ number_format($totalOrderedQty ?? 0) }}&nbsp;KG</td>
                <td class="text-right nowrap" style="color: #b37400; text-align: right; white-space: nowrap; padding-right: 6px; vertical-align: middle;">{{ number_format($totalQuantity) }}&nbsp;KG</td>
                <td class="text-right nowrap" style="color: {{ ($totalPendingQty ?? 0) > 0 ? '#b42318' : 'inherit' }}; text-align: right; white-space: nowrap; padding-right: 6px; vertical-align: middle;">{{ number_format($totalPendingQty ?? 0) }}&nbsp;KG</td>
                <td class="text-right nowrap" style="text-align: right; white-space: nowrap; padding-right: 6px; vertical-align: middle;">Rs.&nbsp;{{ number_format($totalValue, 2) }}</td>
                <td style="vertical-align: middle;"></td>
            </tr>
        @endif
        </tbody>
    </table>

    <div class="page-break-avoid">
        <!-- Grouped Summaries -->
        <table class="summary-container-table">
            <tr>
                <!-- Customer Summary -->
                <td class="summary-cell">
                    <div class="section-header" style="margin-top: 0;">CUSTOMER-WISE SUMMARY</div>
                    <table class="summary-subtable">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th style="width: 30%; text-align: center;" class="text-center">Dispatch Count</th>
                                <th style="width: 35%; text-align: right;" class="text-right">Quantity</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $cTotalQty = 0; $cTotalCount = 0; @endphp
                            @forelse($customerSummary as $cs)
                                @php $cTotalQty += $cs['qty']; $cTotalCount += $cs['count']; @endphp
                                <tr>
                                    <td><strong>{{ $cs['customer'] }}</strong></td>
                                    <td class="text-center">{{ $cs['count'] }}</td>
                                    <td class="text-right"><strong>{{ number_format($cs['qty']) }} KG</strong></td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center" style="color: #667085;">No summary data</td></tr>
                            @endforelse
                            @if(count($customerSummary) > 0)
                                <tr class="total-row">
                                    <td>TOTAL</td>
                                    <td class="text-center">{{ $cTotalCount }}</td>
                                    <td class="text-right">{{ number_format($cTotalQty) }} KG</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </td>
                
                <td class="summary-spacer"></td>
                
                <!-- Product Summary -->
                <td class="summary-cell">
                    <div class="section-header" style="margin-top: 0;">PRODUCT-WISE SUMMARY</div>
                    <table class="summary-subtable">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th style="width: 30%; text-align: center;" class="text-center">Dispatch Count</th>
                                <th style="width: 35%; text-align: right;" class="text-right">Quantity</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $pTotalQty = 0; $pTotalCount = 0; @endphp
                            @forelse($productSummary as $ps)
                                @php $pTotalQty += $ps['qty']; $pTotalCount += $ps['count']; @endphp
                                <tr>
                                    <td><strong>{{ $ps['product'] }}</strong></td>
                                    <td class="text-center">{{ $ps['count'] }}</td>
                                    <td class="text-right"><strong>{{ number_format($ps['qty']) }} KG</strong></td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center" style="color: #667085;">No summary data</td></tr>
                            @endforelse
                            @if(count($productSummary) > 0)
                                <tr class="total-row">
                                    <td>TOTAL</td>
                                    <td class="text-center">{{ $pTotalCount }}</td>
                                    <td class="text-right">{{ number_format($pTotalQty) }} KG</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>

        <!-- Signatures and footer -->
        <table class="footer-table">
            <tr>
                <td class="footer-left">
                    Generated By: {{ $userName }}<br>
                    Generated On: {{ $generatedOn }}<br>
                    Report ID: {{ $reportId }}
                </td>
                <td class="footer-right">
                    <div class="signature-line"></div>
                    <strong>Authorized Signature</strong><br>
                    PPF ERP System
                </td>
            </tr>
        </table>
    </div>

</div>
</body>
</html>