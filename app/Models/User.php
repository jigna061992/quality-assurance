<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\ApprovalStatus;
use App\Support\CurrentIndustry;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * Permissions come from the role only, and only while the account is active. The status columns are
 * not fillable: UserAccountService changes them.
 */
#[Fillable(['name', 'employee_id', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const ADMINISTRATOR = 'Administrator';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use HasRoles {
        assignRole as private attachRole;
        removeRole as private detachRole;
        hasPermissionTo as private roleHasPermissionTo;
        scopePermission as private scopeRolePermission;
    }

    /**
     * Every permission check of the application ends here: routes, API, buttons and menu.
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        return $this->isActive() && $this->roleHasPermissionTo($permission, $guardName);
    }

    /**
     * syncRoles() ends here too.
     */
    public function assignRole(...$roles): static
    {
        return $this->attachRole($this->rolesOfOwnIndustry($roles))->copyRoleToColumn();
    }

    public function removeRole(...$role): static
    {
        return $this->detachRole(...$role)->copyRoleToColumn();
    }

    /**
     * Users with the permission; users of a deactivated account do not have any.
     */
    public function scopePermission(Builder $query, $permissions, bool $without = false): Builder
    {
        return $this->scopeRolePermission($query, $permissions, $without)
            ->ofCurrentIndustry()
            ->when(! $without, fn (Builder $query) => $query->where('approval_status', ApprovalStatus::Approved)->where('account_status', AccountStatus::Active));
    }

    public function isActive(): bool
    {
        return $this->industry_template_id !== null && $this->approval_status === ApprovalStatus::Approved && $this->account_status === AccountStatus::Active;
    }

    public function isDeactivated(): bool
    {
        return $this->account_status === AccountStatus::Inactive;
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole(self::ADMINISTRATOR);
    }

    public function roleName(): string
    {
        return $this->getRoleNames()->join(', ') ?: 'No role assigned';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(self::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rejected_by');
    }

    /**
     * The role column only shows the role in the table; permissions never read it.
     */
    private function copyRoleToColumn(): static
    {
        if ($this->exists) {
            $this->forceFill(['role' => $this->roles()->pluck('name')->join(', ') ?: null])->saveQuietly();
        }

        return $this;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'approval_status' => ApprovalStatus::class,
            'account_status' => AccountStatus::class,
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /**
     * The only industry of the user. Administrators have one too.
     *
     * @return BelongsTo<IndustryTemplate, $this>
     */
    public function industryTemplate(): BelongsTo
    {
        return $this->belongsTo(IndustryTemplate::class);
    }

    #[Scope]
    protected function ofCurrentIndustry(Builder $query): Builder
    {
        return $query->where('industry_template_id', app(CurrentIndustry::class)->id());
    }

    /**
     * Pages about a user only open for users of the same industry.
     */
    public function resolveRouteBinding($value, $field = null): ?static
    {
        return $this->resolveRouteBindingQuery($this->newQuery()->ofCurrentIndustry(), $value, $field)->first();
    }

    /**
     * Every industry has its own roles with the same names, so a name means the role of the user's industry.
     *
     * @param  array<mixed>  $roles
     * @return list<Role>
     */
    private function rolesOfOwnIndustry(array $roles): array
    {
        return array_map(function (mixed $role): Role {
            $role = $role instanceof Role ? $role : Role::where(is_int($role) ? 'id' : 'name', $role)->where('industry_template_id', $this->industry_template_id)->firstOrFail();

            if ($role->industry_template_id !== $this->industry_template_id) {
                throw ValidationException::withMessages(['role_id' => 'This role belongs to another industry.']);
            }

            return $role;
        }, array_values(Arr::flatten($roles)));
    }
}
