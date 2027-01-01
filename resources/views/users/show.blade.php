@use('App\Enums\ApprovalStatus')
@use('App\Support\PermissionCatalog')
@php
    $isOwn = $user->is(auth()->user());
    $isApproved = $user->approval_status === ApprovalStatus::Approved;
    $selectedRoleId = (int) old('role_id', $user->roles->first()?->id);
@endphp
<x-layouts.app :title="$user->name">
    <x-page-header subtitle="The role decides which modules this employee sees and what they can do there.">
        <a href="{{ route('users.index') }}" class="btn">Back to list</a>
    </x-page-header>
    <x-form-errors />

    <x-panel title="Employee">
        <x-slot:actions>
            <span class="flex flex-wrap gap-2"><x-status-badge :status="$user->approval_status" /><x-status-badge :status="$user->account_status" /></span>
        </x-slot:actions>
        <dl class="grid grid-cols-2 gap-4 p-4 text-sm lg:grid-cols-4">
            <div><dt class="text-muted">Employee ID</dt><dd class="pt-1 break-words">{{ $user->employee_id ?? '–' }}</dd></div>
            <div><dt class="text-muted">Email</dt><dd class="pt-1 break-words">{{ $user->email }}</dd></div>
            <div><dt class="text-muted">Phone</dt><dd class="pt-1 break-words">{{ $user->phone ?? '–' }}</dd></div>
            <div><dt class="text-muted">Industry</dt><dd class="pt-1 font-medium">{{ auth()->user()->industryTemplate->name }}</dd></div>
            <div><dt class="text-muted">Current role</dt><dd class="pt-1 font-medium">{{ $user->roles->pluck('name')->join(', ') ?: 'No role assigned' }}</dd></div>
            <div><dt class="text-muted">Registered</dt><dd class="pt-1">{{ $user->created_at?->format('d M Y') ?? '–' }}</dd></div>
            @if ($user->approved_at)
                <div><dt class="text-muted">Approved</dt><dd class="pt-1">{{ $user->approved_at->format('d M Y') }}{{ $user->approver ? ' by '.$user->approver->name : '' }}</dd></div>
            @endif
            @if ($user->rejected_at)
                <div><dt class="text-muted">Rejected</dt><dd class="pt-1">{{ $user->rejected_at->format('d M Y') }}{{ $user->rejecter ? ' by '.$user->rejecter->name : '' }}</dd></div>
            @endif
        </dl>
    </x-panel>

    @if ($isOwn)
        <p class="rounded-lg border border-line bg-surface px-4 py-3 text-sm">This is your own account. Only another administrator can change its role or status.</p>
    @endif

    <x-panel title="Role and module access">
        @unless ($isOwn)
            <form method="POST" action="{{ $isApproved ? route('users.role', $user) : route('users.approve', $user) }}" class="flex flex-wrap items-end gap-4 border-b border-line p-4" data-confirm="{{ $isApproved ? "Change the role of {$user->name}?" : "Approve {$user->name} with the selected role?" }}">
                @csrf
                @if ($isApproved)
                    @method('PUT')
                @endif
                <x-form-field label="Role" name="role_id" class="w-full sm:w-72">
                    <select class="field" id="role_id" name="role_id" required data-role-select>
                        <option value="">Select a role</option>
                        @foreach ($roles->where('name', '!=', \App\Models\User::ADMINISTRATOR) as $role)
                            <option value="{{ $role->id }}" @selected($selectedRoleId === $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <button class="btn btn-primary">{{ $isApproved ? 'Save role' : 'Approve and activate' }}</button>
            </form>
        @endunless
        <p class="p-4 text-sm text-muted" data-role-access="" @if ($selectedRoleId) hidden @endif>Select a role to see which modules it opens.</p>
        @foreach ($roles as $role)
            <div class="relative overflow-x-auto" data-role-access="{{ $role->id }}" @if ($selectedRoleId !== $role->id) hidden @endif>
                <table class="data-table">
                    <caption class="sr-only">Access of the role {{ $role->name }}</caption>
                    <thead><tr><th scope="col">Module</th><th scope="col">What {{ $role->name }} can do</th></tr></thead>
                    <tbody>
                        @foreach (PermissionCatalog::accessOf($role) as $module => $actions)
                            <tr>
                                <td class="font-medium whitespace-nowrap">@term($module)</td>
                                @if ($actions === [])
                                    <td class="text-muted">No access</td>
                                @else
                                    <td>@term(implode(', ', $actions))</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    </x-panel>

    @if (! $isOwn && $user->approval_status !== ApprovalStatus::Rejected)
        <x-panel title="Account">
            <div class="flex flex-wrap items-center justify-between gap-4 p-4">
                @if (! $isApproved)
                    <p class="text-sm text-muted">A rejected employee cannot open the application. You can still approve the account later.</p>
                    <form method="POST" action="{{ route('users.reject', $user) }}" data-confirm="Reject the registration of {{ $user->name }}?">
                        @csrf
                        <button class="btn text-danger">Reject registration</button>
                    </form>
                @elseif ($user->isActive())
                    <p class="text-sm text-muted">Deactivating signs the employee out and blocks the account. All production records are kept.</p>
                    <form method="POST" action="{{ route('users.deactivate', $user) }}" data-confirm="Deactivate the account of {{ $user->name }}?">
                        @csrf
                        <button class="btn text-danger">Deactivate account</button>
                    </form>
                @else
                    <p class="text-sm text-muted">This account is deactivated. The employee cannot sign in.</p>
                    <form method="POST" action="{{ route('users.activate', $user) }}">
                        @csrf
                        <button class="btn btn-primary">Activate account</button>
                    </form>
                @endif
            </div>
        </x-panel>
    @endif

    @if (! $isOwn && $otherIndustries->isNotEmpty())
        <x-panel title="Industry">
            <form method="POST" action="{{ route('users.industry', $user) }}" class="flex flex-wrap items-end gap-4 p-4" data-confirm="Hand {{ $user->name }} over to another industry? All roles here are removed.">
                @csrf
                @method('PUT')
                <x-form-field label="Hand over to" name="industry_template_id" class="w-full sm:w-72">
                    <select class="field" id="industry_template_id" name="industry_template_id" required>
                        <option value="">Select an industry</option>
                        @foreach ($otherIndustries as $industry)
                            <option value="{{ $industry->id }}">{{ $industry->name }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <button class="btn text-danger">Hand over</button>
                <p class="w-full text-sm text-muted">An employee works in one industry only. The roles here are removed, all production records stay here, and the administrator of the other industry approves the account and assigns a role.</p>
            </form>
        </x-panel>
    @endif

    <x-panel title="History">
        <x-change-table :logs="$history" :show-record="false" />
    </x-panel>
</x-layouts.app>
