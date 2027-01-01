<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Records that have the industry of their parent, such as the steps of a work order. Queries only
 * find those whose parent belongs to the current industry.
 */
trait BelongsToIndustryOfParent
{
    /**
     * Relation to the parent.
     */
    abstract protected static function industryParent(): string;

    protected static function bootBelongsToIndustryOfParent(): void
    {
        static::addGlobalScope('industry', fn (Builder $query) => $query->whereHas(static::industryParent()));
    }
}
