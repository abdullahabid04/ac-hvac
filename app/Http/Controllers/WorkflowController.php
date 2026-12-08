<?php

namespace App\Http\Controllers;

use App\Enums\FailurePolicy;
use App\Enums\StepCompletion;
use App\Enums\TargetType;
use App\Models\AcGroup;
use App\Models\AcUnit;
use App\Models\ActionDefinition;
use App\Models\Building;
use App\Models\ExecutionRun;
use App\Models\Floor;
use App\Models\Site;
use App\Models\Space;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Services\AuditService;
use App\Services\ExecutionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkflowController extends Controller
{
    public function __construct(
        private ExecutionService $executions,
        private AuditService $audit,
    ) {}

    public function index(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('viewAny', Workflow::class);

        $workflows = Workflow::query()
            ->where('organization_id', $organization->id)
            ->withCount(['steps', 'schedules'])
            ->orderBy('name')
            ->get();

        $latestRuns = ExecutionRun::query()
            ->where('organization_id', $organization->id)
            ->whereNotNull('workflow_id')
            ->latest('id')
            ->get()
            ->unique('workflow_id')
            ->keyBy('workflow_id');

        return view('operations.workflows.index', [
            'organization' => $organization,
            'workflows' => $workflows,
            'latestRuns' => $latestRuns,
            'failurePolicies' => FailurePolicy::options(),
            'stepCompletions' => StepCompletion::options(),
        ]);
    }

    public function store(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('create', Workflow::class);

        $data = $this->validated($request, $organization->id);

        $workflow = Workflow::create([
            'organization_id' => $organization->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => Workflow::STATUS_ACTIVE,
            'failure_policy' => $data['failure_policy'],
            'step_completion' => $data['step_completion'],
            'retry_policy' => config('hvac.operations.retry'),
            'version' => 1,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->record($organization, $request->user(), 'workflow.created', 'workflow', $workflow->id, null, $workflow->toArray(), $request);

        return redirect()->route('operations.workflows.show', $workflow)->with('success', 'Workflow created. Add the first step below.');
    }

    public function show(Request $request, Workflow $workflow)
    {
        $this->authorize('view', $workflow);
        $organization = $request->attributes->get('organization');

        $workflow->load([
            'steps' => fn ($query) => $query->with('actionDefinition')->orderBy('position'),
            'schedules',
        ]);

        $runs = ExecutionRun::query()
            ->where('organization_id', $organization->id)
            ->where('workflow_id', $workflow->id)
            ->with('creator')
            ->latest('id')
            ->limit(15)
            ->get();

        return view('operations.workflows.show', [
            'organization' => $organization,
            'workflow' => $workflow,
            'runs' => $runs,
            'actions' => ActionDefinition::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'groups' => AcGroup::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'sites' => Site::where('organization_id', $organization->id)->orderBy('name')->get(),
            'buildings' => Building::where('organization_id', $organization->id)->orderBy('name')->get(),
            'floors' => Floor::where('organization_id', $organization->id)->orderBy('name')->get(),
            'spaces' => Space::where('organization_id', $organization->id)->orderBy('name')->get(),
            'targetTypes' => TargetType::options(),
            'failurePolicies' => FailurePolicy::options(),
            'stepCompletions' => StepCompletion::options(),
            'acs' => AcUnit::where('organization_id', $organization->id)->orderBy('asset_code')->get(['id', 'name', 'asset_code']),
        ]);
    }

    public function update(Request $request, Workflow $workflow)
    {
        $this->authorize('update', $workflow);
        $organization = $request->attributes->get('organization');

        $data = $this->validated($request, $organization->id, $workflow->id);
        $before = $workflow->toArray();

        $workflow->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'failure_policy' => $data['failure_policy'],
            'step_completion' => $data['step_completion'],
            'version' => $workflow->version + 1,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->record($organization, $request->user(), 'workflow.updated', 'workflow', $workflow->id, $before, $workflow->fresh()->toArray(), $request);

        return back()->with('success', 'Workflow updated.');
    }

    public function updateStatus(Request $request, Workflow $workflow)
    {
        $this->authorize('update', $workflow);
        $organization = $request->attributes->get('organization');

        $data = $request->validate([
            'status' => ['required', 'in:active,inactive,archived'],
        ]);

        $before = ['status' => $workflow->status];
        $workflow->forceFill([
            'status' => $data['status'],
            'updated_by' => $request->user()->id,
        ])->save();

        $this->audit->record(
            $organization,
            $request->user(),
            $data['status'] === Workflow::STATUS_ARCHIVED ? 'workflow.archived' : 'workflow.status_updated',
            'workflow',
            $workflow->id,
            $before,
            ['status' => $workflow->status],
            $request,
        );

        return back()->with('success', 'Workflow status updated to '.$workflow->statusLabel().'.');
    }

    public function duplicate(Request $request, Workflow $workflow)
    {
        $this->authorize('create', Workflow::class);
        $this->authorize('view', $workflow);
        $organization = $request->attributes->get('organization');

        $candidate = mb_substr($workflow->name.' (Copy)', 0, 110);
        $counter = 2;

        while (Workflow::withTrashed()->where('organization_id', $organization->id)->where('name', $candidate)->exists()) {
            $candidate = mb_substr($workflow->name." (Copy {$counter})", 0, 120);
            $counter++;
        }

        $copy = DB::transaction(function () use ($workflow, $organization, $candidate, $request) {
            $copy = Workflow::create([
                'organization_id' => $organization->id,
                'name' => $candidate,
                'description' => $workflow->description,
                'status' => Workflow::STATUS_ACTIVE,
                'failure_policy' => $workflow->failure_policy,
                'step_completion' => $workflow->step_completion,
                'retry_policy' => $workflow->retry_policy,
                'version' => 1,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            foreach ($workflow->steps()->orderBy('position')->get() as $step) {
                WorkflowStep::create([
                    'organization_id' => $organization->id,
                    'workflow_id' => $copy->id,
                    'position' => $step->position,
                    'step_type' => $step->step_type,
                    'action_definition_id' => $step->action_definition_id,
                    'action_type' => $step->action_type,
                    'parameters' => $step->parameters,
                    'target_type' => $step->target_type,
                    'target_config' => $step->target_config,
                    'delay_seconds' => $step->delay_seconds,
                    'name' => $step->name,
                ]);
            }

            return $copy;
        });

        $this->audit->record($organization, $request->user(), 'workflow.duplicated', 'workflow', $copy->id, ['source_id' => $workflow->id], $copy->toArray(), $request);

        return redirect()->route('operations.workflows.show', $copy)->with('success', "Workflow duplicated as \"{$copy->name}\".");
    }

    public function destroy(Request $request, Workflow $workflow)
    {
        $this->authorize('delete', $workflow);

        $this->audit->record($workflow->organization, $request->user(), 'workflow.deleted', 'workflow', $workflow->id, $workflow->toArray(), null, $request);

        $workflow->delete();

        return redirect()->route('operations.workflows.index')->with('success', 'Workflow deleted. Existing runs keep their snapshot.');
    }

    public function storeStep(Request $request, Workflow $workflow)
    {
        $this->authorize('update', $workflow);
        $organization = $request->attributes->get('organization');

        $data = $request->validate([
            'step_type' => ['required', 'in:action,delay'],
            'name' => ['nullable', 'string', 'max:120'],
            'action_definition_id' => [
                'nullable',
                'required_if:step_type,action',
                Rule::exists('action_definitions', 'id')
                    ->where('organization_id', $organization->id)
                    ->where('status', ActionDefinition::STATUS_ACTIVE)
                    ->whereNull('deleted_at'),
            ],
            'target_type' => ['nullable', 'required_if:step_type,action', Rule::in(array_column(TargetType::cases(), 'value'))],
            'group_id' => ['nullable', 'required_if:target_type,group', Rule::exists('ac_groups', 'id')->where('organization_id', $organization->id)->whereNull('deleted_at')],
            'ac_unit_ids' => ['nullable', 'array'],
            'ac_unit_ids.*' => ['integer'],
            'filters' => ['nullable', 'array'],
            'delay_seconds' => ['nullable', 'required_if:step_type,delay', 'integer', 'between:5,86400'],
        ]);

        $action = null;
        $targetType = null;
        $targetConfig = [];

        if ($data['step_type'] === 'action') {
            $action = ActionDefinition::where('organization_id', $organization->id)->findOrFail($data['action_definition_id']);
            $targetType = TargetType::from($data['target_type']);

            $targetConfig = match ($targetType) {
                TargetType::Group => ['group_id' => (int) $data['group_id']],
                TargetType::Manual => ['ac_unit_ids' => array_values(array_map('intval', $data['ac_unit_ids'] ?? []))],
                TargetType::Filter => ['filters' => $this->filterPayload($data['filters'] ?? [])],
            };

            if ($targetType === TargetType::Manual && $targetConfig['ac_unit_ids'] === []) {
                throw ValidationException::withMessages(['ac_unit_ids' => 'Select at least one air conditioner.']);
            }

            if ($targetType === TargetType::Filter && $this->filterIsEmpty($targetConfig['filters'])) {
                throw ValidationException::withMessages(['filters' => 'Choose at least one filter so the step has a target.']);
            }
        }

        $position = (int) $workflow->steps()->max('position') + 1;

        $step = WorkflowStep::create([
            'organization_id' => $organization->id,
            'workflow_id' => $workflow->id,
            'position' => $position,
            'step_type' => $data['step_type'],
            'action_definition_id' => $action?->id,
            'action_type' => $action?->action_type,
            'parameters' => null,
            'target_type' => $targetType?->value,
            'target_config' => $targetType ? $targetConfig : null,
            'delay_seconds' => $data['step_type'] === 'delay' ? (int) $data['delay_seconds'] : null,
            'name' => $data['name'] ?? null,
        ]);

        $workflow->forceFill(['version' => $workflow->version + 1, 'updated_by' => $request->user()->id])->save();

        $this->audit->record($organization, $request->user(), 'workflow.step.created', 'workflow_step', $step->id, null, $step->toArray(), $request);

        return back()->with('success', 'Step added.');
    }

    public function updateStep(Request $request, Workflow $workflow, WorkflowStep $step)
    {
        $this->authorize('update', $workflow);
        $organization = $request->attributes->get('organization');

        if ($step->workflow_id !== $workflow->id) {
            abort(404);
        }

        $data = $request->validate([
            'step_type' => ['required', 'in:action,delay'],
            'name' => ['nullable', 'string', 'max:120'],
            'action_definition_id' => [
                'nullable',
                'required_if:step_type,action',
                Rule::exists('action_definitions', 'id')
                    ->where('organization_id', $organization->id)
                    ->where('status', ActionDefinition::STATUS_ACTIVE)
                    ->whereNull('deleted_at'),
            ],
            'target_type' => ['nullable', 'required_if:step_type,action', Rule::in(array_column(TargetType::cases(), 'value'))],
            'group_id' => ['nullable', 'required_if:target_type,group', Rule::exists('ac_groups', 'id')->where('organization_id', $organization->id)->whereNull('deleted_at')],
            'ac_unit_ids' => ['nullable', 'array'],
            'ac_unit_ids.*' => ['integer'],
            'filters' => ['nullable', 'array'],
            'delay_seconds' => ['nullable', 'required_if:step_type,delay', 'integer', 'between:5,86400'],
        ]);

        $action = null;
        $targetType = null;
        $targetConfig = [];

        if ($data['step_type'] === 'action') {
            $action = ActionDefinition::where('organization_id', $organization->id)->findOrFail($data['action_definition_id']);
            $targetType = TargetType::from($data['target_type']);

            $targetConfig = match ($targetType) {
                TargetType::Group => ['group_id' => (int) $data['group_id']],
                TargetType::Manual => ['ac_unit_ids' => array_values(array_map('intval', $data['ac_unit_ids'] ?? []))],
                TargetType::Filter => ['filters' => $this->filterPayload($data['filters'] ?? [])],
            };

            if ($targetType === TargetType::Manual && $targetConfig['ac_unit_ids'] === []) {
                throw ValidationException::withMessages(['ac_unit_ids' => 'Select at least one air conditioner.']);
            }

            if ($targetType === TargetType::Filter && $this->filterIsEmpty($targetConfig['filters'])) {
                throw ValidationException::withMessages(['filters' => 'Choose at least one filter so the step has a target.']);
            }
        }

        $before = $step->toArray();

        $step->update([
            'step_type' => $data['step_type'],
            'action_definition_id' => $action?->id,
            'action_type' => $action?->action_type,
            'target_type' => $targetType?->value,
            'target_config' => $targetType ? $targetConfig : null,
            'delay_seconds' => $data['step_type'] === 'delay' ? (int) $data['delay_seconds'] : null,
            'name' => $data['name'] ?? null,
        ]);

        $workflow->forceFill(['version' => $workflow->version + 1, 'updated_by' => $request->user()->id])->save();
        $this->audit->record($organization, $request->user(), 'workflow.step.updated', 'workflow_step', $step->id, $before, $step->fresh()->toArray(), $request);

        return back()->with('success', 'Step updated.');
    }

    public function reorderSteps(Request $request, Workflow $workflow)
    {
        $this->authorize('update', $workflow);
        $organization = $request->attributes->get('organization');

        $data = $request->validate([
            'step_ids' => ['required', 'array', 'min:1'],
            'step_ids.*' => ['integer'],
        ]);

        $existingIds = $workflow->steps()->orderBy('position')->pluck('id')->all();
        $requestedIds = array_values(array_unique(array_map('intval', $data['step_ids'])));

        if (count($requestedIds) !== count($existingIds) || array_diff($existingIds, $requestedIds) !== []) {
            throw ValidationException::withMessages(['step_ids' => 'Step reorder list must include every step of this workflow exactly once.']);
        }

        DB::transaction(function () use ($workflow, $requestedIds, $request) {
            // Offset positions first to avoid violating workflow_steps_position_unique.
            $offset = count($requestedIds) + 1000;
            foreach ($requestedIds as $index => $stepId) {
                WorkflowStep::where('workflow_id', $workflow->id)
                    ->where('id', $stepId)
                    ->update(['position' => $offset + $index + 1]);
            }

            foreach ($requestedIds as $index => $stepId) {
                WorkflowStep::where('workflow_id', $workflow->id)
                    ->where('id', $stepId)
                    ->update(['position' => $index + 1]);
            }

            $workflow->forceFill(['version' => $workflow->version + 1, 'updated_by' => $request->user()->id])->save();
        });

        $this->audit->record($organization, $request->user(), 'workflow.steps.reordered', 'workflow', $workflow->id, ['order' => $existingIds], ['order' => $requestedIds], $request);

        return back()->with('success', 'Workflow steps reordered.');
    }

    public function destroyStep(Request $request, Workflow $workflow, WorkflowStep $step)
    {
        $this->authorize('update', $workflow);

        if ($step->workflow_id !== $workflow->id) {
            abort(404);
        }

        $before = $step->toArray();

        DB::transaction(function () use ($step, $workflow, $request) {
            $step->delete();

            $remaining = $workflow->steps()->orderBy('position')->get();

            foreach ($remaining as $index => $row) {
                $row->forceFill(['position' => $index + 1])->save();
            }

            $workflow->forceFill(['version' => $workflow->version + 1, 'updated_by' => $request->user()->id])->save();
        });

        $this->audit->record($workflow->organization, $request->user(), 'workflow.step.deleted', 'workflow_step', $before['id'], $before, null, $request);

        return back()->with('success', 'Step removed.');
    }

    public function run(Request $request, Workflow $workflow)
    {
        $this->authorize('update', $workflow);

        if (! $workflow->isActive()) {
            throw ValidationException::withMessages(['workflow' => 'Only active workflows can be started. Enable this workflow first.']);
        }

        $run = $this->executions->startWorkflowRun(
            $workflow->organization,
            $request->user(),
            $workflow,
        );

        $this->executions->advance($run);

        return redirect()->route('operations.runs.show', $run)->with('success', 'Workflow started.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, int $organizationId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('workflows', 'name')
                    ->where('organization_id', $organizationId)
                    ->ignore($ignoreId),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'failure_policy' => ['required', Rule::in(array_column(FailurePolicy::cases(), 'value'))],
            'step_completion' => ['required', Rule::in(array_column(StepCompletion::cases(), 'value'))],
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function filterPayload(array $input): array
    {
        return [
            'q' => trim((string) ($input['q'] ?? '')),
            'site_id' => (int) ($input['site_id'] ?? 0) ?: null,
            'building_id' => (int) ($input['building_id'] ?? 0) ?: null,
            'floor_id' => (int) ($input['floor_id'] ?? 0) ?: null,
            'space_id' => (int) ($input['space_id'] ?? 0) ?: null,
            'state' => (string) ($input['state'] ?? ''),
            'connectivity' => (string) ($input['connectivity'] ?? ''),
            'status' => (string) ($input['status'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filterIsEmpty(array $filters): bool
    {
        return ($filters['q'] ?? '') === ''
            && empty($filters['site_id'])
            && empty($filters['building_id'])
            && empty($filters['floor_id'])
            && empty($filters['space_id'])
            && ($filters['state'] ?? '') === ''
            && ($filters['connectivity'] ?? '') === ''
            && ($filters['status'] ?? '') === '';
    }
}
