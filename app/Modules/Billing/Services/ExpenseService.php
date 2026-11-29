<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Expense;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ExpenseService
{
    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    /**
     * @param  array{q?: string, category_id?: int|string, status?: string, from?: string, to?: string, per_page?: int|string}  $filters
     * @return LengthAwarePaginator<int, Expense>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return Expense::query()
            ->with('category')
            ->when(
                isset($filters['q']) && trim((string) $filters['q']) !== '',
                function (Builder $query) use ($filters): void {
                    $term = '%'.trim((string) $filters['q']).'%';
                    $query->where(fn (Builder $q) => $q
                        ->where('expense_number', 'like', $term)
                        ->orWhere('title', 'like', $term)
                        ->orWhere('vendor_name', 'like', $term)
                        ->orWhere('reference', 'like', $term));
                }
            )
            ->when(
                isset($filters['category_id']) && $filters['category_id'] !== '',
                fn (Builder $query) => $query->where('category_id', (int) $filters['category_id'])
            )
            ->when(
                isset($filters['status']) && $filters['status'] !== '',
                fn (Builder $query) => $query->where('status', (string) $filters['status'])
            )
            ->when(
                isset($filters['from']) && $filters['from'] !== '',
                fn (Builder $query) => $query->whereDate('expense_date', '>=', (string) $filters['from'])
            )
            ->when(
                isset($filters['to']) && $filters['to'] !== '',
                fn (Builder $query) => $query->whereDate('expense_date', '<=', (string) $filters['to'])
            )
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * @param  array{
     *   category_id: int|string,
     *   title: string,
     *   vendor_name?: string|null,
     *   amount: float|int|string,
     *   expense_date: string,
     *   payment_method?: string,
     *   reference?: string|null,
     *   notes?: string|null
     * }  $data
     */
    public function create(array $data, User $actor, ?UploadedFile $attachment = null): Expense
    {
        return DB::transaction(function () use ($data, $actor, $attachment): Expense {
            $attachmentMeta = $this->storePrivateAttachment($attachment);

            $expense = Expense::create([
                'expense_number' => $this->sequenceGenerator->next('expense'),
                'category_id' => (int) $data['category_id'],
                'recorded_by' => $actor->id,
                'title' => trim($data['title']),
                'vendor_name' => isset($data['vendor_name']) && trim($data['vendor_name']) !== '' ? trim($data['vendor_name']) : null,
                'amount' => number_format((float) $data['amount'], 2, '.', ''),
                'expense_date' => $data['expense_date'],
                'payment_method' => $data['payment_method'] ?? 'cash',
                'reference' => isset($data['reference']) && trim($data['reference']) !== '' ? trim($data['reference']) : null,
                'status' => Expense::STATUS_RECORDED,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'attachment_path' => $attachmentMeta['path'],
                'attachment_original_name' => $attachmentMeta['original_name'],
                'attachment_mime' => $attachmentMeta['mime'],
            ]);

            return $expense->load('category');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, array $data, ?UploadedFile $attachment = null): Expense
    {
        return DB::transaction(function () use ($expense, $data, $attachment): Expense {
            /** @var Expense $locked */
            $locked = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Voided expenses are locked and cannot be modified.'
                );
            }

            if (isset($data['category_id'])) {
                $locked->category_id = (int) $data['category_id'];
            }
            if (isset($data['title']) && is_string($data['title'])) {
                $locked->title = trim($data['title']);
            }
            if (array_key_exists('vendor_name', $data)) {
                $locked->vendor_name = is_string($data['vendor_name']) && trim($data['vendor_name']) !== ''
                    ? trim($data['vendor_name'])
                    : null;
            }
            if (isset($data['amount']) && is_numeric($data['amount'])) {
                $locked->amount = number_format((float) $data['amount'], 2, '.', '');
            }
            if (isset($data['expense_date']) && is_string($data['expense_date'])) {
                $locked->expense_date = Carbon::parse($data['expense_date']);
            }
            if (isset($data['payment_method']) && is_string($data['payment_method'])) {
                $locked->payment_method = $data['payment_method'];
            }
            if (array_key_exists('reference', $data)) {
                $locked->reference = is_string($data['reference']) && trim($data['reference']) !== ''
                    ? trim($data['reference'])
                    : null;
            }
            if (array_key_exists('notes', $data)) {
                $locked->notes = is_string($data['notes']) && trim($data['notes']) !== ''
                    ? trim($data['notes'])
                    : null;
            }

            if ($attachment !== null) {
                $oldPath = $locked->attachment_path;
                $meta = $this->storePrivateAttachment($attachment);
                $locked->attachment_path = $meta['path'];
                $locked->attachment_original_name = $meta['original_name'];
                $locked->attachment_mime = $meta['mime'];

                if ($oldPath !== null && Storage::disk('local')->exists($oldPath)) {
                    Storage::disk('local')->delete($oldPath);
                }
            }

            $locked->save();

            return $locked->load('category');
        });
    }

    public function void(Expense $expense, string $reason, User $actor): Expense
    {
        return DB::transaction(function () use ($expense, $reason, $actor): Expense {
            /** @var Expense $locked */
            $locked = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'This expense has already been voided.'
                );
            }

            $locked->status = Expense::STATUS_VOIDED;
            $locked->voided_by = $actor->id;
            $locked->voided_at = now();
            $locked->void_reason = trim($reason);
            $locked->save();

            return $locked->load('category');
        });
    }

    /**
     * @return array{path: string|null, original_name: string|null, mime: string|null}
     */
    private function storePrivateAttachment(?UploadedFile $file): array
    {
        if ($file === null) {
            return ['path' => null, 'original_name' => null, 'mime' => null];
        }

        $directory = 'private/expenses/'.now()->format('Y/m');
        $storedPath = $file->store($directory, 'local');

        return [
            'path' => $storedPath !== false ? $storedPath : null,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
        ];
    }
}
