<?php

namespace App\Models;

use App\Enums\BomChangeEvent;
use App\Models\Concerns\BelongsToIndustryOfParent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only BOM history: rows can be created but never updated or deleted.
 */
#[Fillable(['changed_by', 'event_type', 'field_name', 'old_value', 'new_value', 'description'])]
class BomChangeLog extends Model
{
    use BelongsToIndustryOfParent;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('BOM change history cannot be modified.'));
        static::deleting(fn () => throw new LogicException('BOM change history cannot be deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => BomChangeEvent::class,
        ];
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    protected static function industryParent(): string
    {
        return 'bom';
    }
}
