<?php

declare(strict_types=1);

namespace App\Modules\Access\Events;

use App\Modules\Auth\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BreakGlassAccessed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly User $actor,
        public readonly int $patientId,
        public readonly string $resourceType,
        public readonly int $resourceId,
        public readonly string $reason,
    ) {}
}
