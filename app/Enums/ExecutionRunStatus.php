<?php

namespace App\Enums;

enum ExecutionRunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case PartiallyCompleted = 'partially_completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Running => 'Running',
            self::Completed => 'Completed',
            self::PartiallyCompleted => 'Partially completed',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::PartiallyCompleted, self::Failed, self::Cancelled], true);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Completed => 'badge-online',
            self::Failed => 'badge-danger',
            self::Cancelled => 'badge-unknown',
            self::PartiallyCompleted => 'badge-warning',
            default => 'badge-info',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
