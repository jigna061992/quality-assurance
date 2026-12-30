<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change of the schedule: who moved which step, from when to when. Never updated or deleted.
 */
#[Fillable(['work_order_id', 'work_order_step_id', 'action', 'machine_id', 'previous_machine_id', 'previous_start_at', 'new_start_at', 'previous_end_at', 'new_end_at', 'reason', 'changed_by'])]
class ScheduleChange extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_start_at' => 'immutable_datetime',
            'new_start_at' => 'immutable_datetime',
            'previous_end_at' => 'immutable_datetime',
            'new_end_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
