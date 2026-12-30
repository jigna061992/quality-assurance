<?php

namespace App\Enums;

enum WorkOrderType: string
{
    case Customer = 'customer';
    case Stock = 'stock';

    public function label(): string
    {
        return $this === self::Customer ? 'Customer Order' : 'Direct for Stock';
    }
}
