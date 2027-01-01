<x-layouts.app title="My Profile">
    <x-page-header subtitle="Your account and the role that decides what you can open." />
    <x-panel class="max-w-2xl">
        <div class="flex items-center gap-4 border-b border-line p-4 sm:p-6">
            <x-avatar :name="auth()->user()->name" size="size-14 text-lg" />
            <p class="min-w-0 text-lg font-semibold break-words">{{ auth()->user()->name }}</p>
        </div>
        <dl class="grid gap-4 p-4 text-sm sm:grid-cols-2 sm:p-6">
            <div><dt class="text-muted">Employee ID</dt><dd class="pt-1 break-words">{{ auth()->user()->employee_id ?? '–' }}</dd></div>
            <div><dt class="text-muted">Phone</dt><dd class="pt-1 break-words">{{ auth()->user()->phone ?? '–' }}</dd></div>
            <div><dt class="text-muted">Email</dt><dd class="pt-1 break-words">{{ auth()->user()->email }}</dd></div>
            <div><dt class="text-muted">Industry</dt><dd class="pt-1">{{ auth()->user()->industryTemplate->name }}</dd></div>
            <div><dt class="text-muted">Role</dt><dd class="pt-1">{{ auth()->user()->getRoleNames()->join(', ') ?: 'No role assigned' }}</dd></div>
        </dl>
    </x-panel>
</x-layouts.app>
