<?php

namespace App\Http\Controllers\Quality;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\ListMasterRecordsRequest;
use App\Http\Requests\Quality\DefectRequest;
use App\Models\Defect;
use App\Models\Process;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DefectController extends Controller
{
    public function index(ListMasterRecordsRequest $request): View
    {
        return view('quality.defects.index', [
            'defects' => Defect::matching($request->validated())->with('process')->orderBy('code')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Defect);
    }

    public function store(DefectRequest $request): RedirectResponse
    {
        return $this->save(new Defect(['created_by' => $request->user()->id]), $request);
    }

    public function edit(Defect $defect): View
    {
        return $this->form($defect);
    }

    public function update(DefectRequest $request, Defect $defect): RedirectResponse
    {
        return $this->save($defect, $request);
    }

    public function toggleStatus(Request $request, Defect $defect): RedirectResponse
    {
        $defect->toggleStatus($request->user());

        return back()->with('success', "{$defect->label()} is now {$defect->status->value}.");
    }

    public function destroy(Defect $defect): RedirectResponse
    {
        if ($defect->rejections()->exists()) {
            return back()->with('error', "{$defect->label()} is used by an inspection and cannot be deleted. Deactivate it instead.");
        }

        $defect->delete();

        return redirect()->route('quality.defects.index')->with('success', "{$defect->label()} was deleted.");
    }

    private function save(Defect $defect, DefectRequest $request): RedirectResponse
    {
        $defect->fill([...$request->validated(), 'updated_by' => $request->user()->id])->save();

        return redirect()->route('quality.defects.index')->with('success', "{$defect->label()} was saved.");
    }

    private function form(Defect $defect): View
    {
        return view('quality.defects.form', [
            'defect' => $defect,
            'processes' => Process::orderBy('name')->get(),
        ]);
    }
}
