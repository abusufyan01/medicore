<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Controllers;

use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Http\Requests\CancelPrescriptionRequest;
use App\Modules\Consultations\Http\Requests\StorePrescriptionRequest;
use App\Modules\Consultations\Http\Resources\PrescriptionResource;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\Prescription;
use App\Modules\Consultations\Services\PrescriptionPdfService;
use App\Modules\Consultations\Services\PrescriptionService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PrescriptionController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PrescriptionService $prescriptionService,
        private readonly PrescriptionPdfService $pdfService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Prescription::class);

        /** @var User $actor */
        $actor = $request->user();
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $query = Prescription::query()->with(['patient', 'doctor.department', 'items']);

        if (! $actor->hasRole('admin') && ! $actor->hasRole('pharmacist')) {
            if ($actor->hasRole('doctor')) {
                $query->whereHas('doctor', fn (Builder $d) => $d->where('user_id', $actor->id));
            } elseif ($actor->hasRole('patient')) {
                $query->whereHas('patient', fn (Builder $p) => $p->where('user_id', $actor->id));
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $query->when($request->filled('patient_id'), fn (Builder $q) => $q->where('patient_id', (int) $request->input('patient_id')))
            ->when($request->filled('consultation_id'), fn (Builder $q) => $q->where('consultation_id', (int) $request->input('consultation_id')))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', (string) $request->input('status')));

        $paginator = $query->orderByDesc('issued_at')->paginate($perPage);

        return ApiResponse::paginated($paginator, PrescriptionResource::class);
    }

    public function store(StorePrescriptionRequest $request): JsonResponse
    {
        /** @var Consultation $consultation */
        $consultation = Consultation::with('doctor')->findOrFail((int) $request->validated('consultation_id'));

        $this->authorize('createForConsultation', [Prescription::class, $consultation]);

        /** @var array{notes?: string|null, override_allergy_warning?: bool, allergy_override_reason?: string|null, items: list<array{medicine_id: int, dosage: string, frequency: string, duration_days: int, quantity: int, route?: string|null, instructions?: string|null}>} $validated */
        $validated = $request->validated();

        $prescription = $this->prescriptionService->issue($consultation, $validated);

        return ApiResponse::created(new PrescriptionResource($prescription));
    }

    public function show(Request $request, Prescription $prescription): JsonResponse
    {
        $this->authorize('view', $prescription);

        /** @var User $actor */
        $actor = $request->user();
        app(CareRelationshipService::class)->logClinicalView(
            $actor,
            'prescription.viewed',
            Prescription::class,
            $prescription->id,
            $prescription->patient_id,
            $request
        );

        return ApiResponse::success(new PrescriptionResource($prescription));
    }

    public function cancel(CancelPrescriptionRequest $request, Prescription $prescription): JsonResponse
    {
        $this->authorize('cancel', $prescription);

        /** @var User $actor */
        $actor = $request->user();
        /** @var string $reason */
        $reason = $request->validated('reason');

        $cancelled = $this->prescriptionService->cancel($prescription, $actor, $reason);

        return ApiResponse::success(new PrescriptionResource($cancelled));
    }

    public function pdf(Prescription $prescription): Response
    {
        $this->authorize('view', $prescription);

        return $this->pdfService->download($prescription);
    }
}
