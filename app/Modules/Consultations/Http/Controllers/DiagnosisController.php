<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Controllers;

use App\Modules\Consultations\Http\Resources\DiagnosisResource;
use App\Modules\Consultations\Models\Diagnosis;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiagnosisController
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $q = trim((string) $request->input('q', ''));

        $paginator = Diagnosis::query()
            ->where('is_active', true)
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $sub) => $sub
                ->where('code', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('category', 'like', "%{$q}%")))
            ->orderBy('code')
            ->paginate($perPage);

        return ApiResponse::paginated($paginator, DiagnosisResource::class);
    }
}
