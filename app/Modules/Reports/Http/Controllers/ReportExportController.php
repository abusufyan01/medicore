<?php

declare(strict_types=1);

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Reports\Http\Resources\ReportExportResource;
use App\Modules\Reports\Models\ReportExport;
use App\Shared\Audit\AuditLog;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController
{
    use AuthorizesRequests;

    public function show(ReportExport $reportExport): JsonResponse
    {
        $this->authorize('view', $reportExport);

        return ApiResponse::success(new ReportExportResource($reportExport));
    }

    public function download(Request $request, ReportExport $reportExport): StreamedResponse
    {
        $this->authorize('download', $reportExport);

        if ($reportExport->status !== ReportExport::STATUS_READY || $reportExport->file_path === null) {
            throw new DomainException(
                ErrorCode::InvalidState,
                "Report export is not ready for download (status: {$reportExport->status})."
            );
        }

        if ($reportExport->expires_at !== null && $reportExport->expires_at->isPast()) {
            throw new DomainException(
                ErrorCode::InvalidState,
                'This report export link has expired. Please request a new export.'
            );
        }

        $disk = $reportExport->disk !== '' ? $reportExport->disk : 'local';
        if (! Storage::disk($disk)->exists($reportExport->file_path)) {
            throw new DomainException(
                ErrorCode::NotFound,
                'Exported CSV file could not be found on private storage.'
            );
        }

        /** @var User $actor */
        $actor = $request->user();

        AuditLog::create([
            'user_id' => $actor->id,
            'event' => 'report_export.downloaded',
            'auditable_type' => ReportExport::class,
            'auditable_id' => $reportExport->id,
            'new_values' => [
                'export_number' => $reportExport->export_number,
                'report_type' => $reportExport->report_type,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $filename = "{$reportExport->export_number}-{$reportExport->report_type}.csv";

        return Storage::disk($disk)->download($reportExport->file_path, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
