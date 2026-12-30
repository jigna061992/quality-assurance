<?php

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Services\Planning\LateOrderService;
use Illuminate\View\View;

class LateOrderController extends Controller
{
    public function __invoke(LateOrderService $lateOrders): View
    {
        return view('planning.late-orders', ['rows' => $lateOrders->rows()]);
    }
}
