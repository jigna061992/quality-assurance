<x-layouts.app :title="match ($onlyStatus) { null => 'User Management', \App\Enums\AccountStatus::Active => 'Active Users', default => 'Inactive Users' }">
    <x-page-header :subtitle="'Employees of '.auth()->user()->industryTemplate->name.'. Approve them and assign the role that decides which modules they can open.'" />

    @include('users.partials.count-cards')

    <x-panel>
        <form method="GET" action="{{ url()->current() }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Name, employee ID or email">
            </x-form-field>
            <x-form-field label="Role" name="role_id">
                <select class="field" id="role_id" name="role_id">
                    <option value="">All</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected(request('role_id') == $role->id)>{{ $role->name }}</option>
                    @endforeach
                </select>
            </x-form-field>
            @foreach ($onlyStatus ? [] : ['approval_status' => ['Approval', \App\Enums\ApprovalStatus::cases()], 'account_status' => ['Account', \App\Enums\AccountStatus::cases()]] as $name => [$label, $statuses])
                <x-form-field :$label :$name>
                    <select class="field" id="{{ $name }}" name="{{ $name }}">
                        <option value="">All</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected(request($name) === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
            @endforeach
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'role_id', 'approval_status', 'account_status']))
                    <a href="{{ url()->current() }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>

        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Employee ID</th>
                        <th scope="col">Name</th>
                        <th scope="col">Email</th>
                        <th scope="col">Phone</th>
                        <th scope="col">Industry</th>
                        <th scope="col">Role</th>
                        <th scope="col">Approval</th>
                        <th scope="col">Account</th>
                        <th scope="col">Registered</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td class="whitespace-nowrap">{{ $user->employee_id ?? '–' }}</td>
                            <td class="min-w-32 font-medium">{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td class="whitespace-nowrap">{{ $user->phone ?? '–' }}</td>
                            <td class="whitespace-nowrap">{{ auth()->user()->industryTemplate->name }}</td>
                            <td class="whitespace-nowrap">{{ $user->roles->pluck('name')->join(', ') ?: '–' }}</td>
                            <td><x-status-badge :status="$user->approval_status" /></td>
                            <td><x-status-badge :status="$user->account_status" /></td>
                            <td class="whitespace-nowrap">{{ $user->created_at?->format('d M Y') ?? '–' }}</td>
                            <td class="actions"><a href="{{ route('users.show', $user) }}" class="font-medium whitespace-nowrap hover:text-accent">{{ $user->approval_status === \App\Enums\ApprovalStatus::Pending ? 'Review' : 'Manage' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-10 text-center text-muted">No employees match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($users->hasPages())
            <div class="border-t border-line p-4">{{ $users->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
