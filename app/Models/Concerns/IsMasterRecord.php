<?php

namespace App\Models\Concerns;

use App\Enums\RecordStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Behaviour shared by master data that has a code, a name and an active/inactive status.
 */
trait IsMasterRecord
{
    protected function initializeIsMasterRecord(): void
    {
        $this->mergeCasts(['status' => RecordStatus::class]);
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), RecordStatus::Active);
    }

    /**
     * @param  array{search?: ?string, status?: ?string}  $filters
     */
    #[Scope]
    protected function matching(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, fn (Builder $query, string $term) => $query->where(fn (Builder $query) => $query
                ->whereLike('code', "%{$term}%")
                ->orWhereLike('name', "%{$term}%")))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status));
    }

    public function isActive(): bool
    {
        return $this->status === RecordStatus::Active;
    }

    public function toggleStatus(User $user): void
    {
        $this->update([
            'status' => $this->isActive() ? RecordStatus::Inactive : RecordStatus::Active,
            'updated_by' => $user->id,
        ]);
    }

    public function label(): string
    {
        return "{$this->code} – {$this->name}";
    }
}
