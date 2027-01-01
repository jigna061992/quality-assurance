<?php

namespace App\Http\Requests\Stock;

use App\Enums\BatchStatus;
use App\Enums\ItemType;
use App\Enums\MaterialRequestStatus;
use App\Enums\RecordStatus;
use App\Models\Item;
use App\Support\OwnRecord;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class StoreReceiptRequest extends StockMovementRequest
{
    public function rules(): array
    {
        $itemId = $this->integer('item_id');
        $tracksExpiry = Item::whereKey($itemId)->where('tracks_expiry', true)->exists();

        return [
            ...Arr::except($this->movementRules(), 'entry_date'),
            'item_id' => ['bail', 'required', 'integer', OwnRecord::exists('items')->where('type', ItemType::Material->value)->where('status', RecordStatus::Active->value)],
            'batch_number' => ['required', 'string', 'max:100', Rule::unique('material_batches')->where('item_id', $itemId)],
            'received_quantity' => $this->quantityRules(),
            'received_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expiry_date' => [$tracksExpiry ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:received_date'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'purchase_reference' => ['nullable', 'string', 'max:100'],
            'quality_status' => ['required', Rule::enum(BatchStatus::class)->only(BatchStatus::forReceiptBy($this->user()))],
            'material_request_id' => ['bail', 'nullable', 'integer', OwnRecord::exists('material_requests')
                ->where('item_id', $itemId)
                ->whereIn('status', array_column(MaterialRequestStatus::OPEN_FOR_RECEIPT, 'value'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'item_id.exists' => 'Select an active material.',
            'batch_number.unique' => 'This batch number already exists for the material.',
            'expiry_date.required' => 'This material tracks expiry, so enter the expiry date.',
            'material_request_id.exists' => 'Select an approved request for this material.',
        ];
    }
}
