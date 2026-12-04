<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Services;

use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\Ward;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class BedAvailabilityService
{
    private const CACHE_VERSION_KEY = 'beds:availability:version';

    /**
     * Bump the cache version whenever wards, beds, admissions, transfers, or discharges change.
     */
    public static function clearCache(): void
    {
        $current = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        Cache::forever(self::CACHE_VERSION_KEY, $current + 1);
    }

    /**
     * Return real-time bed counts and available beds grouped by active ward (cached for 30s).
     *
     * @return array{
     *   summary: array{total_beds: int, available_beds: int, occupied_beds: int, maintenance_beds: int, reserved_beds: int},
     *   wards: list<array<string, mixed>>
     * }
     */
    public function getAvailabilityByWard(?int $wardId = null, ?string $type = null): array
    {
        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        $cacheKey = sprintf(
            'beds:availability:v%d:ward_%s:type_%s',
            $version,
            $wardId !== null ? (string) $wardId : 'all',
            ($type !== null && $type !== '') ? $type : 'all'
        );

        return Cache::remember($cacheKey, now()->addSeconds(30), function () use ($wardId, $type): array {
            $wards = Ward::query()
                ->where('is_active', true)
                ->when($wardId !== null, fn (Builder $q) => $q->whereKey($wardId))
                ->when($type !== null && $type !== '', fn (Builder $q) => $q->where('type', $type))
                ->with(['beds' => fn ($q) => $q->where('is_active', true)->orderBy('bed_number')])
                ->orderBy('name')
                ->get();

            $totalAll = 0;
            $availAll = 0;
            $occAll = 0;
            $maintAll = 0;
            $resAll = 0;
            $wardRows = [];

            foreach ($wards as $ward) {
                $beds = $ward->beds;
                $total = $beds->count();
                $available = $beds->where('status', Bed::STATUS_AVAILABLE)->values();
                $occupiedCount = $beds->where('status', Bed::STATUS_OCCUPIED)->count();
                $maintenanceCount = $beds->where('status', Bed::STATUS_MAINTENANCE)->count();
                $reservedCount = $beds->where('status', Bed::STATUS_RESERVED)->count();
                $availableCount = $available->count();

                $totalAll += $total;
                $availAll += $availableCount;
                $occAll += $occupiedCount;
                $maintAll += $maintenanceCount;
                $resAll += $reservedCount;

                $wardRows[] = [
                    'ward_id' => $ward->id,
                    'code' => $ward->code,
                    'name' => $ward->name,
                    'type' => $ward->type,
                    'floor' => $ward->floor,
                    'daily_rate' => $ward->daily_rate,
                    'counts' => [
                        'total' => $total,
                        'available' => $availableCount,
                        'occupied' => $occupiedCount,
                        'maintenance' => $maintenanceCount,
                        'reserved' => $reservedCount,
                    ],
                    'occupancy_rate_percent' => $total > 0 ? round(($occupiedCount / $total) * 100, 1) : 0.0,
                    'available_beds' => $available->map(fn (Bed $b) => [
                        'id' => $b->id,
                        'bed_number' => $b->bed_number,
                        'status' => $b->status,
                        'notes' => $b->notes,
                    ])->all(),
                ];
            }

            return [
                'summary' => [
                    'total_beds' => $totalAll,
                    'available_beds' => $availAll,
                    'occupied_beds' => $occAll,
                    'maintenance_beds' => $maintAll,
                    'reserved_beds' => $resAll,
                ],
                'wards' => $wardRows,
            ];
        });
    }
}
