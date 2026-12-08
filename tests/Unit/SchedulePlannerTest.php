<?php

namespace Tests\Unit;

use App\Enums\ScheduleRecurrence;
use App\Models\Schedule;
use App\Services\SchedulePlanner;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SchedulePlannerTest extends TestCase
{
    private SchedulePlanner $planner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->planner = new SchedulePlanner();
    }

    public function test_once_schedule_in_future_converts_local_time_to_utc(): void
    {
        $schedule = new Schedule([
            'recurrence' => ScheduleRecurrence::Once->value,
            'run_date' => '2027-06-15',
            'time_of_day' => '09:30',
            'timezone' => 'Asia/Karachi', // UTC+5
        ]);

        $from = Carbon::parse('2027-06-15 00:00:00', 'UTC');
        $next = $this->planner->nextRunAfter($schedule, $from);

        $this->assertNotNull($next);
        $this->assertSame('2027-06-15 04:30:00', $next->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $next->timezoneName);
    }

    public function test_once_schedule_in_past_returns_null(): void
    {
        $schedule = new Schedule([
            'recurrence' => ScheduleRecurrence::Once->value,
            'run_date' => '2026-01-10',
            'time_of_day' => '09:00',
            'timezone' => 'UTC',
        ]);

        $from = Carbon::parse('2026-01-10 09:05:00', 'UTC');
        $this->assertNull($this->planner->nextRunAfter($schedule, $from));
    }

    public function test_daily_schedule_preserves_local_clock_across_dst(): void
    {
        $schedule = new Schedule([
            'recurrence' => ScheduleRecurrence::Daily->value,
            'time_of_day' => '09:00',
            'timezone' => 'America/New_York',
        ]);

        // Day before spring-forward DST (2027-03-14 in US)
        $from = Carbon::parse('2027-03-13 15:00:00', 'UTC'); // 10:00 EST
        $next = $this->planner->nextRunAfter($schedule, $from);

        $this->assertNotNull($next);
        // 2027-03-14 09:00 EDT = 13:00 UTC (shifted from 14:00 UTC EST)
        $this->assertSame('2027-03-14 09:00', $next->copy()->setTimezone('America/New_York')->format('Y-m-d H:i'));
        $this->assertSame('2027-03-14 13:00:00', $next->format('Y-m-d H:i:s'));
    }

    public function test_weekly_schedule_targets_requested_day_of_week(): void
    {
        $schedule = new Schedule([
            'recurrence' => ScheduleRecurrence::Weekly->value,
            'day_of_week' => 1, // Monday
            'time_of_day' => '08:00',
            'timezone' => 'UTC',
        ]);

        // 2027-01-06 is Wednesday
        $from = Carbon::parse('2027-01-06 10:00:00', 'UTC');
        $next = $this->planner->nextRunAfter($schedule, $from);

        $this->assertNotNull($next);
        $this->assertSame(1, $next->dayOfWeek);
        $this->assertSame('2027-01-11 08:00:00', $next->format('Y-m-d H:i:s'));
    }

    public function test_monthly_schedule_clamps_day_31_in_february(): void
    {
        $schedule = new Schedule([
            'recurrence' => ScheduleRecurrence::Monthly->value,
            'day_of_month' => 31,
            'time_of_day' => '18:00',
            'timezone' => 'UTC',
        ]);

        $from = Carbon::parse('2027-02-01 00:00:00', 'UTC');
        $next = $this->planner->nextRunAfter($schedule, $from);

        $this->assertNotNull($next);
        $this->assertSame('2027-02-28 18:00:00', $next->format('Y-m-d H:i:s'));
    }

    public function test_occurrence_key_is_deterministic_utc_timestamp(): void
    {
        $instant = Carbon::parse('2027-06-15 09:30:00', 'Asia/Karachi');
        $this->assertSame('20270615043000', $this->planner->occurrenceKey($instant));
    }
}
