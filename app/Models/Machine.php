<?php

namespace App\Models;

use App\Enums\MachineAvailability;
use App\Models\Concerns\BelongsToIndustry;
use App\Models\Concerns\IsMasterRecord;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\MachineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A physical machine in the factory. Its machine group is the group of its type.
 */
#[Fillable(['machine_type_id', 'code', 'name', 'description', 'specifications', 'capacity', 'capacity_unit', 'availability', 'status', 'created_by', 'updated_by'])]
class Machine extends Model
{
    /** @use HasFactory<MachineFactory> */
    use BelongsToIndustry, HasFactory, IsMasterRecord, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity' => 'decimal:6',
            'availability' => MachineAvailability::class,
        ];
    }

    /**
     * @return BelongsTo<MachineType, $this>
     */
    public function machineType(): BelongsTo
    {
        return $this->belongsTo(MachineType::class);
    }

    /**
     * Whether a BOM, process, work order or the planning uses this machine.
     */
    public function isReferenced(): bool
    {
        return collect([
            'routing_steps' => 'machine_id',
            'processes' => 'default_machine_id',
            'work_order_steps' => 'machine_id',
            'production_entries' => 'machine_id',
            'schedule_slots' => 'machine_id',
            'schedule_changes' => 'machine_id',
            'calendar_exceptions' => 'machine_id',
        ])->contains(fn (string $column, string $table): bool => DB::table($table)->where($column, $this->id)->exists())
            || ScheduleChange::where('previous_machine_id', $this->id)->exists();
    }
}
