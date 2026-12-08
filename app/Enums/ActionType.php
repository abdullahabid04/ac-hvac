<?php

namespace App\Enums;

enum ActionType: string
{
    case TurnOn = 'turn_on';
    case TurnOff = 'turn_off';
    case SetTemperature = 'set_temperature';

    public function label(): string
    {
        return match ($this) {
            self::TurnOn => 'Turn ON',
            self::TurnOff => 'Turn OFF',
            self::SetTemperature => 'Set temperature',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }

    public function requiresSetpoint(): bool
    {
        return $this === self::SetTemperature;
    }

    /**
     * Translate the action plus its saved parameters into the desired-state
     * payload understood by the existing command pipeline.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function desiredState(array $parameters = []): array
    {
        return match ($this) {
            self::TurnOn => ['power' => 'on'],
            self::TurnOff => ['power' => 'off'],
            self::SetTemperature => ['temperature_setpoint_c' => (int) ($parameters['temperature_setpoint_c'] ?? 0)],
        };
    }
}
