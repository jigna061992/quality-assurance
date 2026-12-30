<?php

namespace Tests\Feature\Stock;

use App\Enums\BatchStatus;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\StockEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MaterialStockTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Item $steel;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = $this->userWithRole('Production Manager');
        $this->steel = Item::factory()->create(['code' => 'RM-STEEL-001', 'name' => 'Steel Sheet']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function receive(string $batchNumber, string $quantity, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->manager)->post('/stock/receive', [
            'submission_key' => (string) Str::uuid(), 'item_id' => $this->steel->id, 'batch_number' => $batchNumber,
            'received_quantity' => $quantity, 'received_date' => today()->toDateString(), 'quality_status' => 'pending', ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function issue(string $quantity, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->manager)->post("/stock/items/{$this->steel->id}/issue", $this->movement(['quantity' => $quantity, ...$overrides]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function movement(array $overrides = []): array
    {
        return ['submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'reference' => 'WO-1', ...$overrides];
    }

    private function changeStatus(string $batchNumber, string $status, string $role = 'Quality Manager'): TestResponse
    {
        $batch = MaterialBatch::where('batch_number', $batchNumber)->sole();

        return $this->actingAs($this->userWithRole($role))->patch("/stock/batches/{$batch->id}/status", ['submission_key' => (string) Str::uuid(), 'quality_status' => $status]);
    }

    private function assertStock(string $usable, string $onHand): void
    {
        $item = Item::withStockLevels()->findOrFail($this->steel->id);
        $this->assertSame([$usable, $onHand], [$item->stock_usable, $item->stock_on_hand]);
        // The ledger always adds up to the batches.
        $this->assertEquals((float) $onHand, (float) StockEntry::sum('quantity'));
    }

    public function test_only_accepted_unexpired_batches_are_usable(): void
    {
        $this->receive('B001', '150')->assertSessionHasNoErrors();
        $this->receive('B002', '60')->assertSessionHasNoErrors();
        $this->assertStock('0.000000', '210.000000');

        $this->changeStatus('B001', 'accepted')->assertSessionHasNoErrors();
        $this->changeStatus('B002', 'expired')->assertSessionHasNoErrors();
        $this->assertStock('150.000000', '210.000000');

        $this->get("/stock/items/{$this->steel->id}")->assertOk()->assertSeeInOrder(['Usable (accepted)', '150', 'Expired', '60', 'Total in store', '210']);
        $this->issue('151')->assertSessionHasErrors(['quantity' => 'Only 150 kg can be issued. Shortage: 1 kg.']);

        $this->receive('B003', '60');
        $this->changeStatus('B003', 'accepted');
        $this->assertStock('210.000000', '270.000000');
    }

    public function test_receipt_records_batch_and_ledger_entry(): void
    {
        $this->receive('B001', '150.5', ['supplier_name' => 'ABC Steel Suppliers', 'purchase_reference' => 'PO-7'])->assertRedirect();

        $batch = MaterialBatch::sole();
        $this->assertSame(['150.500000', '150.500000', BatchStatus::Pending, 'ABC Steel Suppliers', $this->manager->id], [$batch->received_quantity, $batch->available_quantity, $batch->quality_status, $batch->supplier_name, $batch->created_by]);
        $this->assertDatabaseHas('stock_entries', ['material_batch_id' => $batch->id, 'item_id' => $this->steel->id, 'type' => 'received', 'reference' => 'PO-7', 'created_by' => $this->manager->id]);
        $this->get("/stock/batches/{$batch->id}")->assertOk()->assertSee(['ABC Steel Suppliers', '+150.5']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[TestWith([['batch_number' => 'B001'], 'batch_number'])]
    #[TestWith([['batch_number' => ''], 'batch_number'])]
    #[TestWith([['received_quantity' => '0'], 'received_quantity'])]
    #[TestWith([['received_quantity' => '-5'], 'received_quantity'])]
    #[TestWith([['received_date' => '2999-01-01'], 'received_date'])]
    #[TestWith([['expiry_date' => '2001-01-01'], 'expiry_date'])]
    #[TestWith([['quality_status' => 'expired'], 'quality_status'])]
    #[TestWith([['item_id' => 0], 'item_id'])]
    public function test_invalid_receipts_are_rejected(array $overrides, string $field): void
    {
        $this->receive('B001', '150');

        $this->receive('B002', '10', $overrides)->assertSessionHasErrors($field);

        $this->assertStock('0.000000', '150.000000');
    }

    public function test_expiry_date_is_required_only_when_the_material_tracks_expiry(): void
    {
        $this->receive('B001', '10')->assertSessionHasNoErrors();
        $this->steel->update(['tracks_expiry' => true]);

        $this->receive('B002', '10')->assertSessionHasErrors(['expiry_date' => 'This material tracks expiry, so enter the expiry date.']);
        $this->receive('B002', '10', ['expiry_date' => today()->addDays(5)->toDateString()])->assertSessionHasNoErrors();
        $this->get('/stock/batches')->assertSee('Expires in 5 days');
    }

    public function test_inactive_materials_and_products_cannot_be_received(): void
    {
        $this->receive('B1', '1', ['item_id' => Item::factory()->inactive()->create()->id])->assertSessionHasErrors('item_id');
        $this->receive('B1', '1', ['item_id' => Item::factory()->product()->create()->id])->assertSessionHasErrors('item_id');
    }

    public function test_submitting_the_same_form_twice_changes_stock_once(): void
    {
        $key = (string) Str::uuid();
        $this->receive('B001', '150', ['submission_key' => $key])->assertSessionHasNoErrors();
        $this->receive('B001-again', '150', ['submission_key' => $key])->assertSessionHasErrors('submission_key');
        $this->changeStatus('B001', 'accepted');

        $key = (string) Str::uuid();
        $this->issue('50', ['submission_key' => $key])->assertSessionHasNoErrors();
        $this->issue('50', ['submission_key' => $key])->assertSessionHasErrors('submission_key');

        $this->assertStock('100.000000', '100.000000');
    }

    public function test_issue_takes_the_first_expiring_batch_first(): void
    {
        $late = MaterialBatch::factory()->for($this->steel)->create(['batch_number' => 'LATE', 'expiry_date' => today()->addMonth()]);
        $undated = MaterialBatch::factory()->for($this->steel)->create(['batch_number' => 'NONE']);
        $today = MaterialBatch::factory()->for($this->steel)->create(['batch_number' => 'TODAY', 'expiry_date' => today()]);
        $expired = MaterialBatch::factory()->for($this->steel)->create(['batch_number' => 'OLD', 'expiry_date' => today()->subDay()]);

        $this->issue('250')->assertSessionHas('success', 'Issued 100 kg from TODAY, 100 kg from LATE and 50 kg from NONE.');

        $this->assertSame(['0.000000', '0.000000', '50.000000', '100.000000'], array_map(fn (MaterialBatch $batch): string => $batch->refresh()->available_quantity, [$today, $late, $undated, $expired]));
        $this->issue('51')->assertSessionHasErrors('quantity');
    }

    #[TestWith(['expired', 0])]
    #[TestWith(['rejected', 0])]
    #[TestWith(['blocked', 0])]
    #[TestWith(['pending', 0])]
    #[TestWith(['accepted', -1])]
    public function test_unusable_batches_cannot_be_issued(string $status, int $expiresInDays): void
    {
        $batch = MaterialBatch::factory()->for($this->steel)->create(['quality_status' => $status, 'expiry_date' => today()->addDays($expiresInDays)]);

        $this->issue('1', ['batch_id' => $batch->id])->assertSessionHasErrors('batch_id');
        $this->issue('1')->assertSessionHasErrors('quantity');

        $this->assertSame('100.000000', $batch->refresh()->available_quantity);
        $this->assertDatabaseCount('stock_entries', 0);
    }

    public function test_a_batch_of_another_material_cannot_be_issued(): void
    {
        $other = MaterialBatch::factory()->create();

        $this->issue('1', ['batch_id' => $other->id])->assertSessionHasErrors('batch_id');
    }

    public function test_returns_and_adjustments_never_exceed_the_stock(): void
    {
        $this->receive('B001', '150');
        $this->changeStatus('B001', 'accepted');
        $this->issue('100');
        $batch = MaterialBatch::sole();
        $this->actingAs($this->manager);

        $this->post("/stock/batches/{$batch->id}/return", $this->movement(['quantity' => '101']))->assertSessionHasErrorsIn('return', 'quantity');
        $this->post("/stock/batches/{$batch->id}/return", $this->movement(['quantity' => '40']))->assertSessionHasNoErrors();
        $this->assertStock('90.000000', '90.000000');

        $adjust = fn (array $input): TestResponse => $this->post("/stock/batches/{$batch->id}/adjust", $this->movement(['notes' => 'Count', 'direction' => 'decrease', ...$input]));
        $adjust(['quantity' => '91'])->assertSessionHasErrorsIn('adjustment', 'quantity');
        $adjust(['quantity' => '5', 'notes' => ''])->assertSessionHasErrorsIn('adjustment', 'notes');
        $adjust(['quantity' => '5'])->assertSessionHasNoErrors();
        $adjust(['quantity' => '1', 'direction' => 'increase'])->assertSessionHasNoErrors();
        $this->assertStock('86.000000', '86.000000');
        $this->get('/stock/entries')->assertOk()->assertSee(['Stock returned', 'Stock adjusted', 'Count']);
    }

    public function test_only_quality_staff_and_the_production_manager_can_accept_a_batch(): void
    {
        $this->receive('B001', '150');

        foreach (['Planner', 'Supervisor', 'Operator'] as $role) {
            $this->changeStatus('B001', 'accepted', $role)->assertForbidden();
        }

        $this->changeStatus('B001', 'accepted', 'Inspector')->assertSessionHasNoErrors();
        $this->changeStatus('B001', 'blocked', 'Quality Manager')->assertSessionHasNoErrors();
        $this->assertStock('0.000000', '150.000000');
        $this->changeStatus('B001', 'accepted', 'Production Manager')->assertSessionHasNoErrors();
        $this->receive('B002', '60', ['quality_status' => 'accepted'])->assertSessionHasNoErrors();

        $this->assertStock('210.000000', '210.000000');
    }

    public function test_a_batch_past_its_expiry_date_cannot_be_accepted(): void
    {
        MaterialBatch::factory()->for($this->steel)->create(['batch_number' => 'OLD', 'quality_status' => 'pending', 'expiry_date' => today()->subDay()]);

        $this->changeStatus('OLD', 'accepted')->assertSessionHasErrorsIn('quality', 'quality_status');
    }

    public function test_batches_expire_by_themselves(): void
    {
        MaterialBatch::factory()->for($this->steel)->create(['batch_number' => 'BATCH-NINE', 'expiry_date' => today()]);
        $usable = fn (): string => Item::withStockLevels()->findOrFail($this->steel->id)->stock_usable;
        $this->assertSame('100.000000', $usable());

        $this->travel(1)->days();

        $this->assertSame('0.000000', $usable());
        $this->actingAs($this->manager)->get('/stock/batches?batch_status=expired')->assertSee('BATCH-NINE');
        $this->get('/stock/batches?batch_status=accepted')->assertDontSee('BATCH-NINE');
    }

    public function test_stock_list_can_show_only_low_stock(): void
    {
        $this->steel->update(['minimum_stock' => '101']);
        MaterialBatch::factory()->for($this->steel)->create();
        MaterialBatch::factory()->for(Item::factory()->create(['code' => 'RM-FULL']))->create();

        $this->actingAs($this->manager)->get('/stock')->assertSee(['RM-STEEL-001', 'RM-FULL']);
        $this->get('/stock?low=1')->assertSee('RM-STEEL-001')->assertSee('Low Stock')->assertDontSee('RM-FULL');
    }

    public function test_only_the_production_manager_can_move_stock(): void
    {
        $batch = MaterialBatch::factory()->for($this->steel)->create();

        foreach (['Planner', 'Supervisor', 'Inspector', 'Quality Manager'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->get('/stock')->assertOk()->assertDontSee('Receive Stock');
            $this->get("/stock/batches/{$batch->id}")->assertOk()->assertDontSee('Record adjustment');
            $this->get('/stock/receive')->assertForbidden();
            $this->post('/stock/receive')->assertForbidden();
            $this->post("/stock/items/{$this->steel->id}/issue")->assertForbidden();
            $this->post("/stock/batches/{$batch->id}/return")->assertForbidden();
            $this->post("/stock/batches/{$batch->id}/adjust")->assertForbidden();
        }

        $this->actingAs($this->userWithRole('Operator'))->get('/stock')->assertForbidden();
        $this->actingAs($this->manager);

        foreach (['/stock/receive', "/stock/items/{$this->steel->id}/issue", "/stock/batches/{$batch->id}"] as $page) {
            $this->get($page)->assertOk();
        }
    }
}
