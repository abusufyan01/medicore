<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Admissions\Models\Admission;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\Ward;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Consultations\Models\Medicine;
use App\Modules\Consultations\Models\Prescription;
use App\Modules\Consultations\Models\PrescriptionItem;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Patients\Models\Patient;
use App\Modules\Reports\Models\ReportExport;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeSecUser(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('attaches security response headers and throttles repeated login brute-force attempts', function () {
    $this->seed(DatabaseSeeder::class);

    $res = $this->getJson('/api/v1/health');
    $res->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

    // Brute-force login throttle (limit 5/min -> 6th attempt returns 429)
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'victim@medicore.test',
            'password' => 'WrongPassword123!',
        ])->assertStatus(401);
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => 'victim@medicore.test',
        'password' => 'WrongPassword123!',
    ])->assertStatus(429);
});

it('blocks cross-user IDOR attempts across every patient, clinical, billing, admission, notification, and export resource', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $patientUserA = makeSecUser('patient');
    $patientUserB = makeSecUser('patient');
    $unrelatedDoctorUser = makeSecUser('doctor');
    $accountant = makeSecUser('accountant');

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();
    $doctorUserA = makeSecUser('doctor');
    $doctorA = Doctor::create([
        'doctor_number' => 'D-2026-011001',
        'user_id' => $doctorUserA->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Usman Tariq',
        'license_number' => 'PMC-11101',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    Doctor::create([
        'doctor_number' => 'D-2026-011002',
        'user_id' => $unrelatedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Ayesha Siddiqui',
        'license_number' => 'PMC-11102',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    $patientA = Patient::create([
        'patient_number' => 'P-2026-110001',
        'user_id' => $patientUserA->id,
        'name' => 'Patient Alpha',
        'phone' => '03001000001',
        'date_of_birth' => '1990-01-01',
        'gender' => 'male',
        'is_active' => true,
    ]);

    Patient::create([
        'patient_number' => 'P-2026-110002',
        'user_id' => $patientUserB->id,
        'name' => 'Patient Beta',
        'phone' => '03001000002',
        'date_of_birth' => '1992-02-02',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $apt = Appointment::create([
        'appointment_number' => 'APT-2026-110001',
        'patient_id' => $patientA->id,
        'doctor_id' => $doctorA->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => now()->addDay()->format('Y-m-d'),
        'start_time' => '10:00:00',
        'end_time' => '10:30:00',
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '2000.00',
    ]);

    $consultation = Consultation::create([
        'consultation_number' => 'CON-2026-110001',
        'appointment_id' => $apt->id,
        'patient_id' => $patientA->id,
        'doctor_id' => $doctorA->id,
        'department_id' => $department->id,
        'status' => Consultation::STATUS_COMPLETED,
        'started_at' => now()->subHour(),
        'completed_at' => now(),
    ]);

    $med = Medicine::where('code', 'MED-PARA-500')->firstOrFail();
    $rx = Prescription::create([
        'prescription_number' => 'RX-2026-110001',
        'consultation_id' => $consultation->id,
        'patient_id' => $patientA->id,
        'doctor_id' => $doctorA->id,
        'status' => Prescription::STATUS_ISSUED,
        'issued_at' => now(),
    ]);
    PrescriptionItem::create([
        'prescription_id' => $rx->id,
        'medicine_id' => $med->id,
        'medicine_name_snapshot' => 'Panadol 500mg',
        'dosage' => '1 tab',
        'frequency' => 'BD',
        'duration_days' => 3,
        'quantity' => 6,
        'route' => 'oral',
    ]);

    $record = MedicalRecord::create([
        'record_number' => 'MR-2026-110001',
        'patient_id' => $patientA->id,
        'doctor_id' => $doctorA->id,
        'category' => 'note',
        'title' => 'Confidential Follow-up',
    ]);

    $ward = Ward::where('code', 'WARD-GEN-A')->firstOrFail();
    $bed = Bed::where('ward_id', $ward->id)->firstOrFail();
    $bed->update(['status' => Bed::STATUS_OCCUPIED]);

    $admission = Admission::create([
        'admission_number' => 'ADM-2026-110001',
        'patient_id' => $patientA->id,
        'admitting_doctor_id' => $doctorA->id,
        'department_id' => $department->id,
        'ward_id' => $ward->id,
        'bed_id' => $bed->id,
        'admitted_by' => $admin->id,
        'status' => Admission::STATUS_ADMITTED,
        'active_bed_key' => $bed->id,
        'active_patient_key' => $patientA->id,
        'admitted_at' => now(),
        'admission_reason' => 'Observation',
    ]);

    $invoice = Invoice::create([
        'invoice_number' => 'INV-2026-110001',
        'patient_id' => $patientA->id,
        'appointment_id' => $apt->id,
        'created_by' => $admin->id,
        'status' => Invoice::STATUS_ISSUED,
        'subtotal' => '2000.00',
        'discount_amount' => '0.00',
        'tax_amount' => '0.00',
        'total_amount' => '2000.00',
        'amount_paid' => '0.00',
        'balance_due' => '2000.00',
        'issued_at' => now(),
    ]);

    $notifA = Notification::create([
        'user_id' => $patientUserA->id,
        'event_key' => 'appointment.booked',
        'channel' => 'email',
        'recipient_email' => $patientUserA->email,
        'subject' => 'Private Notification',
        'body' => 'Private content',
        'status' => Notification::STATUS_SENT,
    ]);

    $exportAdmin = ReportExport::create([
        'export_number' => 'EXP-RPT-2026-110001',
        'user_id' => $admin->id,
        'report_type' => 'financial',
        'filters' => [],
        'status' => ReportExport::STATUS_QUEUED,
        'disk' => 'local',
    ]);

    // Patient B attempts IDOR across all of Patient A's resources -> every single one returns 403
    $this->actingAs($patientUserB)->getJson("/api/v1/patients/{$patientA->id}")->assertForbidden();
    $this->actingAs($patientUserB)->getJson("/api/v1/patients/{$patientA->id}/timeline")->assertForbidden();
    $this->actingAs($patientUserB)->getJson("/api/v1/appointments/{$apt->id}")->assertForbidden();
    $this->actingAs($patientUserB)->getJson("/api/v1/consultations/{$consultation->id}")->assertForbidden();
    $this->actingAs($patientUserB)->getJson("/api/v1/prescriptions/{$rx->id}")->assertForbidden();
    $this->actingAs($patientUserB)->getJson("/api/v1/medical-records/{$record->id}")->assertForbidden();
    $this->actingAs($patientUserB)->getJson("/api/v1/admissions/{$admission->id}")->assertForbidden();
    $this->actingAs($patientUserB)->getJson("/api/v1/invoices/{$invoice->id}")->assertForbidden();
    $this->actingAs($patientUserB)->postJson("/api/v1/notifications/{$notifA->id}/read")->assertForbidden();

    // Accountant cannot access Admin's private report export or clinical records -> 403
    $this->actingAs($accountant)->getJson("/api/v1/reports/exports/{$exportAdmin->id}")->assertForbidden();
    $this->actingAs($accountant)->getJson("/api/v1/medical-records/{$record->id}")->assertForbidden();

    // Unrelated doctor without X-Access-Reason cannot read Patient A's records -> 403
    $this->actingAs($unrelatedDoctorUser)->getJson("/api/v1/consultations/{$consultation->id}")->assertForbidden();
    $this->actingAs($unrelatedDoctorUser)->getJson("/api/v1/admissions/{$admission->id}")->assertForbidden();
});
