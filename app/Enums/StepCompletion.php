<?php

namespace App\Enums;

enum StepCompletion: string
{
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Confirmed = 'confirmed';

    public function label(): string
    {
        return match ($this) {
            self::Dispatched => 'Commands dispatched',
            self::Delivered => 'Commands delivered to device',
            self::Confirmed => 'Physical state confirmed',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Dispatched => 'Move on once the backend has queued the desired state. Fastest; does not prove delivery.',
            self::Delivered => 'Move on once the device has received the desired state in a heartbeat response.',
            self::Confirmed => 'Move on only after the device reports the requested physical state. May stall on offline devices.',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
