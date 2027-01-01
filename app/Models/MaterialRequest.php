<?php

namespace App\Models;

use App\Enums\MaterialRequestStatus;
use App\Models\Concerns\BelongsToIndustry;
use Database\Factories\MaterialRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Asks the store for more material. It never changes stock: only a receipt does.
 */
#[Fillable(['item_id', 'bom_id', 'required_quantity', 'accepted_stock', 'shortage_quantity', 'required_date', 'reason', 'status', 'requested_by', 'updated_by'])]
class MaterialRequest extends Model
{
    /** @use HasFactory<MaterialRequestFactory> */
    use BelongsToIndustry, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required_quantity' => 'decimal:6',
            'accepted_stock' => 'decimal:6',
            'shortage_quantity' => 'decimal:6',
            'required_date' => 'date:Y-m-d',
            'status' => MaterialRequestStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Bom, $this>
     */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Deliveries recorded for this request.
     *
     * @return HasMany<MaterialBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(MaterialBatch::class);
    }

    public function number(): string
    {
        return 'MR-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * The shortage, or the full quantity when it was requested although stock was sufficient.
     */
    public function quantityToReceive(): string
    {
        return bccomp($this->shortage_quantity, '0', 6) > 0 ? $this->shortage_quantity : $this->required_quantity;
    }
}
