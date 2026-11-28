<?php

declare(strict_types=1);

namespace App\Modules\Doctors\Http\Controllers;

use App\Modules\Doctors\Http\Requests\GetAvailableSlotsRequest;
use App\Modules\Doctors\Http\Requests\ReplaceDoctorSchedulesRequest;
use App\Modules\Doctors\Http\Requests\StoreDoctorLeaveRequest;
use App\Modules\Doctors\Http\Resources\DoctorLeaveResource;
use App\Modules\Doctors\Http\Resources\DoctorScheduleResource;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorLeave;
use App\Modules\Doctors\Services\AvailableSlotService;
use App\Modules\Doctors\Services\DoctorScheduleService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DoctorScheduleController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly DoctorScheduleService $scheduleService,
        private readonly AvailableSlotService $slotService,
    ) {}

    public function indexSchedules(Doctor $doctor): JsonResponse
    {
        $this->authorize('view', $doctor);

        return ApiResponse::success(
            DoctorScheduleResource::collection($doctor->schedules()->get())
        );
    }

    public function replaceSchedules(ReplaceDoctorSchedulesRequest $request, Doctor $doctor): JsonResponse
    {
        $this->authorize('manageSchedule', $doctor);

        /** @var list<array{day_of_week: int, start_time: string, end_time: string, slot_duration_minutes?: int|null, is_active?: bool}> $items */
        $items = $request->validated('schedules');

        $schedules = $this->scheduleService->replaceSchedules($doctor, $items);

        return ApiResponse::success(DoctorScheduleResource::collection($schedules));
    }

    public function indexLeaves(Request $request, Doctor $doctor): JsonResponse
    {
        $this->authorize('view', $doctor);

        $from = is_string($request->query('from')) ? $request->query('from') : null;
        $to = is_string($request->query('to')) ? $request->query('to') : null;

        $leaves = $this->scheduleService->listLeaves($doctor, $from, $to);

        return ApiResponse::success(DoctorLeaveResource::collection($leaves));
    }

    public function storeLeave(StoreDoctorLeaveRequest $request, Doctor $doctor): JsonResponse
    {
        $this->authorize('manageSchedule', $doctor);

        /** @var array{start_date: string, end_date: string, start_time?: string|null, end_time?: string|null, reason?: string|null} $validated */
        $validated = $request->validated();

        $result = $this->scheduleService->createLeave($doctor, $validated);

        return ApiResponse::created([
            'leave' => new DoctorLeaveResource($result['leave']),
            'affected_appointments' => $result['affected_appointments'],
        ]);
    }

    public function destroyLeave(Doctor $doctor, DoctorLeave $leave): Response
    {
        $this->authorize('manageSchedule', $doctor);

        $this->scheduleService->deleteLeave($doctor, $leave);

        return ApiResponse::noContent();
    }

    public function availableSlots(GetAvailableSlotsRequest $request, Doctor $doctor): JsonResponse
    {
        $this->authorize('view', $doctor);

        /** @var string $date */
        $date = $request->validated('date');

        $slots = $this->slotService->forDate($doctor, $date);

        return ApiResponse::success([
            'doctor_id' => $doctor->id,
            'date' => $date,
            'slot_duration_minutes' => $doctor->slot_duration_minutes,
            'slots' => $slots,
        ]);
    }
}
