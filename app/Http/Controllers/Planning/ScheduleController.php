<?php

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Http\Requests\Planning\PlaceStepRequest;
use App\Http\Requests\Planning\ShowPlanRequest;
use App\Models\WorkOrderStep;
use App\Services\Planning\ScheduleBoardService;
use App\Services\Planning\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public static function affectedMessage(int $count): string
    {
        return trans_choice(':count scheduled job no longer fits. It is|:count scheduled jobs no longer fit. They are', $count)
            .' in the Maintenance Affected list of the Schedule Board and must be scheduled again.';
    }

    public function index(ShowPlanRequest $request, ScheduleBoardService $board): View
    {
        return view('planning.schedule', [
            ...$board->board($request->from(), $request->numberOfDays()),
            'from' => $request->from(),
            'numberOfDays' => $request->numberOfDays(),
            'canEdit' => $request->user()->can('planning.schedule'),
        ]);
    }

    public function place(PlaceStepRequest $request, WorkOrderStep $step, ScheduleService $schedule): JsonResponse
    {
        $input = $request->validated();
        $slot = $schedule->place(
            $step,
            (int) $input['machine_id'],
            CarbonImmutable::parse($input['start_at']),
            isset($input['end_at']) ? CarbonImmutable::parse($input['end_at']) : null,
            (bool) ($input['allow_carry_over'] ?? false),
            $request->user(),
        );
        $order = $step->workOrder;
        $message = "{$step->process_name} of {$order->number()} is scheduled on {$slot->machine->label()} from {$slot->start_at->format(ScheduleService::TIME_FORMAT)} to {$slot->end_at->format(ScheduleService::TIME_FORMAT)}.";

        if ($slot->end_at->startOfDay() > $order->due_date) {
            $message .= " This is after the due date, {$order->due_date->format('d M Y')}. The order is in the Late List.";
        }

        return response()->json(['message' => $message, 'data' => ['start_at' => $slot->start_at->format('Y-m-d\TH:i'), 'end_at' => $slot->end_at->format('Y-m-d\TH:i'), 'machine_id' => $slot->machine_id]]);
    }

    public function remove(Request $request, WorkOrderStep $step, ScheduleService $schedule): JsonResponse
    {
        $schedule->remove($step, $request->user());

        return response()->json(['message' => "{$step->process_name} of {$step->workOrder->number()} was removed from the schedule."]);
    }
}
