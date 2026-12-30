<?php

namespace Database\Seeders;

use App\Enums\ItemType;
use App\Models\Item;
use App\Models\MachineGroup;
use App\Models\Process;
use App\Models\User;
use App\Services\BOMVersionService;
use Illuminate\Database\Seeder;

/**
 * Three sample products with draft routings. Optional and local only: DatabaseSeeder does
 * not call it. Run: php artisan db:seed --class=SteelBracketSampleRoutingSeeder
 */
class SteelBracketSampleRoutingSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: array<string, string>}> Item code => [name, process code => machine group code, in order] */
    public const ROUTINGS = [
        'SB-TYPE-A' => ['Steel Bracket Type A', ['SB-002' => 'CUT', 'SB-006' => 'DEBURR', 'SB-008' => 'BEND', 'SB-012' => 'WELD', 'SB-014' => 'GRIND', 'SB-023' => 'QC', 'SB-025' => 'PACK']],
        'SB-TYPE-B' => ['Steel Bracket Type B', ['SB-003' => 'CUT', 'SB-004' => 'PUNCH', 'SB-008' => 'BEND', 'SB-016' => 'SURF', 'SB-018' => 'COAT', 'SB-020' => 'HEAT', 'SB-023' => 'QC', 'SB-025' => 'PACK']],
        'SB-TYPE-C' => ['Steel Bracket Type C', ['SB-002' => 'CUT', 'SB-005' => 'DRILL', 'SB-010' => 'TAP', 'SB-013' => 'WELD', 'SB-015' => 'GRIND', 'SB-019' => 'COAT', 'SB-023' => 'QC', 'SB-025' => 'PACK']],
    ];

    /** Illustrative only: the process master has no standard curing time. */
    private const SAMPLE_CURING_MINUTES = '20';

    public function run(BOMVersionService $versions): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $this->call(DatabaseSeeder::class);

        $user = User::where('email', 'production.manager@example.test')->firstOrFail();
        $steelId = Item::where('code', 'RM-001')->valueOrFail('id');
        $processIds = Process::pluck('id', 'code');
        $groupIds = MachineGroup::pluck('id', 'code');

        foreach (self::ROUTINGS as $itemCode => [$name, $routing]) {
            $product = Item::firstOrCreate(['code' => $itemCode], ['name' => $name, 'type' => ItemType::Product, 'unit' => 'piece']);

            if ($product->boms()->exists()) {
                continue;
            }

            $steps = [];

            foreach ($routing as $processCode => $groupCode) {
                $steps[] = [
                    'step_number' => (count($steps) + 1) * 10,
                    'process_id' => $processIds[$processCode],
                    'machine_group_id' => $groupIds[$groupCode],
                    ...($processCode === 'SB-020' ? ['batch_minutes' => self::SAMPLE_CURING_MINUTES] : []),
                ];
            }

            $versions->createDraft([
                'product_id' => $product->id,
                'base_quantity' => '1',
                'unit' => 'piece',
                'effective_date' => today()->toDateString(),
                'description' => 'Sample routing with illustrative times.',
                'materials' => [['item_id' => $steelId, 'quantity' => '0.4', 'unit' => 'kg']],
                'routing_steps' => $steps,
            ], $user);
        }
    }
}
