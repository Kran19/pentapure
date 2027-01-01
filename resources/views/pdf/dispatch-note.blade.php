<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $dispatchNo }} - Dispatch Note</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 12mm 10mm 12mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #101828;
            margin: 0;
            padding: 0;
            line-height: 1.35;
            text-transform: uppercase;
        }
        .page { width: 100%; position: relative; }
        
        /* Header & Logo */
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; border-bottom: 2px solid #f8c300; padding-bottom: 6px; }
        .header-logo-cell { width: 60%; vertical-align: middle; }
        .header-contact-cell { width: 40%; text-align: right; vertical-align: middle; font-size: 9px; color: #475467; }
        .brand-title { font-size: 26px; font-weight: 800; color: #101828; letter-spacing: 0.5px; line-height: 1.1; }
        .brand-tagline { font-size: 12px; color: #b45309; font-weight: bold; letter-spacing: 0.8px; margin-top: 2px; }
        
        .title { text-align: center; font-size: 15px; font-weight: 800; letter-spacing: 1px; color: #101828; margin: 4px 0 10px 0; }
        
        /* Top Metadata Grid */
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; background-color: #fcfcfd; border: 1px solid #eaecf0; border-radius: 4px; }
        .meta-inner-table { width: 100%; border-collapse: collapse; }
        .meta-inner-table td { padding: 2px 0; font-size: 9.5px; vertical-align: middle; }
        .meta-lbl { width: 95px; font-weight: bold; color: #475467; white-space: nowrap; }
        .meta-colon { width: 12px; color: #475467; text-align: center; font-weight: bold; white-space: nowrap; }
        .meta-val { color: #101828; white-space: nowrap; }
        
        .badge { display: inline-block; padding: 2px 5px; font-size: 7.5px; font-weight: 700; border-radius: 4px; text-transform: uppercase; white-space: nowrap; }
        .badge-dispatched { background: #ecfdf3; color: #027a48; border: 1px solid #abefc6; }
        .badge-pending, .badge-partial { background: #fffaeb; color: #b54708; border: 1px solid #fedf89; }
        .badge-not-dispatched { background: #fef3f2; color: #b42318; border: 1px solid #fecdca; }
        
        /* Details Grid: Customer & Transport */
        .details-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .details-cell { width: 49%; vertical-align: top; }
        .details-spacer { width: 2%; }
        
        .section-header { background: #f8c300; color: #101828; padding: 5px 8px; font-weight: bold; font-size: 10.5px; border-radius: 4px 4px 0 0; text-transform: uppercase; letter-spacing: 0.5px; }
        .section-box { border: 1px solid #d0d5dd; border-top: none; border-radius: 0 0 4px 4px; padding: 6px 8px; min-height: 85px; }
        .section-box table { width: 100%; border-collapse: collapse; }
        .section-box td { padding: 3px 0; vertical-align: top; }
        .section-box td.lbl { width: 110px; font-weight: bold; color: #475467; }
        .section-box td.val { color: #101828; }
        
        /* Items Table */
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; table-layout: fixed; }
        .items-table th { background: #f8c300; color: #101828; padding: 5px 3px; font-weight: bold; text-align: left; font-size: 8px; border: 1px solid #344054; vertical-align: middle; line-height: 1.15; }
        .items-table td { padding: 5px 4px; border: 1px solid #d0d5dd; font-size: 8.5px; vertical-align: middle; }
        .items-table tr.total-row td { font-weight: bold; background: #f9fafb; border-top: 2px solid #f8c300; font-size: 8.5px; }
        
        /* Footer signatures */
        .footer-table { width: 100%; border-collapse: collapse; margin-top: 15px; border-top: 1px solid #eaecf0; padding-top: 10px; }
        .footer-left { width: 50%; font-size: 8px; color: #667085; vertical-align: bottom; }
        .footer-right { width: 50%; text-align: right; font-size: 10px; vertical-align: bottom; }
        .signature-line { border-top: 1px solid #475467; width: 160px; margin-left: auto; margin-top: 25px; margin-bottom: 4px; }
        
        .text-green { color: #027a48; font-weight: bold; }
        .text-red { color: #b54708; font-weight: bold; }
        .nowrap { white-space: nowrap !important; }
        .text-right,
        .items-table th.text-right,
        .items-table td.text-right { text-align: right !important; }
        .text-center,
        .items-table th.text-center,
        .items-table td.text-center { text-align: center !important; }
        .text-left,
        .items-table th.text-left,
        .items-table td.text-left { text-align: left !important; }
        
        .page-break-avoid { page-break-inside: avoid; }
    </style>
</head>
<body>
<div class="page">
    
    <!-- Branding Header -->
    <table class="header-table">
        <tr>
            <td class="header-logo-cell">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 58px; vertical-align: middle; padding: 0;">
                            @if(extension_loaded('gd') && file_exists(public_path('logo.png')))
                                <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('logo.png'))) }}" style="width: 52px; height: 52px; object-fit: contain;">
                            @endif
                        </td>
                        <td style="vertical-align: middle; padding: 0 0 0 8px;">
                            <div class="brand-title">PPF</div>
                        </td>
                    </tr>
                </table>
            </td>
            <td class="header-contact-cell">
                <div style="margin-bottom: 1px;">Phone: +91 98765 43210</div>
                <div style="margin-bottom: 1px;">Email: info@pentapure.com</div>
                <div>Web: www.pentapure.com</div>
            </td>
        </tr>
    </table>

    <div class="title">DISPATCH NOTE</div>

    <!-- Top Metadata Grid: Order Date, Order No, Dispatch Date, Dispatch No, Dispatch By, Order By -->
    <table class="meta-table">
        <tr>
            <td style="width: 33.33%; vertical-align: top; padding: 6px 12px;">
                <table class="meta-inner-table">
                    <tr>
                        <td class="meta-lbl">Order Date</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $orderDate }}</td>
                    </tr>
                    <tr>
                        <td class="meta-lbl">Order No.</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val"><strong>{{ $orderNo }}</strong></td>
                    </tr>
                </table>
            </td>
            <td style="width: 33.33%; vertical-align: top; padding: 6px 12px; border-left: 1px solid #eaecf0;">
                <table class="meta-inner-table">
                    <tr>
                        <td class="meta-lbl">Dispatch Date</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $dispatchDate }}</td>
                    </tr>
                    <tr>
                        <td class="meta-lbl">Dispatch No.</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val"><strong>{{ $dispatchNo }}</strong></td>
                    </tr>
                </table>
            </td>
            <td style="width: 33.33%; vertical-align: top; padding: 6px 12px; border-left: 1px solid #eaecf0;">
                <table class="meta-inner-table">
                    <tr>
                        <td class="meta-lbl">Dispatch By</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val"><strong>{{ $generatedBy }}</strong></td>
                    </tr>
                    <tr>
                        <td class="meta-lbl">Order By</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val"><strong>{{ $orderGeneratedBy }}</strong></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Customer & Transport Details -->
    <table class="details-table">
        <tr>
            <!-- Customer Box -->
            <td class="details-cell">
                <div class="section-header">CUSTOMER DETAILS</div>
                <div class="section-box">
                    <table>
                        <tr><td class="lbl">Customer Name</td><td class="val">: <strong>{{ $company->name }}</strong></td></tr>
                        <tr><td class="lbl">Address</td><td class="val">: {{ $company->address ?? 'N/A' }}</td></tr>
                        <tr><td class="lbl">Pincode</td><td class="val">: {{ $company->pincode ?? 'N/A' }}</td></tr>
                        <tr><td class="lbl">GST Number</td><td class="val">: {{ $company->gst ?? 'N/A' }}</td></tr>
                        <tr><td class="lbl">Customer Number</td><td class="val">: {{ $company->contact ?? 'N/A' }}</td></tr>
                    </table>
                </div>
                
                <!-- Dispatch Type Box -->
                <div style="margin-top: 8px; padding: 6px 8px; border: 1px solid #d0d5dd; border-radius: 4px; background: #fff;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td style="width: 95px; font-weight: bold; color: #475467; font-size: 9.5px; vertical-align: middle;">Dispatch Type</td>
                            <td style="font-size: 9.5px; color: #101828;">: <span class="badge {{ $totalPendingQty <= 0 ? 'badge-dispatched' : 'badge-pending' }}">{{ $dispatchType }}</span></td>
                        </tr>
                    </table>
                </div>
            </td>
            
            <td class="details-spacer"></td>
            
            <!-- Transport Box (Without LR Number) -->
            <td class="details-cell">
                <div class="section-header">TRANSPORT DETAILS</div>
                <div class="section-box">
                    <table>
                        <tr><td class="lbl">Transporter</td><td class="val">: <strong>{{ $transporter->name ?? 'N/A' }}</strong></td></tr>
                        <tr><td class="lbl">Contact Number</td><td class="val">: {{ !empty($log->driver_no) ? $log->driver_no : (!empty($transporter->contact) && $transporter->contact !== '—' ? $transporter->contact : 'N/A') }}</td></tr>
                        <tr><td class="lbl">Vehicle Number</td><td class="val">: {{ !empty($log->vehicle_no) ? $log->vehicle_no : (!empty($transporter->vehicles) && $transporter->vehicles !== '—' ? $transporter->vehicles : 'N/A') }}</td></tr>
                        <tr><td class="lbl">Dispatch Date</td><td class="val">: {{ $dispatchDate }}</td></tr>
                        @php $dnLrTypeLabel = $lrTypeLabel ?? \App\Models\DispatchLog::lrTypeLabel($log->lr_type ?? null); @endphp
                        @if(!empty($dnLrTypeLabel))
                            <tr><td class="lbl">LR Copy</td><td class="val">: <strong style="color:#92400e;">{{ $dnLrTypeLabel }}</strong></td></tr>
                        @endif
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <!-- Full-Width Sales Note / Remarks Box -->
    @php
        $dnSalesRemark = trim((string)($salesRemarks ?? $remarks ?? ''));
        $dnDispatchRemark = trim((string)($dispatchRemarks ?? ''));
        $dnShowSeparateDispatchRemark = $dnDispatchRemark !== '' && $dnSalesRemark !== '' && $dnDispatchRemark !== $dnSalesRemark;
    @endphp
    @if($dnSalesRemark !== '')
    <div style="margin-bottom: 10px;">
        <div class="section-header" style="border-radius: 4px 4px 0 0; margin-bottom: 0; background: #ffffff; color: #000000; border: 1px solid #fecaca;">SALES NOTE / REMARKS / SPECIAL INSTRUCTIONS</div>
        <div class="section-box" style="border: 1px solid #fecaca; border-top: none; border-radius: 0 0 4px 4px; padding: 8px 10px; min-height: auto; font-size: 10px; font-weight: bold; color: #dc2626; line-height: 1.45; background: #ffffff;">
            {!! nl2br(e($dnSalesRemark)) !!}
        </div>
    </div>
    @endif
    @if($dnShowSeparateDispatchRemark)
    <div style="margin-bottom: 10px;">
        <div class="section-header" style="border-radius: 4px 4px 0 0; margin-bottom: 0;">DISPATCH NOTE</div>
        <div class="section-box" style="border: 1px solid #d0d5dd; border-top: none; border-radius: 0 0 4px 4px; padding: 8px 10px; min-height: auto; font-size: 9.5px; color: #101828; line-height: 1.4; background: #fff;">
            {!! nl2br(e($dnDispatchRemark)) !!}
        </div>
    </div>
    @elseif($dnSalesRemark === '' && !empty(trim((string)($remarks ?? ''))))
    <div style="margin-bottom: 10px;">
        <div class="section-header" style="border-radius: 4px 4px 0 0; margin-bottom: 0;">REMARKS / SPECIAL INSTRUCTIONS</div>
        <div class="section-box" style="border: 1px solid #d0d5dd; border-top: none; border-radius: 0 0 4px 4px; padding: 8px 10px; min-height: auto; font-size: 9.5px; color: #101828; line-height: 1.4; background: #fff;">
            {!! nl2br(e($remarks)) !!}
        </div>
    </div>
    @endif

    <!-- Item Details -->
    <div class="section-header" style="border-radius: 4px 4px 0 0; margin-bottom: 0;">ITEM DETAILS</div>
    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 4%; text-align: center;" class="text-center">No.</th>
                <th style="width: 21%;">Product Name</th>
                <th style="width: 10%; text-align: right;" class="text-right">Ordered<br>Qty</th>
                <th style="width: 10%; text-align: right;" class="text-right">Prev. Disp.<br>Qty.</th>
                <th style="width: 11%; text-align: right;" class="text-right">Current Disp.<br>Qty.</th>
                <th style="width: 9%; text-align: right;" class="text-right">Rate<br>(&#8377;)</th>
                <th style="width: 11%; text-align: right;" class="text-right">Amount<br>(&#8377;)</th>
                <th style="width: 10%; text-align: right;" class="text-right">Pending<br>Qty</th>
                <th style="width: 14%; text-align: center;" class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @php
                $fmtPdfQty = fn($v) => floor((float)$v) == (float)$v ? number_format((float)$v, 0) : number_format((float)$v, 2);
            @endphp
            @foreach($items as $idx => $di)
                @php
                    $orderItem = $di->orderItem;
                    $orderedQtyVal = (float) ($orderItem->quantity ?? 0);
                    $currDispVal = (float) ($di->quantity ?? 0);
                    $prevDispatched = isset($di->prev_dispatched_qty)
                        ? (float) $di->prev_dispatched_qty
                        : max(0, (float)($orderItem->dispatched_qty ?? 0) - $currDispVal);
                    $pendingQty = isset($di->pending_qty)
                        ? (float) $di->pending_qty
                        : max(0, $orderedQtyVal - ($prevDispatched + $currDispVal));
                    $itemStatusLabel = $di->status_label ?? (
                        ($orderedQtyVal > 0 && $pendingQty <= 0.001)
                            ? 'DISPATCHED'
                            : ((($prevDispatched + $currDispVal) > 0.001) ? 'PARTIAL DISPATCH' : 'NOT DISPATCHED')
                    );
                    $itemBadgeClass = $itemStatusLabel === 'DISPATCHED'
                        ? 'badge-dispatched'
                        : ($itemStatusLabel === 'PARTIAL DISPATCH' ? 'badge-partial' : 'badge-not-dispatched');
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $orderItem->product ? $orderItem->product->formatName($orderItem->grade) : 'Unknown' }}</strong>
                    </td>
                    <td class="text-right" style="color: #000000; font-weight: bold;">{{ $fmtPdfQty($orderedQtyVal) }} KG</td>
                    <td class="text-right">{{ $fmtPdfQty($prevDispatched) }} KG</td>
                    <td class="text-right text-green"><strong>{{ $fmtPdfQty($currDispVal) }} KG</strong></td>
                    <td class="text-right">
                        @if($orderItem->price > 0)
                            &#8377;{{ number_format($orderItem->price, 2) }}
                        @else
                            <span class="text-red">&#8377;0.00</span>
                        @endif
                    </td>
                    <td class="text-right">
                        @if($orderItem->price > 0)
                            &#8377;{{ number_format($orderItem->price * $currDispVal, 2) }}
                        @else
                            <span class="text-red">&#8377;0.00</span>
                        @endif
                    </td>
                    <td class="text-right text-red">{{ $fmtPdfQty($pendingQty) }} KG</td>
                    <td class="text-center">
                        <span class="badge {{ $itemBadgeClass }}">{{ $itemStatusLabel }}</span>
                    </td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="2" style="text-align: right; padding-right: 8px;">TOTAL</td>
                <td class="text-right" style="text-align: right; color: #000000; font-weight: bold;">{{ $fmtPdfQty($totalOrderedQty) }}&nbsp;KG</td>
                <td class="text-right" style="text-align: right;">{{ $fmtPdfQty($totalPrevDispatchedQty) }}&nbsp;KG</td>
                <td class="text-right text-green" style="text-align: right;"><strong>{{ $fmtPdfQty($totalDispatchedQty) }}&nbsp;KG</strong></td>
                <td class="text-right"></td>
                <td class="text-right" style="text-align: right;">&#8377;{{ number_format($totalAmount, 2) }}</td>
                <td class="text-right text-red" style="text-align: right;">{{ $fmtPdfQty($totalPendingQty) }}&nbsp;KG</td>
                <td class="text-center"></td>
            </tr>
        </tbody>
    </table>

    <!-- Use a wrapper to prevent orphan/broken page layouts on signatures and summary boxes -->
    <div class="page-break-avoid">
        
        <!-- Dispatch Timeline for Order -->
        @if(count($dispatchHistory) > 1)
        <div class="section-header" style="border-radius: 4px 4px 0 0; margin-bottom: 0; margin-top: 10px;">DISPATCH TIMELINE FOR THIS ORDER</div>
        <table class="items-table" style="margin-bottom: 10px;">
            <thead>
                <tr>
                    <th style="width: 10%;" class="text-center">Round</th>
                    <th style="width: 20%;">Date & Time</th>
                    <th style="width: 15%;">Dispatch ID</th>
                    <th style="width: 55%;">Items Dispatched</th>
                </tr>
            </thead>
            <tbody>
                @foreach($dispatchHistory as $historyLog)
                    <tr style="{{ $historyLog->id === $log->id ? 'background-color: #f6fef9;' : '' }}">
                        <td class="text-center">
                            <strong>#{{ $loop->iteration }}</strong>
                            @if($historyLog->id === $log->id)
                                <br><span style="color:#027a48; font-size: 8px;">(Current)</span>
                            @endif
                        </td>
                        <td>{{ $historyLog->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                        <td>
                            <strong>DSP-{{ str_pad($historyLog->id, 4, '0', STR_PAD_LEFT) }}</strong>
                            @php $histLrMode = \App\Models\DispatchLog::lrTypeLabel($historyLog->lr_type ?? null); @endphp
                            @if($histLrMode)
                                <br><span style="color:#92400e; font-size: 7.5px; font-weight: bold;">LR: {{ $histLrMode }}</span>
                            @endif
                        </td>
                        <td>
                            @foreach($historyLog->dispatchItems as $hItem)
                                <div style="margin-bottom: 2px;">
                                    &bull; {{ $hItem->orderItem->product ? $hItem->orderItem->product->formatName($hItem->orderItem->grade) : 'Unknown' }}: 
                                    <strong style="color: #175cd3;">{{ number_format($hItem->quantity) }} KG</strong>
                                </div>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @endif

        <!-- Signatures and footer -->
        <table class="footer-table">
            <tr>
                <td class="footer-left">
                    Generated By: {{ $generatedBy }}<br>
                    Generated On: {{ $generatedOn }}<br>
                    Dispatch ID: {{ $log->id }}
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