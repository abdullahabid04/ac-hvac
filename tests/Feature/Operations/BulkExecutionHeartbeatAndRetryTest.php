<?php

namespace Tests\Feature\Operations;

use App\Enums\CommandStatus;
use App\Enums\ExecutionItemStatus;
use App\Enums\ExecutionRunStatus;
use App\Enums\TargetType;
use App\Models\AcCommand;
use App\Models\AcModel;
use App\Models\AcUnit;
use App\Models\ActionDefinition;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\IrProfile;
use App\Models\IrProfileVersion;
use App\Models\Organization;
use App\Models\Space;
use App\Models\User;
use App\Services\AcCommandService;
use App\Services\ExecutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BulkExecutionHeartbeatAndRetryTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgAdmin(): array
    {
        $org = Organization::factory()->create(['timezone' => 'UTC']);
        $user = User::factory()->create();
        $user->organizations()->attach($org->id, ['role' => 'organization_admin', 'is_active' => true]);

        return [$org, $user];
    }

    private function createAcWithDevice(Organization $org, string $code, string $serial, bool $online = true): array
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

        $device = Device::factory()->create([
            'organization_id' => $org->id,
            'serial_number' => $serial,
            'status' => 'active',
            'last_seen_at' => $online ? now() : now()->subHours(2),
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

    public function test_multi_ac_bulk_run_creates_independent_commands_and_reconciles_via_unified_heartbeat(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        [$ac1, $dev1] = $this->createAcWithDevice($org, 'AC-M1', 'HVAC-ESP32-2026-000101', online: true);
        [$ac2, $dev2] = $this->createAcWithDevice($org, 'AC-M2', 'HVAC-ESP32-2026-000102', online: false);

        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Power ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $service = app(ExecutionService::class);
        $run = $service->startBulkRun($org, $user, $action, TargetType::Manual, ['ac_unit_ids' => [$ac1->id, $ac2->id]]);
        $service->advance($run);

        $items = $run->items()->orderBy('id')->get();
        $this->assertCount(2, $items);

        // B1 verification: Each AC MUST have its own distinct AcCommand and be immediately Published (A3)
        $this->assertNotNull($items[0]->ac_command_id);
        $this->assertNotNull($items[1]->ac_command_id);
        $this->assertNotSame($items[0]->ac_command_id, $items[1]->ac_command_id);
        $this->assertSame(CommandStatus::Published, $items[0]->command->status);
        $this->assertSame(CommandStatus::Published, $items[1]->command->status);

        // Online AC is Queued; offline AC is AwaitingDelivery (never marked Failed for being offline)
        $this->assertSame(ExecutionItemStatus::Queued, $items[0]->status);
        $this->assertSame(ExecutionItemStatus::AwaitingDelivery, $items[1]->status);

        // Device 1 sends unified heartbeat reporting OPPOSITE state (s=false) first:
        // -> delivers desired s=true, keeps item AwaitingConfirmation (NOT Failed!)
        $this->postJson('/api/v1/heartbeat', ['s' => false, 't' => 24], ['X-Device-Serial' => $dev1->serial_number])
            ->assertOk()
            ->assertJsonPath('data.s', true);

        $item1 = $items[0]->fresh();
        $this->assertSame(ExecutionItemStatus::AwaitingConfirmation, $item1->status);
        $this->assertNotNull($item1->delivered_at);
        $this->assertNull($item1->confirmed_at);

        // Device 1 sends next heartbeat reporting MATCHING state (s=true) -> Confirmed!
        $this->postJson('/api/v1/heartbeat', ['s' => true, 't' => 24], ['X-Device-Serial' => $dev1->serial_number])
            ->assertOk();

        $item1 = $items[0]->fresh();
        $this->assertSame(ExecutionItemStatus::Confirmed, $item1->status);
        $this->assertNotNull($item1->confirmed_at);

        // Repeated heartbeat must NOT create duplicate confirmation events
        $this->postJson('/api/v1/heartbeat', ['s' => true, 't' => 24], ['X-Device-Serial' => $dev1->serial_number])
            ->assertOk();

        $this->assertSame(1, $run->events()->where('execution_item_id', $item1->id)->where('event_type', 'item_confirmed')->count());

        // Offline Device 2 reconnects and reports matching state -> run finishes Completed
        $this->postJson('/api/v1/heartbeat', ['s' => true, 't' => 22], ['X-Device-Serial' => $dev2->serial_number])
            ->assertOk()
            ->assertJsonPath('data.s', true);

        $run->refresh();
        $this->assertSame(ExecutionRunStatus::Completed, $run->status);
        $this->assertSame(2, $run->count_confirmed);
        $this->assertSame(0, $run->count_failed);
    }

    public function test_automatic_retry_on_expired_command_and_manual_retry_safeguards(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        [$ac1, $dev1] = $this->createAcWithDevice($org, 'AC-R1', 'HVAC-ESP32-2026-000201', online: true);

        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Power ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $service = app(ExecutionService::class);
        $run = $service->startBulkRun($org, $user, $action, TargetType::Manual, ['ac_unit_ids' => [$ac1->id]]);
        $run->update(['retry_policy' => ['max_attempts' => 2, 'backoff_seconds' => [10, 20]]]);
        $service->advance($run);

        $item = $run->items()->firstOrFail();
        $this->assertSame(1, $item->attempt_count);

        // Simulate command 1 expiring -> automatic retry #2 should be scheduled!
        $item->command->update(['status' => CommandStatus::Expired, 'failure_code' => 'expired']);
        $service->advance($run);

        $item->refresh();
        $this->assertSame(ExecutionItemStatus::Pending, $item->status);
        $this->assertNotNull($item->next_retry_at);
        $this->assertDatabaseHas('execution_events', [
            'execution_run_id' => $run->id,
            'execution_item_id' => $item->id,
            'event_type' => 'item_retry_scheduled',
        ]);

        // Advance past backoff window -> attempt #2 dispatched automatically
        $item->update(['next_retry_at' => now()->subSecond()]);
        $service->advance($run);

        $item->refresh();
        $this->assertSame(2, $item->attempt_count);
        $this->assertSame('automatic_retry', $item->attempts()->where('attempt_no', 2)->firstOrFail()->trigger);

        // Simulate attempt #2 failing -> max_attempts (2) reached -> terminal Failed & run Failed
        $item->command->update(['status' => CommandStatus::Failed, 'failure_code' => 'ir_tx_error', 'failure_message' => 'IR diode fault']);
        $service->advance($run);

        $item->refresh();
        $run->refresh();
        $this->assertSame(ExecutionItemStatus::Failed, $item->status);
        $this->assertSame(ExecutionRunStatus::Failed, $run->status);

        // Manual retry succeeds even though parent run was terminal, records manual_retry + actor_id
        $service->retryItem($item, $user);

        $item->refresh();
        $run->refresh();
        $this->assertSame(ExecutionRunStatus::Running, $run->status);
        $this->assertSame(3, $item->attempt_count);
        $manualAttempt = $item->attempts()->where('attempt_no', 3)->firstOrFail();
        $this->assertSame('manual_retry', $manualAttempt->trigger);
        $this->assertSame($user->id, $manualAttempt->actor_id);

        // Confirm attempt #3 via heartbeat
        $this->postJson('/api/v1/heartbeat', ['s' => true, 't' => 24], ['X-Device-Serial' => $dev1->serial_number])
            ->assertOk();

        $item->refresh();
        $this->assertSame(ExecutionItemStatus::Confirmed, $item->status);

        // Safeguard: retrying a Confirmed item MUST throw ValidationException
        $this->expectException(ValidationException::class);
        $service->retryItem($item, $user);
    }

    public function test_command_supersession_for_set_temperature_and_obsolete_retry_protection(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        [$ac] = $this->createAcWithDevice($org, 'AC-SUP-01', 'HVAC-ESP32-2026-000301', online: true);

        $commands = app(AcCommandService::class);
        $cmd1 = $commands->create($org, $ac, ['action' => 'set_temperature', 'desired_state' => ['temperature_setpoint_c' => 24]], $user);
        $commands->recordDesiredState($ac, $cmd1->desired_state);

        // Second set_temperature supersedes first queued command
        $cmd2 = $commands->create($org, $ac, ['action' => 'set_temperature', 'desired_state' => ['temperature_setpoint_c' => 20]], $user);
        $commands->recordDesiredState($ac, $cmd2->desired_state);

        $this->assertSame(CommandStatus::Expired, $cmd1->fresh()->status);
        $this->assertSame('superseded', $cmd1->fresh()->failure_code);
        $this->assertSame(CommandStatus::Published, $cmd2->fresh()->status);
        $this->assertSame(20, $ac->fresh()->desired_temperature_setpoint_c);
    }
}
