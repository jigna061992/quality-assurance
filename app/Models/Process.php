<?php

namespace App\Models;

use App\Models\Concerns\BelongsToIndustry;
use App\Models\Concerns\IsMasterRecord;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\ProcessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A manufacturing process. Its times are defaults: routing steps copy them when they are
 * added to a BOM, so later changes here never alter an existing routing.
 */
#[Fillable(['code', 'name', 'category', 'description', 'default_machine_type_id', 'default_machine_id', 'default_setup_minutes', 'default_run_minutes_per_piece', 'is_batch_process', 'default_batch_minutes', 'inspection_required', 'inspection_notes', 'status', 'created_by', 'updated_by'])]
class Process extends Model
{
    /** @use HasFactory<ProcessFactory> */
    use BelongsToIndustry, HasFactory, IsMasterRecord, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_machine_type_id' => 'integer',
            'default_machine_id' => 'integer',
            'default_setup_minutes' => 'decimal:4',
            'default_run_minutes_per_piece' => 'decimal:4',
            'is_batch_process' => 'boolean',
            'default_batch_minutes' => 'decimal:4',
            'inspection_required' => 'boolean',
        ];
    }

    /**
     * Compatible machine types. The compatible machine groups are the groups of these types.
     *
     * @return BelongsToMany<MachineType, $this>
     */
    public function machineTypes(): BelongsToMany
    {
        return $this->belongsToMany(MachineType::class)->orderBy('machine_types.code');
    }

    /**
     * @return HasMany<RoutingStep, $this>
     */
    public function routingSteps(): HasMany
    {
        return $this->hasMany(RoutingStep::class);
    }

    /**
     * Load only the machine types and machines that may be selected for a routing step.
     */
    #[Scope]
    protected function withSelectableMachines(Builder $query): Builder
    {
        return $query->with([
            'machineTypes' => fn ($query) => $query->active()->whereHas('machineGroup', fn ($query) => $query->active()),
            'machineTypes.machineGroup',
            'machineTypes.machines' => fn ($query) => $query->active()->orderBy('code'),
        ]);
    }

    /**
     * The machine type suggested for a new routing step: the chosen default, or else the first
     * compatible type. Load the process with withSelectableMachines().
     */
    public function suggestedMachineType(): ?MachineType
    {
        return $this->machineTypes->firstWhere('id', $this->default_machine_type_id) ?? $this->machineTypes->first();
    }

    /**
     * @return Collection<int, MachineGroup>
     */
    public function machineGroups(): Collection
    {
        return $this->machineTypes->map->machineGroup->unique('id')->sortBy('name')->values();
    }
}
