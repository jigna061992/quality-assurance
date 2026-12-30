<?php

namespace App\Http\Requests\Quality;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-type ReportFilters array{date_from?: ?string, date_to?: ?string, search?: ?string, product_id?: ?int, work_order_id?: ?int, lot?: ?string, process?: ?string, machine_id?: ?int, defect_id?: ?int}
 */
class RejectionReportRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|Closure>>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->filled('date_from') && $value < $this->input('date_from')) {
                    $fail('The end of the period cannot be before its start.');
                }
            }],
            'search' => ['nullable', 'string', 'max:100'],
            'product_id' => ['nullable', 'integer'],
            'work_order_id' => ['nullable', 'integer'],
            'lot' => ['nullable', 'string', 'max:20'],
            // A process id, or "general" for defects without a process.
            'process' => ['nullable', 'regex:/\A(\d+|general)\z/'],
            'machine_id' => ['nullable', 'integer'],
            'defect_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * Return to the unfiltered report instead of the previous page.
     */
    protected function getRedirectUrl(): string
    {
        return $this->url();
    }
}
