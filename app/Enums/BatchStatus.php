<?php

namespace App\Enums;

use App\Models\User;

enum BatchStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Blocked = 'blocked';
    case Expired = 'expired';

    public function label(): string
    {
        return $this === self::Pending ? 'Pending Inspection' : ucfirst($this->value);
    }

    /**
     * Statuses a new batch may start with. Only quality staff may skip the incoming inspection.
     *
     * @return list<self>
     */
    public static function forReceiptBy(User $user): array
    {
        return $user->can('stock.update_quality')
            ? [self::Pending, self::Accepted, self::Rejected, self::Blocked]
            : [self::Pending, self::Blocked];
    }

    /**
     * Statuses the user may change this status to. Store staff may only withdraw stock from use.
     *
     * @return list<self>
     */
    public function changeableBy(User $user): array
    {
        $statuses = match (true) {
            $user->can('stock.update_quality') => self::cases(),
            $user->can('stock.manage') && in_array($this, [self::Pending, self::Accepted], true) => [self::Blocked, self::Expired],
            default => [],
        };

        return array_values(array_filter($statuses, fn (self $status): bool => $status !== $this));
    }
}
