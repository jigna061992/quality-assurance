<?php

namespace App\Http\Requests\Masters;

use App\Enums\ItemType;
use Illuminate\Validation\Rule;

class ListItemsRequest extends ListMasterRecordsRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'type' => ['nullable', Rule::enum(ItemType::class)],
            'category' => ['nullable', 'string', 'max:100'],
        ];
    }
}
