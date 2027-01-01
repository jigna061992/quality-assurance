<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Support\Arr;

/**
 * Master records whose creation, changes and deletion go to the audit log.
 */
trait RecordsChanges
{
    protected static function bootRecordsChanges(): void
    {
        static::created(fn (self $record) => $record->audit('created', null, array_filter($record->auditable($record->getAttributes()), fn (mixed $value): bool => $value !== null)));
        static::updated(function (self $record): void {
            $new = $record->auditable($record->getChanges());

            if ($new !== []) {
                $action = array_keys($new) === ['status'] ? ($record->isActive() ? 'activated' : 'deactivated') : 'updated';
                $record->audit($action, Arr::map($new, fn (mixed $value, string $field): mixed => $record->getRawOriginal($field)), $new);
            }
        });
        static::deleted(fn (self $record) => $record->audit('deleted', $record->auditable($record->getAttributes()), null));
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function audit(string $action, ?array $old, ?array $new): void
    {
        AuditLog::record($action, $this, $this->label(), $old, $new, auth()->id() ?? $this->updated_by);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function auditable(array $attributes): array
    {
        return Arr::except($attributes, ['id', 'industry_template_id', 'created_by', 'updated_by', 'created_at', 'updated_at']);
    }
}
