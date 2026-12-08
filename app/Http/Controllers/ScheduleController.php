<?php

namespace App\Http\Controllers;

use App\Enums\MisfirePolicy;
use App\Enums\ScheduleRecurrence;
use App\Enums\TargetType;
use App\Models\AcGroup;
use App\Models\AcUnit;
use App\Models\ActionDefinition;
use App\Models\Building;
use App\Models\ExecutionRun;
use App\Models\Floor;
use App\Models\Schedule;
use App\Models\Site;
use App\Models\Space;
use App\Models\Workflow;
use App\Services\SchedulePlanner;
use App\Services\ScheduleService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScheduleController extends Controller
{
    public function __construct(
        private ScheduleService $schedules,
        private SchedulePlanner $planner,
    ) {}

    public function index(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('viewAny', Schedule::class);

        $schedules = Schedule::query()
            ->where('organization_id', $organization->id)
            ->with(['actionDefinition', 'workflow'])
            ->withCount('occurrences')
            ->orderByRaw('next_run_at is null')
            ->orderBy('next_run_at')
            ->orderBy('name')
            ->paginate(20);

        return view('operations.schedules.index', [
            'organization' => $organization,
            'schedules' => $schedules,
            'actions' => ActionDefinition::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'workflows' => Workflow::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'groups' => AcGroup::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'acs' => AcUnit::where('organization_id', $organization->id)->orderBy('asset_code')->get(['id', 'name', 'asset_code']),
            'sites' => Site::where('organization_id', $organization->id)->orderBy('name')->get(),
            'buildings' => Building::where('organization_id', $organization->id)->orderBy('name')->get(),
            'floors' => Floor::where('organization_id', $organization->id)->orderBy('name')->get(),
            'spaces' => Space::where('organization_id', $organization->id)->orderBy('name')->get(),
            'targetTypes' => TargetType::options(),
            'recurrences' => ScheduleRecurrence::options(),
            'misfirePolicies' => MisfirePolicy::options(),
            'timezones' => $this->timezones($organization->timezone),
        ]);
    }

    public function store(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('create', Schedule::class);

        $data = $this->validated($request, $organization->id);

        $schedule = $this->schedules->create($organization, $request->user(), $data);

        return redirect()
            ->route('operations.schedules.show', $schedule)
            ->with('success', 'Schedule created for '.$this->nextRunLabel($schedule).'.');
    }

    public function show(Request $request, Schedule $schedule)
    {
        $this->authorize('view', $schedule);
        $organization = $request->attributes->get('organization');

        $schedule->load(['actionDefinition', 'workflow']);

        $occurrences = $schedule->occurrences()->with('run')->paginate(25, ['*'], 'occurrences');
        $runs = $schedule->runs()->paginate(15, ['*'], 'runs');

        $targetGroupName = null;
        if ($schedule->target() === TargetType::Group) {
            $groupId = (int) ($schedule->targetConfig()['group_id'] ?? 0);
            $targetGroupName = $groupId > 0
                ? AcGroup::where('organization_id', $organization->id)->whereKey($groupId)->value('name')
                : null;
        }

        return view('operations.schedules.show', [
            'organization' => $organization,
            'schedule' => $schedule,
            'targetGroupName' => $targetGroupName,
            'occurrences' => $occurrences,
            'runs' => $runs,
            'actions' => ActionDefinition::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'workflows' => Workflow::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'groups' => AcGroup::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'acs' => AcUnit::where('organization_id', $organization->id)->orderBy('asset_code')->get(['id', 'name', 'asset_code']),
            'sites' => Site::where('organization_id', $organization->id)->orderBy('name')->get(),
            'buildings' => Building::where('organization_id', $organization->id)->orderBy('name')->get(),
            'floors' => Floor::where('organization_id', $organization->id)->orderBy('name')->get(),
            'spaces' => Space::where('organization_id', $organization->id)->orderBy('name')->get(),
            'targetTypes' => TargetType::options(),
            'recurrences' => ScheduleRecurrence::options(),
            'misfirePolicies' => MisfirePolicy::options(),
            'timezones' => $this->timezones($organization->timezone),
        ]);
    }

    public function update(Request $request, Schedule $schedule)
    {
        $this->authorize('update', $schedule);
        $organization = $request->attributes->get('organization');

        $data = $this->validated($request, $organization->id);
        $this->schedules->update($schedule, $request->user(), $data);

        return back()->with('success', 'Schedule updated.');
    }

    public function destroy(Request $request, Schedule $schedule)
    {
        $this->authorize('delete', $schedule);
        $this->schedules->delete($schedule, $request->user());

        return redirect()->route('operations.schedules.index')->with('success', 'Schedule deleted.');
    }

    public function updateStatus(Request $request, Schedule $schedule)
    {
        $this->authorize('update', $schedule);

        $data = $request->validate([
            'status' => ['required', 'in:active,disabled'],
        ]);

        $schedule = $this->schedules->setStatus($schedule, $data['status'], $request->user());

        return back()->with('success', $schedule->status === Schedule::STATUS_ACTIVE
            ? 'Schedule enabled. Next run: '.$this->nextRunLabel($schedule).'.'
            : 'Schedule disabled.');
    }

    public function run(Request $request, Schedule $schedule)
    {
        $this->authorize('run', $schedule);

        $result = $this->schedules->runNow($schedule, $request->user());

        if ($result['run']) {
            return redirect()
                ->route('operations.runs.show', $result['run'])
                ->with('success', 'Schedule run started.');
        }

        return back()->with('error', $result['occurrence']?->note ?? 'The schedule could not start a run.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, int $organizationId): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'run_type' => ['required', 'in:action,workflow'],
            'action_definition_id' => ['nullable', 'required_if:run_type,action', Rule::exists('action_definitions', 'id')->where('organization_id', $organizationId)->whereNull('deleted_at')],
            'workflow_id' => ['nullable', 'required_if:run_type,workflow', Rule::exists('workflows', 'id')->where('organization_id', $organizationId)->whereNull('deleted_at')],
            'target_type' => ['nullable', 'required_if:run_type,action', Rule::in(array_column(TargetType::cases(), 'value'))],
            'group_id' => ['nullable', 'required_if:target_type,group', Rule::exists('ac_groups', 'id')->where('organization_id', $organizationId)->whereNull('deleted_at')],
            'ac_unit_ids' => ['nullable', 'array'],
            'ac_unit_ids.*' => ['integer'],
            'filters' => ['nullable', 'array'],
            'recurrence' => ['required', Rule::in(array_column(ScheduleRecurrence::cases(), 'value'))],
            'time_of_day' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'integer', 'between:1,31'],
            'run_date' => ['nullable', 'date'],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'misfire_policy' => ['required', Rule::in(array_column(MisfirePolicy::cases(), 'value'))],
            'misfire_grace_minutes' => ['required', 'integer', 'between:0,1440'],
            'overlap_policy' => ['required', 'in:skip,allow'],
        ]);

        if ($data['run_type'] === 'action') {
            $targetType = TargetType::from($data['target_type']);

            $data['target_config'] = match ($targetType) {
                TargetType::Group => ['group_id' => (int) $data['group_id']],
                TargetType::Manual => ['ac_unit_ids' => array_values(array_map('intval', $data['ac_unit_ids'] ?? []))],
                TargetType::Filter => ['filters' => [
                    'q' => trim((string) ($data['filters']['q'] ?? '')),
                    'site_id' => (int) ($data['filters']['site_id'] ?? 0) ?: null,
                    'building_id' => (int) ($data['filters']['building_id'] ?? 0) ?: null,
                    'floor_id' => (int) ($data['filters']['floor_id'] ?? 0) ?: null,
                    'space_id' => (int) ($data['filters']['space_id'] ?? 0) ?: null,
                    'state' => (string) ($data['filters']['state'] ?? ''),
                    'connectivity' => (string) ($data['filters']['connectivity'] ?? ''),
                    'status' => (string) ($data['filters']['status'] ?? ''),
                ]],
            };

            if ($targetType === TargetType::Manual && $data['target_config']['ac_unit_ids'] === []) {
                throw ValidationException::withMessages(['ac_unit_ids' => 'Select at least one air conditioner.']);
            }
        } else {
            $data['target_config'] = null;
        }

        return $data;
    }

    private function nextRunLabel(Schedule $schedule): string
    {
        return $schedule->next_run_at
            ? $schedule->next_run_at->copy()->setTimezone($schedule->timezone ?: 'UTC')->format('D, d M Y H:i').' '.($schedule->timezone ?: 'UTC')
            : 'no further occurrence';
    }

    /**
     * @return array<int, string>
     */
    private function timezones(?string $current): array
    {
        $zones = timezone_identifiers_list();
        $current = $current ?: 'UTC';

        if (! in_array($current, $zones, true)) {
            array_unshift($zones, $current);
        }

        return $zones;
    }
}
