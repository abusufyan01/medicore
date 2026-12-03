<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Appointments\Events\AppointmentBooked;
use App\Modules\Appointments\Events\AppointmentCancelled;
use App\Modules\Appointments\Events\AppointmentRescheduled;
use App\Modules\Auth\Events\AccountCreated;
use App\Modules\Auth\Events\PasswordResetRequested;
use App\Modules\Billing\Events\PaymentRecorded;
use App\Modules\Billing\Events\RefundProcessed;
use App\Modules\Notifications\Services\NotificationDispatcher;
use Illuminate\Events\Dispatcher;

class SendDomainEventNotificationListener
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
    ) {}

    public function handleAppointmentBooked(AppointmentBooked $event): void
    {
        $apt = $event->appointment->loadMissing(['patient.user', 'doctor', 'department']);
        $email = $apt->patient->email ?? $apt->patient->user?->email;
        if ($email === null) {
            return;
        }

        $date = $apt->appointment_date->format('Y-m-d');
        $time = substr((string) $apt->start_time, 0, 5);

        $this->dispatcher->queueEmail(
            eventKey: 'appointment.booked',
            recipientEmail: $email,
            subject: "Appointment Confirmed — {$apt->appointment_number}",
            body: "Dear {$apt->patient->name}, your appointment ({$apt->appointment_number}) with {$apt->doctor->name} ({$apt->department->name}) is confirmed for {$date} at {$time}.",
            userId: $apt->patient->user_id,
            notifiable: $apt,
        );
    }

    public function handleAppointmentRescheduled(AppointmentRescheduled $event): void
    {
        $apt = $event->newAppointment->loadMissing(['patient.user', 'doctor', 'department']);
        $email = $apt->patient->email ?? $apt->patient->user?->email;
        if ($email === null) {
            return;
        }

        $date = $apt->appointment_date->format('Y-m-d');
        $time = substr((string) $apt->start_time, 0, 5);

        $this->dispatcher->queueEmail(
            eventKey: 'appointment.rescheduled',
            recipientEmail: $email,
            subject: "Appointment Rescheduled — {$apt->appointment_number}",
            body: "Dear {$apt->patient->name}, your appointment ({$apt->appointment_number}) with {$apt->doctor->name} has been rescheduled to {$date} at {$time}.",
            userId: $apt->patient->user_id,
            notifiable: $apt,
        );
    }

    public function handleAppointmentCancelled(AppointmentCancelled $event): void
    {
        $apt = $event->appointment->loadMissing(['patient.user', 'doctor']);
        $email = $apt->patient->email ?? $apt->patient->user?->email;
        if ($email === null) {
            return;
        }

        $date = $apt->appointment_date->format('Y-m-d');

        $this->dispatcher->queueEmail(
            eventKey: 'appointment.cancelled',
            recipientEmail: $email,
            subject: "Appointment Cancelled — {$apt->appointment_number}",
            body: "Dear {$apt->patient->name}, your appointment ({$apt->appointment_number}) with {$apt->doctor->name} scheduled on {$date} has been cancelled.",
            userId: $apt->patient->user_id,
            notifiable: $apt,
        );
    }

    public function handlePaymentRecorded(PaymentRecorded $event): void
    {
        $payment = $event->payment->loadMissing(['invoice.patient.user']);
        $patient = $payment->invoice->patient;
        $email = $patient->email ?? $patient->user?->email;
        if ($email === null) {
            return;
        }

        $this->dispatcher->queueEmail(
            eventKey: 'payment.paid',
            recipientEmail: $email,
            subject: "Payment Receipt — {$payment->payment_number}",
            body: "Dear {$patient->name}, we have received your payment ({$payment->payment_number}) of PKR {$payment->amount} toward invoice {$payment->invoice->invoice_number}.",
            userId: $patient->user_id,
            notifiable: $payment,
        );
    }

    public function handleRefundProcessed(RefundProcessed $event): void
    {
        $refund = $event->refund->loadMissing(['invoice.patient.user']);
        $patient = $refund->invoice->patient;
        $email = $patient->email ?? $patient->user?->email;
        if ($email === null) {
            return;
        }

        $this->dispatcher->queueEmail(
            eventKey: 'payment.refunded',
            recipientEmail: $email,
            subject: "Refund Processed — {$refund->payment_number}",
            body: "Dear {$patient->name}, a refund ({$refund->payment_number}) of PKR {$refund->amount} has been processed for invoice {$refund->invoice->invoice_number}.",
            userId: $patient->user_id,
            notifiable: $refund,
        );
    }

    public function handleAccountCreated(AccountCreated $event): void
    {
        $user = $event->user;

        $this->dispatcher->queueEmail(
            eventKey: 'account.created',
            recipientEmail: $user->email,
            subject: 'Welcome to MediCore Hospital Portal',
            body: "Hello {$user->name}, your MediCore account has been created. You can now sign in with your registered email address.",
            userId: $user->id,
            notifiable: $user,
        );
    }

    public function handlePasswordResetRequested(PasswordResetRequested $event): void
    {
        $user = $event->user;

        $this->dispatcher->queueEmail(
            eventKey: 'auth.password_reset',
            recipientEmail: $user->email,
            subject: 'MediCore Password Reset Request',
            body: "Hello {$user->name}, we received a request to reset your password. Use the verification token provided in your reset flow. If you did not request this, please ignore this email.",
            userId: $user->id,
            notifiable: $user,
        );
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(AppointmentBooked::class, [self::class, 'handleAppointmentBooked']);
        $events->listen(AppointmentRescheduled::class, [self::class, 'handleAppointmentRescheduled']);
        $events->listen(AppointmentCancelled::class, [self::class, 'handleAppointmentCancelled']);
        $events->listen(PaymentRecorded::class, [self::class, 'handlePaymentRecorded']);
        $events->listen(RefundProcessed::class, [self::class, 'handleRefundProcessed']);
        $events->listen(AccountCreated::class, [self::class, 'handleAccountCreated']);
        $events->listen(PasswordResetRequested::class, [self::class, 'handlePasswordResetRequested']);
    }
}
