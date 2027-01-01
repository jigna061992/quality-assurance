<?php

namespace App\View\Components;

use App\Enums\ItemType;
use App\Enums\RecordStatus;
use App\Support\CurrentIndustry;
use App\Support\UnitConverter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;

/**
 * "Add New Material" dialog of the BOM material lines. Rendered only for users who may manage items.
 */
class MaterialModal extends Component
{
    public function shouldRender(): bool
    {
        return Gate::allows('items.manage');
    }

    public function render(): View
    {
        return view('components.material-modal', [
            'types' => [ItemType::Material->value => 'Raw material', ItemType::Product->value => 'Product (subassembly)'],
            'units' => UnitConverter::units(),
            'requiresExpiry' => (bool) app(CurrentIndustry::class)->template()?->requiresExpiry(),
            'statuses' => RecordStatus::cases(),
        ]);
    }
}
