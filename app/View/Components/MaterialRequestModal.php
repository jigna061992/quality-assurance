<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;

/**
 * "Create Material Request" dialog of the BOM material lines.
 */
class MaterialRequestModal extends Component
{
    /**
     * @param  int|null  $bomId  Null while the BOM is not saved yet.
     */
    public function __construct(public ?int $bomId = null) {}

    public function shouldRender(): bool
    {
        return Gate::allows('material_requests.create');
    }

    public function render(): View
    {
        return view('components.material-request-modal');
    }
}
