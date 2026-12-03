<?php

declare(strict_types=1);

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Reports\Http\Requests\ReportFilterRequest;
use App\Modules\Reports\Http\Resources\ReportExportResource;
use App\Modules\Reports\Jobs\GenerateReportCsvExportJob;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Reports\Queries\ClinicalReportQuery;
use App\Modules\Reports\Queries\FinancialReportQuery;
use App\Modules\Reports\Queries\OperationalReportQuery;
use App\Shared\Audit\AuditLog;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class ReportController
{
    public function __construct(
        private readonly OperationalReportQuery $operationalQuery,
        private readonly ClinicalReportQuery $clinicalQuery,
        private readonly FinancialReportQuery $financialQuery,
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    public function operational(ReportFilterRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $filters */
        $filters = $request->validated();

        if (($filters['format'] ?? 'json') === 'csv') {
            return $this->queueCsvExport($request, ReportExport::TYPE_OPERATIONAL, $filters);
        }

        return ApiResponse::success($this->operationalQuery->execute($filters));
    }

    public function clinical(ReportFilterRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $filters */
        $filters = $request->validated();

        if (($filters['format'] ?? 'json') === 'csv') {
            return $this->queueCsvExport($request, ReportExport::TYPE_CLINICAL, $filters);
        }

        return ApiResponse::success($this->clinicalQuery->execute($filters));
    }

    public function financial(ReportFilterRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $filters */
        $filters = $request->validated();

        if (($filters['format'] ?? 'json') === 'csv') {
            return $this->queueCsvExport($request, ReportExport::TYPE_FINANCIAL, $filters);
        }

        return ApiResponse::success($this->financialQuery->execute($filters));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function queueCsvExport(ReportFilterRequest $request, string $reportType, array $filters): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        unset($filters['format'], $filters['page'], $filters['per_page']);

        $export = ReportExport::create([
            'export_number' => $this->sequenceGenerator->next('report_export'),
            'user_id' => $actor->id,
            'report_type' => $reportType,
            'filters' => $filters,
            'status' => ReportExport::STATUS_QUEUED,
            'disk' => 'local',
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'event' => 'report_export.requested',
            'auditable_type' => ReportExport::class,
            'auditable_id' => $export->id,
            'new_values' => [
                'export_number' => $export->export_number,
                'report_type' => $reportType,
                'filters' => $filters,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        GenerateReportCsvExportJob::dispatch($export->id)->afterCommit();

        return response()->json([
            'success' => true,
            'data' => (new ReportExportResource($export))->resolve($request),
            'message' => 'CSV export queued. You will receive a notification with a private download link once ready.',
        ], 202);
    }
}
