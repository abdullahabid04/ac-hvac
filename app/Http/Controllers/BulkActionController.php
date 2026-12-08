<?php

namespace App\Http\Controllers;

use App\Enums\TargetType;
use App\Models\AcGroup;
use App\Models\AcUnit;
use App\Models\ActionDefinition;
use App\Models\Building;
use App\Models\Floor;
use App\Models\Site;
use App\Models\Space;
use App\Services\ExecutionService;
use App\Services\TargetResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BulkActionController extends Controller
{
    public function __construct(
        private ExecutionService $executions,
        private TargetResolver $targets,
    ) {}

    public function create(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('create', \App\Models\ExecutionRun::class);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'site_id' => $request->integer('site_id') ?: null,
            'building_id' => $request->integer('building_id') ?: null,
            'floor_id' => $request->integer('floor_id') ?: null,
            'space_id' => $request->integer('space_id') ?: null,
            'state' => (string) $request->query('state', ''),
            'connectivity' => (string) $request->query('connectivity', ''),
            'status' => (string) $request->query('status', 'active'),
        ];

        $selectedIds = collect($request->input('ac_unit_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();

        $preview = $this->targets->resolve($organization, TargetType::Filter, ['filters' => $filters]);

        return view('operations.bulk', [
            'organization' => $organization,
            'actions' => ActionDefinition::where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'groups' => AcGroup::where('organization_id', $organization->id)->active()->withCount('members')->orderBy('name')->get(),
            'acs' => AcUnit::where('organization_id', $organization->id)->orderBy('asset_code')->get(['id', 'name', 'asset_code', 'status']),
            'sites' => Site::where('organization_id', $organization->id)->orderBy('name')->get(),
            'buildings' => Building::where('organization_id', $organization->id)->orderBy('name')->get(),
            'floors' => Floor::where('organization_id', $organization->id)->orderBy('name')->get(),
            'spaces' => Space::where('organization_id', $organization->id)->orderBy('name')->get(),
            'filters' => $filters,
            'previewCount' => $preview->count(),
            'previewTruncated' => $preview->truncated,
            'selectedIds' => $selectedIds,
            'targetTypes' => TargetType::options(),
        ]);
    }

    public function store(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('create', \App\Models\ExecutionRun::class);

        $data = $request->validate([
            'action_definition_id' => ['required', Rule::exists('action_definitions', 'id')->where('organization_id', $organization->id)->whereNull('deleted_at')],
            'target_type' => ['required', Rule::in(array_column(TargetType::cases(), 'value'))],
            'group_id' => ['nullable', 'required_if:target_type,group', Rule::exists('ac_groups', 'id')->where('organization_id', $organization->id)->whereNull('deleted_at')],
            'ac_unit_ids' => ['nullable', 'array'],
            'ac_unit_ids.*' => ['integer'],
            'filters' => ['nullable', 'array'],
        ]);

        $action = ActionDefinition::where('organization_id', $organization->id)->findOrFail($data['action_definition_id']);
        $targetType = TargetType::from($data['target_type']);

        $targetConfig = match ($targetType) {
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

        if ($targetType === TargetType::Manual && $targetConfig['ac_unit_ids'] === []) {
            throw ValidationException::withMessages(['ac_unit_ids' => 'Select at least one air conditioner.']);
        }

        $run = $this->executions->startBulkRun(
            $organization,
            $request->user(),
            $action,
            $targetType,
            $targetConfig,
        );

        $this->executions->advance($run);

        return redirect()
            ->route('operations.runs.show', $run)
            ->with('success', "Bulk action started for {$run->targets_total} air conditioner(s).");
    }
}
