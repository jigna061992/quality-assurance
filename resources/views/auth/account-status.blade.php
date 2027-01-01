@php($isRejected = $user->approval_status === \App\Enums\ApprovalStatus::Rejected)
<x-layouts.guest :title="$isRejected ? 'Registration rejected' : 'Waiting for approval'">
    <x-auth-heading :title="$isRejected ? 'Registration rejected' : 'Waiting for approval'" />
    <x-panel>
        <div class="flex flex-col gap-4 p-6 text-sm">
            <p>{{ $isRejected
                ? 'Your registration was not approved. Please contact your administrator.'
                : 'Your account has been registered successfully and is awaiting administrator approval. Please contact your administrator.' }}</p>
            <dl class="grid grid-cols-2 gap-4 border-y border-line py-4">
                <div><dt class="text-muted">Name</dt><dd class="pt-1 break-words">{{ $user->name }}</dd></div>
                <div><dt class="text-muted">Industry</dt><dd class="pt-1 break-words">{{ $user->industryTemplate?->name ?? '–' }}</dd></div>
                <div><dt class="text-muted">Employee ID</dt><dd class="pt-1 break-words">{{ $user->employee_id ?? '–' }}</dd></div>
            </dl>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn w-full justify-center"><x-icon name="log-out" size="size-4" /> Logout</button>
            </form>
        </div>
    </x-panel>
</x-layouts.guest>
