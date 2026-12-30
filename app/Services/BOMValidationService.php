<?php

namespace App\Services;

use App\Enums\BomStatus;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\Process;
use App\Models\RoutingStep;
use App\Support\UnitConverter;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Business rules that need Item Master, Machine Group or BOM hierarchy data.
 * Call inside a transaction: hierarchy reads take shared locks.
 */
class BOMValidationService
{
    /**
     * @param  array<int|string, array{item_id: int|string, unit: string, step_number?: int|string|null}>  $materials
     * @param  array<int|string, array<string, mixed>>  $routingSteps
     *
     * @throws ValidationException
     */
    public function validateDraft(Item $product, string $unit, array $materials, array $routingSteps): void
    {
        $this->throwIfAny([
            ...$this->headerErrors($product, $unit),
            ...$this->materialErrors($product, $materials, $routingSteps, [BomStatus::Active, BomStatus::Draft]),
            ...$this->routingErrors($routingSteps),
        ]);
    }

    /**
     * Master data and other BOMs may have changed since the draft was saved.
     *
     * @throws ValidationException
     */
    public function validateForActivation(Bom $bom, Item $product): void
    {
        $steps = $bom->routingSteps()->get();
        $materials = $bom->items()->with('routingStep')->get()->map(fn (BomItem $line): array => [
            'item_id' => $line->item_id,
            'unit' => $line->unit,
            'step_number' => $line->routingStep?->step_number,
        ])->all();
        $routingSteps = $steps->map(fn (RoutingStep $step): array => $step->only([
            'step_number', 'process_id', 'machine_group_id', 'machine_type_id', 'machine_id', 'batch_minutes',
        ]))->all();

        $this->throwIfAny([
            ...$this->headerErrors($product, $bom->unit),
            ...($materials === [] ? ['materials' => 'A BOM needs at least one material before it can be activated.'] : []),
            ...$this->materialErrors($product, $materials, $routingSteps, [BomStatus::Active]),
            ...$this->routingErrors($routingSteps),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function ensureVersionIsAvailable(Item $product, int $version): void
    {
        if (Bom::whereBelongsTo($product, 'product')->where('version', $version)->exists()) {
            $this->throwIfAny(['version' => "Version {$version} already exists for {$product->code}."]);
        }
    }

    /**
     * Whether the BOM hierarchy below $startItemId contains $searchedItemId, at any depth.
     *
     * @param  list<BomStatus>  $statuses
     */
    public function hierarchyContains(int $startItemId, int $searchedItemId, array $statuses): bool
    {
        $visited = [];
        $level = [$startItemId];

        while ($level !== []) {
            if (in_array($searchedItemId, $level, true)) {
                return true;
            }

            $visited = [...$visited, ...$level];
            $bomIds = Bom::whereIn('product_id', $level)->whereIn('status', $statuses)->sharedLock()->pluck('id');
            $level = BomItem::whereIn('bom_id', $bomIds)
                ->whereNotIn('item_id', $visited)
                ->sharedLock()
                ->pluck('item_id')
                ->unique()
                ->values()
                ->all();
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private function headerErrors(Item $product, string $unit): array
    {
        return array_filter([
            'product_id' => match (true) {
                ! $product->isProduct() => 'A BOM can only be created for an item of type product.',
                ! $product->isActive() => "Product {$product->code} is inactive.",
                default => null,
            },
            'unit' => UnitConverter::areCompatible($unit, $product->unit)
                ? null
                : "Unit {$unit} cannot be converted to the product unit {$product->unit}.",
        ]);
    }

    /**
     * @param  array<int|string, array{item_id: int|string, unit: string, step_number?: int|string|null}>  $materials
     * @param  array<int|string, array<string, mixed>>  $routingSteps
     * @param  list<BomStatus>  $hierarchyStatuses
     * @return array<string, string>
     */
    private function materialErrors(Item $product, array $materials, array $routingSteps, array $hierarchyStatuses): array
    {
        /** @var Collection<int, Item> $items */
        $items = Item::with('activeBom')->findMany(array_column($materials, 'item_id'))->keyBy('id');
        $stepNumbers = array_map(intval(...), array_column($routingSteps, 'step_number'));
        $errors = [];

        foreach ($materials as $index => $material) {
            $item = $items->get((int) $material['item_id']);
            $itemError = match (true) {
                $item === null => 'The selected material does not exist in the Item Master.',
                $item->is($product) => "Circular BOM: {$product->code} cannot contain itself.",
                ! $item->isActive() => "Material {$item->code} is inactive.",
                $item->isProduct() && $this->hierarchyContains($item->id, $product->id, $hierarchyStatuses) => "Circular BOM: {$item->code} already contains {$product->code} directly or indirectly.",
                $item->isProduct() && $item->activeBom === null => "Product {$item->code} has no active BOM, so it is not a valid subassembly.",
                default => null,
            };

            if ($itemError !== null) {
                $errors["materials.{$index}.item_id"] = $itemError;
            } elseif (! UnitConverter::areCompatible($material['unit'], $item->unit)) {
                $errors["materials.{$index}.unit"] = "Unit {$material['unit']} cannot be converted to {$item->code}'s unit {$item->unit}.";
            }

            $stepNumber = $material['step_number'] ?? null;

            if ($stepNumber !== null && ! in_array((int) $stepNumber, $stepNumbers, true)) {
                $errors["materials.{$index}.step_number"] = "Routing step {$stepNumber} does not exist in this BOM.";
            }
        }

        return $errors;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $routingSteps
     * @return array<string, string>
     */
    private function routingErrors(array $routingSteps): array
    {
        $processes = Process::withSelectableMachines()->findMany(array_column($routingSteps, 'process_id'))->keyBy('id');
        $errors = [];

        foreach ($routingSteps as $index => $step) {
            $process = $processes->get((int) ($step['process_id'] ?? 0));
            $stepErrors = match (true) {
                $process === null => ['process_id' => "Step {$step['step_number']}: select a process from the Process Master."],
                ! $process->isActive() => ['process_id' => "Process {$process->code} is inactive."],
                default => $this->machineErrors($process, $step),
            };

            if ($process?->is_batch_process && bccomp((string) ($step['batch_minutes'] ?? '0'), '0', 4) <= 0) {
                $stepErrors['batch_minutes'] = "{$process->name} runs in batches: enter its batch time.";
            }

            foreach ($stepErrors as $field => $message) {
                $errors["routing_steps.{$index}.{$field}"] = $message;
            }
        }

        return $errors;
    }

    /**
     * The group, type and machine must each be active, compatible with the process and consistent with each other.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, string>
     */
    private function machineErrors(Process $process, array $step): array
    {
        $types = $process->machineTypes->where('machine_group_id', (int) $step['machine_group_id']);

        if ($types->isEmpty()) {
            return ['machine_group_id' => "Select an active machine group that is compatible with {$process->name}."];
        }

        if (isset($step['machine_type_id'])) {
            $types = $types->where('id', (int) $step['machine_type_id']);

            if ($types->isEmpty()) {
                return ['machine_type_id' => "Select an active machine type of this group that is compatible with {$process->name}."];
            }
        }

        if (isset($step['machine_id']) && ! $types->flatMap->machines->contains('id', (int) $step['machine_id'])) {
            return ['machine_id' => "Select an active machine of this group and type that is compatible with {$process->name}."];
        }

        return [];
    }

    /**
     * @param  array<string, string>  $errors
     *
     * @throws ValidationException
     */
    private function throwIfAny(array $errors): void
    {
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
