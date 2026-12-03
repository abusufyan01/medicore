<?php

declare(strict_types=1);

namespace App\Modules\Reports\Queries;

use App\Modules\Admissions\Models\Admission;
use App\Modules\Appointments\Models\Appointment;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class OperationalReportQuery
{
    /**
     * Operational appointment & inpatient throughput report with department pagination and reconciled totals.
     *
     * @param  array{date_from?: string|null, date_to?: string|null, department_id?: int|null, doctor_id?: int|null, page?: int, per_page?: int}  $filters
     * @return array{
     *   filters: array<string, mixed>,
     *   totals: array<string, int|float>,
     *   rows: list<array<string, mixed>>,
     *   meta: array{current_page: int, per_page: int, total: int, last_page: int}
     * }
     */
    public function execute(array $filters): array
    {
        $dateFrom = $filters['date_from'] ?? now()->startOfMonth()->format('Y-m-d');
        $dateTo = $filters['date_to'] ?? now()->format('Y-m-d');
        $departmentId = isset($filters['department_id']) ? (int) $filters['department_id'] : null;
        $doctorId = isset($filters['doctor_id']) ? (int) $filters['doctor_id'] : null;
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(max(1, (int) ($filters['per_page'] ?? 15)), 100);

        $aptBase = Appointment::query()
            ->whereDate('appointment_date', '>=', $dateFrom)
            ->whereDate('appointment_date', '<=', $dateTo)
            ->when($departmentId !== null, fn (Builder $q) => $q->where('department_id', $departmentId))
            ->when($doctorId !== null, fn (Builder $q) => $q->where('doctor_id', $doctorId));

        /** @var object{total: int|string, completed: int|string, cancelled: int|string, no_show: int|string, active_queue: int|string}|null $aptTotals */
        $aptTotals = (clone $aptBase)->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) as no_show,
            SUM(CASE WHEN status IN ('scheduled', 'confirmed', 'checked_in', 'in_consultation') THEN 1 ELSE 0 END) as active_queue
        ")->first();

        $admBase = Admission::query()
            ->whereDate('admitted_at', '>=', $dateFrom)
            ->whereDate('admitted_at', '<=', $dateTo)
            ->when($departmentId !== null, fn (Builder $q) => $q->where('department_id', $departmentId))
            ->when($doctorId !== null, fn (Builder $q) => $q->where('admitting_doctor_id', $doctorId));

        $admissionsTotal = (clone $admBase)->count();
        $dischargesTotal = (clone $admBase)->where('status', Admission::STATUS_DISCHARGED)->count();

        $totalCount = (int) ($aptTotals->total ?? 0);
        $completedCount = (int) ($aptTotals->completed ?? 0);
        $noShowCount = (int) ($aptTotals->no_show ?? 0);

    
        $deptPaginator = DB::table('departments')
            ->when($departmentId !== null, fn ($q) => $q->where('id', $departmentId))
            ->orderBy('name')
            ->paginate($perPage, ['id', 'name'], 'page', $page);

        $deptIds = collect($deptPaginator->items())->pluck('id')->all();

        $aptByDept = Appointment::query()
            ->whereIn('department_id', $deptIds === [] ? [-1] : $deptIds)
            ->whereDate('appointment_date', '>=', $dateFrom)
            ->whereDate('appointment_date', '<=', $dateTo)
            ->when($doctorId !== null, fn (Builder $q) => $q->where('doctor_id', $doctorId))
            ->selectRaw("
                department_id,
                COUNT(*) as total,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) as no_show
            ")
            ->groupBy('department_id')
            ->get()
            ->keyBy('department_id');

        $admByDept = Admission::query()
            ->whereIn('department_id', $deptIds === [] ? [-1] : $deptIds)
            ->whereDate('admitted_at', '>=', $dateFrom)
            ->whereDate('admitted_at', '<=', $dateTo)
            ->when($doctorId !== null, fn (Builder $q) => $q->where('admitting_doctor_id', $doctorId))
            ->selectRaw("
                department_id,
                COUNT(*) as admissions,
                SUM(CASE WHEN status = 'discharged' THEN 1 ELSE 0 END) as discharges
            ")
            ->groupBy('department_id')
            ->get()
            ->keyBy('department_id');

        $rows = collect($deptPaginator->items())->map(function (object $dept) use ($aptByDept, $admByDept): array {
            $deptId = (int) $dept->id;
            $a = $aptByDept->get($deptId);
            $m = $admByDept->get($deptId);

            return [
                'department_id' => $deptId,
                'department_name' => (string) $dept->name,
                'appointments_total' => (int) ($a->total ?? 0),
                'appointments_completed' => (int) ($a->completed ?? 0),
                'appointments_cancelled' => (int) ($a->cancelled ?? 0),
                'appointments_no_show' => (int) ($a->no_show ?? 0),
                'admissions_count' => (int) ($m->admissions ?? 0),
                'discharges_count' => (int) ($m->discharges ?? 0),
            ];
        })->values()->all();

        return [
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'department_id' => $departmentId,
                'doctor_id' => $doctorId,
            ],
            'totals' => [
                'appointments_total' => $totalCount,
                'appointments_completed' => $completedCount,
                'appointments_cancelled' => (int) ($aptTotals->cancelled ?? 0),
                'appointments_no_show' => $noShowCount,
                'appointments_active_queue' => (int) ($aptTotals->active_queue ?? 0),
                'completion_rate_percent' => $totalCount > 0 ? round(($completedCount / $totalCount) * 100, 1) : 0.0,
                'no_show_rate_percent' => $totalCount > 0 ? round(($noShowCount / $totalCount) * 100, 1) : 0.0,
                'admissions_total' => $admissionsTotal,
                'discharges_total' => $dischargesTotal,
            ],
            'rows' => $rows,
            'meta' => [
                'current_page' => $deptPaginator->currentPage(),
                'per_page' => $deptPaginator->perPage(),
                'total' => $deptPaginator->total(),
                'last_page' => $deptPaginator->lastPage(),
            ],
        ];
    }
}
