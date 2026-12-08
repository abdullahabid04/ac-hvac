<?php

namespace Tests\Feature\Operations;

use App\Enums\TargetType;
use App\Models\AcGroup;
use App\Models\AcModel;
use App\Models\AcUnit;
use App\Models\ActionDefinition;
use App\Models\Building;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\Floor;
use App\Models\IrProfile;
use App\Models\IrProfileVersion;
use App\Models\Organization;
use App\Models\Site;
use App\Models\Space;
use App\Models\User;
use App\Services\ExecutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcGroupsAndTargetsTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgAdmin(string $name = 'Org A'): array
    {
        $org = Organization::factory()->create(['name' => $name, 'timezone' => 'UTC']);
        $user = User::factory()->create();
        $user->organizations()->attach($org->id, ['role' => 'organization_admin', 'is_active' => true]);

        return [$org, $user];
    }

    private function createProvisionedAc(Organization $org, Space $space, string $code): AcUnit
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

        return $ac;
    }

    public function test_group_crud_cross_location_membership_multi_remove_and_archive(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        [$otherOrg] = $this->createOrgAdmin('Org B');

        $site1 = Site::factory()->create(['organization_id' => $org->id]);
        $b1 = Building::factory()->create(['organization_id' => $org->id, 'site_id' => $site1->id]);
        $f1 = Floor::factory()->create(['organization_id' => $org->id, 'building_id' => $b1->id]);
        $space1 = Space::factory()->create(['organization_id' => $org->id, 'floor_id' => $f1->id]);

        $site2 = Site::factory()->create(['organization_id' => $org->id]);
        $b2 = Building::factory()->create(['organization_id' => $org->id, 'site_id' => $site2->id]);
        $f2 = Floor::factory()->create(['organization_id' => $org->id, 'building_id' => $b2->id]);
        $space2 = Space::factory()->create(['organization_id' => $org->id, 'floor_id' => $f2->id]);

        $otherSpace = Space::factory()->create(['organization_id' => $otherOrg->id]);

        $ac1 = $this->createProvisionedAc($org, $space1, 'AC-S1-01');
        $ac2 = $this->createProvisionedAc($org, $space2, 'AC-S2-01');
        $ac3 = $this->createProvisionedAc($org, $space2, 'AC-S2-02');
        $foreignAc = $this->createProvisionedAc($otherOrg, $otherSpace, 'AC-FOREIGN-01');

        // Create group across two different sites + attempt to inject foreign AC
        $this->actingAs($user)
            ->post('/operations/groups', [
                'name' => 'Cross-Campus Cooling',
                'description' => 'Spans two sites',
                'ac_unit_ids' => [$ac1->id, $ac2->id, $foreignAc->id],
            ])
            ->assertRedirect();

        $group = AcGroup::where('organization_id', $org->id)->where('name', 'Cross-Campus Cooling')->firstOrFail();
        $this->assertEqualsCanonicalizing([$ac1->id, $ac2->id], $group->acUnits()->pluck('ac_units.id')->all());

        // Add third member + duplicate of ac1 (deduped)
        $this->actingAs($user)
            ->post("/operations/groups/{$group->id}/members", [
                'ac_unit_ids' => [$ac1->id, $ac3->id],
            ])
            ->assertRedirect();

        $this->assertCount(3, $group->fresh()->acUnits);

        // Multi-remove ac1 and ac2 in one operation
        $this->actingAs($user)
            ->post("/operations/groups/{$group->id}/members/remove", [
                'ac_unit_ids' => [$ac1->id, $ac2->id],
            ])
            ->assertRedirect();

        $this->assertSame([$ac3->id], $group->fresh()->acUnits()->pluck('ac_units.id')->all());

        // Archive group
        $this->actingAs($user)
            ->post("/operations/groups/{$group->id}/status", ['status' => AcGroup::STATUS_ARCHIVED])
            ->assertRedirect();

        $this->assertSame(AcGroup::STATUS_ARCHIVED, $group->fresh()->status);
        $this->assertDatabaseHas('ac_group_events', [
            'ac_group_id' => $group->id,
            'event_type' => 'group_archived',
        ]);
    }

    public function test_live_target_preview_endpoint_and_dynamic_snapshot_immutability(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        [$otherOrg] = $this->createOrgAdmin('Org B');

        $site = Site::factory()->create(['organization_id' => $org->id]);
        $building = Building::factory()->create(['organization_id' => $org->id, 'site_id' => $site->id]);
        $floor = Floor::factory()->create(['organization_id' => $org->id, 'building_id' => $building->id]);
        $space = Space::factory()->create(['organization_id' => $org->id, 'floor_id' => $floor->id]);

        $ac1 = $this->createProvisionedAc($org, $space, 'AC-PREV-01');
        $ac2 = $this->createProvisionedAc($org, $space, 'AC-PREV-02');
        $foreignAc = $this->createProvisionedAc($otherOrg, Space::factory()->create(['organization_id' => $otherOrg->id]), 'AC-FOR-99');

        $group = AcGroup::create([
            'organization_id' => $org->id,
            'name' => 'Lab Wing',
            'status' => AcGroup::STATUS_ACTIVE,
        ]);
        $group->acUnits()->attach($ac1->id, ['organization_id' => $org->id]);

        // Preview group target
        $this->actingAs($user)
            ->postJson('/operations/targets/preview', [
                'target_type' => 'group',
                'group_id' => $group->id,
            ])
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('dynamic', true)
            ->assertJsonPath('targets.0.asset_code', 'AC-PREV-01');

        // Preview cascading location filter
        $this->actingAs($user)
            ->postJson('/operations/targets/preview', [
                'target_type' => 'filter',
                'filters' => ['site_id' => $site->id, 'building_id' => $building->id, 'status' => 'active'],
            ])
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('dynamic', true);

        // Preview manual selection with invalid cross-org ID ignored
        $this->actingAs($user)
            ->postJson('/operations/targets/preview', [
                'target_type' => 'manual',
                'ac_unit_ids' => [$ac1->id, $foreignAc->id],
            ])
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('dynamic', false)
            ->assertJsonPath('ignored_ids.0', $foreignAc->id);

        // Start a bulk run against the group, then mutate the group: existing run snapshot must NOT change
        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Turn ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $run = app(ExecutionService::class)->startBulkRun($org, $user, $action, TargetType::Group, ['group_id' => $group->id]);
        $this->assertSame(1, $run->targets_total);

        // Add ac2 to group AFTER run started
        $group->acUnits()->attach($ac2->id, ['organization_id' => $org->id]);

        // Existing run retains its immutable 1-AC snapshot
        $this->assertSame(1, $run->fresh()->items()->count());

        // New run resolves fresh dynamic membership (now 2 ACs)
        $run2 = app(ExecutionService::class)->startBulkRun($org, $user, $action, TargetType::Group, ['group_id' => $group->id]);
        $this->assertSame(2, $run2->targets_total);
    }
}
