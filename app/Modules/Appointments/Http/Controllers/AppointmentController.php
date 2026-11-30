<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Http\Controllers;

use App\Modules\Appointments\Http\Requests\CancelAppointmentRequest;
use App\Modules\Appointments\Http\Requests\RescheduleAppointmentRequest;
use App\Modules\Appointments\Http\Requests\StoreAppointmentRequest;
use App\Modules\Appointments\Http\Resources\AppointmentResource;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentBookingService;
use App\Modules\Appointments\Services\AppointmentCheckInService;
use App\Modules\Appointments\Services\AppointmentLifecycleService;
use App\Modules\Auth\Models\User;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly AppointmentBookingService $bookingService,
        private readonly AppointmentLifecycleService $lifecycleService,
        private readonly AppointmentCheckInService $checkInService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Appointment::class);

        /** @var User $actor */
        $actor = $request->user();
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $query = Appointment::query()->with(['patient', 'doctor.user', 'doctor.department']);

        if (! $actor->hasRole('admin') && ! $actor->hasRole('receptionist')) {
            if ($actor->hasRole('doctor')) {
                $query->whereHas('doctor', fn (Builder $d) => $d->where('user_id', $actor->id));
            } elseif ($actor->hasRole('patient')) {
                $query->whereHas('patient', fn (Builder $p) => $p->where('user_id', $actor->id));
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $query->when($request->filled('status'), fn (Builder $q) => $q->where('status', (string) $request->input('status')))
            ->when($request->filled('doctor_id'), fn (Builder $q) => $q->where('doctor_id', (int) $request->input('doctor_id')))
            ->when($request->filled('patient_id'), fn (Builder $q) => $q->where('patient_id', (int) $request->input('patient_id')))
            ->when($request->filled('date'), fn (Builder $q) => $q->whereDate('appointment_date', (string) $request->input('date')));

        $paginator = $query->orderByDesc('appointment_date')->orderBy('start_time')->paginate($perPage);

        return ApiResponse::paginated($paginator, AppointmentResource::class);
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $this->authorize('create', Appointment::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{patient_id?: int|null, doctor_id: int, appointment_date: string, start_time: string, type?: string, reason?: string|null, notes?: string|null} $validated */
        $validated = $request->validated();

        $appointment = $this->bookingService->book($validated, $actor);

        return ApiResponse::created(new AppointmentResource($appointment));
    }

    public function show(Appointment $appointment): JsonResponse
    {
        $this->authorize('view', $appointment);

        $appointment->load(['patient', 'doctor.user', 'doctor.department', 'invoice.items']);

        return ApiResponse::success(new AppointmentResource($appointment));
    }

    public function cancel(CancelAppointmentRequest $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('cancel', $appointment);

        /** @var User $actor */
        $actor = $request->user();
        /** @var string $reason */
        $reason = $request->validated('reason');
        /** @var string|null $side */
        $side = $request->validated('cancelled_by_side');
        /** @var string|null $overrideReason */
        $overrideReason = $request->validated('override_reason');

        $cancelled = $this->lifecycleService->cancel($appointment, $actor, $reason, $side, $overrideReason);

        return ApiResponse::success(new AppointmentResource($cancelled));
    }

    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('reschedule', $appointment);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{doctor_id?: int|null, appointment_date: string, start_time: string, reason: string, override_reason?: string|null} $validated */
        $validated = $request->validated();

        $rescheduled = $this->lifecycleService->reschedule($appointment, $actor, $validated);

        return ApiResponse::created(new AppointmentResource($rescheduled));
    }

    public function checkIn(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('checkIn', $appointment);

        /** @var User $actor */
        $actor = $request->user();

        $checkedIn = $this->checkInService->checkIn($appointment, $actor);

        return ApiResponse::success(new AppointmentResource($checkedIn));
    }

    public function noShow(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('markNoShow', $appointment);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var string|null $notes */
        $notes = $validated['notes'] ?? null;

        $marked = $this->checkInService->markNoShow($appointment, $notes);

        return ApiResponse::success(new AppointmentResource($marked));
    }
}
