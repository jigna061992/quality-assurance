<?php

namespace App\Http\Resources;

/**
 * What the script of the schedule board needs to know about a job of ScheduleBoardService.
 */
final class ScheduleJob
{
    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    public static function of(array $job): array
    {
        $slot = $job['slot'];

        return [
            'title' => "{$job['order']->number()} · {$job['step']->process_name}",
            'url' => route('planning.slots.place', $job['step']),
            'canPlace' => $job['isOpen'],
            'machineIds' => $job['machineIds'],
            'machineId' => $slot?->machine_id,
            'isScheduled' => $slot !== null,
            'start' => $slot !== null && $slot->isValid() ? $slot->start_at->format('Y-m-d\TH:i') : null,
            'end' => $slot !== null && $slot->isValid() ? $slot->end_at->format('Y-m-d\TH:i') : null,
            'reason' => $slot?->affected_reason,
            'details' => [
                ...$job['details'],
                ...$slot === null ? [] : [
                    'Machine' => $slot->machine->label(),
                    'Start' => $slot->start_at->format('d M Y H:i'),
                    'End' => $slot->end_at->format('d M Y H:i'),
                ],
                'Schedule status' => $slot?->status->label() ?? 'Unscheduled',
            ],
        ];
    }
}
