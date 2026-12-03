<?php

declare(strict_types=1);

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Reports\Http\Requests\ReportFilterRequest;
use App\Modules\Reports\Queries\ClinicalReportQuery;
use App\Modules\Reports\Queries\FinancialReportQuery;
use App\Modules\Reports\Queries\OperationalReportQuery;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class ReportController
{
    public function __construct(
        private readonly OperationalReportQuery $operationalQuery,
        private readonly ClinicalReportQuery $clinicalQuery,
        private readonly FinancialReportQuery $financialQuery,
    ) {}

    public function operational(ReportFilterRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $filters */
        $filters = $request->validated();

        return ApiResponse::success($this->operationalQuery->execute($filters));
    }

    public function clinical(ReportFilterRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $filters */
        $filters = $request->validated();

        return ApiResponse::success($this->clinicalQuery->execute($filters));
    }

    public function financial(ReportFilterRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $filters */
        $filters = $request->validated();

        return ApiResponse::success($this->financialQuery->execute($filters));
    }
}
