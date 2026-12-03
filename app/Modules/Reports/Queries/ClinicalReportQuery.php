<?php

declare(strict_types=1);

namespace App\Modules\Reports\Queries;

use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\ConsultationDiagnosis;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Consultations\Models\Prescription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ClinicalReportQuery
{
    /**
     * Clinical morbidity, consultations, and prescription activity report with diagnosis pagination.
     *
     * @param  array{date_from?: string|null, date_to?: string|null, department_id?: int|null, doctor_id?: int|null, page?: int, per_page?: int}  $filters
     * @return array{
     *   filters: array<string, mixed>,
     *   totals: array<string, int>,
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

        $consultBase = Consultation::query()
            ->whereDate('started_at', '>=', $dateFrom)
            ->whereDate('started_at', '<=', $dateTo)
            ->when($departmentId !== null, fn (Builder $q) => $q->where('department_id', $departmentId))
            ->when($doctorId !== null, fn (Builder $q) => $q->where('doctor_id', $doctorId));

        $consultationsTotal = (clone $consultBase)->count();
        $consultationsCompleted = (clone $consultBase)->where('status', Consultation::STATUS_COMPLETED)->count();

        $prescriptionsIssued = Prescription::query()
            ->where('status', '!=', Prescription::STATUS_CANCELLED)
            ->whereDate('issued_at', '>=', $dateFrom)
            ->whereDate('issued_at', '<=', $dateTo)
            ->when($doctorId !== null, fn (Builder $q) => $q->where('doctor_id', $doctorId))
            ->when($departmentId !== null, fn (Builder $q) => $q->whereHas('doctor', fn (Builder $d) => $d->where('department_id', $departmentId)))
            ->count();

        $medicalRecordsCount = MedicalRecord::query()
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->when($doctorId !== null, fn (Builder $q) => $q->where('doctor_id', $doctorId))
            ->when($departmentId !== null, fn (Builder $q) => $q->whereHas('doctor', fn (Builder $d) => $d->where('department_id', $departmentId)))
            ->count();

        $diagQuery = DB::table('consultation_diagnoses')
            ->join('consultations', 'consultations.id', '=', 'consultation_diagnoses.consultation_id')
            ->join('diagnoses', 'diagnoses.id', '=', 'consultation_diagnoses.diagnosis_id')
            ->whereDate('consultations.started_at', '>=', $dateFrom)
            ->whereDate('consultations.started_at', '<=', $dateTo)
            ->when($departmentId !== null, fn ($q) => $q->where('consultations.department_id', $departmentId))
            ->when($doctorId !== null, fn ($q) => $q->where('consultations.doctor_id', $doctorId))
            ->select([
                'diagnoses.id as diagnosis_id',
                'diagnoses.code',
                'diagnoses.name',
                'diagnoses.category',
                DB::raw('COUNT(consultation_diagnoses.id) as cases_count'),
            ])
            ->groupBy('diagnoses.id', 'diagnoses.code', 'diagnoses.name', 'diagnoses.category')
            ->orderByDesc('cases_count')
            ->orderBy('diagnoses.code');

        $paginator = $diagQuery->paginate($perPage, ['*'], 'page', $page);

        $rows = collect($paginator->items())->map(fn (object $row): array => [
            'diagnosis_id' => (int) $row->diagnosis_id,
            'code' => (string) $row->code,
            'name' => (string) $row->name,
            'category' => $row->category !== null ? (string) $row->category : null,
            'cases_count' => (int) $row->cases_count,
        ])->values()->all();

        return [
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'department_id' => $departmentId,
                'doctor_id' => $doctorId,
            ],
            'totals' => [
                'consultations_total' => $consultationsTotal,
                'consultations_completed' => $consultationsCompleted,
                'prescriptions_issued' => $prescriptionsIssued,
                'medical_records_logged' => $medicalRecordsCount,
                'unique_diagnoses_recorded' => $paginator->total(),
            ],
            'rows' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }
}
