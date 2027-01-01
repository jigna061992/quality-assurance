<?php

namespace App\Http\Controllers\Users;

use App\Enums\AccountStatus;
use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\AssignRoleRequest;
use App\Http\Requests\Users\ListUsersRequest;
use App\Http\Requests\Users\MoveToIndustryRequest;
use App\Models\AuditLog;
use App\Models\IndustryTemplate;
use App\Models\User;
use App\Services\UserAccountService;
use App\Support\CurrentIndustry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(private UserAccountService $accounts) {}

    /**
     * All users, or only one status on the Active Users and Inactive Users pages. Registrations that
     * wait for a decision come first.
     */
    public function index(ListUsersRequest $request, ?string $onlyStatus = null): View
    {
        $filters = $request->validated();
        $accountStatus = $onlyStatus ?? $filters['account_status'] ?? null;

        return view('users.index', [
            'users' => User::ofCurrentIndustry()->with('roles')
                ->when($filters['search'] ?? null, fn ($query, string $search) => $query->whereAny(['name', 'employee_id', 'email'], 'like', '%'.addcslashes($search, '%_\\').'%'))
                ->when($filters['role_id'] ?? null, fn ($query, $roleId) => $query->whereHas('roles', fn ($query) => $query->whereKey($roleId)))
                ->when($filters['approval_status'] ?? null, fn ($query, string $status) => $query->where('approval_status', $status))
                ->when($accountStatus, fn ($query, string $status) => $query->where('account_status', $status))
                ->orderByRaw('case when approval_status = ? then 0 else 1 end', [ApprovalStatus::Pending->value])
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'roles' => $this->roles()->get(),
            'counts' => $this->accounts->counts(),
            'onlyStatus' => $onlyStatus === null ? null : AccountStatus::from($onlyStatus),
        ]);
    }

    public function show(User $user): View
    {
        return view('users.show', [
            'user' => $user->load(['roles', 'approver', 'rejecter']),
            'roles' => $this->roles()->with('permissions')->get(),
            'history' => AuditLog::with('user')->where('record_type', 'users')->where('record_id', $user->id)->latest('id')->limit(20)->get(),
            'otherIndustries' => IndustryTemplate::where('is_active', true)->whereKeyNot($user->industry_template_id)->orderBy('id')->get(),
        ]);
    }

    public function approve(AssignRoleRequest $request, User $user): RedirectResponse
    {
        $role = $request->role();
        $this->accounts->approve($user, $role, $request->user());

        return back()->with('success', "{$user->name} is approved as {$role->name} and can use the application now.");
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        $this->accounts->reject($user, $request->user());

        return back()->with('success', "The registration of {$user->name} was rejected.");
    }

    public function updateRole(AssignRoleRequest $request, User $user): RedirectResponse
    {
        $role = $request->role();
        $this->accounts->changeRole($user, $role, $request->user());

        return back()->with('success', "{$user->name} now has the role {$role->name}.");
    }

    /**
     * For an employee who chose the wrong industry or moves to another one.
     */
    public function moveToIndustry(MoveToIndustryRequest $request, User $user): RedirectResponse
    {
        $industry = $request->industry();
        $this->accounts->moveToIndustry($user, $industry, $request->user());

        return redirect()->route('users.index')->with('success', "{$user->name} was handed over to {$industry->name}. The administrator there has to approve the account and assign a role.");
    }

    public function activate(Request $request, User $user): RedirectResponse
    {
        $this->accounts->activate($user, $request->user());

        return back()->with('success', "The account of {$user->name} is active.");
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->accounts->deactivate($user, $request->user());

        return back()->with('success', "The account of {$user->name} is deactivated. Existing records are kept.");
    }

    /**
     * @return Builder<Role>
     */
    private function roles(): Builder
    {
        return Role::where('industry_template_id', app(CurrentIndustry::class)->id())->orderBy('id');
    }
}
