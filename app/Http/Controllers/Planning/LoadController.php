<?php

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Http\Requests\Planning\ShowPlanRequest;
use App\Models\Machine;
use App\Services\Planning\MachineLoadService;
use App\Support\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class LoadController extends Controller
{
    public function __invoke(ShowPlanRequest $request, MachineLoadService $load): View
    {
        $from = $request->from();
        $days = array_map(fn (int $offset): CarbonImmutable => $from->addDays($offset), range(0, $request->numberOfDays() - 1));
        $calendar = WorkingCalendar::current();
        $machines = Machine::active()->with('machineType.machineGroup')->orderBy('code')->get();

        return view('planning.load', [
            'machines' => $machines,
            'days' => $days,
            'loads' => $load->forDays($calendar, $machines, $days),
            'calendar' => $calendar,
            'from' => $from,
            'numberOfDays' => $request->numberOfDays(),
        ]);
    }
}
