<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Concerns\BelongsToIndustry;
use App\Models\Concerns\IsMasterRecord;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What to check in the final inspection of a product. Written only by InspectionPlanService, which
 * keeps one active plan per product.
 */
#[Fillable(['code', 'name', 'item_id', 'description', 'status', 'created_by', 'updated_by'])]
class InspectionPlan extends Model
{
    use BelongsToIndustry, IsMasterRecord;

    protected $attributes = [
        'stage' => 'final',
        'status' => RecordStatus::Active->value,
    ];

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return HasMany<InspectionPlanItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InspectionPlanItem::class)->orderBy('line_number');
    }

    /**
     * Whether a submitted inspection used this plan.
     */
    public function isReferenced(): bool
    {
        return Inspection::where('inspection_plan_id', $this->id)->exists();
    }
}
