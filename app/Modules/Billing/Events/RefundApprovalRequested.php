<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RefundApprovalRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Payment $refund,
        public readonly User $requester,
    ) {}
}
