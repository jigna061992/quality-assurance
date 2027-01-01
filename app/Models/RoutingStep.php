<?php

namespace App\Models;

use App\Models\Concerns\BelongsToIndustryOfParent;
use App\Support\Decimal;
use Database\Factories\RoutingStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Name and times are a snapshot taken from the process master, adjustable per BOM.
 * Steps created before the process master existed have no process.
 */
#[Fillable(['step_number', 'process_id', 'process_name', 'machine_group_id', 'machine_type_id', 'machine_id', 'setup_minutes', 'run_minutes_per_piece', 'batch_minutes', 'inspection_required', 'operation_description', 'created_by', 'updated_by'])]
class RoutingStep extends Model
{
    /** @use HasFactory<RoutingStepFactory> */
    use BelongsToIndustryOfParent, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step_number' => 'integer',
            'process_id' => 'integer',
            'machine_group_id' => 'integer',
            'machine_type_id' => 'integer',
            'machine_id' => 'integer',
            'setup_minutes' => 'decimal:4',
            'run_minutes_per_piece' => 'decimal:4',
            'batch_minutes' => 'decimal:4',
            'inspection_required' => 'boolean',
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
     * @return BelongsTo<Process, $this>
     */
    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }

    /**
     * @return BelongsTo<MachineType, $this>
     */
    public function machineType(): BelongsTo
    {
        return $this->belongsTo(MachineType::class);
    }

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /**
     * @return BelongsTo<MachineGroup, $this>
     */
    public function machineGroup(): BelongsTo
    {
        return $this->belongsTo(MachineGroup::class);
    }

    /**
     * @return HasMany<BomItem, $this>
     */
    public function bomItems(): HasMany
    {
        return $this->hasMany(BomItem::class);
    }

    protected static function industryParent(): string
    {
        return 'bom';
    }

    /**
     * Values of the step as the routing form shows them.
     *
     * @return array<string, mixed>
     */
    public function formValues(): array
    {
        return [
            ...$this->only(['id', 'step_number', 'process_id', 'process_name', 'machine_group_id', 'machine_type_id', 'machine_id', 'inspection_required', 'operation_description']),
            'setup_minutes' => Decimal::trim($this->setup_minutes),
            'run_minutes_per_piece' => Decimal::trim($this->run_minutes_per_piece),
            'batch_minutes' => Decimal::trim($this->batch_minutes),
        ];
    }
}
