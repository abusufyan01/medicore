<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Controllers;

use App\Modules\Consultations\Http\Requests\StoreMedicineRequest;
use App\Modules\Consultations\Http\Requests\UpdateMedicineRequest;
use App\Modules\Consultations\Http\Resources\MedicineResource;
use App\Modules\Consultations\Models\Medicine;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MedicineController
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Medicine::class);

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $q = trim((string) $request->input('q', ''));

        $paginator = Medicine::query()
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $sub) => $sub
                ->where('code', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('generic_name', 'like', "%{$q}%")
                ->orWhere('drug_class', 'like', "%{$q}%")))
            ->when($request->has('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate($perPage);

        return ApiResponse::paginated($paginator, MedicineResource::class);
    }

    public function store(StoreMedicineRequest $request): JsonResponse
    {
        $this->authorize('create', Medicine::class);

        $medicine = Medicine::create($request->validated());

        return ApiResponse::created(new MedicineResource($medicine));
    }

    public function show(Medicine $medicine): JsonResponse
    {
        $this->authorize('view', $medicine);

        return ApiResponse::success(new MedicineResource($medicine));
    }

    public function update(UpdateMedicineRequest $request, Medicine $medicine): JsonResponse
    {
        $this->authorize('update', $medicine);

        $medicine->update($request->validated());

        return ApiResponse::success(new MedicineResource($medicine));
    }

    public function destroy(Medicine $medicine): Response
    {
        $this->authorize('delete', $medicine);

        $medicine->delete();

        return ApiResponse::noContent();
    }
}
