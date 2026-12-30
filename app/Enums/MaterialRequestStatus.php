<?php

namespace App\Enums;

use App\Models\User;

/**
 * Partially received and received are set by stock receipts, never by hand.
 */
enum MaterialRequestStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /** Requests for which a delivery can be recorded. */
    public const OPEN_FOR_RECEIPT = [self::Approved, self::Ordered, self::PartiallyReceived];

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    /**
     * @return list<self>
     */
    public function changeableBy(User $user): array
    {
        $statuses = [];

        if ($user->can('material_requests.create')) {
            $statuses = match ($this) {
                self::Draft => [self::Pending, self::Cancelled],
                self::Pending => [self::Cancelled],
                default => [],
            };
        }

        if ($user->can('material_requests.manage')) {
            $statuses = [...$statuses, ...match ($this) {
                self::Pending => [self::Approved, self::Rejected],
                self::Approved => [self::Ordered, self::Cancelled],
                self::Ordered, self::PartiallyReceived => [self::Cancelled],
                default => [],
            }];
        }

        return $statuses;
    }
}
