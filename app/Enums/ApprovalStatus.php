<?php

namespace App\Enums;

/**
 * Decision of an administrator about a registration.
 */
enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return $this === self::Pending ? 'Pending Approval' : ucfirst($this->value);
    }
}
