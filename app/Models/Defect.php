<?php

namespace App\Models;

use App\Models\Concerns\BelongsToIndustry;
use App\Models\Concerns\IsMasterRecord;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'process_id', 'description', 'status', 'created_by', 'updated_by'])]
class Defect extends Model
{
    use BelongsToIndustry, IsMasterRecord;

    /**
     * The process that causes it; null for a general defect.
     *
     * @return BelongsTo<Process, $this>
     */
    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }

    /**
     * @return HasMany<InspectionDefect, $this>
     */
    public function rejections(): HasMany
    {
        return $this->hasMany(InspectionDefect::class);
    }
}
