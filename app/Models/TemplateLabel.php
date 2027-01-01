<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an industry calls something: the application says "BOM", a food factory "Recipe / Formula".
 */
#[Fillable(['industry_template_id', 'module', 'field_key', 'display_label'])]
class TemplateLabel extends Model
{
    /**
     * @return BelongsTo<IndustryTemplate, $this>
     */
    public function industryTemplate(): BelongsTo
    {
        return $this->belongsTo(IndustryTemplate::class);
    }
}
