<?php

namespace App\Enums;

enum WorkOrderStatus: string
{
    case Draft = 'draft';
    case Released = 'released';
    case InProgress = 'in_progress';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    /** Statuses in which production can be recorded and material issued. */
    public const OPEN_FOR_PRODUCTION = [self::Released, self::InProgress];

    /** Statuses in which unused material can be returned to the store. */
    public const OPEN_FOR_RETURNS = [self::Released, self::InProgress, self::OnHold, self::Completed];

    /** Orders with nothing left to deliver; they are never late. */
    public const FINISHED = [self::Completed, self::Closed, self::Cancelled];

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    /**
     * @param  self|null  $beforeHold  The status to resume, for an order on hold.
     * @return list<self>
     */
    public function nextStatuses(?self $beforeHold = null): array
    {
        return match ($this) {
            self::Draft => [self::Released, self::Cancelled],
            self::Released => [self::InProgress, self::OnHold, self::Cancelled],
            self::InProgress => [self::OnHold, self::Completed],
            self::OnHold => [$beforeHold ?? self::Released, self::Cancelled],
            self::Completed => [self::Closed],
            self::Closed, self::Cancelled => [],
        };
    }

    public function needsReason(): bool
    {
        return in_array($this, [self::OnHold, self::Cancelled], true);
    }
}
