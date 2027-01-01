<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Department;
use App\Models\Worker;
use App\Models\Attendance;
use App\Models\WorkerMonthlyAdjustment;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class AttendanceController extends Controller
{
    private function authUser() { return session('auth_user'); }

    public function getAllowedDeptIds(): array
    {
        $user = $this->authUser();
        if (!$user) {
            return [];
        }

        // Full Admin has unrestricted access to all departments
        if (in_array($user['role'] ?? '', ['ADMIN', 'SUPER_ADMIN'])) {
            return [];
        }

        $perms = $user['permissions'] ?? [];
        if (is_string($perms)) {
            $perms = json_decode($perms, true) ?? [];
        }
        if (!is_array($perms)) {
            $perms = [];
        }

        if (($user['role'] ?? '') === 'ATTENDANCE') {
            return array_values(array_filter(array_map('intval', $perms)));
        }

        if (in_array($user['role'] ?? '', ['SUB_ADMIN', 'MULTI_USER'], true)) {
            $deptIds = [];
            foreach ($perms as $p) {
                if (is_numeric($p) && (int)$p > 0) {
                    $deptIds[] = (int)$p;
                }
            }
            // If SUB_ADMIN has specifically assigned department IDs, restrict to them
            // If empty, SUB_ADMIN has access across all departments
            return $deptIds;
        }

        return [];
    }

    public function canEditModule(string $moduleKey): bool
    {
        $user = $this->authUser();
        if (!$user) {
            return false;
        }

        $role = strtoupper($user['role'] ?? '');
        if (in_array($role, ['ADMIN', 'SUPER_ADMIN'])) {
            return true;
        }

        if (in_array($role, ['SUB_ADMIN', 'MULTI_USER', 'ATTENDANCE'], true)) {
            $perms = $user['permissions'] ?? [];
            if (is_string($perms)) {
                $perms = json_decode($perms, true) ?? [];
            }
            if (!is_array($perms)) {
                $perms = [];
            }
            $normalized = array_map(fn($p) => strtolower(trim((string)$p)), $perms);

            // Full manage permission
            if (in_array('can_manage', $normalized, true)) {
                return true;
            }

            $keysToCheck = [$moduleKey];
            if (str_starts_with($moduleKey, 'attendance_')) {
                $keysToCheck[] = 'admin_attendance';
            }

            // Explicit edit permission for this module (or admin_attendance wildcard)
            foreach ($keysToCheck as $k) {
                if (in_array('edit_' . $k, $normalized, true) || in_array('edit_module_' . $k, $normalized, true)) {
                    return true;
                }
            }

            // Explicit view permission without edit means strictly view-only!
            foreach ($keysToCheck as $k) {
                if (in_array('view_' . $k, $normalized, true) || in_array('view_module_' . $k, $normalized, true)) {
                    return false;
                }
            }

            // If user has ANY granular view_ or edit_ permissions configured,
            // they must explicitly have edit_* permission for this module
            $hasGranular = false;
            foreach ($normalized as $p) {
                if (is_string($p) && (str_starts_with($p, 'view_') || str_starts_with($p, 'edit_'))) {
                    $hasGranular = true;
                    break;
                }
            }
            if ($hasGranular) {
                return false;
            }

            // Legacy permission without explicit view prefix
            if (in_array($moduleKey, $normalized, true) || in_array('module_' . $moduleKey, $normalized, true)) {
                return true;
            }

            // If ATTENDANCE role with no granular permissions configured, allow edit
            if ($role === 'ATTENDANCE') {
                return true;
            }
        }

        return false;
    }

    public function canEditAttendance(): bool
    {
        return $this->canEditModule('attendance_daily');
    }

    public function team(Request $request)
    {
        $allowedDeptIds = $this->getAllowedDeptIds();
        $workersQuery = Worker::with('department');
        $deptsQuery = Department::withCount('workers');
        if (!empty($allowedDeptIds)) {
            $workersQuery->whereIn('department_id', $allowedDeptIds);
            $deptsQuery->whereIn('id', $allowedDeptIds);
        }
        return response()->json([
            'success' => true,
            'workers' => $workersQuery->get(),
            'departments' => $deptsQuery->get()
        ]);
    }

    // --- DASHBOARD ---
    public function home(Request $request)
    {
        $user = $this->authUser();
        
        $today = Carbon::today()->toDateString();
        $allowedDeptIds = $this->getAllowedDeptIds();

        $workersBase = Worker::query();
        if (!empty($allowedDeptIds)) {
            $workersBase->whereIn('department_id', $allowedDeptIds);
        }
        $totalWorkers  = (clone $workersBase)->count();
        $activeWorkers = (clone $workersBase)->where('status','ACTIVE')->count();

        $attBase = Attendance::where('date', $today);
        if (!empty($allowedDeptIds)) {
            $attBase->whereHas('worker', fn($q) => $q->whereIn('department_id', $allowedDeptIds));
        }
        $presentToday  = (clone $attBase)->whereIn('status', ['PRESENT', 'HALF_DAY'])->count();
        $absentToday   = (clone $attBase)->where('status', 'ABSENT')->count();
        $totalOT       = (clone $attBase)->sum('overtime_hours');

        $selectedMonth = $request->get('month', Carbon::today()->format('Y-m'));
        $isAllMonths = ($selectedMonth === 'all');

        if (!$isAllMonths) {
            try {
                $monthCarbon = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();
            } catch (\Exception $e) {
                $monthCarbon = Carbon::today()->startOfMonth();
                $selectedMonth = $monthCarbon->format('Y-m');
            }

            $startOfMonth = $monthCarbon->copy()->startOfMonth();
            $endOfMonth   = $monthCarbon->copy()->endOfMonth();
        }

        // 1. Fetch all existing submissions for the period
        $submissionsQuery = \App\Models\AttendanceSubmission::with(['createdBy', 'submittedBy', 'lastModifiedBy']);
        if (!$isAllMonths) {
            $submissionsQuery->whereBetween('attendance_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()]);
        }
        $existingSubmissions = $submissionsQuery->get()->keyBy(fn($s) => Carbon::parse($s->attendance_date)->toDateString());

        // 2. Fetch distinct punch dates from attendances table
        $attDatesQuery = Attendance::select('date')->distinct();
        if (!$isAllMonths) {
            $attDatesQuery->whereBetween('date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()]);
        }
        $attendanceDatesWithPunches = $attDatesQuery->pluck('date')->map(fn($d) => Carbon::parse($d)->toDateString())->unique();

        // 3. Evaluate all dates from start of month up to today (or end of month if past) to include missing un-submitted dates
        $pendingSubmissions = collect();
        $submittedSubmissions = collect();
        $allRecentSubmissions = collect();

        $todayCarbon = Carbon::today('Asia/Kolkata');

        if (!$isAllMonths) {
            $isCurrentMonth = ($monthCarbon->format('Y-m') === $todayCarbon->format('Y-m'));
            $isPastMonth = $endOfMonth->lt($todayCarbon);

            $maxEvalDate = $isCurrentMonth
                ? $todayCarbon->copy()
                : ($isPastMonth ? $endOfMonth->copy() : null);

            if ($maxEvalDate) {
                $cur = $startOfMonth->copy();
                while ($cur->lte($maxEvalDate)) {
                    $curStr = $cur->toDateString();
                    $sub = $existingSubmissions->get($curStr);

                    if (!$sub) {
                        // Check if attendances table has punches for this date
                        $hasPunches = $attendanceDatesWithPunches->contains($curStr);
                        $sub = new \App\Models\AttendanceSubmission([
                            'attendance_date' => $cur->copy(),
                            'status'          => $hasPunches ? 'PARTIAL_SAVED' : 'PENDING',
                        ]);
                    }

                    if ($sub->status === 'SUBMITTED') {
                        $submittedSubmissions->push($sub);
                    } else {
                        $pendingSubmissions->push($sub);
                    }
                    $allRecentSubmissions->push($sub);

                    $cur->addDay();
                }
            }

            // Also include any future or extra dates in this month that were pre-entered
            foreach ($existingSubmissions as $dateStr => $sub) {
                if (!$allRecentSubmissions->contains(fn($s) => Carbon::parse($s->attendance_date)->toDateString() === $dateStr)) {
                    if ($sub->status === 'SUBMITTED') {
                        $submittedSubmissions->push($sub);
                    } else {
                        $pendingSubmissions->push($sub);
                    }
                    $allRecentSubmissions->push($sub);
                }
            }
        } else {
            // When viewing all months
            foreach ($existingSubmissions as $sub) {
                if ($sub->status === 'SUBMITTED') {
                    $submittedSubmissions->push($sub);
                } else {
                    $pendingSubmissions->push($sub);
                }
                $allRecentSubmissions->push($sub);
            }
            foreach ($attendanceDatesWithPunches as $uDateStr) {
                if (!$allRecentSubmissions->contains(fn($s) => Carbon::parse($s->attendance_date)->toDateString() === $uDateStr)) {
                    $sub = new \App\Models\AttendanceSubmission([
                        'attendance_date' => Carbon::parse($uDateStr),
                        'status'          => 'PARTIAL_SAVED',
                    ]);
                    $pendingSubmissions->push($sub);
                    $allRecentSubmissions->push($sub);
                }
            }
        }

        // Sort pending submissions ascending (1st to 31st)
        $pendingSubmissions = $pendingSubmissions->sortBy(fn($s) => Carbon::parse($s->attendance_date)->toDateString())->values();

        // Sort all recent & submitted descending (latest date first)
        $allRecentSubmissions = $allRecentSubmissions->sortByDesc(fn($s) => Carbon::parse($s->attendance_date)->toDateString())->values();
        $submittedSubmissions = $submittedSubmissions->sortByDesc(fn($s) => Carbon::parse($s->attendance_date)->toDateString())->values();

        // Query attendance counts for pending dates to show progress
        $pendingDates = $pendingSubmissions->map(fn($s) => Carbon::parse($s->attendance_date)->toDateString())->unique();
        $pendingAttendanceCounts = Attendance::whereIn('date', $pendingDates)
            ->selectRaw('date, count(*) as total, sum(case when status != "ABSENT" then 1 else 0 end) as present_count')
            ->groupBy('date')
            ->get()
            ->keyBy(fn($item) => Carbon::parse($item->date)->toDateString());
            
        $departmentsQuery = Department::withCount('workers')->orderBy('name');
        if (!empty($allowedDeptIds)) {
            $departmentsQuery->whereIn('id', $allowedDeptIds);
        }
        $departments = $departmentsQuery->get();

        $canEditDashboard = $this->canEditModule('attendance_dashboard');
        $canEditDaily     = $this->canEditModule('attendance_daily');
        $canEditWorkers   = $this->canEditModule('attendance_workers');
        $canEditDepts     = $this->canEditModule('attendance_departments');
        $canEditReports   = $this->canEditModule('attendance_reports');

        return view('attendance.home', [
            'totalWorkers'            => $totalWorkers,
            'activeWorkers'           => $activeWorkers,
            'presentToday'            => $presentToday,
            'absentToday'             => $absentToday,
            'totalOT'                 => $totalOT,
            'departments'             => $departments,
            'recentSubmissions'       => $allRecentSubmissions,
            'pendingSubmissions'      => $pendingSubmissions,
            'pendingAttendanceCounts' => $pendingAttendanceCounts,
            'submittedSubmissions'    => $submittedSubmissions,
            'selectedMonth'           => $selectedMonth,
            'canEditDashboard'        => $canEditDashboard,
            'canEditAttendance'       => $canEditDaily,
            'canEditDaily'            => $canEditDaily,
            'canEditWorkers'          => $canEditWorkers,
            'canEditDepartments'      => $canEditDepts,
            'canEditReports'          => $canEditReports,
            'isReadOnly'              => !$canEditDashboard,
            'authUser'                => $this->authUser(),
            'layout'                  => $this->getLayout($request)
        ]);
    }

    public function clearAttendanceData(Request $request)
    {
        $user = $this->authUser();
        if (($user['role'] ?? '') !== 'ADMIN') {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized. Only Admin can clear attendance data.'], 403);
            }
            abort(403, 'Unauthorized. Only Admin can clear attendance data.');
        }

        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();

        $tables = [
            'attendances',
            'attendance_submissions',
            'worker_monthly_adjustments',
        ];

        foreach ($tables as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)) {
                \Illuminate\Support\Facades\DB::table($table)->truncate();
            }
        }

        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'All attendance records and submissions have been successfully cleared!'
            ]);
        }

        return redirect()->back()->with('success', 'All attendance records and submissions have been successfully cleared!');
    }

    public function clearAllAttendanceData(Request $request)
    {
        return $this->clearAttendanceData($request);
    }

    public function destroyAttendanceDate(Request $request)
    {
        $user = $this->authUser();
        if (!in_array($user['role'] ?? '', ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'ATTENDANCE'])) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
            }
            abort(403);
        }

        if (!$this->canEditModule('attendance_daily')) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Daily Attendance.'], 403);
            }
            abort(403, 'Unauthorized. You have View-Only permissions for Daily Attendance.');
        }

        $date = $request->input('date');
        if (!$date) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Date is required.'], 422);
            }
            return back()->with('error', 'Date is required.');
        }

        try {
            $parsedDate = Carbon::parse($date)->format('Y-m-d');
        } catch (\Exception $e) {
            $parsedDate = $date;
        }

        $isSuperAdmin = in_array($user['role'] ?? '', ['ADMIN', 'SUPER_ADMIN']);
        $existingSub = \App\Models\AttendanceSubmission::where(function ($q) use ($date, $parsedDate) {
            $q->whereDate('attendance_date', $parsedDate)
              ->orWhere('attendance_date', $parsedDate)
              ->orWhere('attendance_date', $date)
              ->orWhere('attendance_date', 'like', "{$parsedDate}%");
        })->first();

        if ($existingSub && $existingSub->status === 'SUBMITTED' && !$isSuperAdmin) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Attendance is locked and can only be modified or deleted by Admin.'], 403);
            }
            abort(403, 'Attendance is locked and can only be modified or deleted by Admin.');
        }

        $allowedDeptIds = $this->getAllowedDeptIds();
        $punchesQuery = \App\Models\Attendance::where(function ($q) use ($date, $parsedDate) {
            $q->whereDate('date', $parsedDate)
              ->orWhere('date', $parsedDate)
              ->orWhere('date', $date)
              ->orWhere('date', 'like', "{$parsedDate}%");
        });
        if (!empty($allowedDeptIds)) {
            $punchesQuery->whereHas('worker', fn($q) => $q->whereIn('department_id', $allowedDeptIds));
        }
        $deletedPunches = $punchesQuery->delete();

        $deletedSub = 0;
        if (empty($allowedDeptIds)) {
            $deletedSub = \App\Models\AttendanceSubmission::where(function ($q) use ($date, $parsedDate) {
                $q->whereDate('attendance_date', $parsedDate)
                  ->orWhere('attendance_date', $parsedDate)
                  ->orWhere('attendance_date', $date)
                  ->orWhere('attendance_date', 'like', "{$parsedDate}%");
            })->delete();
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Attendance records for {$parsedDate} removed successfully.",
                'deleted_punches' => $deletedPunches,
                'deleted_submission' => $deletedSub,
            ]);
        }

        return redirect()->back()->with('success', "Attendance records for {$parsedDate} removed successfully.");
    }

    // --- DEPARTMENTS ---
    public function departments(Request $request)
    {
        Department::firstOrCreate(['name' => 'MUKADAM'], ['is_active' => true]);
        $allowedDeptIds = $this->getAllowedDeptIds();
        $departmentsQuery = Department::withCount('workers')->orderBy('name');
        if (!empty($allowedDeptIds)) {
            $departmentsQuery->whereIn('id', $allowedDeptIds);
        }
        $departments = $departmentsQuery->get();

        $deptsWithAttendance = \App\Models\Attendance::join('workers', 'attendances.worker_id', '=', 'workers.id')
            ->distinct()
            ->pluck('workers.department_id')
            ->toArray();
        $deptsWithAdjustments = \App\Models\WorkerMonthlyAdjustment::join('workers', 'worker_monthly_adjustments.worker_id', '=', 'workers.id')
            ->distinct()
            ->pluck('workers.department_id')
            ->toArray();

        $departments->each(function($d) use ($deptsWithAttendance, $deptsWithAdjustments) {
            $d->has_attendance = in_array($d->id, $deptsWithAttendance);
            $d->has_adjustments = in_array($d->id, $deptsWithAdjustments);
            $d->is_mukadam = (strtoupper(trim($d->name)) === 'MUKADAM');
            $d->is_used = ($d->workers_count > 0 || $d->has_attendance || $d->has_adjustments || $d->is_mukadam);
        });

        return view('attendance.departments', [
            'departments' => $departments,
            'isReadOnly'  => !$this->canEditModule('attendance_departments'),
            'layout'      => $this->getLayout($request)
        ]);
    }

    public function storeDepartment(Request $request)
    {
        if (!$this->canEditModule('attendance_departments')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Departments.'], 403);
        }

        $request->validate([
            'name'      => 'required|string|max:255',
            'is_active' => 'nullable',
        ]);
        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds) && $request->department_id && !in_array((int)$request->department_id, $allowedDeptIds, true)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized department.'], 403);
        }

        $data = ['name' => $request->name];
        if ($request->has('is_active')) {
            $data['is_active'] = filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
        }

        if ($request->department_id) {
            $dept = Department::findOrFail($request->department_id);
            if (strtoupper(trim($dept->name)) === 'MUKADAM' && strtoupper(trim($request->name)) !== 'MUKADAM') {
                return response()->json(['success' => false, 'message' => 'MUKADAM is a fixed system department name.'], 422);
            }
            if (strtoupper(trim($dept->name)) === 'MUKADAM' && array_key_exists('is_active', $data) && !$data['is_active']) {
                return response()->json(['success' => false, 'message' => 'MUKADAM is a fixed system department and cannot be disabled.'], 422);
            }
            $dept->update($data);
            return response()->json(['success' => true, 'message' => 'Department updated']);
        }
        if (!isset($data['is_active'])) {
            $data['is_active'] = true;
        }
        Department::create($data);
        return response()->json(['success' => true, 'message' => 'Department created']);
    }

    public function toggleDepartmentStatus($id)
    {
        if (!$this->canEditModule('attendance_departments')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Departments.'], 403);
        }

        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds) && !in_array((int)$id, $allowedDeptIds, true)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized department.'], 403);
        }
        $dept = Department::find($id);
        if (!$dept) {
            return response()->json(['success' => false, 'message' => 'Department not found.'], 404);
        }
        if (strtoupper(trim($dept->name)) === 'MUKADAM' && $dept->is_active) {
            return response()->json(['success' => false, 'message' => 'MUKADAM is a fixed system department and cannot be disabled.'], 422);
        }
        $dept->is_active = !$dept->is_active;
        $dept->save();
        $statusText = $dept->is_active ? 'Active' : 'Inactive (Disabled)';
        return response()->json([
            'success'   => true,
            'message'   => "Department '{$dept->name}' is now {$statusText}.",
            'is_active' => (bool)$dept->is_active
        ]);
    }

    public function destroyDepartment($id)
    {
        if (!$this->canEditModule('attendance_departments')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Departments.'], 403);
        }

        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds) && !in_array((int)$id, $allowedDeptIds, true)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized department.'], 403);
        }
        $dept = Department::find($id);
        if (!$dept) {
            return response()->json(['success' => false, 'message' => 'Department not found.'], 404);
        }
        if (strtoupper(trim($dept->name)) === 'MUKADAM') {
            return response()->json(['success' => false, 'message' => 'MUKADAM is a fixed system department and cannot be deleted.'], 422);
        }

        // Check if department has associated workers
        $workerCount = $dept->workers()->count();
        if ($workerCount > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete department "' . $dept->name . '" because it is in use by ' . $workerCount . ' worker(s). Please reassign or remove workers first.'
            ], 422);
        }

        // Check if any attendance records exist for workers of this department
        $hasAttendance = \App\Models\Attendance::whereHas('worker', fn($q) => $q->where('department_id', $dept->id))->exists();
        if ($hasAttendance) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete department "' . $dept->name . '" because it has associated attendance history.'
            ], 422);
        }

        // Check if any worker monthly adjustments exist
        $hasAdjustments = \App\Models\WorkerMonthlyAdjustment::whereHas('worker', fn($q) => $q->where('department_id', $dept->id))->exists();
        if ($hasAdjustments) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete department "' . $dept->name . '" because it has associated salary adjustment records.'
            ], 422);
        }

        $dept->delete();
        return response()->json(['success' => true, 'message' => 'Department deleted']);
    }

    // --- WORKERS ---
    public function workers(Request $request)
    {
        $workersQuery = Worker::with('department')->withCount(['attendances', 'monthlyAdjustments'])->orderBy('id');
        $departmentsQuery = Department::where('is_active', true)->orderBy('name');

        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds)) {
            $workersQuery->whereIn('department_id', $allowedDeptIds);
            $departmentsQuery->whereIn('id', $allowedDeptIds);
        }

        $search = trim((string)$request->query('search', ''));
        if ($search !== '') {
            $workersQuery->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('role', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('department', function($dq) use ($search) {
                      $dq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        $workers     = $workersQuery->get();
        $departments = $departmentsQuery->get();

        $workers->each(function($w) {
            $w->is_used = (($w->attendances_count ?? 0) > 0 || ($w->monthly_adjustments_count ?? 0) > 0);
        });

        return view('attendance.workers', [
            'workers'     => $workers,
            'departments' => $departments,
            'search'      => $search,
            'isReadOnly'  => !$this->canEditModule('attendance_workers'),
            'layout'      => $this->getLayout($request)
        ]);
    }

    // JSON API for SPA
    public function workersJson()
    {
        $workersQuery = Worker::with('department')->orderBy('name');
        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds)) {
            $workersQuery->whereIn('department_id', $allowedDeptIds);
        }

        $workers = $workersQuery->get()->map(fn($w) => [
            'id'             => $w->id,
            'name'           => $w->name,
            'department'     => $w->department->name ?? '—',
            'department_id'  => $w->department_id,
            'role'           => $w->role,
            'shift_type'     => $w->shift_type,
            'salary_type'    => $w->salary_type,
            'salary_amount'  => (float)$w->salary_amount,
            'daily_salary'   => (float)$w->daily_salary,
            'status'         => $w->status,
        ]);
        return response()->json(['success' => true, 'workers' => $workers]);
    }

    public function departmentsJson()
    {
        $allowedDeptIds = $this->getAllowedDeptIds();
        $deptsQuery = Department::where('is_active', true)->orderBy('name');
        if (!empty($allowedDeptIds)) {
            $deptsQuery->whereIn('id', $allowedDeptIds);
        }
        $depts = $deptsQuery->get(['id','name']);
        return response()->json(['success' => true, 'departments' => $depts]);
    }

    public function storeWorker(Request $request)
    {
        if (!$this->canEditModule('attendance_workers')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Workers Master.'], 403);
        }

        $request->validate([
            'name'          => 'required|string|max:255',
            'department_id' => 'required|exists:departments,id',
            'role'          => 'nullable|string',
            'shift_type'    => 'required|in:DAY,NIGHT,CUSTOM',
            'salary_type'   => 'required|in:DAILY,MONTHLY,FIXED_MONTHLY,LABOUR_MUKADAM',
            'salary_amount' => 'required|numeric|min:0',
            'per_hour_salary' => 'nullable|numeric|min:0',
            'status'        => 'required|in:ACTIVE,INACTIVE'
        ]);

        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds)) {
            if (!in_array((int)$request->department_id, $allowedDeptIds, true)) {
                return response()->json(['success' => false, 'message' => 'Unauthorized department selected.'], 403);
            }
            if ($request->worker_id) {
                $existingWorker = Worker::findOrFail($request->worker_id);
                if (!in_array((int)$existingWorker->department_id, $allowedDeptIds, true)) {
                    return response()->json(['success' => false, 'message' => 'Unauthorized worker modification.'], 403);
                }
            }
        }

        $data = $request->all();
        
        $dept = \App\Models\Department::find($request->department_id);
        if ($dept && stripos($dept->name, 'MUKADAM') !== false) {
            $data['salary_type'] = 'LABOUR_MUKADAM';
        }

        // Auto-calculate daily_salary for backward compatibility and internal logic
        if (($data['salary_type'] ?? '') === 'MONTHLY') {
            $data['daily_salary'] = $request->salary_amount / 30;
            $data['per_hour_salary'] = null;
        } elseif (($data['salary_type'] ?? '') === 'FIXED_MONTHLY') {
            $data['daily_salary'] = $request->salary_amount;
            $data['per_hour_salary'] = null;
        } else {
            $data['daily_salary'] = $request->salary_amount;
        }

        if ($request->worker_id) {
            $existing = Worker::findOrFail($request->worker_id);
            // Auto-set inactivated_at when status changes to INACTIVE
            if ($request->status === 'INACTIVE' && $existing->status !== 'INACTIVE') {
                $data['inactivated_at'] = now()->toDateString();
            } elseif ($request->status === 'ACTIVE') {
                $data['inactivated_at'] = null;
            }

            $oldSalary = (float) $existing->salary_amount;
            $newSalary = (float) $request->salary_amount;
            $currentMonth = date('Y-m');

            if (abs($oldSalary - $newSalary) > 0.001) {
                // Snapshot past months so historical payroll reports (October, etc.) remain intact!
                try {
                    $pastMonths = \App\Models\Attendance::where('worker_id', $existing->id)
                        ->where('date', '<', $currentMonth . '-01')
                        ->selectRaw("DISTINCT DATE_FORMAT(date, '%Y-%m') as m")
                        ->pluck('m')
                        ->toArray();

                    foreach ($pastMonths as $pastM) {
                        $pastAdj = WorkerMonthlyAdjustment::firstOrNew([
                            'worker_id' => $existing->id,
                            'month'     => $pastM,
                        ]);
                        if ($pastAdj->salary_amount === null || (float)$pastAdj->salary_amount <= 0) {
                            $pastAdj->salary_amount = $oldSalary;
                            $pastAdj->salary_type = $existing->salary_type;
                            $pastAdj->per_hour_salary = $existing->per_hour_salary;
                            $pastAdj->save();
                        }
                    }

                    // Record the new salary for the current month
                    $currAdj = WorkerMonthlyAdjustment::firstOrNew([
                        'worker_id' => $existing->id,
                        'month'     => $currentMonth,
                    ]);
                    $currAdj->salary_amount = $newSalary;
                    $currAdj->salary_type = $data['salary_type'] ?? $existing->salary_type;
                    if (isset($data['per_hour_salary'])) {
                        $currAdj->per_hour_salary = $data['per_hour_salary'];
                    }
                    $currAdj->save();
                } catch (\Throwable $e) {
                    \Log::warning('Could not snapshot monthly salary on worker update: ' . $e->getMessage());
                }
            }

            $existing->update($data);
            return response()->json(['success' => true, 'message' => 'Worker updated']);
        }
        Worker::create($data);
        return response()->json(['success' => true, 'message' => 'Worker created']);
    }

    public function destroyWorker($id)
    {
        if (!$this->canEditModule('attendance_workers')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Workers Master.'], 403);
        }

        $worker = Worker::find($id);
        if (!$worker) {
            return response()->json(['success' => false, 'message' => 'Worker not found'], 404);
        }
        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds) && !in_array((int)$worker->department_id, $allowedDeptIds, true)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized department.'], 403);
        }

        // Check if worker has attendance records
        $attendanceCount = $worker->attendances()->count();
        if ($attendanceCount > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete worker "' . $worker->name . '" because they have ' . $attendanceCount . ' attendance record(s) in use. You can mark their status as INACTIVE instead.'
            ], 422);
        }

        // Check if worker has monthly salary adjustments
        $adjustmentCount = \App\Models\WorkerMonthlyAdjustment::where('worker_id', $worker->id)->count();
        if ($adjustmentCount > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete worker "' . $worker->name . '" because they have salary adjustment record(s) in use. You can mark their status as INACTIVE instead.'
            ], 422);
        }

        $worker->delete();
        return response()->json(['success' => true, 'message' => 'Worker deleted']);
    }

    public function toggleWorkerStatus($id)
    {
        if (!$this->canEditModule('attendance_workers')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Workers Master.'], 403);
        }

        $worker = Worker::find($id);
        if (!$worker) {
            return response()->json(['success' => false, 'message' => 'Worker not found.'], 404);
        }
        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds) && !in_array((int)$worker->department_id, $allowedDeptIds, true)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized worker.'], 403);
        }
        if ($worker->status === 'ACTIVE') {
            $worker->status = 'INACTIVE';
            $worker->inactivated_at = now()->toDateString();
        } else {
            $worker->status = 'ACTIVE';
            $worker->inactivated_at = null;
        }
        $worker->save();
        $statusText = $worker->status === 'ACTIVE' ? 'Active' : 'Inactive (Disabled)';
        return response()->json([
            'success' => true,
            'message' => "Worker '{$worker->name}' is now {$statusText}.",
            'status'  => $worker->status
        ]);
    }

    // --- DAILY ATTENDANCE ---
    public function daily(Request $request)
    {
        $date = $request->date ?? Carbon::today()->toDateString();
        
        // Show workers who were active on the given date:
        // status=ACTIVE OR (status=INACTIVE but inactivated_at is after the date)
        $workersQuery = Worker::with(['department', 'attendances' => fn($q) => $q->whereDate('date', $date)])
            ->where(function($q) use ($date) {
                $q->where('status', 'ACTIVE')
                  ->orWhere(function($q2) use ($date) {
                      $q2->where('status', 'INACTIVE')
                         ->where('inactivated_at', '>', $date);
                  });
            })
            ->orderBy('name');
            
        $departmentsQuery = \App\Models\Department::orderBy('name');

        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds)) {
            $workersQuery->whereIn('department_id', $allowedDeptIds);
            $departmentsQuery->whereIn('id', $allowedDeptIds);
        }

        $workers = $workersQuery->get();
        $departments = $departmentsQuery->get();

        if ($request->ajax()) {
            return response()->json(['success' => true, 'message' => 'View ready']);
        }

        $submission = \App\Models\AttendanceSubmission::where(function ($q) use ($date) {
            $q->whereDate('attendance_date', $date)
              ->orWhere('attendance_date', $date)
              ->orWhere('attendance_date', 'like', "{$date}%");
        })->first();

        return view('attendance.daily', [
            'workers'           => $workers,
            'departments'       => $departments,
            'date'              => $date,
            'submission'        => $submission,
            'isReadOnly'        => !$this->canEditModule('attendance_daily'),
            'canEditAttendance' => $this->canEditModule('attendance_daily'),
            'canEditDaily'      => $this->canEditModule('attendance_daily'),
            'layout'            => $this->getLayout($request),
            'authUser'          => $this->authUser()
        ]);
    }

    // JSON: attendance for a specific date (for SPA)
    public function dailyJson(Request $request)
    {
        $date = $request->date ?? Carbon::today()->toDateString();
        $workersQuery = Worker::with(['department', 'attendances' => fn($q) => $q->where('date', $date)])
            ->where(function($q) use ($date) {
                $q->where('status', 'ACTIVE')
                  ->orWhere(function($q2) use ($date) {
                      $q2->where('status', 'INACTIVE')
                         ->where('inactivated_at', '>', $date);
                  });
            })
            ->orderBy('name');
            
        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds)) {
            $workersQuery->whereIn('department_id', $allowedDeptIds);
        }
        
        $workers = $workersQuery->get();

        $data = $workers->map(function($w) {
            $att = $w->attendances->first();
            $isFixedSalary = in_array(strtoupper($w->salary_type ?? ''), ['FIXED_MONTHLY', 'FIX_MONTHLY', 'FIXED', 'FIXED_SALARY']);
            return [
                'worker_id'      => $w->id,
                'name'           => $w->name,
                'department'     => $w->department->name ?? '—',
                'shift_type'     => $w->shift_type,
                'salary_type'    => $w->salary_type,
                'is_fixed_salary'=> $isFixedSalary,
                'daily_salary'   => (float)$w->daily_salary,
                'status'         => $att?->status ?? 'ABSENT',
                'in_time'        => $att?->in_time ? \Carbon\Carbon::parse($att->in_time)->format('H:i') : '',
                'out_time'       => $att?->out_time ? \Carbon\Carbon::parse($att->out_time)->format('H:i') : '',
                'break_in'       => $att?->break_in ? \Carbon\Carbon::parse($att->break_in)->format('H:i') : '',
                'break_out'      => $att?->break_out ? \Carbon\Carbon::parse($att->break_out)->format('H:i') : '',
                'total_hours'    => (float)($att?->total_hours ?? 0),
                'overtime_hours' => $isFixedSalary ? 0 : (float)($att?->overtime_hours ?? 0),
                'calculated_wage'=> (float)($att?->calculated_wage ?? 0),
                'shift_type'     => $att?->shift_type ?? $w->shift_type,
                'ot_ut'          => $isFixedSalary ? 'NONE' : ($att?->ot_ut ?? 'NONE'),
                'ot_ut_hours'    => $isFixedSalary ? 0 : (float)($att?->ot_ut_hours ?? 0),
                'advance'        => (float)($att?->advance ?? 0),
                'remark'         => $att?->remark ?? '',
                'is_finished'    => (bool)($att?->is_finished ?? false),
            ];
        });
        return response()->json(['success' => true, 'workers' => $data, 'date' => $date]);
    }

    public function storeDailyAttendance(Request $request)
    {
        if (!$this->canEditModule('attendance_daily')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Daily Attendance.'], 403);
        }

        $date = $request->input('date');
        $attendances = $request->input('attendances', []);
        
        file_put_contents(storage_path('logs/attendance_payload.json'), json_encode($attendances));

        if (empty($date)) {
            return response()->json(['success' => false, 'message' => 'Date is required.']);
        }
        
        $request->validate([
            'date'                      => 'required|date',
            'save_mode'                 => 'required|in:partial,final',
            'attendances'               => 'required|array',
            'attendances.*.worker_id'   => 'required|exists:workers,id',
            'attendances.*.status'      => 'required|string',
            'attendances.*.in_time'     => 'nullable|string',
            'attendances.*.out_time'    => 'nullable|string',
            'attendances.*.break_in'    => 'nullable|string',
            'attendances.*.break_out'   => 'nullable|string',
            'attendances.*.shift_type'  => 'nullable|string',
            'attendances.*.ot_ut'       => 'nullable|in:NONE,OT,UT',
            'attendances.*.ot_ut_hours' => 'nullable|numeric',
            'attendances.*.advance'     => 'nullable|numeric',
            'attendances.*.num_workers' => 'nullable|numeric|min:0',
            'attendances.*.remark'      => 'nullable|string',
            'attendances.*.is_finished' => 'nullable|boolean',
        ]);

        $date = $request->date;
        $saveMode = $request->save_mode;
        $std  = 9; // Standard shift hours

        $submission = \App\Models\AttendanceSubmission::where(function ($q) use ($date) {
            $q->whereDate('attendance_date', $date)
              ->orWhere('attendance_date', $date)
              ->orWhere('attendance_date', 'like', "{$date}%");
        })->first();

        if (!$submission) {
            $submission = \App\Models\AttendanceSubmission::create([
                'attendance_date' => $date,
                'status' => 'PENDING',
                'created_by' => $this->authUser()['id'] ?? null
            ]);
        }

        $isSuperAdmin = in_array($this->authUser()['role'] ?? '', ['ADMIN', 'SUPER_ADMIN']);

        if ($submission->status === 'SUBMITTED' && !$isSuperAdmin) {
            return response()->json(['success' => false, 'message' => 'Attendance is locked and can only be modified by Admin.'], 403);
        }

        if ($saveMode === 'final' && !$isSuperAdmin) {
            $exemptStatuses = ['ABSENT', 'HOLIDAY', 'SUNDAY', 'PAID LEAVE'];
            $missingWorkers = [];

            $workerIds = collect($request->attendances)->pluck('worker_id')->filter()->unique();
            $workersMap = Worker::with('department')->whereIn('id', $workerIds)->get()->keyBy('id');

            // Validate required fields for final submission (e.g. IN/OUT times for working workers)
            foreach ($request->attendances as $rec) {
                $status = $rec['status'] ?? 'ABSENT';
                if (in_array($status, $exemptStatuses)) {
                    continue;
                }

                $worker = $workersMap->get($rec['worker_id']);
                $isMukadam = $worker && ($worker->salary_type === 'LABOUR_MUKADAM' || stripos($worker->department->name ?? '', 'MUKADAM') !== false);
                if ($isMukadam) {
                    continue;
                }

                if (empty($rec['in_time']) || empty($rec['out_time'])) {
                    $missingWorkers[] = $worker ? $worker->name : "Worker #{$rec['worker_id']}";
                }
            }

            if (!empty($missingWorkers)) {
                $limit = 3;
                $names = array_slice($missingWorkers, 0, $limit);
                $extra = count($missingWorkers) - count($names);
                $nameList = implode(', ', $names) . ($extra > 0 ? " and {$extra} more" : "");

                return response()->json([
                    'success' => false,
                    'message' => "All PRESENT workers must have IN and OUT times for Final Save. Missing times for: {$nameList}."
                ], 422);
            }
        }

        foreach ($request->attendances as $rec) {
            $worker      = Worker::with('department')->find($rec['worker_id']);
            $totalHours  = 0;
            $overtimeHrs = 0;
            $wage        = 0;

            $isDoubleStatus = in_array($rec['status'], ['DOUBLE', 'DOUBLE (OFF)']);
            $breakInInput   = !empty($rec['break_in']) ? $rec['break_in'] : ($isDoubleStatus && !empty($rec['out_time']) ? $rec['out_time'] : null);
            $breakOutInput  = !empty($rec['break_out']) ? $rec['break_out'] : ($isDoubleStatus && !empty($rec['in_time']) ? $rec['in_time'] : null);

            if ($rec['status'] !== 'ABSENT' && !empty($rec['in_time']) && !empty($rec['out_time'])) {
                $in  = Carbon::parse($date . ' ' . $rec['in_time']);
                $out = Carbon::parse($date . ' ' . $rec['out_time']);
                if ($out->lt($in)) $out->addDay();
                $mins = abs($in->diffInMinutes($out));

                if (!empty($breakInInput) && !empty($breakOutInput)) {
                    $bIn  = Carbon::parse($date . ' ' . $breakInInput);
                    $bOut = Carbon::parse($date . ' ' . $breakOutInput);
                    if ($bOut->lt($bIn)) $bOut->addDay();
                    $bMins = abs($bIn->diffInMinutes($bOut));
                    if ($isDoubleStatus || ($rec['shift_type'] ?? '') === 'CUSTOM') {
                        $mins += $bMins;
                    } else {
                        $mins -= $bMins;
                    }
                }

                $totalHours  = max(0, $mins / 60);
                $overtimeHrs = 0;
            }

            $isFixedSalary = in_array(strtoupper($worker->salary_type ?? ''), ['FIXED_MONTHLY', 'FIX_MONTHLY', 'FIXED', 'FIXED_SALARY']);
            if ($isFixedSalary) {
                $overtimeHrs = 0;
                $rec['ot_ut'] = 'NONE';
                $rec['ot_ut_hours'] = 0;
            } elseif (($rec['ot_ut'] ?? 'NONE') === 'OT') {
                $overtimeHrs = (float)($rec['ot_ut_hours'] ?? 0);
            } elseif (($rec['ot_ut'] ?? 'NONE') === 'UT') {
                $overtimeHrs = -(float)($rec['ot_ut_hours'] ?? 0);
            } else {
                $overtimeHrs = 0;
            }

            $hourly = ($worker->daily_salary ?? 500) / $std;
            $multiplier = $this->getPresentMultiplier($rec['status']);
            
            if ($rec['status'] === 'ABSENT') {
                $wage = 0;
            } else {
                if ($worker->salary_type === 'LABOUR_MUKADAM' || stripos($worker->department->name ?? '', 'MUKADAM') !== false) {
                    $numWorkers = isset($rec['num_workers']) && $rec['num_workers'] !== '' ? round((float)$rec['num_workers'], 2) : 0;
                    $perLabourRate = (float) ($worker->salary_amount ?: ($worker->daily_salary ?? 0));
                    $wage = $perLabourRate * $numWorkers;
                } else {
                    if ($totalHours > 0) {
                        $normalHrs = min($totalHours, $std);
                        // For hourly tracked, if they are PRESENT but worked less, they get fraction.
                        // We apply the multiplier to the base day value if it's more than 1, otherwise fraction.
                        $wage = ($normalHrs * $hourly) * ($multiplier >= 1 ? $multiplier : 1) + ($overtimeHrs * ($hourly * 1.5));
                        if ($multiplier == 0.5) {
                            $wage = (($worker->daily_salary ?? 500) / 2) + ($overtimeHrs * ($hourly * 1.5));
                        }
                    } else {
                        $wage = (($worker->daily_salary ?? 500) * $multiplier) + ($overtimeHrs * ($hourly * 1.5));
                    }
                }
            }

            Attendance::updateOrCreate(
                ['worker_id' => $worker->id, 'date' => $date],
                [
                    'in_time'         => !empty($rec['in_time']) ? Carbon::parse($rec['in_time'])->format('H:i:s') : null,
                    'out_time'        => !empty($rec['out_time']) ? Carbon::parse($rec['out_time'])->format('H:i:s') : null,
                    'break_in'        => !empty($breakInInput) ? Carbon::parse($breakInInput)->format('H:i:s') : null,
                    'break_out'       => !empty($breakOutInput) ? Carbon::parse($breakOutInput)->format('H:i:s') : null,
                    'total_hours'     => (float)$totalHours,
                    'overtime_hours'  => (float)$overtimeHrs,
                    'status'          => $rec['status'],
                    'calculated_wage' => (float)max(0, $wage),
                    'shift_type'      => $rec['shift_type'] ?? null,
                    'ot_ut'           => $isFixedSalary ? 'NONE' : ($rec['ot_ut'] ?? 'NONE'),
                    'ot_ut_hours'     => $isFixedSalary ? 0 : (float)($rec['ot_ut_hours'] ?? 0),
                    'advance'         => (float)($rec['advance'] ?? 0),
                    'num_workers'     => isset($rec['num_workers']) && $rec['num_workers'] !== '' ? round((float)$rec['num_workers'], 2) : null,
                    'remark'          => $rec['remark'] ?? null,
                    'is_finished'     => !empty($rec['is_finished']),
                ]
            );
        }

        if ($saveMode === 'final') {
            $submission->status = 'SUBMITTED';
            $submission->submitted_by = auth()->id();
            $submission->submitted_at = now();
        } else {
            if ($submission->status !== 'SUBMITTED') {
                $submission->status = 'PARTIAL_SAVED';
            }
        }

        if ($isSuperAdmin) {
            $submission->last_modified_by = auth()->id();
            $submission->last_modified_at = now();
        }

        $submission->save();

        return response()->json(['success' => true, 'message' => 'Attendance saved successfully']);
    }

    public function downloadDailyPdf(Request $request)
    {
        $date = $request->date ?? Carbon::today()->toDateString();
        
        $submission = \App\Models\AttendanceSubmission::where(function ($q) use ($date) {
            $q->whereDate('attendance_date', $date)
              ->orWhere('attendance_date', $date)
              ->orWhere('attendance_date', 'like', "{$date}%");
        })->first();
        $status = $submission ? $submission->status : 'PENDING';
        
        $authUser = $this->authUser();
        $allowedDeptIds = $this->getAllowedDeptIds();

        $attQuery = Attendance::with(['worker.department'])
            ->where('date', $date)
            ->whereHas('worker', function($q) use ($allowedDeptIds) {
                if (!empty($allowedDeptIds)) {
                    $q->whereIn('department_id', $allowedDeptIds);
                }
            });
        $attendances = $attQuery->get();

        // If nothing saved yet, we still want to show all workers with blank data
        if ($attendances->isEmpty()) {
            $wQuery = Worker::with('department');
            if (!empty($allowedDeptIds)) {
                $wQuery->whereIn('department_id', $allowedDeptIds);
            }
            $workers = $wQuery->get();
            $attendances = $workers->map(function($w) use ($date) {
                return new Attendance([
                    'worker_id' => $w->id,
                    'date' => $date,
                    'status' => 'ABSENT'
                ]);
            });
            // Manual binding of worker relationship
            $attendances->each(function($att) use ($workers) {
                $att->setRelation('worker', $workers->firstWhere('id', $att->worker_id));
            });
        }
        
        // Group by department name
        $grouped = $attendances->groupBy(function($item) {
            return $item->worker->department->name ?? 'GENERAL';
        });

        // Sort by department name to have consistent ordering
        $grouped = $grouped->sortKeys();

        $companyName = config('app.name', 'PPF');
        
        $pdf = Pdf::loadView('pdf.attendance_sheet', [
            'date' => $date,
            'status' => $status,
            'grouped' => $grouped,
            'companyName' => $companyName,
        ])->setPaper('A4', 'portrait');
        
        $suffix = $status === 'SUBMITTED' ? 'SUBMITTED' : 'PARTIAL';
        $filename = strtoupper("ATTENDANCE_" . Carbon::parse($date)->format('d-m-Y') . "_{$suffix}") . '.pdf';
        
        return $pdf->download($filename);
    }

    // --- REPORTS ---
    public function reports(Request $request)
    {
        $month     = $request->month ?? Carbon::today()->format('Y-m');
        $startDate = Carbon::parse($month)->startOfMonth()->toDateString();
        $endDate   = Carbon::parse($month)->endOfMonth()->toDateString();

        // Sequential numbers mapping based on creation order (id)
        $allWorkersOrder = Worker::orderBy('id')->pluck('id')->toArray();
        $workerNumberMap = [];
        foreach ($allWorkersOrder as $idx => $wId) {
            $workerNumberMap[$wId] = $idx + 1;
        }

        // Get all workers (both ACTIVE and INACTIVE so inactive workers also show in reports and PDF exports)
        $workersQuery = Worker::with(['department', 'attendances' => function($q) use ($startDate, $endDate) {
            $q->whereBetween('date', [$startDate, $endDate]);
        }]);

        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds)) {
            $workersQuery->whereIn('department_id', $allowedDeptIds);
        }

        $search = trim((string)$request->query('search', ''));
        if ($search !== '') {
            $workersQuery->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('department', function($dq) use ($search) {
                      $dq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        $workers = $workersQuery->orderBy('name')->get();

        $adjustments = WorkerMonthlyAdjustment::where('month', $month)->get()->keyBy('worker_id');

        $reportData = [];
        foreach ($workers as $w) {
            $adj = $adjustments->get($w->id);
            if (!$this->shouldIncludeWorkerInMonthlyReport($w, $month, $w->attendances, $adj)) {
                continue;
            }
            $reportData[$w->id] = $this->calculateWorkerMonthlyPayroll(
                $w,
                $w->attendances,
                $adj,
                $month,
                $workerNumberMap[$w->id] ?? null
            );
        }

        return view('attendance.reports', [
            'reportData' => $reportData,
            'month'      => $month,
            'search'     => $search,
            'isReadOnly' => !$this->canEditModule('attendance_reports'),
            'layout'     => $this->getLayout($request)
        ]);
    }

    public function togglePaymentStatus(Request $request, $id)
    {
        if (!$this->canEditModule('attendance_reports')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Reports & Payroll.'], 403);
        }

        $request->validate([
            'month' => 'required|date_format:Y-m',
            'is_paid' => 'required|boolean',
            'paid_date' => 'nullable|string',
            'paid_note' => 'nullable|string'
        ]);

        $worker = Worker::findOrFail($id);
        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds) && !in_array((int)$worker->department_id, $allowedDeptIds, true)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized department.'], 403);
        }

        $adj = WorkerMonthlyAdjustment::firstOrNew([
            'worker_id' => $id,
            'month' => $request->month
        ]);

        $adj->is_paid = $request->is_paid;
        $paidDate = $request->input('paid_date') ?: $request->input('paid_note');
        if ($request->is_paid) {
            if ($paidDate && strtotime($paidDate)) {
                $parsed = \Carbon\Carbon::parse($paidDate);
                $adj->paid_at = $parsed;
                $adj->paid_note = $parsed->format('Y-m-d');
            } else {
                $adj->paid_at = now();
                $adj->paid_note = now()->format('Y-m-d');
            }
        } else {
            $adj->paid_at = null;
            $adj->paid_note = null;
        }
        $adj->save();

        return response()->json([
            'success' => true,
            'message' => 'Payment status updated successfully',
            'is_paid' => (bool)$adj->is_paid,
            'paid_date' => $adj->paid_at ? $adj->paid_at->format('Y-m-d') : null,
            'paid_note' => $adj->paid_note
        ]);
    }

    public function workerReport(Request $request, $id)
    {
        $data = $this->prepareWorkerReportData($request, $id);
        $data['isReadOnly'] = !$this->canEditModule('attendance_reports');
        $data['layout'] = $this->getLayout($request);
        return view('attendance.worker_report', $data);
    }

    public function updateMonthlyAdjustment(Request $request, $id)
    {
        if (!$this->canEditModule('attendance_reports')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized. You have View-Only permissions for Reports & Payroll.'], 403);
            }
            abort(403, 'Unauthorized. You have View-Only permissions for Reports & Payroll.');
        }

        $request->validate([
            'month'                 => 'required|date_format:Y-m',
            'salary_amount'         => 'nullable|numeric|min:0',
            'per_hour_salary'       => 'nullable|numeric|min:0',
            'salary_type'           => 'nullable|string|max:50',
            'petrol_food_amount'    => 'nullable|numeric',
            'other_allowance_label' => 'nullable|string|max:100',
            'advance'               => 'nullable|numeric',
            'remark'                => 'nullable|string'
        ]);

        $worker = Worker::findOrFail($id);
        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds) && !in_array((int)$worker->department_id, $allowedDeptIds, true)) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized department.'], 403);
            }
            abort(403, 'Unauthorized department.');
        }

        $label = $request->filled('other_allowance_label') ? trim($request->other_allowance_label) : null;
        if ($label === 'OTHER' || $label === 'PETROL / FOODS') {
            $label = null;
        }

        $adj = WorkerMonthlyAdjustment::firstOrNew([
            'worker_id' => $id,
            'month'     => $request->month,
        ]);

        if ($request->has('salary_amount') && $request->salary_amount !== null && $request->salary_amount !== '') {
            $adj->salary_amount = (float) $request->salary_amount;
        }
        if ($request->has('per_hour_salary') && $request->per_hour_salary !== null && $request->per_hour_salary !== '') {
            $adj->per_hour_salary = (float) $request->per_hour_salary;
        }
        if ($request->has('salary_type') && !empty($request->salary_type)) {
            $adj->salary_type = $request->salary_type;
        }
        if ($request->has('petrol_food_amount') && $request->petrol_food_amount !== null && $request->petrol_food_amount !== '') {
            $adj->petrol_food_amount = (float) $request->petrol_food_amount;
        }
        if ($request->has('other_allowance_label')) {
            $adj->other_allowance_label = $label;
        }
        if ($request->has('advance') && $request->advance !== null && $request->advance !== '') {
            $adj->advance = (float) $request->advance;
        }
        if ($request->has('remark')) {
            $adj->remark = $request->remark;
        }

        $adj->save();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Monthly adjustments saved successfully.',
                'adjustment' => $adj
            ]);
        }

        return redirect()->back()->with('success', 'Monthly adjustments saved successfully');
    }

    public function workerMonthlySalaryPdf(Request $request, $id)
    {
        $data = $this->prepareWorkerReportData($request, $id);
        
        $pdf = Pdf::loadView('pdf.monthly-salary-sheet', $data)->setPaper('A4', 'portrait');
        
        $name = strtoupper(str_replace(' ', '_', $data['worker']->name));
        $salaryType = strtoupper(str_replace(' ', '_', $data['worker']->salary_type ?? 'SALARY'));
        $dateStr = \Carbon\Carbon::parse($data['month'] . '-01')->format('d_m_y');
        
        $filename = strtoupper($name . '_' . $salaryType . '_' . $dateStr) . '.pdf';
        
        return $pdf->download($filename);
    }

    public function allWorkerMonthlySalaryPdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $month = $request->query('month', date('Y-m'));
        $startDate = Carbon::parse($month)->startOfMonth()->toDateString();
        $endDate   = Carbon::parse($month)->endOfMonth()->toDateString();

        $workersQuery = Worker::with(['department', 'attendances' => function($q) use ($startDate, $endDate) {
            $q->whereBetween('date', [$startDate, $endDate]);
        }]);

        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds)) {
            $workersQuery->whereIn('department_id', $allowedDeptIds);
        }

        $workers = $workersQuery->orderBy('name')->get();

        $adjustments = WorkerMonthlyAdjustment::where('month', $month)->get()->keyBy('worker_id');

        $allData = [];
        foreach($workers as $worker) {
            $adj = $adjustments->get($worker->id);
            if (!$this->shouldIncludeWorkerInMonthlyReport($worker, $month, $worker->attendances, $adj)) {
                continue;
            }
            $allData[] = $this->prepareWorkerReportData($request, $worker->id);
        }

        $pdf = Pdf::loadView('pdf.all-monthly-salary-sheets', ['allData' => $allData, 'month' => $month])
                  ->setPaper('A4', 'portrait');

        $dateStr = \Carbon\Carbon::parse($month . '-01')->format('d_m_y');
        $filename = 'ALL_WORKERS_SALARY_' . $dateStr . '.pdf';
        
        return $pdf->download($filename);
    }

    public function monthlySummaryPdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $month     = $request->query('month', date('Y-m'));
        $startDate = Carbon::parse($month)->startOfMonth()->toDateString();
        $endDate   = Carbon::parse($month)->endOfMonth()->toDateString();

        $allWorkersOrder = Worker::orderBy('id')->pluck('id')->toArray();
        $workerNumberMap = [];
        foreach ($allWorkersOrder as $idx => $wId) {
            $workerNumberMap[$wId] = $idx + 1;
        }

        $workersQuery = Worker::with(['department', 'attendances' => function($q) use ($startDate, $endDate) {
            $q->whereBetween('date', [$startDate, $endDate]);
        }]);

        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds)) {
            $workersQuery->whereIn('department_id', $allowedDeptIds);
        }

        $workers = $workersQuery->orderBy('name')->get();

        $adjustments = WorkerMonthlyAdjustment::where('month', $month)->get()->keyBy('worker_id');

        $reportData = [];
        foreach ($workers as $w) {
            $adj = $adjustments->get($w->id);
            if (!$this->shouldIncludeWorkerInMonthlyReport($w, $month, $w->attendances, $adj)) {
                continue;
            }
            $reportData[$w->id] = $this->calculateWorkerMonthlyPayroll(
                $w,
                $w->attendances,
                $adj,
                $month,
                $workerNumberMap[$w->id] ?? null
            );
        }

        $pdf = Pdf::loadView('pdf.monthly-payroll-summary', [
            'reportData' => $reportData,
            'month'      => $month,
        ])->setPaper('A4', 'landscape');

        $dateStr = Carbon::parse($month . '-01')->format('d_m_Y');
        $filename = 'PAYROLL_SUMMARY_' . $dateStr . '.pdf';

        return $pdf->download($filename);
    }

    private function prepareWorkerReportData(Request $request, $id)
    {
        $worker = Worker::with('department')->findOrFail($id);
        $allowedDeptIds = $this->getAllowedDeptIds();
        if (!empty($allowedDeptIds) && !in_array((int)$worker->department_id, $allowedDeptIds, true)) {
            abort(403, 'Unauthorized. You do not have permission to view or manage this worker\'s department.');
        }

        $allWorkersOrder = Worker::orderBy('id')->pluck('id')->toArray();
        $workerNumber = array_search($worker->id, $allWorkersOrder);
        $workerNumber = ($workerNumber !== false) ? ($workerNumber + 1) : null;
        
        $month = $request->query('month', date('Y-m'));
        $start = Carbon::parse($month)->startOfMonth();
        $end   = Carbon::parse($month)->endOfMonth();
        $daysInMonth = $start->daysInMonth;

        $attendances = Attendance::where('worker_id', $id)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->keyBy('date');

        $adjustment = WorkerMonthlyAdjustment::firstOrNew(
            ['worker_id' => $id, 'month' => $month],
            ['petrol_food_amount' => 0, 'other_allowance_label' => null, 'advance' => 0, 'remark' => null]
        );

        if ($adjustment->other_allowance_label === 'PETROL / FOODS' || $adjustment->other_allowance_label === 'OTHER') {
            $adjustment->other_allowance_label = null;
        }

        $totalOT = 0;
        $totalWage = 0;
        $presentDays = 0;
        $otUtAdjustment = 0;
        $hourlyRate = 0;
        $perDaySalary = 0;
        $attendanceSalary = 0;
        $payroll = $this->calculateWorkerMonthlyPayroll(
            $worker,
            $attendances,
            $adjustment,
            $month,
            $workerNumber
        );

        $isInactive         = $payroll['is_inactive'] ?? false;
        $presentDays        = $payroll['present'];
        $totalOT            = $payroll['total_ot'];
        $totalUT            = $payroll['total_ut'] ?? 0;
        $netOtHours         = $payroll['net_ot_hours'] ?? ($totalOT - $totalUT);
        $perDaySalary       = $payroll['per_day_salary'];
        $hourlyRate         = $payroll['hourly_rate'];
        $attendanceSalary   = $payroll['attendance_salary'];
        $otUtAdjustment     = $payroll['ot_ut_adjustment'] ?? $payroll['ot_amount'];
        $totalWage          = $payroll['total_wage'];
        $dailyAdvanceTotal  = $payroll['daily_advance'];
        $totalAdvance       = $payroll['advance'];
        $payableSalary      = $payroll['payable_salary'];
        $effectiveSalary    = $payroll['salary_amount'] ?? $worker->salary_amount;
        $effectiveSalaryType = $payroll['salary_type'] ?? $worker->salary_type;

        return compact(
            'worker', 'workerNumber', 'isInactive', 'attendances', 'month', 'start', 'end', 'daysInMonth',
            'adjustment', 'presentDays', 'perDaySalary', 'attendanceSalary',
            'totalOT', 'totalUT', 'netOtHours', 'hourlyRate', 'otUtAdjustment', 'totalWage', 'dailyAdvanceTotal', 'totalAdvance', 'payableSalary',
            'payroll', 'effectiveSalary', 'effectiveSalaryType'
        );
    }

    public function calculateWorkerMonthlyPayroll(Worker $worker, $attendances, ?WorkerMonthlyAdjustment $adjustment, string $month, ?int $workerNumber = null): array
    {
        $daysInMonth = Carbon::parse($month)->daysInMonth;
        $monthEnd    = Carbon::parse($month)->endOfMonth()->toDateString();
        $isInactive  = false;
        if ($worker->status === 'INACTIVE') {
            $inactivatedAtStr = !empty($worker->inactivated_at) 
                ? Carbon::parse($worker->inactivated_at)->toDateString() 
                : null;
            $isInactive = empty($inactivatedAtStr) || $inactivatedAtStr <= $monthEnd;
        }

        $effectiveSalaryAmount = ($adjustment && $adjustment->salary_amount !== null && (float)$adjustment->salary_amount > 0)
            ? (float) $adjustment->salary_amount
            : (float) $worker->salary_amount;

        $effectiveSalaryType = ($adjustment && !empty($adjustment->salary_type))
            ? $adjustment->salary_type
            : $worker->salary_type;

        $effectivePerHourSalary = ($adjustment && $adjustment->per_hour_salary !== null && (float)$adjustment->per_hour_salary > 0)
            ? (float) $adjustment->per_hour_salary
            : (float) ($worker->per_hour_salary ?? 0);

        $totalOT = 0;
        $totalUT = 0;
        $dailyAdvanceTotal = 0;
        $presentDays = 0;
        $absentDays = 0;
        $halfDays = 0;

        foreach ($attendances as $att) {
            $dailyAdvanceTotal += (float) ($att->advance ?? 0);

            $otUtType = strtoupper(trim($att->ot_ut ?? ''));
            $otUtHrs  = (float) ($att->ot_ut_hours ?? 0);
            $rawOtHrs = (float) ($att->overtime_hours ?? 0);

            if ($otUtType === 'UT') {
                $totalUT += ($otUtHrs > 0) ? $otUtHrs : abs($rawOtHrs);
            } elseif ($otUtType === 'OT') {
                $totalOT += ($otUtHrs > 0) ? $otUtHrs : $rawOtHrs;
            } elseif ($rawOtHrs < 0) {
                $totalUT += abs($rawOtHrs);
            } elseif ($rawOtHrs > 0) {
                $totalOT += $rawOtHrs;
            }

            if ($effectiveSalaryType === 'LABOUR_MUKADAM' || $worker->salary_type === 'LABOUR_MUKADAM') {
                $presentDays = round($presentDays + (float) ($att->num_workers ?? 0), 2);
            } else {
                if ($att->status === 'ABSENT') {
                    $absentDays++;
                } else {
                    $mult = $this->getPresentMultiplier($att->status);
                    $presentDays += $mult;
                    if (str_contains(strtoupper($att->status), 'HALF')) {
                        $halfDays++;
                    }
                }
            }
        }

        $attendanceSalary = 0;
        $otAmount = 0;
        $utAmount = 0;
        $hourlyRate = 0;
        $perDaySalary = 0;

        if ($effectiveSalaryType === 'FIXED_MONTHLY') {
            $perDaySalary = (float) ($effectiveSalaryAmount / $daysInMonth);
            if ($presentDays > $daysInMonth) {
                $attendanceSalary = (float) ($effectiveSalaryAmount + (($presentDays - $daysInMonth) * $perDaySalary));
            } else {
                $attendanceSalary = (float) $effectiveSalaryAmount;
            }
            $otAmount = 0;
            $utAmount = 0;
        } elseif ($effectiveSalaryType === 'LABOUR_MUKADAM') {
            $perDaySalary = (float) ($effectiveSalaryAmount ?? 0);
            $attendanceSalary = $presentDays * $perDaySalary;
            $hourlyRate = (float) ($effectivePerHourSalary ?? 0);
            $otAmount = $totalOT * $hourlyRate;
            $utAmount = $totalUT * $hourlyRate;
        } elseif ($effectiveSalaryType === 'MONTHLY') {
            $perDaySalary = (float) ($effectiveSalaryAmount / $daysInMonth);
            if (abs($presentDays - $daysInMonth) < 0.001) {
                $attendanceSalary = (float) $effectiveSalaryAmount;
            } elseif ($presentDays > $daysInMonth) {
                $attendanceSalary = (float) ($effectiveSalaryAmount + (($presentDays - $daysInMonth) * $perDaySalary));
            } else {
                $attendanceSalary = (float) ($presentDays * $perDaySalary);
            }
            $hourlyRate = (float) ($effectivePerHourSalary > 0 ? $effectivePerHourSalary : ($perDaySalary / 12));
            $otAmount = $totalOT * $hourlyRate;
            $utAmount = $totalUT * $hourlyRate;
        } elseif ($effectiveSalaryType === 'DAILY') {
            $perDaySalary = (float) ($effectiveSalaryAmount ?? 0);
            $attendanceSalary = $presentDays * $perDaySalary;
            $hourlyRate = (float) ($effectivePerHourSalary > 0 ? $effectivePerHourSalary : ($perDaySalary / 12));
            $otAmount = $totalOT * $hourlyRate;
            $utAmount = $totalUT * $hourlyRate;
        } else {
            foreach ($attendances as $att) {
                $attendanceSalary += (float) ($att->calculated_wage ?? 0);
            }
            $perDaySalary = (float) ($worker->daily_salary ?? 0);
            $hourlyRate = (float) ($effectivePerHourSalary > 0 ? $effectivePerHourSalary : ($perDaySalary / 12));
            $otAmount = $totalOT * $hourlyRate;
            $utAmount = $totalUT * $hourlyRate;
        }

        $allowanceVal  = (float) ($adjustment?->petrol_food_amount ?? 0);
        $monthAdvance  = (float) ($adjustment?->advance ?? 0);
        $totalAdvance  = round($dailyAdvanceTotal + $monthAdvance);

        $attendanceSalaryRound = round($attendanceSalary);
        $otAmountRound         = round($otAmount);
        $utAmountRound         = round($utAmount);
        $netOtUtAdjustment     = $otAmountRound - $utAmountRound;
        $totalWageRound        = round($attendanceSalaryRound + $netOtUtAdjustment + $allowanceVal);
        $payableSalary         = round($totalWageRound - $totalAdvance);

        $otherLabel = ($adjustment?->other_allowance_label && !in_array(strtoupper(trim($adjustment->other_allowance_label)), ['PETROL / FOODS', 'OTHER'])) 
            ? trim($adjustment->other_allowance_label) 
            : null;

        return [
            'worker'            => $worker,
            'worker_number'     => $workerNumber,
            'is_inactive'       => $isInactive,
            'salary_amount'     => $effectiveSalaryAmount,
            'salary_type'       => $effectiveSalaryType,
            'per_hour_salary'   => $effectivePerHourSalary,
            'present'           => $presentDays,
            'absent'            => $absentDays,
            'half'              => $halfDays,
            'total_ot'          => $totalOT,
            'total_ut'          => $totalUT,
            'net_ot_hours'      => $totalOT - $totalUT,
            'per_day_salary'    => $perDaySalary,
            'hourly_rate'       => $hourlyRate,
            'attendance_salary' => $attendanceSalaryRound,
            'ot_amount'         => $otAmountRound,
            'ut_amount'         => $utAmountRound,
            'ot_ut_adjustment'  => $netOtUtAdjustment,
            'allowance'         => $allowanceVal,
            'allowance_amount'  => max(0, $allowanceVal),
            'other_deduction'   => abs(min(0, $allowanceVal)),
            'allowance_label'   => $otherLabel ? strtoupper($otherLabel) : 'OTHER',
            'deduction_label'   => $otherLabel ? strtoupper($otherLabel) : 'OTHER',
            'daily_advance'     => $dailyAdvanceTotal,
            'advance'           => $totalAdvance,
            'total_wage'        => $totalWageRound,
            'payable_salary'    => $payableSalary,
            'adjustment'        => $adjustment
        ];
    }

    /**
     * Determine if a worker should be included in a given month's report / PDF.
     * Active workers are always included.
     * Inactive workers are included if:
     * 1) They were inactivated after this month (i.e. they were active throughout this month), OR
     * 2) They have attendance records in this month, OR
     * 3) They have a non-zero adjustment/advance or paid status in this month.
     * Inactive workers with zero attendance and zero adjustments are excluded.
     */
    protected function shouldIncludeWorkerInMonthlyReport(Worker $worker, string $month, $attendances = null, ?WorkerMonthlyAdjustment $adj = null): bool
    {
        if ($worker->status === 'ACTIVE') {
            return true;
        }

        $monthEnd = Carbon::parse($month)->endOfMonth()->toDateString();
        $inactivatedAtStr = !empty($worker->inactivated_at)
            ? Carbon::parse($worker->inactivated_at)->toDateString()
            : null;

        // If inactivated after the end of this month, worker was active during this month
        if ($inactivatedAtStr && $inactivatedAtStr > $monthEnd) {
            return true;
        }

        // Check if worker has attendances in this month
        if ($attendances !== null) {
            if ($attendances instanceof \Illuminate\Support\Collection || is_array($attendances)) {
                if (count($attendances) > 0) {
                    return true;
                }
            }
        } else {
            $monthStart = Carbon::parse($month)->startOfMonth()->toDateString();
            $hasAtt = Attendance::where('worker_id', $worker->id)
                ->whereBetween('date', [$monthStart, $monthEnd])
                ->exists();
            if ($hasAtt) {
                return true;
            }
        }

        // Check if worker has any monthly adjustment/payment in this month
        if ($adj) {
            $hasAdj = ((float)($adj->advance ?? 0) != 0)
                   || ((float)($adj->petrol_food_amount ?? 0) != 0)
                   || !empty($adj->is_paid);
            if ($hasAdj) {
                return true;
            }
        } else {
            $hasAdj = WorkerMonthlyAdjustment::where('worker_id', $worker->id)
                ->where('month', $month)
                ->where(function($q) {
                    $q->where('advance', '!=', 0)
                      ->orWhere('petrol_food_amount', '!=', 0)
                      ->orWhere('is_paid', true);
                })
                ->exists();
            if ($hasAdj) {
                return true;
            }
        }

        return false;
    }

    public function profile(Request $request)
    {
        $authUser = $this->authUser();
        $layout = $this->getLayout($request);
        return view('attendance.profile', compact('authUser', 'layout'));
    }

    private function getLayout(Request $request)
    {
        $role = session('auth_user')['role'] ?? '';
        if (in_array($role, ['ADMIN', 'SUB_ADMIN', 'MULTI_USER', 'STOCK_MANAGER']) || str_contains($request->path(), 'admin') || str_contains($request->path(), 'sub_admin') || str_contains($request->path(), 'multi_user')) {
            return 'layouts.admin';
        }
        return 'layouts.attendance';
    }

    private function getPresentMultiplier($status) {
        $map = [
            'PRESENT' => 1,
            'ABSENT' => 0,
            'HALF' => 0.5,
            'PRESENT + HALF' => 1.5,
            'DOUBLE' => 2,
            'SUNDAY' => 1,
            'HALF (OFF)' => 1.5,
            'PRESENT (OFF)' => 2,
            'PR. + HALF (OFF)' => 2.5,
            'DOUBLE (OFF)' => 3,
            'HOLIDAY' => 1,
            'PAID LEAVE' => 1,
        ];
        return $map[$status] ?? 0;
    }
}
