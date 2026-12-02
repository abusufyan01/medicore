<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Controllers;

use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Http\Requests\StartConsultationRequest;
use App\Modules\Consultations\Http\Requests\StoreConsultationAddendumRequest;
use App\Modules\Consultations\Http\Requests\UpdateConsultationRequest;
use App\Modules\Consultations\Http\Resources\ConsultationAddendumResource;
use App\Modules\Consultations\Http\Resources\ConsultationResource;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Services\ConsultationService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConsultationController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ConsultationService $consultationService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Consultation::class);

        /** @var User $actor */
        $actor = $request->user();
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $query = Consultation::query()->with(['patient', 'doctor.department', 'appointment', 'vital', 'consultationDiagnoses.diagnosis', 'addenda.author']);

        if (! $actor->hasRole('admin')) {
            if ($actor->hasRole('doctor')) {
                $query->whereHas('doctor', fn (Builder $d) => $d->where('user_id', $actor->id));
            } elseif ($actor->hasRole('patient')) {
                $query->whereHas('patient', fn (Builder $p) => $p->where('user_id', $actor->id));
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $query->when($request->filled('patient_id'), fn (Builder $q) => $q->where('patient_id', (int) $request->input('patient_id')))
            ->when($request->filled('doctor_id'), fn (Builder $q) => $q->where('doctor_id', (int) $request->input('doctor_id')))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', (string) $request->input('status')));

        $paginator = $query->orderByDesc('started_at')->paginate($perPage);

        return ApiResponse::paginated($paginator, ConsultationResource::class);
    }

    public function store(StartConsultationRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var Appointment $appointment */
        $appointment = Appointment::with('doctor')->findOrFail((int) $request->validated('appointment_id'));

        $this->authorize('startFromAppointment', [Consultation::class, $appointment]);

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $consultation = $this->consultationService->start($appointment, $actor, $validated);

        return ApiResponse::created(new ConsultationResource($consultation));
    }

    public function show(Request $request, Consultation $consultation): JsonResponse
    {
        $this->authorize('view', $consultation);

        /** @var User $actor */
        $actor = $request->user();
        app(CareRelationshipService::class)->logClinicalView(
            $actor,
            'consultation.viewed',
            Consultation::class,
            $consultation->id,
            $consultation->patient_id,
            $request
        );

        return ApiResponse::success(new ConsultationResource($consultation));
    }

    public function update(UpdateConsultationRequest $request, Consultation $consultation): JsonResponse
    {
        $this->authorize('modify', $consultation);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $updated = $this->consultationService->update($consultation, $actor, $validated);

        return ApiResponse::success(new ConsultationResource($updated));
    }

    public function complete(Consultation $consultation): JsonResponse
    {
        $this->authorize('modify', $consultation);

        $completed = $this->consultationService->complete($consultation);

        return ApiResponse::success(new ConsultationResource($completed));
    }

    public function storeAddendum(StoreConsultationAddendumRequest $request, Consultation $consultation): JsonResponse
    {
        $this->authorize('modify', $consultation);

        /** @var User $actor */
        $actor = $request->user();
        /** @var string $content */
        $content = $request->validated('content');

        $addendum = $this->consultationService->addAddendum($consultation, $actor, $content);

        return ApiResponse::created(new ConsultationAddendumResource($addendum));
    }
}
