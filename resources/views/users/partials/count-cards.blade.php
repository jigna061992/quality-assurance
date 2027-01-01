<div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
    <x-stat-card label="Total Employees" icon="users" :href="route('users.index')" :value="$counts['total']" />
    <x-stat-card label="Pending Approvals" icon="inbox" :href="route('users.index', ['approval_status' => 'pending'])" :value="$counts['pending']" />
    <x-stat-card label="Active Users" icon="circle-check" :href="route('users.active')" :value="$counts['active']" />
    <x-stat-card label="Inactive Users" icon="circle-x" :href="route('users.inactive')" :value="$counts['inactive']" />
</div>
