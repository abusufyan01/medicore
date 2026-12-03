<?php

declare(strict_types=1);

namespace App\Modules\Reports\Http\Resources;

use App\Modules\Reports\Models\ReportExport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReportExport
 */
class ReportExportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'export_number' => $this->export_number,
            'report_type' => $this->report_type,
            'filters' => $this->filters,
            'status' => $this->status,
            'row_count' => $this->row_count,
            'download_url' => $this->status === ReportExport::STATUS_READY
                ? route('v1.reports.exports.download', ['reportExport' => $this->id])
                : null,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
