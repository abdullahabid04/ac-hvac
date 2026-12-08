<?php

namespace App\Enums;

enum TargetType: string
{
    case Group = 'group';
    case Filter = 'filter';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Group => 'Saved AC group',
            self::Filter => 'Dynamic filter',
            self::Manual => 'Manual selection',
        };
    }

    public function isDynamic(): bool
    {
        return $this !== self::Manual;
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
