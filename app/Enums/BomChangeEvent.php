<?php

namespace App\Enums;

enum BomChangeEvent: string
{
    case Created = 'created';
    case VersionCreated = 'version_created';
    case Updated = 'updated';
    case Activated = 'activated';
    case Deactivated = 'deactivated';
    case MaterialAdded = 'material_added';
    case MaterialUpdated = 'material_updated';
    case MaterialRemoved = 'material_removed';
    case RoutingStepAdded = 'routing_step_added';
    case RoutingStepUpdated = 'routing_step_updated';
    case RoutingStepRemoved = 'routing_step_removed';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}
