<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Admissions\Http\Requests\DischargeAdmissionRequest;
use App\Modules\Admissions\Http\Requests\StoreAdmissionRequest;
use App\Modules\Admissions\Http\Requests\TransferBedRequest;
use App\Modules\Admissions\Http\Requests\UpdateAdmissionRequest;
use App\Modules\Admissions\Http\Resources\AdmissionResource;
use App\Modules\Admissions\Models\Admission;
use App\Modules\Admissions\Services\AdmissionService;
use App\Modules\Admissions\Services\DischargeService;
use App\Modules\Auth\Models\User;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdmissionController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly AdmissionService $admissionService,
        private readonly DischargeService $dischargeService,
        private readonly CareRelationshipService $careRelationshipService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Admission::class);

        /** @var User $actor */
        $actor = $request->user();
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $query = Admission::query()->with(['patient', 'admittingDoctor.department', 'department', 'ward', 'bed', 'transfers']);

        if (! $actor->hasRole('admin') && ! $actor->hasRole('receptionist') && ! $actor->hasRole('nurse')) {
            if ($actor->hasRole('doctor')) {
                $query->whereHas('admittingDoctor', fn (Builder $d) => $d->where('user_id', $actor->id));
            } elseif ($actor->hasRole('patient')) {
                $query->whereHas('patient', fn (Builder $p) => $p->where('user_id', $actor->id));
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $query->when($request->filled('status'), fn (Builder $q) => $q->where('status', (string) $request->input('status')))
            ->when($request->filled('ward_id'), fn (Builder $q) => $q->where('ward_id', (int) $request->input('ward_id')))
            ->when($request->filled('patient_id'), fn (Builder $q) => $q->where('patient_id', (int) $request->input('patient_id')));

        $paginator = $query->orderByDesc('admitted_at')->paginate($perPage);

        return ApiResponse::paginated($paginator, AdmissionResource::class);
    }

    public function store(StoreAdmissionRequest $request): JsonResponse
    {
        $this->authorize('create', Admission::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $admission = $this->admissionService->admit($actor, $validated);

        return ApiResponse::created(new AdmissionResource($admission));
    }

    public function show(Request $request, Admission $admission): JsonResponse
    {
        $this->authorize('view', $admission);

        /** @var User $actor */
        $actor = $request->user();

        $this->careRelationshipService->logClinicalView(
            $actor,
            'admission.viewed',
            Admission::class,
            $admission->id,
            $admission->patient_id,
            $request
        );

        return ApiResponse::success(new AdmissionResource($admission));
    }

    public function update(UpdateAdmissionRequest $request, Admission $admission): JsonResponse
    {
        $this->authorize('update', $admission);

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $updated = $this->admissionService->update($admission, $validated);

        return ApiResponse::success(new AdmissionResource($updated));
    }

    public function transfer(TransferBedRequest $request, Admission $admission): JsonResponse
    {
        $this->authorize('update', $admission);

        /** @var User $actor */
        $actor = $request->user();
        $toBedId = (int) $request->validated('to_bed_id');
        /** @var string $reason */
        $reason = $request->validated('reason');

        $updated = $this->admissionService->transfer($admission, $actor, $toBedId, $reason);

        return ApiResponse::success(new AdmissionResource($updated));
    }

    public function discharge(DischargeAdmissionRequest $request, Admission $admission): JsonResponse
    {
        $this->authorize('discharge', $admission);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{discharge_diagnosis: string, discharge_condition: string, discharge_summary: string, discharge_instructions?: string|null, discharged_at?: string|null, override_clearance?: bool, clearance_override_reason?: string|null} $validated */
        $validated = $request->validated();

        $discharged = $this->dischargeService->discharge($admission, $actor, $validated);

        return ApiResponse::success(new AdmissionResource($discharged));
    }
}
