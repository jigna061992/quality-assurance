<?php

namespace App\Models;

use App\Models\Concerns\BelongsToIndustry;
use App\Models\Concerns\IsMasterRecord;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\MachineGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['code', 'name', 'description', 'status', 'created_by', 'updated_by'])]
class MachineGroup extends Model
{
    /** @use HasFactory<MachineGroupFactory> */
    use BelongsToIndustry, HasFactory, IsMasterRecord, RecordsChanges;

    /**
     * @return HasMany<RoutingStep, $this>
     */
    public function routingSteps(): HasMany
    {
        return $this->hasMany(RoutingStep::class);
    }

    /**
     * @return HasMany<MachineType, $this>
     */
    public function machineTypes(): HasMany
    {
        return $this->hasMany(MachineType::class);
    }

    /**
     * @return HasManyThrough<Machine, MachineType, $this>
     */
    public function machines(): HasManyThrough
    {
        return $this->hasManyThrough(Machine::class, MachineType::class);
    }
}
