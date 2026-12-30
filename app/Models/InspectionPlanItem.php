<?php

namespace App\Models;

use App\Enums\ParameterType;
use App\Support\Decimal;
use App\Support\UnitConverter;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One parameter of an inspection plan.
 */
#[Fillable(['line_number', 'parameter', 'type', 'unit', 'minimum', 'maximum', 'sample_size', 'created_by', 'updated_by'])]
class InspectionPlanItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ParameterType::class,
            'minimum' => 'decimal:6',
            'maximum' => 'decimal:6',
            'sample_size' => 'integer',
        ];
    }

    public function isMeasured(): bool
    {
        return $this->type === ParameterType::Measured;
    }

    /**
     * Samples to check: never more than there are pieces.
     */
    public function samplesFor(string $quantity, string $unit): int
    {
        return UnitConverter::isCounted($unit) ? max(1, min($this->sample_size, (int) $quantity)) : $this->sample_size;
    }

    /**
     * Both limits belong to the accepted range. A yes/no check passes with "yes".
     */
    public function passes(string $value): bool
    {
        return $this->isMeasured()
            ? bccomp($value, $this->minimum, 6) >= 0 && bccomp($value, $this->maximum, 6) <= 0
            : $value === '1';
    }

    public function limits(): string
    {
        return $this->isMeasured() ? trim(Decimal::trim($this->minimum).' to '.Decimal::trim($this->maximum)." {$this->unit}") : 'Yes';
    }
}
