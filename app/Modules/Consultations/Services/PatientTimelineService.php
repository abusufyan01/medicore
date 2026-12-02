<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Services;

use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\ConsultationDiagnosis;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Consultations\Models\Prescription;
use App\Modules\Patients\Models\Patient;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PatientTimelineService
{
    /**
     * Merge consultations, diagnoses, prescriptions, and medical records for a patient,
     * sorted newest first, with optional type filtering and pagination.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateForPatient(Patient $patient, ?string $type = null, int $page = 1, int $perPage = 15): LengthAwarePaginator
    {
        $page = max(1, $page);
        $perPage = min(max(1, $perPage), 100);

        /** @var Collection<int, array<string, mixed>> $entries */
        $entries = collect();

        if ($type === null || $type === '' || $type === 'consultation') {
            $consultations = Consultation::query()
                ->with(['doctor.department'])
                ->where('patient_id', $patient->id)
                ->get();

            foreach ($consultations as $consultation) {
                $occurredAt = $consultation->completed_at ?? $consultation->started_at;
                $entries->push([
                    'id' => "consultation-{$consultation->id}",
                    'type' => 'consultation',
                    'source_id' => $consultation->id,
                    'reference_number' => $consultation->consultation_number,
                    'title' => "Consultation ({$consultation->status})",
                    'summary' => $consultation->symptoms ?? $consultation->treatment_plan,
                    'status' => $consultation->status,
                    'doctor' => [
                        'id' => $consultation->doctor->id,
                        'name' => $consultation->doctor->name,
                        'department' => $consultation->doctor->department?->name,
                    ],
                    'details' => [
                        'symptoms' => $consultation->symptoms,
                        'examination_notes' => $consultation->examination_notes,
                        'treatment_plan' => $consultation->treatment_plan,
                        'follow_up_date' => $consultation->follow_up_date?->format('Y-m-d'),
                    ],
                    'occurred_at' => $occurredAt->toIso8601String(),
                    '_sort_ts' => $occurredAt->getTimestamp(),
                ]);
            }
        }

        if ($type === null || $type === '' || $type === 'diagnosis') {
            $diagnoses = ConsultationDiagnosis::query()
                ->with(['diagnosis', 'consultation.doctor.department'])
                ->whereHas('consultation', fn ($q) => $q->where('patient_id', $patient->id))
                ->get();

            foreach ($diagnoses as $cd) {
                $occurredAt = $cd->created_at ?? $cd->consultation->started_at;
                $entries->push([
                    'id' => "diagnosis-{$cd->id}",
                    'type' => 'diagnosis',
                    'source_id' => $cd->id,
                    'reference_number' => $cd->diagnosis->code,
                    'title' => "{$cd->diagnosis->code} — {$cd->diagnosis->name}",
                    'summary' => $cd->notes,
                    'status' => $cd->type,
                    'doctor' => [
                        'id' => $cd->consultation->doctor->id,
                        'name' => $cd->consultation->doctor->name,
                        'department' => $cd->consultation->doctor->department?->name,
                    ],
                    'details' => [
                        'consultation_id' => $cd->consultation_id,
                        'diagnosis_id' => $cd->diagnosis_id,
                        'code' => $cd->diagnosis->code,
                        'name' => $cd->diagnosis->name,
                        'diagnosis_type' => $cd->type,
                        'notes' => $cd->notes,
                    ],
                    'occurred_at' => $occurredAt->toIso8601String(),
                    '_sort_ts' => $occurredAt->getTimestamp(),
                ]);
            }
        }

        if ($type === null || $type === '' || $type === 'prescription') {
            $prescriptions = Prescription::query()
                ->with(['doctor.department', 'items'])
                ->where('patient_id', $patient->id)
                ->get();

            foreach ($prescriptions as $prescription) {
                $occurredAt = $prescription->issued_at;
                $medNames = $prescription->items->pluck('medicine_name_snapshot')->implode(', ');

                $entries->push([
                    'id' => "prescription-{$prescription->id}",
                    'type' => 'prescription',
                    'source_id' => $prescription->id,
                    'reference_number' => $prescription->prescription_number,
                    'title' => "Prescription ({$prescription->items->count()} item(s))",
                    'summary' => $medNames !== '' ? $medNames : $prescription->notes,
                    'status' => $prescription->status,
                    'doctor' => [
                        'id' => $prescription->doctor->id,
                        'name' => $prescription->doctor->name,
                        'department' => $prescription->doctor->department?->name,
                    ],
                    'details' => [
                        'consultation_id' => $prescription->consultation_id,
                        'notes' => $prescription->notes,
                        'items' => $prescription->items->map(fn ($item) => [
                            'medicine_name' => $item->medicine_name_snapshot,
                            'dosage' => $item->dosage,
                            'frequency' => $item->frequency,
                            'duration_days' => $item->duration_days,
                        ])->values()->all(),
                    ],
                    'occurred_at' => $occurredAt->toIso8601String(),
                    '_sort_ts' => $occurredAt->getTimestamp(),
                ]);
            }
        }

        if ($type === null || $type === '' || $type === 'medical_record') {
            $records = MedicalRecord::query()
                ->with(['doctor.department', 'attachments'])
                ->where('patient_id', $patient->id)
                ->get();

            foreach ($records as $record) {
                /** @var Carbon $occurredAt */
                $occurredAt = $record->recorded_date !== null
                    ? $record->recorded_date->copy()->setTimeFrom($record->created_at ?? now())
                    : ($record->created_at ?? now());

                $entries->push([
                    'id' => "medical_record-{$record->id}",
                    'type' => 'medical_record',
                    'source_id' => $record->id,
                    'reference_number' => $record->record_number,
                    'title' => '['.ucfirst(str_replace('_', ' ', $record->category))."] {$record->title}",
                    'summary' => $record->description,
                    'status' => $record->severity ?? 'recorded',
                    'doctor' => [
                        'id' => $record->doctor->id,
                        'name' => $record->doctor->name,
                        'department' => $record->doctor->department?->name,
                    ],
                    'details' => [
                        'category' => $record->category,
                        'severity' => $record->severity,
                        'recorded_date' => $record->recorded_date?->format('Y-m-d'),
                        'attachments_count' => $record->attachments->count(),
                    ],
                    'occurred_at' => $occurredAt->toIso8601String(),
                    '_sort_ts' => $occurredAt->getTimestamp(),
                ]);
            }
        }

        // Sort newest first (_sort_ts DESC, then source_id DESC)
        $sorted = $entries
            ->sort(function (array $a, array $b): int {
                if ($a['_sort_ts'] !== $b['_sort_ts']) {
                    return $b['_sort_ts'] <=> $a['_sort_ts'];
                }

                return $b['source_id'] <=> $a['source_id'];
            })
            ->map(function (array $item): array {
                unset($item['_sort_ts']);

                return $item;
            })
            ->values();

        $total = $sorted->count();
        $slice = $sorted->slice(($page - 1) * $perPage, $perPage)->values();

        return new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }
}
