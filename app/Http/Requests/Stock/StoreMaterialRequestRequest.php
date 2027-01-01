<?php

namespace App\Http\Requests\Stock;

use App\Enums\ItemType;
use App\Enums\MaterialRequestStatus;
use App\Enums\RecordStatus;
use App\Rules\PlainDecimal;
use App\Support\OwnRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMaterialRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'item_id' => ['bail', 'required', 'integer', OwnRecord::exists('items')->where('type', ItemType::Material->value)->where('status', RecordStatus::Active->value)],
            'required_quantity' => ['bail', 'required', 'numeric', 'gt:0', new PlainDecimal(12, 6)],
            'required_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'bom_id' => ['nullable', 'integer', OwnRecord::exists('boms')],
            'reason' => ['required', 'string', 'max:1000'],
            'status' => ['required', Rule::enum(MaterialRequestStatus::class)->only([MaterialRequestStatus::Draft, MaterialRequestStatus::Pending])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'item_id.exists' => 'Select an active material.',
            'required_date.after_or_equal' => 'The required date cannot be in the past.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['item_id' => 'material', 'bom_id' => 'BOM'];
    }
}
