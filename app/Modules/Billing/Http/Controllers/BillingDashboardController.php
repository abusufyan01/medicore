<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Services\BillingDashboardService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingDashboardController
{
    public function __construct(
        private readonly BillingDashboardService $dashboardService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var string|null $from */
        $from = $validated['from'] ?? null;
        /** @var string|null $to */
        $to = $validated['to'] ?? null;

        return ApiResponse::success($this->dashboardService->summary($from, $to));
    }
}
