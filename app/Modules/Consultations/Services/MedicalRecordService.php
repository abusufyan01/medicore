<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Consultations\Models\MedicalRecordAttachment;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Patients\Models\Patient;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MedicalRecordService
{
    public const PRIVATE_DISK = 'local';

    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    /**
     * Create a structured medical record (and sync allergy entries when category=allergy).
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $files
     */
    public function create(User $doctorUser, array $data, array $files = []): MedicalRecord
    {
        /** @var Doctor $doctor */
        $doctor = Doctor::where('user_id', $doctorUser->id)->firstOrFail();

        return DB::transaction(function () use ($doctor, $doctorUser, $data, $files): MedicalRecord {
            $patientId = (int) $data['patient_id'];
            $category = (string) $data['category'];
            $title = trim((string) $data['title']);
            $description = isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null;
            $severity = isset($data['severity']) && trim((string) $data['severity']) !== ''
                ? trim((string) $data['severity'])
                : null;

            $record = MedicalRecord::create([
                'record_number' => $this->sequenceGenerator->next('medical_record'),
                'patient_id' => $patientId,
                'doctor_id' => $doctor->id,
                'consultation_id' => isset($data['consultation_id']) ? (int) $data['consultation_id'] : null,
                'category' => $category,
                'title' => $title,
                'description' => $description,
                'recorded_date' => $data['recorded_date'] ?? now()->format('Y-m-d'),
                'severity' => $severity,
                'metadata' => isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : null,
            ]);

            if ($category === MedicalRecord::CATEGORY_ALLERGY) {
                $patient = Patient::find($patientId);
                if ($patient !== null && method_exists($patient, 'allergies')) {
                    $patient->allergies()->firstOrCreate(
                        ['allergen' => $title],
                        [
                            'severity' => in_array($severity, ['mild', 'moderate', 'severe'], true) ? $severity : 'moderate',
                            'reaction' => $description,
                        ]
                    );
                }
            }

            foreach ($files as $file) {
                $this->storeAttachment($record, $doctorUser, $file);
            }

            return $record->load(['patient', 'doctor.department', 'attachments']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(MedicalRecord $record, array $data): MedicalRecord
    {
        return DB::transaction(function () use ($record, $data): MedicalRecord {
            /** @var MedicalRecord $locked */
            $locked = MedicalRecord::whereKey($record->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('category', $data)) {
                $locked->category = (string) $data['category'];
            }
            if (array_key_exists('title', $data)) {
                $locked->title = trim((string) $data['title']);
            }
            if (array_key_exists('description', $data)) {
                $locked->description = is_string($data['description']) && trim($data['description']) !== ''
                    ? trim($data['description'])
                    : null;
            }
            if (array_key_exists('recorded_date', $data)) {
                $locked->recorded_date = $data['recorded_date'] !== null && $data['recorded_date'] !== ''
                    ? Carbon::parse((string) $data['recorded_date'])
                    : null;
            }
            if (array_key_exists('severity', $data)) {
                $locked->severity = is_string($data['severity']) && trim($data['severity']) !== ''
                    ? trim($data['severity'])
                    : null;
            }
            if (array_key_exists('metadata', $data)) {
                $locked->metadata = is_array($data['metadata']) ? $data['metadata'] : null;
            }

            $locked->save();

            return $locked->fresh(['patient', 'doctor.department', 'attachments']) ?? $locked;
        });
    }

    /**
     * Save attachment onto private disk with a random UUID filename (never user-controlled path).
     */
    public function storeAttachment(MedicalRecord $record, User $uploader, UploadedFile $file): MedicalRecordAttachment
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $randomName = Str::uuid()->toString().'.'.$extension;
        $directory = "medical-records/{$record->patient_id}";

        $storedPath = $file->storeAs($directory, $randomName, self::PRIVATE_DISK);
        if (! is_string($storedPath) || $storedPath === '') {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                'Failed to store medical record attachment on private storage.'
            );
        }

        return MedicalRecordAttachment::create([
            'medical_record_id' => $record->id,
            'uploaded_by' => $uploader->id,
            'disk' => self::PRIVATE_DISK,
            'storage_path' => $storedPath,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => (string) ($file->getMimeType() ?? $file->getClientMimeType()),
            'size_bytes' => (int) $file->getSize(),
        ]);
    }

    public function downloadAttachment(MedicalRecordAttachment $attachment): StreamedResponse
    {
        if (! Storage::disk($attachment->disk)->exists($attachment->storage_path)) {
            throw new DomainException(
                ErrorCode::NotFound,
                'Attachment file could not be located on private storage.'
            );
        }

        return Storage::disk($attachment->disk)->download(
            $attachment->storage_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type]
        );
    }
}
