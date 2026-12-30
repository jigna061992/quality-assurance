<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\StoreItemRequest;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class ItemController extends Controller
{
    public function store(StoreItemRequest $request): JsonResponse
    {
        try {
            $item = Item::create([
                ...$request->validated(),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The same form was submitted twice at the same moment, so both passed validation.
            throw ValidationException::withMessages(['code' => 'The code has already been taken.']);
        }

        return ItemResource::make($item)->response()->setStatusCode(201);
    }
}
