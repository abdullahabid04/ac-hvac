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

    public function test_action_catalogue_crud_duplicate_status_and_duplicate_name_validation(): void
    {
        [$org, $user] = $this->createOrgAdmin();

        $this->actingAs($user)
            ->post('/operations/actions', [
                'name' => 'Cool 22',
                'action_type' => 'set_temperature',
                'temperature_setpoint_c' => 22,
            ])
            ->assertRedirect();

        // Duplicate name rejected with 422 / session error instead of raw SQL exception
        $this->actingAs($user)
            ->post('/operations/actions', [
                'name' => 'Cool 22',
                'action_type' => 'turn_on',
            ])
            ->assertSessionHasErrors('name');

        $action = ActionDefinition::where('organization_id', $org->id)->where('name', 'Cool 22')->firstOrFail();

        // Duplicate action
        $this->actingAs($user)
            ->post("/operations/actions/{$action->id}/duplicate")
            ->assertRedirect();

        $this->assertDatabaseHas('action_definitions', [
            'organization_id' => $org->id,
            'name' => 'Cool 22 (Copy)',
        ]);

        // Disable action
        $this->actingAs($user)
            ->post("/operations/actions/{$action->id}/status", ['status' => ActionDefinition::STATUS_INACTIVE])
            ->assertRedirect();

        $this->assertSame(ActionDefinition::STATUS_INACTIVE, $action->fresh()->status);

        // Inactive action cannot be added to a workflow step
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
                'action_definition_id' => $action->id,
                'target_type' => TargetType::Manual->value,
                'ac_unit_ids' => [1],
            ])
            ->assertSessionHasErrors('action_definition_id');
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
