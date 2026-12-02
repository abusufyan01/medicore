<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Events\PrescriptionCancelled;
use App\Modules\Consultations\Events\PrescriptionIssued;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\Medicine;
use App\Modules\Consultations\Models\Prescription;
use App\Modules\Consultations\Models\PrescriptionItem;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PrescriptionService
{
    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    /**
     * Issue a prescription from an in_progress consultation with allergy checks (BR-CON-05, 06, 07).
     *
     * @param  array{
     *   notes?: string|null,
     *   override_allergy_warning?: bool,
     *   allergy_override_reason?: string|null,
     *   items: list<array{
     *     medicine_id: int,
     *     dosage: string,
     *     frequency: string,
     *     duration_days: int,
     *     quantity: int,
     *     route?: string|null,
     *     instructions?: string|null
     *   }>
     * }  $data
     */
    public function issue(Consultation $consultation, array $data): Prescription
    {
        $prescription = DB::transaction(function () use ($consultation, $data): Prescription {
            /** @var Consultation $lockedConsultation */
            $lockedConsultation = Consultation::with(['patient', 'doctor'])
                ->whereKey($consultation->id)
                ->lockForUpdate()
                ->firstOrFail();

            // BR-CON-06: Prescriptions can only be issued while consultation is in_progress
            if ($lockedConsultation->isCompleted()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Cannot issue a prescription after the consultation has been completed.'
                );
            }

            $medicineIds = collect($data['items'])->pluck('medicine_id')->map(fn ($id) => (int) $id)->unique()->all();
            /** @var Collection<int, Medicine> $medicines */
            $medicines = Medicine::whereIn('id', $medicineIds)->get()->keyBy('id');

            foreach ($medicineIds as $medId) {
                $med = $medicines->get($medId);
                if ($med === null || ! $med->is_active) {
                    throw new DomainException(
                        ErrorCode::ValidationFailed,
                        'One or more selected medicines are inactive or unavailable.',
                        ['items' => ['Selected medicine must be active in the hospital catalogue.']]
                    );
                }
            }

            // BR-CON-07: Check prescribed medicines against patient's recorded allergies
            $warnings = $this->detectAllergyConflicts($lockedConsultation->patient->allergies, $medicines);
            $override = (bool) ($data['override_allergy_warning'] ?? false);
            $overrideReason = isset($data['allergy_override_reason']) ? trim((string) $data['allergy_override_reason']) : '';

            if ($warnings !== [] && (! $override || $overrideReason === '')) {
                $warningMessages = array_map(
                    fn (array $w): string => "Patient is allergic to {$w['allergen']} (conflicts with {$w['medicine_name']}).",
                    $warnings
                );

                throw new DomainException(
                    ErrorCode::ValidationFailed,
                    'Allergy conflict detected between prescribed medicine(s) and patient allergy profile (BR-CON-07). Set override_allergy_warning=true with allergy_override_reason to proceed.',
                    [
                        'allergy_warnings' => $warningMessages,
                        'allergy_override_reason' => ['Clinical override reason is required when prescribing despite a documented allergy conflict.'],
                    ]
                );
            }

            $prescription = Prescription::create([
                'prescription_number' => $this->sequenceGenerator->next('prescription'),
                'consultation_id' => $lockedConsultation->id,
                'patient_id' => $lockedConsultation->patient_id,
                'doctor_id' => $lockedConsultation->doctor_id,
                'status' => Prescription::STATUS_ISSUED,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'allergy_warnings' => $warnings !== [] ? $warnings : null,
                'allergy_override_reason' => $warnings !== [] ? $overrideReason : null,
                'issued_at' => now(),
            ]);

            foreach ($data['items'] as $row) {
                /** @var Medicine $medicine */
                $medicine = $medicines->get((int) $row['medicine_id']);

                PrescriptionItem::create([
                    'prescription_id' => $prescription->id,
                    'medicine_id' => $medicine->id,
                    'medicine_name_snapshot' => "{$medicine->name} ({$medicine->strength} {$medicine->dosage_form})",
                    'dosage' => trim($row['dosage']),
                    'frequency' => trim($row['frequency']),
                    'duration_days' => (int) $row['duration_days'],
                    'quantity' => (int) $row['quantity'],
                    'route' => isset($row['route']) && trim((string) $row['route']) !== '' ? trim((string) $row['route']) : $medicine->default_route,
                    'instructions' => isset($row['instructions']) && trim((string) $row['instructions']) !== ''
                        ? trim((string) $row['instructions'])
                        : $medicine->default_instructions,
                ]);
            }

            return $prescription->load(['patient', 'doctor.user', 'doctor.department', 'consultation', 'items.medicine']);
        });

        PrescriptionIssued::dispatch($prescription);

        return $prescription;
    }

    public function cancel(Prescription $prescription, User $actor, string $reason): Prescription
    {
        $cancelled = DB::transaction(function () use ($prescription, $actor, $reason): Prescription {
            /** @var Prescription $locked */
            $locked = Prescription::whereKey($prescription->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Prescription::STATUS_ISSUED) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Only issued prescriptions can be cancelled (current status: {$locked->status})."
                );
            }

            $locked->status = Prescription::STATUS_CANCELLED;
            $locked->cancelled_at = now();
            $locked->cancelled_by = $actor->id;
            $locked->cancellation_reason = trim($reason);
            $locked->save();

            return $locked->fresh(['patient', 'doctor.user', 'doctor.department', 'consultation', 'items.medicine']) ?? $locked;
        });

        PrescriptionCancelled::dispatch($cancelled);

        return $cancelled;
    }

    /**
     * Match patient allergies against medicine name, generic_name, and drug_class (BR-CON-07).
     *
     * @param  array<int, string>|string|null  $patientAllergies
     * @param  Collection<int, Medicine>  $medicines
     * @return list<array{medicine_id: int, medicine_name: string, allergen: string}>
     */
    private function detectAllergyConflicts(array|string|null $patientAllergies, Collection $medicines): array
    {
        if ($patientAllergies === null || $patientAllergies === '' || $patientAllergies === []) {
            return [];
        }

        $allergyTerms = is_array($patientAllergies)
            ? $patientAllergies
            : (preg_split('/[,;\n]+/', $patientAllergies) ?: []);

        $normalizedAllergies = array_values(array_filter(array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            $allergyTerms
        )));

        if ($normalizedAllergies === []) {
            return [];
        }

        $conflicts = [];

        foreach ($medicines as $medicine) {
            $haystack = strtolower(implode(' ', array_filter([
                $medicine->name,
                $medicine->generic_name,
                $medicine->drug_class,
            ])));

            foreach ($normalizedAllergies as $allergen) {
                if (str_contains($haystack, $allergen)) {
                    $conflicts[] = [
                        'medicine_id' => $medicine->id,
                        'medicine_name' => $medicine->name,
                        'allergen' => $allergen,
                    ];
                }
            }
        }

        return $conflicts;
    }
}
