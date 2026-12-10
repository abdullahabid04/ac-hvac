<?php

namespace Tests\Feature\Operations;

use App\Enums\ExecutionItemStatus;
use App\Enums\ExecutionRunStatus;
use App\Enums\FailurePolicy;
use App\Enums\StepCompletion;
use App\Enums\TargetType;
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
use App\Models\Workflow;
use App\Services\ExecutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActionCatalogueAndWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgAdmin(): array
    {
        $org = Organization::factory()->create(['timezone' => 'UTC']);
        $user = User::factory()->create();
        $user->organizations()->attach($org->id, ['role' => 'organization_admin', 'is_active' => true]);

        return [$org, $user];
    }

    private function createAc(Organization $org, string $code, bool $validated = true): AcUnit
    {
        $space = Space::factory()->create(['organization_id' => $org->id]);
        $model = AcModel::factory()->create();
        $profile = IrProfile::factory()->create(['ac_model_id' => $model->id]);
        $version = IrProfileVersion::factory()->create([
            'ir_profile_id' => $profile->id,
            'validation_status' => $validated ? 'validated' : 'unvalidated',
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

    public function test_standalone_action_catalogue_routes_are_removed(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Existing Power ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        // GET /operations/actions is removed (POST /operations/actions remains -> 405)
        $this->actingAs($user)->get('/operations/actions')->assertStatus(405);
        $this->actingAs($user)->put("/operations/actions/{$action->id}", [
            'name' => 'Renamed',
            'action_type' => 'turn_on',
        ])->assertStatus(404);
        $this->actingAs($user)->post("/operations/actions/{$action->id}/status", [
            'status' => ActionDefinition::STATUS_INACTIVE,
        ])->assertStatus(404);
        $this->actingAs($user)->post("/operations/actions/{$action->id}/duplicate")->assertStatus(404);
        $this->actingAs($user)->delete("/operations/actions/{$action->id}")->assertStatus(404);
    }

    public function test_inline_action_creation_json_validation_and_redirect_behavior(): void
    {
        [$org, $user] = $this->createOrgAdmin();

        // AJAX JSON creation for set_temperature
        $response = $this->actingAs($user)
            ->postJson('/operations/actions', [
                'name' => 'Cool 22',
                'description' => 'Standard daytime cooling',
                'action_type' => 'set_temperature',
                'temperature_setpoint_c' => 22,
            ])
            ->assertStatus(201)
            ->assertJsonPath('action.name', 'Cool 22')
            ->assertJsonPath('action.action_type', 'set_temperature')
            ->assertJsonPath('action.temperature_setpoint_c', 22)
            ->assertJsonPath('action.description', 'Standard daytime cooling');

        $createdId = $response->json('action.id');
        $this->assertNotNull($createdId);

        // AJAX JSON creation for turn_on and turn_off
        $this->actingAs($user)
            ->postJson('/operations/actions', [
                'name' => 'All Power ON',
                'action_type' => 'turn_on',
            ])
            ->assertStatus(201)
            ->assertJsonPath('action.action_type', 'turn_on')
            ->assertJsonPath('action.temperature_setpoint_c', null);

        $this->actingAs($user)
            ->postJson('/operations/actions', [
                'name' => 'All Power OFF',
                'action_type' => 'turn_off',
            ])
            ->assertStatus(201)
            ->assertJsonPath('action.action_type', 'turn_off');

        // Duplicate name rejected with 422 JSON validation error
        $this->actingAs($user)
            ->postJson('/operations/actions', [
                'name' => 'Cool 22',
                'action_type' => 'turn_on',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        // Missing or out-of-range temperature rejected for set_temperature
        $this->actingAs($user)
            ->postJson('/operations/actions', [
                'name' => 'Missing Temp',
                'action_type' => 'set_temperature',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['temperature_setpoint_c']);

        $this->actingAs($user)
            ->postJson('/operations/actions', [
                'name' => 'Too Cold',
                'action_type' => 'set_temperature',
                'temperature_setpoint_c' => 5,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['temperature_setpoint_c']);

        // Non-JSON form submission redirects to Bulk Operations with newly created action selected
        $formResponse = $this->actingAs($user)
            ->post('/operations/actions', [
                'name' => 'Eco 25',
                'action_type' => 'set_temperature',
                'temperature_setpoint_c' => 25,
            ]);

        $ecoAction = ActionDefinition::where('organization_id', $org->id)
            ->where('name', 'Eco 25')
            ->firstOrFail();

        $formResponse->assertRedirect(route('operations.bulk.create', ['action_definition_id' => $ecoAction->id]));

        // Inactive action (persisted in DB) still cannot be added to a workflow step
        $inactiveAction = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Archived Cool',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_INACTIVE,
        ]);

        $workflow = Workflow::create([
            'organization_id' => $org->id,
            'name' => 'Morning',
            'status' => Workflow::STATUS_ACTIVE,
            'failure_policy' => FailurePolicy::ContinueAndReport->value,
            'step_completion' => StepCompletion::Dispatched->value,
        ]);

        $this->actingAs($user)
            ->post("/operations/workflows/{$workflow->id}/steps", [
                'step_type' => 'action',
                'action_definition_id' => $inactiveAction->id,
                'target_type' => TargetType::Manual->value,
                'ac_unit_ids' => [1],
            ])
            ->assertSessionHasErrors('action_definition_id');
    }

    public function test_bulk_operations_page_empty_state_inline_modal_and_preselection(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        $ac = $this->createAc($org, 'AC-BULK-UX-01');

        // Empty state when organization has no actions yet
        $this->actingAs($user)
            ->get('/operations/bulk')
            ->assertOk()
            ->assertSee('No actions available')
            ->assertSee('Create action')
            ->assertSee('Before you start')
            ->assertDontSee('Action catalogue');

        // Create an action and verify preselection via query param + bulk execution
        $action = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Office 23C',
            'action_type' => 'set_temperature',
            'config' => ['temperature_setpoint_c' => 23],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)
            ->get("/operations/bulk?action_definition_id={$action->id}")
            ->assertOk()
            ->assertSee('Office 23C')
            ->assertSee('Start bulk action');

        // Execute bulk operation using the created temperature action
        $this->actingAs($user)
            ->post('/operations/bulk', [
                'action_definition_id' => $action->id,
                'target_type' => TargetType::Manual->value,
                'ac_unit_ids' => [$ac->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('execution_runs', [
            'organization_id' => $org->id,
            'action_definition_id' => $action->id,
        ]);
        $this->assertDatabaseHas('execution_items', [
            'organization_id' => $org->id,
            'ac_unit_id' => $ac->id,
        ]);
    }

    public function test_workflow_duplication_step_edit_reorder_and_immutable_snapshot_execution(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        $ac = $this->createAc($org, 'AC-WF-01');

        $onAction = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Power ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);
        $tempAction = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Set 24C',
            'action_type' => 'set_temperature',
            'config' => ['temperature_setpoint_c' => 24],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $workflow = Workflow::create([
            'organization_id' => $org->id,
            'name' => 'Startup Sequence',
            'status' => Workflow::STATUS_ACTIVE,
            'failure_policy' => FailurePolicy::ContinueAndReport->value,
            'step_completion' => StepCompletion::Dispatched->value,
        ]);

        // Add step 1 (action), step 2 (delay), step 3 (action)
        $this->actingAs($user)->post("/operations/workflows/{$workflow->id}/steps", [
            'step_type' => 'action',
            'action_definition_id' => $onAction->id,
            'target_type' => 'manual',
            'ac_unit_ids' => [$ac->id],
        ])->assertRedirect();

        $this->actingAs($user)->post("/operations/workflows/{$workflow->id}/steps", [
            'step_type' => 'delay',
            'delay_seconds' => 30,
        ])->assertRedirect();

        $this->actingAs($user)->post("/operations/workflows/{$workflow->id}/steps", [
            'step_type' => 'action',
            'action_definition_id' => $tempAction->id,
            'target_type' => 'manual',
            'ac_unit_ids' => [$ac->id],
        ])->assertRedirect();

        $steps = $workflow->steps()->orderBy('position')->get();
        $this->assertCount(3, $steps);

        // Edit delay step
        $this->actingAs($user)->put("/operations/workflows/{$workflow->id}/steps/{$steps[1]->id}", [
            'step_type' => 'delay',
            'delay_seconds' => 15,
        ])->assertRedirect();
        $this->assertSame(15, $steps[1]->fresh()->delay_seconds);

        // Duplicate workflow
        $this->actingAs($user)->post("/operations/workflows/{$workflow->id}/duplicate")->assertRedirect();
        $copy = Workflow::where('organization_id', $org->id)->where('name', 'Startup Sequence (Copy)')->firstOrFail();
        $this->assertSame(3, $copy->steps()->count());

        // Start run, then DELETE all live workflow steps & soft-delete workflow:
        // active run MUST continue executing from its immutable config_snapshot!
        $service = app(ExecutionService::class);
        $run = $service->startWorkflowRun($org, $user, $workflow);
        $service->advance($run);

        $this->assertSame(2, $run->fresh()->current_step); // step 1 dispatched, now waiting on delay step 2

        // Mutate and delete the source workflow mid-run
        $workflow->steps()->delete();
        $workflow->delete();

        // Fast-forward delay elapsed & advance run
        $run->forceFill(['available_at' => now()->subSecond()])->save();
        $service->advance($run);

        $this->assertSame(3, $run->fresh()->current_step);
        $this->assertSame(2, $run->fresh()->items()->count()); // step 1 + step 3 both dispatched from snapshot!
    }

    public function test_workflow_stop_on_failure_halts_on_failed_step(): void
    {
        [$org, $user] = $this->createOrgAdmin();
        // Unvalidated IR profile triggers validation_failed -> ExecutionItemStatus::Failed
        $badAc = $this->createAc($org, 'AC-BAD-01', validated: false);
        $goodAc = $this->createAc($org, 'AC-GOOD-01', validated: true);

        $onAction = ActionDefinition::create([
            'organization_id' => $org->id,
            'name' => 'Power ON',
            'action_type' => 'turn_on',
            'config' => [],
            'status' => ActionDefinition::STATUS_ACTIVE,
        ]);

        $workflow = Workflow::create([
            'organization_id' => $org->id,
            'name' => 'Strict Sequence',
            'status' => Workflow::STATUS_ACTIVE,
            'failure_policy' => FailurePolicy::StopOnFailure->value,
            'step_completion' => StepCompletion::Dispatched->value,
        ]);

        $workflow->steps()->create([
            'organization_id' => $org->id,
            'position' => 1,
            'step_type' => 'action',
            'action_definition_id' => $onAction->id,
            'action_type' => 'turn_on',
            'target_type' => 'manual',
            'target_config' => ['ac_unit_ids' => [$badAc->id]],
        ]);
        $workflow->steps()->create([
            'organization_id' => $org->id,
            'position' => 2,
            'step_type' => 'action',
            'action_definition_id' => $onAction->id,
            'action_type' => 'turn_on',
            'target_type' => 'manual',
            'target_config' => ['ac_unit_ids' => [$goodAc->id]],
        ]);

        $service = app(ExecutionService::class);
        $run = $service->startWorkflowRun($org, $user, $workflow);
        $service->advance($run);

        $run->refresh();
        $this->assertSame(ExecutionRunStatus::Failed, $run->status);
        $this->assertSame(1, $run->current_step);
        $this->assertSame(1, $run->items()->count()); // step 2 was never dispatched
        $this->assertSame(ExecutionItemStatus::Failed, $run->items()->first()->status);
    }
}
