<?php

namespace App\Enums;

enum FailurePolicy: string
{
    case Continue = 'continue';
    case StopOnFailure = 'stop_on_failure';
    case ContinueAndReport = 'continue_and_report';

    public function label(): string
    {
        return match ($this) {
            self::Continue => 'Continue on failure',
            self::StopOnFailure => 'Stop on failure',
            self::ContinueAndReport => 'Continue and report failures',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Continue => 'Failed targets are ignored and later steps still run.',
            self::StopOnFailure => 'A qualifying failure stops the workflow before the next step.',
            self::ContinueAndReport => 'Later steps run, and failures stay in the final report.',
        };
    }

    public function stopsWorkflow(): bool
    {
        return $this === self::StopOnFailure;
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
