<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\Ward;
use App\Modules\Admissions\Policies\BedPolicy;
use App\Modules\Admissions\Policies\WardPolicy;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Policies\AppointmentPolicy;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Service;
use App\Modules\Billing\Policies\ExpensePolicy;
use App\Modules\Billing\Policies\InvoicePolicy;
use App\Modules\Billing\Policies\ServicePolicy;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Consultations\Policies\ConsultationPolicy;
use App\Modules\Consultations\Policies\MedicalRecordPolicy;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Doctors\Policies\DepartmentPolicy;
use App\Modules\Doctors\Policies\DoctorPolicy;
use App\Modules\Doctors\Policies\SpecializationPolicy;
use App\Modules\Notifications\Contracts\SmsSenderInterface;
use App\Modules\Notifications\Drivers\NullSmsSender;
use App\Modules\Notifications\Listeners\SendDomainEventNotificationListener;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Policies\NotificationPolicy;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Policies\PatientPolicy;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Reports\Policies\ReportExportPolicy;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(5)
                ->by($email.'|'.$request->ip())
                ->response(fn () => ApiResponse::error(ErrorCode::RateLimited));
        });

        RateLimiter::for('patient-link', function (Request $request): Limit {
            $userId = $request->user()->id ?? 'guest';

            return Limit::perMinutes(15, 5)
                ->by($userId.'|'.$request->ip())
                ->response(fn () => ApiResponse::error(ErrorCode::RateLimited));
        });

        Model::preventLazyLoading(! $this->app->isProduction());

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            /** @var string $frontendUrl */
            $frontendUrl = config('app.frontend_url', 'http://localhost:3000');
            $email = $notifiable instanceof User ? $notifiable->email : '';

            return rtrim($frontendUrl, '/').'/reset-password?token='.$token.'&email='.urlencode($email);
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)
                ->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)
                ->by($email.'|'.$request->ip());
        });

        RateLimiter::for('auth-password-reset', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(3)
                ->by($email.'|'.$request->ip());
        });

        Gate::policy(
            Patient::class,
            PatientPolicy::class,
        );

        Gate::policy(
            Department::class,
            DepartmentPolicy::class,
        );

        Gate::policy(
            Specialization::class,
            SpecializationPolicy::class,
        );

        Gate::policy(
            Doctor::class,
            DoctorPolicy::class,
        );

        Gate::policy(
            Service::class,
            ServicePolicy::class,
        );

        Gate::policy(
            Invoice::class,
            InvoicePolicy::class,
        );

        Gate::policy(
            Expense::class,
            ExpensePolicy::class,
        );
        Gate::policy(
            Appointment::class,
            AppointmentPolicy::class,
        );

        Gate::policy(
            Consultation::class,
            ConsultationPolicy::class,
        );

        Gate::policy(
            MedicalRecord::class,
            MedicalRecordPolicy::class,
        );

        Gate::policy(
            Ward::class,
            WardPolicy::class,
        );
        Gate::policy(
            Bed::class,
            BedPolicy::class,
        );

        Event::subscribe(
            SendDomainEventNotificationListener::class
        );

        $this->app->bind(
            SmsSenderInterface::class,
            NullSmsSender::class,
        );

        Gate::policy(
            Notification::class,
            NotificationPolicy::class,
        );

        Gate::policy(
            ReportExport::class,
            ReportExportPolicy::class,
        );
    }
}
