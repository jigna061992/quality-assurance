<?php

namespace App\Models;

use App\Models\Concerns\BelongsToIndustry;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * Append-only history of users, master data and stock: rows can be created but never updated or deleted.
 */
#[Fillable(['user_id', 'action', 'record_type', 'record_id', 'record_label', 'old_values', 'new_values'])]
class AuditLog extends Model
{
    use BelongsToIndustry;

    public const UPDATED_AT = null;

    /** Record types of the change history page. Changes of users are only on their own page. */
    public const OPERATIONAL_TYPES = [
        'items' => 'Items', 'machines' => 'Machines', 'machine_types' => 'Machine types', 'machine_groups' => 'Machine groups', 'processes' => 'Processes', 'material_batches' => 'Stock',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The change history cannot be modified.'));
        static::deleting(fn () => throw new LogicException('The change history cannot be deleted.'));
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(string $action, Model $record, string $label, ?array $old, ?array $new, ?int $userId): void
    {
        self::create([
            'user_id' => $userId, 'action' => $action, 'record_type' => $record->getTable(), 'record_id' => $record->getKey(), 'record_label' => Str::limit($label, 250),
            'old_values' => $old, 'new_values' => $new,
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return Str::ucfirst(str_replace('_', ' ', $this->action));
    }

    /**
     * Readable lines such as "Grade: A to B".
     *
     * @return list<string>
     */
    public function changes(): array
    {
        $old = $this->old_values ?? [];
        $new = $this->new_values ?? [];

        return array_map(function (string $field) use ($old, $new): string {
            $label = Str::ucfirst(str_replace('_', ' ', $field));

            return array_key_exists($field, $old)
                ? "{$label}: {$this->display($old[$field])} to {$this->display($new[$field] ?? null)}"
                : "{$label}: {$this->display($new[$field])}";
        }, array_keys([...$old, ...$new]));
    }

    private function display(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '' => 'empty',
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) => implode(', ', $value) ?: 'none',
            is_numeric($value) => Decimal::trim((string) $value),
            default => (string) $value,
        };
    }
}
