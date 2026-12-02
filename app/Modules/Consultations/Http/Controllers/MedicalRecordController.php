<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Controllers;

use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Http\Requests\StoreMedicalRecordAttachmentRequest;
use App\Modules\Consultations\Http\Requests\StoreMedicalRecordRequest;
use App\Modules\Consultations\Http\Requests\UpdateMedicalRecordRequest;
use App\Modules\Consultations\Http\Resources\MedicalRecordAttachmentResource;
use App\Modules\Consultations\Http\Resources\MedicalRecordResource;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Consultations\Models\MedicalRecordAttachment;
use App\Modules\Consultations\Services\MedicalRecordService;
use App\Modules\Doctors\Models\Doctor;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MedicalRecordController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly MedicalRecordService $recordService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MedicalRecord::class);

        /** @var User $actor */
        $actor = $request->user();
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $query = MedicalRecord::query()->with(['patient', 'doctor.department', 'attachments']);

        if (! $actor->hasRole('admin')) {
            if ($actor->hasRole('patient')) {
                $query->whereHas('patient', fn (Builder $p) => $p->where('user_id', $actor->id));
            } elseif ($actor->hasRole('doctor')) {
                $doctor = Doctor::where('user_id', $actor->id)->first();
                if ($doctor === null) {
                    $query->whereRaw('1 = 0');
                } else {
                    $assignedPatientIds = Appointment::where('doctor_id', $doctor->id)
                        ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_EXPIRED])
                        ->pluck('patient_id')
                        ->merge(Consultation::where('doctor_id', $doctor->id)->pluck('patient_id'))
                        ->unique()
                        ->all();

                    $query->whereIn('patient_id', $assignedPatientIds === [] ? [-1] : $assignedPatientIds);
                }
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $query->when($request->filled('patient_id'), fn (Builder $q) => $q->where('patient_id', (int) $request->input('patient_id')))
            ->when($request->filled('category'), fn (Builder $q) => $q->where('category', (string) $request->input('category')));

        $paginator = $query->orderByDesc('recorded_date')->orderByDesc('id')->paginate($perPage);

        return ApiResponse::paginated($paginator, MedicalRecordResource::class);
    }

    public function store(StoreMedicalRecordRequest $request): JsonResponse
    {
        $patientId = (int) $request->validated('patient_id');
        $this->authorize('createForPatient', [MedicalRecord::class, $patientId]);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /** @var list<UploadedFile> $files */
        $files = $request->hasFile('attachments')
            ? array_values(array_filter((array) $request->file('attachments'), fn ($f) => $f instanceof UploadedFile))
            : [];

        $record = $this->recordService->create($actor, $validated, $files);

        return ApiResponse::created(new MedicalRecordResource($record));
    }

    public function show(Request $request, MedicalRecord $medicalRecord): JsonResponse
    {
        $this->authorize('view', $medicalRecord);

        /** @var User $actor */
        $actor = $request->user();
        app(CareRelationshipService::class)->logClinicalView(
            $actor,
            'medical_record.viewed',
            MedicalRecord::class,
            $medicalRecord->id,
            $medicalRecord->patient_id,
            $request
        );

        return ApiResponse::success(new MedicalRecordResource($medicalRecord));
    }

    public function update(UpdateMedicalRecordRequest $request, MedicalRecord $medicalRecord): JsonResponse
    {
        $this->authorize('update', $medicalRecord);

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $updated = $this->recordService->update($medicalRecord, $validated);

        return ApiResponse::success(new MedicalRecordResource($updated));
    }

    public function storeAttachment(StoreMedicalRecordAttachmentRequest $request, MedicalRecord $medicalRecord): JsonResponse
    {
        $this->authorize('update', $medicalRecord);

        /** @var User $actor */
        $actor = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $attachment = $this->recordService->storeAttachment($medicalRecord, $actor, $file);

        return ApiResponse::created(new MedicalRecordAttachmentResource($attachment));
    }

    public function downloadAttachment(Request $request, MedicalRecord $medicalRecord, MedicalRecordAttachment $attachment): StreamedResponse
    {
        $this->authorize('view', $medicalRecord);

        if ($attachment->medical_record_id !== $medicalRecord->id) {
            throw new DomainException(
                ErrorCode::NotFound,
                'Attachment does not belong to this medical record.'
            );
        }

        /** @var User $actor */
        $actor = $request->user();
        app(CareRelationshipService::class)->logClinicalView(
            $actor,
            'medical_record.attachment_downloaded',
            MedicalRecordAttachment::class,
            $attachment->id,
            $medicalRecord->patient_id,
            $request
        );

        return $this->recordService->downloadAttachment($attachment);
    }
}
