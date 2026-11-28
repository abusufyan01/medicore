<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment_number' => $this->payment_number,
            'invoice_id' => $this->invoice_id,
            'original_payment_id' => $this->original_payment_id,
            'recorded_by' => $this->recorded_by,
            'approved_by' => $this->approved_by,
            'type' => $this->type,
            'amount' => $this->amount,
            'gateway' => $this->gateway,
            'method' => $this->method,
            'reference' => $this->reference,
            'status' => $this->status,
            'notes' => $this->notes,
            'paid_at' => $this->paid_at->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
