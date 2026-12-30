<?php

namespace Tests\Feature\Masters;

use App\Models\BomItem;
use App\Models\Item;
use App\Models\MaterialBatch;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ItemMasterTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return [
            'name' => 'Steel Sheet', 'code' => 'RM-STEEL-001', 'type' => 'material', 'category' => 'Metal', 'unit' => 'kg',
            'description' => 'Mild steel.', 'minimum_stock' => '100', 'tracks_expiry' => '1', 'status' => 'active', ...$overrides,
        ];
    }

    public function test_creating_an_item_stores_every_field_but_no_stock(): void
    {
        $manager = $this->userWithRole('Production Manager');

        $this->actingAs($manager)->get('/items/create')->assertOk()->assertSee('Minimum stock level');
        $this->post('/items', $this->input())->assertSessionHasNoErrors()->assertRedirect();

        $item = Item::sole();
        $this->assertSame(['Metal', '100.000000', true, $manager->id], [$item->category, $item->minimum_stock, $item->tracks_expiry, $item->created_by]);
        $this->assertDatabaseCount('material_batches', 0);
        $this->assertDatabaseCount('stock_entries', 0);
        $this->get("/items/{$item->id}")->assertOk()->assertSeeInOrder(['RM-STEEL-001', 'Metal', '100 kg', 'Required', 'No Stock']);
    }

    public function test_list_can_be_searched_and_filtered(): void
    {
        Item::factory()->create(['code' => 'RM-1', 'name' => 'Steel Sheet', 'category' => 'Metal']);
        Item::factory()->create(['code' => 'RM-2', 'name' => 'Zinc Primer', 'category' => 'Paint']);
        Item::factory()->inactive()->create(['code' => 'RM-3', 'name' => 'Old Oil']);
        Item::factory()->product()->create(['code' => 'FG-1', 'name' => 'Steel Bracket']);
        $this->actingAs($this->userWithRole('Planner'));

        foreach ([
            'search=steel' => ['RM-1', 'FG-1'],
            'search=steel&type=material' => ['RM-1'],
            'category=Paint' => ['RM-2'],
            'status=inactive' => ['RM-3'],
        ] as $query => $codes) {
            $this->get("/items?{$query}")->assertOk()
                ->assertViewHas('items', fn ($items): bool => $items->pluck('code')->sort()->values()->all() === collect($codes)->sort()->values()->all());
        }

        $this->get('/items/raw-materials')->assertViewHas('items', fn ($items): bool => $items->total() === 3);
        $this->get('/items/finished-products')->assertViewHas('items', fn ($items): bool => $items->total() === 1);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[TestWith([['code' => 'RM-1'], 'code'])]
    #[TestWith([['name' => 'steel SHEET'], 'name'])]
    #[TestWith([['minimum_stock' => '-1'], 'minimum_stock'])]
    #[TestWith([['minimum_stock' => 'many'], 'minimum_stock'])]
    #[TestWith([['tracks_expiry' => 'maybe'], 'tracks_expiry'])]
    #[TestWith([['unit' => 'barrel'], 'unit'])]
    public function test_invalid_or_duplicate_items_are_rejected(array $overrides, string $field): void
    {
        Item::factory()->create(['code' => 'RM-1', 'name' => 'Steel Sheet']);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/items', $this->input(['name' => 'Other', ...$overrides]))->assertSessionHasErrors($field);

        $this->assertDatabaseCount('items', 1);
    }

    public function test_type_unit_and_expiry_tracking_are_locked_once_stock_exists(): void
    {
        $item = Item::factory()->create();
        MaterialBatch::factory()->for($item)->create();
        $this->actingAs($this->userWithRole('Production Manager'));

        $this->put("/items/{$item->id}", $this->input(['type' => 'product', 'unit' => 'g']))->assertSessionHasErrors(['type', 'unit', 'tracks_expiry']);
        $this->put("/items/{$item->id}", $this->input(['tracks_expiry' => '0']))->assertSessionHasNoErrors();

        $this->assertSame('Steel Sheet', $item->refresh()->name);
    }

    public function test_unit_must_stay_convertible_to_the_units_of_bom_lines(): void
    {
        $item = Item::factory()->create();
        BomItem::factory()->for($item)->create(['unit' => 'kg']);
        $this->actingAs($this->userWithRole('Production Manager'));

        $this->put("/items/{$item->id}", $this->input(['unit' => 'litre']))->assertSessionHasErrors('unit');
        $this->put("/items/{$item->id}", $this->input(['unit' => 'g']))->assertSessionHasNoErrors();
    }

    public function test_only_item_managers_can_change_items(): void
    {
        $item = Item::factory()->create();

        foreach (['Planner', 'Supervisor'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->get('/items')->assertOk()->assertDontSee('Add Item');
            $this->get('/items/create')->assertForbidden();
            $this->post('/items', $this->input())->assertForbidden();
            $this->put("/items/{$item->id}", $this->input())->assertForbidden();
            $this->patch("/items/{$item->id}/status")->assertForbidden();
        }

        $this->actingAs($this->userWithRole('Operator'))->get('/items')->assertForbidden();
        $this->actingAs($this->userWithRole('Production Manager'))->patch("/items/{$item->id}/status")->assertRedirect();
        $this->assertFalse($item->refresh()->isActive());
    }
}
