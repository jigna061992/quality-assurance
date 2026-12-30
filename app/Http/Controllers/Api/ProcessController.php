<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\StoreRoutingProcessRequest;
use App\Http\Resources\ProcessResource;
use App\Models\Process;
use App\Services\ProcessMasterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProcessController extends Controller
{
    /**
     * Active processes with their default times and selectable machines.
     */
    public function index(): AnonymousResourceCollection
    {
        return ProcessResource::collection(Process::active()->withSelectableMachines()->orderBy('code')->get());
    }

    /**
     * Create a process from the BOM routing. Its machine type becomes the only compatible one;
     * more types can be added in the Process Master.
     */
    public function store(StoreRoutingProcessRequest $request, ProcessMasterService $processes): JsonResponse
    {
        $process = $processes->save(
            new Process,
            $request->safe()->except('machine_group_id'),
            [$request->validated('default_machine_type_id')],
            $request->user(),
        );

        return ProcessResource::make(Process::withSelectableMachines()->findOrFail($process->id))
            ->response()
            ->setStatusCode(201);
    }
}
