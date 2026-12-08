<?php

namespace Tests\Feature\Operations;

use App\Enums\MisfirePolicy;
use App\Enums\ScheduleRecurrence;
use App\Enums\TargetType;
use App\Models\AcGroup;
use App\Models\AcModel;
use App\Models\AcUnit;
use App\Models\ActionDefinition;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\IrProfile;
use App\Models\IrProfileVersion;
use App\Models\Organization;
use App\Models\Schedule;
use App\Models\Space;
use App\Models\User;
use App\Services\ScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SchedulingAndTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgAdmin(string $tz = 'UTC'): array
    {
        $org = Organization::factory()->create(['timezone' => $tz]);
        $user = User::factory()->create();
        $user->organizations()->attach($org->id, ['role' => 'organization_admin', 'is_active' => true]);

        return [$org, $user];
    }

    private function createProvisionedAc(Organization $org, string $code): AcUnit
    {
        $space = Space::factory()->create(['organization_id' => $org->id]);
        $model = AcModel::factory()->create();
        $profile = IrProfile::factory()->create(['ac_model_id' => $model->id]);
        $version = IrProfileVersion::factory()->create([
            'ir_profile_id' => $profile->id,
            'validation_status' => 'validated',
            'temperature_min_c' => 16,
            'temperature_max_c' => 30,
        ]);

        $ac = AcUnit::factory()->create([
            'organization_id' => $org->id,
            'space_id' => $space->id,
            'ac_model_id' => $model->id,
            'ir_profile_version_id' => $version->id,
            'asset_code' => $code,
            'status' => 'active',
        ]);

        $device = Device::factory()->create(['organization_id' => $org->id, 'status' => 'active', 'last_seen_at' => now()]);
        DeviceAssignment::create([
            'organization_id' => $org->id,
            'device_id' => $device->id,
            'ac_unit_id' => $ac->id,
            'assigned_at' => now(),
            'is_current' => true,
        ]);

        return $ac;
    }

    public function test_past_one_time_schedule_today_is_rejected(): void
    {
        [$org, $user] = $this->createOrgAdmin('UTC');
        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Turn OFF',
            'action_type' => 'turn_off',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $pastTime = now('UTC')->subMinutes(10);

        $this->expectException(ValidationException::class);

        app(ScheduleService::class)->create($org, $user, [
            'name' => 'Too Late Today',
            'run_type' => Schedule::RUN_TYPE_ACTION,
            'action_definition_id' => $action->id,
            'target_type' => TargetType::Filter->value,
            'target_config' => ['filters' => ['status' => 'active']],
            'recurrence' => ScheduleRecurrence::Once->value,
            'run_date' => $pastTime->toDateString(),
            'time_of_day' => $pastTime->format('H:i'),
            'timezone' => 'UTC',
        ]);
    }

    public function test_misfire_skip_policy_skips_late_run_and_prevents_catchup_burst(): void
    {
        [$org, $user] = $this->createOrgAdmin('UTC');
        $ac = $this->createProvisionedAc($org, 'AC-SCH-01');
        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Morning ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $service = app(ScheduleService::class);
        $schedule = $service->create($org, $user, [
            'name' => 'Daily Skip',
            'run_type' => Schedule::RUN_TYPE_ACTION,
            'action_definition_id' => $action->id,
            'target_type' => TargetType::Manual->value,
            'target_config' => ['ac_unit_ids' => [$ac->id]],
            'recurrence' => ScheduleRecurrence::Daily->value,
            'time_of_day' => '08:00',
            'timezone' => 'UTC',
            'misfire_policy' => MisfirePolicy::Skip->value,
            'misfire_grace_minutes' => 60,
        ]);

        // Simulate cron downtime of 3 days + 15 minutes (even within 60m grace, Skip MUST skip!)
        $schedule->forceFill(['next_run_at' => now()->subDays(3)->subMinutes(15)])->save();

        $stats = $service->runDue();
        $this->assertSame(1, $stats['due']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame(0, $stats['dispatched']);

        // Next run MUST jump into the future (no 3-day catch-up burst on next tick!)
        $schedule->refresh();
        $this->assertTrue($schedule->next_run_at->isFuture());

        $stats2 = $service->runDue();
        $this->assertSame(0, $stats2['due']);
    }

    public function test_organization_timezone_change_recalculates_active_schedules(): void
    {
        [$org, $user] = $this->createOrgAdmin('UTC');
        $ac = $this->createProvisionedAc($org, 'AC-TZ-01');
        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Morning ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $schedule = app(ScheduleService::class)->create($org, $user, [
            'name' => 'Daily 09:00',
            'run_type' => Schedule::RUN_TYPE_ACTION,
            'action_definition_id' => $action->id,
            'target_type' => TargetType::Manual->value,
            'target_config' => ['ac_unit_ids' => [$ac->id]],
            'recurrence' => ScheduleRecurrence::Daily->value,
            'time_of_day' => '09:00',
            'timezone' => 'UTC',
        ]);

        $this->actingAs($user)
            ->put('/settings/organization', [
                'name' => $org->name,
                'timezone' => 'Asia/Karachi',
            ])
            ->assertRedirect();

        $schedule->refresh();
        $this->assertSame('Asia/Karachi', $schedule->timezone);
        $this->assertSame('04:00', $schedule->next_run_at->format('H:i')); // 09:00 PKT = 04:00 UTC
    }

    public function test_scheduled_group_dynamically_resolves_current_membership_at_execution(): void
    {
        [$org, $user] = $this->createOrgAdmin('UTC');
        $ac1 = $this->createProvisionedAc($org, 'AC-DYN-01');
        $ac2 = $this->createProvisionedAc($org, 'AC-DYN-02');

        $group = AcGroup::create([
            'organization_id' => $org->id,
            'name' => 'Dynamic Wing',
            'status' => AcGroup::STATUS_ACTIVE,
        ]);
        $group->acUnits()->attach($ac1->id, ['organization_id' => $org->id]);

        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Power ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $service = app(ScheduleService::class);
        $schedule = $service->create($org, $user, [
            'name' => 'Dynamic Group Schedule',
            'run_type' => Schedule::RUN_TYPE_ACTION,
            'action_definition_id' => $action->id,
            'target_type' => TargetType::Group->value,
            'target_config' => ['group_id' => $group->id],
            'recurrence' => ScheduleRecurrence::Daily->value,
            'time_of_day' => '09:00',
            'timezone' => 'UTC',
        ]);

        // Add ac2 AFTER schedule was created
        $group->acUnits()->attach($ac2->id, ['organization_id' => $org->id]);

        $result = $service->runNow($schedule, $user);
        $this->assertSame('dispatched', $result['outcome']);
        $this->assertSame(2, $result['run']->targets_total);
    }
}
