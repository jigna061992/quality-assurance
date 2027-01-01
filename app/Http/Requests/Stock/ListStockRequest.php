<?php

namespace App\Http\Requests\Stock;

use App\Enums\BatchStatus;
use App\Enums\MaterialRequestStatus;
use App\Enums\StockEntryType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the stock, batch, transaction and request lists.
 */
class ListStockRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'low' => ['nullable', 'boolean'],
            'level' => ['nullable', Rule::in(['low', 'out'])],
            'batch_status' => ['nullable', Rule::enum(BatchStatus::class)],
            'expiring' => ['nullable', 'boolean'],
            'entry_type' => ['nullable', Rule::enum(StockEntryType::class)],
            'request_status' => ['nullable', Rule::enum(MaterialRequestStatus::class)],
        ];
    }

    /**
     * Return to the unfiltered list instead of the previous page.
     */
    protected function getRedirectUrl(): string
    {
        return $this->url();
    }
}
