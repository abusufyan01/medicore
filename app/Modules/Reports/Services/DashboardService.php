<?php

declare(strict_types=1);

namespace App\Modules\Reports\Services;

use App\Modules\Admissions\Models\Admission;
use App\Modules\Admissions\Services\BedAvailabilityService;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\Prescription;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Patients\Models\Patient;
use App\Shared\Audit\AuditLog;
use Illuminate\Support\Facades\Cache;

class DashboardService
{
    public function __construct(
        private readonly BedAvailabilityService $bedAvailabilityService,
    ) {}

    public static function clearCacheForUser(User $actor): void
    {
        foreach (['admin', 'doctor', 'receptionist', 'accountant', 'nurse', 'patient', 'guest'] as $roleName) {
            Cache::forget("dashboard:{$roleName}:user_{$actor->id}");
        }
    }

    /**
     * Build dashboard payload containing strictly the widgets belonging to the actor's role.
     *
     * @return array{role: string, generated_at: string, widgets: array<string, mixed>}
     */
    public function forUser(User $actor): array
    {
        $role = $this->resolvePrimaryRole($actor);
        $cacheKey = "dashboard:{$role}:user_{$actor->id}";

        return Cache::remember($cacheKey, now()->addSeconds(30), function () use ($actor, $role): array {
            $widgets = match ($role) {
                'admin' => $this->adminWidgets(),
                'doctor' => $this->doctorWidgets($actor),
                'receptionist' => $this->receptionistWidgets(),
                'accountant' => $this->accountantWidgets(),
                'nurse' => $this->nurseWidgets(),
                'patient' => $this->patientWidgets($actor),
                default => [],
            };

            return [
                'role' => $role,
                'generated_at' => now()->toIso8601String(),
                'widgets' => $widgets,
            ];
        });
    }

    private function resolvePrimaryRole(User $actor): string
    {
        $priority = ['admin', 'doctor', 'receptionist', 'accountant', 'nurse', 'patient'];

        foreach ($priority as $roleName) {
            if ($actor->hasRole($roleName)) {
                return $roleName;
            }
        }

        return 'guest';
    }

    /**
     * @return array<string, mixed>
     */
    private function adminWidgets(): array
    {
        $today = now()->format('Y-m-d');

        /** @var object{total: int|string, checked_in: int|string, in_consultation: int|string, completed: int|string, cancelled: int|string}|null $aptStats */
        $aptStats = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'checked_in' THEN 1 ELSE 0 END) as checked_in,
                SUM(CASE WHEN status = 'in_consultation' THEN 1 ELSE 0 END) as in_consultation,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
            ")
            ->first();

        $bedSummary = $this->bedAvailabilityService->getAvailabilityByWard()['summary'];

        $todayCollections = (float) Payment::query()
            ->whereDate('paid_at', $today)
            ->sum('amount');

        $outstandingReceivables = (float) Invoice::query()
            ->whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIALLY_PAID])
            ->selectRaw('COALESCE(SUM(total - paid_amount), 0) as due')
            ->value('due');

        $activeAdmissions = Admission::where('status', Admission::STATUS_ADMITTED)->count();
        $activePatients = Patient::where('is_active', true)->count();
        $activeDoctors = Doctor::where('is_active', true)->count();
        $breakGlass24h = AuditLog::where('is_break_glass', true)
            ->where('created_at', '>=', now()->subHours(24))
            ->count();

        return [
            'today_appointments' => [
                'date' => $today,
                'total' => (int) ($aptStats->total ?? 0),
                'checked_in' => (int) ($aptStats->checked_in ?? 0),
                'in_consultation' => (int) ($aptStats->in_consultation ?? 0),
                'completed' => (int) ($aptStats->completed ?? 0),
                'cancelled' => (int) ($aptStats->cancelled ?? 0),
            ],
            'inpatient_occupancy' => [
                'active_admissions' => $activeAdmissions,
                'total_beds' => $bedSummary['total_beds'],
                'available_beds' => $bedSummary['available_beds'],
                'occupied_beds' => $bedSummary['occupied_beds'],
                'maintenance_beds' => $bedSummary['maintenance_beds'],
            ],
            'financial_snapshot' => [
                'today_collections' => number_format($todayCollections, 2, '.', ''),
                'outstanding_receivables' => number_format($outstandingReceivables, 2, '.', ''),
            ],
            'directory_counts' => [
                'active_patients' => $activePatients,
                'active_doctors' => $activeDoctors,
            ],
            'security_alerts' => [
                'break_glass_events_24h' => $breakGlass24h,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function doctorWidgets(User $actor): array
    {
        /** @var Doctor|null $doctor */
        $doctor = Doctor::where('user_id', $actor->id)->first();
        if ($doctor === null) {
            return [
                'my_today_appointments' => ['total' => 0, 'waiting_queue' => 0, 'in_consultation' => 0, 'completed' => 0],
                'my_active_consultations' => 0,
                'my_admitted_patients' => 0,
                'my_prescriptions_today' => 0,
            ];
        }

        $today = now()->format('Y-m-d');

        /** @var object{total: int|string, waiting_queue: int|string, in_consultation: int|string, completed: int|string}|null $aptStats */
        $aptStats = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', $today)
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'checked_in' THEN 1 ELSE 0 END) as waiting_queue,
                SUM(CASE WHEN status = 'in_consultation' THEN 1 ELSE 0 END) as in_consultation,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
            ")
            ->first();

        $inProgressConsultations = Consultation::where('doctor_id', $doctor->id)
            ->where('status', Consultation::STATUS_IN_PROGRESS)
            ->count();

        $myAdmittedPatients = Admission::where('admitting_doctor_id', $doctor->id)
            ->where('status', Admission::STATUS_ADMITTED)
            ->count();

        $prescriptionsToday = Prescription::where('doctor_id', $doctor->id)
            ->whereDate('issued_at', $today)
            ->count();

        return [
            'my_today_appointments' => [
                'date' => $today,
                'total' => (int) ($aptStats->total ?? 0),
                'waiting_queue' => (int) ($aptStats->waiting_queue ?? 0),
                'in_consultation' => (int) ($aptStats->in_consultation ?? 0),
                'completed' => (int) ($aptStats->completed ?? 0),
            ],
            'my_active_consultations' => $inProgressConsultations,
            'my_admitted_patients' => $myAdmittedPatients,
            'my_prescriptions_today' => $prescriptionsToday,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function receptionistWidgets(): array
    {
        $today = now()->format('Y-m-d');

        /** @var object{total: int|string, scheduled: int|string, confirmed: int|string, checked_in: int|string, no_show: int|string}|null $queueStats */
        $queueStats = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled,
                SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN status = 'checked_in' THEN 1 ELSE 0 END) as checked_in,
                SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) as no_show
            ")
            ->first();

        $bedSummary = $this->bedAvailabilityService->getAvailabilityByWard()['summary'];
        $newPatientsToday = Patient::whereDate('created_at', $today)->count();

        return [
            'front_desk_queue' => [
                'date' => $today,
                'total' => (int) ($queueStats->total ?? 0),
                'awaiting_arrival' => (int) ($queueStats->scheduled ?? 0) + (int) ($queueStats->confirmed ?? 0),
                'checked_in_waiting' => (int) ($queueStats->checked_in ?? 0),
                'no_show' => (int) ($queueStats->no_show ?? 0),
            ],
            'bed_availability' => [
                'available_beds' => $bedSummary['available_beds'],
                'occupied_beds' => $bedSummary['occupied_beds'],
                'total_beds' => $bedSummary['total_beds'],
            ],
            'registrations_today' => $newPatientsToday,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function accountantWidgets(): array
    {
        $today = now()->format('Y-m-d');

        $todayCollections = (float) Payment::query()
            ->whereDate('paid_at', $today)
            ->where('amount', '>', 0)
            ->sum('amount');

        $todayRefunds = abs((float) Payment::query()
            ->whereDate('paid_at', $today)
            ->where('amount', '<', 0)
            ->sum('amount'));

        /** @var object{unpaid_count: int|string, total_due: string|float|null}|null $receivables */
        $receivables = Invoice::query()
            ->whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIALLY_PAID])
            ->selectRaw('COUNT(*) as unpaid_count, COALESCE(SUM(total - paid_amount), 0) as total_due')
            ->first();

        $byMethod = Payment::query()
            ->whereDate('paid_at', $today)
            ->where('amount', '>', 0)
            ->selectRaw('method, COALESCE(SUM(amount), 0) as total')
            ->groupBy('method')
            ->pluck('total', 'method')
            ->map(fn ($v) => number_format((float) $v, 2, '.', ''))
            ->all();

        return [
            'daily_collections' => [
                'date' => $today,
                'gross_collected' => number_format($todayCollections, 2, '.', ''),
                'refunds_issued' => number_format($todayRefunds, 2, '.', ''),
                'net_collected' => number_format(max(0.0, $todayCollections - $todayRefunds), 2, '.', ''),
                'by_method' => $byMethod,
            ],
            'accounts_receivable' => [
                'open_invoices_count' => (int) ($receivables->unpaid_count ?? 0),
                'total_balance_due' => number_format((float) ($receivables->total_due ?? 0), 2, '.', ''),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function nurseWidgets(): array
    {
        $availability = $this->bedAvailabilityService->getAvailabilityByWard();
        $activeAdmissions = Admission::where('status', Admission::STATUS_ADMITTED)->count();

        return [
            'ward_census' => [
                'active_inpatients' => $activeAdmissions,
                'available_beds' => $availability['summary']['available_beds'],
                'occupied_beds' => $availability['summary']['occupied_beds'],
                'total_beds' => $availability['summary']['total_beds'],
            ],
            'wards' => collect($availability['wards'])->map(fn (array $w) => [
                'ward_id' => $w['ward_id'],
                'code' => $w['code'],
                'name' => $w['name'],
                'type' => $w['type'],
                'counts' => $w['counts'],
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function patientWidgets(User $actor): array
    {
        /** @var Patient|null $patient */
        $patient = Patient::where('user_id', $actor->id)->first();
        $unreadNotifications = Notification::where('user_id', $actor->id)
            ->whereNull('read_at')
            ->count();

        if ($patient === null) {
            return [
                'upcoming_appointments_count' => 0,
                'prescriptions_count' => 0,
                'unpaid_balance' => '0.00',
                'unread_notifications' => $unreadNotifications,
            ];
        }

        $today = now()->format('Y-m-d');

        $upcomingAppointments = Appointment::where('patient_id', $patient->id)
            ->whereDate('appointment_date', '>=', $today)
            ->whereIn('status', [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED, Appointment::STATUS_CHECKED_IN])
            ->count();

        $prescriptionsCount = Prescription::where('patient_id', $patient->id)
            ->where('status', '!=', Prescription::STATUS_CANCELLED)
            ->count();

        $unpaidBalance = (float) Invoice::where('patient_id', $patient->id)
            ->whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIALLY_PAID])
            ->selectRaw('COALESCE(SUM(total - paid_amount), 0) as due')
            ->value('due');

        return [
            'upcoming_appointments_count' => $upcomingAppointments,
            'prescriptions_count' => $prescriptionsCount,
            'unpaid_balance' => number_format($unpaidBalance, 2, '.', ''),
            'unread_notifications' => $unreadNotifications,
        ];
    }
}
