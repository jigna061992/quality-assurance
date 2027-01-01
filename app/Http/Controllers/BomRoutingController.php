<?php

namespace App\Http\Controllers;

use App\Models\Bom;
use Illuminate\View\View;

class BomRoutingController extends Controller
{
    /**
     * Overview of the routing of every BOM. Routing is edited on the BOM form, or on its own page by
     * users who may not change the materials.
     */
    public function __invoke(): View
    {
        return view('bom-routing.index', [
            'boms' => Bom::with(['product', 'routingSteps'])->latest('id')->paginate(15),
        ]);
    }
}
