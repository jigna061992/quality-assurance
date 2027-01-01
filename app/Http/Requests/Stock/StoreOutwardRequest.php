<?php

namespace App\Http\Requests\Stock;

use App\Enums\RecordStatus;
use App\Enums\WorkOrderStatus;
use App\Support\OwnRecord;

/**
 * Material issued to a work order from the Stock Outward page.
 */
class StoreOutwardRequest extends StockMovementRequest
{
    public function rules(): array
    {
        return [
            ...$this->movementRules(),
            'work_order_id' => ['bail', 'required', 'integer', OwnRecord::exists('work_orders')->whereIn('status', array_column(WorkOrderStatus::OPEN_FOR_PRODUCTION, 'value'))],
            'item_id' => ['bail', 'required', 'integer', OwnRecord::exists('items')->where('status', RecordStatus::Active->value)],
            'requested_quantity' => $this->quantityRules(),
            'issued_quantity' => [...$this->quantityRules(), 'lte:requested_quantity'],
        ];
    }

    /**
     * @return array{submission_key: string, entry_date: string, notes?: ?string, requested_quantity: string}
     */
    public function movement(): array
    {
        return [...parent::movement(), 'requested_quantity' => $this->validated('requested_quantity')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'work_order_id.exists' => 'Select a released work order.',
            'item_id.exists' => 'Select an active material.',
            'issued_quantity.lte' => 'The issued quantity cannot be more than the requested quantity.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'work_order_id' => 'work order'];
    }
}
