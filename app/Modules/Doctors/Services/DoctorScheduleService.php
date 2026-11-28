<?php

declare(strict_types=1);

namespace App\Modules\Doctors\Services;

use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorLeave;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class DoctorScheduleService
{
    /**
     * Atomically replace a doctor's weekly schedule.
     *
     * @param  list<array{day_of_week: int, start_time: string, end_time: string, slot_duration_minutes?: int|null, is_active?: bool}>  $items
     * @return Collection<int, DoctorSchedule>
     */
    public function replaceSchedules(Doctor $doctor, array $items): Collection
    {
        return DB::transaction(function () use ($doctor, $items): Collection {
            $doctor->schedules()->delete();

            foreach ($items as $item) {
                $doctor->schedules()->create([
                    'day_of_week' => $item['day_of_week'],
                    'start_time' => $item['start_time'].':00',
                    'end_time' => $item['end_time'].':00',
                    'slot_duration_minutes' => $item['slot_duration_minutes'] ?? null,
                    'is_active' => $item['is_active'] ?? true,
                ]);
            }

            return $doctor->schedules()->get();
        });
    }

    /**
     * Create a leave entry and return both the leave and any affected appointments (stubbed until Phase 5).
     *
     * @param  array{start_date: string, end_date: string, start_time?: string|null, end_time?: string|null, reason?: string|null}  $data
     * @return array{leave: DoctorLeave, affected_appointments: list<array<string, mixed>>}
     */
    public function createLeave(Doctor $doctor, array $data): array
    {
        return DB::transaction(function () use ($doctor, $data): array {
            $overlapping = DoctorLeave::where('doctor_id', $doctor->id)
                ->whereDate('start_date', '<=', $data['end_date'])
                ->whereDate('end_date', '>=', $data['start_date'])
                ->lockForUpdate()
                ->exists();

            if ($overlapping) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'The requested leave dates overlap with an existing leave entry for this doctor.'
                );
            }

            $leave = $doctor->leaves()->create([
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'start_time' => isset($data['start_time']) && $data['start_time'] !== '' ? $data['start_time'].':00' : null,
                'end_time' => isset($data['end_time']) && $data['end_time'] !== '' ? $data['end_time'].':00' : null,
                'reason' => isset($data['reason']) ? trim($data['reason']) : null,
            ]);

            return [
                'leave' => $leave,
                'affected_appointments' => $this->findAffectedAppointmentsStub($doctor, $leave),
            ];
        });
    }

    public function deleteLeave(Doctor $doctor, DoctorLeave $leave): void
    {
        if ($leave->doctor_id !== $doctor->id) {
            throw new DomainException(ErrorCode::NotFound, 'The requested leave entry was not found for this doctor.');
        }

        $leave->delete();
    }

    /**
     * Stub: will query scheduled/confirmed appointments overlapping the leave window in Phase 5.
     *
     * @return list<array<string, mixed>>
     */
    private function findAffectedAppointmentsStub(Doctor $doctor, DoctorLeave $leave): array
    {
        return [];
    }

    /**
     * @return Collection<int, DoctorLeave>
     */
    public function listLeaves(Doctor $doctor, ?string $from = null, ?string $to = null): Collection
    {
        return $doctor->leaves()
            ->when($from !== null && $from !== '', fn (Builder $q) => $q->whereDate('end_date', '>=', $from))
            ->when($to !== null && $to !== '', fn (Builder $q) => $q->whereDate('start_date', '<=', $to))
            ->get();
    }
}
