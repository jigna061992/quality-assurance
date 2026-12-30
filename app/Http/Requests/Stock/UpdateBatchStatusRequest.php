<?php

namespace App\Http\Requests\Stock;

use App\Enums\BatchStatus;
use Illuminate\Validation\Rule;

class UpdateBatchStatusRequest extends StockMovementRequest
{
    protected $errorBag = 'quality';

    /**
     * Quality staff and store staff may both change a status; BatchStatus decides which ones.
     */
    public function authorize(): bool
    {
        return $this->user()->canAny(['stock.update_quality', 'stock.manage']);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['entry_date' => today()->toDateString()]);
    }

    public function rules(): array
    {
        return [
            ...$this->movementRules(),
            'quality_status' => ['required', Rule::enum(BatchStatus::class)],
        ];
    }
}
