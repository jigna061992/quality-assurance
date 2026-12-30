<?php

namespace App\Services;

use App\Enums\MaterialRequestStatus;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaterialRequestService
{
    /**
     * Stock and shortage are taken from the database, never from the form.
     *
     * @param  array<string, mixed>  $data  Validated by StoreMaterialRequestRequest.
     */
    public function create(array $data, User $user): MaterialRequest
    {
        $item = Item::withStockLevels()->findOrFail($data['item_id']);

        return MaterialRequest::create([
            ...$data,
            'accepted_stock' => $item->stock_usable,
            'shortage_quantity' => $item->shortageOf($data['required_quantity']),
            'requested_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function changeStatus(MaterialRequest $request, MaterialRequestStatus $status, User $user): void
    {
        DB::transaction(function () use ($request, $status, $user): void {
            $current = MaterialRequest::lockForUpdate()->findOrFail($request->id);

            if (! in_array($status, $current->status->changeableBy($user), true)) {
                throw ValidationException::withMessages(['status' => "You cannot change this request from {$current->status->label()} to {$status->label()}."]);
            }

            $current->update(['status' => $status, 'updated_by' => $user->id]);
        });
    }
}
