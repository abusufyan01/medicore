<?php

declare(strict_types=1);

namespace App\Modules\Reports\Jobs;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Reports\Queries\ClinicalReportQuery;
use App\Modules\Reports\Queries\FinancialReportQuery;
use App\Modules\Reports\Queries\OperationalReportQuery;
use App\Shared\Audit\AuditLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class GenerateReportCsvExportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        public readonly int $reportExportId,
    ) {}

    public function handle(
        OperationalReportQuery $operationalQuery,
        ClinicalReportQuery $clinicalQuery,
        FinancialReportQuery $financialQuery,
        NotificationDispatcher $dispatcher,
    ): void {
        /** @var ReportExport|null $export */
        $export = ReportExport::with('user')->find($this->reportExportId);
        if ($export === null || $export->status === ReportExport::STATUS_READY) {
            return;
        }

        $export->update(['status' => ReportExport::STATUS_PROCESSING]);

        $disk = $export->disk !== '' ? $export->disk : 'local';
        $relativePath = sprintf(
            'exports/%s/%s/%s.csv',
            now()->format('Y'),
            now()->format('m'),
            $export->export_number
        );

        Storage::disk($disk)->makeDirectory(dirname($relativePath));
        $absolutePath = Storage::disk($disk)->path($relativePath);

        $handle = fopen($absolutePath, 'wb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open CSV export stream at {$relativePath}");
        }

        $rowCount = 0;
        $headerWritten = false;
        $page = 1;
        $chunkSize = 100;

        try {
            do {
                $filters = array_merge($export->filters, [
                    'page' => $page,
                    'per_page' => $chunkSize,
                ]);

                $result = match ($export->report_type) {
                    ReportExport::TYPE_OPERATIONAL => $operationalQuery->execute($filters),
                    ReportExport::TYPE_CLINICAL => $clinicalQuery->execute($filters),
                    ReportExport::TYPE_FINANCIAL => $financialQuery->execute($filters),
                    default => throw new RuntimeException("Unsupported report type: {$export->report_type}"),
                };

                /** @var list<array<string, mixed>> $rows */
                $rows = $result['rows'];

                foreach ($rows as $row) {
                    if (! $headerWritten) {
                        fputcsv($handle, array_keys($row));
                        $headerWritten = true;
                    }

                    fputcsv($handle, array_map(
                        static fn ($v): string => is_scalar($v) ? (string) $v : '',
                        array_values($row)
                    ));
                    $rowCount++;
                }

                // Write empty header row if query returned 0 rows so file is still valid CSV
                if (! $headerWritten && $page === 1) {
                    fputcsv($handle, ['message']);
                    fputcsv($handle, ['No records found for selected filters']);
                    $headerWritten = true;
                }

                $lastPage = $result['meta']['last_page'];
                $page++;
            } while ($page <= $lastPage);
        } finally {
            fclose($handle);
        }

        $expiresAt = now()->addDays(7);

        $export->update([
            'status' => ReportExport::STATUS_READY,
            'file_path' => $relativePath,
            'row_count' => $rowCount,
            'completed_at' => now(),
            'expires_at' => $expiresAt,
            'error_message' => null,
        ]);

        AuditLog::create([
            'user_id' => $export->user_id,
            'event' => 'report_export.completed',
            'auditable_type' => ReportExport::class,
            'auditable_id' => $export->id,
            'new_values' => [
                'export_number' => $export->export_number,
                'report_type' => $export->report_type,
                'row_count' => $rowCount,
            ],
        ]);

        if ($export->user !== null) {
            $downloadUrl = route('v1.reports.exports.download', ['reportExport' => $export->id]);
            $label = ucfirst($export->report_type);

            $dispatcher->queueEmail(
                eventKey: 'report.export_ready',
                recipientEmail: $export->user->email,
                subject: "{$label} Report CSV Ready — {$export->export_number}",
                body: "Hello {$export->user->name}, your {$label} CSV export ({$export->export_number}, {$rowCount} row(s)) is ready for private download until {$expiresAt->format('Y-m-d H:i')}: {$downloadUrl}",
                userId: $export->user_id,
                notifiable: $export,
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        ReportExport::whereKey($this->reportExportId)->update([
            'status' => ReportExport::STATUS_FAILED,
            'error_message' => $exception?->getMessage() ?? 'CSV export job failed',
        ]);
    }
}
