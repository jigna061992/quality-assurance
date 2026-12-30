<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\CheckBomStockRequest;
use App\Services\BomStockCheckService;
use Illuminate\Http\JsonResponse;

class BomStockController extends Controller
{
    /**
     * Stock of the materials on a BOM form that may not be saved yet. Changes nothing.
     */
    public function __invoke(CheckBomStockRequest $request, BomStockCheckService $stock): JsonResponse
    {
        $input = $request->validated();

        return response()->json(['data' => (object) $stock->check($input['base_quantity'] ?? null, $input['planned_quantity'] ?? null, $input['lines'])->all()]);
    }
}
