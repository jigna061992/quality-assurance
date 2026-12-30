<?php

namespace Database\Seeders;

use App\Enums\CalendarExceptionType;
use App\Models\CalendarException;
use App\Models\Item;
use App\Models\Machine;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Planning\ScheduleService;
use App\Services\WorkOrders\WorkOrderService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * Sample stock orders for SB-10 with a schedule from the next Monday on: a normal day, an
 * overloaded day, a late order, a job hit by maintenance and an order that is due soon.
 * Existing orders are not touched. Does nothing outside local and testing.
 */
class DemoScheduleSeeder extends Seeder
{
    private const NOTE = 'Planning demo: ';

    public function run(WorkOrderService $workOrders, ScheduleService $schedule): void
    {
        if (! app()->environment('local', 'testing') || WorkOrder::where('notes', 'like', self::NOTE.'%')->exists()) {
            return;
        }

        $this->call(DemoPlanningSeeder::class);

        $user = User::where('email', 'planner@example.test')->firstOrFail();
        $product = Item::where('code', 'SB-10')->firstOrFail();

        if ($product->activeBom === null) {
            $this->command?->warn('SB-10 has no active BOM. Activate one first.');

            return;
        }

        $monday = CarbonImmutable::parse(today()->next('Monday')->toDateString());
        $order = function (string $note, string $quantity, CarbonImmutable $dueDate) use ($workOrders, $product, $user): WorkOrder {
            $order = $workOrders->create([
                'order_type' => 'stock', 'product_id' => $product->id, 'order_quantity' => $quantity, 'extra_quantity' => '0', 'priority' => 'normal',
                'start_date' => today()->toDateString(), 'due_date' => $dueDate->toDateString(), 'notes' => self::NOTE.$note,
            ], $user);
            $workOrders->release($order, $product->activeBom->id, 'Planning demo', $user);

            return $order;
        };

        $this->place($schedule, $order('normal load', '200', $monday->addDays(10)), [$monday, $monday->addDay(), $monday->addDays(2)], $user);
        $this->place($schedule, $order('overloaded machine, finishes late', '525', $monday->addDays(3)), [$monday->addDay(), $monday->addDays(3), $monday->addDays(5)], $user);
        $this->place($schedule, $order('job affected by maintenance', '100', $monday->addDays(12)), [$monday->addDays(3)], $user);
        $order('due soon, not scheduled', '50', CarbonImmutable::parse(today()->addDay()->toDateString()));

        $machine = Machine::where('code', 'CNC-01')->firstOrFail();
        $schedule->changeResources(fn () => CalendarException::create([
            'type' => CalendarExceptionType::Unavailable, 'machine_id' => $machine->id, 'name' => 'Laser head service',
            'start_at' => $monday->addDays(3)->setTime(9, 0), 'end_at' => $monday->addDays(3)->setTime(11, 0), 'created_by' => $user->id, 'updated_by' => $user->id,
        ]), $machine->id, $user);
    }

    /**
     * Place the first steps at 08:00 of the given days. A time that is taken is left to the planner.
     *
     * @param  list<CarbonImmutable>  $days
     */
    private function place(ScheduleService $schedule, WorkOrder $order, array $days, User $user): void
    {
        $machines = Machine::with('machineType')->whereIn('code', array_keys(DemoPlanningSeeder::MACHINES))->get();

        foreach ($order->steps()->get()->take(count($days))->values() as $index => $step) {
            $machine = $machines->first($step->accepts(...));

            try {
                if ($machine !== null) {
                    $schedule->place($step->setRelation('workOrder', $order), $machine->id, $days[$index]->setTime(8, 0), null, true, $user);
                }
            } catch (ValidationException $exception) {
                $this->command?->warn($exception->getMessage());
            }
        }
    }
}
