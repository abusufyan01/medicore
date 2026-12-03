<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Notifications\Models\Notification;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FailedJobController
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $failedJobs = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->orderByDesc('failed_at')->paginate($perPage)
            : null;

        $failedNotifications = Notification::where('status', Notification::STATUS_FAILED)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return ApiResponse::success([
            'failed_jobs' => $failedJobs?->items() ?? [],
            'failed_jobs_meta' => $failedJobs ? [
                'current_page' => $failedJobs->currentPage(),
                'per_page' => $failedJobs->perPage(),
                'total' => $failedJobs->total(),
            ] : ['current_page' => 1, 'per_page' => $perPage, 'total' => 0],
            'failed_notifications' => $failedNotifications,
        ]);
    }

    public function retry(string $uuid): JsonResponse
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return ApiResponse::success([
            'retried_uuid' => $uuid,
            'output' => trim(Artisan::output()),
        ]);
    }
}
