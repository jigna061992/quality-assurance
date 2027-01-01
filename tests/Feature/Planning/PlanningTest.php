<?php

namespace Tests\Feature\Planning;

use App\Enums\MachineAvailability;
use App\Models\CalendarException;
use App\Models\Machine;
use App\Models\MachineType;
use App\Models\ScheduleChange;
use App\Models\ScheduleSlot;
use App\Models\Shift;
use App\Models\WorkOrder;
use App\Support\WorkingCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoPlanningSeeder;
use Database\Seeders\DemoScheduleSeeder;
use Illuminate\Testing\TestResponse;
use Tests\Feature\WorkOrders\WorkOrderTestCase;

/**
 * SB-10 with 30 minutes setup and 1 minute per piece at every step, one machine per step, and a
 * shift of 480 minutes from Monday to Saturday. It is Monday 4 January 2027, 07:00.
 */
class PlanningTest extends WorkOrderTestCase
{
    /** @var array<string, Machine> */
    private array $machines = [];

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-04 07:00');
        $this->bom->routingSteps()->update(['setup_minutes' => '30', 'run_minutes_per_piece' => '1']);
        $this->shift = Shift::create(['name' => 'Day shift', 'start_time' => '08:00', 'end_time' => '16:30', 'break_start' => '12:00', 'break_end' => '12:30', 'working_days' => [1, 2, 3, 4, 5, 6]]);

        foreach ($this->bom->routingSteps as $step) {
            $this->machines[$step->process_name] = $this->machineFor($step->machine_group_id, "M-{$step->process_name}");
        }
    }

    private function machineFor(int $groupId, string $code): Machine
    {
        return Machine::factory()->for(MachineType::factory()->create(['machine_group_id' => $groupId]))->create(['code' => $code]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function place(WorkOrder $order, string $process, string $start, array $overrides = [], string $role = 'Planner'): TestResponse
    {
        return $this->as($role)->putJson("/planning/steps/{$this->step($order, $process)->id}/slot", ['machine_id' => $this->machines[$process]->id, 'start_at' => $start, ...$overrides]);
    }

    private function unavailable(Machine $machine, string $start, string $end): TestResponse
    {
        return $this->as('Planner')->post('/planning/unavailability', ['machine_id' => $machine->id, 'start_at' => $start, 'end_at' => $end, 'reason' => 'Maintenance']);
    }

    private function slot(WorkOrder $order, string $process): ?ScheduleSlot
    {
        return $this->step($order, $process)->scheduleSlot;
    }

    private function assertTimes(string $start, string $end, WorkOrder $order, string $process): void
    {
        $slot = $this->slot($order, $process);
        $this->assertSame([$start, $end], [$slot->start_at->format('Y-m-d H:i'), $slot->end_at->format('Y-m-d H:i')]);
    }

    public function test_shift_minutes_leave_out_breaks_holidays_and_unavailability(): void
    {
        $this->assertSame(480, $this->shift->workingMinutes());
        $machine = $this->machines['Cutting'];
        $available = fn (string $day): int => WorkingCalendar::current()->availableMinutes(CarbonImmutable::parse($day), $machine->id);

        $this->assertSame([480, 0], [$available('2027-01-04'), $available('2027-01-10')]);
        // 11:30 to 13:00 contains the break, so 60 working minutes are lost. The second block overlaps the first.
        $this->unavailable($machine, '2027-01-04T11:30', '2027-01-04T13:00');
        $this->unavailable($machine, '2027-01-04T12:45', '2027-01-04T13:30');
        $this->assertSame(390, $available('2027-01-04'));

        Shift::create(['name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00', 'break_start' => '01:00', 'break_end' => '01:30', 'working_days' => [1]]);
        Shift::create(['name' => 'Overlapping', 'start_time' => '16:00', 'end_time' => '17:00', 'working_days' => [2]]);
        $this->assertSame([390 + 450, 510], [$available('2027-01-04'), $available('2027-01-05')]);
        $this->as('Planner')->post('/planning/holidays', ['name' => 'Day off', 'date' => '2027-01-05']);
        // The night shift stops at midnight before the holiday.
        $this->assertSame([390 + 120, 0], [$available('2027-01-04'), $available('2027-01-05')]);
    }

    public function test_the_example_shows_115_6_percent_load_and_a_red_warning(): void
    {
        $order = $this->released('525');

        $warning = $this->place($order, 'Cutting', '2027-01-04T08:00')->assertUnprocessable()->json('errors.allow_carry_over.0');
        $this->assertStringContainsString('115.6% load on 04 Jan 2027: 555 of 480 minutes', $warning);
        $this->assertDatabaseCount('schedule_slots', 0);
        $this->assertDatabaseCount('schedule_changes', 0);

        $this->place($order, 'Cutting', '2027-01-04T08:00', ['allow_carry_over' => true])->assertOk();
        $this->assertTimes('2027-01-04 08:00', '2027-01-05 09:15', $order, 'Cutting');

        $this->get('/planning/load?from=2027-01-04&days=3')->assertOk()
            ->assertSee(['Over capacity. The work does not fit', '115.6%', 'Required 555 of 480 min', '15.6%', 'Required 75 of 480 min', '(carried over)']);
        $this->get('/dashboard')->assertOk()->assertSeeInOrder(['Machines in use today', '1', 'Machine load today', '38.5%', 'Overloaded machines today', '1']);
    }

    public function test_load_thresholds_and_days_without_capacity(): void
    {
        // 30 + 354 = 384 minutes are exactly 80%.
        $this->place($this->released('353'), 'Cutting', '2027-01-04T08:00')->assertOk();
        $this->place($this->released('354'), 'Cutting', '2027-01-05T08:00')->assertOk();
        $this->place($this->released('450'), 'Cutting', '2027-01-06T08:00')->assertOk();

        $loads = $this->get('/planning/load?from=2027-01-04')->assertOk()->viewData('loads')[$this->machines['Cutting']->id];

        $this->assertSame(
            ['normal 79.8%', 'high 80.0%', 'high 100.0%', 'normal 0.0%', null],
            array_map(fn (string $day): ?string => $loads[$day]['status'] === null ? null : "{$loads[$day]['status']->value} {$loads[$day]['percentLabel']}", ['2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-10']),
        );
    }

    public function test_a_job_pauses_during_breaks_nights_and_sundays(): void
    {
        $order = $this->released('525');

        $this->place($order, 'Cutting', '2027-01-09T11:00', ['allow_carry_over' => true])->assertOk();

        // Saturday 60 + 240 minutes, then 255 on Monday, of which 240 before the break.
        $this->assertTimes('2027-01-09 11:00', '2027-01-11 12:45', $order, 'Cutting');
    }

    public function test_work_cannot_start_outside_working_time(): void
    {
        $order = $this->released('100');
        $this->as('Planner')->post('/planning/holidays', ['name' => 'Harvest festival', 'date' => '2027-01-14'])->assertSessionHasNoErrors();
        $this->unavailable($this->machines['Cutting'], '2027-01-05T10:00', '2027-01-05T12:00');

        foreach (['2027-01-04T07:45' => 'outside the working shifts', '2027-01-04T12:15' => 'during a break', '2027-01-04T16:30' => 'outside', '2027-01-10T09:00' => 'outside', '2027-01-14T09:00' => 'holiday: Harvest festival', '2027-01-05T08:00' => 'unavailable from 05 Jan 2027 10:00', '2027-01-05T11:00' => 'unavailable'] as $start => $message) {
            $this->assertStringContainsString($message, $this->place($order, 'Cutting', $start)->assertUnprocessable()->json('errors.start_at.0'), $start);
        }

        $this->place($order, 'Cutting', '2027-01-05T12:30')->assertOk();
        $this->assertDatabaseCount('schedule_slots', 1);
    }

    public function test_a_step_needs_an_active_available_machine_of_its_group(): void
    {
        $order = $this->released('100');
        $cutting = $this->machines['Cutting'];
        $place = fn (Machine $machine): TestResponse => $this->place($order, 'Cutting', '2027-01-04T08:00', ['machine_id' => $machine->id]);

        $this->assertStringContainsString('needs a machine of', $place($this->machines['Bending'])->assertUnprocessable()->json('errors.machine_id.0'));
        $cutting->update(['status' => 'inactive']);
        $this->assertStringContainsString('is inactive', $place($cutting)->assertUnprocessable()->json('errors.machine_id.0'));
        $cutting->update(['status' => 'active', 'availability' => 'maintenance']);
        $this->assertStringContainsString('is set to Maintenance', $place($cutting)->assertUnprocessable()->json('errors.machine_id.0'));
        $place($this->machineFor($cutting->machineType->machine_group_id, 'M-SECOND'))->assertOk();
    }

    public function test_two_jobs_cannot_overlap_on_one_machine(): void
    {
        [$first, $second] = [$this->released('100'), $this->released('30')];
        $this->place($first, 'Cutting', '2027-01-04T09:00')->assertOk();

        foreach (['08:15', '09:00', '10:00', '11:00'] as $time) {
            $this->assertStringContainsString("with Cutting of {$first->number()}", $this->place($second, 'Cutting', "2027-01-04T{$time}")->assertUnprocessable()->json('errors.start_at.0'));
        }

        // Touching times are no conflict.
        $this->place($second, 'Cutting', '2027-01-04T08:00')->assertOk();
        $this->place($second, 'Cutting', '2027-01-04T11:10')->assertOk();
        // A job that pauses overnight keeps its machine.
        $this->place($first, 'Cutting', '2027-01-04T15:00', ['allow_carry_over' => true])->assertOk();
        $this->place($second, 'Cutting', '2027-01-05T08:00')->assertUnprocessable();
    }

    public function test_steps_follow_the_routing_order(): void
    {
        $order = $this->released('100');

        $this->assertStringContainsString('Schedule Cutting first', $this->place($order, 'Bending', '2027-01-04T08:00')->assertUnprocessable()->json('errors.step.0'));
        $this->place($order, 'Cutting', '2027-01-04T08:00')->assertOk();
        $this->assertStringContainsString('cannot start before Cutting ends on 04 Jan 2027 10:10', $this->place($order, 'Bending', '2027-01-04T10:00')->assertUnprocessable()->json('errors.start_at.0'));
        $this->place($order, 'Bending', '2027-01-04T10:10')->assertOk();
        $this->place($order, 'Bending', '2027-01-04T13:00')->assertOk();
        $this->place($order, 'Bending', '2027-01-04T10:10')->assertOk();
        $this->assertStringContainsString('Bending already starts on', $this->place($order, 'Cutting', '2027-01-04T08:15')->assertUnprocessable()->json('errors.start_at.0'));

        $this->as('Planner')->deleteJson("/planning/steps/{$this->step($order, 'Cutting')->id}/slot")->assertUnprocessable();
        $this->deleteJson("/planning/steps/{$this->step($order, 'Bending')->id}/slot")->assertOk();
        $this->deleteJson("/planning/steps/{$this->step($order, 'Cutting')->id}/slot")->assertOk();
        $this->assertDatabaseCount('schedule_slots', 0);
        $this->assertSame(['scheduled', 'scheduled', 'moved', 'moved', 'removed', 'removed'], ScheduleChange::orderBy('id')->pluck('action')->all());
    }

    public function test_a_completed_step_needs_no_schedule(): void
    {
        $order = $this->released('10');
        $this->progress($order, 'Cutting', '10')->assertSessionHasNoErrors();

        $this->place($order, 'Cutting', '2027-01-04T08:00')->assertUnprocessable()->assertJsonValidationErrors('step');
        $this->place($order, 'Bending', '2027-01-04T08:00')->assertOk();
    }

    public function test_a_job_can_be_stretched_but_not_shortened(): void
    {
        $order = $this->released('100');

        $this->assertStringContainsString('needs 130 minutes, so it cannot end before 04 Jan 2027 10:10', $this->place($order, 'Cutting', '2027-01-04T08:00', ['end_at' => '2027-01-04T10:00'])->assertUnprocessable()->json('errors.end_at.0'));
        $this->place($order, 'Cutting', '2027-01-04T08:00', ['end_at' => '2027-01-04T12:15'])->assertUnprocessable()->assertJsonValidationErrors('end_at');
        $this->place($order, 'Cutting', '2027-01-04T08:00', ['end_at' => '2027-01-04T12:00'])->assertOk();
        $this->assertTimes('2027-01-04 08:00', '2027-01-04 12:00', $order, 'Cutting');
        $this->assertSame('130.0000', $this->slot($order, 'Cutting')->required_minutes);
    }

    public function test_only_released_orders_are_offered_and_accepted(): void
    {
        $draft = $this->draft('100');
        $order = $this->released('100');
        $this->as('Planner')->get('/planning/schedule')->assertOk()->assertSee($order->number())->assertDontSee($draft->number());

        $this->place($order, 'Cutting', '2027-01-04T08:00')->assertOk();
        $this->changeStatus($order, 'on_hold', 'Wait')->assertSessionHasNoErrors();
        $this->place($order, 'Cutting', '2027-01-05T08:00')->assertUnprocessable()->assertJsonValidationErrors('step');

        // A cancelled order gives its machine time back.
        $this->changeStatus($order, 'cancelled', 'Stop')->assertSessionHasNoErrors();
        $this->place($this->released('100'), 'Cutting', '2027-01-04T08:00')->assertOk();
    }

    public function test_every_change_records_old_and_new_times_and_the_user(): void
    {
        $order = $this->released('100');
        $second = $this->machineFor($this->machines['Cutting']->machineType->machine_group_id, 'M-SECOND');
        $this->place($order, 'Cutting', '2027-01-04T08:00')->assertOk();
        $this->place($order, 'Cutting', '2027-01-04T08:00')->assertOk();
        $this->place($order, 'Cutting', '2027-01-05T09:00', ['machine_id' => $second->id], 'Production Manager')->assertOk();

        [$placed, $moved] = ScheduleChange::orderBy('id')->get()->all();
        $this->assertDatabaseCount('schedule_changes', 2);
        $this->assertSame([null, $this->user('Planner')->id], [$placed->previous_start_at, $placed->changed_by]);
        $this->assertSame(
            [$order->id, $this->step($order, 'Cutting')->id, $second->id, $this->machines['Cutting']->id, $this->user('Production Manager')->id],
            [$moved->work_order_id, $moved->work_order_step_id, $moved->machine_id, $moved->previous_machine_id, $moved->changed_by],
        );
        $this->assertSame(
            ['2027-01-04 08:00', '2027-01-05 09:00', '2027-01-04 10:10', '2027-01-05 11:10'],
            array_map(fn (string $field): string => $moved->{$field}->format('Y-m-d H:i'), ['previous_start_at', 'new_start_at', 'previous_end_at', 'new_end_at']),
        );
        $this->assertNotNull($moved->created_at);
    }

    public function test_maintenance_moves_affected_jobs_to_a_separate_list(): void
    {
        [$order, $other] = [$this->released('100'), $this->released('100')];
        $this->place($order, 'Cutting', '2027-01-04T08:00');
        $this->place($order, 'Bending', '2027-01-04T13:00');
        $this->place($other, 'Cutting', '2027-01-05T08:00');

        $this->unavailable($this->machines['Cutting'], '2027-01-04T09:00', '2027-01-04T11:00')->assertSessionHas('warning');

        $slot = $this->slot($order, 'Cutting');
        $this->assertSame(['affected', 'Machine unavailable from 04 Jan 2027 09:00 to 04 Jan 2027 11:00: Maintenance'], [$slot->status->value, $slot->affected_reason]);
        $this->assertTrue($this->slot($other, 'Cutting')->isValid());
        $this->assertDatabaseHas('schedule_changes', ['action' => 'affected', 'work_order_id' => $order->id, 'changed_by' => $this->user('Planner')->id]);
        $this->get('/planning/schedule?from=2027-01-04')->assertOk()
            ->assertSeeInOrder(['Maintenance Affected', $order->number(), 'M-Cutting', 'was 04 Jan 08:00 to 04 Jan 10:10', 'Machine unavailable', 'Cutting must be scheduled first']);

        // Its time no longer counts, and the planner puts it somewhere else.
        $this->place($other, 'Cutting', '2027-01-04T08:00')->assertUnprocessable();
        $this->place($order, 'Cutting', '2027-01-04T11:00')->assertUnprocessable();
        $this->place($order, 'Cutting', '2027-01-04T13:00')->assertUnprocessable();
        $this->as('Planner')->deleteJson("/planning/steps/{$this->step($order, 'Bending')->id}/slot")->assertOk();
        $this->place($order, 'Cutting', '2027-01-04T13:00')->assertOk();
        $this->assertTrue($this->slot($order, 'Cutting')->isValid());
        $this->get('/planning/schedule')->assertDontSee('Maintenance Affected');
        $this->assertDatabaseHas('schedule_changes', ['action' => 'moved', 'previous_start_at' => '2027-01-04 08:00:00', 'new_start_at' => '2027-01-04 13:00:00']);
    }

    public function test_changes_of_machines_holidays_and_shifts_affect_their_jobs(): void
    {
        $order = $this->released('100');
        $status = fn (): string => $this->slot($order, 'Cutting')->status->value;
        $cutting = $this->machines['Cutting'];
        $input = ['code' => $cutting->code, 'name' => $cutting->name, 'machine_type_id' => $cutting->machine_type_id, 'availability' => 'maintenance', 'status' => 'active'];

        $this->place($order, 'Cutting', '2027-01-05T08:00')->assertOk();
        $this->as('Planner')->put("/machines/{$cutting->id}", $input)->assertForbidden();
        $this->as('Production Manager')->put("/machines/{$cutting->id}", $input)->assertSessionHas('warning');
        $this->assertSame('affected', $status());
        $this->put("/machines/{$cutting->id}", ['availability' => 'available'] + $input);
        $this->assertSame(['affected', MachineAvailability::Available], [$status(), $cutting->refresh()->availability]);

        $this->place($order, 'Cutting', '2027-01-05T08:00')->assertOk();
        $this->as('Production Manager')->patch("/machines/{$cutting->id}/status")->assertSessionHas('warning');
        $this->assertSame('affected', $status());
        $this->patch("/machines/{$cutting->id}/status")->assertSessionMissing('warning');

        $this->place($order, 'Cutting', '2027-01-05T08:00')->assertOk();
        $this->post('/planning/holidays', ['name' => 'Festival', 'date' => '2027-01-05'])->assertSessionHas('warning');
        $this->assertSame('Holiday on 05 Jan 2027: Festival', $this->slot($order, 'Cutting')->affected_reason);
        $this->delete('/planning/exceptions/'.CalendarException::sole()->id)->assertSessionHas('success');

        $this->place($order, 'Cutting', '2027-01-05T08:00')->assertOk();
        $shift = ['name' => 'Day shift', 'start_time' => '08:00', 'end_time' => '17:00', 'break_start' => '', 'break_end' => '', 'working_days' => ['1', '2'], 'status' => 'active'];
        $this->put("/planning/shifts/{$this->shift->id}", $shift)->assertSessionMissing('warning');
        $this->assertSame('scheduled', $status());
        $this->put("/planning/shifts/{$this->shift->id}", ['start_time' => '09:00'] + $shift)->assertSessionHas('warning');
        $this->assertSame('The working hours changed.', $this->slot($order, 'Cutting')->affected_reason);
    }

    public function test_late_list_follows_the_schedule(): void
    {
        $order = $this->released('100');
        $order->update(['due_date' => '2027-01-08']);
        $soon = $this->released('10');
        $soon->update(['due_date' => '2027-01-06']);
        $overdue = $this->released('10');
        $overdue->update(['due_date' => '2027-01-02']);
        $rows = fn (): array => $this->as('Planner')->get('/planning/late-orders')->assertOk()->viewData('rows')
            ->map(fn (array $row): array => [$row['order']->id, $row['status']->value, $row['delayDays']])->all();

        $this->assertSame([[$overdue->id, 'overdue', 2], [$soon->id, 'due_soon', 0]], $rows());

        $this->place($order, 'Cutting', '2027-01-11T08:00')->assertOk()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'after the due date, 08 Jan 2027'));
        $this->assertSame([[$order->id, 'scheduled_late', 3], [$overdue->id, 'overdue', 2], [$soon->id, 'due_soon', 0]], $rows());
        $this->get('/planning/late-orders')->assertSee(['11 Jan 2027 10:10', 'The schedule ends after the due date.', 'Not scheduled: Bending, Welding.', 'Due in 2 days.']);

        $this->place($order, 'Cutting', '2027-01-08T08:00')->assertOk();
        $this->assertSame([[$overdue->id, 'overdue', 2], [$soon->id, 'due_soon', 0]], $rows());
    }

    public function test_only_planners_and_production_managers_change_the_plan(): void
    {
        $order = $this->released('100');
        $slot = "/planning/steps/{$this->step($order, 'Cutting')->id}/slot";
        $changes = [['put', $slot], ['delete', $slot], ['post', '/planning/shifts'], ['put', "/planning/shifts/{$this->shift->id}"], ['get', '/planning/shifts/create'], ['post', '/planning/holidays'], ['post', '/planning/unavailability'], ['post', '/machines'], ['delete', "/machines/{$this->machines['Cutting']->id}"]];
        $pages = ['/planning/calendar', '/planning/schedule', '/planning/load', '/planning/late-orders'];

        foreach (['Planner' => [true, true], 'Production Manager' => [true, true], 'Supervisor' => [true, false], 'Quality Manager' => [true, false], 'Inspector' => [false, false], 'Operator' => [false, false]] as $role => [$canView, $canChange]) {
            foreach ($pages as $page) {
                $this->assertSame($canView ? 200 : 403, $this->as($role)->get($page)->status(), "{$role} {$page}");
            }

            foreach ($canChange ? [] : $changes as [$method, $uri]) {
                $this->as($role)->{$method}($uri)->assertForbidden();
            }
        }

        $this->as('Supervisor')->get('/planning/schedule')->assertDontSee('Save schedule');
        $this->place($order, 'Cutting', '2027-01-04T08:00', [], 'Production Manager')->assertOk();
        auth()->logout();
        $this->putJson($slot)->assertUnauthorized();
    }

    public function test_calendar_input_is_validated(): void
    {
        $shift = ['name' => 'Late', 'start_time' => '14:00', 'end_time' => '22:00', 'break_start' => '18:00', 'break_end' => '18:30', 'working_days' => [1], 'status' => 'active'];
        $this->as('Planner');

        foreach ([['end_time' => '14:00'], ['break_start' => '13:00'], ['break_end' => ''], ['working_days' => []], ['working_days' => [8]], ['start_time' => '25:00']] as $invalid) {
            $this->post('/planning/shifts', [...$shift, ...$invalid])->assertSessionHasErrors();
        }

        $this->assertDatabaseCount('shifts', 1);
        $this->post('/planning/shifts', $shift)->assertSessionHasNoErrors();
        $this->get('/planning/calendar')->assertOk()->assertSeeInOrder(['Day shift', 'Mon, Tue, Wed, Thu, Fri, Sat', '480', 'Late', '450']);
        $this->post('/planning/holidays', ['name' => 'A', 'date' => '2027-01-14'])->assertSessionHasNoErrors();
        $this->post('/planning/holidays', ['name' => 'B', 'date' => '2027-01-14'])->assertSessionHasErrorsIn('holiday', 'date');
        $this->unavailable($this->machines['Cutting'], '2027-01-05T12:00', '2027-01-05T10:00')->assertSessionHasErrorsIn('unavailability', 'end_at');
    }

    public function test_only_unused_machines_can_be_deleted(): void
    {
        $order = $this->released('100');
        $this->place($order, 'Cutting', '2027-01-04T08:00');
        $this->as('Planner')->deleteJson("/planning/steps/{$this->step($order, 'Cutting')->id}/slot")->assertOk();

        // The audit still names the machine.
        $this->as('Production Manager')->delete("/machines/{$this->machines['Cutting']->id}")->assertSessionHas('error');
        $this->delete("/machines/{$this->machines['Welding']->id}")->assertSessionHas('success');
        $this->assertDatabaseHas('machines', ['id' => $this->machines['Cutting']->id]);
        $this->assertDatabaseMissing('machines', ['id' => $this->machines['Welding']->id]);
    }

    public function test_board_shows_slots_of_the_period_and_the_job_data(): void
    {
        $order = $this->released('100');
        $this->place($order, 'Cutting', '2027-01-05T08:00');
        $this->progress($order, 'Cutting', '100');

        $response = $this->as('Planner')->get('/planning/schedule?from=2027-01-04&days=3')->assertOk();
        $lane = $response->viewData('lanes')->first(fn (array $lane): bool => $lane['machine']->is($this->machines['Cutting']));

        $unscheduled = $response->viewData('unscheduled');
        $this->assertSame([['Bending', [$this->machines['Bending']->id]], ['Welding', [$this->machines['Welding']->id]]], $unscheduled->map(fn (array $job): array => [$job['step']->process_name, $job['machineIds']])->all());
        // The axis runs from 08:00 to 17:00 with 54 pixels per hour, so Tuesday starts at 486.
        $this->assertEquals([['left' => 486, 'width' => 117]], $lane['jobs'][0]['bars']);
        $this->assertTrue($lane['jobs'][0]['job']['isDone']);
        $this->assertSame([], $this->get('/planning/schedule?from=2027-01-18')->viewData('lanes')->flatMap(fn (array $lane): array => $lane['jobs']->all())->all());
        $this->get('/planning/schedule?days=5')->assertSessionHasErrors('days');
    }

    public function test_demo_seeders_show_every_situation_once(): void
    {
        $this->seed(DatabaseSeeder::class);
        // The BOM of this test uses other machine groups than the demo machines.
        $this->bom->routingSteps->each(fn ($step, int $index) => $step->update([
            'machine_group_id' => MachineType::where('code', array_values(DemoPlanningSeeder::MACHINES)[$index][1])->value('machine_group_id'),
        ]));
        Shift::query()->delete();

        $this->seed(DemoScheduleSeeder::class);
        $this->seed(DemoScheduleSeeder::class);

        $this->assertSame([4, 7, 1], [WorkOrder::count(), ScheduleSlot::count(), ScheduleSlot::where('status', 'affected')->count()]);
        $this->assertSame([1, 480], [Shift::count(), Shift::sole()->workingMinutes()]);
        $this->as('Planner')->get('/planning/load?from=2027-01-11')->assertSee(['115.6%', '47.9%']);
        $this->get('/planning/late-orders')->assertSee(['Will finish late', 'Due soon']);
        $this->get('/planning/schedule?from=2027-01-11')->assertOk()->assertSee(['Laser head service', 'Maintenance Affected']);
    }
}
