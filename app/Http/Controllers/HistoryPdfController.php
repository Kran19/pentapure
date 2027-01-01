<?php

namespace App\Http\Controllers;

use App\Models\DispatchLog;
use App\Models\Order;
use App\Models\ProductionLog;
use App\Models\Stock;
use App\Models\Transaction;
use App\Models\Worker;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class HistoryPdfController extends Controller
{
    private function authUser(): array
    {
        return session('auth_user') ?? (auth()->check() ? auth()->user()->toArray() : []);
    }

    public function download(Request $request, ?string $arg1 = null, ?string $arg2 = null)
    {
        $panel = null;

        if ($arg2 && in_array(strtoupper($arg2), ['RAW', 'SEMI', 'FINISHED', 'SALES', 'DISPATCH', 'CASHIER', 'ATTENDANCE', 'PDF'], true)) {
            $panel = $arg2;
        } elseif ($arg1 && in_array(strtoupper($arg1), ['RAW', 'SEMI', 'FINISHED', 'SALES', 'DISPATCH', 'CASHIER', 'ATTENDANCE', 'PDF'], true)) {
            $panel = $arg1;
        } elseif ($request->route('panel')) {
            $panel = $request->route('panel');
        } elseif ($request->has('panel')) {
            $panel = $request->query('panel');
        } elseif (str_contains($request->path(), 'dispatch')) {
            $panel = 'DISPATCH';
        } elseif (str_contains($request->path(), 'sales')) {
            $panel = 'SALES';
        } elseif (str_contains($request->path(), 'cashier')) {
            $panel = 'CASHIER';
        } elseif (str_contains($request->path(), 'attendance')) {
            $panel = 'ATTENDANCE';
        }

        $panel = strtoupper($panel ?? '');
        if ($panel === 'PDF') {
            $panel = 'CASHIER';
        }
        abort_unless(in_array($panel, ['RAW', 'SEMI', 'FINISHED', 'SALES', 'DISPATCH', 'CASHIER', 'ATTENDANCE'], true), 404);
        $user = $this->authUser();
        abort_unless(in_array(($user['role'] ?? null), ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || in_array($panel, ['RAW', 'SEMI', 'FINISHED', 'SALES', 'DISPATCH', 'CASHIER', 'ATTENDANCE'], true), 403);

        if ($panel === 'CASHIER') {
            return app(\App\Http\Controllers\CashierController::class)->downloadPdf($request);
        }

        if ($panel === 'DISPATCH') {
            $data = $this->buildDispatchReportData($request);
            $pdf = Pdf::loadView('pdf.dispatch-history-report', $data)->setPaper('A4', 'landscape');
        } else {
            $data = $this->buildReportData($request, $panel);
            $pdf = Pdf::loadView('pdf.history-report', $data)->setPaper('A4', 'portrait');
        }

        [$from, $to] = $this->dateRange($request);
        $formattedFromDate = $from ? $from->format('d-m-Y') : now()->format('d-m-Y');
        $formattedToDate   = $to   ? $to->format('d-m-Y')   : now()->format('d-m-Y');
        
        if ($panel === 'SALES') {
            if ($from && $to && $from->format('Y-m-d') !== $to->format('Y-m-d')) {
                $filename = strtoupper('PPF_SALES_HISTORY_' . $formattedFromDate . 'TO' . $formattedToDate) . '.pdf';
            } else {
                $filename = strtoupper('PPF_SALES_HISTORY_' . $formattedFromDate) . '.pdf';
            }
        } elseif ($panel === 'DISPATCH') {
            $companyName = 'ALL-CUSTOMERS';
            if ($request->company_id) {
                $comp = \App\Models\Company::find($request->company_id);
                if ($comp) {
                    $companyName = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $comp->name));
                }
            }

            $statusStr = 'ALL-STATUS';
            if ($request->status) {
                $statusStr = strtoupper(trim(str_replace('_', '-', $request->status)));
            }

            $dateStr = ($from && $to && $from->format('Y-m-d') !== $to->format('Y-m-d')) 
                ? ($formattedFromDate . 'TO' . $formattedToDate) 
                : $formattedFromDate;

            $filename = strtoupper('DISPATCH_' . $companyName . '_' . $statusStr . '_' . $dateStr) . '.pdf';
            $filename = preg_replace('/[^A-Z0-9_\-\.]/', '_', strtoupper(substr($filename, 0, -4))) . '.pdf';
        } else {
            $randomSerial = rand(1000, 9999);
            if ($from && $to && $from->format('Y-m-d') !== $to->format('Y-m-d')) {
                $filename = strtoupper('PPF_' . strtoupper($panel) . '_' . $formattedFromDate . 'TO' . $formattedToDate . '_' . $randomSerial) . '.pdf';
            } else {
                $filename = strtoupper('PPF_' . strtoupper($panel) . '_' . $formattedFromDate . '_' . $randomSerial) . '.pdf';
            }
        }

        return $pdf->download($filename)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    private function buildReportData(Request $request, string $panel): array
    {
        $user = $this->authUser();
        [$from, $to] = $this->dateRange($request);
        $rows = match ($panel) {
            'RAW' => $this->rawRows($from, $to),
            'SEMI', 'FINISHED' => $this->productionRows($panel, $from, $to),
            'SALES' => $this->salesRows($from, $to),
            'DISPATCH' => $this->dispatchRows($from, $to),
            'ATTENDANCE' => $this->attendanceRows($request),
            default => $this->cashierRows($user, $from, $to),
        };

        $purchaseOrders = [];
        if (in_array($panel, ['RAW', 'SEMI', 'FINISHED'], true)) {
            $purchaseOrders = \App\Models\PurchaseOrder::with('product')
                ->where('user_id', $user['id'])
                ->whereBetween('created_at', [$from, $to])
                ->latest()
                ->get()
                ->map(fn($po) => [
                    'id' => 'PO-' . str_pad($po->id, 4, '0', STR_PAD_LEFT),
                    'date' => $po->created_at->format('d M Y'),
                    'material' => $po->product?->name ?? '-',
                    'quantity' => $po->quantity,
                    'status' => $po->status === 'DONE' ? 'READ BY ADMIN' : $po->status,
                ])->toArray();
        }

        $amountTotal = collect($rows)->sum(fn ($row) => (float) ($row['amount'] ?? 0));
        $completed = collect($rows)->whereIn('status', ['DONE', 'CLOSED', 'COMPLETED', 'PRESENT'])->count();
        $pending = collect($rows)->whereIn('status', ['PENDING', 'OPEN', 'ABSENT'])->count();

        return [
            'isAttendance' => $panel === 'ATTENDANCE',
            'panel' => ucfirst(strtolower($panel)),
            'reportId' => 'HIS-' . now()->format('His'),
            'generatedOn' => now()->format('d M Y'),
            'fromDate' => $panel === 'ATTENDANCE' ? Carbon::parse($request->month ?? now())->startOfMonth()->format('d M Y') : $from->format('d M Y'),
            'toDate' => $panel === 'ATTENDANCE' ? Carbon::parse($request->month ?? now())->endOfMonth()->format('d M Y') : $to->format('d M Y'),
            'userName' => $user['name'] ?? 'User',
            'userRole' => $user['role'] ?? $panel,
            'rows' => $rows,
            'purchaseOrders' => $purchaseOrders,
            'totalRecords' => count($rows),
            'completed' => $completed,
            'pending' => $pending,
            'approved' => collect($rows)->whereIn('status', ['APPROVED', 'DONE', 'CLOSED'])->count(),
            'amountTotal' => $amountTotal,
        ];
    }

    private function dateRange(Request $request): array
    {
        $fromInput = $request->from ?: ($request->start ?: $request->date_from);
        $toInput = $request->to ?: ($request->end ?: $request->date_to);

        if ($request->range && $request->range !== 'all' && !$fromInput && !$toInput) {
            $range = $request->range;
            if ($range === 'today') {
                $from = now()->startOfDay();
                $to = now()->endOfDay();
            } elseif ($range === 'yesterday') {
                $from = now()->subDay()->startOfDay();
                $to = now()->subDay()->endOfDay();
            } elseif ($range === 'this_week') {
                $from = now()->startOfWeek();
                $to = now()->endOfDay();
            } elseif ($range === 'last_week') {
                $from = now()->subWeek()->startOfWeek();
                $to = now()->subWeek()->endOfWeek();
            } elseif ($range === 'this_month') {
                $from = now()->startOfMonth();
                $to = now()->endOfDay();
            } elseif ($range === 'last_month') {
                $from = now()->subMonth()->startOfMonth();
                $to = now()->subMonth()->endOfMonth();
            }
        }

        if (($request->range === 'all' || !$request->range) && !$fromInput && !$toInput) {
            $earliestOrderDate = Order::min('created_at');
            try {
                $from = $earliestOrderDate ? Carbon::parse($earliestOrderDate)->startOfDay() : Carbon::parse('2020-01-01')->startOfDay();
            } catch (\Throwable $e) {
                $from = Carbon::parse('2020-01-01')->startOfDay();
            }
            $to = now()->endOfDay();
        } else {
            if (!isset($from)) {
                try {
                    $from = $fromInput ? Carbon::parse($fromInput)->startOfDay() : Carbon::parse('2020-01-01')->startOfDay();
                } catch (\Throwable $e) {
                    $from = Carbon::parse('2020-01-01')->startOfDay();
                }
            }
            if (!isset($to)) {
                try {
                    $to = $toInput ? Carbon::parse($toInput)->endOfDay() : now()->endOfDay();
                } catch (\Throwable $e) {
                    $to = now()->endOfDay();
                }
            }
        }

        return [$from, $to];
    }

    private function rawRows(Carbon $from, Carbon $to): array
    {
        $q = request('q');
        $query = Stock::with(['product', 'location'])->where('stage', 'RAW')->whereBetween('created_at', [$from, $to]);
        if ($q) {
            $query->where(function($sub) use ($q) {
                $sub->whereHas('product', function($qp) use ($q) {
                    $qp->where('name', 'like', "%{$q}%");
                })->orWhere('grade', 'like', "%{$q}%")
                  ->orWhereHas('location', function($ql) use ($q) {
                      $ql->where('name', 'like', "%{$q}%");
                  });
            });
        }
        return $query->latest()->get()
            ->map(fn ($s) => [
                'id' => 'RAW-' . str_pad($s->id, 4, '0', STR_PAD_LEFT),
                'type' => $s->transaction_type === 'IN' ? 'IN' : 'OUT',
                'date' => $s->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'status' => 'COMPLETED',
                'amount' => 0,
                'product_name' => $s->product ? $s->product->formatName($s->grade) : '-',
                'grade' => $s->grade ?? '-',
                'location' => $s->location?->name ?? 'Unassigned',
                'quantity' => $s->quantity ?? 0,
                'unit' => $s->product?->unit ?? 'kg',
                'notes' => $s->notes ?? '—',
                'transaction_type' => $s->transaction_type
            ])->toArray();
    }

    private function productionRows(string $type, Carbon $from, Carbon $to): array
    {
        $q = request('q');
        $query = ProductionLog::with(['outputProduct', 'inputs.inputProduct'])->where('type', $type)->whereBetween('created_at', [$from, $to]);
        if ($q) {
            $query->where(function($sub) use ($q) {
                $sub->whereHas('outputProduct', function($qp) use ($q) {
                    $qp->where('name', 'like', "%{$q}%");
                })->orWhere('output_grade', 'like', "%{$q}%");
            });
        }
        return $query->latest()->get()
            ->map(fn ($l) => [
                'id' => $type . '-' . str_pad($l->id, 4, '0', STR_PAD_LEFT),
                'type' => ucfirst(strtolower($type)) . ' Production',
                'date' => $l->created_at->format('d M Y'),
                'status' => 'COMPLETED',
                'amount' => 0,
                'output_product' => $l->outputProduct ? $l->outputProduct->formatName($l->output_grade) : '-',
                'output_grade' => $l->output_grade ?? '-',
                'output_qty' => $l->output_qty ?? 0,
                'unit' => $l->outputProduct?->unit ?? 'kg',
                'inputs' => collect($l->inputs)->map(fn($input) => [
                    'name' => $input->inputProduct ? $input->inputProduct->formatName($input->input_grade) : '-',
                    'grade' => $input->input_grade ?? '-',
                    'quantity' => $input->quantity ?? 0,
                ])->toArray(),
            ])->toArray();
    }

    private function salesRows(Carbon $from, Carbon $to): array
    {
        $q = request('q');
        $companyId = request('company_id');
        $salesPersonId = trim((string) request('sales_person', ''));
        $statusFilter = request('status');
        $user = $this->authUser();

        $query = Order::with(['company', 'items'])->whereBetween('created_at', [$from, $to]);
        if ($user && strtoupper((string) ($user['role'] ?? '')) === 'SALES') {
            $query->where('created_by', $user['id']);
        } elseif ($salesPersonId !== '') {
            if ($salesPersonId === 'system') {
                $query->whereNull('created_by');
            } elseif (ctype_digit($salesPersonId)) {
                $query->where('created_by', (int) $salesPersonId);
            } else {
                $query->whereRaw('1 = 0');
            }
        }
        if ($q) {
            $normalizedQ = preg_replace('/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/i', '$1#$2', trim((string) $q));
            $tokens = array_values(array_filter(preg_split('/\s+/', (string) $normalizedQ)));
            foreach ($tokens as $tok) {
                $cleanTok = ltrim($tok, '#');
                $digits = preg_match('/^(?:dsp|ord|order)?[-#]*(\d+)$/i', $tok, $m) ? $m[1] : null;
                $query->where(function($sub) use ($cleanTok, $digits) {
                    $like = '%' . $cleanTok . '%';
                    $sub->whereHas('company', function($qc) use ($like) {
                        $qc->where('name', 'like', $like);
                    })->orWhere('notes', 'like', $like)
                      ->orWhere('id', 'like', $like)
                      ->orWhere('total', 'like', $like)
                      ->orWhereHas('creator', function($qu) use ($like) {
                          $qu->where('name', 'like', $like);
                      })
                      ->orWhereHas('transporter', function($qt) use ($like) {
                          $qt->where('name', 'like', $like);
                      })
                      ->orWhereHas('items', function($qi) use ($like) {
                          $qi->where('grade', 'like', $like)
                             ->orWhereHas('product', function($qp) use ($like) {
                                 $qp->where('name', 'like', $like);
                             });
                      })
                      ->orWhereHas('dispatchLogs', function($qdl) use ($like, $digits) {
                          $qdl->where('id', 'like', $like)
                              ->orWhere('lr_no', 'like', $like)
                              ->orWhere('lr_type', 'like', $like)
                              ->orWhere('driver_no', 'like', $like)
                              ->orWhere('vehicle_no', 'like', $like);
                          if ($digits !== null) {
                              $qdl->orWhere('id', (int) $digits);
                          }
                      });
                    if ($digits !== null) {
                        $sub->orWhere('id', (int) $digits);
                    }
                });
            }
        }
        if ($companyId) {
            $query->where('company_id', $companyId);
        }
        if ($statusFilter) {
            $query->where(function($sub) use ($statusFilter) {
                if ($statusFilter === 'PENDING') {
                    $sub->where('status', '!=', 'CANCELLED')
                        ->where(function($q) {
                            $q->whereIn('dispatch_status', ['PENDING', 'OPEN', 'UNASSIGNED', 'PARTIAL', 'PARTIAL_DISPATCH', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED', 'PARTIAL_PENDING', 'PARTIAL PENDING'])
                              ->orWhereNull('dispatch_status');
                        });
                } elseif ($statusFilter === 'PARTIAL' || $statusFilter === 'PARTIAL_PENDING' || $statusFilter === 'PARTIAL_DISPATCH') {
                    $sub->where('status', '!=', 'CANCELLED')
                        ->whereIn('dispatch_status', ['PARTIAL', 'PARTIAL_DISPATCH', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED', 'PARTIAL_PENDING', 'PARTIAL PENDING']);
                } elseif ($statusFilter === 'DONE') {
                    $sub->where('status', '!=', 'CANCELLED')
                        ->whereIn('dispatch_status', ['DONE', 'COMPLETED', 'FULLY DISPATCHED', 'DISPATCHED']);
                }
            });
        }

        $orders = $query->latest()->get();
        foreach ($orders as $o) {
            foreach ($o->items as $i) {
                $i->syncDispatchedQty();
            }
        }

        return $orders->map(function ($o) {
            $totalQty = (float) collect($o->items)->sum('quantity');
            $dispQty = (float) collect($o->items)->sum('dispatched_qty');
            $remQty = (float) collect($o->items)->sum(fn($i) => max(0, (float)$i->quantity - (float)$i->dispatched_qty));

            $oStatus = strtoupper($o->status ?? '');
            $dStatus = strtoupper(str_replace('_', ' ', $o->dispatch_status ?? 'PENDING'));

            if ($oStatus === 'CANCELLED') {
                $dispStatusFormatted = 'CANCELLED';
            } elseif (($totalQty > 0 && $remQty <= 0) || in_array($dStatus, ['DONE', 'COMPLETED', 'FULLY DISPATCHED'])) {
                $dispStatusFormatted = 'FULLY DISPATCHED';
            } elseif ($dispQty > 0 || in_array($dStatus, ['PARTIAL', 'PARTIAL DISPATCH', 'PARTIALLY DISPATCHED', 'PARTIAL PENDING', 'PARTIAL_PENDING', 'PARTIAL_DISPATCH'])) {
                $dispStatusFormatted = 'PARTIAL';
            } else {
                $dispStatusFormatted = 'PENDING';
            }

            return [
                'id' => 'ORD-' . str_pad($o->id, 4, '0', STR_PAD_LEFT),
                'type' => 'Order',
                'date' => $o->created_at->format('d M Y'),
                'status' => $o->status,
                'dispatch_status' => $dispStatusFormatted,
                'amount' => (float) $o->total,
                'company_name' => $o->company?->name ?? '-',
                'total_items' => count($o->items),
                'total_qty' => $totalQty,
                'dispatched_qty' => $dispQty,
                'pending_qty' => $remQty,
            ];
        })->toArray();
    }

    private function dispatchRows(Carbon $from, Carbon $to): array
    {
        $q = request('q');
        $companyId = request('company_id');
        $status = request('status');

        $query = DispatchLog::with(['order.company', 'dispatchItems'])->whereBetween('created_at', [$from, $to]);
        if ($q) {
            $normalizedQ = preg_replace('/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/i', '$1#$2', trim((string) $q));
            $tokens = array_values(array_filter(preg_split('/\s+/', (string) $normalizedQ)));
            foreach ($tokens as $tok) {
                $cleanTok = ltrim($tok, '#');
                $digits = preg_match('/^(?:dsp|ord|order)?[-#]*(\d+)$/i', $tok, $m) ? $m[1] : null;
                $query->where(function($sub) use ($cleanTok, $digits) {
                    $like = '%' . $cleanTok . '%';
                    $sub->whereHas('order.company', function($qc) use ($like) {
                        $qc->where('name', 'like', $like);
                    })->orWhere('order_id', 'like', $like)
                      ->orWhere('id', 'like', $like)
                      ->orWhere('lr_no', 'like', $like)
                      ->orWhere('driver_no', 'like', $like)
                      ->orWhere('vehicle_no', 'like', $like)
                      ->orWhereHas('transporter', function($qt) use ($like) {
                          $qt->where('name', 'like', $like);
                      })
                      ->orWhereHas('dispatchItems.orderItem.product', function($qp) use ($like) {
                          $qp->where('name', 'like', $like);
                      });
                    if ($digits !== null) {
                        $sub->orWhere('id', (int) $digits)->orWhere('order_id', (int) $digits);
                    }
                });
            }
        }
        if ($companyId) {
            $query->whereHas('order', function($qo) use ($companyId) {
                $qo->where('company_id', $companyId);
            });
        }
        if ($status) {
            $target = strtoupper(trim(str_replace('_', ' ', $status)));
            $query->whereHas('order', function($qo) use ($target) {
                if ($target === 'FULLY DISPATCHED' || $target === 'DONE') {
                    $qo->whereIn('dispatch_status', ['DONE', 'FULLY_DISPATCHED']);
                } elseif ($target === 'PARTIAL DISPATCH' || $target === 'PARTIAL') {
                    $qo->whereIn('dispatch_status', ['PARTIAL', 'PARTIAL_PENDING']);
                } elseif ($target === 'PENDING') {
                    $qo->whereIn('dispatch_status', ['PENDING', 'OPEN', 'UNASSIGNED']);
                } else {
                    $qo->where('dispatch_status', 'like', "%{$target}%");
                }
            });
        }
        return $query->latest()->get()
            ->map(fn ($d) => [
                'id' => 'DSP-' . str_pad($d->id, 4, '0', STR_PAD_LEFT),
                'type' => 'Dispatch',
                'date' => $d->created_at->format('d M Y'),
                'status' => $d->lr_image_path ? 'DONE' : 'PENDING',
                'amount' => (float) ($d->order?->total ?? 0),
                'description' => 'Order #' . $d->order_id . ' - ' . ($d->order?->company?->name ?? 'Company') . ' - ' . $d->dispatchItems->sum('quantity') . ' kg',
                'lr_copy' => $d->lr_image_path,
            ])->toArray();
    }

    private function cashierRows(array $user, Carbon $from, Carbon $to): array
    {
        return Transaction::where('user_id', $user['id'])->whereBetween('created_at', [$from, $to])->latest()->get()
            ->map(fn ($t) => [
                'id' => 'TXN-' . str_pad($t->id, 4, '0', STR_PAD_LEFT),
                'type' => $t->type === 'IN' ? 'Income' : 'Expense',
                'date' => $t->created_at->format('d M Y'),
                'status' => 'COMPLETED',
                'amount' => $t->type === 'OUT' ? -1 * (float) $t->amount : (float) $t->amount,
                'category' => $t->category ?? 'General',
                'note' => $t->note ?? '',
                'reference' => $t->reference ?? '',
            ])->toArray();
    }

    private function attendanceRows(Request $request): array
    {
        $month = $request->month ?? now()->format('Y-m');
        $start = Carbon::parse($month)->startOfMonth()->toDateString();
        $end = Carbon::parse($month)->endOfMonth()->toDateString();

        return Worker::with(['department', 'attendances' => fn ($q) => $q->whereBetween('date', [$start, $end])])->orderBy('name')->get()
            ->map(function ($w) {
                $present = $w->attendances->where('status', 'PRESENT')->count();
                $absent = $w->attendances->where('status', 'ABSENT')->count();
                $half = $w->attendances->where('status', 'HALF_DAY')->count();
                return [
                    'id' => 'WRK-' . str_pad($w->id, 4, '0', STR_PAD_LEFT),
                    'type' => $w->department?->name ?? 'Attendance',
                    'date' => now()->format('d M Y'),
                    'status' => $absent > 0 ? 'PENDING' : 'COMPLETED',
                    'amount' => (float) $w->attendances->sum('calculated_wage'),
                    'employee' => $w->name,
                    'department' => $w->department?->name ?? '-',
                    'salary' => (float) $w->salary_amount,
                    'salaryType' => $w->salary_type,
                    'present' => $present,
                    'half' => $half,
                    'absent' => $absent,
                    'ot' => (float) $w->attendances->sum('overtime_hours'),
                    'payable' => (float) $w->attendances->sum('calculated_wage'),
                    'description' => "{$w->name}: {$present} present, {$half} half day, {$absent} absent",
                ];
            })->toArray();
    }

    public function salesOrderPdf(Request $request, ...$args)
    {
        $id = $request->route('id') ?? (count($args) > 0 ? end($args) : null);
        $order = Order::with([
            'company',
            'transporter',
            'creator',
            'items.product',
            'dispatchLogs.dispatchItems.orderItem.product',
            'dispatchLogs.user',
            'dispatchLogs.transporter',
        ])->findOrFail($id);

        foreach ($order->items as $item) {
            $item->syncDispatchedQty();
        }

        $totalOrderedQty = 0.0;
        $totalDispatchedQty = 0.0;
        $totalPendingQty = 0.0;
        $totalAmount = 0.0;

        foreach ($order->items as $item) {
            $ordQ = (float) $item->quantity;
            $dispQ = (float) $item->dispatched_qty;
            $pendQ = max(0.0, $ordQ - $dispQ);
            $totalOrderedQty += $ordQ;
            $totalDispatchedQty += $dispQ;
            $totalPendingQty += $pendQ;
            $totalAmount += (float) ($item->price * $ordQ);
        }

        $rawSt = strtoupper(trim(str_replace('_', '-', (string)($order->dispatch_status ?? $order->status ?? 'PENDING'))));
        if (($totalOrderedQty > 0 && $totalPendingQty <= 0.001) || in_array($rawSt, ['DONE', 'FULLY-DISPATCHED', 'FULLY DISPATCHED', 'COMPLETED'], true)) {
            $statusTitle = 'FULLY DISPATCH ORDER';
            $statusSlug = 'FULLY-DISPATCH';
        } elseif ($rawSt === 'PARTIAL-PENDING' || $rawSt === 'PARTIAL PENDING') {
            $statusTitle = 'PARTIAL PENDING ORDER';
            $statusSlug = 'PARTIAL-PENDING';
        } elseif ($totalDispatchedQty > 0.001 || in_array($rawSt, ['PARTIAL', 'PARTIAL-DISPATCH', 'PARTIAL DISPATCH'], true)) {
            $statusTitle = 'PARTIAL DISPATCH ORDER';
            $statusSlug = 'PARTIAL-DISPATCH';
        } else {
            $statusTitle = 'PENDING ORDER';
            $statusSlug = 'PENDING';
        }

        $dispatchHistory = $order->dispatchLogs
            ? $order->dispatchLogs->sortBy('id')->values()
            : collect();

        $orderCreatedAt = $order->created_at
            ? Carbon::parse($order->created_at)
            : ($order->date ? Carbon::parse($order->date) : now());

        $latestDispatchLog = $order->dispatchLogs ? $order->dispatchLogs->sortByDesc('created_at')->first() : null;
        $sortedLogsDesc = $order->dispatchLogs ? $order->dispatchLogs->sortByDesc('created_at')->values() : collect();

        $actualDispatchDate = null;
        if ($latestDispatchLog && $latestDispatchLog->created_at) {
            $actualDispatchDate = Carbon::parse($latestDispatchLog->created_at)->timezone('Asia/Kolkata')->format('d M Y');
        } elseif ($latestDispatchLog && !empty($latestDispatchLog->date)) {
            $actualDispatchDate = Carbon::parse($latestDispatchLog->date)->timezone('Asia/Kolkata')->format('d M Y');
        } elseif (in_array($rawSt, ['DONE', 'FULLY-DISPATCHED', 'FULLY DISPATCHED', 'COMPLETED'], true) && $order->updated_at) {
            $actualDispatchDate = Carbon::parse($order->updated_at)->timezone('Asia/Kolkata')->format('d M Y');
        }

        // Resolve effective transport details (transporter, driver contact, vehicle number) filled by dispatch user
        $effectiveTransporter = null;
        foreach ($sortedLogsDesc as $dl) {
            if ($dl->transporter && !in_array(strtoupper(trim((string)$dl->transporter->name)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
                $effectiveTransporter = $dl->transporter;
                break;
            }
        }
        if (!$effectiveTransporter && $order->transporter && !in_array(strtoupper(trim((string)$order->transporter->name)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
            $effectiveTransporter = $order->transporter;
        }

        // Link to order if order had no transporter assigned
        if (empty($order->transporter_id) && $effectiveTransporter && !empty($effectiveTransporter->id)) {
            try {
                $order->transporter_id = $effectiveTransporter->id;
                $order->saveQuietly();
            } catch (\Throwable $ignored) {}
        }

        // Resolve Contact / Driver Number
        $driverContact = null;
        foreach ($sortedLogsDesc as $dl) {
            if (!empty($dl->driver_no) && !in_array(strtoupper(trim((string)$dl->driver_no)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
                $driverContact = $dl->driver_no;
                break;
            }
        }
        if (!$driverContact && $effectiveTransporter && !empty($effectiveTransporter->contact) && !in_array(strtoupper(trim((string)$effectiveTransporter->contact)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
            $driverContact = $effectiveTransporter->contact;
        }
        if (!$driverContact && $order->transporter && !empty($order->transporter->contact) && !in_array(strtoupper(trim((string)$order->transporter->contact)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
            $driverContact = $order->transporter->contact;
        }

        // Resolve Vehicle Number
        $vehicleNumber = null;
        foreach ($sortedLogsDesc as $dl) {
            if (!empty($dl->vehicle_no) && !in_array(strtoupper(trim((string)$dl->vehicle_no)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
                $vehicleNumber = $dl->vehicle_no;
                break;
            }
        }
        if (!$vehicleNumber && $effectiveTransporter && !empty($effectiveTransporter->vehicles) && !in_array(strtoupper(trim((string)$effectiveTransporter->vehicles)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
            $vehicleNumber = $effectiveTransporter->vehicles;
        }
        if (!$vehicleNumber && $order->transporter && !empty($order->transporter->vehicles) && !in_array(strtoupper(trim((string)$order->transporter->vehicles)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true)) {
            $vehicleNumber = $order->transporter->vehicles;
        }

        $transporterName = ($effectiveTransporter && !in_array(strtoupper(trim((string)$effectiveTransporter->name)), ['', 'N/A', 'NA', 'NONE', '—', '-'], true))
            ? $effectiveTransporter->name
            : ($order->transporter?->name ?: 'N/A');

        $lrModeLabels = $sortedLogsDesc
            ->map(fn($dl) => DispatchLog::lrTypeLabel($dl->lr_type ?? null))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $data = [
            'order' => $order,
            'company' => $order->company,
            'transporter' => $effectiveTransporter ?? $order->transporter ?? (object)[],
            'transporterName' => $transporterName ?: 'N/A',
            'driverContact' => $driverContact ?: 'N/A',
            'vehicleNumber' => $vehicleNumber ?: 'N/A',
            'lrTypeLabels' => $lrModeLabels,
            'lrTypeLabel' => !empty($lrModeLabels) ? implode(', ', $lrModeLabels) : null,
            'items' => $order->items,
            'dispatchHistory' => $dispatchHistory,
            'orderNo' => 'ORD-' . str_pad($order->id, 4, '0', STR_PAD_LEFT),
            'orderDate' => $orderCreatedAt->format('d M Y'),
            'dueDate' => $order->due_date ? \Carbon\Carbon::parse($order->due_date)->format('d M Y') : null,
            'dispatchDate' => $actualDispatchDate,
            'generatedOn' => now()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'generatedBy' => $this->authUser()['name'] ?? 'System',
            'orderBy' => $order->creator?->name ?? 'N/A',
            'status' => $order->status,
            'statusTitle' => $statusTitle,
            'remarks' => $order->notes ?? '',
            'totalOrderedQty' => $totalOrderedQty,
            'totalDispatchedQty' => $totalDispatchedQty,
            'totalPendingQty' => $totalPendingQty,
            'totalAmount' => $totalAmount,
            'totalItems' => count($order->items),
        ];

        $companyNameClean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $order->company?->name ?? 'COMPANY'));
        $createdDateStr = $orderCreatedAt->format('d-m-Y');
        $pdfFilename = strtoupper('DISPATCH_' . $data['orderNo'] . '_' . $companyNameClean . '_' . $statusSlug . '_' . $createdDateStr) . '.pdf';

        $pdf = Pdf::loadView('pdf.sales-order', $data)->setPaper('A4', 'portrait');
        return $pdf->download($pdfFilename);
    }

    public function dispatchNotePdf(Request $request, ...$args)
    {
        $id = $request->route('id') ?? (count($args) > 0 ? end($args) : null);
        $withRelations = [
            'order.company',
            'order.transporter',
            'order.creator',
            'order.items.product',
            'order.dispatchLogs.dispatchItems',
            'user',
            'transporter',
            'dispatchItems.orderItem.product',
        ];
        $log = DispatchLog::with($withRelations)->find($id);

        if (!$log) {
            $log = DispatchLog::with($withRelations)->where('order_id', $id)->latest()->first();
        }

        if (!$log) {
            $order = Order::find($id);
            if ($order) {
                return $this->salesOrderPdf($request, ...$args);
            }
            abort(404, 'Dispatch record not found.');
        }

        $order = $log->order;
        foreach ($order->items as $oi) {
            $oi->syncDispatchedQty();
        }

        $totalOrderedQty = 0.0;
        $totalPrevDispatchedQty = 0.0;
        $totalDispatchedQty = 0.0;
        $totalPendingQty = 0.0;
        $totalAmount = 0.0;

        $hasAnyRoundBreakdown = $log->dispatchItems->isNotEmpty()
            || ($order->dispatchLogs && $order->dispatchLogs->contains(fn($dl) => $dl->dispatchItems && $dl->dispatchItems->isNotEmpty()));

        $noteItems = collect();
        foreach ($order->items as $orderItem) {
            $orderedQty = (float) $orderItem->quantity;
            $prevDispatched = 0.0;
            $currentDispatched = 0.0;

            if ($hasAnyRoundBreakdown) {
                if ($order->dispatchLogs) {
                    foreach ($order->dispatchLogs as $priorLog) {
                        if ($priorLog->id === $log->id) {
                            continue;
                        }
                        $isPrior = ($priorLog->created_at && $log->created_at)
                            ? ($priorLog->created_at < $log->created_at || ($priorLog->created_at == $log->created_at && $priorLog->id < $log->id))
                            : ($priorLog->id < $log->id);
                        if ($isPrior && $priorLog->dispatchItems) {
                            foreach ($priorLog->dispatchItems as $pdi) {
                                if ((int) $pdi->order_item_id === (int) $orderItem->id) {
                                    $prevDispatched += (float) $pdi->quantity;
                                }
                            }
                        }
                    }
                }
                $currentDispatched = (float) $log->dispatchItems
                    ->where('order_item_id', $orderItem->id)
                    ->sum('quantity');
            } else {
                $currentDispatched = (float) ($orderItem->dispatched_qty > 0 ? $orderItem->dispatched_qty : $orderedQty);
            }

            $cumulativeDispatched = $prevDispatched + $currentDispatched;
            $pendingQty = max(0.0, $orderedQty - $cumulativeDispatched);

            if ($orderedQty > 0 && $pendingQty <= 0.001) {
                $itemStatus = 'DISPATCHED';
            } elseif ($cumulativeDispatched > 0.001) {
                $itemStatus = 'PARTIAL DISPATCH';
            } else {
                $itemStatus = 'NOT DISPATCHED';
            }

            $totalOrderedQty += $orderedQty;
            $totalPrevDispatchedQty += $prevDispatched;
            $totalDispatchedQty += $currentDispatched;
            $totalPendingQty += $pendingQty;
            $totalAmount += (float) ($orderItem->price * $currentDispatched);

            $noteItems->push((object) [
                'orderItem' => $orderItem,
                'quantity' => $currentDispatched,
                'prev_dispatched_qty' => $prevDispatched,
                'pending_qty' => $pendingQty,
                'status_label' => $itemStatus,
            ]);
        }

        $dispatchHistory = DispatchLog::with(['dispatchItems.orderItem.product', 'user'])
            ->where('order_id', $order->id)
            ->where('id', '<=', $log->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $orderCreatedAt = $order->created_at
            ? Carbon::parse($order->created_at)
            : ($order->date ? Carbon::parse($order->date) : now());
        $logCreatedAt = $log->created_at
            ? Carbon::parse($log->created_at)
            : now();

        $data = [
            'log' => $log,
            'order' => $order,
            'company' => $order->company,
            'transporter' => $log->transporter ?? $order->transporter,
            'items' => $noteItems,
            'dispatchHistory' => $dispatchHistory,
            'dispatchNo' => 'DSP-' . str_pad($log->id, 4, '0', STR_PAD_LEFT),
            'orderNo' => 'ORD-' . str_pad($log->order_id, 4, '0', STR_PAD_LEFT),
            'orderDate' => $orderCreatedAt->format('d M Y'),
            'dispatchDate' => $logCreatedAt->format('d M Y'),
            'generatedOn' => $logCreatedAt->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'generatedBy' => $log->user?->name ?? 'System',
            'orderGeneratedBy' => $order->creator?->name ?? 'N/A',
            'status' => ($totalOrderedQty > 0 && $totalPendingQty <= 0.001) ? 'DISPATCHED' : 'PARTIAL DISPATCH',
            'remarks' => $log->notes ?: ($order->notes ?? ''),
            'salesRemarks' => $order->notes ?? '',
            'dispatchRemarks' => $log->notes ?? '',
            'totalOrderedQty' => $totalOrderedQty,
            'totalPrevDispatchedQty' => $totalPrevDispatchedQty,
            'totalDispatchedQty' => $totalDispatchedQty,
            'totalPendingQty' => $totalPendingQty,
            'totalAmount' => $totalAmount,
            'totalItems' => count($noteItems),
            'dispatchType' => ($totalOrderedQty > 0 && $totalPendingQty <= 0.001) ? 'Full Dispatch' : 'Partial Dispatch',
            'lrType' => DispatchLog::normalizeLrType($log->lr_type ?? null),
            'lrTypeLabel' => DispatchLog::lrTypeLabel($log->lr_type ?? null),
        ];

        $companyNameClean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $order->company?->name ?? 'COMPANY'));
        $dispatchDateStr = $logCreatedAt->format('d-m-Y');
        $rawSt = strtoupper(trim(str_replace('_', '-', (string)($order->dispatch_status ?? 'DISPATCHED'))));
        $noteFilename = strtoupper($data['dispatchNo'] . '_' . $data['orderNo'] . '_' . $companyNameClean . '_' . $rawSt . '_' . $dispatchDateStr) . '.pdf';

        $pdf = Pdf::loadView('pdf.dispatch-note', $data)->setPaper('A4', 'portrait');

        return $pdf->download($noteFilename);
    }

    private function buildDispatchReportData(Request $request): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
        DispatchLog::ensureLrTypeColumnExists();

        $user = $this->authUser();
        [$from, $to] = $this->dateRange($request);
        
        $isAllRange = ($request->range === 'all' || !$request->range) && !$request->from && !$request->start && !$request->date_from;
        
        $query = Order::with([
            'company',
            'transporter',
            'creator',
            'items.product',
            'dispatchLogs.dispatchItems.locationAllocations.location'
        ])->where('status', '!=', 'CANCELLED');

        if (!$isAllRange) {
            $query->whereBetween(\Illuminate\Support\Facades\DB::raw('COALESCE(orders.date, orders.created_at)'), [$from, $to]);
        }

        $q = $request->q;
        if ($q) {
            $normalizedQ = preg_replace('/\b(order|ord|dsp)\s*[-#:]?\s*(\d+)/i', '$1#$2', trim((string) $q));
            $tokens = array_values(array_filter(preg_split('/\s+/', (string) $normalizedQ)));
            foreach ($tokens as $tok) {
                $cleanTok = ltrim($tok, '#');
                $digits = preg_match('/^(?:dsp|ord|order)?[-#]*(\d+)$/i', $tok, $m) ? $m[1] : null;
                $query->where(function($sub) use ($cleanTok, $digits) {
                    $like = '%' . $cleanTok . '%';
                    $sub->whereHas('company', function($qc) use ($like) {
                        $qc->where('name', 'like', $like);
                    })->orWhere('id', 'like', $like)
                      ->orWhere('notes', 'like', $like)
                      ->orWhereHas('creator', function($qu) use ($like) {
                          $qu->where('name', 'like', $like);
                      })
                      ->orWhereHas('transporter', function($qt) use ($like) {
                          $qt->where('name', 'like', $like);
                      })
                      ->orWhereHas('items', function($qi) use ($like) {
                          $qi->where('grade', 'like', $like)
                             ->orWhereHas('product', function($qp) use ($like) {
                                 $qp->where('name', 'like', $like);
                             });
                      })
                      ->orWhereHas('dispatchLogs', function($qdl) use ($like, $digits) {
                          $qdl->where('id', 'like', $like)
                              ->orWhere('lr_no', 'like', $like)
                              ->orWhere('lr_type', 'like', $like)
                              ->orWhere('driver_no', 'like', $like)
                              ->orWhere('vehicle_no', 'like', $like);
                          if ($digits !== null) {
                              $qdl->orWhere('id', (int) $digits);
                          }
                      });
                    if ($digits !== null) {
                        $sub->orWhere('id', (int) $digits);
                    }
                });
            }
        }
        $companyId = $request->company_id;
        if ($companyId) {
            $query->where('company_id', $companyId);
        }
        $statusFilter = $request->status;
        if ($statusFilter && $statusFilter !== 'ALL') {
            $target = strtoupper(trim(str_replace('_', ' ', $statusFilter)));
            $query->where(function($qo) use ($target) {
                if ($target === 'FULLY DISPATCHED' || $target === 'FULLY DISPATCH' || $target === 'DONE') {
                    $qo->whereIn('dispatch_status', ['DONE', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'COMPLETED', 'CLOSED']);
                } elseif ($target === 'PARTIAL DISPATCH' || $target === 'PARTIAL') {
                    $qo->whereIn('dispatch_status', ['PARTIAL', 'PARTIAL_DISPATCH', 'PARTIAL DISPATCH', 'PARTIAL_PENDING', 'PARTIAL PENDING']);
                } elseif ($target === 'PENDING') {
                    $qo->where(function($sub) {
                        $sub->whereIn('dispatch_status', ['PENDING', 'OPEN', 'UNASSIGNED', 'PARTIAL', 'PARTIAL_DISPATCH', 'PARTIAL DISPATCH', 'PARTIAL_PENDING', 'PARTIAL PENDING'])
                            ->orWhereNull('dispatch_status');
                    });
                } else {
                    $qo->where('dispatch_status', 'like', "%{$target}%");
                }
            });
        }

        $dueCol = \Illuminate\Support\Facades\Schema::hasColumn('orders', 'due_date') ? 'orders.due_date' : 'orders.date';
        $hasDueCheck = \Illuminate\Support\Facades\Schema::hasColumn('orders', 'due_date')
            ? "orders.due_date IS NOT NULL AND orders.due_date != ''"
            : "0 = 1";

        $statusPriority = "CASE 
            WHEN orders.status = 'CANCELLED' THEN 6
            WHEN orders.dispatch_status IN ('DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'CLOSED') THEN 5
            WHEN {$hasDueCheck} THEN (
                CASE 
                    WHEN TRIM(COALESCE(orders.dispatch_status, '')) IN ('', 'PENDING', 'OPEN', 'UNASSIGNED') THEN 1
                    ELSE 2
                END
            )
            WHEN TRIM(COALESCE(orders.dispatch_status, '')) IN ('', 'PENDING', 'OPEN', 'UNASSIGNED') THEN 3
            ELSE 4
        END";

        $pendingDueSort = "CASE 
            WHEN orders.dispatch_status IN ('DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'CLOSED') THEN '9999-12-31'
            WHEN {$hasDueCheck} THEN {$dueCol}
            ELSE '9999-12-30'
        END";

        $latestDispatchDateSub = "(SELECT MAX(created_at) FROM dispatch_logs WHERE dispatch_logs.order_id = orders.id)";
        $completedDateSort = "CASE 
            WHEN orders.dispatch_status IN ('DONE', 'COMPLETED', 'FULLY_DISPATCHED', 'FULLY DISPATCHED', 'CLOSED') THEN COALESCE({$latestDispatchDateSub}, orders.date, orders.created_at)
            ELSE '1970-01-01'
        END";

        $orders = $query->orderByRaw("{$statusPriority} ASC")
            ->orderByRaw("{$pendingDueSort} ASC")
            ->orderByRaw("{$completedDateSort} DESC")
            ->orderByDesc('orders.id')
            ->get();
        
        $rows = [];
        $totalQuantity = 0;
        $totalOrderedQty = 0;
        $totalPendingQty = 0;
        $totalValue = 0;
        $fullyDispatchedCount = 0;
        $partialDispatchCount = 0;
        $partialPendingCount = 0;
        $pendingCount = 0;
        $cancelledCount = 0;
        
        $customerSummaryMap = [];
        $productSummaryMap = [];

        $formatQty = fn($q, $u) => number_format($q, floor($q) == $q ? 0 : 2) . ' ' . $u;

        foreach ($orders as $order) {
            foreach ($order->items as $syncIt) {
                $syncIt->syncDispatchedQty();
            }

            $rawSt = strtoupper(trim(str_replace('_', ' ', (string)($order->dispatch_status ?? 'PENDING'))));
            if ($order->status === 'CANCELLED') {
                $orderStatus = 'CANCELLED';
                $cancelledCount++;
            } elseif ($rawSt === 'DONE' || $rawSt === 'FULLY DISPATCHED') {
                $orderStatus = 'FULLY DISPATCHED';
                $fullyDispatchedCount++;
            } elseif ($rawSt === 'PARTIAL PENDING') {
                $orderStatus = 'PARTIAL PENDING';
                $partialPendingCount++;
            } elseif ($rawSt === 'PARTIAL' || $rawSt === 'PARTIAL DISPATCH') {
                $dispTotal = (float) $order->items->sum('dispatched_qty');
                $ordTotal = (float) $order->items->sum('quantity');
                if ($dispTotal >= $ordTotal && $ordTotal > 0) {
                    $orderStatus = 'FULLY DISPATCHED';
                    $fullyDispatchedCount++;
                } elseif ($dispTotal > 0) {
                    $orderStatus = 'PARTIAL DISPATCH';
                    $partialDispatchCount++;
                } else {
                    $orderStatus = 'PARTIAL PENDING';
                    $partialPendingCount++;
                }
            } else {
                $orderStatus = 'PENDING';
                $pendingCount++;
            }

            $orderItems = [];
            foreach ($order->items as $item) {
                $orderedQty = (float) $item->quantity;
                $dispatchedQty = (float) $item->dispatched_qty;
                $pendingQty = max(0, $orderedQty - $dispatchedQty);
                $rate = (float) $item->price;
                $amount = $orderedQty * $rate;
                $unit = strtoupper($item->product?->unit ?? 'KG');

                if ($order->status === 'CANCELLED') {
                    $itemStatus = 'CANCELLED';
                } elseif ($orderedQty > 0 && $pendingQty <= 0.001) {
                    $itemStatus = 'DISPATCHED';
                } elseif ($dispatchedQty > 0.001) {
                    $itemStatus = 'PARTIAL DISPATCH';
                } else {
                    $itemStatus = 'NOT DISPATCHED';
                }

                $totalOrderedQty += $orderedQty;
                $totalQuantity += $dispatchedQty;
                $totalPendingQty += $pendingQty;
                $totalValue += $amount;

                $locationsList = [];
                if ($order->relationLoaded('dispatchLogs')) {
                    foreach ($order->dispatchLogs as $dlog) {
                        foreach ($dlog->dispatchItems as $di) {
                            if ($di->order_item_id == $item->id) {
                                foreach ($di->locationAllocations as $alloc) {
                                    if (!empty($alloc->location?->name)) {
                                        $locationsList[] = strtoupper($alloc->location->name);
                                    }
                                }
                            }
                        }
                    }
                }
                $locationsStr = !empty($locationsList) ? implode(', ', array_unique($locationsList)) : 'MAIN WAREHOUSE';
                $productFullName = strtoupper($item->product ? $item->product->formatName($item->grade) : 'UNKNOWN');

                $orderItems[] = [
                    'product' => $productFullName,
                    'grade' => strtoupper($item->grade ?? 'NONE'),
                    'locations' => $locationsStr,
                    'ordered_qty' => $orderedQty,
                    'ordered_qty_formatted' => $formatQty($orderedQty, $unit),
                    'qty' => $dispatchedQty,
                    'dispatch_qty_formatted' => $formatQty($dispatchedQty, $unit),
                    'pending_qty' => $pendingQty,
                    'pending_qty_formatted' => $formatQty($pendingQty, $unit),
                    'item_status' => $itemStatus,
                    'amount' => $amount,
                    'rate' => $rate,
                    'unit' => $unit,
                ];

                if (!isset($productSummaryMap[$productFullName])) {
                    $productSummaryMap[$productFullName] = ['product' => $productFullName, 'qty' => 0, 'count' => 0];
                }
                $productSummaryMap[$productFullName]['qty'] += $dispatchedQty > 0 ? $dispatchedQty : $orderedQty;
                $productSummaryMap[$productFullName]['count'] += 1;
            }

            if (!empty($orderItems)) {
                $orderDate = $order->created_at 
                    ? \Carbon\Carbon::parse($order->created_at) 
                    : ($order->date ? \Carbon\Carbon::parse($order->date) : now());

                $latestDispatchLog = $order->dispatchLogs ? $order->dispatchLogs->sortByDesc('created_at')->first() : null;
                $dispatchDateStr = ($latestDispatchLog && $latestDispatchLog->created_at)
                    ? \Carbon\Carbon::parse($latestDispatchLog->created_at)->format('d M Y')
                    : (($latestDispatchLog && $latestDispatchLog->date) ? \Carbon\Carbon::parse($latestDispatchLog->date)->format('d M Y') : null);
                if (!$dispatchDateStr && in_array($orderStatus, ['DONE', 'COMPLETED', 'FULLY DISPATCHED']) && $order->updated_at) {
                    $dispatchDateStr = \Carbon\Carbon::parse($order->updated_at)->format('d M Y');
                }
                $dispatchDateStr = $dispatchDateStr ?: '-';

                $dueDateStr = null;
                if (!empty($order->due_date)) {
                    try {
                        $dueDateStr = \Carbon\Carbon::parse($order->due_date)->format('d M Y');
                    } catch (\Throwable $e) {
                        $dueDateStr = null;
                    }
                }

                $nowDate = now();
                $diffDays = (int) $orderDate->copy()->startOfDay()->diffInDays($nowDate->copy()->startOfDay());
                $dueDaysText = $diffDays === 0 ? '0 Days' : $diffDays . ($diffDays === 1 ? ' Day' : ' Days');

                $custName = strtoupper($order->company?->name ?? 'N/A');
                $rowLrModes = $order->dispatchLogs
                    ? $order->dispatchLogs->map(fn($dl) => DispatchLog::lrTypeLabel($dl->lr_type ?? null))->filter()->unique()->values()->all()
                    : [];

                $rows[] = [
                    'dispatch_id' => 'ORD-' . str_pad($order->id, 4, '0', STR_PAD_LEFT),
                    'order_id' => 'ORD-' . str_pad($order->id, 4, '0', STR_PAD_LEFT),
                    'order_date' => $orderDate->format('d M Y'),
                    'due_date' => $dueDateStr,
                    'dispatch_date' => $dispatchDateStr,
                    'due_days' => $diffDays,
                    'due_days_text' => $dueDaysText,
                    'customer' => $custName,
                    'sales_by' => $order->creator?->name ?? 'N/A',
                    'status' => $orderStatus,
                    'lr_copy' => !empty($rowLrModes) ? implode(', ', $rowLrModes) : null,
                    'items' => $orderItems,
                ];

                if (!isset($customerSummaryMap[$custName])) {
                    $customerSummaryMap[$custName] = ['customer' => $custName, 'qty' => 0, 'count' => 0];
                }
                $custDispatched = (float) $order->items->sum('dispatched_qty');
                $customerSummaryMap[$custName]['qty'] += $custDispatched > 0 ? $custDispatched : (float) $order->items->sum('quantity');
                $customerSummaryMap[$custName]['count'] += 1;
            }
        }

        $statusFilter = $request->status;
        $reportTitle = 'ALL DISPATCH HISTORY REPORT';
        if ($statusFilter) {
            $target = strtoupper(trim(str_replace('_', ' ', $statusFilter)));
            if ($target === 'PENDING') {
                $reportTitle = 'PENDING ORDERS HISTORY REPORT';
            } elseif ($target === 'PARTIAL DISPATCH' || $target === 'PARTIAL') {
                $reportTitle = 'PARTIAL ORDERS HISTORY REPORT';
            } elseif ($target === 'FULLY DISPATCHED' || $target === 'FULLY DISPATCH' || $target === 'DONE') {
                $reportTitle = 'FULLY DISPATCH HISTORY REPORT';
            }
        }

        $isAllRange = ($request->range === 'all' || !$request->range) && !$request->from && !$request->start && !$request->date_from;

        return [
            'reportId' => 'RPT-DISP-' . now()->format('Ymd') . '-' . rand(100, 999),
            'userName' => $user['name'] ?? 'Authorized User',
            'generatedOn' => now()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'isAllRange' => $isAllRange,
            'fromDate' => $isAllRange ? 'UP TO DATE' : ($from ? $from->format('d M Y') : 'UP TO DATE'),
            'toDate' => $to ? $to->format('d M Y') : now()->format('d M Y'),
            'reportTitle' => $reportTitle,
            'statusFilter' => strtoupper(trim(str_replace('_', ' ', (string)($statusFilter ?? '')))),
            'totalRecords' => count($rows),
            'completedCount' => $fullyDispatchedCount,
            'fullyDispatchedCount' => $fullyDispatchedCount,
            'partialDispatchCount' => $partialDispatchCount,
            'partialPendingCount' => $partialPendingCount,
            'pendingCount' => $pendingCount,
            'cancelledCount' => $cancelledCount,
            'totalQuantity' => $totalQuantity,
            'totalOrderedQty' => $totalOrderedQty,
            'totalPendingQty' => $totalPendingQty,
            'totalValue' => $totalValue,
            'rows' => $rows,
            'customerSummary' => array_values($customerSummaryMap),
            'productSummary' => array_values($productSummaryMap),
            'lrCopies' => [],
        ];
    }
}
