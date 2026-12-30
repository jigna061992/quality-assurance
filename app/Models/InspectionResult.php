<?php

namespace App\Models;

use App\Enums\ParameterType;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One checked sample, with a copy of the plan line it was checked against. Never changed afterwards.
 */
#[Fillable(['line_number', 'parameter', 'type', 'unit', 'minimum', 'maximum', 'sample_number', 'measured_value', 'answer', 'passed', 'created_by'])]
class InspectionResult extends Model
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
            'measured_value' => 'decimal:6',
            'answer' => 'boolean',
            'passed' => 'boolean',
        ];
    }

    public function isMeasured(): bool
    {
        return $this->type === ParameterType::Measured;
    }

    public function value(): string
    {
        return $this->isMeasured() ? Decimal::trim($this->measured_value) : ($this->answer ? 'Yes' : 'No');
    }
}
