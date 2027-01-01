@extends(in_array(session('auth_user')['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains(request()->path(), 'sub_admin') || str_contains(request()->path(), 'multi_user') || str_contains(request()->path(), 'admin') ? 'layouts.admin' : 'layouts.app')

@section('content')
@php
    $user = session('auth_user');
    $role = strtoupper($user['role'] ?? '');
    $seg1 = request()->segment(1) ?: ($role === 'ADMIN' ? 'admin' : strtolower($role));
    
    // Default fallback
    $backUrl = url($role === 'ADMIN' ? ($seg1 . '/products') : ($seg1 . '/home'));

    // If they came from a specific page (via query param), go back there
    if (request()->query('from') === 'history') {
        $backUrl = url($seg1 . '/history');
    } elseif (request()->query('from') === 'home') {
        $backUrl = url($seg1 . '/home');
    } elseif (request()->query('from') === 'products') {
        $backUrl = url($seg1 . '/products');
    }
@endphp
<div class="flex-between mb-1" style="flex-wrap:wrap; gap:10px; align-items:center;">
    <h2 style="margin:0;">📦 Product History: {{ $product->formatName($grade) }}</h2>
    <a href="{{ $backUrl }}" class="btn btn-sm btn-secondary" style="width:auto; padding:0.5rem 1rem; text-decoration:none;">&laquo; Back</a>
</div>

<div class="card" style="margin-bottom: 1rem;">
    <div class="flex-between">
        <div>
            <div style="font-size:0.9rem; color:var(--text-muted);">Stage & Grade</div>
            <div style="font-weight:600; font-size:1.1rem; margin-top:4px;">{{ strtoupper($stage) }} - <span class="badge badge-info">{{ $grade }}</span></div>
        </div>
        <div style="text-align:right;">
            <div style="font-size:0.9rem; color:var(--text-muted);">Current Stock</div>
            <div style="font-size:1.4rem; font-weight:bold; color:var(--primary-light);">{{ number_format($currentTotal, 2) }} <span style="font-size:0.9rem; color:var(--text-muted);">{{ $product->unit }}</span></div>
        </div>
    </div>
</div>

<div class="table-container">
    <table>
        <thead>
            <tr>
                <th>Date & Time</th>
                <th>User</th>
                <th>Type</th>
                <th>Qty ({{ $product->unit }})</th>
                <th>Balance ({{ $product->unit }})</th>
                <th>Location</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            @forelse($stockLogs as $log)
                <tr>
                    <td style="font-size:0.85rem;">{{ ($log->date ? \Carbon\Carbon::parse($log->date) : $log->created_at)->timezone('Asia/Kolkata')->format('d-m-Y, h:i A') }}</td>
                    <td>{{ $log->user->name ?? 'System' }}</td>
                    <td>
                        @if($log->transaction_type === 'IN')
                            <span class="badge" style="background:#d3d3d3de; color:#2ecc71; min-width: 55px; display: inline-block; text-align: center;">IN</span>
                        @else
                            <span class="badge" style="background:#d3d3d3de; color:red; min-width: 55px; display: inline-block; text-align: center;">OUT</span>
                        @endif
                    </td>

                    <td style="font-weight:bold; color:{{ $log->transaction_type === 'IN' ? '#2ecc71' : 'red' }}">
                        {{ $log->transaction_type === 'IN' ? '+' : '-' }}{{ number_format($log->quantity, 2) }}
                    </td>
                    <td style="font-weight:bold; color:var(--primary-light);">
                        {{ number_format($log->running_balance, 2) }}
                    </td>
                    <td>{{ $log->location->name ?? 'Default' }}</td>
                    <td style="font-size:0.85rem; color:var(--text-muted); max-width:250px; overflow-wrap:break-word;">
                        {{ $log->notes ?: '-' }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted">No history found for this product.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div style="margin-top: 1rem; display:flex; justify-content:center;">
    {{ $stockLogs->links('pagination::bootstrap-4') }}
</div>

<style>
/* Basic Pagination Styling for Dark Mode */
.pagination { display:flex; flex-wrap:wrap; list-style:none; padding:0; margin:0; gap:5px; }
.pagination li a, .pagination li span { padding:0.4rem 0.8rem; border-radius:4px; background:#21262d; border:1px solid #30363d; color:#8b949e; text-decoration:none; font-size:0.9rem; }
.pagination li a:hover { background:#30363d; color:#fff; }
.pagination li.active span { background:var(--primary); color:#fff; border-color:var(--primary); }
.pagination li.disabled span { opacity:0.5; cursor:not-allowed; }
</style>
@endsection
