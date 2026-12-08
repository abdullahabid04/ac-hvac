<?php

namespace Tests\Feature\Operations;

use App\Enums\CommandStatus;
use App\Enums\ExecutionItemStatus;
use App\Enums\ExecutionRunStatus;
use App\Enums\FailurePolicy;
use App\Enums\ScheduleRecurrence;
use App\Enums\StepCompletion;
use App\Enums\TargetType;
use App\Models\AcGroup;
use App\Models\AcModel;
use App\Models\AcUnit;
use App\Models\ActionDefinition;
use App\Models\Building;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\Floor;
use App\Models\GeneratedReport;
use App\Models\IrProfile;
use App\Models\IrProfileVersion;
use App\Models\Organization;
use App\Models\Schedule;
use App\Models\Site;
use App\Models\Space;
use App\Models\User;
use App\Models\Workflow;
use App\Services\ExecutionService;
use App\Services\ScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationsEndToEndAndReportingTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgAdmin(): array
    {
        $org = Organization::factory()->create(['timezone' => 'UTC']);
        $user = User::factory()->create();
        $user->organizations()->attach($org->id, ['role' => 'organization_admin', 'is_active' => true]);

        return [$org, $user];
    }

    private function createProvisionedAc(Organization $org, Space $space, string $code, string $serial): array
    {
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

        $device = Device::factory()->create([
            'organization_id' => $org->id,
            'serial_number' => $serial,
            'status' => 'active',
            'last_seen_at' => now(),
        ]);

        DeviceAssignment::create([
            'organization_id' => $org->id,
            'device_id' => $device->id,
            'ac_unit_id' => $ac->id,
            'assigned_at' => now(),
            'is_current' => true,
        ]);

        return [$ac, $device];
    }

    public function test_end_to_end_bulk_group_execution_heartbeat_reports_and_per_ac_history(): void
    {
        Storage::fake('local');
        [$org, $user] = $this->createOrgAdmin();

        // 1. Create multiple ACs across different locations + assign devices
        $site1 = Site::factory()->create(['organization_id' => $org->id, 'name' => 'North Campus']);
        $b1 = Building::factory()->create(['organization_id' => $org->id, 'site_id' => $site1->id]);
        $f1 = Floor::factory()->create(['organization_id' => $org->id, 'building_id' => $b1->id]);
        $s1 = Space::factory()->create(['organization_id' => $org->id, 'floor_id' => $f1->id]);

        $site2 = Site::factory()->create(['organization_id' => $org->id, 'name' => 'South Campus']);
        $b2 = Building::factory()->create(['organization_id' => $org->id, 'site_id' => $site2->id]);
        $f2 = Floor::factory()->create(['organization_id' => $org->id, 'building_id' => $b2->id]);
        $s2 = Space::factory()->create(['organization_id' => $org->id, 'floor_id' => $f2->id]);

        [$ac1, $dev1] = $this->createProvisionedAc($org, $s1, 'AC-E2E-01', 'HVAC-ESP32-2026-000501');
        [$ac2, $dev2] = $this->createProvisionedAc($org, $s2, 'AC-E2E-02', 'HVAC-ESP32-2026-000502');

        // 2. Create AC group & add both ACs
        $this->actingAs($user)->post('/operations/groups', [
            'name' => 'E2E Campus Group',
            'ac_unit_ids' => [$ac1->id, $ac2->id],
        ])->assertRedirect();

        $group = AcGroup::where('name', 'E2E Campus Group')->firstOrFail();

        // 3. Create reusable action
        $this->actingAs($user)->post('/operations/actions', [
            'name' => 'Cool to 23C',
            'action_type' => 'set_temperature',
            'temperature_setpoint_c' => 23,
        ])->assertRedirect();

        $action = ActionDefinition::where('name', 'Cool to 23C')->firstOrFail();

        // 4. Execute bulk action against the group via HTTP
        $response = $this->actingAs($user)->post('/operations/bulk', [
            'action_definition_id' => $action->id,
            'target_type' => TargetType::Group->value,
            'group_id' => $group->id,
        ]);
        $response->assertRedirect();

        $run = \App\Models\ExecutionRun::latest('id')->firstOrFail();
        $this->assertSame(2, $run->targets_total);

        // 5. Verify distinct commands created for each AC
        $items = $run->items()->orderBy('id')->get();
        $this->assertNotSame($items[0]->ac_command_id, $items[1]->ac_command_id);

        // 6. Simulate heartbeat delivery & matching reported state for both devices
        $this->postJson('/api/v1/heartbeat', ['s' => true, 't' => 23], ['X-Device-Serial' => $dev1->serial_number])
            ->assertOk()
            ->assertJsonPath('data.t', 23);

        $this->postJson('/api/v1/heartbeat', ['s' => true, 't' => 23], ['X-Device-Serial' => $dev2->serial_number])
            ->assertOk()
            ->assertJsonPath('data.t', 23);

        // 7. Verify per-AC confirmation & aggregate run completion
        $run->refresh();
        $this->assertSame(ExecutionRunStatus::Completed, $run->status);
        $this->assertSame(2, $run->count_confirmed);

        // 8. Monitoring run details screen renders cleanly
        $this->actingAs($user)
            ->get("/operations/runs/{$run->id}")
            ->assertOk()
            ->assertSee('AC-E2E-01')
            ->assertSee('AC-E2E-02')
            ->assertSee('Confirmed');

        // 9. Per-AC execution history tab renders on AC Details page
        $this->actingAs($user)
            ->get("/air-conditioners/{$ac1->id}?tab=executions")
            ->assertOk()
            ->assertSee('Cool to 23C')
            ->assertSee('Confirmed');

        // 10. Generate Operations CSV and PDF reports
        foreach (['operations_runs', 'operations_groups', 'operations_ac_history'] as $reportType) {
            $this->actingAs($user)->post('/reports', [
                'report_type' => $reportType,
                'format' => 'csv',
                'from' => now()->subDay()->toDateString(),
                'to' => now()->addDay()->toDateString(),
            ])->assertRedirect();

            $report = GeneratedReport::where('report_type', $reportType)->latest('created_at')->firstOrFail();
            $this->assertSame('completed', $report->status);
            Storage::disk('local')->assertExists($report->file_path);
        }

        // Also verify PDF generation for operations_runs
        $this->actingAs($user)->post('/reports', [
            'report_type' => 'operations_runs',
            'format' => 'pdf',
            'from' => now()->subDay()->toDateString(),
            'to' => now()->addDay()->toDateString(),
        ])->assertRedirect();

        $pdfReport = GeneratedReport::where('report_type', 'operations_runs')->where('format', 'pdf')->latest('created_at')->firstOrFail();
        $this->assertSame('completed', $pdfReport->status);
        Storage::disk('local')->assertExists($pdfReport->file_path);
    }

    public function test_end_to_end_scheduled_workflow_with_transient_failure_and_automatic_retry(): void
    {
        Storage::fake('local');
        [$org, $user] = $this->createOrgAdmin();

        $space = Space::factory()->create(['organization_id' => $org->id]);
        [$ac, $device] = $this->createProvisionedAc($org, $space, 'AC-WF-E2E', 'HVAC-ESP32-2026-000601');

        $onAction = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Power ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);
        $tempAction = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Set 22C',
            'action_type' => 'set_temperature',
            'config' => ['temperature_setpoint_c' => 22],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        // 1. Create 2-step workflow
        $workflow = Workflow::create([
            'organization_id' => $org->id,
            'name' => 'Scheduled Morning Routine',
            'status' => Workflow::STATUS_ACTIVE,
            'failure_policy' => FailurePolicy::ContinueAndReport->value,
            'step_completion' => StepCompletion::Confirmed->value,
            'retry_policy' => ['max_attempts' => 2, 'backoff_seconds' => [5, 10]],
        ]);
        $workflow->steps()->create([
            'organization_id' => $org->id,
            'position' => 1,
            'step_type' => 'action',
            'action_definition_id' => $onAction->id,
            'action_type' => 'turn_on',
            'target_type' => 'manual',
            'target_config' => ['ac_unit_ids' => [$ac->id]],
        ]);
        $workflow->steps()->create([
            'organization_id' => $org->id,
            'position' => 2,
            'step_type' => 'action',
            'action_definition_id' => $tempAction->id,
            'action_type' => 'set_temperature',
            'target_type' => 'manual',
            'target_config' => ['ac_unit_ids' => [$ac->id]],
        ]);

        // 2. Schedule the workflow & trigger due execution
        $scheduleService = app(ScheduleService::class);
        $schedule = $scheduleService->create($org, $user, [
            'name' => 'Daily Morning Workflow',
            'run_type' => Schedule::RUN_TYPE_WORKFLOW,
            'workflow_id' => $workflow->id,
            'recurrence' => ScheduleRecurrence::Daily->value,
            'time_of_day' => '07:00',
            'timezone' => 'UTC',
        ]);

        $schedule->forceFill(['next_run_at' => now()->subSeconds(5)])->save();
        $stats = $scheduleService->runDue();
        $this->assertSame(1, $stats['dispatched']);

        $run = \App\Models\ExecutionRun::where('schedule_id', $schedule->id)->latest('id')->firstOrFail();
        $execService = app(ExecutionService::class);

        // 3. Step 1 transient failure -> automatic retry -> confirmation
        $step1Item = $run->items()->where('step_position', 1)->firstOrFail();
        $step1Item->command->update(['status' => CommandStatus::Failed, 'failure_code' => 'transient_ir']);
        $execService->advance($run);

        $step1Item->refresh();
        $this->assertSame(ExecutionItemStatus::Pending, $step1Item->status);
        $this->assertNotNull($step1Item->next_retry_at);

        // Fast-forward retry backoff & dispatch attempt #2
        $step1Item->update(['next_retry_at' => now()->subSecond()]);
        $execService->advance($run);
        $this->assertSame(2, $step1Item->fresh()->attempt_count);

        // Device confirms step 1 (power ON) via unified heartbeat
        $this->postJson('/api/v1/heartbeat', ['s' => true, 't' => 24], ['X-Device-Serial' => $device->serial_number])
            ->assertOk();

        $this->assertSame(ExecutionItemStatus::Confirmed, $step1Item->fresh()->status);

        // 4. Advance workflow to step 2 (Set 22C) and confirm via heartbeat
        $execService->advance($run);
        $this->assertSame(2, $run->fresh()->current_step);

        $this->postJson('/api/v1/heartbeat', ['s' => true, 't' => 22], ['X-Device-Serial' => $device->serial_number])
            ->assertOk();

        $run->refresh();
        $this->assertSame(ExecutionRunStatus::Completed, $run->status);
        $this->assertSame(2, $run->count_confirmed);

        // 5. Generate retry, workflow, schedule & failed reports
        foreach (['operations_workflows', 'operations_schedules', 'operations_retries', 'operations_failed'] as $reportType) {
            $this->actingAs($user)->post('/reports', [
                'report_type' => $reportType,
                'format' => 'csv',
                'from' => now()->subDay()->toDateString(),
                'to' => now()->addDay()->toDateString(),
            ])->assertRedirect();

            $report = GeneratedReport::where('report_type', $reportType)->latest('created_at')->firstOrFail();
            $this->assertSame('completed', $report->status);
        }
    }
}
