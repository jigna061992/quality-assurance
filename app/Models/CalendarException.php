<?php

namespace App\Models;

use App\Enums\CalendarExceptionType;
use App\Models\Concerns\BelongsToIndustry;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A holiday (one calendar day, all machines) or a period in which one machine is unavailable.
 */
#[Fillable(['type', 'machine_id', 'name', 'description', 'start_at', 'end_at', 'created_by', 'updated_by'])]
class CalendarException extends Model
{
    use BelongsToIndustry;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CalendarExceptionType::class,
            'start_at' => 'immutable_datetime',
            'end_at' => 'immutable_datetime',
        ];
    }

    #[Scope]
    protected function holidays(Builder $query): Builder
    {
        return $query->where('type', CalendarExceptionType::Holiday);
    }

    #[Scope]
    protected function unavailability(Builder $query): Builder
    {
        return $query->where('type', CalendarExceptionType::Unavailable);
    }

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function isHoliday(): bool
    {
        return $this->type === CalendarExceptionType::Holiday;
    }
}
