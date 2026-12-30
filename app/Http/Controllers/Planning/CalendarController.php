<?php

namespace App\Http\Controllers\Planning;

use App\Enums\CalendarExceptionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Planning\HolidayRequest;
use App\Http\Requests\Planning\ShiftRequest;
use App\Http\Requests\Planning\UnavailabilityRequest;
use App\Models\CalendarException;
use App\Models\Machine;
use App\Models\Shift;
use App\Services\Planning\ScheduleService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Shifts, holidays and machine unavailability. Every change checks the existing schedule.
 */
class CalendarController extends Controller
{
    public function __construct(private ScheduleService $schedule) {}

    public function index(): View
    {
        return view('planning.calendar', [
            'shifts' => Shift::orderBy('start_time')->get(),
            'holidays' => CalendarException::holidays()->where('end_at', '>', today()->subMonth())->orderBy('start_at')->get(),
            'unavailability' => CalendarException::unavailability()->with('machine')->where('end_at', '>', today()->subMonth())->orderBy('start_at')->get(),
            'machines' => Machine::active()->orderBy('code')->get(),
        ]);
    }

    public function createShift(): View
    {
        return view('planning.shift-form', ['shift' => new Shift]);
    }

    public function storeShift(ShiftRequest $request): RedirectResponse
    {
        return $this->saveShift(new Shift(['created_by' => $request->user()->id]), $request);
    }

    public function editShift(Shift $shift): View
    {
        return view('planning.shift-form', ['shift' => $shift]);
    }

    public function updateShift(ShiftRequest $request, Shift $shift): RedirectResponse
    {
        return $this->saveShift($shift, $request);
    }

    public function storeHoliday(HolidayRequest $request): RedirectResponse
    {
        $input = $request->validated();
        $date = CarbonImmutable::parse($input['date']);

        return $this->change($request, null, "{$date->format('d M Y')} is now a holiday.", fn () => CalendarException::create([
            'type' => CalendarExceptionType::Holiday,
            'name' => $input['name'],
            'description' => $input['description'] ?? null,
            'start_at' => $date,
            'end_at' => $date->addDay(),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]));
    }

    public function storeUnavailability(UnavailabilityRequest $request): RedirectResponse
    {
        $input = $request->validated();
        $machine = Machine::findOrFail($input['machine_id']);

        return $this->change($request, $machine->id, "{$machine->label()} was marked as unavailable.", fn () => CalendarException::create([
            'type' => CalendarExceptionType::Unavailable,
            'machine_id' => $machine->id,
            'name' => $input['reason'],
            'start_at' => $input['start_at'],
            'end_at' => $input['end_at'],
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]));
    }

    public function destroyException(Request $request, CalendarException $exception): RedirectResponse
    {
        return $this->change($request, $exception->machine_id, "{$exception->name} was removed from the calendar.", $exception->delete(...));
    }

    private function saveShift(Shift $shift, ShiftRequest $request): RedirectResponse
    {
        $shift->fill([...$request->validated(), 'updated_by' => $request->user()->id]);

        return $this->change($request, null, "{$shift->name} was saved.", $shift->save(...));
    }

    private function change(Request $request, ?int $machineId, string $message, Closure $change): RedirectResponse
    {
        $affected = $this->schedule->changeResources($change, $machineId, $request->user());
        $response = redirect()->route('planning.calendar')->with('success', $message);

        return $affected === 0 ? $response : $response->with('warning', ScheduleController::affectedMessage($affected));
    }
}
