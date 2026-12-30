<?php

namespace App\Http\Requests\WorkOrders;

use App\Enums\WorkOrderStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Hold, resume, cancel, complete and close. WorkOrderService decides which change is possible.
 */
class ChangeStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $isFinishing = in_array($this->input('status'), [WorkOrderStatus::Completed->value, WorkOrderStatus::Closed->value], true);

        return $this->user()->can($isFinishing ? 'work_orders.close' : 'work_orders.release');
    }

    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(WorkOrderStatus::class)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
