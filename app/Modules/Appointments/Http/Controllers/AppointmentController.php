<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Http\Controllers;

use App\Modules\Appointments\Http\Requests\StoreAppointmentRequest;
use App\Modules\Appointments\Http\Resources\AppointmentResource;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentBookingService;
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
}
