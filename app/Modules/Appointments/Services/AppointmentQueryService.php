<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AppointmentQueryService
{
    /**
     * Paginate appointments scoped strictly by the authenticated user's role,
     * supporting date, doctor, patient, status, search, and safe sorting.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Appointment>
     */
    public function paginateForUser(User $actor, array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        $query = Appointment::query()->with(['patient', 'doctor.department', 'invoice']);

        // 1. Role-based data scoping
        $this->applyRoleScope($query, $actor);

        // 2. Filtering (accepts both `doctor` & `doctor_id`, `patient` & `patient_id`)
        $doctorId = $filters['doctor'] ?? $filters['doctor_id'] ?? null;
        $patientId = $filters['patient'] ?? $filters['patient_id'] ?? null;

        $query
            ->when(
                isset($filters['date']) && is_string($filters['date']) && $filters['date'] !== '',
                fn (Builder $q) => $q->whereDate('appointment_date', $filters['date'])
            )
            ->when(
                isset($filters['from']) && is_string($filters['from']) && $filters['from'] !== '',
                fn (Builder $q) => $q->whereDate('appointment_date', '>=', $filters['from'])
            )
            ->when(
                isset($filters['to']) && is_string($filters['to']) && $filters['to'] !== '',
                fn (Builder $q) => $q->whereDate('appointment_date', '<=', $filters['to'])
            )
            ->when(
                $doctorId !== null && $doctorId !== '',
                fn (Builder $q) => $q->where('doctor_id', (int) $doctorId)
            )
            ->when(
                $patientId !== null && $patientId !== '',
                fn (Builder $q) => $q->where('patient_id', (int) $patientId)
            )
            ->when(
                isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '',
                fn (Builder $q) => $q->where('status', $filters['status'])
            )
            ->when(
                isset($filters['q']) && is_string($filters['q']) && trim($filters['q']) !== '',
                function (Builder $q) use ($filters): void {
                    $term = '%'.trim((string) $filters['q']).'%';
                    $q->where(function (Builder $sub) use ($term): void {
                        $sub->where('appointment_number', 'like', $term)
                            ->orWhereHas('patient', fn (Builder $p) => $p->where('name', 'like', $term)->orWhere('patient_number', 'like', $term))
                            ->orWhereHas('doctor', fn (Builder $d) => $d->where('name', 'like', $term)->orWhere('doctor_number', 'like', $term));
                    });
                }
            );

        // 3. Safe sorting
        $sortBy = isset($filters['sort_by']) && is_string($filters['sort_by']) ? $filters['sort_by'] : 'appointment_date';
        $sortDir = isset($filters['sort_dir']) && strtolower((string) $filters['sort_dir']) === 'asc' ? 'asc' : 'desc';

        $query->orderBy($sortBy, $sortDir);
        if ($sortBy !== 'start_time') {
            $query->orderBy('start_time', 'asc');
        }

        return $query->paginate($perPage);
    }

    /**
     * @param  Builder<Appointment>  $query
     */
    private function applyRoleScope(Builder $query, User $actor): void
    {
        if ($actor->hasRole('admin') || $actor->hasRole('receptionist')) {
            return;
        }

        if ($actor->hasRole('doctor')) {
            $query->whereHas('doctor', fn (Builder $d) => $d->where('user_id', $actor->id));

            return;
        }

        if ($actor->hasRole('patient')) {
            $query->whereHas('patient', fn (Builder $p) => $p->where('user_id', $actor->id));

            return;
        }

        // Any other role with appointments.view sees no records
        $query->whereRaw('1 = 0');
    }
}
