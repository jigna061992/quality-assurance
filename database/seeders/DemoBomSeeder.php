<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\MachineGroup;
use App\Models\Process;
use App\Models\User;
use App\Services\BOMVersionService;
use Illuminate\Database\Seeder;

/**
 * Active version 1 of the SB-10 Steel Bracket BOM. Skipped when SB-10 already has a BOM.
 */
class DemoBomSeeder extends Seeder
{
    public function run(BOMVersionService $versions): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $product = Item::where('code', 'SB-10')->firstOrFail();

        if ($product->boms()->exists()) {
            return;
        }

        $this->createActiveBom($product, $versions, 1);
    }

    /**
     * @param  int|null  $version  Null for the next free version.
     */
    public function createActiveBom(Item $product, BOMVersionService $versions, ?int $version = null): void
    {
        $user = User::where('email', 'production.manager@example.test')->firstOrFail();
        $machineGroups = MachineGroup::pluck('id', 'code');
        $processes = Process::pluck('id', 'code');

        $bom = $versions->createDraft([
            'product_id' => $product->id,
            'version' => $version,
            'base_quantity' => '1',
            'unit' => 'piece',
            'effective_date' => today()->toDateString(),
            'description' => 'Demo BOM for the steel bracket.',
            'routing_steps' => [
                ['step_number' => 10, 'process_id' => $processes['SB-002'], 'machine_group_id' => $machineGroups['CUT']],
                ['step_number' => 20, 'process_id' => $processes['SB-008'], 'machine_group_id' => $machineGroups['BEND']],
                ['step_number' => 30, 'process_id' => $processes['SB-012'], 'machine_group_id' => $machineGroups['WELD']],
            ],
            'materials' => [
                ['item_id' => Item::where('code', 'RM-001')->valueOrFail('id'), 'quantity' => '0.4', 'unit' => 'kg', 'wastage_percent' => '0', 'step_number' => 10],
            ],
        ], $user);

        $versions->activate($bom, $user);
    }
}
