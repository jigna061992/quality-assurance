<?php

namespace App\Http\Requests\Masters;

use App\Enums\ItemType;
use App\Models\BomItem;
use App\Models\Item;
use App\Rules\PlainDecimal;
use App\Support\CurrentIndustry;
use App\Support\UnitConverter;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Creates and updates items.
 */
class StoreItemRequest extends MasterRecordRequest
{
    public const DIMENSION_UNITS = ['mm', 'cm', 'm', 'inch'];

    protected function prepareForValidation(): void
    {
        $this->merge([
            'minimum_stock' => $this->input('minimum_stock') ?? '0',
            'tracks_expiry' => $this->materialsMustTrackExpiry() ?: $this->input('tracks_expiry') ?? false,
        ]);

        // The form always sends a unit, also without a size.
        if ($this->has('dimension_unit') && collect($this->only(['thickness', 'width', 'length']))->every(fn (mixed $size): bool => blank($size))) {
            $this->merge(['dimension_unit' => null]);
        }
    }

    public function rules(): array
    {
        $commonRules = $this->commonRules('items', 'item');
        $size = ['bail', 'nullable', 'numeric', 'gt:0', new PlainDecimal(8, 4)];

        return [
            ...$commonRules,
            'name' => [...$commonRules['name'], $this->uniqueName(...)],
            'type' => ['required', Rule::enum(ItemType::class)],
            'category' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', Rule::in(UnitConverter::units())],
            'material_type' => ['nullable', 'string', 'max:100'],
            'grade' => ['nullable', 'string', 'max:100'],
            'specification' => ['nullable', 'string', 'max:2000'],
            'thickness' => $size,
            'width' => $size,
            'length' => $size,
            'dimension_unit' => ['nullable', 'required_with:thickness,width,length', Rule::in(self::DIMENSION_UNITS)],
            'other_dimensions' => ['nullable', 'string', 'max:255'],
            'minimum_stock' => ['bail', 'numeric', 'min:0', new PlainDecimal(12, 6)],
            'tracks_expiry' => ['boolean'],
        ];
    }

    /**
     * Type, unit and expiry tracking give existing stock and BOM lines their meaning.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        $item = $this->route('item');

        return ! $item instanceof Item ? [] : [
            function (Validator $validator) use ($item): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $hasStock = $item->batches()->exists();
                $lineUnits = BomItem::whereBelongsTo($item)->distinct()->pluck('unit')->merge($item->boms()->distinct()->pluck('unit'));

                if ($this->input('type') !== $item->type->value && ($hasStock || $lineUnits->isNotEmpty())) {
                    $validator->errors()->add('type', 'The type cannot change because the item is used in stock or in a BOM.');
                }

                if ($this->input('unit') !== $item->unit && $hasStock) {
                    $validator->errors()->add('unit', 'The unit cannot change because stock is recorded in it.');
                } elseif ($lineUnits->contains(fn (string $unit): bool => ! UnitConverter::areCompatible($unit, $this->input('unit')))) {
                    $validator->errors()->add('unit', 'The unit must stay convertible to the units used on existing BOMs.');
                }

                if ($this->boolean('tracks_expiry') && ! $item->tracks_expiry && $item->batches()->whereNull('expiry_date')->where('available_quantity', '>', 0)->exists()) {
                    $validator->errors()->add('tracks_expiry', 'Expiry tracking cannot start while batches without an expiry date are in stock.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['unit' => 'unit of measurement', 'minimum_stock' => 'minimum stock level'];
    }

    /**
     * Names of the same item type differ by more than upper and lower case, on every database.
     */
    private function uniqueName(string $attribute, mixed $value, Closure $fail): void
    {
        $isTaken = is_string($value) && Item::whereRaw('lower(name) = ?', [Str::lower($value)])
            ->where('type', $this->string('type')->value())
            ->when($this->route('item'), fn ($query, Item $item) => $query->whereKeyNot($item->id))
            ->exists();

        if ($isTaken) {
            $fail('An item with this name already exists.');
        }
    }

    private function materialsMustTrackExpiry(): bool
    {
        return $this->input('type') === ItemType::Material->value && app(CurrentIndustry::class)->template()?->requiresExpiry();
    }
}
