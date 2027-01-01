<?php

namespace App\Http\Requests\WorkOrders;

use App\Enums\WorkOrderPriority;
use App\Enums\WorkOrderType;
use App\Models\CustomField;
use App\Rules\PlainDecimal;
use App\Support\CustomValues;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates and updates draft work orders. WorkOrderService checks the product and its active BOM.
 */
class StoreWorkOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        $forCustomer = Rule::requiredIf($this->input('order_type') === WorkOrderType::Customer->value);

        return [
            'order_type' => ['required', Rule::enum(WorkOrderType::class)],
            'customer_name' => [$forCustomer, 'nullable', 'string', 'max:255'],
            'customer_order_number' => [$forCustomer, 'nullable', 'string', 'max:100'],
            'product_id' => ['required', 'integer'],
            'order_quantity' => ['bail', 'required', 'numeric', 'gt:0', new PlainDecimal(9, 6)],
            'extra_quantity' => ['bail', 'nullable', 'numeric', 'min:0', new PlainDecimal(9, 6)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'priority' => ['required', Rule::enum(WorkOrderPriority::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...CustomValues::rules(CustomField::WORK_ORDER),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...CustomValues::attributes(CustomField::WORK_ORDER), 'product_id' => 'product', 'start_date' => 'planned start date'];
    }
}
