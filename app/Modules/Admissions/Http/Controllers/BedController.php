<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Http\Requests\StoreBedRequest;
use App\Modules\Admissions\Http\Requests\UpdateBedRequest;
use App\Modules\Admissions\Http\Resources\BedResource;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Services\BedAvailabilityService;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BedController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly BedAvailabilityService $availabilityService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Bed::class);

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $paginator = Bed::query()
            ->with('ward')
            ->when($request->filled('ward_id'), fn (Builder $q) => $q->where('ward_id', (int) $request->input('ward_id')))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', (string) $request->input('status')))
            ->when($request->has('is_active'), fn (Builder $q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('ward_id')
            ->orderBy('bed_number')
            ->paginate($perPage);

        return ApiResponse::paginated($paginator, BedResource::class);
    }

    public function availability(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Bed::class);

        $wardId = $request->filled('ward_id') ? (int) $request->input('ward_id') : null;
        $type = $request->filled('type') ? (string) $request->input('type') : null;

        return ApiResponse::success(
            $this->availabilityService->getAvailabilityByWard($wardId, $type)
        );
    }

    public function store(StoreBedRequest $request): JsonResponse
    {
        $this->authorize('create', Bed::class);

        $bed = Bed::create($request->validated());

        $this->availabilityService::clearCache();
        $bed->load('ward');

        return ApiResponse::created(new BedResource($bed));
    }

    public function show(Bed $bed): JsonResponse
    {
        $this->authorize('view', $bed);

        $bed->load('ward');

        return ApiResponse::success(new BedResource($bed));
    }

    public function update(UpdateBedRequest $request, Bed $bed): JsonResponse
    {
        $this->authorize('update', $bed);

        $bed->update($request->validated());

        $this->availabilityService::clearCache();
        $bed->load('ward');

        return ApiResponse::success(new BedResource($bed));
    }

    public function destroy(Bed $bed): Response
    {
        $this->authorize('delete', $bed);

        if ($bed->status === Bed::STATUS_OCCUPIED) {
            throw new DomainException(
                ErrorCode::InvalidState,
                'Cannot delete a bed that is currently occupied.'
            );
        }

        $bed->delete();

        $this->availabilityService::clearCache();

        return ApiResponse::noContent();
    }
}
