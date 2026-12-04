<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Http\Requests\StoreWardRequest;
use App\Modules\Admissions\Http\Requests\UpdateWardRequest;
use App\Modules\Admissions\Http\Resources\WardResource;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\Ward;
use App\Modules\Admissions\Services\BedAvailabilityService;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WardController
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Ward::class);

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $q = trim((string) $request->input('q', ''));

        $paginator = Ward::query()
            ->withCount([
                'beds',
                'beds as available_beds_count' => fn (Builder $b) => $b->where('status', Bed::STATUS_AVAILABLE)->where('is_active', true),
            ])
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $sub) => $sub
                ->where('code', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")))
            ->when($request->filled('type'), fn (Builder $query) => $query->where('type', (string) $request->input('type')))
            ->when($request->has('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate($perPage);

        return ApiResponse::paginated($paginator, WardResource::class);
    }

    public function store(StoreWardRequest $request): JsonResponse
    {
        $this->authorize('create', Ward::class);

        $ward = Ward::create($request->validated());

        BedAvailabilityService::clearCache();

        return ApiResponse::created(new WardResource($ward));
    }

    public function show(Ward $ward): JsonResponse
    {
        $this->authorize('view', $ward);

        $ward->load('beds');

        return ApiResponse::success(new WardResource($ward));
    }

    public function update(UpdateWardRequest $request, Ward $ward): JsonResponse
    {
        $this->authorize('update', $ward);

        $ward->update($request->validated());

        BedAvailabilityService::clearCache();

        return ApiResponse::success(new WardResource($ward));
    }

    public function destroy(Ward $ward): Response
    {
        $this->authorize('delete', $ward);

        if ($ward->beds()->exists()) {
            throw new DomainException(
                ErrorCode::InvalidState,
                'Cannot delete a ward that still has beds assigned to it.'
            );
        }

        $ward->delete();

        BedAvailabilityService::clearCache();

        return ApiResponse::noContent();
    }
}
