<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ApprovalStatus;
use App\Models\Defect;
use App\Models\IndustryTemplate;
use App\Models\InspectionPlan;
use App\Models\Item;
use App\Models\Machine;
use App\Models\MachineGroup;
use App\Models\MachineType;
use App\Models\MaterialBatch;
use App\Models\Process;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkOrders\WorkOrderService;
use App\Support\CurrentIndustry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Sample data of an industry, read from the settings of its template: master data, stock with batches
 * and one released order that can go through all four modules. Everything is made by the services that
 * the screens use, so the sample follows the same rules as real data.
 *
 * Only for industries with is_demo_enabled; the others hold real data.
 */
class IndustrySampleService
{
    public const PASSWORD = 'password';

    public function __construct(
        private CurrentIndustry $current,
        private BOMVersionService $boms,
        private InspectionPlanService $plans,
        private MaterialStockService $stock,
        private WorkOrderService $workOrders,
    ) {}

    /**
     * Add the sample data, unless the industry has it already.
     *
     * @return bool Whether anything was added.
     */
    public function load(IndustryTemplate $industry): bool
    {
        return $this->change($industry, function () use ($industry): bool {
            $sample = $industry->setting('sample');

            if (WorkOrder::where('customer_order_number', $sample['order']['customer_order_number'])->exists()) {
                return false;
            }

            $this->create($sample, $this->createUsers($industry));

            return true;
        });
    }

    /**
     * Delete all production data of the industry and load the sample again. Users, roles, permissions,
     * labels and custom fields stay.
     */
    public function reset(IndustryTemplate $industry): void
    {
        $photos = $this->change($industry, function () use ($industry): array {
            $photos = $this->deleteData($industry->id);
            $this->create($industry->setting('sample'), $this->createUsers($industry));

            return $photos;
        });

        // Files cannot be rolled back, so they go last.
        Storage::delete($photos);
    }

    /**
     * Accounts for the demo, keyed by role name. Existing ones are kept as they are.
     *
     * @return array<string, string>
     */
    public static function emails(IndustryTemplate $industry): array
    {
        $suffix = $industry->slug === IndustryTemplate::DEFAULT_SLUG ? '' : ".{$industry->slug}";

        return Role::where('industry_template_id', $industry->id)->orderBy('id')->pluck('name')
            ->mapWithKeys(fn (string $role): array => [$role => Str::slug($role, '.')."{$suffix}@example.test"])->all();
    }

    /**
     * The locked template makes two clicks at the same moment wait for each other.
     *
     * @template T
     *
     * @param  \Closure(): T  $change
     * @return T|false False for an industry with real data.
     */
    private function change(IndustryTemplate $industry, \Closure $change): mixed
    {
        return DB::transaction(function () use ($industry, $change): mixed {
            $industry = IndustryTemplate::whereKey($industry->id)->lockForUpdate()->firstOrFail();

            return $industry->is_demo_enabled && $industry->setting('sample') !== null ? $this->current->runAs($industry, $change) : false;
        });
    }

    /**
     * @return array<string, User>
     */
    private function createUsers(IndustryTemplate $industry): array
    {
        $users = [];

        foreach (self::emails($industry) as $role => $email) {
            $user = User::where('email', $email)->first();

            if ($user === null) {
                $user = new User(['name' => "{$industry->name} {$role}", 'email' => $email, 'password' => self::PASSWORD]);
                $user->forceFill(['industry_template_id' => $industry->id, 'approval_status' => ApprovalStatus::Approved, 'account_status' => AccountStatus::Active, 'approved_at' => now()])->save();
                $user->assignRole($role);
            }

            $users[$role] = $user;
        }

        return $users;
    }

    /**
     * Master data that exists already, for example from the seeders, is used as it is.
     *
     * @param  array<string, mixed>  $sample
     * @param  array<string, User>  $users
     */
    private function create(array $sample, array $users): void
    {
        $manager = $users['Production Manager'];
        $audit = ['created_by' => $manager->id, 'updated_by' => $manager->id];
        $this->createMachinesAndProcesses($sample, $audit);

        $items = [];

        foreach ($sample['materials'] as $code => [$name, $unit]) {
            $items[$code] = Item::firstOrCreate(['code' => $code], ['name' => $name, 'type' => 'material', 'unit' => $unit, 'tracks_expiry' => (bool) $this->current->template()?->requiresExpiry(), ...$audit]);
        }

        $product = Item::firstOrCreate(['code' => $sample['product']['code']], [...$sample['product'], 'type' => 'product', ...$audit]);
        $this->createBom($product, $sample['bom'], $items, $manager);

        if (InspectionPlan::active()->where('item_id', $product->id)->doesntExist()) {
            $plan = $sample['inspection_plan'];
            $this->plans->save(new InspectionPlan(['created_by' => $users['Quality Manager']->id]), [
                ...$plan, 'name' => "{$product->name} final inspection", 'item_id' => $product->id, 'description' => 'Sample limits for the demo.', 'status' => 'active',
            ], $users['Quality Manager']);
        }

        foreach ($sample['batches'] as $batch) {
            [$code, $number, $quantity] = $batch;

            if (MaterialBatch::where('item_id', $items[$code]->id)->where('batch_number', $number)->doesntExist()) {
                $this->stock->receive($items[$code], [
                    'submission_key' => (string) Str::uuid(), 'batch_number' => $number, 'received_quantity' => $quantity, 'received_date' => today()->toDateString(),
                    'expiry_date' => isset($batch[3]) ? today()->addDays($batch[3])->toDateString() : null, 'quality_status' => 'accepted', 'notes' => 'Demo stock.',
                ], $manager);
            }
        }

        $this->createOrder($product, $sample['order'], $users);
    }

    /**
     * @param  array<string, mixed>  $sample
     * @param  array<string, int>  $audit
     */
    private function createMachinesAndProcesses(array $sample, array $audit): void
    {
        foreach ($sample['machine_groups'] as $code => $name) {
            MachineGroup::firstOrCreate(['code' => $code], ['name' => $name, ...$audit]);
        }

        $groupIds = MachineGroup::pluck('id', 'code');

        foreach ($sample['machine_types'] as $code => $type) {
            MachineType::firstOrCreate(['code' => $code], ['name' => $type[0], 'machine_group_id' => $groupIds[$type[1]], 'description' => $type[2] ?? null, ...$audit]);
        }

        $typeIds = MachineType::pluck('id', 'code');

        foreach ($sample['machines'] as $code => [$name, $type, $capacity]) {
            Machine::firstOrCreate(['code' => $code], [
                'name' => $name, 'machine_type_id' => $typeIds[$type], 'capacity' => $capacity, 'capacity_unit' => 'Pieces/Hour', 'availability' => 'available', 'status' => 'active', ...$audit,
            ]);
        }

        foreach ($sample['processes'] as $code => $row) {
            $process = Process::firstOrCreate(['code' => $code], [
                'name' => $row['name'], 'description' => $row['description'], 'default_setup_minutes' => $row['setup'], 'default_run_minutes_per_piece' => $row['run'],
                'is_batch_process' => $row['is_batch'] ?? false, 'default_batch_minutes' => $row['batch'] ?? null, 'inspection_required' => $row['inspection'] ?? false, ...$audit,
            ]);

            if ($process->wasRecentlyCreated) {
                $process->machineTypes()->attach($typeIds->only($row['types'])->values());
            }
        }

        $processIds = Process::pluck('id', 'code');

        foreach ($sample['defects'] as $code => [$name, $process]) {
            Defect::firstOrCreate(['code' => $code], ['name' => $name, 'process_id' => $process === null ? null : $processIds[$process], ...$audit]);
        }

        if (Shift::doesntExist()) {
            Shift::create(['name' => 'Day shift', 'start_time' => '08:00', 'end_time' => '16:30', 'break_start' => '12:00', 'break_end' => '12:30', 'working_days' => [1, 2, 3, 4, 5, 6], ...$audit]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, Item>  $items
     */
    private function createBom(Item $product, array $data, array $items, User $user): void
    {
        if ($product->activeBom()->exists()) {
            return;
        }

        $groupIds = MachineGroup::pluck('id', 'code');
        $processIds = Process::pluck('id', 'code');

        $bom = $this->boms->createDraft([
            'product_id' => $product->id, 'base_quantity' => $data['base_quantity'], 'unit' => $product->unit, 'effective_date' => today()->toDateString(), 'description' => 'Demo data.',
            'custom_values' => $data['custom_values'] ?? null,
            'routing_steps' => array_map(
                fn (string $process, string $group, int $index): array => ['step_number' => ($index + 1) * 10, 'process_id' => $processIds[$process], 'machine_group_id' => $groupIds[$group]],
                array_keys($data['steps']), $data['steps'], range(0, count($data['steps']) - 1),
            ),
            'materials' => array_map(
                fn (array $line): array => ['item_id' => $items[$line[0]]->id, 'quantity' => $line[1], 'unit' => $items[$line[0]]->unit, 'wastage_percent' => $line[2], 'step_number' => $line[3]],
                $data['materials'],
            ),
        ], $user);

        $this->boms->activate($bom, $user);
    }

    /**
     * Released, with a machine and the demo operator on every step.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, User>  $users
     */
    private function createOrder(Item $product, array $data, array $users): void
    {
        $manager = $users['Production Manager'];
        $order = $this->workOrders->create([
            ...$data, 'order_type' => 'customer', 'product_id' => $product->id, 'start_date' => today()->toDateString(), 'due_date' => today()->addWeeks(2)->toDateString(), 'priority' => 'normal',
        ], $manager);

        $this->workOrders->release($order, $order->bom_id, 'Demo order.', $manager);

        $machines = Machine::active()->with('machineType')->orderBy('id')->get();

        foreach ($order->steps()->get() as $step) {
            $this->workOrders->assign($step, ['machine_id' => $machines->first($step->accepts(...))?->id, 'operator_id' => $users['Operator']->id], $manager);
        }
    }

    /**
     * Children before their parents. The rows of other industries are never touched.
     *
     * @return list<string> Photos of the deleted inspections.
     */
    private function deleteData(int $industryId): array
    {
        $own = fn (string $table): Builder => DB::table($table)->where('industry_template_id', $industryId);
        $of = fn (string $table, string $column, Builder $parents): Builder => DB::table($table)->whereIn($column, $parents->select('id'));
        $orders = fn (): Builder => $own('work_orders');
        $inspections = fn (): Builder => $of('inspections', 'work_order_id', $orders());

        $photos = $inspections()->whereNotNull('photo_path')->pluck('photo_path')->all();

        $own('stock_entries')->delete();
        // These two refer to rows of their own table.
        $of('production_entries', 'work_order_id', $orders())->update(['reverses_entry_id' => null]);
        $inspections()->update(['corrects_inspection_id' => null]);

        $of('inspection_results', 'inspection_id', $inspections())->delete();
        $of('inspection_defects', 'inspection_id', $inspections())->delete();
        $of('lot_materials', 'production_entry_id', $of('production_entries', 'work_order_id', $orders()))->delete();
        $inspections()->delete();
        $of('production_entries', 'work_order_id', $orders())->delete();
        $of('finished_lots', 'work_order_id', $orders())->delete();
        $of('schedule_changes', 'work_order_id', $orders())->delete();
        $of('schedule_slots', 'work_order_step_id', $of('work_order_steps', 'work_order_id', $orders()))->delete();

        foreach (['work_order_status_logs', 'work_order_materials', 'work_order_steps'] as $table) {
            $of($table, 'work_order_id', $orders())->delete();
        }

        $orders()->delete();
        $own('material_batches')->delete();
        $own('material_requests')->delete();

        foreach (['bom_change_logs', 'bom_items', 'routing_steps'] as $table) {
            $of($table, 'bom_id', $own('boms'))->delete();
        }

        $of('inspection_plan_items', 'inspection_plan_id', $own('inspection_plans'))->delete();
        $of('machine_type_process', 'process_id', $own('processes'))->delete();

        foreach (['boms', 'inspection_plans', 'items', 'defects', 'processes', 'calendar_exceptions', 'machines', 'machine_types', 'machine_groups', 'shifts'] as $table) {
            $own($table)->delete();
        }

        return $photos;
    }
}
