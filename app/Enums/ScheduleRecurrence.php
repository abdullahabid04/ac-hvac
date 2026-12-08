<?php

namespace App\Enums;

enum ScheduleRecurrence: string
{
    case Once = 'once';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Once => 'One time',
            self::Daily => 'Every day',
            self::Weekly => 'Every week',
            self::Monthly => 'Every month',
        };
    }

    public function needsDayOfWeek(): bool
    {
        return $this === self::Weekly;
    }

    public function needsDayOfMonth(): bool
    {
        return $this === self::Monthly;
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
