<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Controllers;

use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Http\Requests\PatientTimelineRequest;
use App\Modules\Consultations\Http\Resources\PatientTimelineItemResource;
use App\Modules\Consultations\Services\PatientTimelineService;
use App\Modules\Patients\Models\Patient;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

class PatientTimelineController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PatientTimelineService $timelineService,
        private readonly CareRelationshipService $careRelationshipService,
    ) {}

    public function index(PatientTimelineRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('viewTimeline', $patient);

        /** @var User $actor */
        $actor = $request->user();

        $this->careRelationshipService->logClinicalView(
            $actor,
            'patient_timeline.viewed',
            Patient::class,
            $patient->id,
            $patient->id,
            $request
        );

        /** @var string|null $type */
        $type = $request->validated('type');
        $page = (int) ($request->validated('page') ?? 1);
        $perPage = (int) ($request->validated('per_page') ?? 15);

        $paginator = $this->timelineService->paginateForPatient($patient, $type, $page, $perPage);

        return ApiResponse::paginated($paginator, PatientTimelineItemResource::class);
    }
}
