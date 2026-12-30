<?php

namespace App\Http\Controllers;

use App\Models\Bom;
use Illuminate\View\View;

class BomRoutingController extends Controller
{
    /**
     * Read-only overview of the routing of every BOM. Routing itself is edited on the BOM form.
     */
    public function __invoke(): View
    {
        return view('bom-routing.index', [
            'boms' => Bom::with(['product', 'routingSteps'])->latest('id')->paginate(15),
        ]);
    }
}
