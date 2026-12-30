<?php

namespace Tests\Feature\BOM;

use App\Enums\BomStatus;
use App\Models\Bom;
use App\Models\BomChangeLog;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\RoutingStep;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class BOMActivationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_activating_a_draft_replaces_the_active_version_and_logs_both(): void
    {
        $user = $this->userWithRole('Production Manager');
        $product = Item::factory()->product()->create();
        $current = Bom::factory()->active()->for($product, 'product')->create(['version' => 1]);
        $draft = Bom::factory()->for($product, 'product')->has(BomItem::factory(), 'items')->create(['version' => 2]);

        $this->actingAs($user)->post("/boms/{$draft->id}/activate")->assertRedirect("/boms/{$draft->id}")->assertSessionHasNoErrors();

        $this->assertSame(BomStatus::Inactive, $current->fresh()->status);
        $this->assertSame(BomStatus::Active, $draft->fresh()->status);
        $this->assertDatabaseHas('bom_change_logs', ['bom_id' => $current->id, 'event_type' => 'deactivated', 'old_value' => 'active', 'new_value' => 'inactive', 'changed_by' => $user->id]);
        $this->assertDatabaseHas('bom_change_logs', ['bom_id' => $draft->id, 'event_type' => 'activated', 'old_value' => 'draft', 'new_value' => 'active', 'changed_by' => $user->id]);
    }

    public function test_database_rejects_a_second_active_bom_for_one_product(): void
    {
        $product = Item::factory()->product()->create();
        Bom::factory()->active()->for($product, 'product')->create(['version' => 1]);

        $this->expectException(UniqueConstraintViolationException::class);

        Bom::factory()->active()->for($product, 'product')->create(['version' => 2]);
    }

    public function test_failed_activation_keeps_the_previous_version_active(): void
    {
        $user = $this->userWithRole('Production Manager');
        $product = Item::factory()->product()->create();
        $current = Bom::factory()->active()->for($product, 'product')->create(['version' => 1]);
        $draft = Bom::factory()->for($product, 'product')->has(BomItem::factory(), 'items')->create(['version' => 2]);
        Bom::updating(function (Bom $bom) use ($draft): void {
            if ($bom->is($draft)) {
                throw new RuntimeException('Simulated failure.');
            }
        });

        $this->actingAs($user)->post("/boms/{$draft->id}/activate")->assertServerError();

        $this->assertSame(BomStatus::Active, $current->fresh()->status);
        $this->assertSame(BomStatus::Draft, $draft->fresh()->status);
        $this->assertDatabaseCount('bom_change_logs', 0);
    }

    public function test_activation_revalidates_materials(): void
    {
        $user = $this->userWithRole('Production Manager');
        $withoutMaterials = Bom::factory()->create();
        $withInactiveMaterial = Bom::factory()->has(BomItem::factory()->for(Item::factory()->inactive()), 'items')->create();

        $this->actingAs($user)->post("/boms/{$withoutMaterials->id}/activate")->assertSessionHasErrors('materials');
        $this->actingAs($user)->postJson("/api/v1/boms/{$withInactiveMaterial->id}/activate")->assertUnprocessable()->assertJsonValidationErrors('materials.0.item_id');

        $this->assertDatabaseMissing('boms', ['status' => 'active']);
    }

    public function test_only_a_draft_can_be_activated(): void
    {
        $bom = Bom::factory()->inactive()->create();

        $this->actingAs($this->userWithRole('Production Manager'))
            ->postJson("/api/v1/boms/{$bom->id}/activate")
            ->assertConflict();
    }

    public function test_new_version_copies_the_source_without_changing_it(): void
    {
        $user = $this->userWithRole('Production Manager');
        $source = Bom::factory()->active()->create();
        $step = RoutingStep::factory()->for($source)->create(['process_name' => 'Welding']);
        BomItem::factory()->for($source)->create(['quantity' => '0.4', 'routing_step_id' => $step->id]);

        $this->actingAs($user)->post("/boms/{$source->id}/versions")->assertSessionHasNoErrors();

        $copy = Bom::where('version', 2)->sole();
        $this->assertSame(BomStatus::Draft, $copy->status);
        $this->assertSame(BomStatus::Active, $source->fresh()->status);
        $this->assertDatabaseHas('bom_items', ['bom_id' => $copy->id, 'quantity' => '0.4', 'routing_step_id' => $copy->routingSteps()->sole()->id]);
        $this->assertDatabaseHas('bom_items', ['bom_id' => $source->id, 'routing_step_id' => $step->id]);
        $this->assertDatabaseHas('bom_change_logs', ['bom_id' => $copy->id, 'event_type' => 'version_created', 'old_value' => '1', 'new_value' => '2']);
    }

    public function test_change_history_cannot_be_modified_or_deleted(): void
    {
        $user = $this->userWithRole('Production Manager');
        $bom = Bom::factory()->has(BomItem::factory(), 'items')->create();
        $this->actingAs($user)->post("/boms/{$bom->id}/activate");
        $log = BomChangeLog::sole();

        foreach ([fn () => $log->update(['new_value' => 'draft']), fn () => $log->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('History was changed.');
            } catch (LogicException) {
                $this->assertDatabaseHas('bom_change_logs', ['id' => $log->id, 'new_value' => 'active']);
            }
        }
    }
}
