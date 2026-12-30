<?php

namespace App\Enums;

enum ItemType: string
{
    case Material = 'material';
    case Product = 'product';

    public function label(): string
    {
        return match ($this) {
            self::Material => 'Raw Material',
            self::Product => 'Finished Product',
        };
    }
}
