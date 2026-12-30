<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BOMMaterialCreationTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return ['name' => 'Zinc Primer', 'code' => 'RM-003', 'type' => 'material', 'unit' => 'litre', 'description' => 'Base coat.', 'status' => 'active', ...$overrides];
    }

    public function test_new_material_is_stored_and_offered_on_every_bom(): void
    {
        $manager = $this->userWithRole('Production Manager');

        $this->actingAs($manager)->postJson('/api/v1/items', $this->input())
            ->assertCreated()
            ->assertJson(['data' => ['label' => 'RM-003 – Zinc Primer', 'type' => 'material', 'unit' => 'litre', 'status' => 'active']]);

        $this->assertDatabaseHas('items', [...$this->input(), 'created_by' => $manager->id]);
        $this->get('/boms/create')->assertOk()->assertSee('RM-003 – Zinc Primer');
        $this->get('/boms/'.Bom::factory()->create()->id.'/edit')->assertOk()->assertSee('RM-003 – Zinc Primer');
    }

    public function test_new_material_is_saved_on_a_bom_beside_existing_ones(): void
    {
        $this->actingAs($this->userWithRole('Production Manager'));
        $steel = Item::factory()->create();
        $newId = $this->postJson('/api/v1/items', $this->input())->json('data.id');

        $this->postJson('/api/v1/boms', [
            'product_id' => Item::factory()->product()->create()->id,
            'base_quantity' => '1',
            'unit' => 'piece',
            'effective_date' => '2026-01-01',
            'materials' => [
                ['item_id' => $steel->id, 'quantity' => '0.4', 'unit' => 'kg', 'wastage_percent' => '2'],
                ['item_id' => $newId, 'quantity' => '50', 'unit' => 'ml', 'wastage_percent' => '5'],
            ],
        ])->assertCreated();

        $this->assertSame(
            [[$steel->id, '0.400000', 'kg', '2.0000'], [$newId, '50.000000', 'ml', '5.0000']],
            BomItem::orderBy('id')->get()->map(fn (BomItem $line): array => [$line->item_id, $line->quantity, $line->unit, $line->wastage_percent])->all(),
        );
        $this->assertSame('litre', Item::findOrFail($newId)->unit);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidInput(): array
    {
        return [
            'no name' => [['name' => ''], 'name'],
            'name differs only in case' => [['name' => 'STEEL sheet'], 'name'],
            'no code' => [['code' => ''], 'code'],
            'duplicate code' => [['code' => 'RM-001'], 'code'],
            'no unit' => [['unit' => ''], 'unit'],
            'unknown unit' => [['unit' => 'barrel'], 'unit'],
            'unknown type' => [['type' => 'service'], 'type'],
            'unknown status' => [['status' => 'gone'], 'status'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $overrides, string $field): void
    {
        Item::factory()->create(['code' => 'RM-001', 'name' => 'Steel Sheet']);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->postJson('/api/v1/items', $this->input($overrides))
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('items', 1);
    }

    #[TestWith(['Planner'])]
    #[TestWith(['Supervisor'])]
    #[TestWith(['Operator'])]
    #[TestWith(['Inspector'])]
    #[TestWith(['Quality Manager'])]
    public function test_other_roles_cannot_create_a_material(string $role): void
    {
        $this->actingAs($this->userWithRole($role))->postJson('/api/v1/items', $this->input())->assertForbidden();

        $this->assertDatabaseCount('items', 0);
    }

    public function test_bom_editor_without_item_permission_can_select_but_not_create(): void
    {
        $material = Item::factory()->create();
        $editor = $this->userWithRole('Planner');
        $editor->givePermissionTo('boms.create');

        $this->actingAs($this->userWithRole('Production Manager'))->get('/boms/create')
            ->assertSee('+ Add New Material')
            ->assertSee('data-material-modal', false);
        $this->actingAs($editor)->get('/boms/create')->assertOk()
            ->assertSee($material->label())
            ->assertDontSee('+ Add New Material')
            ->assertDontSee('data-material-modal', false);
    }
}
