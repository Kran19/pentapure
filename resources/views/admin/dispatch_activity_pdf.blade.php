<!DOCTYPE html>
<html>
<head>
    <title>Dispatch Activity Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #333; text-transform: uppercase; background-color: #ffffff; }
        .header { text-align: center; margin-bottom: 20px; border-bottom: 3px solid #f8c300; padding-bottom: 10px; }
        .header .brand-title { font-size: 24px; font-weight: bold; color: #101828; margin: 0; }
        .header .tagline { font-size: 14px; font-weight: bold; color: #101828; margin-top: 5px; }
        .header .report-title { margin-top: 15px; padding-top: 10px; border-top: 1px solid #ccc; font-size: 14px; font-weight: bold; color: #344054; }
        .header p { margin: 5px 0 0; color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th { background-color: #f8c300; color: #101828; text-align: left; padding: 8px; border: 1px solid #ddd; }
        td { padding: 8px; border: 1px solid #ddd; vertical-align: top; }
        .badge { padding: 2px 6px; border-radius: 4px; font-size: 10px; font-weight: bold; }
        .badge-done { background: #d4edda; color: #155724; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-partial { background: #e2e3e5; color: #383d41; }
        .badge-cancelled { background: #f8d7da; color: #721c24; }
        .footer { margin-top: 30px; font-size: 10px; color: #888; text-align: center; }
        .items-list { margin: 0; padding-left: 15px; }
    </style>
</head>
<body>
    <div class="header">
        <table style="width: 100%; border-collapse: collapse; margin-top: 0; margin-bottom: 10px;">
            <tr>
                <td style="width: 20%; text-align: left; vertical-align: middle; border: none; background: transparent;">
                    @if(file_exists(public_path('logo.png')))
                        <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('logo.png'))) }}" style="width: 50px; height: 50px; object-fit: contain;">
                    @endif
                </td>
                <td style="width: 60%; text-align: center; vertical-align: middle; border: none; background: transparent;">
                    <div class="brand-title">PPF</div>
                    <div class="tagline">FOOD &amp; SPICES PVT. LTD.</div>
                </td>
                <td style="width: 20%; text-align: right; vertical-align: middle; border: none; background: transparent;">
                    @if(file_exists(public_path('logo.png')))
                        <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('logo.png'))) }}" style="width: 50px; height: 50px; object-fit: contain;">
                    @endif
                </td>
            </tr>
        </table>
        <div class="report-title">Dispatch Order Activity Report</div>
        <p>Generated on: {{ now()->format('d M Y, h:i A') }}</p>
    </div>

    <table>
        <thead>
            <tr>
                <th>Order ID</th>
                <th>Date</th>
                <th>Customer / Company</th>
                <th style="width: 35%;">Items & Details</th>
                <th>Status</th>
                <th>Dispatch Details</th>
            </tr>
        </thead>
        @php
            $groupedOrders = $orders->groupBy(function($order) {
                $d = $order->date ? \Carbon\Carbon::parse($order->date) : $order->created_at;
                return $d ? $d->format('Y-m-d') : 'Unknown';
            });
        @endphp
        <tbody>
            @foreach($groupedOrders as $dateKey => $dateOrders)
                <tr style="background-color: #f1f5f9;">
                    <td colspan="6" style="padding: 6px 8px; font-weight: bold; font-size: 11px; color: #1e293b; background: #e2e8f0; border: 1px solid #cbd5e1;">
                        DATE: {{ $dateKey !== 'Unknown' ? \Carbon\Carbon::parse($dateKey)->format('d M Y (l)') : 'Other Date' }}
                        <span style="font-size: 9px; color: #475569; margin-left: 8px;">
                            ({{ count($dateOrders) }} {{ count($dateOrders) === 1 ? 'Order' : 'Orders' }})
                        </span>
                    </td>
                </tr>
                @foreach($dateOrders as $order)
                @php
                    $orderDate = $order->date ? \Carbon\Carbon::parse($order->date) : $order->created_at;
                    $isCancelled = strtoupper(trim((string)($order->status ?? ''))) === 'CANCELLED';
                    $label = 'Pending';
                    if ($isCancelled) {
                        $label = 'Cancelled';
                    } elseif (in_array($order->dispatch_status, ['DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED'])) {
                        $label = 'Fully Dispatch';
                    } elseif (in_array($order->dispatch_status, ['PARTIAL', 'PARTIAL_PENDING', 'PARTIAL PENDING'])) {
                        $label = 'Partial';
                    } elseif ($order->dispatch_status === 'PENDING' || !$order->dispatch_status) {
                        $label = 'Pending';
                    }
                @endphp
                <tr>
                    <td>
                        <strong>#{{ $order->id }}</strong>
                        @if($isCancelled)
                            <br><span class="badge badge-cancelled" style="font-size:8px;">CANCELLED</span>
                        @endif
                    </td>
                    <td>
                        {{ $orderDate ? $orderDate->format('d M Y, h:i A') : '—' }}
                        @if($order->due_date)
                            @php
                                $rawSt = strtoupper(trim((string)($order->dispatch_status ?? 'PENDING')));
                                $diffDays = (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($order->due_date)->startOfDay(), false);
                                $dueDaysText = '';
                                if (!in_array($rawSt, ['DONE', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED', 'FULLY_DISPATCHED'])) {
                                    if ($diffDays < 0) {
                                        $dueDaysText = ' (' . abs($diffDays) . 'd overdue)';
                                    } elseif ($diffDays === 0) {
                                        $dueDaysText = ' (Due today)';
                                    } else {
                                        $dueDaysText = ' (' . $diffDays . 'd left)';
                                    }
                                }
                            @endphp
                            <div style="font-size:9px; color:#0284c7; font-weight:bold; margin-top:2px; background: rgba(2, 132, 199, 0.08); padding: 2px 4px; border-radius: 3px; display: inline-block;">
                                EXPECTED DELIVERY DATE: {{ \Carbon\Carbon::parse($order->due_date)->format('d M Y') }}{{ $dueDaysText }}
                            </div>
                        @endif
                        @php
                            $pdfDispatchLog = $order->dispatchLog ?? ($order->dispatchLogs ? $order->dispatchLogs->sortByDesc('created_at')->first() : null);
                            $pdfDispDate = ($pdfDispatchLog && $pdfDispatchLog->created_at)
                                ? $pdfDispatchLog->created_at->format('d M Y')
                                : (($pdfDispatchLog && $pdfDispatchLog->date) ? \Carbon\Carbon::parse($pdfDispatchLog->date)->format('d M Y') : null);
                            if (!$pdfDispDate && in_array($order->dispatch_status, ['DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED']) && $order->updated_at) {
                                $pdfDispDate = $order->updated_at->format('d M Y');
                            }
                        @endphp
                        @if(!empty($pdfDispDate))
                            <br>
                            <div style="font-size:9px; color:#16a34a; font-weight:bold; margin-top:2px; background: rgba(22, 163, 74, 0.08); padding: 2px 4px; border-radius: 3px; display: inline-block;">
                                DISPATCH DATE: {{ $pdfDispDate }}
                            </div>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $order->company?->name ?? 'N/A' }}</strong><br>
                        <span style="font-size:10px; color:#666;">By: {{ $order->creator?->name ?? 'System' }}</span>
                    </td>
                    <td>
                        <ul class="items-list" style="margin: 0; padding-left: 15px; list-style-type: none; padding: 0;">
                        @foreach($order->items as $item)
                            @php
                                $actOrdQ = (float) ($item->quantity ?? 0);
                                $actDispQ = (float) ($item->dispatched_qty ?? 0);
                                $actPendQ = max(0, $actOrdQ - $actDispQ);
                                if ($isCancelled) {
                                    $actItemSt = 'CANCELLED';
                                    $actItemCls = 'badge-cancelled';
                                } elseif ($actOrdQ > 0 && $actPendQ <= 0.001) {
                                    $actItemSt = 'DISPATCHED';
                                    $actItemCls = 'badge-done';
                                } elseif ($actDispQ > 0.001) {
                                    $actItemSt = 'PARTIAL DISPATCH';
                                    $actItemCls = 'badge-pending';
                                } else {
                                    $actItemSt = 'NOT DISPATCHED';
                                    $actItemCls = 'badge-cancelled';
                                }
                            @endphp
                            <li style="margin-bottom: 5px; border-bottom: 1px solid #eee; padding-bottom: 5px;">
                                - {{ $item->product ? $item->product->formatName($item->grade) : 'Unknown' }}: <strong>{{ $item->quantity }} {{ $item->product?->unit }}</strong>
                                <span class="badge {{ $actItemCls }}" style="font-size:8px; margin-left:4px;">{{ $actItemSt }}</span>
                                <div style="font-size:10px; color:#555; padding-left: 10px;">
                                    Dispatched: {{ $actDispQ }} {{ $item->product?->unit }} |
                                    Pending: {{ $actPendQ }} {{ $item->product?->unit }}
                                </div>
                            </li>
                        @endforeach
                        </ul>
                        @if($order->notes)
                            <div style="font-size:10px; font-weight:bold; margin-top:6px; background-color:#ffffff; color:#dc2626; padding:5px 7px; border-radius:4px; border:1px solid #fecaca;"><span style="color:#000000;">Sales Note:</span> {{ $order->notes }}</div>
                        @endif
                    </td>
                    <td>
                        @if($isCancelled)
                            <span class="badge badge-cancelled">Cancelled</span>
                        @else
                            {{ $label }}
                        @endif
                    </td>
                    <td>
                        @if($order->dispatchLog)
                            <div>Transporter: {{ $order->transporter?->name ?? 'N/A' }}</div>
                            <div style="font-size:10px; color:#666;">Dispatched by: {{ $order->dispatchLog->user?->name }}</div>
                            @if($order->dispatchLog->created_at)
                                <div style="font-size:10px; color:#16a34a; font-weight:bold;">Dispatched: {{ $order->dispatchLog->created_at->format('d M Y, h:i A') }}</div>
                            @endif
                            @if($order->dispatchLog->driver_no)
                                <div style="font-size:10px; color:#666;">Driver: {{ $order->dispatchLog->driver_no }}</div>
                            @endif
                            @if($order->dispatchLog->lr_no)
                                <div style="font-size:10px; color:#666;">LR No: {{ $order->dispatchLog->lr_no }}</div>
                            @endif
                            @php
                                $actPdfLrModes = ($order->relationLoaded('dispatchLogs') && $order->dispatchLogs->isNotEmpty() ? $order->dispatchLogs : collect([$order->dispatchLog]))
                                    ->map(fn($dl) => \App\Models\DispatchLog::lrTypeLabel($dl->lr_type ?? null))
                                    ->filter()
                                    ->unique()
                                    ->values()
                                    ->all();
                            @endphp
                            @if(!empty($actPdfLrModes))
                                <div style="font-size:10px; font-weight:bold; color:#92400e;">LR Copy: {{ implode(', ', $actPdfLrModes) }}</div>
                            @endif
                        @else
                            <span style="color:#888;">Not dispatched yet</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        Generated by PentaPure ERP System on {{ now()->format('d M Y, h:i A') }}
    </div>
</body>
</html>
