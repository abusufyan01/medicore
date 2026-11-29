<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Http\Requests\StoreExpenseRequest;
use App\Modules\Billing\Http\Requests\UpdateExpenseRequest;
use App\Modules\Billing\Http\Requests\VoidExpenseRequest;
use App\Modules\Billing\Http\Resources\ExpenseCategoryResource;
use App\Modules\Billing\Http\Resources\ExpenseResource;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseCategory;
use App\Modules\Billing\Services\ExpenseService;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ExpenseService $expenseService,
    ) {}

    public function categories(): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);

        $categories = ExpenseCategory::where('is_active', true)
            ->orderBy('name')
            ->get();

        return ApiResponse::success(ExpenseCategoryResource::collection($categories));
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);

        /** @var array{q?: string, category_id?: int|string, status?: string, from?: string, to?: string, per_page?: int|string} $filters */
        $filters = $request->only(['q', 'category_id', 'status', 'from', 'to', 'per_page']);

        $paginator = $this->expenseService->paginate($filters);

        return ApiResponse::paginated($paginator, ExpenseResource::class);
    }

    public function store(StoreExpenseRequest $request): JsonResponse
    {
        $this->authorize('create', Expense::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{category_id: int|string, title: string, vendor_name?: string|null, amount: float|int|string, expense_date: string, payment_method?: string, reference?: string|null, notes?: string|null} $validated */
        $validated = $request->validated();

        $expense = $this->expenseService->create($validated, $actor, $request->file('attachment'));

        return ApiResponse::created(new ExpenseResource($expense));
    }

    public function show(Expense $expense): JsonResponse
    {
        $this->authorize('view', $expense);

        return ApiResponse::success(new ExpenseResource($expense));
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): JsonResponse
    {
        $this->authorize('update', $expense);

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $updated = $this->expenseService->update($expense, $validated, $request->file('attachment'));

        return ApiResponse::success(new ExpenseResource($updated));
    }

    public function void(VoidExpenseRequest $request, Expense $expense): JsonResponse
    {
        $this->authorize('void', $expense);

        /** @var User $actor */
        $actor = $request->user();
        /** @var string $reason */
        $reason = $request->validated('reason');

        $voided = $this->expenseService->void($expense, $reason, $actor);

        return ApiResponse::success(new ExpenseResource($voided));
    }

    public function downloadAttachment(Expense $expense): StreamedResponse
    {
        $this->authorize('view', $expense);

        if ($expense->attachment_path === null || ! Storage::disk('local')->exists($expense->attachment_path)) {
            throw new DomainException(ErrorCode::NotFound, 'No attachment was found for this expense.');
        }

        return Storage::disk('local')->download(
            $expense->attachment_path,
            $expense->attachment_original_name ?? basename($expense->attachment_path)
        );
    }
}
