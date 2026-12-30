<?php

namespace App\Http\Requests\WorkOrders;

use App\Enums\WorkOrderStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the work order lists.
 */
class ListWorkOrdersRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(WorkOrderStatus::class)],
            'customer' => ['nullable', 'string', 'max:255'],
            'product_id' => ['nullable', 'integer'],
            'due_until' => ['nullable', 'date_format:Y-m-d'],
            'late' => ['nullable', 'boolean'],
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
