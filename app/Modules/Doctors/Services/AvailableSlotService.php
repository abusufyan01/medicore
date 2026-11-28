<?php

declare(strict_types=1);

namespace App\Modules\Doctors\Services;

use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorLeave;
use App\Modules\Doctors\Models\DoctorSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AvailableSlotService
{
    /**
     * Generate available appointment slots for a doctor on a given YYYY-MM-DD date.
     *
     * @return list<array{start_time: string, end_time: string, starts_at: string, ends_at: string, duration_minutes: int}>
     */
    public function forDate(Doctor $doctor, string $date, ?CarbonImmutable $now = null): array
    {
        if (! $doctor->is_active) {
            return [];
        }

        $clock = $now ?? CarbonImmutable::now();
        $targetDay = CarbonImmutable::createFromFormat('Y-m-d', $date)?->startOfDay();

        if ($targetDay === null || $targetDay->lt($clock->startOfDay())) {
            return [];
        }

        $leaves = DoctorLeave::query()
            ->where('doctor_id', $doctor->id)
            ->whereDate('start_date', '<=', $targetDay->toDateString())
            ->whereDate('end_date', '>=', $targetDay->toDateString())
            ->get();

        /** @var list<array{start: CarbonImmutable, end: CarbonImmutable}> $blockedWindows */
        $blockedWindows = [];

        foreach ($leaves as $leave) {
            if ($leave->start_time === null || $leave->end_time === null) {
                return [];
            }

            $blockedWindows[] = [
                'start' => $targetDay->setTimeFromTimeString($leave->start_time),
                'end' => $targetDay->setTimeFromTimeString($leave->end_time),
            ];
        }

        foreach ($this->bookedWindowsForDate($doctor, $targetDay) as $booked) {
            $blockedWindows[] = $booked;
        }

        $schedules = DoctorSchedule::query()
            ->where('doctor_id', $doctor->id)
            ->where('day_of_week', $targetDay->dayOfWeek)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get();

        if ($schedules->isEmpty()) {
            return [];
        }

        $slots = [];

        foreach ($schedules as $schedule) {
            $duration = $schedule->slot_duration_minutes ?? $doctor->slot_duration_minutes;
            if ($duration <= 0) {
                $duration = 15;
            }

            $cursor = $targetDay->setTimeFromTimeString($schedule->start_time);
            $shiftEnd = $targetDay->setTimeFromTimeString($schedule->end_time);

            while ($cursor->addMinutes($duration)->lte($shiftEnd)) {
                $slotStart = $cursor;
                $slotEnd = $cursor->addMinutes($duration);
                $cursor = $slotEnd;

                if ($slotStart->lte($clock)) {
                    continue;
                }

                if ($this->overlapsAny($slotStart, $slotEnd, $blockedWindows)) {
                    continue;
                }

                $slots[] = [
                    'start_time' => $slotStart->format('H:i'),
                    'end_time' => $slotEnd->format('H:i'),
                    'starts_at' => $slotStart->toIso8601String(),
                    'ends_at' => $slotEnd->toIso8601String(),
                    'duration_minutes' => $duration,
                ];
            }
        }

        return $slots;
    }

    /**
     * Retrieve already booked time ranges for the doctor on the target date.
     *
     * @return list<array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    protected function bookedWindowsForDate(Doctor $doctor, CarbonImmutable $targetDay): array
    {
        if (! Schema::hasTable('appointments')) {
            return [];
        }

        $rows = DB::table('appointments')
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', $targetDay->toDateString())
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->get(['start_time', 'end_time']);

        $windows = [];
        foreach ($rows as $row) {
            if (is_string($row->start_time) && is_string($row->end_time)) {
                $windows[] = [
                    'start' => $targetDay->setTimeFromTimeString($row->start_time),
                    'end' => $targetDay->setTimeFromTimeString($row->end_time),
                ];
            }
        }

        return $windows;
    }

    /**
     * @param  list<array{start: CarbonImmutable, end: CarbonImmutable}>  $windows
     */
    private function overlapsAny(CarbonImmutable $start, CarbonImmutable $end, array $windows): bool
    {
        foreach ($windows as $window) {
            if ($start->lt($window['end']) && $end->gt($window['start'])) {
                return true;
            }
        }

        return false;
    }
}
