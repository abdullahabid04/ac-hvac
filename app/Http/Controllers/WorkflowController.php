<?php

namespace App\Http\Controllers;

use App\Enums\FailurePolicy;
use App\Enums\StepCompletion;
use App\Enums\TargetType;
use App\Models\AcGroup;
use App\Models\ActionDefinition;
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

        return view('operations.workflows.index', [
            'organization' => $organization,
            'workflows' => $workflows,
            'failurePolicies' => FailurePolicy::options(),
            'stepCompletions' => StepCompletion::options(),
        ]);
    }

    public function store(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('create', Workflow::class);

        $data = $this->validated($request);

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

        return view('operations.workflows.show', [
            'organization' => $organization,
            'workflow' => $workflow,
            'actions' => ActionDefinition::where('organization_id', $organization->id)->orderBy('name')->get(),
            'groups' => AcGroup::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'targetTypes' => TargetType::options(),
            'failurePolicies' => FailurePolicy::options(),
            'stepCompletions' => StepCompletion::options(),
            'acs' => \App\Models\AcUnit::where('organization_id', $organization->id)->orderBy('asset_code')->get(['id', 'name', 'asset_code']),
        ]);
    }

    public function update(Request $request, Workflow $workflow)
    {
        $this->authorize('update', $workflow);
        $organization = $request->attributes->get('organization');

        $data = $this->validated($request);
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
            'action_definition_id' => ['nullable', 'required_if:step_type,action', Rule::exists('action_definitions', 'id')->where('organization_id', $organization->id)],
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

    public function destroyStep(Request $request, Workflow $workflow, WorkflowStep $step)
    {
        $this->authorize('update', $workflow);

        if ($step->workflow_id !== $workflow->id) {
            abort(404);
        }

        DB::transaction(function () use ($step, $workflow, $request) {
            $step->delete();

            $remaining = $workflow->steps()->get();

            foreach ($remaining as $index => $row) {
                $row->forceFill(['position' => $index + 1])->save();
            }

            $workflow->forceFill(['version' => $workflow->version + 1, 'updated_by' => $request->user()->id])->save();
        });

        return back()->with('success', 'Step removed.');
    }

    public function run(Request $request, Workflow $workflow)
    {
        $this->authorize('update', $workflow);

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
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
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
