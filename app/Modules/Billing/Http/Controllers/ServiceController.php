<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Requests\StoreServiceRequest;
use App\Modules\Billing\Http\Requests\UpdateServiceRequest;
use App\Modules\Billing\Http\Resources\ServiceResource;
use App\Modules\Billing\Models\Service;
use App\Modules\Settings\Services\SettingsService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ServiceController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly SettingsService $settingsService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Service::class);

        $perPage = min(max((int) $request->input('per_page', 50), 1), 100);

        $paginator = Service::query()
            ->when($request->filled('q'), function (Builder $query) use ($request): void {
                $term = '%'.trim((string) $request->input('q')).'%';
                $query->where(fn (Builder $q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->when($request->filled('category'), fn (Builder $query) => $query->where('category', (string) $request->input('category')))
            ->when($request->has('is_active') && $request->input('is_active') !== '', function (Builder $query) use ($request): void {
                $active = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($active !== null) {
                    $query->where('is_active', $active);
                }
            })
            ->orderBy('category')
            ->orderBy('name')
            ->paginate($perPage);

        return ApiResponse::paginated($paginator, ServiceResource::class);
    }

    public function store(StoreServiceRequest $request): JsonResponse
    {
        $this->authorize('create', Service::class);

        /** @var array{code: string, name: string, category: string, price: numeric-string|int|float, tax_rate?: numeric-string|int|float, description?: string|null, is_active?: bool} $validated */
        $validated = $request->validated();

        $defaultTax = $this->settingsService->getFloat('billing.default_tax_rate', 0.0);

        $service = Service::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'price' => number_format((float) $validated['price'], 2, '.', ''),
            'tax_rate' => number_format((float) ($validated['tax_rate'] ?? $defaultTax), 2, '.', ''),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return ApiResponse::created(new ServiceResource($service));
    }

    public function show(Service $service): JsonResponse
    {
        $this->authorize('view', $service);

        return ApiResponse::success(new ServiceResource($service));
    }

    public function update(UpdateServiceRequest $request, Service $service): JsonResponse
    {
        $this->authorize('update', $service);

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        if (isset($validated['code']) && is_string($validated['code'])) {
            $validated['code'] = strtoupper(trim($validated['code']));
        }
        if (isset($validated['name']) && is_string($validated['name'])) {
            $validated['name'] = trim($validated['name']);
        }
        if (isset($validated['price']) && is_numeric($validated['price'])) {
            $validated['price'] = number_format((float) $validated['price'], 2, '.', '');
        }
        if (isset($validated['tax_rate']) && is_numeric($validated['tax_rate'])) {
            $validated['tax_rate'] = number_format((float) $validated['tax_rate'], 2, '.', '');
        }

        $service->fill($validated);
        $service->save();

        return ApiResponse::success(new ServiceResource($service));
    }

    public function destroy(Service $service): Response
    {
        $this->authorize('delete', $service);

        $service->delete();

        return ApiResponse::noContent();
    }
}
