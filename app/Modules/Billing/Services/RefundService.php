<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Events\RefundApprovalRequested;
use App\Modules\Billing\Events\RefundProcessed;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Settings\Services\SettingsService;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Support\Facades\DB;

class RefundService
{
    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
        private readonly SettingsService $settingsService,
    ) {}

    /**
     * Request or immediately process a refund linked to an original completed payment.
     *
     * @param  array{amount: float|int|string, method?: string, reference?: string|null, notes: string}  $data
     * @return array{refund: Payment, invoice: Invoice, replayed: bool}
     */
    public function requestRefund(Payment $originalPayment, string $idempotencyKey, array $data, User $actor): array
    {
        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '') {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                'An Idempotency-Key header is required when issuing a refund.',
                ['Idempotency-Key' => ['The Idempotency-Key header is required.']]
            );
        }

        return DB::transaction(function () use ($originalPayment, $cleanKey, $data, $actor): array {
            /** @var Payment $lockedOriginal */
            $lockedOriginal = Payment::whereKey($originalPayment->id)->lockForUpdate()->firstOrFail();

            if ($lockedOriginal->type !== Payment::TYPE_PAYMENT || $lockedOriginal->status !== Payment::STATUS_COMPLETED) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Refunds can only be issued against completed original payments.'
                );
            }

            /** @var Invoice $lockedInvoice */
            $lockedInvoice = Invoice::whereKey($lockedOriginal->invoice_id)->lockForUpdate()->firstOrFail();

            // 1. Idempotency check
            /** @var Payment|null $existing */
            $existing = Payment::where('invoice_id', $lockedInvoice->id)
                ->where('idempotency_key', $cleanKey)
                ->first();

            if ($existing !== null) {
                return [
                    'refund' => $existing,
                    'invoice' => $lockedInvoice->load(['patient', 'items']),
                    'replayed' => true,
                ];
            }

            // 2. Check remaining refundable amount on original payment AND invoice paid_amount
            $alreadyRefundedOrPending = (float) Payment::where('original_payment_id', $lockedOriginal->id)
                ->where('type', Payment::TYPE_REFUND)
                ->whereIn('status', [Payment::STATUS_COMPLETED, Payment::STATUS_PENDING_APPROVAL])
                ->sum('amount');

            $amount = round((float) $data['amount'], 2);
            $maxRefundableForPayment = round((float) $lockedOriginal->amount - $alreadyRefundedOrPending, 2);
            $invoicePaid = round((float) $lockedInvoice->paid_amount, 2);

            if ($amount > $maxRefundableForPayment || $amount > $invoicePaid) {
                throw new DomainException(
                    ErrorCode::ValidationFailed,
                    'Refund amount cannot exceed the remaining refundable paid amount.',
                    ['amount' => ["Maximum refundable amount is {$maxRefundableForPayment}."]]
                );
            }

            $approvalLimit = $this->settingsService->getFloat('billing.refund_approval_limit', 5000.0);
            $requiresApproval = $amount > $approvalLimit;

            $refund = Payment::create([
                'payment_number' => $this->sequenceGenerator->next('payment'),
                'invoice_id' => $lockedInvoice->id,
                'original_payment_id' => $lockedOriginal->id,
                'recorded_by' => $actor->id,
                'approved_by' => $requiresApproval ? null : $actor->id,
                'idempotency_key' => $cleanKey,
                'type' => Payment::TYPE_REFUND,
                'amount' => number_format($amount, 2, '.', ''),
                'method' => $data['method'] ?? $lockedOriginal->method,
                'reference' => isset($data['reference']) && trim($data['reference']) !== '' ? trim($data['reference']) : null,
                'status' => $requiresApproval ? Payment::STATUS_PENDING_APPROVAL : Payment::STATUS_COMPLETED,
                'notes' => trim($data['notes']),
                'paid_at' => now(),
                'approved_at' => $requiresApproval ? null : now(),
            ]);

            if ($requiresApproval) {
                RefundApprovalRequested::dispatch($refund, $actor);
            } else {
                $this->applyRefundToInvoice($lockedInvoice, $amount);
            }

            RefundProcessed::dispatch($refund);

            return [
                'refund' => $refund,
                'invoice' => $lockedInvoice->load(['patient', 'items']),
                'replayed' => false,
            ];
        });
    }

    /**
     * Approve a pending high-value refund. Only an Admin who did NOT request the refund may approve it.
     *
     * @return array{refund: Payment, invoice: Invoice}
     */
    public function approveRefund(Payment $refund, User $approver): array
    {
        if (! $approver->hasRole('admin')) {
            throw new DomainException(
                ErrorCode::Forbidden,
                'Only an Administrator can approve refunds exceeding the approval limit.'
            );
        }

        return DB::transaction(function () use ($refund, $approver): array {
            /** @var Payment $lockedRefund */
            $lockedRefund = Payment::whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($lockedRefund->type !== Payment::TYPE_REFUND || $lockedRefund->status !== Payment::STATUS_PENDING_APPROVAL) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'This refund is not awaiting approval.'
                );
            }

            if ($lockedRefund->recorded_by === $approver->id) {
                throw new DomainException(
                    ErrorCode::Forbidden,
                    'The user who requested a refund cannot approve their own request.'
                );
            }

            /** @var Invoice $lockedInvoice */
            $lockedInvoice = Invoice::whereKey($lockedRefund->invoice_id)->lockForUpdate()->firstOrFail();
            $amount = round((float) $lockedRefund->amount, 2);

            if ($amount > round((float) $lockedInvoice->paid_amount, 2)) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Refund amount exceeds current invoice paid balance.'
                );
            }

            $lockedRefund->status = Payment::STATUS_COMPLETED;
            $lockedRefund->approved_by = $approver->id;
            $lockedRefund->approved_at = now();
            $lockedRefund->save();

            $this->applyRefundToInvoice($lockedInvoice, $amount);

            return [
                'refund' => $lockedRefund,
                'invoice' => $lockedInvoice->load(['patient', 'items']),
            ];
        });
    }

    private function applyRefundToInvoice(Invoice $invoice, float $refundAmount): void
    {
        $newPaid = max(0.0, round((float) $invoice->paid_amount - $refundAmount, 2));
        $invoice->paid_amount = number_format($newPaid, 2, '.', '');
        $invoice->status = $newPaid > 0.0
            ? Invoice::STATUS_PARTIALLY_PAID
            : Invoice::STATUS_ISSUED;
        $invoice->save();
    }
}
