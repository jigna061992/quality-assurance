<?php

namespace App\Http\Controllers;

use App\Enums\BomStatus;
use App\Http\Requests\ListBOMsRequest;
use App\Http\Requests\StoreBOMRequest;
use App\Http\Requests\UpdateBOMRequest;
use App\Http\Resources\ProcessResource;
use App\Models\Bom;
use App\Models\Item;
use App\Models\Process;
use App\Services\BOMVersionService;
use App\Support\UnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BOMController extends Controller
{
    public function __construct(private BOMVersionService $versions) {}

    public function index(ListBOMsRequest $request): View
    {
        return view('boms.index', [
            'boms' => $request->boms(),
            'products' => Item::products()->orderBy('code')->get(),
            'statuses' => BomStatus::cases(),
        ]);
    }

    public function create(): View
    {
        return view('boms.create', $this->formOptions(new Bom));
    }

    public function store(StoreBOMRequest $request): RedirectResponse
    {
        $bom = $this->versions->createDraft($request->validated(), $request->user());

        return redirect()->route('boms.show', $bom)->with('success', "{$bom->number()} was created as a draft.");
    }

    public function show(Bom $bom): View
    {
        $bom->load(['product', 'creator', 'items.item', 'items.routingStep', 'routingSteps.process', 'routingSteps.machineGroup', 'routingSteps.machineType', 'routingSteps.machine']);

        return view('boms.show', [
            'bom' => $bom,
            'changeLogs' => $bom->changeLogs()->with('user')->latest('id')->paginate(20, pageName: 'history'),
        ]);
    }

    public function edit(Bom $bom): View
    {
        $this->versions->ensureEditable($bom);
        $bom->load(['product', 'items.routingStep', 'routingSteps']);

        return view('boms.edit', $this->formOptions($bom));
    }

    public function update(UpdateBOMRequest $request, Bom $bom): RedirectResponse
    {
        $bom = $this->versions->updateDraft($bom, $request->validated(), $request->user());

        return redirect()->route('boms.show', $bom)->with('success', "{$bom->number()} was updated.");
    }

    public function activate(Request $request, Bom $bom): RedirectResponse
    {
        $bom = $this->versions->activate($bom, $request->user());

        return redirect()->route('boms.show', $bom)->with('success', "{$bom->number()} is now the active BOM.");
    }

    public function newVersion(Request $request, Bom $bom): RedirectResponse
    {
        $draft = $this->versions->createNewVersion($bom, $request->user());

        return redirect()->route('boms.show', $draft)->with('success', "{$draft->number()} was created as a draft copy of version {$bom->version}.");
    }

    public function tree(Bom $bom): View
    {
        return view('boms.tree', ['bom' => $bom, 'tree' => $bom->toTree()]);
    }

    /**
     * Selectable master data, plus inactive records this BOM already uses so the form can show them.
     *
     * @return array<string, mixed>
     */
    private function formOptions(Bom $bom): array
    {
        $processes = Process::withSelectableMachines()
            ->where(fn ($query) => $query->active())
            ->orWhereIn('id', $bom->routingSteps->pluck('process_id')->filter())
            ->orderBy('code')
            ->get();

        return [
            'bom' => $bom,
            'products' => $bom->exists
                ? collect()
                : Item::active()->products()->withMax('boms', 'version')->orderBy('code')->get(),
            'materials' => Item::query()
                ->where(fn ($query) => $query->active()->usableAsComponent())
                ->orWhereIn('id', $bom->items->pluck('item_id'))
                ->orderBy('code')
                ->get(),
            'processes' => $processes,
            'processCatalog' => ProcessResource::collection($processes)->resolve(),
            'units' => UnitConverter::units(),
        ];
    }
}
