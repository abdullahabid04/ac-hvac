<?php

namespace App\Enums;

enum ExecutionItemStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case AwaitingDelivery = 'awaiting_delivery';
    case Delivered = 'delivered';
    case AwaitingConfirmation = 'awaiting_confirmation';
    case Confirmed = 'confirmed';
    case Failed = 'failed';
    case Expired = 'expired';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Queued => 'Queued',
            self::AwaitingDelivery => 'Awaiting device delivery',
            self::Delivered => 'Delivered',
            self::AwaitingConfirmation => 'Awaiting confirmation',
            self::Confirmed => 'Confirmed',
            self::Failed => 'Failed',
            self::Expired => 'Not delivered (expired)',
            self::Skipped => 'Skipped',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Confirmed, self::Failed, self::Expired, self::Skipped, self::Cancelled], true);
    }

    /**
     * Reportable outcome: the run can finish when every item reaches one of
     * these states. "Expired" is terminal but is not counted as a hard failure
     * because the device was never reachable.
     */
    public function isResolved(): bool
    {
        return $this->isTerminal();
    }

    /** Dispatched: the backend has delivered the request to the command pipeline. */
    public function isDispatched(): bool
    {
        return ! in_array($this, [self::Pending, self::Queued], true);
    }

    /** Delivered: evidence that the device received the desired state. */
    public function isDelivered(): bool
    {
        return in_array($this, [
            self::Delivered,
            self::AwaitingConfirmation,
            self::Confirmed,
        ], true);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Confirmed => 'badge-online',
            self::Failed => 'badge-danger',
            self::Expired => 'badge-offline',
            self::Skipped, self::Cancelled => 'badge-unknown',
            self::AwaitingDelivery, self::AwaitingConfirmation, self::Delivered, self::Queued => 'badge-warning',
            default => 'badge-info',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
