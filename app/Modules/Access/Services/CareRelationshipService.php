<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Events\BreakGlassAccessed;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Doctors\Models\Doctor;
use App\Shared\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CareRelationshipService
{
    public const BREAK_GLASS_HEADER = 'X-Access-Reason';

    public const MIN_REASON_LENGTH = 10;

    /**
     * AR-02: Verify whether a doctor user has an established care relationship
     * with the given patient (via appointment, consultation, or admission).
     */
    public function hasCareRelationship(User $user, int $patientId): bool
    {
        /** @var Doctor|null $doctor */
        $doctor = Doctor::where('user_id', $user->id)->first();
        if ($doctor === null) {
            return false;
        }

        $hasAppointment = Appointment::where('doctor_id', $doctor->id)
            ->where('patient_id', $patientId)
            ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_EXPIRED])
            ->exists();

        if ($hasAppointment) {
            return true;
        }

        $hasConsultation = Consultation::where('doctor_id', $doctor->id)
            ->where('patient_id', $patientId)
            ->exists();

        if ($hasConsultation) {
            return true;
        }

        // Forward-compatible check for Phase 7 admissions table
        if (Schema::hasTable('admissions')) {
            return DB::table('admissions')
                ->where('admitting_doctor_id', $doctor->id)
                ->where('patient_id', $patientId)
                ->exists();
        }

        return false;
    }

    /**
     * AR-03: Check if the request carries a valid emergency X-Access-Reason header.
     */
    public function extractBreakGlassReason(?Request $request = null): ?string
    {
        $req = $request ?? request();
        $raw = $req->header(self::BREAK_GLASS_HEADER);
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return mb_strlen($trimmed) >= self::MIN_REASON_LENGTH ? $trimmed : null;
    }

    /**
     * Evaluate AR-02 care relationship OR AR-03 break-glass header for a doctor viewing a patient resource.
     */
    public function canDoctorAccessPatient(User $user, int $patientId, ?Request $request = null): bool
    {
        if ($this->hasCareRelationship($user, $patientId)) {
            return true;
        }

        return $this->extractBreakGlassReason($request) !== null;
    }

    /**
     * Record a read-access audit entry (and flag + dispatch BreakGlassAccessed if accessed via AR-03).
     */
    public function logClinicalView(
        User $actor,
        string $action,
        string $auditableType,
        int $auditableId,
        int $patientId,
        ?Request $request = null
    ): void {
        $req = $request ?? request();
        $isBreakGlass = false;
        $reason = null;

        if ($actor->hasRole('doctor') && ! $actor->hasRole('admin') && ! $this->hasCareRelationship($actor, $patientId)) {
            $reason = $this->extractBreakGlassReason($req);
            if ($reason !== null) {
                $isBreakGlass = true;
            }
        }

        AuditLog::create([
            'user_id' => $actor->id,
            'event' => $isBreakGlass ? "{$action}.break_glass" : $action,
            'is_break_glass' => $isBreakGlass,
            'access_reason' => $reason,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => null,
            'new_values' => [
                'patient_id' => $patientId,
                'break_glass' => $isBreakGlass,
                'reason' => $reason,
            ],
            'ip_address' => $req->ip(),
            'user_agent' => $req->userAgent(),
        ]);

        if ($isBreakGlass) {
            BreakGlassAccessed::dispatch($actor, $patientId, $auditableType, $auditableId, $reason);
        }
    }
}
