<?php

namespace App\Services;

use App\Models\Bom;
use App\Models\WorkOrder;

/**
 * Tells whether a BOM is referenced by a Work Order.
 * The edit service refuses to change such a BOM.
 */
class BOMUsageChecker
{
    public function isReferencedByWorkOrder(Bom $bom): bool
    {
        return WorkOrder::whereBelongsTo($bom)->exists();
    }
}
