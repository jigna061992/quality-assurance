<?php

namespace App\Http\Requests;

use App\Enums\BomStatus;
use App\Models\Bom;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListBOMsRequest extends FormRequest
{
    protected $redirectRoute = 'boms.index';

    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'product_id' => ['nullable', 'integer'],
            'version' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(BomStatus::class)],
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Bom>
     */
    public function boms(): LengthAwarePaginator
    {
        $filters = array_filter($this->validated(), filled(...));

        return Bom::with('product')
            ->withCount(['items', 'routingSteps'])
            ->when($filters['search'] ?? null, fn ($query, string $term) => $query->search($term))
            ->when($filters['product_id'] ?? null, fn ($query, $productId) => $query->where('product_id', $productId))
            ->when($filters['version'] ?? null, fn ($query, $version) => $query->where('version', $version))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();
    }
}
