<?php

namespace App\Models;

use App\Enums\BomStatus;
use App\Enums\ItemType;
use App\Models\Concerns\BelongsToIndustry;
use App\Models\Concerns\HasStock;
use App\Models\Concerns\IsMasterRecord;
use App\Models\Concerns\RecordsChanges;
use App\Support\Decimal;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable(['code', 'name', 'type', 'category', 'material_type', 'grade', 'specification', 'thickness', 'width', 'length', 'dimension_unit', 'other_dimensions', 'unit', 'minimum_stock', 'tracks_expiry', 'description', 'status', 'created_by', 'updated_by'])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use BelongsToIndustry, HasFactory, HasStock, IsMasterRecord, RecordsChanges;

    protected $attributes = [
        'minimum_stock' => '0',
        'tracks_expiry' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'minimum_stock' => 'decimal:6',
            'thickness' => 'decimal:4',
            'width' => 'decimal:4',
            'length' => 'decimal:4',
            'tracks_expiry' => 'boolean',
        ];
    }

    /**
     * BOMs that produce this item.
     *
     * @return HasMany<Bom, $this>
     */
    public function boms(): HasMany
    {
        return $this->hasMany(Bom::class, 'product_id');
    }

    /**
     * @return HasOne<Bom, $this>
     */
    public function activeBom(): HasOne
    {
        return $this->hasOne(Bom::class, 'product_id')->where('status', BomStatus::Active);
    }

    #[Scope]
    protected function products(Builder $query): Builder
    {
        return $query->where('type', ItemType::Product);
    }

    /**
     * Items allowed as BOM components: materials, and products that have an active BOM (subassemblies).
     */
    #[Scope]
    protected function usableAsComponent(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('type', ItemType::Material)
            ->orWhereHas('activeBom'));
    }

    /**
     * For example "Thickness 2 × width 1250 × length 2500 mm".
     */
    public function dimensions(): ?string
    {
        $sizes = array_filter(['thickness' => $this->thickness, 'width' => $this->width, 'length' => $this->length], fn (?string $size): bool => $size !== null);
        $text = implode(' × ', array_map(fn (string $name, string $size): string => "{$name} ".Decimal::trim($size), array_keys($sizes), $sizes));

        return $text === '' ? null : Str::ucfirst("{$text} {$this->dimension_unit}");
    }

    public function isProduct(): bool
    {
        return $this->type === ItemType::Product;
    }
}
