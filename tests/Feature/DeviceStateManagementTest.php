<?php

namespace Tests\Feature;

use App\Enums\CommandStatus;
use App\Enums\ConnectivityStatus;
use App\Enums\PowerState;
use App\Enums\StateQuality;
use App\Models\AcCommand;
use App\Models\AcModel;
use App\Models\AcStateSnapshot;
use App\Models\AcUnit;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\GlobalPollingSetting;
use App\Models\IrProfile;
use App\Models\IrProfileVersion;
use App\Models\Organization;
use App\Models\Space;
use App\Models\User;
use App\Services\DeviceHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeviceStateManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createSetup(string $serial = 'HVAC-ESP32-2026-000101', ?Carbon $lastSeen = null): array
    {
        $org = Organization::factory()->create(['timezone' => 'Asia/Karachi']);
        $user = User::factory()->create();
        $org->users()->attach($user->id, ['role' => 'organization_admin', 'is_active' => true]);

        $space = Space::factory()->create(['organization_id' => $org->id]);
        $model = AcModel::factory()->create();
        $profile = IrProfile::factory()->create(['ac_model_id' => $model->id]);
        $version = IrProfileVersion::factory()->create([
            'ir_profile_id' => $profile->id,
            'validation_status' => 'validated',
            'temperature_min_c' => 16,
            'temperature_max_c' => 30,
            'temperature_step_c' => 1,
        ]);

        $ac = AcUnit::factory()->create([
            'organization_id' => $org->id,
            'space_id' => $space->id,
            'ac_model_id' => $model->id,
            'ir_profile_version_id' => $version->id,
            'asset_code' => 'AC-STATE-01',
            'name' => 'Lab AC 01',
            'status' => 'active',
        ]);

        $device = Device::factory()->create([
            'organization_id' => $org->id,
            'serial_number' => $serial,
            'status' => 'active',
            'last_seen_at' => $lastSeen,
            'offline_notified_at' => null,
        ]);

        DeviceAssignment::create([
            'organization_id' => $org->id,
            'device_id' => $device->id,
            'ac_unit_id' => $ac->id,
            'assigned_at' => now(),
            'is_current' => true,
        ]);

        return [$org, $user, $ac, $device];
    }

    public function test_connectivity_transitions_and_exact_interval_boundaries_across_min_and_max_intervals(): void
    {
        $now = Carbon::parse('2026-12-10 12:00:00', 'UTC');
        [, , , $device] = $this->createSetup(lastSeen: null);

        // Missing last_seen_at -> Unknown
        $this->assertSame(ConnectivityStatus::Unknown, $device->connectivity($now));

        // Test both minimum (30s) and maximum (600s) and mid (300s) configured intervals
        foreach ([30, 300, 600] as $interval) {
            GlobalPollingSetting::setInterval($interval);

            // Within 1st interval & exact T boundary -> Online
            $device->last_seen_at = $now->copy()->subSeconds($interval);
            $this->assertSame(ConnectivityStatus::Online, $device->connectivity($now), "Interval {$interval}s at T should be Online");

            // 1 second past 1st interval -> Checking
            $device->last_seen_at = $now->copy()->subSeconds($interval + 1);
            $this->assertSame(ConnectivityStatus::Checking, $device->connectivity($now), "Interval {$interval}s at T+1 should be Checking");

            // Exact 2T boundary -> Checking
            $device->last_seen_at = $now->copy()->subSeconds($interval * 2);
            $this->assertSame(ConnectivityStatus::Checking, $device->connectivity($now), "Interval {$interval}s at 2T should be Checking");

            // 1 second past 2nd interval -> Offline
            $device->last_seen_at = $now->copy()->subSeconds(($interval * 2) + 1);
            $this->assertSame(ConnectivityStatus::Offline, $device->connectivity($now), "Interval {$interval}s at 2T+1 should be Offline");
        }

        // Revoked / suspended / unprovisioned devices are always Offline regardless of last_seen_at
        $device->last_seen_at = $now;
        foreach (['revoked', 'suspended', 'unprovisioned'] as $status) {
            $device->status = $status;
            $this->assertSame(ConnectivityStatus::Offline, $device->connectivity($now));
        }
    }

    public function test_valid_heartbeat_restores_online_immediately_and_protects_against_unsynced_device_clock_and_delayed_heartbeats(): void
    {
        GlobalPollingSetting::setInterval(300);
        [, , $ac, $device] = $this->createSetup(lastSeen: now()->subMinutes(20));

        // Simulate offline detection flagging the device
        $health = app(DeviceHealthService::class);
        $this->assertSame(1, $health->detectOfflineDevices());
        $this->assertNotNull($device->fresh()->offline_notified_at);
        $this->assertSame(ConnectivityStatus::Offline, $device->fresh()->connectivity());

        // Heartbeat arrives with an unsynced ESP32 fallback clock (2026-01-01) -> must NOT poison last_seen_at!
        $this->withHeader('X-Device-Serial', $device->serial_number)
            ->postJson('/api/v1/device/heartbeat', [
                'schema_version' => 1,
                'event_id' => 'hb-unsynced-'.Str::uuid(),
                'occurred_at' => '2026-01-01T00:00:00Z',
            ])
            ->assertOk();

        $device->refresh();
        $this->assertSame(ConnectivityStatus::Online, $device->connectivity());
        $this->assertNull($device->offline_notified_at);
        $this->assertTrue($device->last_seen_at->greaterThan(now()->subSeconds(10)));

        // Heartbeat without state report must NOT create or refresh ac_state_snapshots
        $this->assertNull($ac->fresh()->stateSnapshot);

        // Delayed / out-of-order heartbeat passed to DeviceHealthService must never regress last_seen_at
        $currentLastSeen = $device->last_seen_at->copy();
        $health->recordHeartbeat($device, [], now()->subHours(2));
        $this->assertTrue($device->fresh()->last_seen_at->equalTo($currentLastSeen));
    }

    public function test_offline_detection_does_not_clobber_reconnected_device_and_handles_five_minute_cron_granularity(): void
    {
        GlobalPollingSetting::setInterval(60);
        [, , $ac, $device] = $this->createSetup(lastSeen: now()->subSeconds(150));

        // Record a confirmed ON state before offline transition
        AcStateSnapshot::create([
            'organization_id' => $ac->organization_id,
            'ac_unit_id' => $ac->id,
            'power_state' => PowerState::KnownOn,
            'temperature_setpoint_c' => 23,
            'source' => 'device_report',
            'observed_at' => now()->subSeconds(150),
            'received_at' => now()->subSeconds(150),
            'quality' => StateQuality::Reported,
        ]);

        // Device crosses 2T (120s) at 121s; 5-minute cron runs at 150s and flags it Offline
        $health = app(DeviceHealthService::class);
        $this->assertSame(1, $health->detectOfflineDevices());
        $this->assertNotNull($device->fresh()->offline_notified_at);

        // Offline transition MUST preserve last confirmed ON (never flip to OFF)
        $this->assertSame(PowerState::KnownOn, $ac->fresh()->stateSnapshot->power_state);

        // Second cron run is idempotent (0 newly flagged)
        $this->assertSame(0, $health->detectOfflineDevices());

        // Device reconnects via heartbeat -> immediately Online, and subsequent cron pass leaves it untouched
        $health->recordHeartbeat($device, [], now());
        $this->assertSame(ConnectivityStatus::Online, $device->fresh()->connectivity());
        $this->assertNull($device->fresh()->offline_notified_at);
        $this->assertSame(0, $health->detectOfflineDevices());
        $this->assertNull($device->fresh()->offline_notified_at);
    }

    public function test_presented_power_state_matrix_for_online_checking_offline_and_unknown(): void
    {
        GlobalPollingSetting::setInterval(300);
        $now = Carbon::parse('2026-12-10 12:00:00', 'UTC');
        [, , $ac, $device] = $this->createSetup(lastSeen: $now->copy()->subSeconds(30));

        $snapshot = AcStateSnapshot::create([
            'organization_id' => $ac->organization_id,
            'ac_unit_id' => $ac->id,
            'power_state' => PowerState::KnownOn,
            'temperature_setpoint_c' => 22,
            'source' => 'device_report',
            'observed_at' => $now->copy()->subSeconds(30),
            'received_at' => $now->copy()->subSeconds(30),
            'quality' => StateQuality::Reported,
        ]);

        // 1. Online + ON -> ON (available)
        $ac->load(['stateSnapshot', 'currentAssignment.device']);
        $state = $ac->presentedPowerState($now);
        $this->assertSame(ConnectivityStatus::Online, $state['connectivity']);
        $this->assertSame('ON', $state['label']);
        $this->assertTrue($state['is_available']);

        // 2. Online + OFF -> OFF (available)
        $snapshot->update(['power_state' => PowerState::KnownOff]);
        $ac->load('stateSnapshot');
        $state = $ac->presentedPowerState($now);
        $this->assertSame('OFF', $state['label']);
        $this->assertTrue($state['is_available']);

        // 3. Checking + OFF -> AC Unavailable (underlying OFF retained)
        $device->update(['last_seen_at' => $now->copy()->subSeconds(350)]);
        $ac->load('currentAssignment.device');
        $state = $ac->presentedPowerState($now);
        $this->assertSame(ConnectivityStatus::Checking, $state['connectivity']);
        $this->assertSame('AC Unavailable', $state['label']);
        $this->assertSame(PowerState::KnownOff, $state['reported_power']);
        $this->assertFalse($state['is_available']);

        // 4. Checking + ON -> AC Unavailable (underlying ON retained)
        $snapshot->update(['power_state' => PowerState::KnownOn]);
        $ac->load('stateSnapshot');
        $state = $ac->presentedPowerState($now);
        $this->assertSame('AC Unavailable', $state['label']);
        $this->assertSame(PowerState::KnownOn, $state['reported_power']);

        // 5. Offline + ON -> Last known ON (stale, unavailable, NOT assumed OFF)
        $device->update(['last_seen_at' => $now->copy()->subSeconds(700)]);
        $ac->load('currentAssignment.device');
        $state = $ac->presentedPowerState($now);
        $this->assertSame(ConnectivityStatus::Offline, $state['connectivity']);
        $this->assertSame('Last known ON', $state['label']);
        $this->assertSame('stale', $state['tone']);
        $this->assertSame(PowerState::KnownOn, $state['reported_power']);
        $this->assertFalse($state['is_available']);

        // 6. Offline + OFF -> Last known OFF
        $snapshot->update(['power_state' => PowerState::KnownOff]);
        $ac->load('stateSnapshot');
        $state = $ac->presentedPowerState($now);
        $this->assertSame('Last known OFF', $state['label']);
        $this->assertSame('stale', $state['tone']);

        // 7. Offline + Unknown -> Unknown
        $snapshot->update(['power_state' => PowerState::Unknown]);
        $ac->load('stateSnapshot');
        $state = $ac->presentedPowerState($now);
        $this->assertSame('Unknown', $state['label']);
    }

    public function test_offline_commands_supersede_obsolete_intents_retain_temperature_and_never_mutate_reported_state(): void
    {
        GlobalPollingSetting::setInterval(60);
        [, $user, $ac, $device] = $this->createSetup(lastSeen: now()->subMinutes(10));

        $originalObservedAt = now()->subMinutes(12)->startOfSecond();
        AcStateSnapshot::create([
            'organization_id' => $ac->organization_id,
            'ac_unit_id' => $ac->id,
            'power_state' => PowerState::KnownOn,
            'temperature_setpoint_c' => 24,
            'source' => 'device_report',
            'observed_at' => $originalObservedAt,
            'received_at' => $originalObservedAt,
            'quality' => StateQuality::Reported,
        ]);

        // 1. Offline request: Set temperature 21°C
        $this->actingAs($user)
            ->postJson("/air-conditioners/{$ac->id}/commands", [
                'desired_state' => ['temperature_setpoint_c' => 21],
            ])
            ->assertStatus(201);

        // 2. Offline request: Turn OFF
        $cmdOffResp = $this->actingAs($user)
            ->postJson("/air-conditioners/{$ac->id}/commands", [
                'desired_state' => ['power' => 'off'],
            ])
            ->assertStatus(201);
        $cmdOffId = $cmdOffResp->json('data.id');

        // 3. Offline conflicting request: Turn ON (latest power wins; OFF superseded)
        $cmdOnResp = $this->actingAs($user)
            ->postJson("/air-conditioners/{$ac->id}/commands", [
                'desired_state' => ['power' => 'on'],
            ])
            ->assertStatus(201);
        $cmdOnId = $cmdOnResp->json('data.id');

        // Verify obsolete OFF command was superseded
        $this->assertSame(CommandStatus::Expired, AcCommand::find($cmdOffId)->status);
        $this->assertSame('superseded', AcCommand::find($cmdOffId)->failure_code);
        $this->assertSame(CommandStatus::Published, AcCommand::find($cmdOnId)->status);

        // Verify desired state retains latest power (on) AND latest temperature (21)
        $ac->refresh();
        $this->assertSame('on', $ac->desired_power_state);
        $this->assertSame(21, $ac->desired_temperature_setpoint_c);

        // Command dispatch must NEVER refresh physical observed_at or overwrite reported power/setpoint
        $snapshot = $ac->stateSnapshot->fresh();
        $this->assertSame(PowerState::KnownOn, $snapshot->power_state);
        $this->assertSame(24, $snapshot->temperature_setpoint_c);
        $this->assertTrue($snapshot->observed_at->equalTo($originalObservedAt));

        // 4. Device reconnects via unified heartbeat reporting OFF (opposite of desired ON)
        $hb = $this->withHeader('X-Device-Serial', $device->serial_number)
            ->postJson('/api/v1/heartbeat', ['s' => false, 't' => 24])
            ->assertOk()
            ->assertJsonPath('data.s', true)
            ->assertJsonPath('data.t', 21)
            ->assertJsonPath('data.i', 60);

        // Reconnection immediately restores Online; reported state reflects actual device report (OFF) while desired stays ON
        $this->assertSame(ConnectivityStatus::Online, $device->fresh()->connectivity());
        $this->assertSame(PowerState::KnownOff, $ac->fresh()->stateSnapshot->power_state);
        $this->assertSame('on', $ac->fresh()->desired_power_state);
        $this->assertTrue($ac->fresh()->hasPendingDesiredStateChange());
    }

    public function test_dashboard_cards_and_details_display_accurate_states_separated_timestamps_and_checking_filter(): void
    {
        GlobalPollingSetting::setInterval(300);
        [, $user, $ac, $device] = $this->createSetup(lastSeen: now()->subMinutes(15));

        AcStateSnapshot::create([
            'organization_id' => $ac->organization_id,
            'ac_unit_id' => $ac->id,
            'power_state' => PowerState::KnownOn,
            'temperature_setpoint_c' => 22,
            'source' => 'device_report',
            'observed_at' => now()->subMinutes(15),
            'received_at' => now()->subMinutes(15),
            'quality' => StateQuality::Reported,
        ]);

        // Grid view shows Offline + Last known ON (not raw ON) and separated heartbeat freshness
        $this->actingAs($user)
            ->get('/air-conditioners')
            ->assertOk()
            ->assertSee('Offline')
            ->assertSee('Last known ON')
            ->assertSee('Last heartbeat:')
            ->assertSee('Last confirmed AC state:');

        // Table view also shows Offline + Last known ON
        $this->actingAs($user)
            ->get('/air-conditioners?view=table')
            ->assertOk()
            ->assertSee('Offline')
            ->assertSee('Last known ON');

        // AC Details page shows separated Last heartbeat and Last confirmed state
        $this->actingAs($user)
            ->get("/air-conditioners/{$ac->id}")
            ->assertOk()
            ->assertSee('Last heartbeat')
            ->assertSee('Last confirmed state')
            ->assertSee('Last known ON');

        // Move device into Checking window (between 300s and 600s)
        $device->update(['last_seen_at' => now()->subSeconds(400)]);

        $this->actingAs($user)
            ->get('/air-conditioners?connectivity=checking')
            ->assertOk()
            ->assertSee($ac->asset_code)
            ->assertSee('Checking')
            ->assertSee('AC Unavailable');

        // Online filter excludes the Checking device
        $this->actingAs($user)
            ->get('/air-conditioners?connectivity=online')
            ->assertOk()
            ->assertDontSee($ac->asset_code);
    }

    public function test_four_acs_display_reported_setpoints_without_prior_desired_command_and_preserve_unknown_when_unreported(): void
    {
        GlobalPollingSetting::setInterval(30);
        $org = Organization::factory()->create(['timezone' => 'Asia/Karachi']);
        $user = User::factory()->create();
        $org->users()->attach($user->id, ['role' => 'organization_admin', 'is_active' => true]);

        $space = Space::factory()->create(['organization_id' => $org->id]);
        $model = AcModel::factory()->create();
        $profile = IrProfile::factory()->create(['ac_model_id' => $model->id]);
        $version = IrProfileVersion::factory()->create([
            'ir_profile_id' => $profile->id,
            'validation_status' => 'validated',
            'temperature_min_c' => 16,
            'temperature_max_c' => 30,
            'temperature_step_c' => 1,
        ]);

        $specs = [
            ['code' => 'AC-COMPUTER-01', 'serial' => 'HVAC-ESP32-2026-000002', 'temp' => 22, 'desired' => null],
            ['code' => 'AC-CONFERENCE-01', 'serial' => 'HVAC-ESP32-2026-000004', 'temp' => 22, 'desired' => null],
            ['code' => 'AC-FACULTY-01', 'serial' => 'HVAC-ESP32-2026-000003', 'temp' => 22, 'desired' => null],
            ['code' => 'AC-LECTURE-01', 'serial' => 'HVAC-ESP32-2026-000001', 'temp' => 27, 'desired' => 27],
        ];

        $acs = [];
        foreach ($specs as $spec) {
            $ac = AcUnit::factory()->create([
                'organization_id' => $org->id,
                'space_id' => $space->id,
                'ac_model_id' => $model->id,
                'ir_profile_version_id' => $version->id,
                'asset_code' => $spec['code'],
                'name' => $spec['code'],
                'desired_power_state' => 'on',
                'desired_temperature_setpoint_c' => $spec['desired'],
                'status' => 'active',
            ]);
            $device = Device::factory()->create([
                'organization_id' => $org->id,
                'serial_number' => $spec['serial'],
                'status' => 'active',
            ]);
            DeviceAssignment::create([
                'organization_id' => $org->id,
                'device_id' => $device->id,
                'ac_unit_id' => $ac->id,
                'assigned_at' => now(),
                'is_current' => true,
            ]);

            // Device sends unified heartbeat with valid reported temperature
            $this->withHeader('X-Device-Serial', $spec['serial'])
                ->postJson('/api/v1/heartbeat', ['s' => true, 't' => $spec['temp']])
                ->assertOk()
                ->assertJsonPath('data.t', $spec['desired']);

            // Snapshot persisted; desired_temperature_setpoint_c NEVER overwritten by heartbeat
            $this->assertSame($spec['temp'], $ac->fresh()->stateSnapshot->temperature_setpoint_c);
            $this->assertSame($spec['desired'], $ac->fresh()->desired_temperature_setpoint_c);

            $acs[$spec['code']] = [$ac, $device];
        }

        // Also create a 5th AC with genuinely unknown setpoint (no snapshot, no desired) -> must NOT fabricate a temp
        $unknownAc = AcUnit::factory()->create([
            'organization_id' => $org->id,
            'space_id' => $space->id,
            'ac_model_id' => $model->id,
            'ir_profile_version_id' => $version->id,
            'asset_code' => 'AC-UNKNOWN-05',
            'name' => 'Unknown Temp AC',
            'desired_temperature_setpoint_c' => null,
            'status' => 'active',
        ]);

        // Dashboard grid & table views render effectiveSetpoint (falling back to reportedSetpoint when desired is null, and default 22 when unreported)
        foreach (['/air-conditioners', '/air-conditioners?view=table'] as $url) {
            $resp = $this->actingAs($user)->get($url)->assertOk();
            $resp->assertSee('effectiveSetpoint');
            $resp->assertSee('defaultSetpoint: 22', false);
            $resp->assertSee('setpoint: 22', false);
            $resp->assertSee('setpoint: 27', false);
            $resp->assertSee('desired_setpoint: null', false);
        }

        // AC-UNKNOWN-05 resolves to default 22C without fabricating a snapshot or desired value
        $this->assertSame(22, $unknownAc->fresh()->effectiveTemperatureSetpointC());
        $this->assertSame('default', $unknownAc->fresh()->effectiveTemperatureSource());
        $this->assertNull($unknownAc->fresh()->stateSnapshot);
        $this->assertNull($unknownAc->fresh()->desired_temperature_setpoint_c);

        // Issuing a +1C command on AC-COMPUTER-01 (previously desired=null, reported=22) persists desired=23
        [$compAc, $compDevice] = $acs['AC-COMPUTER-01'];
        $this->actingAs($user)
            ->postJson("/air-conditioners/{$compAc->id}/commands", [
                'desired_state' => ['temperature_setpoint_c' => 23],
            ])
            ->assertStatus(201);

        $this->assertSame(23, $compAc->fresh()->desired_temperature_setpoint_c);
        $this->assertSame(22, $compAc->fresh()->stateSnapshot->temperature_setpoint_c);

        // Next heartbeat delivers desired t=23; device applies and reports 23 back
        $this->withHeader('X-Device-Serial', $compDevice->serial_number)
            ->postJson('/api/v1/heartbeat', ['s' => true, 't' => 22])
            ->assertOk()
            ->assertJsonPath('data.t', 23);

        $this->withHeader('X-Device-Serial', $compDevice->serial_number)
            ->postJson('/api/v1/heartbeat', ['s' => true, 't' => 23])
            ->assertOk()
            ->assertJsonPath('data.t', 23);

        $this->assertSame(23, $compAc->fresh()->stateSnapshot->temperature_setpoint_c);
        $this->assertSame(23, $compAc->fresh()->desired_temperature_setpoint_c);
    }

    public function test_centralized_default_temperature_policy_priority_clamping_integrity_and_first_adjustment(): void
    {
        $this->assertSame(22, (int) config('hvac.default_temperature_setpoint'));

        [$org, $user, $ac, $device] = $this->createSetup(lastSeen: null);

        // 3 & 9 & 10: Both desired and reported are null -> default 22C, never persisted, connectivity/power untouched
        $this->assertSame(22, $ac->effectiveTemperatureSetpointC());
        $this->assertSame('default', $ac->effectiveTemperatureSource());
        $this->assertNull($ac->fresh()->stateSnapshot);
        $this->assertNull($ac->fresh()->desired_temperature_setpoint_c);
        $this->assertSame(PowerState::Unknown, $ac->powerState());
        $this->assertSame(ConnectivityStatus::Unknown, $ac->connectivity());

        // 11: Grid view, Table view, and AC Details all display 22°C consistently
        $this->actingAs($user)->get('/air-conditioners')->assertOk()->assertSee('defaultSetpoint: 22', false)->assertSee('>22<', false);
        $this->actingAs($user)->get('/air-conditioners?view=table')->assertOk()->assertSee('defaultSetpoint: 22', false)->assertSee('>22<', false);
        $this->actingAs($user)->get("/air-conditioners/{$ac->id}")->assertOk()->assertSee('22°C')->assertSee('Default fallback');

        // 4: Invalid/out-of-range reported temperature (e.g., 99C) falls back safely to default 22C
        $snapshot = AcStateSnapshot::create([
            'organization_id' => $org->id,
            'ac_unit_id' => $ac->id,
            'power_state' => PowerState::Unknown,
            'temperature_setpoint_c' => 99,
            'source' => 'device_report',
            'observed_at' => now(),
            'received_at' => now(),
            'quality' => StateQuality::Reported,
        ]);
        $ac->load('stateSnapshot');
        $this->assertSame(22, $ac->effectiveTemperatureSetpointC());
        $this->assertSame('default', $ac->effectiveTemperatureSource());

        // 2: Valid reported temperature (24C) used when desired is null
        $snapshot->update(['temperature_setpoint_c' => 24]);
        $ac->load('stateSnapshot');
        $this->assertSame(24, $ac->effectiveTemperatureSetpointC());
        $this->assertSame('reported', $ac->effectiveTemperatureSource());

        // 1: Valid desired temperature (20C) takes priority over reported (24C)
        $ac->update(['desired_temperature_setpoint_c' => 20]);
        $this->assertSame(20, $ac->effectiveTemperatureSetpointC());
        $this->assertSame('desired', $ac->effectiveTemperatureSource());

        // 5: Out-of-range default clamped to AC capability profile bounds
        $ac->update(['desired_temperature_setpoint_c' => null]);
        $snapshot->delete();
        $ac->unsetRelation('stateSnapshot');

        // Profile range [24, 30] -> default 22 clamped up to 24
        $ac->irProfileVersion->update(['temperature_min_c' => 24, 'temperature_max_c' => 30]);
        $ac->load('irProfileVersion');
        $this->assertSame(24, $ac->defaultTemperatureSetpointC());
        $this->assertSame(24, $ac->effectiveTemperatureSetpointC());

        // Profile range [16, 20] -> default 22 clamped down to 20
        $ac->irProfileVersion->update(['temperature_min_c' => 16, 'temperature_max_c' => 20]);
        $ac->load('irProfileVersion');
        $this->assertSame(20, $ac->defaultTemperatureSetpointC());
        $this->assertSame(20, $ac->effectiveTemperatureSetpointC());

        // Restore [16, 30] for first-time adjustment lifecycle test
        $ac->irProfileVersion->update(['temperature_min_c' => 16, 'temperature_max_c' => 30]);
        $ac->load('irProfileVersion');

        // 12: Out-of-range command still rejected by AcCapabilityValidator (422)
        $this->actingAs($user)
            ->postJson("/air-conditioners/{$ac->id}/commands", [
                'desired_state' => ['temperature_setpoint_c' => 40],
            ])
            ->assertStatus(422);

        // 6, 7, 8: First adjustment from default (22 + 1 = 23) creates command, delivers to device, and persists reported state
        $this->actingAs($user)
            ->postJson("/air-conditioners/{$ac->id}/commands", [
                'desired_state' => ['temperature_setpoint_c' => 23],
            ])
            ->assertStatus(201);

        $this->assertSame(23, $ac->fresh()->desired_temperature_setpoint_c);
        $this->assertNull($ac->fresh()->stateSnapshot); // Still no fabricated report before device replies

        $this->withHeader('X-Device-Serial', $device->serial_number)
            ->postJson('/api/v1/heartbeat', ['s' => true, 't' => 23])
            ->assertOk()
            ->assertJsonPath('data.t', 23);

        $this->assertSame(23, $ac->fresh()->stateSnapshot->temperature_setpoint_c);
        $this->assertSame(ConnectivityStatus::Online, $device->fresh()->connectivity());
    }
}
