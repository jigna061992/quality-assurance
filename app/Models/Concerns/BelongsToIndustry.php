<?php

namespace App\Models\Concerns;

use App\Models\IndustryTemplate;
use App\Support\CurrentIndustry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Records of one industry. Every query, route binding included, only finds those of the current
 * industry, and new records get it. A request can never choose the industry: the column is not fillable.
 */
trait BelongsToIndustry
{
    protected static function bootBelongsToIndustry(): void
    {
        static::addGlobalScope('industry', fn (Builder $query) => $query->where($query->qualifyColumn('industry_template_id'), app(CurrentIndustry::class)->id()));
    }

    /**
     * Not a model event, because seeders mute those.
     *
     * @param  Builder<static>  $query
     */
    protected function performInsert(Builder $query): bool
    {
        $this->setAttribute('industry_template_id', $this->getAttributes()['industry_template_id'] ?? app(CurrentIndustry::class)->id());

        return parent::performInsert($query);
    }

    /**
     * @return BelongsTo<IndustryTemplate, $this>
     */
    public function industryTemplate(): BelongsTo
    {
        return $this->belongsTo(IndustryTemplate::class);
    }
}
