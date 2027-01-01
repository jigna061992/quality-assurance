<?php

namespace App\Services;

use App\Enums\BomChangeEvent;
use App\Enums\BomStatus;
use App\Exceptions\BomStateException;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\Machine;
use App\Models\MachineGroup;
use App\Models\MachineType;
use App\Models\Process;
use App\Models\RoutingStep;
use App\Models\User;
use App\Support\Decimal;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that creates, edits or changes the status of a BOM.
 *
 * Transactions retry because concurrent hierarchy checks may deadlock by design:
 * the database then lets one of them win and the other re-validates.
 */
class BOMVersionService
{
    private const TRANSACTION_ATTEMPTS = 3;

    /** Added to existing step numbers while they are being renumbered, to stay clear of the unique index. */
    private const STEP_NUMBER_OFFSET = 1000000;

    public function __construct(
        private BOMValidationService $validation,
        private BOMUsageChecker $usage,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated StoreBOMRequest data.
     */
    public function createDraft(array $data, User $user): Bom
    {
        return DB::transaction(function () use ($data, $user): Bom {
            $product = Item::lockForUpdate()->findOrFail($data['product_id']);
            $version = (int) ($data['version'] ?? $this->nextVersion($product));
            $routingSteps = $this->withProcessDefaults($data['routing_steps'] ?? []);

            $this->validation->ensureVersionIsAvailable($product, $version);
            $this->validation->validateDraft($product, $data['unit'], $data['materials'], $routingSteps);

            $bom = Bom::create([
                ...Arr::only($data, ['product_id', 'base_quantity', 'unit', 'effective_date', 'description', 'custom_values']),
                'version' => $version,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
            $bom->recordChange(BomChangeEvent::Created, $user, "Draft version {$version} created.");

            $this->syncRoutingSteps($bom, $routingSteps, $user);
            $this->syncMaterials($bom, $data['materials'], $user);

            return $bom;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * @param  array<string, mixed>  $data  Validated UpdateBOMRequest data.
     */
    public function updateDraft(Bom $bom, array $data, User $user): Bom
    {
        return DB::transaction(function () use ($bom, $data, $user): Bom {
            $bom = Bom::lockForUpdate()->findOrFail($bom->id);
            $this->ensureEditable($bom);

            $routingSteps = $this->withProcessDefaults($data['routing_steps'] ?? []);
            $this->validation->validateDraft($bom->product, $data['unit'], $data['materials'], $routingSteps);

            $bom->fill(Arr::only($data, ['base_quantity', 'unit', 'effective_date', 'description', 'custom_values']));
            $this->recordFieldChanges($bom, $bom, BomChangeEvent::Updated, $user);
            $bom->updated_by = $user->id;
            $bom->save();

            $this->syncRoutingSteps($bom, $routingSteps, $user);
            $this->syncMaterials($bom, $data['materials'], $user);

            return $bom;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Change only the routing of a draft. Header and materials stay as they are; a material keeps its
     * step when that step is renumbered.
     *
     * @param  array<int|string, array<string, mixed>>  $steps  Validated UpdateRoutingRequest data.
     */
    public function updateRouting(Bom $bom, array $steps, User $user): Bom
    {
        return DB::transaction(function () use ($bom, $steps, $user): Bom {
            $bom = Bom::lockForUpdate()->findOrFail($bom->id);
            $numbers = collect($steps)->whereNotNull('id')->pluck('step_number', 'id');

            return $this->updateDraft($bom, [
                ...$bom->only(['base_quantity', 'unit']),
                'materials' => $bom->items()->get()->map(fn (BomItem $line): array => [
                    ...$line->only(['id', 'item_id', 'quantity', 'unit', 'wastage_percent']),
                    'step_number' => $numbers->get($line->routing_step_id),
                ])->all(),
                'routing_steps' => $steps,
            ], $user);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Copy any BOM into a new draft version of the same product. The source is not changed.
     *
     * Master data is not re-validated here, so that a BOM whose material became
     * inactive can still be revised. Saving or activating the draft validates it.
     */
    public function createNewVersion(Bom $source, User $user): Bom
    {
        return DB::transaction(function () use ($source, $user): Bom {
            $product = Item::lockForUpdate()->findOrFail($source->product_id);
            $audit = ['created_by' => $user->id, 'updated_by' => $user->id];

            $bom = Bom::create([
                ...$source->only(['product_id', 'base_quantity', 'unit', 'effective_date', 'description', 'custom_values']),
                ...$audit,
                'version' => $this->nextVersion($product),
            ]);

            $stepIds = [];

            foreach ($source->routingSteps()->get() as $step) {
                $copy = $step->replicate(['bom_id'])->fill($audit);
                $bom->routingSteps()->save($copy);
                $stepIds[$step->id] = $copy->id;
            }

            foreach ($source->items()->get() as $line) {
                $bom->items()->save($line->replicate(['bom_id'])->fill([
                    ...$audit,
                    'routing_step_id' => $stepIds[$line->routing_step_id] ?? null,
                ]));
            }

            $bom->recordChange(
                BomChangeEvent::VersionCreated,
                $user,
                "Draft version {$bom->version} created from version {$source->version}.",
                'version',
                (string) $source->version,
                (string) $bom->version,
            );

            return $bom;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Activate a draft and deactivate the product's current active BOM, atomically.
     */
    public function activate(Bom $bom, User $user): Bom
    {
        return DB::transaction(function () use ($bom, $user): Bom {
            // The product row serialises activations of different versions of one product.
            $product = Item::lockForUpdate()->findOrFail($bom->product_id);
            $bom = Bom::lockForUpdate()->findOrFail($bom->id);

            if (! $bom->isDraft()) {
                throw new BomStateException($bom, "Only a draft BOM can be activated; this BOM is {$bom->status->value}.");
            }

            $this->validation->validateForActivation($bom, $product);

            $activeBoms = Bom::whereBelongsTo($product, 'product')
                ->where('status', BomStatus::Active)
                ->lockForUpdate()
                ->get();

            foreach ($activeBoms as $activeBom) {
                $this->changeStatus($activeBom, BomStatus::Inactive, BomChangeEvent::Deactivated, "Replaced by version {$bom->version}.", $user);
            }

            $this->changeStatus($bom, BomStatus::Active, BomChangeEvent::Activated, "Version {$bom->version} activated.", $user);

            return $bom;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * @throws BomStateException
     */
    public function ensureEditable(Bom $bom): void
    {
        if ($this->usage->isReferencedByWorkOrder($bom)) {
            throw new BomStateException($bom, 'This BOM is used by a Work Order and cannot be edited. Create a new version instead.');
        }

        if (! $bom->isDraft()) {
            throw new BomStateException($bom, "This BOM is {$bom->status->value} and cannot be edited. Create a new version instead.");
        }
    }

    private function nextVersion(Item $product): int
    {
        return (int) $product->boms()->max('version') + 1;
    }

    private function changeStatus(Bom $bom, BomStatus $status, BomChangeEvent $event, string $description, User $user): void
    {
        $previous = $bom->status;
        $bom->status = $status;
        $bom->updated_by = $user->id;
        $bom->save();
        $bom->recordChange($event, $user, $description, 'status', $previous->value, $status->value);
    }

    /**
     * Complete each step with a snapshot of its process: the name, and every time the user left out.
     * A chosen machine also determines the machine type.
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array<int|string, array<string, mixed>>
     */
    private function withProcessDefaults(array $rows): array
    {
        $processes = Process::findMany(Arr::pluck($rows, 'process_id'))->keyBy('id');
        $machineTypeIds = Machine::whereKey(array_filter(Arr::pluck($rows, 'machine_id')))->pluck('machine_type_id', 'id');

        return array_map(function (array $row) use ($processes, $machineTypeIds): array {
            $process = $processes->get($row['process_id'] ?? null);

            return [
                ...$row,
                'process_name' => $process?->name,
                'machine_type_id' => $row['machine_type_id'] ?? $machineTypeIds->get($row['machine_id'] ?? null),
                'machine_id' => $row['machine_id'] ?? null,
                'setup_minutes' => $row['setup_minutes'] ?? $process?->default_setup_minutes,
                'run_minutes_per_piece' => $row['run_minutes_per_piece'] ?? $process?->default_run_minutes_per_piece,
                'batch_minutes' => $row['batch_minutes'] ?? $process?->default_batch_minutes ?? '0',
                'inspection_required' => $row['inspection_required'] ?? $process?->inspection_required,
                'operation_description' => $row['operation_description'] ?? null,
            ];
        }, $rows);
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows
     */
    private function syncRoutingSteps(Bom $bom, array $rows, User $user): void
    {
        $existing = $bom->routingSteps()->get()->keyBy('id');
        $this->ensureRowsBelongToBom($rows, $existing->keys()->all(), 'routing_steps');

        foreach ($existing->except(Arr::pluck($rows, 'id')) as $removed) {
            $bom->recordChange(BomChangeEvent::RoutingStepRemoved, $user, "Routing step {$removed->step_number} removed.", 'routing_step', "{$removed->step_number} {$removed->process_name}");
            $removed->delete();
        }

        if ($existing->isNotEmpty()) {
            $bom->routingSteps()->increment('step_number', self::STEP_NUMBER_OFFSET);
        }

        foreach ($rows as $row) {
            $attributes = Arr::only($row, ['step_number', 'process_id', 'process_name', 'machine_group_id', 'machine_type_id', 'machine_id', 'setup_minutes', 'run_minutes_per_piece', 'batch_minutes', 'inspection_required', 'operation_description']);
            $attributes['updated_by'] = $user->id;
            $step = $existing->get($row['id'] ?? null);

            if ($step === null) {
                $step = $bom->routingSteps()->create([...$attributes, 'created_by' => $user->id]);
                $bom->recordChange(BomChangeEvent::RoutingStepAdded, $user, "Routing step {$step->step_number} added.", 'routing_step', null, "{$step->step_number} {$step->process_name}");

                continue;
            }

            if ($step->process_id === (int) $attributes['process_id']) {
                // Same process: keep the name snapshot, even if the master was renamed since.
                unset($attributes['process_name']);
            }

            $previousNumber = $step->step_number;
            $step->fill($attributes);
            $this->recordFieldChanges($bom, $step, BomChangeEvent::RoutingStepUpdated, $user, "Routing step {$previousNumber}");

            // The stored number is currently offset, so it must be written even when it did not change.
            $step->syncOriginalAttribute('step_number');
            $step->save();
            RoutingStep::whereKey($step->id)->update(['step_number' => $step->step_number]);
        }
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows
     */
    private function syncMaterials(Bom $bom, array $rows, User $user): void
    {
        $existing = $bom->items()->with('item')->get()->keyBy('id');
        $this->ensureRowsBelongToBom($rows, $existing->keys()->all(), 'materials');

        $stepIds = $bom->routingSteps()->pluck('id', 'step_number');
        $codes = Item::whereKey(Arr::pluck($rows, 'item_id'))->pluck('code', 'id');

        foreach ($existing->except(Arr::pluck($rows, 'id')) as $removed) {
            $bom->recordChange(BomChangeEvent::MaterialRemoved, $user, "Material {$removed->item->code} removed.", 'material', $this->describe($removed, $removed->item->code));
            $removed->delete();
        }

        foreach ($rows as $row) {
            $attributes = [
                ...Arr::only($row, ['item_id', 'quantity', 'unit']),
                'wastage_percent' => $row['wastage_percent'] ?? '0',
                'routing_step_id' => $stepIds->get($row['step_number'] ?? null),
                'updated_by' => $user->id,
            ];
            $line = $existing->get($row['id'] ?? null);
            $code = $codes->get($row['item_id']);

            if ($line === null) {
                $line = $bom->items()->create([...$attributes, 'created_by' => $user->id]);
                $bom->recordChange(BomChangeEvent::MaterialAdded, $user, "Material {$code} added.", 'material', null, $this->describe($line, $code));

                continue;
            }

            $line->fill($attributes);
            $this->recordFieldChanges($bom, $line, BomChangeEvent::MaterialUpdated, $user, "Material {$code}");
            $line->save();
        }
    }

    private function describe(BomItem $line, string $code): string
    {
        return "{$code}: ".Decimal::trim($line->quantity)." {$line->unit}, wastage ".Decimal::trim($line->wastage_percent).'%';
    }

    /**
     * Log every unsaved change on $model, before it is saved. A changed process is logged by its name.
     */
    private function recordFieldChanges(Bom $bom, Model $model, BomChangeEvent $event, User $user, string $subject = 'BOM'): void
    {
        foreach (array_keys(Arr::except($model->getDirty(), ['updated_by', 'process_id'])) as $field) {
            $bom->recordChange(
                $event,
                $user,
                "{$subject}: ".str_replace('_', ' ', $field).' changed.',
                $field,
                $this->displayValue($field, $model->getOriginal($field)),
                $this->displayValue($field, $model->getAttribute($field)),
            );
        }
    }

    /**
     * Text for the history: codes and names rather than foreign keys, which may stop resolving later.
     */
    private function displayValue(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $field === 'item_id' => Item::whereKey($value)->value('code'),
            $field === 'machine_group_id' => MachineGroup::whereKey($value)->value('code'),
            $field === 'machine_type_id' => MachineType::whereKey($value)->value('code'),
            $field === 'machine_id' => Machine::whereKey($value)->value('code'),
            $field === 'routing_step_id' => RoutingStep::whereKey($value)->value('process_name'),
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) => implode(', ', array_filter($value, filled(...))),
            default => (string) $value,
        };
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows
     * @param  list<int>  $existingIds
     *
     * @throws ValidationException
     */
    private function ensureRowsBelongToBom(array $rows, array $existingIds, string $key): void
    {
        foreach ($rows as $index => $row) {
            if (isset($row['id']) && ! in_array((int) $row['id'], $existingIds, true)) {
                throw ValidationException::withMessages(["{$key}.{$index}.id" => 'This row no longer belongs to this BOM. Reload the page and try again.']);
            }
        }
    }
}
