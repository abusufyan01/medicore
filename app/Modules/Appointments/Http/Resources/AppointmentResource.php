<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Http\Resources;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Appointment
 */
class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['patient', 'doctor.user', 'doctor.department']);

        return [
            'id' => $this->id,
            'appointment_number' => $this->appointment_number,
            'patient_id' => $this->patient_id,
            'patient' => [
                'id' => $this->patient->id,
                'patient_number' => $this->patient->patient_number,
                'name' => $this->patient->name,
                'phone' => $this->patient->phone,
            ],
            'doctor_id' => $this->doctor_id,
            'doctor' => [
                'id' => $this->doctor->id,
                'name' => $this->doctor->user->name,
                'license_number' => $this->doctor->license_number,
                'department' => $this->doctor->department?->name,
            ],
            'department_id' => $this->department_id,
            'invoice_id' => $this->invoice_id,
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice !== null ? (new InvoiceResource($this->invoice))->resolve($request) : null),
            'appointment_date' => $this->appointment_date->format('Y-m-d'),
            'start_time' => substr($this->start_time, 0, 5),
            'end_time' => substr($this->end_time, 0, 5),
            'type' => $this->type,
            'status' => $this->status,
            'consultation_fee_snapshot' => $this->consultation_fee_snapshot,
            'hold_expires_at' => $this->hold_expires_at?->toIso8601String(),
            'reason' => $this->reason,
            'notes' => $this->notes,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'rescheduled_from_id' => $this->rescheduled_from_id, 'cancelled_by_side' => $this->cancelled_by_side, 'override_reason' => $this->override_reason, 'refund_amount' => $this->refund_amount,
            'token_number' => $this->token_number, 'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'no_show_at' => $this->no_show_at?->toIso8601String(),
        ];
    }
}
