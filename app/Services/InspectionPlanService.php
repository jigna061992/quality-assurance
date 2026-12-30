<?php

namespace App\Services;

use App\Enums\RecordStatus;
use App\Models\InspectionPlan;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Keeps one active inspection plan per product. The product is locked, so that two plans cannot
 * be activated at the same time.
 */
class InspectionPlanService
{
    /**
     * Submitted inspections keep their own copy of the lines, so replacing them is safe.
     *
     * @param  array<string, mixed>  $data  Validated by InspectionPlanRequest.
     */
    public function save(InspectionPlan $plan, array $data, User $user): void
    {
        DB::transaction(function () use ($plan, $data, $user): void {
            Item::whereKey($data['item_id'])->lockForUpdate()->firstOrFail();
            $plan->fill([...collect($data)->except('items')->all(), 'updated_by' => $user->id])->save();
            $plan->items()->delete();
            $plan->items()->createMany(array_map(
                fn (array $line, int $index): array => [...$line, 'line_number' => $index + 1, 'created_by' => $user->id, 'updated_by' => $user->id],
                $data['items'],
                array_keys($data['items']),
            ));
            $this->deactivateOthers($plan, $user);
        });
    }

    public function toggleStatus(InspectionPlan $plan, User $user): void
    {
        DB::transaction(function () use ($plan, $user): void {
            Item::whereKey($plan->item_id)->lockForUpdate()->firstOrFail();
            $plan->toggleStatus($user);
            $this->deactivateOthers($plan, $user);
        });
    }

    private function deactivateOthers(InspectionPlan $plan, User $user): void
    {
        if ($plan->isActive()) {
            InspectionPlan::active()->where('item_id', $plan->item_id)->whereKeyNot($plan->id)
                ->update(['status' => RecordStatus::Inactive, 'updated_by' => $user->id]);
        }
    }
}
