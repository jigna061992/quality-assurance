<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ApprovalStatus;
use App\Models\AuditLog;
use App\Models\IndustryTemplate;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Every change to the status or role of an account.
 *
 * Administrators cannot change their own account, so the one who makes a change always remains. All
 * changes wait for each other, so two administrators cannot remove one another at the same time.
 */
class UserAccountService
{
    /**
     * @return array{total: int, pending: int, active: int, inactive: int} Users of the current industry.
     */
    public function counts(): array
    {
        return [
            'total' => User::ofCurrentIndustry()->count(),
            'pending' => User::ofCurrentIndustry()->where('approval_status', ApprovalStatus::Pending)->count(),
            'active' => User::ofCurrentIndustry()->where('account_status', AccountStatus::Active)->count(),
            'inactive' => User::ofCurrentIndustry()->where('account_status', AccountStatus::Inactive)->count(),
        ];
    }

    /**
     * @throws ValidationException
     */
    public function approve(User $user, Role $role, User $administrator): void
    {
        $this->change('approved', $user, $administrator, function (User $user) use ($role, $administrator): void {
            $this->ensureAssignable($role);

            if ($user->approval_status === ApprovalStatus::Approved) {
                $this->fail('This account is already approved.');
            }

            $user->syncRoles([$role]);
            $user->forceFill([
                'approval_status' => ApprovalStatus::Approved,
                'account_status' => AccountStatus::Active,
                'approved_by' => $administrator->id,
                'approved_at' => now(),
            ])->save();
        });
    }

    /**
     * @throws ValidationException
     */
    public function reject(User $user, User $administrator): void
    {
        $this->change('rejected', $user, $administrator, function (User $user) use ($administrator): void {
            if ($user->approval_status !== ApprovalStatus::Pending) {
                $this->fail('Only a pending registration can be rejected.');
            }

            $user->forceFill(['approval_status' => ApprovalStatus::Rejected, 'rejected_by' => $administrator->id, 'rejected_at' => now()])->save();
        });
    }

    /**
     * @throws ValidationException
     */
    public function changeRole(User $user, Role $role, User $administrator): void
    {
        $this->change('role_changed', $user, $administrator, function (User $user) use ($role): void {
            $this->ensureAssignable($role);
            $this->ensureApproved($user);
            $user->syncRoles([$role]);
        });
    }

    /**
     * The roles of the old industry are removed, and the administrator of the new one has to approve
     * the account. Production records stay in the old industry.
     *
     * @throws ValidationException
     */
    public function moveToIndustry(User $user, IndustryTemplate $industry, User $administrator): void
    {
        $this->change('handed_over', $user, $administrator, function (User $user) use ($industry): void {
            $user->syncRoles([]);
            $user->forceFill([
                'industry_template_id' => $industry->id,
                'approval_status' => ApprovalStatus::Pending,
                'account_status' => AccountStatus::Pending,
                'approved_by' => null,
                'approved_at' => null,
                'rejected_by' => null,
                'rejected_at' => null,
                'remember_token' => Str::random(60),
            ])->save();
        });
    }

    /**
     * @throws ValidationException
     */
    public function activate(User $user, User $administrator): void
    {
        $this->change('activated', $user, $administrator, function (User $user): void {
            $this->ensureApproved($user);

            if ($user->roles->isEmpty()) {
                $this->fail('Assign a role before activating this account.');
            }

            $user->forceFill(['account_status' => AccountStatus::Active])->save();
        });
    }

    /**
     * The new remember token also ends "Keep me signed in" on every device.
     *
     * @throws ValidationException
     */
    public function deactivate(User $user, User $administrator): void
    {
        $this->change('deactivated', $user, $administrator, function (User $user): void {
            $this->ensureApproved($user);
            $user->forceFill(['account_status' => AccountStatus::Inactive, 'remember_token' => Str::random(60)])->save();
        });
    }

    /**
     * @param  string  $action  For the audit log.
     * @param  Closure(User): void  $change  Receives the user as it is after the lock.
     *
     * @throws ValidationException
     */
    private function change(string $action, User $user, User $administrator, Closure $change): void
    {
        DB::transaction(function () use ($action, $user, $administrator, $change): void {
            Role::where('name', User::ADMINISTRATOR)->where('industry_template_id', $administrator->industry_template_id)->lockForUpdate()->firstOrFail();

            // Another administrator may have taken the access away while this request waited.
            if (User::findOrFail($administrator->id)->cannot('users.manage')) {
                abort(403);
            }

            if ($user->is($administrator)) {
                $this->fail('You cannot change your own role or status. Ask another administrator.');
            }

            $user = User::where('industry_template_id', $administrator->industry_template_id)->findOrFail($user->id);
            $old = $this->state($user);
            $change($user);
            $new = $this->state($user);
            AuditLog::record($action, $user, $user->name, array_diff_assoc($old, $new), array_diff_assoc($new, $old), $administrator->id);
        });
    }

    /**
     * @return array<string, ?string>
     */
    private function state(User $user): array
    {
        return [
            'role' => $user->role,
            'approval_status' => $user->approval_status->value,
            'account_status' => $user->account_status->value,
            'industry' => IndustryTemplate::whereKey($user->industry_template_id)->value('name'),
        ];
    }

    /**
     * Administrators are only made with the command user:create-admin.
     */
    private function ensureAssignable(Role $role): void
    {
        if ($role->name === User::ADMINISTRATOR) {
            $this->fail('The Administrator role cannot be assigned here.');
        }
    }

    private function ensureApproved(User $user): void
    {
        if ($user->approval_status !== ApprovalStatus::Approved) {
            $this->fail('Approve this account first.');
        }
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['user' => $message]);
    }
}
