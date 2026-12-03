<?php

declare(strict_types=1);

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Notifications\Contracts\SmsSenderInterface;
use App\Modules\Notifications\Drivers\NullSmsSender;
use App\Modules\Notifications\Jobs\SendAppointmentRemindersJob;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('sends 24-hour reminders exactly once per eligible appointment via email and NullSmsSender and registers hourly schedule', function () {
    $this->seed(DatabaseSeeder::class);
    Mail::fake();

    expect(app(SmsSenderInterface::class))->toBeInstanceOf(NullSmsSender::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctorUser = User::factory()->create();
    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-009101',
        'user_id' => $doctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Haris Butt',
        'license_number' => 'PMC-91001',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    $patient1 = Patient::create([
        'patient_number' => 'P-2026-091001',
        'name' => 'Bilal Raza',
        'email' => 'bilal.reminder@example.com',
        'phone' => '03005556677',
        'date_of_birth' => '1990-05-15',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $patient2 = Patient::create([
        'patient_number' => 'P-2026-091002',
        'name' => 'Sana Tariq',
        'email' => 'sana.future@example.com',
        'phone' => '03005556688',
        'date_of_birth' => '1994-09-10',
        'gender' => 'female',
        'is_active' => true,
    ]);

    // 1. Eligible appointment: 12 hours from now (within 24h window)
    $upcomingStart = now()->addHours(12);
    $eligibleApt = Appointment::create([
        'appointment_number' => 'APT-2026-091001',
        'patient_id' => $patient1->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => $upcomingStart->format('Y-m-d'),
        'start_time' => $upcomingStart->format('H:i:s'),
        'end_time' => $upcomingStart->copy()->addMinutes(30)->format('H:i:s'),
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '2000.00',
    ]);

    // 2. Ineligible appointment: 30 hours from now (outside 24h window)
    $farStart = now()->addHours(30);
    $farApt = Appointment::create([
        'appointment_number' => 'APT-2026-091002',
        'patient_id' => $patient2->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => $farStart->format('Y-m-d'),
        'start_time' => $farStart->format('H:i:s'),
        'end_time' => $farStart->copy()->addMinutes(30)->format('H:i:s'),
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '2000.00',
    ]);

    // First run: sends 1 email + 1 SMS for eligibleApt only
    SendAppointmentRemindersJob::dispatchSync();

    Mail::assertSentCount(1);
    expect($eligibleApt->fresh()?->reminder_sent_at)->not->toBeNull()
        ->and($farApt->fresh()?->reminder_sent_at)->toBeNull()
        ->and(Notification::where('event_key', 'appointment.reminder_24h')->where('channel', 'email')->count())->toBe(1)
        ->and(Notification::where('event_key', 'appointment.reminder_24h')->where('channel', 'sms')->count())->toBe(1);

    // Second run (1 hour later): idempotent — does NOT resend for eligibleApt
    SendAppointmentRemindersJob::dispatchSync();

    Mail::assertSentCount(1);
    expect(Notification::where('event_key', 'appointment.reminder_24h')->count())->toBe(2); // 1 email + 1 sms total

    // Verify hourly registration in Laravel Schedule
    $events = app(Schedule::class)->events();
    $scheduledDescriptions = collect($events)->map(fn ($e) => $e->description.'|'.$e->expression)->all();

    expect($scheduledDescriptions)
        ->toContain(SendAppointmentRemindersJob::class.'|0 * * * *');
});
