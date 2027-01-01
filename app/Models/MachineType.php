<?php

namespace App\Models;

use App\Enums\MachineAvailability;
use App\Models\Concerns\BelongsToIndustry;
use App\Models\Concerns\IsMasterRecord;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\MachineTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of machine from the catalogue. Installed factory machines are Machine records.
 */
#[Fillable(['machine_group_id', 'code', 'name', 'description', 'capacity', 'capacity_unit', 'default_availability', 'status', 'created_by', 'updated_by'])]
class MachineType extends Model
{
    /** @use HasFactory<MachineTypeFactory> */
    use BelongsToIndustry, HasFactory, IsMasterRecord, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity' => 'decimal:6',
            'default_availability' => MachineAvailability::class,
        ];
    }

    /**
     * @return BelongsTo<MachineGroup, $this>
     */
    public function machineGroup(): BelongsTo
    {
        return $this->belongsTo(MachineGroup::class);
    }

    /**
     * @return HasMany<Machine, $this>
     */
    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }

    /**
     * @return BelongsToMany<Process, $this>
     */
    public function processes(): BelongsToMany
    {
        return $this->belongsToMany(Process::class);
    }
}
