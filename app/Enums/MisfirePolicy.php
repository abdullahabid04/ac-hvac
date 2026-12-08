<?php

namespace App\Enums;

enum MisfirePolicy: string
{
    case RunOnce = 'run_once';
    case Skip = 'skip';
    case WithinWindow = 'within_window';

    public function label(): string
    {
        return match ($this) {
            self::RunOnce => 'Run once when the scheduler recovers',
            self::Skip => 'Skip the missed occurrence',
            self::WithinWindow => 'Run only inside the allowed lateness window',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::RunOnce => 'One catch-up run is created, never a burst of them.',
            self::Skip => 'The missed occurrence is recorded as skipped.',
            self::WithinWindow => 'Catch up only if the lateness is inside the grace window; otherwise skip.',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
