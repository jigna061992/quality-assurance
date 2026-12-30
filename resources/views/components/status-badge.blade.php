@props(['status'])
<span @class([
    'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap before:size-1.5 before:rounded-full before:bg-current',
    'bg-success/10 text-success' => in_array($status->value, ['active', 'available', 'accepted', 'sufficient', 'received', 'approved', 'completed', 'closed', 'done', 'normal', 'scheduled'], true),
    'bg-warning/10 text-warning' => in_array($status->value, ['draft', 'maintenance', 'pending', 'low', 'quality_hold', 'ordered', 'partially_received', 'on_hold', 'high', 'due_soon', 'awaiting_approval', 'inspect_again'], true),
    'bg-danger/10 text-danger' => in_array($status->value, ['unavailable', 'rejected', 'blocked', 'expired', 'no_stock', 'over', 'affected', 'overdue', 'scheduled_late', 'refused'], true),
    'bg-accent/10 text-accent' => in_array($status->value, ['released', 'in_progress', 'running'], true),
    'bg-slate-100 text-muted' => in_array($status->value, ['inactive', 'cancelled', 'waiting', 'corrected'], true),
])>{{ $status->label() }}</span>
