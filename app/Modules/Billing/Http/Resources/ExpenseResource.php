<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing('category');

        return [
            'id' => $this->id,
            'expense_number' => $this->expense_number,
            'category_id' => $this->category_id,
            'category' => [
                'id' => $this->category->id,
                'code' => $this->category->code,
                'name' => $this->category->name,
            ],
            'recorded_by' => $this->recorded_by,
            'voided_by' => $this->voided_by,
            'title' => $this->title,
            'vendor_name' => $this->vendor_name,
            'amount' => $this->amount,
            'expense_date' => $this->expense_date->format('Y-m-d'),
            'payment_method' => $this->payment_method,
            'reference' => $this->reference,
            'status' => $this->status,
            'notes' => $this->notes,
            'has_attachment' => $this->attachment_path !== null,
            'attachment_name' => $this->attachment_original_name,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
