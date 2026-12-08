<?php

namespace App\Services;

use App\Enums\ScheduleRecurrence;
use App\Models\Schedule;
use Illuminate\Support\Carbon;

/**
 * Stateless schedule arithmetic. Every calculation happens in the schedule's
 * own timezone and is returned as UTC for storage, so daylight-saving changes
 * do not shift a 09:00 local run to 08:00 or 10:00.
 */
class SchedulePlanner
{
    public function nextRunAfter(Schedule $schedule, ?Carbon $from = null): ?Carbon
    {
        $timezone = $schedule->timezone ?: 'UTC';
        $from = ($from ? $from->copy() : now())->setTimezone($timezone);

        [$hour, $minute] = $this->timeParts((string) ($schedule->time_of_day ?: '09:00'));

        $candidate = match ($schedule->recurrence()) {
            ScheduleRecurrence::Once => $this->onceCandidate($schedule, $timezone, $hour, $minute, $from),
            ScheduleRecurrence::Daily => $this->dailyCandidate($from, $hour, $minute),
            ScheduleRecurrence::Weekly => $this->weeklyCandidate($from, $hour, $minute, (int) ($schedule->day_of_week ?? 0)),
            ScheduleRecurrence::Monthly => $this->monthlyCandidate($from, $hour, $minute, (int) ($schedule->day_of_month ?? 1)),
        };

        return $candidate?->setTimezone('UTC');
    }

    public function occurrenceKey(Carbon $scheduledFor): string
    {
        return $scheduledFor->copy()->utc()->format('YmdHis');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function timeParts(string $value): array
    {
        $parts = explode(':', $value);
        $hour = (int) ($parts[0] ?? 9);
        $minute = (int) ($parts[1] ?? 0);

        return [min(23, max(0, $hour)), min(59, max(0, $minute))];
    }

    private function onceCandidate(Schedule $schedule, string $timezone, int $hour, int $minute, Carbon $from): ?Carbon
    {
        if (! $schedule->run_date) {
            return null;
        }

        $candidate = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $schedule->run_date->format('Y-m-d').sprintf(' %02d:%02d:00', $hour, $minute),
            $timezone,
        );

        if ($candidate === false) {
            return null;
        }

        return $candidate->greaterThan($from) ? $candidate : null;
    }

    private function dailyCandidate(Carbon $from, int $hour, int $minute): Carbon
    {
        $candidate = $from->copy()->startOfDay()->setTime($hour, $minute);

        if ($candidate->lessThanOrEqualTo($from)) {
            $candidate->addDay();
        }

        return $candidate;
    }

    private function weeklyCandidate(Carbon $from, int $hour, int $minute, int $dayOfWeek): Carbon
    {
        $dayOfWeek = min(6, max(0, $dayOfWeek));
        $candidate = $from->copy()->startOfDay()->setTime($hour, $minute);

        for ($i = 0; $i < 8; $i++) {
            if ($candidate->dayOfWeek === $dayOfWeek && $candidate->greaterThan($from)) {
                return $candidate;
            }

            $candidate->addDay();
        }

        return $candidate;
    }

    private function monthlyCandidate(Carbon $from, int $hour, int $minute, int $dayOfMonth): Carbon
    {
        $dayOfMonth = max(1, min(31, $dayOfMonth));
        $month = $from->copy()->startOfMonth();

        for ($i = 0; $i < 14; $i++) {
            $candidate = $month->copy()->addMonthsNoOverflow($i)->setTime($hour, $minute);
            $candidate->day(min($dayOfMonth, $candidate->daysInMonth));

            if ($candidate->greaterThan($from)) {
                return $candidate;
            }
        }

        return $from->copy()->addMonthNoOverflow()->startOfMonth()->setTime($hour, $minute);
    }
}
