<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Events\PaymentRecorded;
use App\Modules\Billing\Gateways\PaymentGatewayManager;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\OnlinePaymentIntent;
use App\Modules\Billing\Models\Payment;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OnlinePaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gatewayManager,
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    /**
     * Initiate an online checkout session for an issued or partially paid invoice.
     *
     * @return array{intent: OnlinePaymentIntent, checkout: array{checkout_url: string, session_token: string, expires_at: string}}
     */
    public function initiate(
        Invoice $invoice,
        User $actor,
        ?float $requestedAmount = null,
        ?string $gatewayName = null,
        ?string $returnUrl = null
    ): array {
        if (! in_array($invoice->status, [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIALLY_PAID], true)) {
            throw new DomainException(
                ErrorCode::InvalidState,
                "Online payment can only be initiated for issued or partially paid invoices (current status: {$invoice->status})."
            );
        }

        $remainingBalance = round((float) $invoice->total - (float) $invoice->paid_amount, 2);
        $amount = $requestedAmount !== null ? round($requestedAmount, 2) : $remainingBalance;

        if ($amount <= 0.0 || $amount > $remainingBalance) {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                "Requested payment amount ({$amount}) must be between 0.01 and remaining balance ({$remainingBalance}).",
                ['amount' => ["Amount must not exceed remaining balance of {$remainingBalance}."]]
            );
        }

        $gateway = $this->gatewayManager->driver($gatewayName);
        $currency = (string) config('hms.online_payments.currency', 'PKR');
        $intentReference = 'INT-'.now()->format('Ymd').'-'.strtoupper(Str::random(10));
        $resolvedReturnUrl = $returnUrl ?? rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/billing/callback';

        $checkout = $gateway->initiateCheckout($invoice, $intentReference, $amount, $currency, $resolvedReturnUrl);

        $intent = OnlinePaymentIntent::create([
            'intent_reference' => $intentReference,
            'invoice_id' => $invoice->id,
            'initiated_by' => $actor->id,
            'gateway' => $gateway->gatewayName(),
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => $currency,
            'status' => OnlinePaymentIntent::STATUS_PENDING,
            'checkout_url' => $checkout['checkout_url'],
        ]);

        return [
            'intent' => $intent,
            'checkout' => $checkout,
        ];
    }

    /**
     * Verify webhook signature and apply the gateway payment at most once per (gateway, reference).
     *
     * @param  array<string, mixed>  $decodedPayload
     * @return array{status: string, already_processed: bool, payment_number: string|null, invoice_status: string|null}
     */
    public function handleWebhook(string $gatewayName, string $rawPayload, string $signature, array $decodedPayload): array
    {
        $gateway = $this->gatewayManager->driver($gatewayName);

        if (! $gateway->verifyWebhookSignature($rawPayload, $signature)) {
            throw new DomainException(
                ErrorCode::Unauthenticated,
                'Invalid payment gateway webhook signature.'
            );
        }

        $parsed = $gateway->parseWebhookPayload($decodedPayload);
        $resolvedGateway = $gateway->gatewayName();
        $reference = $parsed['reference'];

        return DB::transaction(function () use ($resolvedGateway, $reference, $parsed): array {
            // 1. Idempotency check on unique (gateway, reference)
            /** @var Payment|null $existingPayment */
            $existingPayment = Payment::where('gateway', $resolvedGateway)
                ->where('reference', $reference)
                ->lockForUpdate()
                ->first();

            if ($existingPayment !== null) {
                return [
                    'status' => 'ignored_duplicate',
                    'already_processed' => true,
                    'payment_number' => $existingPayment->payment_number,
                    'invoice_status' => $existingPayment->invoice->status,
                ];
            }

            /** @var OnlinePaymentIntent|null $intent */
            $intent = OnlinePaymentIntent::where('intent_reference', $parsed['intent_reference'])
                ->where('gateway', $resolvedGateway)
                ->lockForUpdate()
                ->first();

            if ($intent === null) {
                throw new DomainException(
                    ErrorCode::NotFound,
                    'Referenced online payment intent was not found.'
                );
            }

            if ($intent->status === OnlinePaymentIntent::STATUS_SUCCEEDED) {
                return [
                    'status' => 'ignored_duplicate',
                    'already_processed' => true,
                    'payment_number' => null,
                    'invoice_status' => $intent->invoice->status,
                ];
            }

            if ($parsed['status'] === 'failed') {
                $intent->gateway_reference = $reference;
                $intent->status = OnlinePaymentIntent::STATUS_FAILED;
                $intent->save();

                return [
                    'status' => 'failed_recorded',
                    'already_processed' => false,
                    'payment_number' => null,
                    'invoice_status' => $intent->invoice->status,
                ];
            }

            /** @var Invoice $lockedInvoice */
            $lockedInvoice = Invoice::whereKey($intent->invoice_id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedInvoice->status, [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIALLY_PAID], true)) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Cannot apply webhook payment to invoice in status {$lockedInvoice->status}."
                );
            }

            $amount = round($parsed['amount'], 2);
            $currentPaid = round((float) $lockedInvoice->paid_amount, 2);
            $total = round((float) $lockedInvoice->total, 2);
            $remainingBalance = round($total - $currentPaid, 2);

            if ($amount > $remainingBalance) {
                throw new DomainException(
                    ErrorCode::ValidationFailed,
                    "Webhook amount ({$amount}) exceeds remaining invoice balance ({$remainingBalance})."
                );
            }

            $payment = Payment::create([
                'payment_number' => $this->sequenceGenerator->next('payment'),
                'invoice_id' => $lockedInvoice->id,
                'recorded_by' => $intent->initiated_by,
                'idempotency_key' => "{$resolvedGateway}:{$reference}",
                'type' => Payment::TYPE_PAYMENT,
                'amount' => number_format($amount, 2, '.', ''),
                'method' => 'online',
                'gateway' => $resolvedGateway,
                'reference' => $reference,
                'status' => Payment::STATUS_COMPLETED,
                'notes' => "Online checkout ({$resolvedGateway}) intent {$intent->intent_reference}",
                'paid_at' => now(),
            ]);

            $newPaid = round($currentPaid + $amount, 2);
            $lockedInvoice->paid_amount = number_format($newPaid, 2, '.', '');
            $lockedInvoice->status = $newPaid >= $total
                ? Invoice::STATUS_PAID
                : Invoice::STATUS_PARTIALLY_PAID;
            $lockedInvoice->save();

            $newPaid = round($currentPaid + $amount, 2);
            $lockedInvoice->paid_amount = number_format($newPaid, 2, '.', '');
            $lockedInvoice->status = $newPaid >= $total
                ? Invoice::STATUS_PAID
                : Invoice::STATUS_PARTIALLY_PAID;
            $lockedInvoice->save();

            if ($lockedInvoice->status === Invoice::STATUS_PAID && $lockedInvoice->appointment_id !== null) {
                Appointment::whereKey($lockedInvoice->appointment_id)
                    ->where('status', Appointment::STATUS_PENDING_PAYMENT)
                    ->update([
                        'status' => Appointment::STATUS_CONFIRMED,
                        'hold_expires_at' => null,
                        'confirmed_at' => now(),
                    ]);
            }

            $intent->gateway_reference = $reference;
            $intent->status = OnlinePaymentIntent::STATUS_SUCCEEDED;
            $intent->completed_at = now();
            $intent->save();

            PaymentRecorded::dispatch($payment);

            return [
                'status' => 'applied',
                'already_processed' => false,
                'payment_number' => $payment->payment_number,
                'invoice_status' => $lockedInvoice->status,
            ];
        });
    }
}
