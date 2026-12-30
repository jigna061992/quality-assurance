<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CalculateMaterialsRequest;
use App\Http\Requests\ListBOMsRequest;
use App\Http\Requests\StoreBOMRequest;
use App\Http\Requests\UpdateBOMRequest;
use App\Http\Resources\BomResource;
use App\Http\Resources\BomTreeResource;
use App\Models\Bom;
use App\Services\BOMCalculationService;
use App\Services\BOMTimeCalculationService;
use App\Services\BOMVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BOMController extends Controller
{
    public function __construct(private BOMVersionService $versions) {}

    public function index(ListBOMsRequest $request): AnonymousResourceCollection
    {
        return BomResource::collection($request->boms());
    }

    public function show(Bom $bom): BomResource
    {
        return $this->resource($bom);
    }

    public function store(StoreBOMRequest $request): JsonResponse
    {
        $bom = $this->versions->createDraft($request->validated(), $request->user());

        return $this->resource($bom)->response()->setStatusCode(201);
    }

    public function update(UpdateBOMRequest $request, Bom $bom): BomResource
    {
        return $this->resource($this->versions->updateDraft($bom, $request->validated(), $request->user()));
    }

    public function activate(Request $request, Bom $bom): BomResource
    {
        return $this->resource($this->versions->activate($bom, $request->user()));
    }

    public function newVersion(Request $request, Bom $bom): JsonResponse
    {
        return $this->resource($this->versions->createNewVersion($bom, $request->user()))->response()->setStatusCode(201);
    }

    public function tree(Bom $bom): BomTreeResource
    {
        return new BomTreeResource($bom->toTree());
    }

    public function calculate(
        CalculateMaterialsRequest $request,
        Bom $bom,
        BOMCalculationService $materials,
        BOMTimeCalculationService $times,
    ): JsonResponse {
        $quantity = $request->plannedQuantity();

        return response()->json(['data' => [
            ...$materials->calculate($bom, $quantity),
            'production_time' => $times->calculate($bom, $quantity),
        ]]);
    }

    private function resource(Bom $bom): BomResource
    {
        return new BomResource($bom->load(['product', 'items.item', 'items.routingStep', 'routingSteps.machineGroup', 'routingSteps.machineType', 'routingSteps.machine']));
    }
}
